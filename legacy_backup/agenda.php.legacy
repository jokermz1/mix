<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php'; // ← ADICIONAR

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit();
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = getEscritorioId(); // ← FUNÇÃO DO AUTH.PHP
$msg = $_GET['msg'] ?? '';
$error = '';

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// ============================================================
// ✅ CORRIGIDO: Buscar SOMENTE clientes do escritório
// ============================================================
$clientes = [];
try {
    $stmt = $db->prepare("
        SELECT id, nome 
        FROM clientes 
        WHERE escritorio_id = :escritorio_id 
        ORDER BY nome ASC
    ");
    $stmt->execute([':escritorio_id' => $escritorio_id]);
    $clientes = $stmt->fetchAll();
} catch (PDOException $e) {
    $clientes = [];
    error_log("Erro ao buscar clientes: " . $e->getMessage());
}

// ============================================================
// ✅ CORRIGIDO: Buscar SOMENTE processos do escritório
// ============================================================
$processos_list = [];
try {
    $stmt = $db->prepare("
        SELECT p.id, p.titulo, p.numero
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE c.escritorio_id = :escritorio_id 
        ORDER BY p.titulo ASC
    ");
    $stmt->execute([':escritorio_id' => $escritorio_id]);
    $processos_list = $stmt->fetchAll();
} catch (PDOException $e) {
    $processos_list = [];
    error_log("Erro ao buscar processos: " . $e->getMessage());
}

// ============================================================
// CRUD Operations (CORRIGIDOS)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ✅ CREATE com escritorio_id
    if ($action === 'create') {
        try {
            // Montagem segura da data
            if (!empty($_POST['ano']) && !empty($_POST['mes']) && !empty($_POST['dia'])) {
                $data_inicio = $_POST['ano'] . '-' .
                    str_pad($_POST['mes'], 2, '0', STR_PAD_LEFT) . '-' .
                    str_pad($_POST['dia'], 2, '0', STR_PAD_LEFT) . ' ' .
                    ($_POST['hora'] ?? '09:00') . ':00';
            } else {
                $data_inicio = null;
            }

            // Validar tipo
            $tipos_validos = ['audiencia','tarefa','reuniao','prazo'];
            $tipo = $_POST['tipo'] ?? 'tarefa';
            if (!in_array($tipo, $tipos_validos)) {
                $tipo = 'tarefa';
            }

            $motivo = $_POST['motivo'] ?? 'COMPROMISSOS';

            $stmt = $db->prepare("INSERT INTO agenda 
                (usuario_id, escritorio_id, titulo, descricao, tipo, processo_id, cliente_id, data_inicio, local_evento, status, cor_evento, created_at, motivo) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendente', ?, NOW(), ?)");

            $stmt->execute([
                $usuario_id,
                $escritorio_id, // ← NOVO!
                trim($_POST['titulo'] ?? ''),
                trim($_POST['descricao'] ?? ''),
                $tipo,
                !empty($_POST['processo_id']) ? (int) $_POST['processo_id'] : null,
                !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null,
                $data_inicio,
                trim($_POST['local_evento'] ?? ''),
                $_POST['cor_evento'] ?? '#667eea',
                $motivo
            ]);

            header('Location: agenda.php?msg=criado');
            exit();

        } catch (PDOException $e) {
            $error = "Erro ao criar evento: " . $e->getMessage();
        }
    }

    // ✅ EDIT com verificação de escritório
    if ($action === 'edit') {
        try {
            // Verificar se o evento pertence ao escritório
            $stmtCheck = $db->prepare("
                SELECT a.id FROM agenda a
                WHERE a.id = ? AND a.escritorio_id = ?
            ");
            $stmtCheck->execute([(int) $_POST['id'], $escritorio_id]);
            if (!$stmtCheck->fetch()) {
                $error = "Evento não pertence ao seu escritório!";
                goto skip_edit;
            }

            // Montagem segura da data
            if (!empty($_POST['ano']) && !empty($_POST['mes']) && !empty($_POST['dia'])) {
                $data_inicio = $_POST['ano'] . '-' .
                    str_pad($_POST['mes'], 2, '0', STR_PAD_LEFT) . '-' .
                    str_pad($_POST['dia'], 2, '0', STR_PAD_LEFT) . ' ' .
                    ($_POST['hora'] ?? '09:00') . ':00';
            } else {
                $data_inicio = null;
            }

            $tipos_validos = ['audiencia','tarefa','reuniao','prazo'];
            $tipo = $_POST['tipo'] ?? 'tarefa';
            if (!in_array($tipo, $tipos_validos)) {
                $tipo = 'tarefa';
            }

            $motivo = $_POST['motivo'] ?? 'COMPROMISSOS';

            $stmt = $db->prepare("UPDATE agenda SET 
                titulo = ?,
                descricao = ?,
                tipo = ?,
                processo_id = ?,
                cliente_id = ?,
                data_inicio = ?,
                local_evento = ?,
                cor_evento = ?,
                motivo = ?
                WHERE id = ? AND escritorio_id = ?");

            $stmt->execute([
                trim($_POST['titulo'] ?? ''),
                trim($_POST['descricao'] ?? ''),
                $tipo,
                !empty($_POST['processo_id']) ? (int) $_POST['processo_id'] : null,
                !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null,
                $data_inicio,
                trim($_POST['local_evento'] ?? ''),
                $_POST['cor_evento'] ?? '#667eea',
                $motivo,
                (int) $_POST['id'],
                $escritorio_id
            ]);

            header('Location: agenda.php?msg=editado');
            exit();

        } catch (PDOException $e) {
            $error = "Erro ao editar evento: " . $e->getMessage();
        }
        skip_edit:;
    }

    // ✅ DELETE com verificação de escritório
    if ($action === 'delete') {
        try {
            $stmt = $db->prepare("DELETE FROM agenda WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([(int) $_POST['id'], $escritorio_id]);
            header('Location: agenda.php?msg=excluido');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao excluir: " . $e->getMessage();
        }
    }

    // ✅ CONCLUIR com verificação de escritório
    if ($action === 'concluir') {
        try {
            $stmt = $db->prepare("UPDATE agenda SET status = 'concluido' WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([(int) $_POST['id'], $escritorio_id]);
            header('Location: agenda.php?msg=concluido');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao concluir: " . $e->getMessage();
        }
    }
}

// ============================================================
// ✅ CORRIGIDO: Buscar evento para edição (com escritório)
// ============================================================
$edit_evento = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("
        SELECT a.* 
        FROM agenda a
        WHERE a.id = ? AND a.escritorio_id = ?
    ");
    $stmt->execute([(int) $_GET['edit'], $escritorio_id]);
    $edit_evento = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ============================================================
// ✅ CORRIGIDO: Buscar todos os eventos do escritório
// ============================================================
$stmt = $db->prepare("
    SELECT a.*, c.nome as cliente_nome, p.titulo as processo_titulo 
    FROM agenda a 
    LEFT JOIN clientes c ON a.cliente_id = c.id 
    LEFT JOIN processos p ON a.processo_id = p.id 
    WHERE a.escritorio_id = ?
    ORDER BY a.data_inicio ASC
");
$stmt->execute([$escritorio_id]);
$eventos = $stmt->fetchAll();

// Labels de motivo
$motivo_labels = [
    'COMPROMISSOS'      => 'Compromissos',
    'PERICIA_MEDICA'    => 'Perícia Médica',
    'AVALIACAO_SOCIAL'  => 'Avaliação Social',
    'AUDIENCIA'         => 'Audiência',
];

$motivo_cores = [
    'COMPROMISSOS'      => '#667eea',
    'PERICIA_MEDICA'    => '#f59e0b',
    'AVALIACAO_SOCIAL'  => '#10b981',
    'AUDIENCIA'         => '#ef4444',
];

function tipoParaMotivo(string $tipo): string {
    $mapa = [
        'audiencia' => 'AUDIENCIA',
        'tarefa'    => 'COMPROMISSOS',
        'reuniao'   => 'COMPROMISSOS',
        'prazo'     => 'COMPROMISSOS',
        'COMPROMISSOS'     => 'COMPROMISSOS',
        'PERICIA_MEDICA'   => 'PERICIA_MEDICA',
        'AVALIACAO_SOCIAL' => 'AVALIACAO_SOCIAL',
        'AUDIENCIA'        => 'AUDIENCIA',
    ];
    return $mapa[$tipo] ?? 'COMPROMISSOS';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }

        .main-content { margin-left: 280px; padding: 30px; }

        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 1.8rem; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .header h1 i { color: #667eea; }

        .btn { padding: 10px 20px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none; font-size: 0.9rem; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; box-shadow: 0 4px 12px rgba(102,126,234,0.3); }
        .btn-primary:hover { transform: translateY(-2px); }
        .btn-danger { background: #ef4444; color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }

        .eventos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(370px, 1fr)); gap: 20px; }
        .card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: all 0.3s; }
        .card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .card-top-bar { height: 5px; }
        .card-header { padding: 18px 20px 10px; border-bottom: 1px solid #e2e8f0; }
        .card-title { font-weight: 700; font-size: 1.05rem; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
        .badge-motivo { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 600; color: white; white-space: nowrap; }
        .badge-status { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.72rem; font-weight: 600; }
        .badge-pendente { background: #fef3c7; color: #92400e; }
        .badge-concluido { background: #d1fae5; color: #065f46; }
        .badge-cancelado { background: #fee2e2; color: #991b1b; }
        .card-body { padding: 16px 20px; }
        .info-row { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 10px; font-size: 0.85rem; color: #6b7280; flex-wrap: wrap; }
        .info-row i { width: 18px; color: #667eea; margin-top: 2px; flex-shrink: 0; }
        .descricao-box { background: #f9fafb; padding: 10px 12px; border-radius: 10px; font-size: 0.83rem; color: #4b5563; margin-top: 8px; line-height: 1.5; }
        .card-footer { padding: 13px 20px; background: #f9fafb; display: flex; justify-content: flex-end; gap: 8px; border-top: 1px solid #e5e7eb; flex-wrap: wrap; }

        .calendar-section { background: white; border-radius: 20px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); margin-bottom: 28px; }
        .cal-nav { display: flex; align-items: center; justify-content: space-between; margin-bottom: 18px; flex-wrap: wrap; gap: 10px; }
        .cal-nav h2 { font-size: 1.2rem; font-weight: 700; color: #2d3748; min-width: 180px; text-align: center; }
        .cal-arrow { background: #f3f4f6; border: 1px solid #e2e8f0; border-radius: 8px; width: 34px; height: 34px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s; }
        .cal-arrow:hover { background: #e0e7ff; color: #667eea; }
        .cal-weekdays { display: grid; grid-template-columns: repeat(7,1fr); text-align: center; font-weight: 600; font-size: 0.8rem; color: #6b7280; padding: 10px 0; background: #f9fafb; border-radius: 10px; margin-bottom: 8px; }
        .cal-grid { display: grid; grid-template-columns: repeat(7,1fr); }
        .cal-day { border: 1px solid #f0f0f0; padding: 8px; min-height: 90px; cursor: pointer; transition: background 0.2s; }
        .cal-day:hover { background: #f0f4ff; }
        .cal-day.other-month { background: #fafafa; color: #c4c4c4; }
        .cal-day.today { background: #eff6ff; border: 2px solid #667eea; }
        .day-num { font-weight: 600; font-size: 0.9rem; margin-bottom: 5px; }
        .day-events-cal { display: flex; flex-direction: column; gap: 3px; }
        .ev-pill { font-size: 0.65rem; padding: 2px 5px; border-radius: 4px; color: white; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; cursor: pointer; }

        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 2000; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 24px; width: 100%; max-width: 580px; max-height: 92vh; overflow-y: auto; }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 24px 24px 0 0; }
        .modal-header h3 { font-size: 1.1rem; }
        .modal-close { background: none; border: none; color: white; font-size: 1.6rem; cursor: pointer; line-height: 1; }
        .modal-body { padding: 22px 24px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.84rem; color: #374151; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 13px; border: 2px solid #e5e7eb; border-radius: 11px; font-size: 0.88rem; font-family: inherit; transition: all 0.2s; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        .form-row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; }
        .form-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; padding-top: 16px; border-top: 1px solid #e5e7eb; }

        .message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; background: #d1fae5; color: #065f46; display: flex; align-items: center; gap: 10px; }
        .message.error { background: #fee2e2; color: #dc2626; }

        .filters-bar { background: white; padding: 14px 18px; border-radius: 16px; margin-bottom: 22px; display: flex; gap: 12px; flex-wrap: wrap; align-items: center; box-shadow: 0 1px 3px rgba(0,0,0,0.08); }
        .filters-bar input, .filters-bar select { padding: 8px 13px; border: 1px solid #e5e7eb; border-radius: 9px; font-size: 0.85rem; min-width: 160px; }

        .view-toggle { display: flex; gap: 6px; margin-bottom: 22px; }
        .view-btn { padding: 8px 16px; border: 2px solid #e5e7eb; border-radius: 10px; background: white; cursor: pointer; font-size: 0.85rem; font-weight: 600; color: #6b7280; transition: all 0.2s; }
        .view-btn.active { background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-color: transparent; }

        .badge-count { font-size: 0.8rem; background: #e0e7ff; color: #667eea; padding: 4px 12px; border-radius: 20px; margin-left: 10px; }

        .empty-state { text-align: center; padding: 60px 20px; background: white; border-radius: 20px; }
        .empty-state i { font-size: 4rem; color: #d1d5db; margin-bottom: 20px; display: block; }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 15px; }
            .eventos-grid { grid-template-columns: 1fr; }
            .form-row, .form-row-3 { grid-template-columns: 1fr; }
            .cal-day { min-height: 60px; font-size: 0.75rem; padding: 5px; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-calendar-alt"></i>
                Minha Agenda
                <span class="badge-count"><?= count($eventos) ?> evento(s)</span>
            </h1>
            <button class="btn btn-primary" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Novo Evento
            </button>
        </div>

        <?php if ($msg === 'criado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Evento criado com sucesso!</div>
        <?php elseif ($msg === 'editado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Evento atualizado com sucesso!</div>
        <?php elseif ($msg === 'excluido'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Evento excluído com sucesso!</div>
        <?php elseif ($msg === 'concluido'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Evento marcado como concluído!</div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error"><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></div>
        <?php endif; ?>

        <div class="view-toggle">
            <button class="view-btn active" id="btnViewCalendar" onclick="switchView('calendar')">
                <i class="fas fa-calendar-alt"></i> Calendário
            </button>
            <button class="view-btn" id="btnViewList" onclick="switchView('list')">
                <i class="fas fa-list"></i> Lista
            </button>
        </div>

        <div id="viewCalendar">
            <div class="calendar-section">
                <div class="cal-nav">
                    <button class="cal-arrow" onclick="prevMonth()"><i class="fas fa-chevron-left"></i></button>
                    <h2 id="calTitle"></h2>
                    <button class="cal-arrow" onclick="nextMonth()"><i class="fas fa-chevron-right"></i></button>
                    <button class="btn btn-secondary btn-sm" onclick="goToToday()" style="margin-left: 10px;">
                        <i class="fas fa-calendar-check"></i> Hoje
                    </button>
                </div>
                <div class="cal-weekdays">
                    <div>Dom</div><div>Seg</div><div>Ter</div><div>Qua</div><div>Qui</div><div>Sex</div><div>Sáb</div>
                </div>
                <div id="calGrid" class="cal-grid"></div>
            </div>
        </div>

        <div id="viewList" style="display:none;">
            <div class="filters-bar">
                <i class="fas fa-search" style="color:#9ca3af;"></i>
                <input type="text" id="filterSearch" placeholder="Buscar por título ou local...">
                <select id="filterMotivo">
                    <option value="">Todos os tipos</option>
                    <?php foreach ($motivo_labels as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="filterStatus">
                    <option value="">Todos os status</option>
                    <option value="pendente">Pendente</option>
                    <option value="concluido">Concluído</option>
                    <option value="cancelado">Cancelado</option>
                </select>
                <button class="btn btn-secondary btn-sm" onclick="clearFilters()">
                    <i class="fas fa-times"></i> Limpar
                </button>
            </div>

            <?php if (empty($eventos)): ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-xmark"></i>
                    <p>Nenhum evento cadastrado ainda</p>
                    <button class="btn btn-primary" onclick="openCreateModal()" style="margin-top:15px;">
                        <i class="fas fa-plus"></i> Criar primeiro evento
                    </button>
                </div>
            <?php else: ?>
                <div class="eventos-grid" id="eventosGrid">
                    <?php foreach ($eventos as $ev):
                        $motivo_key = tipoParaMotivo($ev['tipo'] ?? '');
                        $cor = $ev['cor_evento'] ?? ($motivo_cores[$motivo_key] ?? '#667eea');
                        $motivo_label = $motivo_labels[$motivo_key] ?? ucfirst($ev['tipo'] ?? '');
                        $data_obj = new DateTime($ev['data_inicio']);
                    ?>
                    <div class="card"
                         data-motivo="<?= e($motivo_key) ?>"
                         data-status="<?= e($ev['status'] ?? 'pendente') ?>"
                         data-search="<?= e(strtolower($ev['titulo'] . ' ' . ($ev['local_evento'] ?? '') . ' ' . ($ev['descricao'] ?? ''))) ?>">
                        <div class="card-top-bar" style="background:<?= e($cor) ?>;"></div>
                        <div class="card-header">
                            <div class="card-title">
                                <span><?= e($ev['titulo']) ?></span>
                                <span class="badge-motivo" style="background:<?= e($cor) ?>;"><?= e($motivo_label) ?></span>
                            </div>
                            <span class="badge-status badge-<?= e($ev['status'] ?? 'pendente') ?>">
                                <?php
                                    $status_labels = ['pendente'=>'Pendente','concluido'=>'Concluído','cancelado'=>'Cancelado'];
                                    echo e($status_labels[$ev['status'] ?? 'pendente'] ?? ucfirst($ev['status'] ?? ''));
                                ?>
                            </span>
                        </div>
                        <div class="card-body">
                            <div class="info-row">
                                <i class="fas fa-calendar"></i>
                                <span><?= $data_obj->format('d/m/Y') ?> às <?= $data_obj->format('H:i') ?></span>
                            </div>
                            <?php if (!empty($ev['local_evento'])): ?>
                            <div class="info-row">
                                <i class="fas fa-map-marker-alt"></i>
                                <span><?= e($ev['local_evento']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($ev['cliente_nome'])): ?>
                            <div class="info-row">
                                <i class="fas fa-user"></i>
                                <span><?= e($ev['cliente_nome']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($ev['processo_titulo'])): ?>
                            <div class="info-row">
                                <i class="fas fa-gavel"></i>
                                <span><?= e($ev['processo_titulo']) ?></span>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($ev['descricao'])): ?>
                            <div class="descricao-box">
                                <i class="fas fa-file-alt" style="margin-right:6px;"></i>
                                <?= e(mb_strlen($ev['descricao']) > 120 ? mb_substr($ev['descricao'], 0, 120) . '...' : $ev['descricao']) ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="card-footer">
                            <?php if (($ev['status'] ?? 'pendente') !== 'concluido'): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="concluir">
                                
                                <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
                                <button type="submit" class="btn btn-success btn-sm">
                                    <i class="fas fa-check"></i> Concluir
                                </button>
                            </form>
                            <?php endif; ?>
                            <a href="?edit=<?= (int)$ev['id'] ?>" class="btn btn-warning btn-sm">
                                <i class="fas fa-edit"></i> Editar
                            </a>
                            <form method="POST" onsubmit="return confirm('Excluir este evento?')" style="display:inline;">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">
                                    <i class="fas fa-trash"></i> Excluir
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal Criar Evento -->
    <div class="modal" id="createModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-calendar-plus"></i> Novo Evento</h3>
                <button class="modal-close" onclick="closeCreateModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="create">

                    <div class="form-group">
                        <label>Título *</label>
                        <input type="text" name="titulo" required placeholder="Ex: Audiência de instrução">
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-map-marker-alt"></i> Local</label>
                        <input type="text" name="local_evento" placeholder="Ex: Fórum Central, Sala 3">
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-tag"></i> Motivo *</label>
                        <select name="motivo" required>
                            <option value="">Selecione o tipo</option>
                            <option value="COMPROMISSOS">COMPROMISSOS</option>
                            <option value="PERICIA_MEDICA">PERÍCIA MÉDICA</option>
                            <option value="AVALIACAO_SOCIAL">AVALIAÇÃO SOCIAL</option>
                            <option value="AUDIENCIA">AUDIENCIA</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-align-left"></i> Descrição</label>
                        <textarea name="descricao" rows="3" placeholder="Detalhes, observações, prazos..."></textarea>
                    </div>

                    <div class="form-row-3">
                        <div class="form-group">
                            <label>Dia *</label>
                            <input type="number" name="dia" id="createDia" min="1" max="31" required>
                        </div>
                        <div class="form-group">
                            <label>Mês *</label>
                            <input type="number" name="mes" id="createMes" min="1" max="12" required>
                        </div>
                        <div class="form-group">
                            <label>Ano *</label>
                            <input type="number" name="ano" id="createAno" min="2000" max="2099" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-clock"></i> Hora *</label>
                        <input type="time" name="hora" value="09:00" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id">
                                <option value="">Selecione</option>
                                <?php foreach ($clientes as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Processo</label>
                            <select name="processo_id">
                                <option value="">Selecione</option>
                                <?php foreach ($processos_list as $pr): ?>
                                    <option value="<?= (int)$pr['id'] ?>"><?= e($pr['titulo']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-palette"></i> Cor</label>
                        <select name="cor_evento">
                            <option value="#667eea">Azul (Padrão)</option>
                            <option value="#10b981">Verde</option>
                            <option value="#ef4444">Vermelho</option>
                            <option value="#f59e0b">Laranja</option>
                            <option value="#8b5cf6">Roxo</option>
                            <option value="#06b6d4">Turquesa</option>
                        </select>
                    </div>

                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Salvar Evento</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Editar Evento -->
    <?php if ($edit_evento): 
        $motivo_edit = tipoParaMotivo($edit_evento['tipo'] ?? '');
        $data_edit = new DateTime($edit_evento['data_inicio']);
    ?>
    <div class="modal active" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Editar Evento</h3>
                <a href="agenda.php" class="modal-close">&times;</a>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" value="<?= (int)$edit_evento['id'] ?>">

                    <div class="form-group">
                        <label>Título *</label>
                        <input type="text" name="titulo" value="<?= e($edit_evento['titulo']) ?>" required>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-map-marker-alt"></i> Local</label>
                        <input type="text" name="local_evento" value="<?= e($edit_evento['local_evento'] ?? '') ?>" placeholder="Ex: Fórum Central, Sala 3">
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-tag"></i> Motivo *</label>
                        <select name="motivo" required>
                            <option value="">Selecione o tipo</option>
                            <option value="COMPROMISSOS" <?= $motivo_edit === 'COMPROMISSOS' ? 'selected' : '' ?>>COMPROMISSOS</option>
                            <option value="PERICIA_MEDICA" <?= $motivo_edit === 'PERICIA_MEDICA' ? 'selected' : '' ?>>PERÍCIA MÉDICA</option>
                            <option value="AVALIACAO_SOCIAL" <?= $motivo_edit === 'AVALIACAO_SOCIAL' ? 'selected' : '' ?>>AVALIAÇÃO SOCIAL</option>
                            <option value="AUDIENCIA" <?= $motivo_edit === 'AUDIENCIA' ? 'selected' : '' ?>>AUDIENCIA</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-align-left"></i> Descrição</label>
                        <textarea name="descricao" rows="3"><?= e($edit_evento['descricao'] ?? '') ?></textarea>
                    </div>

                    <div class="form-row-3">
                        <div class="form-group">
                            <label>Dia *</label>
                            <input type="number" name="dia" value="<?= $data_edit->format('d') ?>" min="1" max="31" required>
                        </div>
                        <div class="form-group">
                            <label>Mês *</label>
                            <input type="number" name="mes" value="<?= $data_edit->format('m') ?>" min="1" max="12" required>
                        </div>
                        <div class="form-group">
                            <label>Ano *</label>
                            <input type="number" name="ano" value="<?= $data_edit->format('Y') ?>" min="2000" max="2099" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-clock"></i> Hora *</label>
                        <input type="time" name="hora" value="<?= $data_edit->format('H:i') ?>" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id">
                                <option value="">Selecione</option>
                                <?php foreach ($clientes as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>" <?= ($edit_evento['cliente_id'] == $c['id']) ? 'selected' : '' ?>>
                                        <?= e($c['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Processo</label>
                            <select name="processo_id">
                                <option value="">Selecione</option>
                                <?php foreach ($processos_list as $pr): ?>
                                    <option value="<?= (int)$pr['id'] ?>" <?= ($edit_evento['processo_id'] == $pr['id']) ? 'selected' : '' ?>>
                                        <?= e($pr['titulo']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-palette"></i> Cor</label>
                        <select name="cor_evento">
                            <option value="#667eea" <?= ($edit_evento['cor_evento'] ?? '') === '#667eea' ? 'selected' : '' ?>>Azul (Padrão)</option>
                            <option value="#10b981" <?= ($edit_evento['cor_evento'] ?? '') === '#10b981' ? 'selected' : '' ?>>Verde</option>
                            <option value="#ef4444" <?= ($edit_evento['cor_evento'] ?? '') === '#ef4444' ? 'selected' : '' ?>>Vermelho</option>
                            <option value="#f59e0b" <?= ($edit_evento['cor_evento'] ?? '') === '#f59e0b' ? 'selected' : '' ?>>Laranja</option>
                            <option value="#8b5cf6" <?= ($edit_evento['cor_evento'] ?? '') === '#8b5cf6' ? 'selected' : '' ?>>Roxo</option>
                            <option value="#06b6d4" <?= ($edit_evento['cor_evento'] ?? '') === '#06b6d4' ? 'selected' : '' ?>>Turquesa</option>
                        </select>
                    </div>

                    <div class="form-actions">
                        <a href="agenda.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Atualizar Evento</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script>
        const eventosPHP = <?php
            $evJson = [];
            foreach ($eventos as $ev) {
                $motivo_key = tipoParaMotivo($ev['tipo'] ?? '');
                $evJson[] = [
                    'id'         => (int) $ev['id'],
                    'titulo'     => $ev['titulo'],
                    'data'       => $ev['data_inicio'],
                    'cor'        => $ev['cor_evento'] ?? '#667eea',
                    'motivo'     => $motivo_key,
                    'local'      => $ev['local_evento'] ?? '',
                    'descricao'  => $ev['descricao'] ?? '',
                    'status'     => $ev['status'] ?? 'pendente',
                ];
            }
            echo json_encode($evJson, JSON_UNESCAPED_UNICODE);
        ?>;

        function switchView(view) {
            document.getElementById('viewCalendar').style.display = view === 'calendar' ? 'block' : 'none';
            document.getElementById('viewList').style.display = view === 'list' ? 'block' : 'none';
            document.getElementById('btnViewCalendar').classList.toggle('active', view === 'calendar');
            document.getElementById('btnViewList').classList.toggle('active', view === 'list');
        }

        let calDate = new Date();

        function renderCalendar() {
            const year = calDate.getFullYear();
            const month = calDate.getMonth();
            const months = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
            document.getElementById('calTitle').textContent = `${months[month]} ${year}`;

            const firstDay = new Date(year, month, 1).getDay();
            const daysInMonth = new Date(year, month + 1, 0).getDate();
            const daysInPrev = new Date(year, month, 0).getDate();

            const grid = document.getElementById('calGrid');
            grid.innerHTML = '';

            const today = new Date();

            for (let i = 0; i < 42; i++) {
                const cell = document.createElement('div');
                cell.className = 'cal-day';
                let cellDate;

                if (i < firstDay) {
                    const d = daysInPrev - firstDay + i + 1;
                    cellDate = new Date(year, month - 1, d);
                    cell.classList.add('other-month');
                } else if (i - firstDay >= daysInMonth) {
                    const d = i - firstDay - daysInMonth + 1;
                    cellDate = new Date(year, month + 1, d);
                    cell.classList.add('other-month');
                } else {
                    const d = i - firstDay + 1;
                    cellDate = new Date(year, month, d);
                }

                if (cellDate.toDateString() === today.toDateString()) cell.classList.add('today');

                const numDiv = document.createElement('div');
                numDiv.className = 'day-num';
                numDiv.textContent = cellDate.getDate();
                cell.appendChild(numDiv);

                const evContainer = document.createElement('div');
                evContainer.className = 'day-events-cal';

                const dayEvs = eventosPHP.filter(e => {
                    const d = new Date(e.data);
                    return d.getFullYear() === cellDate.getFullYear() &&
                           d.getMonth() === cellDate.getMonth() &&
                           d.getDate() === cellDate.getDate();
                });

                dayEvs.slice(0, 3).forEach(ev => {
                    const pill = document.createElement('div');
                    pill.className = 'ev-pill';
                    pill.style.backgroundColor = ev.cor;
                    const hora = new Date(ev.data).toLocaleTimeString('pt-BR', {hour:'2-digit', minute:'2-digit'});
                    pill.textContent = `${hora} ${ev.titulo.substring(0,18)}`;
                    pill.onclick = e => { e.stopPropagation(); openEditById(ev.id); };
                    evContainer.appendChild(pill);
                });

                if (dayEvs.length > 3) {
                    const more = document.createElement('div');
                    more.className = 'ev-pill';
                    more.style.backgroundColor = '#9ca3af';
                    more.textContent = `+${dayEvs.length - 3} mais`;
                    evContainer.appendChild(more);
                }

                cell.appendChild(evContainer);
                cell.onclick = () => openCreateModalWithDate(cellDate);
                grid.appendChild(cell);
            }
        }

        function prevMonth() { calDate.setMonth(calDate.getMonth() - 1); renderCalendar(); }
        function nextMonth() { calDate.setMonth(calDate.getMonth() + 1); renderCalendar(); }
        function goToToday() { calDate = new Date(); renderCalendar(); }

        function openCreateModal() {
            const now = new Date();
            document.getElementById('createDia').value = now.getDate();
            document.getElementById('createMes').value = now.getMonth() + 1;
            document.getElementById('createAno').value = now.getFullYear();
            document.getElementById('createModal').classList.add('active');
        }

        function openCreateModalWithDate(date) {
            document.getElementById('createDia').value = date.getDate();
            document.getElementById('createMes').value = date.getMonth() + 1;
            document.getElementById('createAno').value = date.getFullYear();
            document.getElementById('createModal').classList.add('active');
        }

        function closeCreateModal() {
            document.getElementById('createModal').classList.remove('active');
        }

        function openEditById(id) {
            window.location.href = `agenda.php?edit=${id}`;
        }

        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this && !this.id.startsWith('edit')) {
                    this.classList.remove('active');
                }
            });
        });

        function applyFilters() {
            const search = document.getElementById('filterSearch').value.toLowerCase();
            const motivo = document.getElementById('filterMotivo').value;
            const status = document.getElementById('filterStatus').value;
            document.querySelectorAll('#eventosGrid .card').forEach(card => {
                let show = true;
                if (search && !card.dataset.search.includes(search)) show = false;
                if (motivo && card.dataset.motivo !== motivo) show = false;
                if (status && card.dataset.status !== status) show = false;
                card.style.display = show ? '' : 'none';
            });
        }

        function clearFilters() {
            document.getElementById('filterSearch').value = '';
            document.getElementById('filterMotivo').value = '';
            document.getElementById('filterStatus').value = '';
            applyFilters();
        }

        document.addEventListener('DOMContentLoaded', function() {
            renderCalendar();

            const fs = document.getElementById('filterSearch');
            const fm = document.getElementById('filterMotivo');
            const fst = document.getElementById('filterStatus');
            if (fs) fs.addEventListener('input', applyFilters);
            if (fm) fm.addEventListener('change', applyFilters);
            if (fst) fst.addEventListener('change', applyFilters);
        });
    </script>
</body>
</html>