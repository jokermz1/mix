<?php
session_start();
if (!isset($_SESSION['usuario_id'])) { header('Location: ../login.php'); exit; }
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
if (file_exists(__DIR__ . '/../config/asaas.php')) {
    require_once __DIR__ . '/../config/asaas.php';
    require_once __DIR__ . '/../config/AsaasService.php';
}
if (!isSuperAdmin()) { header('Location: ../dashboard.php'); exit; }

$db  = Database::getConnection();
$msg = $_GET['msg'] ?? '';

// Garante coluna dias_vencimento
try { $db->exec("ALTER TABLE planos ADD COLUMN IF NOT EXISTS dias_vencimento int(11) NOT NULL DEFAULT 3"); } catch (Throwable) {}

// ── Actions POST ──────────────────────────────────────────
$acao = $_POST['acao'] ?? '';

// Excluir plano
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $db->prepare("DELETE FROM planos WHERE id = ?")->execute([(int)$_GET['delete']]);
    header('Location: plans.php?msg=' . urlencode('✅ Plano excluído.'));
    exit;
}

// Cancelar assinatura
if ($acao === 'cancelar_ass') {
    $id = (int)$_POST['ass_id'];
    try {
        $service = new AsaasService();
        $service->cancelarPorId($id);
        $msg = '✅ Assinatura cancelada.';
    } catch (Throwable $e) { $msg = '❌ ' . $e->getMessage(); }
}

// Ativar assinatura manualmente
if ($acao === 'ativar_manual') {
    $id   = (int)$_POST['ass_id'];
    $venc = $_POST['data_vencimento'] ?? date('Y-m-d', strtotime('+30 days'));
    $db->prepare("UPDATE assinaturas SET status='ativa',data_vencimento=?,proxima_cobranca=?,updated_at=NOW() WHERE id=?")->execute([$venc,$venc,$id]);
    $st = $db->prepare("SELECT a.plano_id, a.usuario_id, p.slug FROM assinaturas a JOIN planos p ON a.plano_id=p.id WHERE a.id=?");
    $st->execute([$id]);
    $ass = $st->fetch();
    if ($ass) $db->prepare("UPDATE usuarios SET ativo=1,plano_atual=?,proxima_cobranca=? WHERE id=?")->execute([$ass['slug'],$venc,$ass['usuario_id']]);
    $msg = '✅ Assinatura ativada manualmente.';
}

// Gerar novo link de pagamento (recriar assinatura no Asaas)
if ($acao === 'gerar_link') {
    $id = (int)$_POST['ass_id'];
    try {
        $service   = new AsaasService();
        $resultado = $service->reativarAssinatura($id);
        $link      = $resultado['invoiceUrl'] ?? null;
        if ($link) $msg = '✅ Novo link gerado: <a href="'.htmlspecialchars($link).'" target="_blank">Abrir link</a>';
        else $msg = '⚠️ Assinatura recriada no Asaas mas sem link imediato.';
    } catch (Throwable $e) { $msg = '❌ ' . $e->getMessage(); }
}

// Alterar plano de um cliente SaaS
if ($acao === 'alterar_plano_usuario') {
    $uid = (int)$_POST['usuario_id'];
    $pid = (int)$_POST['plano_id'];
    $billing = $_POST['billing_type'] ?? 'PIX';
    try {
        $service = new AsaasService();
        $service->criarAssinatura($uid, $pid, $billing, 'MONTHLY');
        $msg = '✅ Plano alterado e nova assinatura criada no Asaas.';
    } catch (Throwable $e) { $msg = '❌ ' . $e->getMessage(); }
}

// ── Dados para listagens ──────────────────────────────────
$aba = $_GET['aba'] ?? 'planos';

// PLANOS
$planos = $db->query("SELECT p.*, (SELECT COUNT(*) FROM assinaturas a WHERE a.plano_id = p.id AND a.status='ativa') as assinantes_ativos FROM planos p ORDER BY p.valor_mensal ASC")->fetchAll();

// CLIENTES SAAS (usuarios admin com escritório)
// CLIENTES SAAS (usuarios admin com escritorio)
$clientes = $db->query("
    SELECT u.id, u.nome, u.email, u.ativo, u.created_at, u.plano_atual,
           e.nome as escritorio_nome,
           p.nome as plano_nome, p.id as plano_id,
           a.status as ass_status, a.id as ass_id
    FROM usuarios u
    LEFT JOIN escritorios e ON u.escritorio_id = e.id
    LEFT JOIN planos p ON p.slug = u.plano_atual
    LEFT JOIN assinaturas a ON a.usuario_id = u.id AND a.id = (SELECT MAX(id) FROM assinaturas WHERE usuario_id = u.id)
    WHERE u.nivel_acesso = 'admin'
    ORDER BY u.created_at DESC
")->fetchAll();

// ASSINATURAS
$filtroStatus = $_GET['status'] ?? '';
$whereAss     = $filtroStatus ? "WHERE a.status = " . $db->quote($filtroStatus) : '';
$assinaturas  = $db->query("
    SELECT a.*, u.nome as usuario_nome, u.email as usuario_email, p.nome as plano_nome, p.valor_mensal
    FROM assinaturas a
    JOIN usuarios u ON a.usuario_id = u.id
    JOIN planos p ON a.plano_id = p.id
    $whereAss
    ORDER BY a.id DESC LIMIT 100
")->fetchAll();

// Stats
$stats = $db->query("
    SELECT
        (SELECT COUNT(*) FROM assinaturas WHERE status='ativa') as ativas,
        (SELECT COUNT(*) FROM assinaturas WHERE status='pendente') as pendentes,
        (SELECT COUNT(*) FROM assinaturas WHERE status='cancelada') as canceladas,
        (SELECT COUNT(*) FROM usuarios WHERE nivel_acesso='admin' AND ativo=1) as clientes_ativos,
        (SELECT SUM(CAST(p.valor_mensal AS DECIMAL(10,2))) FROM assinaturas a JOIN planos p ON a.plano_id=p.id WHERE a.status='ativa') as mrr
")->fetch();

$todosPlanos = $db->query("SELECT id, nome, slug FROM planos WHERE ativo=1 ORDER BY valor_mensal")->fetchAll();
$statusColors = ['ativa'=>'#10b981','pendente'=>'#f59e0b','cancelada'=>'#ef4444','expirada'=>'#6b7280','trial'=>'#3b82f6'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão SaaS — AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Inter',sans-serif;background:#f5f7fa}
        .main-content{margin-left:280px;padding:24px 30px;min-height:100vh}
        @media(max-width:1024px){.main-content{margin-left:80px}}
        @media(max-width:768px){.main-content{margin-left:0;padding:14px}}
        .top-bar{display:flex;justify-content:space-between;align-items:center;padding:12px 20px;background:#fff;border-radius:12px;margin-bottom:20px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
        .toggle-sidebar{cursor:pointer;font-size:20px;color:#4b5563}
        .user-avatar{width:38px;height:38px;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff}
        .page-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:12px}
        .page-title{font-size:1.5rem;font-weight:700;color:#1f2937}
        /* Stats */
        .stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px}
        .stat{background:#fff;border-radius:14px;padding:16px 18px;box-shadow:0 1px 4px rgba(0,0,0,.07)}
        .stat-val{font-size:1.8rem;font-weight:800;color:#1f2937}
        .stat-lab{font-size:.78rem;color:#6b7280;margin-top:2px}
        .stat.green .stat-val{color:#10b981}
        .stat.yellow .stat-val{color:#f59e0b}
        .stat.red .stat-val{color:#ef4444}
        .stat.purple .stat-val{color:#7c3aed}
        /* Abas */
        .tabs{display:flex;gap:4px;background:#fff;border-radius:14px;padding:6px;box-shadow:0 1px 4px rgba(0,0,0,.08);margin-bottom:20px;overflow-x:auto}
        .tab-btn{padding:9px 20px;border-radius:10px;border:none;background:transparent;font-weight:600;font-size:.88rem;cursor:pointer;color:#6b7280;white-space:nowrap;transition:.2s;display:flex;align-items:center;gap:6px}
        .tab-btn.active{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff}
        .tab-btn:hover:not(.active){background:#f3f4f6;color:#374151}
        .tab-content{display:none}
        .tab-content.active{display:block}
        /* Card */
        .card{background:#fff;border-radius:16px;padding:22px;box-shadow:0 1px 4px rgba(0,0,0,.08);margin-bottom:16px}
        /* Planos grid */
        .plans-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px}
        .plan-card{background:#fff;border-radius:16px;overflow:hidden;box-shadow:0 1px 4px rgba(0,0,0,.08);border:2px solid transparent;transition:.25s}
        .plan-card:hover{transform:translateY(-3px);box-shadow:0 8px 24px rgba(0,0,0,.12)}
        .plan-card.destaque{border-color:#f59e0b}
        .plan-header{padding:18px 20px;color:#fff;background:linear-gradient(135deg,#667eea,#764ba2)}
        .plan-name{font-size:1.1rem;font-weight:700}
        .plan-price{font-size:1.8rem;font-weight:800}
        .plan-price small{font-size:.85rem;font-weight:400;opacity:.8}
        .plan-body{padding:16px 20px}
        .plan-stat{display:flex;justify-content:space-between;font-size:.83rem;color:#6b7280;padding:4px 0;border-bottom:1px solid #f3f4f6}
        .plan-stat:last-child{border:none}
        .plan-footer{padding:14px 20px;border-top:1px solid #f3f4f6;display:flex;gap:8px;justify-content:flex-end}
        /* Tabela */
        .table-wrap{overflow-x:auto}
        table{width:100%;border-collapse:collapse}
        th,td{padding:10px 14px;text-align:left;font-size:.86rem;border-bottom:1px solid #f3f4f6;white-space:nowrap}
        th{background:#f9fafb;color:#6b7280;font-weight:600}
        tr:hover td{background:#fafafa}
        /* Badges */
        .badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:700}
        .badge-green{background:#d1fae5;color:#059669}
        .badge-yellow{background:#fef3c7;color:#d97706}
        .badge-red{background:#fee2e2;color:#dc2626}
        .badge-gray{background:#f3f4f6;color:#6b7280}
        .badge-blue{background:#dbeafe;color:#2563eb}
        /* Botões */
        .btn{display:inline-flex;align-items:center;gap:6px;padding:7px 16px;border-radius:9px;border:none;cursor:pointer;font-weight:600;font-size:.82rem;text-decoration:none;transition:.2s}
        .btn-primary{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff}
        .btn-success{background:#10b981;color:#fff}
        .btn-danger{background:#ef4444;color:#fff}
        .btn-warning{background:#f59e0b;color:#fff}
        .btn-gray{background:#f3f4f6;color:#374151}
        .btn:hover{opacity:.9;transform:translateY(-1px)}
        /* Alert */
        .alert{padding:12px 16px;border-radius:11px;margin-bottom:16px;font-size:.9rem}
        .alert-success{background:#d1fae5;color:#059669}
        .alert-danger{background:#fee2e2;color:#dc2626}
        /* Modal */
        .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;padding:16px}
        .modal-overlay.open{display:flex}
        .modal-box{background:#fff;border-radius:18px;padding:28px;max-width:420px;width:100%}
        .modal-box h3{font-size:1.1rem;font-weight:700;margin-bottom:16px;color:#1f2937}
        .form-group{margin-bottom:14px}
        .form-group label{display:block;margin-bottom:5px;font-size:.85rem;font-weight:600;color:#374151}
        .form-group input,.form-group select{width:100%;padding:9px 13px;border:2px solid #e5e7eb;border-radius:10px;font-size:.88rem;font-family:inherit}
        .form-group input:focus,.form-group select:focus{outline:none;border-color:#667eea}
        .modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:16px}
    </style>
</head>
<body>
<?php include __DIR__ . '/../sidebar.php'; ?>
<div class="main-content">
    <div class="top-bar">
        <div class="toggle-sidebar" onclick="toggleSidebar()"><i class="fas fa-bars"></i></div>
        <div style="display:flex;align-items:center;gap:12px">
            <span style="font-size:.9rem"><?= htmlspecialchars($_SESSION['usuario_nome']) ?></span>
            <div class="user-avatar"><i class="fas fa-user"></i></div>
        </div>
    </div>

    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-crown" style="color:#667eea"></i> Gestão SaaS</h1>
            <p style="color:#6b7280;font-size:.88rem">Planos, clientes e assinaturas da plataforma</p>
        </div>
        <a href="plans_edit.php?novo=1" class="btn btn-primary"><i class="fas fa-plus"></i> Novo Plano</a>
    </div>

    <?php if ($msg): ?>
    <div class="alert alert-<?= str_contains($msg,'❌') ? 'danger' : 'success' ?>"><?= $msg ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats">
        <div class="stat green"><div class="stat-val"><?= $stats['ativas'] ?></div><div class="stat-lab">Assinaturas Ativas</div></div>
        <div class="stat yellow"><div class="stat-val"><?= $stats['pendentes'] ?></div><div class="stat-lab">Pendentes</div></div>
        <div class="stat red"><div class="stat-val"><?= $stats['canceladas'] ?></div><div class="stat-lab">Canceladas</div></div>
        <div class="stat purple"><div class="stat-val"><?= $stats['clientes_ativos'] ?></div><div class="stat-lab">Clientes Ativos</div></div>
        <div class="stat green"><div class="stat-val">R$ <?= number_format((float)($stats['mrr'] ?? 0), 0, ',', '.') ?></div><div class="stat-lab">MRR</div></div>
    </div>

    <!-- Abas -->
    <div class="tabs">
        <button class="tab-btn <?= $aba==='planos'?'active':'' ?>" onclick="mudarAba('planos')">
            <i class="fas fa-crown"></i> Planos (<?= count($planos) ?>)
        </button>
        <button class="tab-btn <?= $aba==='clientes'?'active':'' ?>" onclick="mudarAba('clientes')">
            <i class="fas fa-building"></i> Clientes SaaS (<?= count($clientes) ?>)
        </button>
        <button class="tab-btn <?= $aba==='assinaturas'?'active':'' ?>" onclick="mudarAba('assinaturas')">
            <i class="fas fa-credit-card"></i> Assinaturas (<?= count($assinaturas) ?>)
        </button>
    </div>

    <!-- ABA: PLANOS -->
    <div id="aba-planos" class="tab-content <?= $aba==='planos'?'active':'' ?>">
        <div class="plans-grid">
            <?php foreach ($planos as $p): ?>
            <div class="plan-card <?= $p['destaque']?'destaque':'' ?>">
                <div class="plan-header">
                    <div class="plan-name"><?= htmlspecialchars($p['nome']) ?>
                        <?php if ($p['destaque']): ?><span style="font-size:.72rem;background:#f1c40f;color:#1e2a3a;padding:2px 8px;border-radius:10px;margin-left:6px">⭐ DESTAQUE</span><?php endif; ?>
                        <?php if (!$p['ativo']): ?><span style="font-size:.72rem;background:#ef4444;color:#fff;padding:2px 8px;border-radius:10px;margin-left:6px">INATIVO</span><?php endif; ?>
                    </div>
                    <div class="plan-price">R$ <?= number_format((float)$p['valor_mensal'],2,',','.') ?><small>/mês</small></div>
                    <?php if ($p['valor_anual']): ?><div style="font-size:.8rem;opacity:.8">ou R$ <?= number_format((float)$p['valor_anual'],2,',','.') ?>/ano</div><?php endif; ?>
                </div>
                <div class="plan-body">
                    <div class="plan-stat"><span>Clientes</span><strong><?= $p['limite_clientes']>=99999?'∞':(int)$p['limite_clientes'] ?></strong></div>
                    <div class="plan-stat"><span>Processos</span><strong><?= $p['limite_processos']>=99999?'∞':(int)$p['limite_processos'] ?></strong></div>
                    <div class="plan-stat"><span>1ª Cobrança</span><strong><?= (int)($p['dias_vencimento']??3) ?> dias após cadastro</strong></div>
                    <div class="plan-stat"><span>Assinantes ativos</span><strong><?= (int)$p['assinantes_ativos'] ?></strong></div>
                    <div class="plan-stat"><span>Slug</span><code style="font-size:.78rem"><?= htmlspecialchars($p['slug']) ?></code></div>
                </div>
                <div class="plan-footer">
                    <a href="plans_edit.php?id=<?= $p['id'] ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> Editar</a>
                    <a href="?delete=<?= $p['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Excluir o plano <?= htmlspecialchars($p['nome']) ?>?')"><i class="fas fa-trash"></i></a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ABA: CLIENTES SAAS -->
    <div id="aba-clientes" class="tab-content <?= $aba==='clientes'?'active':'' ?>">
        <div class="card">
            <div class="table-wrap">
                <table>
                    <thead><tr>
                        <th>#</th><th>Cliente / Escritório</th><th>E-mail</th>
                        <th>Plano</th><th>Assinatura</th><th>Status</th><th>Cadastro</th><th>Ações</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($clientes as $c): ?>
                    <tr>
                        <td><?= $c['id'] ?></td>
                        <td>
                            <div style="font-weight:600"><?= htmlspecialchars($c['nome']) ?></div>
                            <div style="font-size:.76rem;color:#9ca3af"><?= htmlspecialchars($c['escritorio_nome'] ?? '—') ?></div>
                        </td>
                        <td><?= htmlspecialchars($c['email']) ?></td>
                        <td><?= htmlspecialchars($c['plano_nome'] ?? $c['plano_atual'] ?? '—') ?></td>
                        <td>
                           <td>
    <?php if ($c['ass_id']): ?>
    <span class="badge" style="background:<?= $statusColors[$c['ass_status']] ?? '#ccc' ?>22;color:<?= $statusColors[$c['ass_status']] ?? '#666' ?>">
        <?= ucfirst($c['ass_status']) ?>
    </span>
    <?php else: ?>
    <span class="badge badge-gray">Sem assinatura</span>
    <?php endif; ?>
</td>
                        <td>
                            <?php if ($c['ativo']): ?>
                            <span class="badge badge-green">Ativo</span>
                            <?php else: ?>
                            <span class="badge badge-red">Inativo</span>
                            <?php endif; ?>
                        </td>
                        <td><?= date('d/m/Y', strtotime($c['created_at'])) ?></td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <?php if (!empty($c['invoice_url'])): ?>
                                <a href="<?= htmlspecialchars($c['invoice_url']) ?>" target="_blank" class="btn btn-success" style="padding:5px 10px" title="Link de pagamento"><i class="fas fa-external-link-alt"></i></a>
                                <?php endif; ?>
                                <button class="btn btn-primary" style="padding:5px 10px" onclick="abrirAlterarPlano(<?= $c['id'] ?>, '<?= htmlspecialchars($c['nome']) ?>', <?= $c['ass_id'] ?: 0 ?>)" title="Alterar plano"><i class="fas fa-crown"></i></button>
                                <?php if ($c['ass_id']): ?>
                                <form method="POST" style="display:inline">
                                    <input type="hidden" name="acao" value="gerar_link">
                                    <input type="hidden" name="ass_id" value="<?= $c['ass_id'] ?>">
                                    <button type="submit" class="btn btn-warning" style="padding:5px 10px" title="Gerar novo link Asaas"><i class="fas fa-link"></i></button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$clientes): ?><tr><td colspan="9" style="text-align:center;color:#9ca3af;padding:30px">Nenhum cliente SaaS cadastrado.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ABA: ASSINATURAS -->
    <div id="aba-assinaturas" class="tab-content <?= $aba==='assinaturas'?'active':'' ?>">
        <div class="card">
            <!-- Filtro status -->
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
                <?php foreach ([''=>'Todas','ativa'=>'Ativas','pendente'=>'Pendentes','cancelada'=>'Canceladas','expirada'=>'Expiradas'] as $k=>$v): ?>
                <a href="?aba=assinaturas&status=<?= $k ?>"
                   class="btn <?= $filtroStatus===$k?'btn-primary':'btn-gray' ?>"
                   style="padding:6px 14px;font-size:.8rem"><?= $v ?></a>
                <?php endforeach; ?>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr>
                        <th>#</th><th>Usuário</th><th>Plano</th><th>Status</th>
                        <th>Forma Pgto</th><th>Vencimento</th><th>ID Asaas</th><th>Ações</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($assinaturas as $a): ?>
                    <tr>
                        <td><?= $a['id'] ?></td>
                        <td>
                            <div style="font-weight:600"><?= htmlspecialchars($a['usuario_nome']) ?></div>
                            <div style="font-size:.75rem;color:#9ca3af"><?= htmlspecialchars($a['usuario_email']) ?></div>
                        </td>
                        <td><?= htmlspecialchars($a['plano_nome']) ?><br><small style="color:#9ca3af">R$ <?= number_format((float)$a['valor_mensal'],2,',','.') ?>/mês</small></td>
                        <td>
                            <span class="badge" style="background:<?= $statusColors[$a['status']] ?? '#ccc' ?>22;color:<?= $statusColors[$a['status']] ?? '#666' ?>">
                                <?= ucfirst($a['status']) ?>
                            </span>
                        </td>
                        <td><?= htmlspecialchars($a['forma_pagamento'] ?? '—') ?></td>
                        <td><?= $a['data_vencimento'] ? date('d/m/Y', strtotime($a['data_vencimento'])) : '—' ?></td>
                        <td style="font-size:.72rem;color:#9ca3af;max-width:100px;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($a['asaas_id'] ?? '—') ?></td>
                        <td>
                            <div style="display:flex;gap:5px">
                                <?php if (!empty($a['invoice_url'])): ?>
                                <a href="<?= htmlspecialchars($a['invoice_url']) ?>" target="_blank" class="btn btn-success" style="padding:4px 9px" title="Link pgto"><i class="fas fa-external-link-alt"></i></a>
                                <?php endif; ?>
                                <button class="btn btn-primary" style="padding:4px 9px" onclick="abrirAtivarManual(<?= $a['id'] ?>, '<?= htmlspecialchars($a['usuario_nome']) ?>')" title="Ativar manual"><i class="fas fa-check"></i></button>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Gerar novo link no Asaas?')">
                                    <input type="hidden" name="acao" value="gerar_link">
                                    <input type="hidden" name="ass_id" value="<?= $a['id'] ?>">
                                    <button type="submit" class="btn btn-warning" style="padding:4px 9px" title="Gerar link"><i class="fas fa-link"></i></button>
                                </form>
                                <?php if (in_array($a['status'],['ativa','pendente'])): ?>
                                <form method="POST" style="display:inline" onsubmit="return confirm('Cancelar esta assinatura?')">
                                    <input type="hidden" name="acao" value="cancelar_ass">
                                    <input type="hidden" name="ass_id" value="<?= $a['id'] ?>">
                                    <button type="submit" class="btn btn-danger" style="padding:4px 9px" title="Cancelar"><i class="fas fa-times"></i></button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$assinaturas): ?><tr><td colspan="8" style="text-align:center;color:#9ca3af;padding:30px">Nenhuma assinatura encontrada.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Ativar Manual -->
<div class="modal-overlay" id="modal-ativar">
    <div class="modal-box">
        <h3><i class="fas fa-check-circle" style="color:#10b981"></i> Ativar Manualmente</h3>
        <p id="ativar-msg" style="color:#6b7280;font-size:.85rem;margin-bottom:14px"></p>
        <form method="POST">
            <input type="hidden" name="acao" value="ativar_manual">
            <input type="hidden" name="ass_id" id="ativar_ass_id">
            <div class="form-group">
                <label>Válido até</label>
                <input type="date" name="data_vencimento" value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
            </div>
            <div class="modal-actions">
                <button type="button" onclick="fecharModal('modal-ativar')" class="btn btn-gray">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Ativar</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Alterar Plano do Cliente -->
<div class="modal-overlay" id="modal-alterar-plano">
    <div class="modal-box">
        <h3><i class="fas fa-crown" style="color:#667eea"></i> Alterar Plano</h3>
        <p id="alterar-msg" style="color:#6b7280;font-size:.85rem;margin-bottom:14px"></p>
        <form method="POST">
            <input type="hidden" name="acao" value="alterar_plano_usuario">
            <input type="hidden" name="usuario_id" id="alterar_uid">
            <div class="form-group">
                <label>Novo Plano</label>
                <select name="plano_id">
                    <?php foreach ($todosPlanos as $p): ?>
                    <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Forma de Pagamento</label>
                <select name="billing_type">
                    <option value="PIX">PIX</option>
                    <option value="BOLETO">Boleto</option>
                    <option value="CREDIT_CARD">Cartão</option>
                </select>
            </div>
            <div class="modal-actions">
                <button type="button" onclick="fecharModal('modal-alterar-plano')" class="btn btn-gray">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Alterar</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleSidebar(){var s=document.querySelector('.sidebar');if(s){s.classList.toggle('collapsed');localStorage.setItem('sidebarCollapsed',s.classList.contains('collapsed'));}}
document.addEventListener('DOMContentLoaded',function(){var s=document.querySelector('.sidebar');if(s&&localStorage.getItem('sidebarCollapsed')==='true')s.classList.add('collapsed');});

function mudarAba(aba){
    document.querySelectorAll('.tab-content').forEach(function(el){el.classList.remove('active')});
    document.querySelectorAll('.tab-btn').forEach(function(el){el.classList.remove('active')});
    document.getElementById('aba-'+aba).classList.add('active');
    event.currentTarget.classList.add('active');
    history.replaceState(null,'','?aba='+aba);
}
function abrirAtivarManual(id, nome){
    document.getElementById('ativar_ass_id').value = id;
    document.getElementById('ativar-msg').textContent = 'Ativar assinatura de ' + nome + ' sem verificar Asaas.';
    document.getElementById('modal-ativar').classList.add('open');
}
function abrirAlterarPlano(uid, nome, assId){
    document.getElementById('alterar_uid').value = uid;
    document.getElementById('alterar-msg').textContent = 'Alterar plano de ' + nome + '. Será criada nova assinatura no Asaas.';
    document.getElementById('modal-alterar-plano').classList.add('open');
}
function fecharModal(id){ document.getElementById(id).classList.remove('open'); }
window.onclick=function(e){ if(e.target.classList.contains('modal-overlay')) e.target.classList.remove('open'); }
</script>
</body>
</html>
