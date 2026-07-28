<?php
/**
 * sistema/minha_assinatura.php
 * Página do usuário para visualizar e gerenciar sua assinatura Asaas.
 */
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'config/auth.php';
require_once 'config/asaas.php';
require_once 'config/AsaasService.php';

$db         = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];

// Busca assinatura ativa
$stmt = $db->prepare("
    SELECT a.*, p.nome as plano_nome, p.valor_mensal, p.valor_anual, p.slug as plano_slug,
           p.recursos, p.limite_clientes, p.limite_processos
    FROM assinaturas a
    JOIN planos p ON a.plano_id = p.id
    WHERE a.usuario_id = ?
    ORDER BY a.id DESC LIMIT 1
");
$stmt->execute([$usuario_id]);
$assinatura = $stmt->fetch();

// Busca usuário
$u = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
$u->execute([$usuario_id]);
$usuario = $u->fetch();

// Ação: cancelar
$msg_success = $msg_error = '';
if (isset($_POST['acao'])) {
    if ($_POST['acao'] === 'cancelar' && $assinatura) {
        try {
            $service = new AsaasService();
            $service->cancelarPorId((int) $assinatura['id']);
            $msg_success = 'Assinatura cancelada com sucesso. Seu acesso permanece até o vencimento.';
            header('Location: minha_assinatura.php?msg=cancelada');
            exit;
        } catch (Throwable $e) {
            $msg_error = 'Erro ao cancelar: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['msg'])) {
    $msgs = ['cancelada' => 'Assinatura cancelada com sucesso.', 'renovada' => 'Assinatura renovada!'];
    $msg_success = $msgs[$_GET['msg']] ?? '';
}

// Busca cobranças
$cobrancas = [];
if ($assinatura && !empty($assinatura['asaas_id'])) {
    try {
        $service   = new AsaasService();
        $cobrancas = $service->buscarCobrancas($assinatura['asaas_id'], 6)['data'] ?? [];
    } catch (Throwable) {}
}

// Todos os planos para upgrade
$planos = $db->query("SELECT * FROM planos WHERE ativo = 1 ORDER BY valor_mensal ASC")->fetchAll();

$statusLabel = [
    'ativa'     => ['Ativa', 'success'],
    'pendente'  => ['Pendente', 'warning'],
    'trial'     => ['Trial', 'info'],
    'cancelada' => ['Cancelada', 'danger'],
    'expirada'  => ['Expirada', 'danger'],
];
$statusInfo = $statusLabel[$assinatura['status'] ?? ''] ?? [$assinatura['status'] ?? 'N/D', 'secondary'];

$paymentLabels = ['PIX' => 'PIX', 'BOLETO' => 'Boleto Bancário', 'CREDIT_CARD' => 'Cartão de Crédito'];
$cicloLabels   = ['MONTHLY' => 'Mensal', 'YEARLY' => 'Anual', 'QUARTERLY' => 'Trimestral'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minha Assinatura — AdvSystem</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Inter',sans-serif;background:#f5f7fa}
        .main-content{margin-left:280px;padding:24px 30px;min-height:100vh}
        @media(max-width:1024px){.main-content{margin-left:80px}}
        @media(max-width:768px){.main-content{margin-left:0;padding:16px}}
        .top-bar{display:flex;justify-content:space-between;align-items:center;padding:12px 20px;background:#fff;border-radius:12px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
        .toggle-sidebar{cursor:pointer;font-size:20px;color:#4b5563}
        .user-menu{display:flex;align-items:center;gap:12px;font-size:.9rem;color:#374151}
        .user-avatar{width:38px;height:38px;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-size:.9rem}
        .page-header{margin-bottom:24px}
        .page-title{font-size:1.6rem;font-weight:700;color:#1f2937}
        .page-subtitle{color:#6b7280;font-size:.9rem;margin-top:4px}
        .grid-2{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px}
        @media(max-width:900px){.grid-2{grid-template-columns:1fr}}
        .card{background:#fff;border-radius:16px;padding:24px;box-shadow:0 1px 4px rgba(0,0,0,.08)}
        .card-title{font-size:1rem;font-weight:700;color:#1f2937;margin-bottom:18px;display:flex;align-items:center;gap:8px}
        .card-title i{color:#667eea}
        .status-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:20px;font-size:.85rem;font-weight:600}
        .status-success{background:#d1fae5;color:#059669}
        .status-warning{background:#fef3c7;color:#d97706}
        .status-danger{background:#fee2e2;color:#dc2626}
        .status-info{background:#dbeafe;color:#2563eb}
        .status-secondary{background:#f3f4f6;color:#6b7280}
        .info-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid #f3f4f6}
        .info-row:last-child{border:none}
        .info-label{font-size:.88rem;color:#6b7280}
        .info-value{font-size:.92rem;font-weight:600;color:#1f2937}
        .plan-hero{background:linear-gradient(135deg,#667eea,#764ba2);border-radius:16px;padding:28px;color:#fff;margin-bottom:24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:16px}
        .plan-hero-name{font-size:1.8rem;font-weight:800}
        .plan-hero-price{font-size:2.5rem;font-weight:800}
        .plan-hero-price small{font-size:1rem;font-weight:400;opacity:.8}
        .plan-limits{display:flex;gap:20px;flex-wrap:wrap}
        .limit-item{text-align:center}
        .limit-value{font-size:1.8rem;font-weight:700}
        .limit-label{font-size:.8rem;opacity:.8}
        .btn{display:inline-flex;align-items:center;gap:8px;padding:10px 20px;border-radius:10px;border:none;cursor:pointer;font-weight:600;font-size:.9rem;text-decoration:none;transition:.3s}
        .btn-primary{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff}
        .btn-danger{background:#ef4444;color:#fff}
        .btn-outline{background:transparent;border:2px solid #667eea;color:#667eea}
        .btn:hover{opacity:.9;transform:translateY(-1px)}
        .btn-sm{padding:7px 14px;font-size:.82rem}
        .actions-row{display:flex;gap:12px;flex-wrap:wrap;margin-top:20px}
        .cobrancas-table{width:100%;border-collapse:collapse}
        .cobrancas-table th,.cobrancas-table td{padding:10px 12px;text-align:left;font-size:.88rem;border-bottom:1px solid #f3f4f6}
        .cobrancas-table th{color:#6b7280;font-weight:600;background:#f9fafb}
        .payment-status{display:inline-block;padding:3px 10px;border-radius:12px;font-size:.78rem;font-weight:600}
        .ps-CONFIRMED,.ps-RECEIVED{background:#d1fae5;color:#059669}
        .ps-PENDING{background:#fef3c7;color:#d97706}
        .ps-OVERDUE{background:#fee2e2;color:#dc2626}
        .ps-REFUNDED{background:#dbeafe;color:#2563eb}
        .empty-state{text-align:center;padding:40px;color:#9ca3af}
        .empty-state i{font-size:3rem;margin-bottom:12px;display:block}
        .alert{padding:12px 16px;border-radius:12px;margin-bottom:20px;display:flex;align-items:center;gap:10px;font-size:.9rem}
        .alert-success{background:#d1fae5;color:#059669}
        .alert-danger{background:#fee2e2;color:#dc2626}
        .upgrade-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
        .upgrade-card{border:2px solid #e5e7eb;border-radius:14px;padding:18px;cursor:pointer;transition:.3s;text-align:center}
        .upgrade-card:hover{border-color:#667eea;transform:translateY(-3px)}
        .upgrade-card.current{border-color:#10b981;background:#f0fdf4}
        .upgrade-name{font-weight:700;color:#1f2937;margin-bottom:4px}
        .upgrade-price{color:#667eea;font-weight:700;font-size:1.2rem}
        .upgrade-price small{color:#6b7280;font-weight:400;font-size:.8rem}
        .modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center}
        .modal.open{display:flex}
        .modal-box{background:#fff!important;color:#1f2937!important;border-radius:20px;padding:32px;max-width:440px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,.3)}
        .modal-box *{color:inherit}
        .modal-box h3{font-size:1.2rem;font-weight:700;margin-bottom:12px;color:#1f2937!important}
        .modal-box p{color:#6b7280!important;margin-bottom:20px;font-size:.9rem}
        .modal-actions{display:flex;gap:12px;justify-content:flex-end}
    </style>
</head>
<body>
<?php include 'sidebar.php'; ?>
<div class="main-content">
    <div class="top-bar">
        <div class="toggle-sidebar" onclick="toggleSidebar()"><i class="fas fa-bars"></i></div>
        <div class="user-menu">
            <span><?= htmlspecialchars($_SESSION['usuario_nome'] ?? '') ?></span>
            <div class="user-avatar"><i class="fas fa-user"></i></div>
        </div>
    </div>

    <div class="page-header">
        <h1 class="page-title"><i class="fas fa-credit-card" style="color:#667eea"></i> Minha Assinatura</h1>
        <p class="page-subtitle">Gerencie seu plano e histórico de pagamentos</p>
    </div>

    <?php if ($msg_success): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i><?= htmlspecialchars($msg_success) ?></div><?php endif; ?>
    <?php if ($msg_error): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i><?= htmlspecialchars($msg_error) ?></div><?php endif; ?>

    <?php if ($assinatura): ?>
    <!-- Hero do plano -->
    <div class="plan-hero">
        <div>
            <div style="font-size:.85rem;opacity:.8;margin-bottom:4px">Plano atual</div>
            <div class="plan-hero-name"><?= htmlspecialchars($assinatura['plano_nome']) ?></div>
            <div style="margin-top:10px">
                <span class="status-badge status-<?= $statusInfo[1] ?>">
                    <i class="fas fa-circle" style="font-size:.5rem"></i> <?= $statusInfo[0] ?>
                </span>
            </div>
        </div>
        <div style="text-align:right">
            <div class="plan-hero-price">
                R$ <?= number_format($assinatura['valor_mensal'],2,',','.') ?> <small>/mês</small>
            </div>
            <?php if (!empty($assinatura['proxima_cobranca'])): ?>
            <div style="font-size:.85rem;opacity:.8;margin-top:6px">
                Próxima cobrança: <?= date('d/m/Y', strtotime($assinatura['proxima_cobranca'])) ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="plan-limits">
            <div class="limit-item">
                <div class="limit-value"><?= $assinatura['limite_clientes'] >= 99999 ? '∞' : $assinatura['limite_clientes'] ?></div>
                <div class="limit-label">Clientes</div>
            </div>
            <div class="limit-item">
                <div class="limit-value"><?= $assinatura['limite_processos'] >= 99999 ? '∞' : $assinatura['limite_processos'] ?></div>
                <div class="limit-label">Processos</div>
            </div>
        </div>
    </div>

    <div class="grid-2">
        <!-- Detalhes da assinatura -->
        <div class="card">
            <div class="card-title"><i class="fas fa-info-circle"></i> Detalhes da Assinatura</div>
            <div class="info-row">
                <span class="info-label">Forma de pagamento</span>
                <span class="info-value"><?= $paymentLabels[$assinatura['forma_pagamento']] ?? $assinatura['forma_pagamento'] ?? '—' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Ciclo</span>
                <span class="info-value"><?= $cicloLabels[$assinatura['ciclo']] ?? $assinatura['ciclo'] ?? '—' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Data de início</span>
                <span class="info-value"><?= $assinatura['data_inicio'] ? date('d/m/Y', strtotime($assinatura['data_inicio'])) : '—' ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Vencimento atual</span>
                <span class="info-value"><?= $assinatura['data_vencimento'] ? date('d/m/Y', strtotime($assinatura['data_vencimento'])) : '—' ?></span>
            </div>
            <?php if (!empty($assinatura['total_pago']) && $assinatura['total_pago'] > 0): ?>
            <div class="info-row">
                <span class="info-label">Total pago</span>
                <span class="info-value">R$ <?= number_format($assinatura['total_pago'],2,',','.') ?></span>
            </div>
            <?php endif; ?>

            <div class="actions-row">
                <?php if (!empty($assinatura['invoice_url'])): ?>
                <a href="<?= htmlspecialchars($assinatura['invoice_url']) ?>" target="_blank" class="btn btn-primary btn-sm">
                    <i class="fas fa-external-link-alt"></i> Link de pagamento
                </a>
                <?php endif; ?>
                <?php if (in_array($assinatura['status'], ['ativa','pendente'])): ?>
                <button class="btn btn-danger btn-sm" onclick="confirmarCancelamento()">
                    <i class="fas fa-times-circle"></i> Cancelar assinatura
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Dados do titular -->
        <div class="card">
            <div class="card-title"><i class="fas fa-user"></i> Dados do Titular</div>
            <div class="info-row"><span class="info-label">Nome</span><span class="info-value"><?= htmlspecialchars($usuario['nome'] ?? '') ?></span></div>
            <div class="info-row"><span class="info-label">E-mail</span><span class="info-value"><?= htmlspecialchars($usuario['email'] ?? '') ?></span></div>
            <div class="info-row"><span class="info-label">CPF/CNPJ</span><span class="info-value"><?= htmlspecialchars($usuario['cpf_cnpj'] ?? '—') ?></span></div>
            <div class="info-row"><span class="info-label">Plano atual</span><span class="info-value"><?= htmlspecialchars($usuario['plano_atual'] ?? '') ?></span></div>
            <?php if (!empty($assinatura['asaas_id'])): ?>
            <div class="info-row">
                <span class="info-label">ID Asaas</span>
                <span class="info-value" style="font-size:.75rem;color:#9ca3af"><?= htmlspecialchars($assinatura['asaas_id']) ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Histórico de cobranças -->
    <div class="card" style="margin-bottom:24px">
        <div class="card-title"><i class="fas fa-history"></i> Histórico de Cobranças</div>
        <?php if ($cobrancas): ?>
        <table class="cobrancas-table">
            <thead>
                <tr><th>Vencimento</th><th>Pagamento</th><th>Valor</th><th>Tipo</th><th>Status</th><th>Link</th></tr>
            </thead>
            <tbody>
                <?php foreach ($cobrancas as $c): ?>
                <tr>
                    <td><?= date('d/m/Y', strtotime($c['dueDate'] ?? '')) ?></td>
                    <td><?= !empty($c['paymentDate']) ? date('d/m/Y', strtotime($c['paymentDate'])) : '—' ?></td>
                    <td>R$ <?= number_format($c['value'] ?? 0, 2, ',', '.') ?></td>
                    <td><?= $paymentLabels[$c['billingType']] ?? $c['billingType'] ?? '—' ?></td>
                    <td>
                        <span class="payment-status ps-<?= $c['status'] ?? 'PENDING' ?>">
                            <?= match($c['status'] ?? '') { 'CONFIRMED','RECEIVED' => 'Pago', 'PENDING' => 'Pendente', 'OVERDUE' => 'Vencido', 'REFUNDED' => 'Devolvido', default => $c['status'] ?? 'N/D' } ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($c['invoiceUrl'])): ?>
                        <a href="<?= htmlspecialchars($c['invoiceUrl']) ?>" target="_blank" style="color:#667eea;font-size:.85rem"><i class="fas fa-external-link-alt"></i></a>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <div class="empty-state"><i class="fas fa-receipt"></i>Nenhuma cobrança encontrada.</div>
        <?php endif; ?>
    </div>

    <?php else: ?>
    <!-- Sem assinatura -->
    <div class="card" style="text-align:center;padding:50px">
        <i class="fas fa-crown" style="font-size:3.5rem;color:#667eea;margin-bottom:16px;display:block"></i>
        <h2 style="color:#1f2937;margin-bottom:10px">Nenhuma assinatura ativa</h2>
        <p style="color:#6b7280;margin-bottom:24px">Escolha um plano para começar a usar todos os recursos do sistema.</p>
        <a href="../cadastro.php" class="btn btn-primary"><i class="fas fa-rocket"></i> Ver planos disponíveis</a>
    </div>
    <?php endif; ?>

    <!-- Upgrade de plano -->
    <?php if ($assinatura): ?>
    <div class="card">
        <div class="card-title"><i class="fas fa-arrow-up"></i> Alterar / Fazer Upgrade de Plano</div>
        <p style="color:#6b7280;font-size:.9rem;margin-bottom:16px">
            Ao alterar o plano, a assinatura atual é cancelada no Asaas e uma nova é criada com o próximo vencimento calculado pelo novo plano.
        </p>
        <div class="upgrade-grid">
            <?php foreach ($planos as $p):
                $atual = ($p['id'] === ($assinatura['plano_id'] ?? 0));
                $isUpgrade = (float)$p['valor_mensal'] > (float)($assinatura['valor_mensal'] ?? 0);
            ?>
            <div class="upgrade-card <?= $atual ? 'current' : '' ?>"
                 style="<?= !$atual ? 'cursor:pointer' : '' ?>"
                 onclick="<?= !$atual ? "abrirUpgrade({$p['id']}, '" . htmlspecialchars($p['nome'], ENT_QUOTES) . "', " . (float)$p['valor_mensal'] . ", " . (float)($assinatura['valor_mensal'] ?? 0) . ")" : '' ?>">
                <?php if ($atual): ?>
                <div style="color:#10b981;font-size:.73rem;font-weight:700;margin-bottom:5px"><i class="fas fa-check-circle"></i> Plano atual</div>
                <?php elseif ($isUpgrade): ?>
                <div style="color:#667eea;font-size:.73rem;font-weight:700;margin-bottom:5px"><i class="fas fa-arrow-up"></i> Upgrade</div>
                <?php else: ?>
                <div style="color:#f59e0b;font-size:.73rem;font-weight:700;margin-bottom:5px"><i class="fas fa-arrow-down"></i> Downgrade</div>
                <?php endif; ?>
                <div class="upgrade-name"><?= htmlspecialchars($p['nome']) ?></div>
                <div class="upgrade-price">R$ <?= number_format((float)$p['valor_mensal'],2,',','.') ?><small>/mês</small></div>
                <?php if (!$atual): ?>
                <div style="margin-top:8px">
                    <span style="display:inline-block;padding:4px 10px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border-radius:8px;font-size:.75rem;font-weight:600">
                        Selecionar
                    </span>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal cancelamento -->
<div class="modal" id="modal-cancelar">
    <div class="modal-box">
        <h3><i class="fas fa-exclamation-triangle" style="color:#ef4444"></i> Cancelar Assinatura</h3>
        <p>Tem certeza que deseja cancelar sua assinatura? Seu acesso permanecerá ativo até a data de vencimento atual.</p>
        <div class="modal-actions">
            <button class="btn btn-outline btn-sm" onclick="fecharModal('modal-cancelar')">Manter assinatura</button>
            <form method="POST" style="display:inline">
                <input type="hidden" name="acao" value="cancelar">
                <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-times"></i> Confirmar cancelamento</button>
            </form>
        </div>
    </div>
</div>

<!-- Modal upgrade -->
<div class="modal" id="modal-upgrade">
    <div class="modal-box" style="max-width:440px;background:#fff!important;color:#1f2937!important">
        <h3 style="color:#1f2937"><i class="fas fa-arrow-up" style="color:#667eea"></i> Alterar Plano</h3>

        <!-- Info de diferença -->
        <div id="upgrade-info" style="padding:12px 14px;border-radius:11px;margin-bottom:16px;font-size:.88rem"></div>

        <form method="POST" action="api/assinatura.php" id="form-upgrade">
            <input type="hidden" name="acao" value="upgrade">
            <input type="hidden" name="plano_id" id="upgrade-plano-id">

            <div style="margin-bottom:14px">
                <label style="display:block;margin-bottom:6px;font-size:.85rem;font-weight:600;color:#374151">Forma de Pagamento</label>
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">
                    <label style="border:2px solid #667eea;background:#f0f4ff;border-radius:10px;padding:10px 6px;text-align:center;cursor:pointer;font-size:.78rem;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:4px">
                        <input type="radio" name="billing_type" value="PIX" checked style="accent-color:#667eea">
                        <i class="fas fa-qrcode" style="color:#667eea;font-size:1.2rem"></i> PIX
                    </label>
                    <label style="border:2px solid #e5e7eb;border-radius:10px;padding:10px 6px;text-align:center;cursor:pointer;font-size:.78rem;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:4px">
                        <input type="radio" name="billing_type" value="BOLETO" style="accent-color:#667eea">
                        <i class="fas fa-barcode" style="color:#667eea;font-size:1.2rem"></i> Boleto
                    </label>
                    <label style="border:2px solid #e5e7eb;border-radius:10px;padding:10px 6px;text-align:center;cursor:pointer;font-size:.78rem;font-weight:600;display:flex;flex-direction:column;align-items:center;gap:4px">
                        <input type="radio" name="billing_type" value="CREDIT_CARD" style="accent-color:#667eea">
                        <i class="fas fa-credit-card" style="color:#667eea;font-size:1.2rem"></i> Cartão
                    </label>
                </div>
            </div>

            <div style="background:#fef3c7;border-radius:10px;padding:10px 14px;font-size:.82rem;color:#92400e;margin-bottom:16px">
                <i class="fas fa-info-circle"></i>
                A assinatura atual será cancelada e uma nova será criada no Asaas com o plano selecionado. Você receberá o link de pagamento.
            </div>

            <div class="modal-actions">
                <button type="button" class="btn btn-outline btn-sm" onclick="fecharModal('modal-upgrade')">Cancelar</button>
                <button type="submit" class="btn btn-primary btn-sm" id="btn-upgrade-submit">
                    <i class="fas fa-check"></i> Confirmar e gerar cobrança
                </button>
            </div>
        </form>

        <!-- Resultado após upgrade -->
        <div id="upgrade-result" style="display:none;text-align:center;padding:16px 0">
            <div style="font-size:2.5rem;margin-bottom:8px">🎉</div>
            <p style="font-weight:700;color:#059669;margin-bottom:6px">Plano alterado!</p>
            <p style="font-size:.85rem;color:#6b7280;margin-bottom:14px">Sua nova assinatura foi criada no Asaas.</p>
            <a id="upgrade-invoice-link" href="#" target="_blank"
               style="display:inline-flex;align-items:center;gap:6px;padding:10px 20px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border-radius:10px;font-weight:600;text-decoration:none;font-size:.9rem">
                <i class="fas fa-external-link-alt"></i> Ir para o pagamento
            </a>
            <div style="margin-top:10px">
                <a href="minha_assinatura.php" style="color:#667eea;font-size:.82rem">Atualizar página</a>
            </div>
        </div>
    </div>
</div>

<script>
function toggleSidebar(){var s=document.querySelector('.sidebar');if(s){s.classList.toggle('collapsed');localStorage.setItem('sidebarCollapsed',s.classList.contains('collapsed'));}}
document.addEventListener('DOMContentLoaded',function(){var s=document.querySelector('.sidebar');if(s&&localStorage.getItem('sidebarCollapsed')==='true')s.classList.add('collapsed');});
function confirmarCancelamento(){document.getElementById('modal-cancelar').classList.add('open');}
function fecharModal(id){document.getElementById(id).classList.remove('open');}

function abrirUpgrade(planoId, nome, precoNovo, precoAtual) {
    document.getElementById('upgrade-plano-id').value = planoId;
    document.getElementById('upgrade-result').style.display = 'none';
    document.getElementById('form-upgrade').style.display = 'block';

    var diff = precoNovo - precoAtual;
    var info = document.getElementById('upgrade-info');

    if (diff > 0) {
        info.style.background = '#d1fae5';
        info.style.color = '#059669';
        info.innerHTML = '<i class="fas fa-arrow-up"></i> <strong>Upgrade para ' + nome + '</strong> — R$ '
            + precoNovo.toFixed(2).replace('.',',') + '/mês. '
            + 'Diferença pró-rata: ≈ R$ ' + diff.toFixed(2).replace('.',',');
    } else if (diff < 0) {
        info.style.background = '#fef3c7';
        info.style.color = '#92400e';
        info.innerHTML = '<i class="fas fa-arrow-down"></i> <strong>Downgrade para ' + nome + '</strong> — R$ '
            + precoNovo.toFixed(2).replace('.',',') + '/mês. O novo valor será cobrado no próximo ciclo.';
    } else {
        info.style.background = '#dbeafe';
        info.style.color = '#1d4ed8';
        info.innerHTML = '<i class="fas fa-exchange-alt"></i> Alterar para <strong>' + nome + '</strong> — mesmo valor.';
    }

    document.getElementById('modal-upgrade').classList.add('open');
}

// Upgrade via AJAX
document.getElementById('form-upgrade').addEventListener('submit', function(e) {
    e.preventDefault();
    var btn = document.getElementById('btn-upgrade-submit');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processando...';

    var planoId = document.getElementById('upgrade-plano-id').value;
    var billing = document.querySelector('input[name="billing_type"]:checked').value;

    fetch('api/assinatura.php?acao=upgrade', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'acao=upgrade&plano_id=' + planoId + '&billing_type=' + billing
    })
    .then(function(r){ return r.json(); })
    .then(function(data) {
        if (data.success) {
            document.getElementById('form-upgrade').style.display = 'none';
            document.getElementById('upgrade-result').style.display = 'block';
            var lnk = document.getElementById('upgrade-invoice-link');
            if (data.invoice_url) {
                lnk.href = data.invoice_url;
                lnk.style.display = 'inline-flex';
                setTimeout(function(){ window.open(data.invoice_url, '_blank'); }, 1500);
            } else {
                lnk.style.display = 'none';
            }
        } else {
            alert(data.message || 'Erro ao alterar plano.');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-check"></i> Confirmar e gerar cobrança';
        }
    })
    .catch(function(){
        alert('Erro de conexão. Tente novamente.');
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-check"></i> Confirmar e gerar cobrança';
    });
});

window.onclick=function(e){if(e.target.classList.contains('modal'))e.target.classList.remove('open');}
</script>
</body>
</html>
