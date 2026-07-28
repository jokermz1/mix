<?php
/**
 * sistema/webhooks/asaas.php
 * Recebe e processa webhooks da API Asaas.
 *
 * URL a configurar no Asaas:
 *   https://seusite.com.br/sistema/webhooks/asaas.php
 *
 * Eventos suportados:
 *   PAYMENT_CONFIRMED, PAYMENT_RECEIVED  → ativa assinatura
 *   PAYMENT_OVERDUE                      → marca expirada / desativa usuário
 *   SUBSCRIPTION_CANCELLED               → cancela assinatura
 */

declare(strict_types=1);
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/asaas.php';
require_once __DIR__ . '/../config/AsaasService.php';

// Apenas POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

$raw = file_get_contents('php://input');

// Validação de assinatura (se webhook secret configurado)
if (ASAAS_WEBHOOK_SECRET !== '') {
    $assinatura = $_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? '';
    if ($assinatura !== ASAAS_WEBHOOK_SECRET) {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden']);
        exit;
    }
}

$payload = json_decode($raw, true);
if (!$payload || !isset($payload['event'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload']);
    exit;
}

try {
    $service = new AsaasService();
    $service->processarWebhook($payload);

    http_response_code(200);
    echo json_encode(['success' => true]);

} catch (Throwable $e) {
    error_log('[Asaas Webhook] ' . $e->getMessage());
    // Retorna 200 mesmo com erro para o Asaas não retentar infinitamente
    http_response_code(200);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
