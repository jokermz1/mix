<?php
/**
 * sistema/api/asaas_test.php
 * Testa a conexão com a API Asaas usando o token salvo no banco.
 */
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Não autenticado.']);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

if (!isSuperAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado.']);
    exit;
}

try {
    $db = Database::getConnection();

    $rows = $db->query(
        "SELECT chave, valor FROM configuracoes_sistema WHERE chave IN ('asaas_token','asaas_sandbox')"
    )->fetchAll(PDO::FETCH_KEY_PAIR);

    $token   = trim($rows['asaas_token'] ?? '');
    $sandbox = ($rows['asaas_sandbox'] ?? '1') === '1';

    if ($token === '') {
        echo json_encode(['success' => false, 'message' => 'Token não configurado. Salve o token primeiro.']);
        exit;
    }

    $baseUrl = $sandbox
        ? 'https://sandbox.asaas.com/api/v3'
        : 'https://api.asaas.com/v3';

    // Endpoint GET /customers?limit=1 — leve, sempre disponível na v3
    $url = $baseUrl . '/customers?limit=1';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'content-type: application/json',
            'access_token: ' . $token,
            'User-Agent: AdvSystem/1.0',
        ],
    ]);

    $resp     = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        echo json_encode(['success' => false, 'message' => 'Erro de rede: ' . $curlErr]);
        exit;
    }

    $json = json_decode($resp, true) ?? [];
    $env  = $sandbox ? 'Sandbox' : 'Produção';

    if ($httpCode === 200) {
        $total = $json['totalCount'] ?? '?';
        echo json_encode([
            'success' => true,
            'message' => "Conexão OK! Ambiente: {$env} — {$total} cliente(s) cadastrado(s).",
        ]);
    } elseif ($httpCode === 401) {
        // Retorna o JSON bruto do Asaas para diagnóstico
        $detalhe = $json['errors'][0]['description'] ?? $json['message'] ?? 'Sem detalhes';
        echo json_encode([
            'success' => false,
            'message' => "Token inválido (HTTP 401). Detalhe Asaas: {$detalhe}",
        ]);
    } elseif ($httpCode === 0) {
        echo json_encode(['success' => false, 'message' => 'Sem resposta do servidor Asaas. Verifique sua conexão.']);
    } else {
        $detalhe = $json['errors'][0]['description'] ?? $json['message'] ?? "HTTP {$httpCode}";
        echo json_encode(['success' => false, 'message' => "Erro Asaas: {$detalhe}"]);
    }

} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
