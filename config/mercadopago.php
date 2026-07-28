<?php
// config/mercadopago.php
// Centraliza todas as configurações do Mercado Pago

return [
    // Chaves de API (substitua pelas suas)
    'access_token' => getenv('MP_ACCESS_TOKEN') ?: 'TEST-1234567890-abcdef',
    'public_key' => getenv('MP_PUBLIC_KEY') ?: 'TEST-abcdef123456',
    
    // Ambiente: 'sandbox' para testes, 'production' para produção
    'environment' => getenv('MP_ENV') ?: 'sandbox',
    
    // URL base do webhook (ajuste conforme sua estrutura)
    'webhook_url' => 'https://ferramentasdaweb.com.br/db/advogado/webhooks/mercadopago.php',
    
    // URLs de retorno
    'return_urls' => [
        'success' => 'https://ferramentasdaweb.com.br/db/advogado/cadastro_sucesso.php?status=approved',
        'failure' => 'https://ferramentasdaweb.com.br/db/advogado/cadastro_sucesso.php?status=failure',
        'pending' => 'https://ferramentasdaweb.com.br/db/advogado/cadastro_sucesso.php?status=pending',
    ],
    
    // Planos mapeados para IDs do Mercado Pago (opcional, para controle interno)
    'plan_ids' => [
        'basico' => 'BASICO_001',
        'pro' => 'PRO_001',
        'enterprise' => 'ENT_001',
    ]
];