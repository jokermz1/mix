<?php
/**
 * sistema/admin/assinaturas.php
 * Painel completo de gerenciamento de assinaturas para superadmin.
 * Permite: listar, criar, vincular, cancelar, renovar e sincronizar assinaturas.
 */
session_start();
if (!isset($_SESSION['usuario_id'])) { header('Location: ../login.php'); exit; }

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/asaas.php';
require_once __DIR__ . '/../config/AsaasService.php';

if (!isSuperAdmin()) { header('Location: ../dashboard.php'); exit; }

$db      = Database::getConnection();
$service = new AsaasService();
$msg_ok  = $msg_err = '';

// ── Ações POST ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    try {
        switch ($acao) {

            // Criar/vincular nova assinatura para um usuário
            case 'criar':
                $usuario_id   = (int) $_POST['usuario_id'];
                $plano_id     = (int) $_POST['plano_id'];
                $billing_type = $_POST['billing_type'] ?? 'PIX';
                $ciclo        = $_POST['ciclo'] ?? 'MONTHLY';
                $next_due     = $_POST['next_due_date'] ?? date('Y-m-d', strtotime('+1 day'));

                if (!$usuario_id || !$plano_id) throw new RuntimeException('Usuário e plano são obrigatórios.');

                $resultado  = $service->criarAssinatura($usuario_id, $plano_id, $billing_type, $ciclo, $next_due);
                $invoiceUrl = $resultado['invoiceUrl'] ?? null;
                $msg_ok = 'Assinatura criada! ID Asaas: ' . ($resultado['id'] ?? 'N/D');
                if ($invoiceUrl) $msg_ok .= ' — <a href="' . htmlspecialchars($invoiceUrl) . '" target="_blank">Link de pagamento</a>';
                break;

            // Cancelar assinatura
            case 'cancelar':
                $id = (int) $_POST['assinatura_id'];
                $service->cancelarPorId($id);
                $msg_ok = 'Assinatura #' . $id . ' cancelada com sucesso.';
                break;

            // Renovar / reativar
            case 'renovar':
                $id       = (int) $_POST['assinatura_id'];
                $next_due = $_POST['next_due_date'] ?? date('Y-m-d', strtotime('+1 day'));
                $resultado = $service->reativarAssinatura($id, $next_due);
                $msg_ok   = 'Assinatura renovada! Novo ID Asaas: ' . ($resultado['id'] ?? 'N/D');
                break;

            // Sincronizar status com Asaas
            case 'sincronizar':
                $id      = (int) $_POST['assinatura_id'];
                $msg_ok  = $service->sincronizarStatus($id);
                break;

            // Alterar data de vencimento no banco local
            case 'alterar_vencimento':
                $id           = (int) $_POST['assinatura_id'];
                $nova_data    = $_POST['nova_data'];
                $stmt = $db->prepare("UPDATE assinaturas SET data_vencimento = ?, proxima_cobranca = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$nova_data, $nova_data, $id]);
                // Atualiza também usuário
                $stmt2 = $db->prepare("UPDATE usuarios u JOIN assinaturas a ON a.usuario_id = u.id SET u.proxima_cobranca = ? WHERE a.id = ?");
                $stmt2->execute([$nova_data, $id]);
                $msg_ok = 'Vencimento atualizado para ' . date('d/m/Y', strtotime($nova_data));
                break;

            // Ativar manualmente (sem passar por Asaas)
            case 'ativar_manual':
                $id = (int) $_POST['assinatura_id'];
                $stmt = $db->prepare("SELECT usuario_id, plano_id FROM assinaturas WHERE id = ?");
                $stmt->execute([$id]);
                $ass = $stmt->fetch();
                if (!$ass) throw new RuntimeException('Assinatura não encontrada.');

                $venc = $_POST['data_vencimento'] ?? date('Y-m-d', strtotime('+30 days'));
                $db->prepare("UPDATE assinaturas SET status = 'ativa', data_vencimento = ?, proxima_cobranca = ?, updated_at = NOW() WHERE id = ?")
                   ->execute([$venc, $venc, $id]);

                // Busca slug do plano e ativa usuário
                $stmt3 = $db->prepare("SELECT slug FROM planos WHERE id = ?");
                $stmt3->execute([$ass['plano_id']]);
                $plano = $stmt3->fetch();
                $db->prepare("UPDATE usuarios SET ativo = 1, plano_atual = ?, proxima_cobranca = ? WHERE id = ?")
                   ->execute([$plano['slug'] ?? 'basico', $venc, $ass['usuario_id']]);

                $msg_ok = 'Assinatura ativada manualmente até ' . date('d/m/Y', strtotime($venc));
                break;
        }
    } catch (Throwable $e) {
        $msg_err = $e->getMessage();
    }
}

// ── Filtros e paginação ──────────────────────────────────────────────────────
$filtro_status  = $_GET['status']  ?? '';
$filtro_usuario = trim($_GET['usuario'] ?? '');
$filtro_plano   = (int)($_GET['plano_id'] ?? 0);
$page           = max(1, (int)($_GET['p'] ?? 1));
$per_page       = 20;
$offset         = ($page - 1) * $per_page;

$where  = ['1=1'];
$params = [];

if ($filtro_status) {
    $where[]  = 'a.status = ?';
    $params[] = $filtro_status;
}
if ($filtro_usuario) {
    $where[]  = '(u.nome LIKE ? OR u.email LIKE ?)';
    $params[] = "%$filtro_usuario%";
    $params[] = "%$filtro_usuario%";
}
if ($filtro_plano) {
    $where[]  = 'a.plano_id = ?';
    $params[] = $filtro_plano;
}

$whereSql = implode(' AND ', $where);

$total = $db->prepare("SELECT COUNT(*) FROM assinaturas a JOIN usuarios u ON a.usuario_id = u.id WHERE $whereSql");
$total->execute($params);
$totalRows = (int) $total->fetchColumn();
$totalPages = max(1, ceil($totalRows / $per_page));

$stmt = $db->prepare("
    SELECT a.*, u.nome as usuario_nome, u.email as usuario_email, u.ativo as usuario_ativo,
           p.nome as plano_nome, p.slug as plano_slug, p.valor_mensal
    FROM assinaturas a
    JOIN usuarios u ON a.usuario_id = u.id
    JOIN planos p ON a.plano_id = p.id
    WHERE $whereSql
    ORDER BY a.id DESC
    LIMIT ? OFFSET ?
");
$stmt->execute([...$params, $per_page, $offset]);
$assinaturas = $stmt->fetchAll();

// Dados para selects
$usuarios = $db->query("SELECT id, nome, email, plano_atual FROM usuarios WHERE nivel_acesso != 'superadmin' ORDER BY nome")->fetchAll();
$planos   = $db->query("SELECT * FROM planos WHERE ativo = 1 ORDER BY valor_mensal")->fetchAll();

// Stats do topo
$stats = $db->query("
    SELECT
        COUNT(*) as total,
        SUM(status = 'ativa') as ativas,
        SUM(status = 'pendente') as pendentes,
        SUM(status = 'cancelada') as canceladas,
        SUM(status = 'expirada') as expiradas
    FROM assinaturas
")->fetch();

$statusColors = ['ativa'=>'success','pendente'=>'warning','trial'=>'info','cancelada'=>'danger','expirada'=>'danger'];
$paymentLabels= ['PIX'=>'PIX','BOLETO'=>'Boleto','CREDIT_CARD'=>'Cartão'];
$cicloLabels  = ['MONTHLY'=>'Mensal','YEARLY'=>'Anual','QUARTERLY'=>'Trimestral','WEEKLY'=>'Semanal','BIWEEKLY'=>'Quinzenal'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assinaturas — Admin AdvSystem</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Inter',sans-serif;background:#f5f7fa}
        .main-content{margin-left:280px;padding:24px 30px;min-height:100vh}
        @media(max-width:1024px){.main-content{margin-left:80px}}
        @media(max-width:768px){.main-content{margin-left:0;padding:16px}}
        .top-bar{display:flex;justify-content:space-between;align-items:center;padding:12px 20px;background:#fff;border-radius:12px;margin-bottom:24px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
        .toggle-sidebar{cursor:pointer;font-size:20px;color:#4b5563}
        .user-menu{display:flex;align-items:center;gap:12px;font-size:.9rem;color:#374151}
        .user-avatar{width:38px;height:38px;background:linear-gradient(135deg,#667eea,#764ba2);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff}
        .page-header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:24px;flex-wrap:wrap;gap:12px}
        .page-title{font-size:1.6rem;font-weight:700;color:#1f2937}
        .page-subtitle{color:#6b7280;font-size:.9rem;margin-top:4px}
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px;margin-bottom:24px}
        .stat-card{background:#fff;border-radius:14px;padding:18px;text-align:center;box-shadow:0 1px 4px rgba(0,0,0,.07)}
        .stat-value{font-size:2rem;font-weight:800;color:#1f2937}
        .stat-label{font-size:.8rem;color:#6b7280;margin-top:4px}
        .stat-card.ativa .stat-value{color:#059669}
        .stat-card.pendente .stat-value{color:#d97706}
        .stat-card.cancelada .stat-value{color:#dc2626}
        .card{background:#fff;border-radius:16px;padding:22px;box-shadow:0 1px 4px rgba(0,0,0,.08);margin-bottom:20px}
        .card-title{font-size:1rem;font-weight:700;color:#1f2937;margin-bottom:16px;display:flex;align-items:center;gap:8px}
        .card-title i{color:#667eea}
        .filters-form{display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end}
        .filters-form .form-group{display:flex;flex-direction:column;gap:5px}
        .filters-form label{font-size:.8rem;font-weight:600;color:#6b7280}
        .filters-form input,.filters-form select{padding:8px 12px;border:2px solid #e5e7eb;border-radius:10px;font-size:.88rem;font-family:inherit}
        .filters-form input:focus,.filters-form select:focus{outline:none;border-color:#667eea}
        .btn{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:10px;border:none;cursor:pointer;font-weight:600;font-size:.88rem;text-decoration:none;transition:.25s}
        .btn-primary{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff}
        .btn-success{background:#10b981;color:#fff}
        .btn-danger{background:#ef4444;color:#fff}
        .btn-warning{background:#f59e0b;color:#fff}
        .btn-outline{background:transparent;border:2px solid #667eea;color:#667eea}
        .btn-gray{background:#f3f4f6;color:#374151}
        .btn-sm{padding:6px 12px;font-size:.78rem}
        .btn:hover{opacity:.9;transform:translateY(-1px)}
        .table-wrap{overflow-x:auto}
        table{width:100%;border-collapse:collapse}
        th,td{padding:11px 14px;text-align:left;font-size:.87rem;white-space:nowrap}
        th{background:#f9fafb;color:#6b7280;font-weight:600;border-bottom:2px solid #f3f4f6}
        td{border-bottom:1px solid #f3f4f6;color:#374151}
        tr:last-child td{border:none}
        tr:hover td{background:#fafafa}
        .badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:600}
        .badge-success{background:#d1fae5;color:#059669}
        .badge-warning{background:#fef3c7;color:#d97706}
        .badge-danger{background:#fee2e2;color:#dc2626}
        .badge-info{background:#dbeafe;color:#2563eb}
        .badge-gray{background:#f3f4f6;color:#6b7280}
        .actions-cell{display:flex;gap:6px}
        .pagination{display:flex;gap:8px;justify-content:center;margin-top:20px;flex-wrap:wrap}
        .pagination a,.pagination span{padding:7px 13px;border-radius:8px;font-size:.85rem;font-weight:600;text-decoration:none;border:2px solid #e5e7eb;color:#374151}
        .pagination a:hover{border-color:#667eea;color:#667eea}
        .pagination .active{background:#667eea;color:#fff;border-color:#667eea}
        .alert{padding:12px 16px;border-radius:12px;margin-bottom:20px;display:flex;align-items:center;gap:10px;font-size:.9rem}
        .alert-success{background:#d1fae5;color:#059669}
        .alert-danger{background:#fee2e2;color:#dc2626}
        .modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center;padding:20px}
        .modal.open{display:flex}
        .modal-box{background:#fff;border-radius:20px;padding:32px;max-width:520px;width:100%;max-height:90vh;overflow-y:auto}
        .modal-box h3{font-size:1.2rem;font-weight:700;margin-bottom:16px}
        .form-group{margin-bottom:16px}
        .form-group label{display:block;margin-bottom:6px;font-size:.88rem;font-weight:600;color:#374151}
        .form-group input,.form-group select{width:100%;padding:10px 14px;border:2px solid #e5e7eb;border-radius:10px;font-size:.9rem;font-family:inherit}
        .form-group input:focus,.form-group select:focus{outline:none;border-color:#667eea}
        .modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:20px}
        .empty-state{text-align:center;padding:50px;color:#9ca3af}
        .empty-state i{font-size:3rem;margin-bottom:12px;display:block}
        .user-info{display:flex;flex-direction:column}
        .user-info .name{font-weight:600}
        .user-info .email{font-size:.78rem;color:#9ca3af}
    </style>
</head>
<body>
<?php include __DIR__ . '/../sidebar.php'; ?>
<div class="main-content">
    <div class="top-bar">
        <div class="toggle-sidebar" onclick="toggleSidebar()"><i class="fas fa-bars"></i></div>
        <div class="user-menu">
            <span><?= htmlspecialchars($_SESSION['usuario_nome'] ?? '') ?></span>
            <div class="user-avatar"><i class="fas fa-user"></i></div>
        </div>
    </div>

    <div class="page-header">
        <div>
            <h1 class="page-title"><i class="fas fa-credit-card" style="color:#667eea"></i> Gerenciar Assinaturas</h1>
            <p class="page-subtitle">Visualize e gerencie todas as assinaturas vinculadas ao Asaas</p>
        </div>
    </div>

    <?php if ($msg_ok): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= $msg_ok ?></div><?php endif; ?>
    <?php if ($msg_err): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($msg_err) ?></div><?php endif; ?>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-card"><div class="stat-value"><?= $stats['total'] ?></div><div class="stat-label">Total</div></div>
        <div class="stat-card ativa"><div class="stat-value"><?= $stats['ativas'] ?></div><div class="stat-label">Ativas</div></div>
        <div class="stat-card pendente"><div class="stat-value"><?= $stats['pendentes'] ?></div><div class="stat-label">Pendentes</div></div>
        <div class="stat-card cancelada"><div class="stat-value"><?= $stats['canceladas'] ?></div><div class="stat-label">Canceladas</div></div>
        <div class="stat-card cancelada"><div class="stat-value"><?= $stats['expiradas'] ?></div><div class="stat-label">Expiradas</div></div>
    </div>

    <!-- Filtros -->
    <div class="card">
        <form method="GET" class="filters-form">
            <div class="form-group">
                <label>Usuário / E-mail</label>
                <input type="text" name="usuario" placeholder="Buscar..." value="<?= htmlspecialchars($filtro_usuario) ?>">
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status">
                    <option value="">Todos</option>
                    <?php foreach (['ativa','pendente','trial','cancelada','expirada'] as $s): ?>
                    <option value="<?= $s ?>" <?= $filtro_status === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Plano</label>
                <select name="plano_id">
                    <option value="">Todos os planos</option>
                    <?php foreach ($planos as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $filtro_plano === $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filtrar</button>
            <a href="assinaturas.php" class="btn btn-gray"><i class="fas fa-times"></i> Limpar</a>
        </form>
    </div>

    <!-- Tabela -->
    <div class="card">
        <div class="card-title">
            <i class="fas fa-list"></i>
            Assinaturas (<?= $totalRows ?>)
        </div>
        <?php if ($assinaturas): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Usuário</th>
                        <th>Plano</th>
                        <th>Status</th>
                        <th>Pagamento</th>
                        <th>Ciclo</th>
                        <th>Vencimento</th>
                        <th>Próx. Cobrança</th>
                        <th>ID Asaas</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assinaturas as $a): ?>
                    <tr>
                        <td><?= $a['id'] ?></td>
                        <td>
                            <div class="user-info">
                                <span class="name"><?= htmlspecialchars($a['usuario_nome']) ?></span>
                                <span class="email"><?= htmlspecialchars($a['usuario_email']) ?></span>
                            </div>
                        </td>
                        <td><?= htmlspecialchars($a['plano_nome']) ?><br><small style="color:#9ca3af">R$ <?= number_format($a['valor_mensal'],2,',','.') ?>/mês</small></td>
                        <td><span class="badge badge-<?= $statusColors[$a['status']] ?? 'gray' ?>"><?= ucfirst($a['status']) ?></span></td>
                        <td><?= $paymentLabels[$a['forma_pagamento']] ?? $a['forma_pagamento'] ?? '—' ?></td>
                        <td><?= $cicloLabels[$a['ciclo']] ?? $a['ciclo'] ?? '—' ?></td>
                        <td><?= $a['data_vencimento'] ? date('d/m/Y', strtotime($a['data_vencimento'])) : '—' ?></td>
                        <td><?= $a['proxima_cobranca'] ? date('d/m/Y', strtotime($a['proxima_cobranca'])) : '—' ?></td>
                        <td style="font-size:.72rem;color:#9ca3af;max-width:120px;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($a['asaas_id'] ?? '—') ?></td>
                        <td>
                            <div class="actions-cell">
                                <?php if (!empty($a['invoice_url'])): ?>
                                <a href="<?= htmlspecialchars($a['invoice_url']) ?>" target="_blank" class="btn btn-gray btn-sm" title="Link pagamento"><i class="fas fa-external-link-alt"></i></a>
                                <?php endif; ?>
                                <button class="btn btn-warning btn-sm" title="Editar vencimento"
                                    onclick="abrirModalVencimento(<?= $a['id'] ?>, '<?= $a['data_vencimento'] ?>')">
                                    <i class="fas fa-calendar-alt"></i>
                                </button>
                                <button class="btn btn-success btn-sm" title="Ativar manualmente"
                                    onclick="abrirModalAtivar(<?= $a['id'] ?>, '<?= htmlspecialchars($a['usuario_nome']) ?>')">
                                    <i class="fas fa-check"></i>
                                </button>
                                <?php if (!empty($a['asaas_id'])): ?>
                                <button class="btn btn-gray btn-sm" title="Sincronizar com Asaas"
                                    onclick="sincronizar(<?= $a['id'] ?>)">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                                <?php endif; ?>
                                <?php if (in_array($a['status'], ['cancelada','expirada'])): ?>
                                <button class="btn btn-primary btn-sm" title="Renovar"
                                    onclick="abrirModalRenovar(<?= $a['id'] ?>, '<?= htmlspecialchars($a['usuario_nome']) ?>')">
                                    <i class="fas fa-redo"></i>
                                </button>
                                <?php else: ?>
                                <button class="btn btn-danger btn-sm" title="Cancelar"
                                    onclick="confirmarCancelar(<?= $a['id'] ?>, '<?= htmlspecialchars($a['usuario_nome']) ?>')">
                                    <i class="fas fa-times"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?><a href="?<?= http_build_query(array_merge($_GET, ['p' => $page - 1])) ?>">‹ Anterior</a><?php endif; ?>
            <?php for ($i = max(1, $page-2); $i <= min($totalPages, $page+2); $i++): ?>
            <<?= $i === $page ? 'span class="active"' : 'a href="?' . http_build_query(array_merge($_GET, ['p' => $i])) . '"' ?>><?= $i ?></<?= $i === $page ? 'span' : 'a' ?>>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?><a href="?<?= http_build_query(array_merge($_GET, ['p' => $page + 1])) ?>">Próximo ›</a><?php endif; ?>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-credit-card"></i>
            <p>Nenhuma assinatura encontrada com os filtros selecionados.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ─── Modal: Alterar Vencimento ────────────────────────────────────── -->
<div class="modal" id="modal-vencimento">
    <div class="modal-box">
        <h3><i class="fas fa-calendar-alt" style="color:#f59e0b"></i> Alterar Vencimento</h3>
        <form method="POST">
            <input type="hidden" name="acao" value="alterar_vencimento">
            <input type="hidden" name="assinatura_id" id="venc_ass_id">
            <div class="form-group">
                <label>Nova data de vencimento</label>
                <input type="date" name="nova_data" id="venc_nova_data" required>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-gray" onclick="fecharModal('modal-vencimento')">Cancelar</button>
                <button type="submit" class="btn btn-warning"><i class="fas fa-check"></i> Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Modal: Ativar Manual ─────────────────────────────────────────── -->
<div class="modal" id="modal-ativar">
    <div class="modal-box">
        <h3><i class="fas fa-check-circle" style="color:#10b981"></i> Ativar Manualmente</h3>
        <p id="ativar-msg" style="color:#6b7280;font-size:.9rem;margin-bottom:16px"></p>
        <form method="POST">
            <input type="hidden" name="acao" value="ativar_manual">
            <input type="hidden" name="assinatura_id" id="ativar_ass_id">
            <div class="form-group">
                <label>Válido até (vencimento)</label>
                <input type="date" name="data_vencimento" required value="<?= date('Y-m-d', strtotime('+30 days')) ?>">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-gray" onclick="fecharModal('modal-ativar')">Cancelar</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Ativar</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Modal: Renovar ───────────────────────────────────────────────── -->
<div class="modal" id="modal-renovar">
    <div class="modal-box">
        <h3><i class="fas fa-redo" style="color:#667eea"></i> Renovar Assinatura</h3>
        <p id="renovar-msg" style="color:#6b7280;font-size:.9rem;margin-bottom:16px"></p>
        <form method="POST">
            <input type="hidden" name="acao" value="renovar">
            <input type="hidden" name="assinatura_id" id="renovar_ass_id">
            <div class="form-group">
                <label>Data da primeira cobrança</label>
                <input type="date" name="next_due_date" required value="<?= date('Y-m-d', strtotime('+1 day')) ?>" min="<?= date('Y-m-d') ?>">
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-gray" onclick="fecharModal('modal-renovar')">Cancelar</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-redo"></i> Renovar no Asaas</button>
            </div>
        </form>
    </div>
</div>

<!-- ─── Modal: Cancelar ──────────────────────────────────────────────── -->
<div class="modal" id="modal-cancelar">
    <div class="modal-box">
        <h3><i class="fas fa-exclamation-triangle" style="color:#ef4444"></i> Cancelar Assinatura</h3>
        <p id="cancelar-msg" style="color:#6b7280;font-size:.9rem;margin-bottom:16px"></p>
        <form method="POST">
            <input type="hidden" name="acao" value="cancelar">
            <input type="hidden" name="assinatura_id" id="cancelar_ass_id">
            <div class="modal-actions">
                <button type="button" class="btn btn-gray" onclick="fecharModal('modal-cancelar')">Manter</button>
                <button type="submit" class="btn btn-danger"><i class="fas fa-times"></i> Confirmar Cancelamento</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleSidebar(){var s=document.querySelector('.sidebar');if(s){s.classList.toggle('collapsed');localStorage.setItem('sidebarCollapsed',s.classList.contains('collapsed'));}}
document.addEventListener('DOMContentLoaded',function(){var s=document.querySelector('.sidebar');if(s&&localStorage.getItem('sidebarCollapsed')==='true')s.classList.add('collapsed');});

function abrirModal(id){document.getElementById(id).classList.add('open');}
function fecharModal(id){document.getElementById(id).classList.remove('open');}
window.onclick=function(e){if(e.target.classList.contains('modal'))e.target.classList.remove('open');}

function abrirModalVencimento(id, dataAtual){
    document.getElementById('venc_ass_id').value=id;
    document.getElementById('venc_nova_data').value=dataAtual||'';
    abrirModal('modal-vencimento');
}
function abrirModalAtivar(id, nome){
    document.getElementById('ativar_ass_id').value=id;
    document.getElementById('ativar-msg').textContent='Ativar manualmente a assinatura de '+nome+'. Nenhuma chamada à API Asaas será feita.';
    abrirModal('modal-ativar');
}
function abrirModalRenovar(id, nome){
    document.getElementById('renovar_ass_id').value=id;
    document.getElementById('renovar-msg').textContent='Criar nova assinatura no Asaas para '+nome+'. A assinatura antiga permanece cancelada.';
    abrirModal('modal-renovar');
}
function confirmarCancelar(id, nome){
    document.getElementById('cancelar_ass_id').value=id;
    document.getElementById('cancelar-msg').textContent='Cancelar a assinatura de '+nome+' no Asaas? Esta ação não pode ser desfeita facilmente.';
    abrirModal('modal-cancelar');
}
function sincronizar(id){
    if(!confirm('Consultar o Asaas e verificar se há pagamento confirmado? Se houver, o usuário será ativado automaticamente.')) return;
    var f=document.createElement('form');
    f.method='POST';
    f.innerHTML='<input name="acao" value="sincronizar"><input name="assinatura_id" value="'+id+'">';
    document.body.appendChild(f);
    f.submit();
}
</script>
</body>
</html>
