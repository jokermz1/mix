<?php
/**
 * cadastro.php - Versão DEFINITIVA CORRIGIDA
 */
declare(strict_types=1);
session_start();
require_once 'config/database.php';
require_once 'config/asaas.php';
require_once 'config/AsaasService.php';

function e(?string $s): string { 
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}

if (isset($_SESSION['usuario_id'])) { 
    header('Location: dashboard.php', true, 303); 
    exit; 
}

$db = Database::getConnection();
$error = $success = '';

// Busca os planos diretamente
$stmt = $db->query("SELECT * FROM planos WHERE ativo = 1 ORDER BY valor_mensal ASC");
$planos = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome           = trim($_POST['nome'] ?? '');
    $email          = trim($_POST['email'] ?? '');
    $cpf_cnpj       = preg_replace('/\D/', '', $_POST['cpf_cnpj'] ?? '');
    $telefone       = trim($_POST['telefone'] ?? '');
    $senha          = $_POST['senha'] ?? '';
    $senha_confirma = $_POST['senha_confirma'] ?? '';
    $plano_id       = (int)($_POST['plano_id'] ?? 0);
    $billing_type   = $_POST['billing_type'] ?? 'PIX';
    $ciclo          = $_POST['ciclo'] ?? 'MONTHLY';
    $next_due       = $_POST['next_due_date'] ?? date('Y-m-d', strtotime('+1 day'));

    if (!$nome || !$email || !$senha) {
        $error = 'Preencha todos os campos obrigatórios.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'E-mail inválido.';
    } elseif ($senha !== $senha_confirma) {
        $error = 'As senhas não conferem.';
    } elseif (strlen($senha) < 6) {
        $error = 'A senha deve ter no mínimo 6 caracteres.';
    } elseif (!$cpf_cnpj || (strlen($cpf_cnpj) !== 11 && strlen($cpf_cnpj) !== 14)) {
        $error = 'CPF ou CNPJ inválido.';
    } elseif (!$plano_id) {
        $error = 'Selecione um plano.';
    } else {
        $stmt = $db->prepare("SELECT * FROM planos WHERE id = ? AND ativo = 1");
        $stmt->execute([$plano_id]);
        $plano = $stmt->fetch();
        
        if (!$plano) { 
            $error = 'Plano inválido.'; 
        } else {
            $stmt2 = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
            $stmt2->execute([$email]);
            if ($stmt2->fetch()) { 
                $error = 'Este e-mail já está cadastrado.'; 
            } else {
                try {
                    $db->beginTransaction();
                    $hash = password_hash($senha, PASSWORD_DEFAULT);
                    $stmt3 = $db->prepare("INSERT INTO usuarios (nome, email, senha, plano_atual, ativo, cpf_cnpj, telefone, created_at, updated_at) VALUES (?,?,?,?,0,?,?,NOW(),NOW())");
                    $stmt3->execute([$nome, $email, $hash, $plano['slug'], $cpf_cnpj, $telefone]);
                    $usuario_id = (int)$db->lastInsertId();
                    $db->commit();

                    $service   = new AsaasService();
                    $resultado = $service->criarAssinatura($usuario_id, $plano_id, strtoupper($billing_type), $ciclo, $next_due);
                    $invoiceUrl = $resultado['invoiceUrl'] ?? null;
                    
                    if ($invoiceUrl) {
                        $_SESSION['pending_usuario_id'] = $usuario_id;
                        header('Location: ' . $invoiceUrl, true, 303);
                        exit;
                    }
                    $success = 'Conta criada! Verifique seu e-mail para acessar o link de pagamento.';
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    error_log('[Cadastro Asaas] ' . $e->getMessage());
                    $error = 'Erro ao processar cadastro: ' . $e->getMessage();
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Escolha seu Plano - Sistema do Advogado</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0F172A 0%, #1E3A8A 100%);
            min-height: 100vh;
            padding: 40px 20px;
            position: relative;
            overflow-x: hidden;
        }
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
        .container { max-width: 1400px; margin: 0 auto; position: relative; z-index: 2; }
        .header { text-align: center; color: white; margin-bottom: 50px; }
        .header h1 { font-size: 2.5rem; font-weight: 800; margin-bottom: 10px; }
        .header h1 i { background: rgba(255,255,255,0.2); padding: 10px; border-radius: 60px; }
        .header p { font-size: 1.2rem; opacity: 0.9; }
        .plans-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 25px; margin-bottom: 50px; }
        .plan-card {
            background: white;
            border-radius: 24px;
            padding: 25px 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1);
            border: 3px solid transparent;
            position: relative;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        .plan-card:hover { transform: translateY(-8px); box-shadow: 0 20px 30px -12px rgba(0, 0, 0, 0.25); }
        .plan-card.selected {
            border-color: #F59E0B !important;
            background: linear-gradient(white, #FFFBEB) !important;
            box-shadow: 0 25px 35px -12px rgba(245, 158, 11, 0.4) !important;
        }
        .plan-card.popular { position: relative; overflow: hidden; }
        .popular-badge {
            position: absolute;
            top: 15px;
            right: -35px;
            background: linear-gradient(90deg, #F59E0B, #EF4444);
            color: white;
            padding: 5px 40px;
            font-size: 0.7rem;
            font-weight: bold;
            transform: rotate(45deg);
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            z-index: 1;
        }
        .plan-icon { font-size: 2.5rem; margin-bottom: 10px; }
        .plan-name { font-size: 1.5rem; font-weight: 800; margin: 10px 0 5px; color: #0F172A; }
        .plan-price { font-size: 2rem; font-weight: 800; color: #1E3A8A; margin: 10px 0; }
        .plan-price span { font-size: 0.9rem; font-weight: 500; color: #64748B; }
        .plan-desc { color: #475569; margin-bottom: 20px; font-weight: 500; font-size: 0.85rem; min-height: 40px; }
        .plan-features { text-align: left; margin: 20px 0; padding-top: 15px; border-top: 1px solid #E2E8F0; }
        .plan-features li { list-style: none; padding: 6px 0; font-size: 0.8rem; color: #334155; display: flex; align-items: center; gap: 8px; }
        .plan-features i { color: #10B981; width: 18px; font-size: 0.8rem; }
        .radio-indicator { display: inline-block; width: 22px; height: 22px; border: 2px solid #CBD5E1; border-radius: 50%; background: white; transition: all 0.2s; margin-top: 10px; }
        .selected .radio-indicator { border-color: #F59E0B; background: #F59E0B; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.3); }
        .btn-continuar {
            background: linear-gradient(135deg, #1E3A8A 0%, #0F172A 100%);
            width: auto !important;
            display: inline-flex !important;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px 40px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
            border: 3px solid #F59E0B;
            transition: all 0.3s ease;
            animation: glowPulse 2s infinite;
            color: white;
            border-radius: 50px;
            font-weight: 700;
            font-size: 1rem;
            cursor: pointer;
        }
        @keyframes glowPulse {
            0% { box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2), 0 0 0 0 rgba(245, 158, 11, 0.4); border-color: #F59E0B; }
            50% { box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2), 0 0 0 8px rgba(245, 158, 11, 0.2); border-color: #FBBF24; }
            100% { box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2), 0 0 0 0 rgba(245, 158, 11, 0); border-color: #F59E0B; }
        }
        .btn-continuar:hover { background: linear-gradient(135deg, #2563EB 0%, #1E3A8A 100%); transform: translateY(-3px); animation: none; box-shadow: 0 15px 30px -8px rgba(245, 158, 11, 0.6); border-color: #FBBF24; }
        .btn-voltar-site { display: inline-flex; align-items: center; gap: 8px; background: transparent; color: #CBD5E1; border: 2px solid #475569; padding: 12px 24px; border-radius: 50px; font-weight: 600; font-size: 0.9rem; text-decoration: none; transition: all 0.3s ease; }
        .btn-voltar-site:hover { background: rgba(255, 255, 255, 0.1); color: white; border-color: #F59E0B; transform: translateY(-2px); }
        .btn-logar-conta { display: inline-flex; align-items: center; gap: 8px; background: linear-gradient(135deg, #475569 0%, #1E293B 100%); color: white; border: none; padding: 12px 24px; border-radius: 50px; font-weight: 600; font-size: 0.9rem; text-decoration: none; transition: all 0.3s ease; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15); }
        .btn-logar-conta:hover { background: linear-gradient(135deg, #64748B 0%, #334155 100%); transform: translateY(-2px); }
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.9); backdrop-filter: blur(5px); display: flex; align-items: center; justify-content: center; z-index: 1000; visibility: hidden; opacity: 0; transition: all 0.3s ease; }
        .modal-overlay.active { visibility: visible; opacity: 1; }
        .modal-container { background: white; border-radius: 32px; max-width: 550px; width: 90%; padding: 35px; position: relative; transform: translateY(20px); transition: transform 0.3s ease; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5); }
        .active .modal-container { transform: translateY(0); }
        .modal-header { text-align: center; margin-bottom: 25px; }
        .modal-header h2 { color: #0F172A; font-weight: 700; }
        .close-modal { position: absolute; top: 20px; right: 25px; font-size: 28px; cursor: pointer; color: #94A3B8; transition: color 0.2s; }
        .close-modal:hover { color: #EF4444; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #334155; }
        .form-group input, .form-group select { width: 100%; padding: 14px 16px; border: 2px solid #E2E8F0; border-radius: 16px; font-size: 1rem; transition: all 0.2s; font-family: 'Inter', sans-serif; }
        .form-group input:focus, .form-group select:focus { border-color: #F59E0B; outline: none; box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.2); }
        .row-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .senha-wrapper { position: relative; }
        .senha-wrapper i { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #64748B; }
        .billing-options { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 8px; }
        .billing-option { border: 2px solid #E2E8F0; border-radius: 16px; padding: 12px; text-align: center; cursor: pointer; transition: all 0.3s; }
        .billing-option:hover { border-color: #F59E0B; }
        .billing-option.active { border-color: #F59E0B; background: #FFFBEB; }
        .billing-option i { font-size: 1.5rem; color: #1E3A8A; margin-bottom: 5px; }
        .billing-option span { font-size: 0.8rem; font-weight: 600; color: #334155; }
        .ciclo-options { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 8px; }
        .ciclo-option { border: 2px solid #E2E8F0; border-radius: 16px; padding: 12px; text-align: center; cursor: pointer; transition: all 0.3s; }
        .ciclo-option:hover { border-color: #F59E0B; }
        .ciclo-option.active { border-color: #10B981; background: #F0FDF4; }
        .ciclo-option .label { font-weight: 700; font-size: 0.9rem; }
        .ciclo-option .desc { font-size: 0.75rem; color: #64748B; margin-top: 3px; }
        .btn-submit { width: 100%; background: linear-gradient(135deg, #1E3A8A 0%, #0F172A 100%); color: white; border: none; padding: 16px 24px; border-radius: 50px; font-weight: 700; font-size: 1rem; cursor: pointer; margin-top: 10px; transition: all 0.3s ease; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .btn-submit:hover { background: linear-gradient(135deg, #2563EB 0%, #1E3A8A 100%); transform: translateY(-2px); box-shadow: 0 12px 28px rgba(37, 99, 235, 0.3); }
        .error-message { background: #FEF2F2; color: #DC2626; padding: 12px 16px; border-radius: 16px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 0.9rem; border-left: 4px solid #DC2626; }
        .success-message { background: #F0FDF4; color: #059669; padding: 12px 16px; border-radius: 16px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; font-size: 0.9rem; border-left: 4px solid #059669; }
        .selected-plan-badge { display: inline-flex; align-items: center; gap: 8px; background: linear-gradient(135deg, #1E3A8A, #3B82F6); color: white; padding: 8px 16px; border-radius: 40px; font-size: 0.85rem; font-weight: 600; margin-bottom: 20px; }
        .login-link { text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid #E2E8F0; }
        .login-link a { color: #1E3A8A; text-decoration: none; font-weight: 700; }
        .login-link a:hover { color: #3B82F6; text-decoration: underline; }
        .section-label { font-size: 0.7rem; font-weight: 700; color: #94A3B8; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px; }
        hr.divider { border: none; border-top: 1px solid #E2E8F0; margin: 20px 0; }
        @media (max-width: 1200px) { .plans-grid { grid-template-columns: repeat(2, 1fr); gap: 20px; } }
        @media (max-width: 768px) { .plans-grid { grid-template-columns: 1fr; } .row-2 { grid-template-columns: 1fr; } .billing-options { grid-template-columns: 1fr 1fr; } .modal-container { padding: 25px; } .header h1 { font-size: 1.8rem; } }
    </style>
</head>
<body>

<?php
for ($i = 1; $i <= 30; $i++) {
    $size = rand(20, 150);
    $left = rand(0, 100);
    $duration = rand(8, 20);
    $delay = rand(0, 15);
    echo "<div class='bubble' style='width: {$size}px; height: {$size}px; left: {$left}%; animation-duration: {$duration}s; animation-delay: -{$delay}s;'></div>";
}
?>

<div class="container">
    <div class="header">
        <h1><i class="fas fa-gavel"></i> Sistema do Advogado</h1>
        <p>Escolha o plano ideal e organize seu escritório com tecnologia de ponta</p>
    </div>

    <div class="plans-grid" id="plans-grid">
        <?php 
        $icons = ['🚀', '⭐', '💎', '🏆'];
        $idx = 0;
        foreach ($planos as $p): 
            // Usa o valor diretamente do banco (já está correto: 69.90, 89.90, etc)
            $valorMensal = (float)$p['valor_mensal'];
            $valorAnual = $p['valor_anual'] ? (float)$p['valor_anual'] : 0;
            $recursos = json_decode($p['recursos'] ?? '[]', true) ?: [];
        ?>
        <div class="plan-card <?= $p['destaque'] ? 'popular' : '' ?>" 
             data-plan-id="<?= $p['id'] ?>"
             data-plan-nome="<?= e($p['nome']) ?>"
             data-plan-mensal="<?= $valorMensal ?>"
             data-plan-anual="<?= $valorAnual ?>">
            <?php if ($p['destaque']): ?>
                <div class="popular-badge">🔥 MAIS POPULAR</div>
            <?php endif; ?>
            <div class="plan-icon"><?= $icons[$idx % count($icons)] ?></div>
            <div class="plan-name"><?= e($p['nome']) ?></div>
            <div class="plan-price">R$ <?= number_format($valorMensal, 2, ',', '.') ?> <span>/mês</span></div>
            <div class="plan-desc"><?= e($p['descricao']) ?></div>
            <ul class="plan-features">
                <?php foreach ($recursos as $recurso): ?>
                <li><i class="fas fa-check-circle"></i> <?= e($recurso) ?></li>
                <?php endforeach; ?>
            </ul>
            <div><span class="radio-indicator"></span></div>
        </div>
        <?php 
        $idx++;
        endforeach; 
        ?>
    </div>

    <div style="text-align: center; margin-top: 20px;">
        <button id="openModalBtn" class="btn-continuar">
            <i class="fas fa-rocket"></i> Continuar e preencher dados
        </button>
        
        <div style="margin-top: 20px; display: flex; gap: 15px; justify-content: center; flex-wrap: wrap;">
            <a href="https://sistemadoadvogado.com.br/" class="btn-voltar-site" target="_blank">
                <i class="fas fa-arrow-left"></i> Voltar ao site
            </a>
            <a href="login.php" class="btn-logar-conta">
                <i class="fas fa-sign-in-alt"></i> Já tenho conta
            </a>
        </div>
    </div>

    <div id="modalCadastro" class="modal-overlay">
        <div class="modal-container">
            <span class="close-modal">&times;</span>
            <div class="modal-header">
                <h2><i class="fas fa-user-plus"></i> Criar sua conta</h2>
                <p style="color: #475569;">Preencha os dados para ativar seu plano</p>
            </div>
            
            <?php if ($error): ?>
                <div class="error-message"><i class="fas fa-exclamation-circle"></i> <?= e($error) ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="success-message"><i class="fas fa-check-circle"></i> <?= e($success) ?></div>
            <?php endif; ?>
            
            <div id="selected-plan-badge" class="selected-plan-badge" style="display:none">
                <i class="fas fa-crown"></i> <span id="badge-text">Plano selecionado</span>
            </div>

            <form method="POST" id="form-cadastro">
                <input type="hidden" name="plano_id" id="plano_id" value="">
                <input type="hidden" name="billing_type" id="billing_type_input" value="PIX">
                <input type="hidden" name="ciclo" id="ciclo_input" value="MONTHLY">
                <input type="hidden" name="next_due_date" id="next_due_date" value="<?= date('Y-m-d', strtotime('+1 day')) ?>">

                <p class="section-label"><i class="fas fa-user"></i> Dados pessoais</p>
                <div class="form-group">
                    <label>Nome completo *</label>
                    <input type="text" name="nome" required placeholder="Ex: Dr. João Silva" value="<?= e($_POST['nome'] ?? '') ?>">
                </div>
                
                <div class="row-2">
                    <div class="form-group">
                        <label>E-mail profissional *</label>
                        <input type="email" name="email" required placeholder="contato@escritorio.com" value="<?= e($_POST['email'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>CPF ou CNPJ *</label>
                        <input type="text" name="cpf_cnpj" id="cpf_cnpj" required placeholder="000.000.000-00" maxlength="18" value="<?= e($_POST['cpf_cnpj'] ?? '') ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Telefone</label>
                    <input type="tel" name="telefone" placeholder="(11) 99999-9999" value="<?= e($_POST['telefone'] ?? '') ?>">
                </div>
                
                <div class="row-2">
                    <div class="form-group">
                        <label>Senha *</label>
                        <div class="senha-wrapper">
                            <input type="password" name="senha" id="senha" required placeholder="Mínimo 6 caracteres">
                            <i class="far fa-eye" id="toggleSenha"></i>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Confirmar senha *</label>
                        <div class="senha-wrapper">
                            <input type="password" name="senha_confirma" id="confirmar_senha" required>
                            <i class="far fa-eye" id="toggleConfirmar"></i>
                        </div>
                    </div>
                </div>

                <hr class="divider">
                <p class="section-label"><i class="fas fa-credit-card"></i> Forma de pagamento</p>
                <div class="billing-options">
                    <div class="billing-option active" data-billing="PIX" onclick="selectBilling('PIX',this)">
                        <i class="fas fa-qrcode"></i><span>PIX</span>
                    </div>
                    <div class="billing-option" data-billing="BOLETO" onclick="selectBilling('BOLETO',this)">
                        <i class="fas fa-barcode"></i><span>Boleto</span>
                    </div>
                    <div class="billing-option" data-billing="CREDIT_CARD" onclick="selectBilling('CREDIT_CARD',this)">
                        <i class="fas fa-credit-card"></i><span>Cartão</span>
                    </div>
                </div>

                <hr class="divider">
                <p class="section-label"><i class="fas fa-calendar-alt"></i> Periodicidade</p>
                <div class="ciclo-options">
                    <div class="ciclo-option active" onclick="selectCiclo('MONTHLY',this)">
                        <div class="label">Mensal</div>
                        <div class="desc">Cobrança a cada mês</div>
                    </div>
                    <div class="ciclo-option" onclick="selectCiclo('YEARLY',this)">
                        <div class="label">Anual</div>
                        <div class="desc" id="desc-anual">Cobrança única/ano</div>
                    </div>
                </div>

                <div class="form-group" style="margin-top: 18px">
                    <label>Data da primeira cobrança *</label>
                    <input type="date" id="next_due_ui" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" min="<?= date('Y-m-d') ?>">
                </div>

                <button type="submit" class="btn-submit" id="btn-submit">
                    <i class="fas fa-lock"></i> Criar conta e ir para pagamento
                </button>
            </form>
            
            <div class="login-link">
                <p>Já tem conta? <a href="login.php">Acessar sistema</a></p>
            </div>
        </div>
    </div>
</div>

<script>
let selectedPlanId = null;

function selectPlan(id, nome, mensal, anual) {
    selectedPlanId = id;
    document.getElementById('plano_id').value = id;
    
    // Remove selected de todos os cards
    document.querySelectorAll('.plan-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    // Adiciona selected ao card clicado
    const card = document.querySelector('.plan-card[data-plan-id="' + id + '"]');
    if (card) {
        card.classList.add('selected');
    }
    
    // Mostra badge
    const badge = document.getElementById('selected-plan-badge');
    if (badge) {
        badge.style.display = 'inline-flex';
        document.getElementById('badge-text').innerHTML = nome + ' — R$ ' + mensal.toFixed(2).replace('.', ',') + '/mês';
    }
}

function selectBilling(type, element) {
    document.getElementById('billing_type_input').value = type;
    document.querySelectorAll('.billing-option').forEach(opt => opt.classList.remove('active'));
    element.classList.add('active');
}

function selectCiclo(ciclo, element) {
    document.getElementById('ciclo_input').value = ciclo;
    document.querySelectorAll('.ciclo-option').forEach(opt => opt.classList.remove('active'));
    element.classList.add('active');
}

// Evento de clique nos cards
document.querySelectorAll('.plan-card').forEach(card => {
    card.addEventListener('click', (e) => {
        const id = card.getAttribute('data-plan-id');
        const nome = card.getAttribute('data-plan-nome');
        const mensal = parseFloat(card.getAttribute('data-plan-mensal'));
        const anual = parseFloat(card.getAttribute('data-plan-anual'));
        
        if (id && nome && !isNaN(mensal)) {
            selectPlan(id, nome, mensal, anual);
        }
    });
});

// Máscara CPF/CNPJ
document.getElementById('cpf_cnpj').addEventListener('input', function() {
    let v = this.value.replace(/\D/g, '');
    if (v.length <= 11) {
        v = v.replace(/(\d{3})(\d)/, '$1.$2');
        v = v.replace(/(\d{3})(\d)/, '$1.$2');
        v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    } else {
        v = v.replace(/^(\d{2})(\d)/, '$1.$2');
        v = v.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
        v = v.replace(/\.(\d{3})(\d)/, '.$1/$2');
        v = v.replace(/(\d{4})(\d)/, '$1-$2');
    }
    this.value = v;
});

// Data da primeira cobrança
document.getElementById('next_due_ui').addEventListener('change', function() {
    document.getElementById('next_due_date').value = this.value;
});

// Toggle das senhas
function setupPasswordToggle(toggleId, inputId) {
    const toggle = document.getElementById(toggleId);
    const input = document.getElementById(inputId);
    if (toggle && input) {
        toggle.addEventListener('click', function() {
            const type = input.type === 'password' ? 'text' : 'password';
            input.type = type;
            this.classList.toggle('fa-eye');
            this.classList.toggle('fa-eye-slash');
        });
    }
}
setupPasswordToggle('toggleSenha', 'senha');
setupPasswordToggle('toggleConfirmar', 'confirmar_senha');

// Modal
const modal = document.getElementById('modalCadastro');
const openBtn = document.getElementById('openModalBtn');
const closeBtn = document.querySelector('.close-modal');

openBtn?.addEventListener('click', () => modal.classList.add('active'));
closeBtn?.addEventListener('click', () => modal.classList.remove('active'));
modal?.addEventListener('click', (e) => { if (e.target === modal) modal.classList.remove('active'); });

// Validação do formulário
document.getElementById('form-cadastro').addEventListener('submit', function(e) {
    const planoId = document.getElementById('plano_id').value;
    if (!planoId) {
        e.preventDefault();
        alert('Por favor, selecione um plano antes de continuar.');
        modal.classList.remove('active');
        document.getElementById('plans-grid').scrollIntoView({ behavior: 'smooth' });
        return;
    }
    
    const senha = document.getElementById('senha').value;
    const confirmar = document.getElementById('confirmar_senha').value;
    
    if (senha !== confirmar) {
        e.preventDefault();
        alert('As senhas não conferem!');
        return;
    }
    
    if (senha.length < 6) {
        e.preventDefault();
        alert('A senha deve ter no mínimo 6 caracteres!');
        return;
    }
    
    const btn = document.getElementById('btn-submit');
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processando...';
    btn.disabled = true;
});

// Seleciona o primeiro plano automaticamente
document.addEventListener('DOMContentLoaded', function() {
    const firstCard = document.querySelector('.plan-card');
    if (firstCard) {
        const id = firstCard.getAttribute('data-plan-id');
        const nome = firstCard.getAttribute('data-plan-nome');
        const mensal = parseFloat(firstCard.getAttribute('data-plan-mensal'));
        const anual = parseFloat(firstCard.getAttribute('data-plan-anual'));
        if (id && nome && !isNaN(mensal)) {
            selectPlan(id, nome, mensal, anual);
        }
    }
});
</script>

</body>
</html>