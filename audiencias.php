<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'includes/functions.php';

$db = Database::getConnection();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            $query = "INSERT INTO agenda (titulo, descricao, tipo, processo_id, cliente_id, 
                      data_inicio, data_fim, local_evento, status, notificar_antes, cor_evento) 
                      VALUES (:titulo, :descricao, 'audiencia', :processo_id, :cliente_id, 
                      :data_inicio, :data_fim, :local_evento, :status, :notificar_antes, '#f56565')";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':titulo' => $_POST['titulo'],
                ':descricao' => $_POST['descricao'] ?? '',
                ':processo_id' => $_POST['processo_id'] ?: null,
                ':cliente_id' => $_POST['cliente_id'] ?: null,
                ':data_inicio' => $_POST['data_inicio'] . ' ' . ($_POST['hora_inicio'] ?? '09:00:00'),
                ':data_fim' => $_POST['data_fim'] ? $_POST['data_fim'] . ' ' . ($_POST['hora_fim'] ?? '10:00:00') : null,
                ':local_evento' => $_POST['local_evento'] ?? '',
                ':status' => $_POST['status'] ?? 'pendente',
                ':notificar_antes' => $_POST['notificar_antes'] ?? 60
            ]);
            
            if ($result) {
                $id = $db->lastInsertId();
                registrarLog($db, $_SESSION['usuario_id'], 'criar_audiencia', 'agenda', $id);
                criarNotificacao($db, $_SESSION['usuario_id'], 'Audiência agendada', 
                               "Audiência '{$_POST['titulo']}' foi agendada para " . date('d/m/Y', strtotime($_POST['data_inicio'])), 'success');
                $success = "Audiência agendada com sucesso!";
            } else {
                $error = "Erro ao agendar audiência";
            }
        } elseif ($_POST['action'] == 'edit') {
            $query = "UPDATE agenda SET 
                      titulo = :titulo,
                      descricao = :descricao,
                      processo_id = :processo_id,
                      cliente_id = :cliente_id,
                      data_inicio = :data_inicio,
                      data_fim = :data_fim,
                      local_evento = :local_evento,
                      status = :status,
                      notificar_antes = :notificar_antes
                      WHERE id = :id AND tipo = 'audiencia'";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':titulo' => $_POST['titulo'],
                ':descricao' => $_POST['descricao'] ?? '',
                ':processo_id' => $_POST['processo_id'] ?: null,
                ':cliente_id' => $_POST['cliente_id'] ?: null,
                ':data_inicio' => $_POST['data_inicio'] . ' ' . ($_POST['hora_inicio'] ?? '09:00:00'),
                ':data_fim' => $_POST['data_fim'] ? $_POST['data_fim'] . ' ' . ($_POST['hora_fim'] ?? '10:00:00') : null,
                ':local_evento' => $_POST['local_evento'] ?? '',
                ':status' => $_POST['status'] ?? 'pendente',
                ':notificar_antes' => $_POST['notificar_antes'] ?? 60
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'editar_audiencia', 'agenda', $_POST['id']);
                $success = "Audiência atualizada com sucesso!";
            } else {
                $error = "Erro ao atualizar audiência";
            }
        } elseif ($_POST['action'] == 'delete') {
            $query = "DELETE FROM agenda WHERE id = :id AND tipo = 'audiencia'";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id']]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'excluir_audiencia', 'agenda', $_POST['id']);
                $success = "Audiência excluída com sucesso!";
            } else {
                $error = "Erro ao excluir audiência";
            }
        } elseif ($_POST['action'] == 'marcar_realizada') {
            $query = "UPDATE agenda SET status = 'concluido' WHERE id = :id AND tipo = 'audiencia'";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id']]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'realizar_audiencia', 'agenda', $_POST['id']);
                $success = "Audiência marcada como realizada!";
            } else {
                $error = "Erro ao marcar audiência";
            }
        } elseif ($_POST['action'] == 'marcar_cancelada') {
            $query = "UPDATE agenda SET status = 'cancelado' WHERE id = :id AND tipo = 'audiencia'";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id']]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'cancelar_audiencia', 'agenda', $_POST['id']);
                $success = "Audiência cancelada!";
            } else {
                $error = "Erro ao cancelar audiência";
            }
        }
    }
}

// Filtros
$status_filtro = isset($_GET['status']) ? $_GET['status'] : '';
$data_inicio_filtro = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-d');
$data_fim_filtro = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-d', strtotime('+30 days'));

// Buscar audiências
$query = "SELECT a.*, 
          p.titulo as processo_titulo, 
          p.numero as processo_numero,
          c.nome as cliente_nome,
          c.celular as cliente_celular,
          c.email as cliente_email
          FROM agenda a
          LEFT JOIN processos p ON a.processo_id = p.id
          LEFT JOIN clientes c ON a.cliente_id = c.id
          WHERE a.tipo = 'audiencia'
          AND a.data_inicio BETWEEN :data_inicio AND :data_fim";
          
if ($status_filtro) {
    $query .= " AND a.status = :status";
}

$query .= " ORDER BY a.data_inicio ASC";

$stmt = $db->prepare($query);
$params = [
    ':data_inicio' => $data_inicio_filtro . ' 00:00:00',
    ':data_fim' => $data_fim_filtro . ' 23:59:59'
];
if ($status_filtro) {
    $params[':status'] = $status_filtro;
}
$stmt->execute($params);
$audiencias = $stmt->fetchAll();

// Buscar clientes para o select
$query = "SELECT id, nome FROM clientes ORDER BY nome";
$stmt = $db->prepare($query);
$stmt->execute();
$clientes = $stmt->fetchAll();

// Buscar processos para o select
$query = "SELECT id, titulo, numero FROM processos ORDER BY titulo";
$stmt = $db->prepare($query);
$stmt->execute();
$processos = $stmt->fetchAll();

// Estatísticas
$stats = [
    'total' => count($audiencias),
    'pendentes' => 0,
    'realizadas' => 0,
    'canceladas' => 0,
    'hoje' => 0
];

foreach ($audiencias as $a) {
    if ($a['status'] == 'pendente') $stats['pendentes']++;
    if ($a['status'] == 'concluido') $stats['realizadas']++;
    if ($a['status'] == 'cancelado') $stats['canceladas']++;
    if (date('Y-m-d', strtotime($a['data_inicio'])) == date('Y-m-d')) $stats['hoje']++;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audiências - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="style.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f8fafc;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
            }
        }
        
        .sidebar.collapsed ~ .main-content {
            margin-left: 80px;
        }
        
        @media (max-width: 768px) {
            .sidebar.collapsed ~ .main-content {
                margin-left: 0;
            }
        }
        
        /* Top Bar */
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 30px;
            background: white;
            border-bottom: 1px solid #e5e7eb;
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .toggle-sidebar {
            cursor: pointer;
            font-size: 20px;
            color: #4b5563;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        /* Page Header */
        .page-header {
            padding: 25px 30px 0 30px;
        }
        
        .page-title {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 8px;
        }
        
        .page-subtitle {
            color: #6b7280;
            font-size: 14px;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            padding: 25px 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }
        
        .stat-icon.total { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.pendentes { background: #fef3c7; color: #d97706; }
        .stat-icon.realizadas { background: #d1fae5; color: #059669; }
        .stat-icon.canceladas { background: #fee2e2; color: #dc2626; }
        .stat-icon.hoje { background: #ede9fe; color: #7c3aed; }
        
        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .stat-label {
            font-size: 14px;
            color: #6b7280;
            margin-top: 5px;
        }
        
        /* Filters */
        .filters-bar {
            background: white;
            margin: 0 30px 25px 30px;
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }
        
        .filter-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #6b7280;
            margin-bottom: 5px;
            text-transform: uppercase;
        }
        
        .filter-group input, .filter-group select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.2s;
        }
        
        .filter-group input:focus, .filter-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .btn-filter {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .btn-filter:hover {
            transform: translateY(-2px);
        }
        
        /* Action Buttons */
        .action-buttons {
            padding: 0 30px 20px 30px;
            display: flex;
            justify-content: flex-end;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102,126,234,0.4);
        }
        
        /* Audiências Grid */
        .audiencias-container {
            padding: 0 30px 30px 30px;
        }
        
        .audiencia-card {
            background: white;
            border-radius: 16px;
            margin-bottom: 16px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: all 0.3s;
            border-left: 4px solid #f56565;
        }
        
        .audiencia-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .audiencia-card.concluido {
            border-left-color: #10b981;
            opacity: 0.85;
        }
        
        .audiencia-card.cancelado {
            border-left-color: #9ca3af;
            opacity: 0.7;
        }
        
        .audiencia-content {
            padding: 20px;
        }
        
        .audiencia-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .audiencia-title {
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-pendente { background: #fef3c7; color: #d97706; }
        .status-concluido { background: #d1fae5; color: #059669; }
        .status-cancelado { background: #fee2e2; color: #dc2626; }
        
        .audiencia-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .detail-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            color: #4b5563;
        }
        
        .detail-item i {
            width: 20px;
            color: #667eea;
        }
        
        .audiencia-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 15px;
            border-top: 1px solid #f3f4f6;
        }
        
        .btn-sm {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }
        
        .btn-success { background: #10b981; color: white; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-info { background: #3b82f6; color: white; }
        
        .btn-sm:hover { transform: translateY(-1px); }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 16px;
        }
        
        .empty-state i {
            font-size: 64px;
            color: #cbd5e0;
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            color: #4b5563;
            margin-bottom: 10px;
        }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 700px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 25px;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 20px 20px 0 0;
        }
        
        .modal-header h3 {
            margin: 0;
        }
        
        .close-modal {
            font-size: 28px;
            cursor: pointer;
            color: white;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 15px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
            color: #374151;
            font-size: 14px;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            font-size: 14px;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        /* Toast */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 12px 20px;
            border-radius: 10px;
            color: white;
            z-index: 2000;
            animation: slideInRight 0.3s ease;
        }
        
        .toast.success { background: #10b981; }
        .toast.error { background: #ef4444; }
        
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        /* Loading */
        .loading {
            text-align: center;
            padding: 50px;
            color: #9ca3af;
        }
        
        @media (max-width: 640px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .audiencia-details {
                grid-template-columns: 1fr;
            }
            .filters-grid {
                grid-template-columns: 1fr;
            }
            .page-header, .stats-grid, .filters-bar, .action-buttons, .audiencias-container {
                padding-left: 15px;
                padding-right: 15px;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="top-bar">
            <div class="toggle-sidebar" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </div>
            <div class="user-menu">
                <span><?php echo $_SESSION['usuario_nome']; ?></span>
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
            </div>
        </div>
        
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-gavel" style="color: #667eea;"></i> 
                Audiências
            </h1>
            <p class="page-subtitle">Gerencie todas as audiências e compromissos do tribunal</p>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total"><i class="fas fa-calendar"></i></div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total de Audiências</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon pendentes"><i class="fas fa-clock"></i></div>
                <div class="stat-value"><?php echo $stats['pendentes']; ?></div>
                <div class="stat-label">Pendentes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon realizadas"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value"><?php echo $stats['realizadas']; ?></div>
                <div class="stat-label">Realizadas</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon canceladas"><i class="fas fa-times-circle"></i></div>
                <div class="stat-value"><?php echo $stats['canceladas']; ?></div>
                <div class="stat-label">Canceladas</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon hoje"><i class="fas fa-calendar-day"></i></div>
                <div class="stat-value"><?php echo $stats['hoje']; ?></div>
                <div class="stat-label">Audiências Hoje</div>
            </div>
        </div>
        
        <!-- Filters -->
        <div class="filters-bar">
            <form method="GET" action="">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label><i class="fas fa-filter"></i> Status</label>
                        <select name="status">
                            <option value="">Todos</option>
                            <option value="pendente" <?php echo $status_filtro == 'pendente' ? 'selected' : ''; ?>>Pendentes</option>
                            <option value="concluido" <?php echo $status_filtro == 'concluido' ? 'selected' : ''; ?>>Realizadas</option>
                            <option value="cancelado" <?php echo $status_filtro == 'cancelado' ? 'selected' : ''; ?>>Canceladas</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-calendar-alt"></i> Data Início</label>
                        <input type="date" name="data_inicio" value="<?php echo $data_inicio_filtro; ?>">
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-calendar-alt"></i> Data Fim</label>
                        <input type="date" name="data_fim" value="<?php echo $data_fim_filtro; ?>">
                    </div>
                    <div class="filter-group">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Action Buttons -->
        <div class="action-buttons">
            <button class="btn-primary" onclick="openAudienciaModal()">
                <i class="fas fa-plus"></i> Nova Audiência
            </button>
        </div>
        
        <!-- Audiências List -->
        <div class="audiencias-container">
            <?php if (empty($audiencias)): ?>
                <div class="empty-state">
                    <i class="fas fa-gavel"></i>
                    <h3>Nenhuma audiência encontrada</h3>
                    <p>Clique em "Nova Audiência" para agendar seu primeiro compromisso.</p>
                </div>
            <?php else: ?>
                <?php foreach ($audiencias as $audiencia): ?>
                    <div class="audiencia-card <?php echo $audiencia['status']; ?>">
                        <div class="audiencia-content">
                            <div class="audiencia-header">
                                <div class="audiencia-title">
                                    <?php echo htmlspecialchars($audiencia['titulo']); ?>
                                </div>
                                <div class="status-badge status-<?php echo $audiencia['status']; ?>">
                                    <i class="fas <?php 
                                        echo $audiencia['status'] == 'pendente' ? 'fa-clock' : 
                                            ($audiencia['status'] == 'concluido' ? 'fa-check' : 'fa-times'); 
                                    ?>"></i>
                                    <?php echo $audiencia['status'] == 'pendente' ? 'Pendente' : 
                                        ($audiencia['status'] == 'concluido' ? 'Realizada' : 'Cancelada'); ?>
                                </div>
                            </div>
                            
                            <div class="audiencia-details">
                                <div class="detail-item">
                                    <i class="fas fa-calendar"></i>
                                    <span><?php echo date('d/m/Y', strtotime($audiencia['data_inicio'])); ?></span>
                                </div>
                                <div class="detail-item">
                                    <i class="fas fa-clock"></i>
                                    <span><?php echo date('H:i', strtotime($audiencia['data_inicio'])); ?></span>
                                </div>
                                <?php if ($audiencia['local_evento']): ?>
                                <div class="detail-item">
                                    <i class="fas fa-location-dot"></i>
                                    <span><?php echo htmlspecialchars($audiencia['local_evento']); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if ($audiencia['processo_titulo']): ?>
                                <div class="detail-item">
                                    <i class="fas fa-folder"></i>
                                    <span><?php echo htmlspecialchars($audiencia['processo_titulo']); ?> (<?php echo $audiencia['processo_numerno'] ?? 'N/A'; ?>)</span>
                                </div>
                                <?php endif; ?>
                                <?php if ($audiencia['cliente_nome']): ?>
                                <div class="detail-item">
                                    <i class="fas fa-user"></i>
                                    <span><?php echo htmlspecialchars($audiencia['cliente_nome']); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($audiencia['descricao']): ?>
                            <div class="detail-item" style="margin-bottom: 15px;">
                                <i class="fas fa-align-left"></i>
                                <span><?php echo nl2br(htmlspecialchars(substr($audiencia['descricao'], 0, 150))); ?></span>
                            </div>
                            <?php endif; ?>
                            
                            <div class="audiencia-footer">
                                <?php if ($audiencia['status'] == 'pendente'): ?>
                                    <button class="btn-sm btn-success" onclick="marcarRealizada(<?php echo $audiencia['id']; ?>)">
                                        <i class="fas fa-check"></i> Realizada
                                    </button>
                                    <button class="btn-sm btn-warning" onclick="marcarCancelada(<?php echo $audiencia['id']; ?>)">
                                        <i class="fas fa-ban"></i> Cancelar
                                    </button>
                                <?php endif; ?>
                                <button class="btn-sm btn-info" onclick="editAudiencia(<?php echo htmlspecialchars(json_encode($audiencia)); ?>)">
                                    <i class="fas fa-edit"></i> Editar
                                </button>
                                <button class="btn-sm btn-danger" onclick="deleteAudiencia(<?php echo $audiencia['id']; ?>)">
                                    <i class="fas fa-trash"></i> Excluir
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Modal -->
    <div id="audienciaModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Nova Audiência</h3>
                <span class="close-modal" onclick="closeModal()">&times;</span>
            </div>
            <form id="audienciaForm" method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" id="action" value="add">
                    <input type="hidden" name="id" id="audiencia_id">
                    
                    <div class="form-group">
                        <label>Título *</label>
                        <input type="text" name="titulo" id="titulo" required placeholder="Ex: Audiência de Instrução">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data *</label>
                            <input type="date" name="data_inicio" id="data_inicio" required>
                        </div>
                        <div class="form-group">
                            <label>Hora Início *</label>
                            <input type="time" name="hora_inicio" id="hora_inicio" required>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data Fim</label>
                            <input type="date" name="data_fim" id="data_fim">
                        </div>
                        <div class="form-group">
                            <label>Hora Fim</label>
                            <input type="time" name="hora_fim" id="hora_fim">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Processo Relacionado</label>
                            <select name="processo_id" id="processo_id">
                                <option value="">Selecione</option>
                                <?php foreach ($processos as $processo): ?>
                                    <option value="<?php echo $processo['id']; ?>">
                                        <?php echo htmlspecialchars($processo['titulo'] . ' - ' . $processo['numero']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Cliente Relacionado</label>
                            <select name="cliente_id" id="cliente_id">
                                <option value="">Selecione</option>
                                <?php foreach ($clientes as $cliente): ?>
                                    <option value="<?php echo $cliente['id']; ?>">
                                        <?php echo htmlspecialchars($cliente['nome']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Local / Vara</label>
                        <input type="text" name="local_evento" id="local_evento" placeholder="Ex: Fórum Central - 2ª Vara Cível">
                    </div>
                    
                    <div class="form-group">
                        <label>Descrição / Observações</label>
                        <textarea name="descricao" id="descricao" rows="4" placeholder="Detalhes importantes sobre a audiência..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="status">
                            <option value="pendente">Pendente</option>
                            <option value="concluido">Realizada</option>
                            <option value="cancelado">Cancelada</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-sm" onclick="closeModal()" style="background: #e5e7eb;">Cancelar</button>
                    <button type="submit" class="btn-sm btn-success">Salvar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Delete Form -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>
    
    <form id="realizadaForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="marcar_realizada">
        <input type="hidden" name="id" id="realizada_id">
    </form>
    
    <form id="canceladaForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="marcar_cancelada">
        <input type="hidden" name="id" id="cancelada_id">
    </form>
    
    <script>
        //
        function toggleSidebar() {
            return;
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
                sidebar.classList.add('collapsed');
            }
        });
        
        function closeModal() {
            document.getElementById('audienciaModal').style.display = 'none';
        }
        
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }
        
        function openAudienciaModal() {
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Nova Audiência';
            document.getElementById('audienciaForm').reset();
            document.getElementById('audiencia_id').value = '';
            document.getElementById('data_inicio').value = new Date().toISOString().split('T')[0];
            document.getElementById('hora_inicio').value = '09:00';
            document.getElementById('audienciaModal').style.display = 'flex';
        }
        
        function editAudiencia(audiencia) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Audiência';
            document.getElementById('audiencia_id').value = audiencia.id;
            document.getElementById('titulo').value = audiencia.titulo;
            document.getElementById('data_inicio').value = audiencia.data_inicio.split(' ')[0];
            document.getElementById('hora_inicio').value = audiencia.data_inicio.split(' ')[1].substring(0, 5);
            document.getElementById('data_fim').value = audiencia.data_fim ? audiencia.data_fim.split(' ')[0] : '';
            document.getElementById('hora_fim').value = audiencia.data_fim ? audiencia.data_fim.split(' ')[1].substring(0, 5) : '';
            document.getElementById('processo_id').value = audiencia.processo_id || '';
            document.getElementById('cliente_id').value = audiencia.cliente_id || '';
            document.getElementById('local_evento').value = audiencia.local_evento || '';
            document.getElementById('descricao').value = audiencia.descricao || '';
            document.getElementById('status').value = audiencia.status;
            document.getElementById('audienciaModal').style.display = 'flex';
        }
        
        function deleteAudiencia(id) {
            if (confirm('Tem certeza que deseja excluir esta audiência?')) {
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        function marcarRealizada(id) {
            if (confirm('Marcar esta audiência como realizada?')) {
                document.getElementById('realizada_id').value = id;
                document.getElementById('realizadaForm').submit();
            }
        }
        
        function marcarCancelada(id) {
            if (confirm('Cancelar esta audiência?')) {
                document.getElementById('cancelada_id').value = id;
                document.getElementById('canceladaForm').submit();
            }
        }
        
        document.getElementById('audienciaForm').addEventListener('submit', function(e) {
            if (!document.getElementById('data_inicio').value) {
                e.preventDefault();
                showToast('Informe a data da audiência', 'error');
            }
        });
        
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        };
    </script>
</body>
</html>