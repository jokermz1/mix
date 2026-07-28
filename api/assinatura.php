<?php
/**
 * sistema/api/assinatura.php
 * Endpoint AJAX para ações de assinatura (upgrade, cancelar, renovar).
 */
session_start();
if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autenticado.']);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/asaas.php';
require_once __DIR__ . '/../config/AsaasService.php';

header('Content-Type: application/json');

$usuario_id   = (int) $_SESSION['usuario_id'];
$acao         = $_GET['acao'] ?? $_POST['acao'] ?? '';
$isSuperAdmin = isSuperAdmin();

try {
    $service = new AsaasService();
    $db      = Database::getConnection();

    switch ($acao) {

        // ── Upgrade de plano ──────────────────────────────────────────────────
        case 'upgrade':
            $plano_id     = (int)($_GET['plano_id'] ?? $_POST['plano_id'] ?? 0);
            $billing_type = strtoupper($_POST['billing_type'] ?? 'PIX');

            if (!$plano_id) throw new RuntimeException('Plano não informado.');

            // Calcula next_due pelos dias_vencimento do plano
            $stP = $db->prepare("SELECT COALESCE(dias_vencimento, 3) as dias FROM planos WHERE id = ?");
            $stP->execute([$plano_id]);
            $rp  = $stP->fetch();
            $next_due = date('Y-m-d', strtotime('+' . max(1,(int)($rp['dias']??3)) . ' days'));

            $resultado  = $service->criarAssinatura($usuario_id, $plano_id, $billing_type, 'MONTHLY', $next_due);
            $invoiceUrl = $resultado['invoiceUrl'] ?? null;

            echo json_encode([
                'success'     => true,
                'invoice_url' => $invoiceUrl,
                'redirect'    => $invoiceUrl ?? '../minha_assinatura.php?msg=renovada',
            ]);
            break;

        // ── Cancelar assinatura (usuário cancela a própria) ───────────────────
        case 'cancelar':
            $ass_id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

            // Se não informado, cancela a ativa do usuário
            if (!$ass_id) {
                $stmt = $db->prepare("SELECT id FROM assinaturas WHERE usuario_id = ? AND status IN ('ativa','pendente') ORDER BY id DESC LIMIT 1");
                $stmt->execute([$usuario_id]);
                $row = $stmt->fetch();
                if (!$row) throw new RuntimeException('Nenhuma assinatura ativa encontrada.');
                $ass_id = (int) $row['id'];
            }

            // Garante que pertence ao usuário (ou é superadmin)
            if (!$isSuperAdmin) {
                $stmt = $db->prepare("SELECT usuario_id FROM assinaturas WHERE id = ?");
                $stmt->execute([$ass_id]);
                $ass = $stmt->fetch();
                if (!$ass || (int)$ass['usuario_id'] !== $usuario_id) {
                    throw new RuntimeException('Acesso negado.');
                }
            }

            $service->cancelarPorId($ass_id);
            echo json_encode(['success' => true, 'message' => 'Assinatura cancelada.']);
            break;

        // ── Reativar / renovar ────────────────────────────────────────────────
        case 'renovar':
            $ass_id   = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
            $next_due = $_POST['next_due'] ?? date('Y-m-d', strtotime('+1 day'));

            if (!$ass_id) throw new RuntimeException('ID da assinatura não informado.');

            if (!$isSuperAdmin) {
                $stmt = $db->prepare("SELECT usuario_id FROM assinaturas WHERE id = ?");
                $stmt->execute([$ass_id]);
                $ass = $stmt->fetch();
                if (!$ass || (int)$ass['usuario_id'] !== $usuario_id) throw new RuntimeException('Acesso negado.');
            }

            $resultado  = $service->reativarAssinatura($ass_id, $next_due);
            $invoiceUrl = $resultado['invoiceUrl'] ?? null;
            echo json_encode(['success' => true, 'invoice_url' => $invoiceUrl]);
            break;

        // ── Buscar link de pagamento pendente ─────────────────────────────────
        case 'link_pagamento':
            $stmt = $db->prepare("SELECT invoice_url, asaas_id FROM assinaturas WHERE usuario_id = ? AND status = 'pendente' ORDER BY id DESC LIMIT 1");
            $stmt->execute([$usuario_id]);
            $ass = $stmt->fetch();
            if (!$ass || !$ass['invoice_url']) throw new RuntimeException('Nenhum link disponível.');
            echo json_encode(['success' => true, 'url' => $ass['invoice_url']]);
            break;

        default:
            throw new RuntimeException("Ação desconhecida: $acao");
    }

} catch (Throwable $e) {
    error_log('[AsaasAPI] ' . $e->getMessage());
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
