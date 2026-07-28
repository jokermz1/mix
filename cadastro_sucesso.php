<?php
declare(strict_types=1);
session_start();
require_once 'config/database.php';

function e(?string $s): string { 
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}

// Pega os parâmetros da URL (Mercado Pago / Asaas)
$payment_status = $_GET['status'] ?? 'pending';
$external_ref = $_GET['external_reference'] ?? null;
$payment_id = $_GET['payment_id'] ?? $_GET['id'] ?? null;
$preference_id = $_GET['preference_id'] ?? null;
$collection_id = $_GET['collection_id'] ?? null;
$collection_status = $_GET['collection_status'] ?? null;

// Mapeia status do Mercado Pago/Asaas para o padrão
$status_map = [
    'approved' => 'approved',
    'approved_pending' => 'approved',
    'pending' => 'pending',
    'in_process' => 'pending',
    'rejected' => 'error',
    'cancelled' => 'error',
    'refunded' => 'error',
    'charged_back' => 'error'
];
$payment_status = $status_map[$payment_status] ?? $payment_status;

// Se temos external_reference (id do usuário) e status aprovado, ativa a conta
$conta_ativada = false;
$pagamento_registrado = false;

if ($payment_status === 'approved' && $external_ref) {
    try {
        $db = Database::getConnection();
        
        // Verifica se o usuário existe e está inativo
        $stmt = $db->prepare("SELECT id, ativo FROM usuarios WHERE id = ?");
        $stmt->execute([$external_ref]);
        $usuario = $stmt->fetch();
        
        if ($usuario && $usuario['ativo'] == 0) {
            // Ativa o usuário
            $stmt2 = $db->prepare("UPDATE usuarios SET ativo = 1, updated_at = NOW() WHERE id = ?");
            $stmt2->execute([$external_ref]);
            $conta_ativada = true;
            
            // Registra o pagamento na tabela pagamentos
            $stmt3 = $db->prepare("INSERT INTO pagamentos (usuario_id, mp_payment_id, mp_status, valor, data_aprovacao, data_pagamento, created_at) 
                                   VALUES (?, ?, ?, 0, NOW(), NOW(), NOW())");
            $stmt3->execute([$external_ref, $payment_id, 'approved']);
            $pagamento_registrado = true;
        } elseif ($usuario && $usuario['ativo'] == 1) {
            $conta_ativada = true; // Já estava ativa
        }
    } catch (PDOException $e) {
        error_log("Erro ao ativar conta: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirmação - Sistema do Advogado</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0F172A 0%, #1E3A8A 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }
        
        /* Efeito de bolinhas flutuantes */
        .bubble {
            position: fixed;
            bottom: -100px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 50%;
            pointer-events: none;
            animation: rise 15s infinite ease-in;
            z-index: 0;
        }
        @keyframes rise {
            0% { bottom: -100px; transform: translateX(0); opacity: 0; }
            10% { opacity: 0.5; }
            90% { opacity: 0.5; }
            100% { bottom: 100%; transform: translateX(100px); opacity: 0; }
        }
        
        .card {
            background: white;
            border-radius: 32px;
            padding: 50px 40px;
            max-width: 550px;
            width: 100%;
            text-align: center;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4);
            animation: fadeInUp 0.6s ease;
            position: relative;
            z-index: 2;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .icon {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            font-size: 38px;
        }
        .icon.success { background: #D1FAE5; color: #059669; }
        .icon.pending { background: #FEF3C7; color: #D97706; }
        .icon.error { background: #FEE2E2; color: #DC2626; }
        
        h1 { font-size: 1.8rem; margin-bottom: 15px; color: #0F172A; font-weight: 800; }
        p { color: #64748B; margin-bottom: 30px; line-height: 1.6; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 14px 36px;
            background: linear-gradient(135deg, #1E3A8A 0%, #0F172A 100%);
            color: white;
            text-decoration: none;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1rem;
            transition: all 0.3s ease;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
        }
        .btn:hover { 
            transform: translateY(-2px); 
            background: linear-gradient(135deg, #2563EB 0%, #1E3A8A 100%);
            box-shadow: 0 12px 28px rgba(37, 99, 235, 0.3);
        }
        
        .btn-secondary {
            background: linear-gradient(135deg, #475569 0%, #1E293B 100%);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        .btn-secondary:hover { 
            background: linear-gradient(135deg, #64748B 0%, #334155 100%);
        }
        
        .info-box {
            background: #F8FAFC;
            border-radius: 20px;
            padding: 20px;
            margin: 25px 0;
            text-align: left;
            font-size: 0.9rem;
            color: #475569;
            border-left: 4px solid #1E3A8A;
        }
        .info-box i { color: #1E3A8A; margin-right: 10px; width: 20px; }
        .info-box ul { margin-left: 20px; margin-top: 10px; list-style: none; }
        .info-box li { margin: 8px 0; display: flex; align-items: center; gap: 10px; }
        .info-box li i { color: #10B981; width: 18px; }
        
        .btn-group {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        
        @media (max-width: 480px) {
            .card { padding: 35px 25px; }
            h1 { font-size: 1.5rem; }
            .btn-group { flex-direction: column; }
            .btn { justify-content: center; }
        }
    </style>
</head>
<body>

<?php
// Gera bolinhas flutuantes
for ($i = 1; $i <= 30; $i++) {
    $size = rand(20, 150);
    $left = rand(0, 100);
    $duration = rand(8, 20);
    $delay = rand(0, 15);
    echo "<div class='bubble' style='width: {$size}px; height: {$size}px; left: {$left}%; animation-duration: {$duration}s; animation-delay: -{$delay}s;'></div>";
}
?>

<div class="card">
    <?php if ($payment_status === 'approved' && $conta_ativada): ?>
        <div class="icon success"><i class="fas fa-check-circle"></i></div>
        <h1>🎉 Pagamento Confirmado!</h1>
        <p>Sua conta no <strong>Sistema do Advogado</strong> foi ativada com sucesso! Você já pode acessar o dashboard e começar a organizar seu escritório jurídico.</p>
        
        <div class="info-box">
            <p><i class="fas fa-info-circle"></i> <strong>Próximos passos:</strong></p>
            <ul>
                <li><i class="fas fa-envelope"></i> Verifique seu email com as instruções de acesso</li>
                <li><i class="fas fa-user-cog"></i> Complete seu perfil em Configurações</li>
                <li><i class="fas fa-users"></i> Adicione seus primeiros clientes e processos</li>
                <li><i class="fas fa-chart-line"></i> Explore o dashboard e relatórios</li>
            </ul>
        </div>
        
        <a href="login.php" class="btn">
            <i class="fas fa-sign-in-alt"></i> Acessar Dashboard
        </a>
        
    <?php elseif ($payment_status === 'pending'): ?>
        <div class="icon pending"><i class="fas fa-clock"></i></div>
        <h1>⏳ Aguardando Pagamento</h1>
        <p>Seu pagamento está sendo processado. Assim que for confirmado, você receberá um email e sua conta será ativada automaticamente.</p>
        
        <div class="info-box">
            <p><i class="fas fa-lightbulb"></i> <strong>Dicas importantes:</strong></p>
            <ul>
                <li><i class="fas fa-qrcode"></i> <strong>PIX:</strong> Confirmado em até 5 minutos</li>
                <li><i class="fas fa-barcode"></i> <strong>Boleto:</strong> Pode levar até 3 dias úteis</li>
                <li><i class="fas fa-credit-card"></i> <strong>Cartão:</strong> Confirmado em até 1 hora</li>
            </ul>
        </div>
        
        <div class="btn-group">
            <a href="login.php" class="btn btn-secondary">
                <i class="fas fa-home"></i> Voltar para Login
            </a>
            <a href="cadastro.php" class="btn btn-secondary">
                <i class="fas fa-redo"></i> Tentar Novamente
            </a>
        </div>
        
    <?php elseif ($payment_status === 'approved' && !$conta_ativada): ?>
        <div class="icon pending"><i class="fas fa-clock"></i></div>
        <h1>⏳ Aguardando Confirmação</h1>
        <p>Seu pagamento foi aprovado, mas estamos aguardando a confirmação do sistema. Você receberá um email em breve quando sua conta for ativada.</p>
        
        <div class="info-box">
            <p><i class="fas fa-headset"></i> <strong>Suporte:</strong> Se o problema persistir por mais de 1 hora, entre em contato conosco.</p>
        </div>
        
        <div class="btn-group">
            <a href="login.php" class="btn btn-secondary">
                <i class="fas fa-home"></i> Voltar para Login
            </a>
            <a href="https://wa.me/5511999999999" class="btn btn-secondary" target="_blank">
                <i class="fab fa-whatsapp"></i> Contatar Suporte
            </a>
        </div>
        
    <?php else: ?>
        <div class="icon error"><i class="fas fa-times-circle"></i></div>
        <h1>❌ Pagamento Não Concluído</h1>
        <p>Ocorreu um problema com seu pagamento. Não se preocupe, você pode tentar novamente ou escolher outro método de pagamento.</p>
        
        <div class="info-box">
            <p><i class="fas fa-question-circle"></i> <strong>Possíveis causas:</strong></p>
            <ul>
                <li><i class="fas fa-times"></i> Pagamento cancelado pelo usuário</li>
                <li><i class="fas fa-bug"></i> Erro de processamento na plataforma</li>
                <li><i class="fas fa-credit-card"></i> Problema com o cartão ou meio de pagamento</li>
                <li><i class="fas fa-clock"></i> Tempo limite de pagamento excedido</li>
            </ul>
        </div>
        
        <div class="btn-group">
            <a href="cadastro.php" class="btn">
                <i class="fas fa-redo"></i> Tentar Novamente
            </a>
            <a href="https://wa.me/5511999999999" class="btn btn-secondary" target="_blank">
                <i class="fab fa-whatsapp"></i> Ajuda
            </a>
        </div>
    <?php endif; ?>
</div>

</body>
</html>