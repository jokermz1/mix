<?php
declare(strict_types=1);

// webhook/mercadopago.php
// Recebe notificações do Mercado Pago e ativa usuários após pagamento

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/mercadopago.php';

// 🔐 Verifica se é uma requisição POST do Mercado Pago
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed');
}

// Obtém dados do webhook
$input = file_get_contents('php://input');
$data = json_decode($input, true);

// Log para debug (remova em produção ou use sistema de logs)
error_log("MP Webhook received: " . print_r($data, true));

// Valida dados mínimos
if (!isset($data['action'], $data['data']['id'])) {
    http_response_code(400);
    exit('Invalid payload');
}

// Processa apenas eventos de pagamento
if ($data['action'] !== 'payment.created' && $data['action'] !== 'payment.updated') {
    http_response_code(200);
    exit('Event ignored');
}

try {
    $db = Database::getConnection();
    $mp_config = require __DIR__ . '/../config/mercadopago.php';
    
    // Busca detalhes do pagamento na API do MP (para validar)
    $payment_id = $data['data']['id'];
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => "https://api.mercadopago.com/v1/payments/{$payment_id}",
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $mp_config['access_token'],
            'Content-Type: application/json'
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code !== 200) {
        throw new Exception("Failed to fetch payment details: HTTP {$http_code}");
    }
    
    $payment = json_decode($response, true);
    
    // Dados importantes
    $external_ref = $payment['external_reference'] ?? null;  // usuario_id
    $status = $payment['status'] ?? 'unknown';                // approved, pending, rejected
    $payment_method = $payment['payment_method_id'] ?? 'unknown';
    $amount = $payment['transaction_amount'] ?? 0;
    $date_approved = $payment['date_approved'] ?? null;
    
    if (!$external_ref) {
        throw new Exception('Missing external_reference');
    }
    
    // Registra o pagamento na tabela
    $stmt = $db->prepare("INSERT INTO pagamentos 
        (usuario_id, mp_payment_id, mp_status, plano_escolhido, valor, metodo_pagamento, data_aprovacao) 
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE mp_status = VALUES(mp_status), data_aprovacao = VALUES(data_aprovacao)");
    
    // Precisamos do plano escolhido - vamos buscar do usuário
    $stmt_user = $db->prepare("SELECT plano_atual FROM usuarios WHERE id = ?");
    $stmt_user->execute([$external_ref]);
    $user = $stmt_user->fetch();
    
    if (!$user) {
        throw new Exception("User not found: {$external_ref}");
    }
    
    $stmt->execute([
        $external_ref,
        $payment_id,
        $status,
        $user['plano_atual'],
        $amount,
        $payment_method,
        $date_approved
    ]);
    
    // ✅ Se pagamento aprovado, ativa o usuário
    if ($status === 'approved') {
        $stmt = $db->prepare("UPDATE usuarios SET ativo = 1 WHERE id = ?");
        $stmt->execute([$external_ref]);
        
        // Opcional: enviar email de boas-vindas
        // sendWelcomeEmail($external_ref);
        
        error_log("Usuário {$external_ref} ativado após pagamento aprovado");
    }
    
    // Responde ao Mercado Pago
    http_response_code(200);
    echo json_encode(['status' => 'ok']);
    
} catch (Throwable $e) {
    error_log("MP Webhook error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}