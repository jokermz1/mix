<?php
/**
 * sistema/api/contratar.php
 * Endpoint público — cria ESCRITÓRIO + usuário ADMIN + assinatura Asaas.
 * Usuário fica INATIVO até pagamento (webhook ativa).
 */
declare(strict_types=1);
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); echo json_encode(['success'=>false,'message'=>'Método não permitido.']); exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/asaas.php';
require_once __DIR__ . '/../config/AsaasService.php';

$body = json_decode(file_get_contents('php://input'), true) ?? [];
if (empty($body)) $body = $_POST;

$name         = trim($body['name']         ?? '');
$email        = trim($body['email']        ?? '');
$cpfCnpj      = preg_replace('/\D/', '', $body['cpfCnpj'] ?? '');
$phone        = trim($body['phone']        ?? '');
$senha        = $body['senha']             ?? '';
$plano_id     = (int)($body['plano_id']   ?? 0);
$billingType  = strtoupper(trim($body['billing_type'] ?? 'PIX'));

if (!in_array($billingType, ['PIX','BOLETO','CREDIT_CARD'])) $billingType = 'PIX';

// ── Validações ────────────────────────────────────────────
$errors = [];
if (!$name)                                     $errors[] = 'Nome é obrigatório.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail inválido.';
if (strlen($cpfCnpj) < 11)                     $errors[] = 'CPF ou CNPJ inválido.';
if (strlen($senha) < 6)                         $errors[] = 'A senha deve ter no mínimo 6 caracteres.';
if (!$plano_id)                                 $errors[] = 'Selecione um plano.';

if (empty($errors)) {
    try {
        $db = Database::getConnection();
        // E-mail duplicado
        $st = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
        $st->execute([$email]);
        if ($st->fetch()) $errors[] = 'Este e-mail já possui uma conta. Acesse o sistema normalmente.';

        // CPF/CNPJ duplicado
        if (empty($errors) && strlen($cpfCnpj) >= 11) {
            $st2 = $db->prepare("SELECT id FROM usuarios WHERE cpf_cnpj = ? AND cpf_cnpj != ''");
            $st2->execute([$cpfCnpj]);
            if ($st2->fetch()) $errors[] = 'Este CPF/CNPJ já está associado a uma conta.';
        }
    } catch (Throwable) {}
}

if ($errors) {
    http_response_code(422);
    echo json_encode(['success'=>false,'message'=>implode(' ', $errors)]);
    exit;
}

try {
    $db = Database::getConnection();

    // Busca plano
    $stmt = $db->prepare("SELECT * FROM planos WHERE id = ? AND ativo = 1");
    $stmt->execute([$plano_id]);
    $plano = $stmt->fetch();
    if (!$plano) throw new RuntimeException('Plano não encontrado.');

    $service = new AsaasService();

    // 1. Cria/localiza cliente no Asaas
    $existing = $service->chamarApiAsaas('GET', '/customers', ['email' => $email, 'limit' => 1]);
    if (!empty($existing['data'][0]['id'])) {
        $asaasCustomerId = $existing['data'][0]['id'];
    } else {
        $cli = $service->criarClienteExterno([
            'name' => $name, 'email' => $email, 'cpfCnpj' => $cpfCnpj, 'phone' => $phone ?: null,
        ]);
        $asaasCustomerId = $cli['id'];
    }

    // 2. Calcula next_due pelo plano
    $diasVenc    = max(1, (int)($plano['dias_vencimento'] ?? 3));
    $nextDueDate = date('Y-m-d', strtotime("+{$diasVenc} days"));

    // 3. Cria assinatura no Asaas
    $resultado  = $service->criarAssinaturaExterna($asaasCustomerId, $plano_id, $billingType, 'MONTHLY', $nextDueDate);
    $invoiceUrl = $resultado['invoiceUrl'] ?? null;

    $db->beginTransaction();

    // 4. Cria escritório com nome do responsável
    $esc_nome = $name . ' — Escritório';
    $db->prepare("INSERT INTO escritorios (nome, email, created_at) VALUES (?,?,NOW())")
       ->execute([$esc_nome, $email]);
    $escritorio_id = (int)$db->lastInsertId();

    // 5. Cria usuário ADMIN INATIVO (ativa só após pagamento pelo webhook)
    $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
    $db->prepare("
        INSERT INTO usuarios
            (nome, email, senha, cargo, nivel_acesso, escritorio_id,
             plano_atual, ativo, cpf_cnpj, telefone, asaas_customer_id, created_at, updated_at)
        VALUES (?,?,?,'advogado','admin',?,?,0,?,?,?,NOW(),NOW())
    ")->execute([$name, $email, $senhaHash, $escritorio_id, $plano['slug'], $cpfCnpj, $phone, $asaasCustomerId]);
    $usuario_id = (int)$db->lastInsertId();

    // 6. Registra assinatura localmente
    $db->prepare("
        INSERT INTO assinaturas
            (usuario_id, plano_id, status, data_inicio, data_vencimento,
             asaas_id, asaas_customer_id, ciclo, forma_pagamento,
             proxima_cobranca, invoice_url, created_at, updated_at)
        VALUES (:uid,:pid,'pendente',:di,:dv,:aid,:acid,'MONTHLY',:fp,:pc,:iu,NOW(),NOW())
    ")->execute([
        ':uid'  => $usuario_id, ':pid'  => $plano_id,
        ':di'   => $nextDueDate, ':dv'  => $nextDueDate,
        ':aid'  => $resultado['id'], ':acid' => $asaasCustomerId,
        ':fp'   => $billingType, ':pc'  => $resultado['nextDueDate'] ?? $nextDueDate,
        ':iu'   => $invoiceUrl,
    ]);

    $db->commit();

    echo json_encode([
        'success'         => true,
        'invoice_url'     => $invoiceUrl,
        'subscription_id' => $resultado['id'],
        'message'         => $invoiceUrl
            ? 'Conta criada! Você será redirecionado para o pagamento. Após confirmar, acesse o sistema com seu e-mail.'
            : 'Conta criada! Verifique seu e-mail para acessar o link de pagamento.',
    ]);

} catch (RuntimeException $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('[Contratar] ' . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    error_log('[Contratar] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Erro interno. Tente novamente.']);
}
