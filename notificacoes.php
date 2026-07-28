<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'includes/functions.php';

$db = Database::getConnection();

// Marcar notificação como lida
if (isset($_GET['marcar_lida']) && isset($_GET['id'])) {
    $query = "UPDATE notificacoes SET lida = 1, data_leitura = NOW() 
              WHERE id = :id AND usuario_id = :usuario_id";
    $stmt = $db->prepare($query);
    $stmt->execute([
        ':id' => $_GET['id'],
        ':usuario_id' => $_SESSION['usuario_id']
    ]);
    
    if (isset($_GET['redirect'])) {
        header('Location: ' . $_GET['redirect']);
        exit;
    }
    header('Location: notificacoes.php');
    exit;
}

// Marcar todas como lidas
if (isset($_GET['marcar_todas'])) {
    $query = "UPDATE notificacoes SET lida = 1, data_leitura = NOW() 
              WHERE usuario_id = :usuario_id AND lida = 0";
    $stmt = $db->prepare($query);
    $stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
    header('Location: notificacoes.php');
    exit;
}

// Excluir notificação
if (isset($_GET['excluir']) && isset($_GET['id'])) {
    $query = "DELETE FROM notificacoes WHERE id = :id AND usuario_id = :usuario_id";
    $stmt = $db->prepare($query);
    $stmt->execute([
        ':id' => $_GET['id'],
        ':usuario_id' => $_SESSION['usuario_id']
    ]);
    header('Location: notificacoes.php');
    exit;
}

// Excluir todas as notificações
if (isset($_GET['excluir_todas'])) {
    $query = "DELETE FROM notificacoes WHERE usuario_id = :usuario_id";
    $stmt = $db->prepare($query);
    $stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
    header('Location: notificacoes.php');
    exit;
}

// Filtros
$tipo_filtro = isset($_GET['tipo']) ? $_GET['tipo'] : '';
$lida_filtro = isset($_GET['lida']) ? $_GET['lida'] : '';

// Buscar notificações
$query = "SELECT * FROM notificacoes 
          WHERE usuario_id = :usuario_id";
$params = [':usuario_id' => $_SESSION['usuario_id']];

if ($tipo_filtro) {
    $query .= " AND tipo = :tipo";
    $params[':tipo'] = $tipo_filtro;
}

if ($lida_filtro !== '') {
    $query .= " AND lida = :lida";
    $params[':lida'] = $lida_filtro;
}

$query .= " ORDER BY created_at DESC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$notificacoes = $stmt->fetchAll();

// Estatísticas
$query = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN lida = 0 THEN 1 ELSE 0 END) as nao_lidas,
            SUM(CASE WHEN tipo = 'info' THEN 1 ELSE 0 END) as info,
            SUM(CASE WHEN tipo = 'success' THEN 1 ELSE 0 END) as success,
            SUM(CASE WHEN tipo = 'warning' THEN 1 ELSE 0 END) as warning,
            SUM(CASE WHEN tipo = 'danger' THEN 1 ELSE 0 END) as danger
          FROM notificacoes 
          WHERE usuario_id = :usuario_id";
$stmt = $db->prepare($query);
$stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
$stats = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificações - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7fa;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            padding: 20px 30px;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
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
            padding: 12px 20px;
            background: white;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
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
            margin-bottom: 25px;
        }
        
        .page-title {
            font-size: 24px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 5px;
        }
        
        .page-subtitle {
            color: #6b7280;
            font-size: 14px;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            transition: all 0.2s;
            cursor: pointer;
            border: 2px solid transparent;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .stat-card.active {
            border-color: #667eea;
            background: #f8f7ff;
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 12px;
        }
        
        .stat-icon.total { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.nao_lidas { background: #fee2e2; color: #dc2626; }
        .stat-icon.info { background: #e0e7ff; color: #3b82f6; }
        .stat-icon.success { background: #d1fae5; color: #10b981; }
        .stat-icon.warning { background: #fef3c7; color: #d97706; }
        .stat-icon.danger { background: #fee2e2; color: #dc2626; }
        
        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .stat-label {
            font-size: 13px;
            color: #6b7280;
            margin-top: 5px;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .btn-action {
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            background: white;
            color: #4b5563;
            box-shadow: 0 1px 2px rgba(0,0,0,0.05);
        }
        
        .btn-action:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .btn-primary-custom {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }
        
        .btn-danger-custom {
            background: #ef4444;
            color: white;
        }
        
        /* Notificações Container */
        .notifications-container {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .notification-item {
            display: flex;
            align-items: flex-start;
            gap: 15px;
            padding: 20px;
            border-bottom: 1px solid #f3f4f6;
            transition: all 0.2s;
            cursor: pointer;
        }
        
        .notification-item:hover {
            background: #f9fafb;
        }
        
        .notification-item.unread {
            background: #f8f7ff;
        }
        
        .notification-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            flex-shrink: 0;
        }
        
        .notification-icon.info { background: #e0e7ff; color: #3b82f6; }
        .notification-icon.success { background: #d1fae5; color: #10b981; }
        .notification-icon.warning { background: #fef3c7; color: #d97706; }
        .notification-icon.danger { background: #fee2e2; color: #dc2626; }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-title {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 5px;
        }
        
        .notification-message {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 8px;
            line-height: 1.5;
        }
        
        .notification-time {
            font-size: 12px;
            color: #9ca3af;
        }
        
        .notification-actions {
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }
        
        .notification-btn {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
            background: #f3f4f6;
            color: #6b7280;
            border: none;
        }
        
        .notification-btn:hover {
            background: #e5e7eb;
            transform: scale(1.05);
        }
        
        .notification-btn.check:hover { background: #d1fae5; color: #10b981; }
        .notification-btn.trash:hover { background: #fee2e2; color: #dc2626; }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px;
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
        
        .empty-state p {
            color: #9ca3af;
        }
        
        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .notification-item {
                flex-direction: column;
            }
            .notification-actions {
                align-self: flex-end;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <!-- Top Bar -->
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
        
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-bell" style="color: #667eea;"></i> Notificações
            </h1>
            <p class="page-subtitle">Central de avisos e alertas do sistema</p>
        </div>
        
        <!-- Stats Cards (Filtros) -->
        <div class="stats-grid">
            <div class="stat-card <?php echo $tipo_filtro == '' && $lida_filtro == '' ? 'active' : ''; ?>" onclick="window.location.href='?tipo=&lida='">
                <div class="stat-icon total"><i class="fas fa-bell"></i></div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Todas</div>
            </div>
            <div class="stat-card <?php echo $lida_filtro == '0' ? 'active' : ''; ?>" onclick="window.location.href='?lida=0&tipo=<?php echo $tipo_filtro; ?>'">
                <div class="stat-icon nao_lidas"><i class="fas fa-circle"></i></div>
                <div class="stat-value"><?php echo $stats['nao_lidas']; ?></div>
                <div class="stat-label">Não Lidas</div>
            </div>
            <div class="stat-card <?php echo $tipo_filtro == 'info' ? 'active' : ''; ?>" onclick="window.location.href='?tipo=info&lida=<?php echo $lida_filtro; ?>'">
                <div class="stat-icon info"><i class="fas fa-info-circle"></i></div>
                <div class="stat-value"><?php echo $stats['info']; ?></div>
                <div class="stat-label">Informações</div>
            </div>
            <div class="stat-card <?php echo $tipo_filtro == 'success' ? 'active' : ''; ?>" onclick="window.location.href='?tipo=success&lida=<?php echo $lida_filtro; ?>'">
                <div class="stat-icon success"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value"><?php echo $stats['success']; ?></div>
                <div class="stat-label">Sucessos</div>
            </div>
            <div class="stat-card <?php echo $tipo_filtro == 'warning' ? 'active' : ''; ?>" onclick="window.location.href='?tipo=warning&lida=<?php echo $lida_filtro; ?>'">
                <div class="stat-icon warning"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="stat-value"><?php echo $stats['warning']; ?></div>
                <div class="stat-label">Alertas</div>
            </div>
            <div class="stat-card <?php echo $tipo_filtro == 'danger' ? 'active' : ''; ?>" onclick="window.location.href='?tipo=danger&lida=<?php echo $lida_filtro; ?>'">
                <div class="stat-icon danger"><i class="fas fa-times-circle"></i></div>
                <div class="stat-value"><?php echo $stats['danger']; ?></div>
                <div class="stat-label">Urgentes</div>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <div class="action-buttons">
            <?php if ($stats['nao_lidas'] > 0): ?>
                <a href="?marcar_todas=1" class="btn-action btn-primary-custom">
                    <i class="fas fa-check-double"></i> Marcar todas como lidas
                </a>
            <?php endif; ?>
            <?php if ($stats['total'] > 0): ?>
                <a href="?excluir_todas=1" class="btn-action btn-danger-custom" onclick="return confirm('Tem certeza que deseja excluir TODAS as notificações?')">
                    <i class="fas fa-trash-alt"></i> Excluir todas
                </a>
            <?php endif; ?>
        </div>
        
        <!-- Notificações List -->
        <div class="notifications-container">
            <?php if (empty($notificacoes)): ?>
                <div class="empty-state">
                    <i class="fas fa-bell-slash"></i>
                    <h3>Nenhuma notificação encontrada</h3>
                    <p>Você não tem notificações no momento.</p>
                </div>
            <?php else: ?>
                <?php foreach ($notificacoes as $notificacao): ?>
                    <div class="notification-item <?php echo $notificacao['lida'] ? '' : 'unread'; ?>" 
                         onclick="window.location.href='?marcar_lida=1&id=<?php echo $notificacao['id']; ?><?php echo $notificacao['link'] ? '&redirect=' . urlencode($notificacao['link']) : ''; ?>'">
                        
                        <div class="notification-icon <?php echo $notificacao['tipo']; ?>">
                            <i class="fas <?php 
                                echo $notificacao['tipo'] == 'info' ? 'fa-info-circle' : 
                                    ($notificacao['tipo'] == 'success' ? 'fa-check-circle' : 
                                    ($notificacao['tipo'] == 'warning' ? 'fa-exclamation-triangle' : 'fa-times-circle')); 
                            ?>"></i>
                        </div>
                        
                        <div class="notification-content">
                            <div class="notification-title">
                                <?php echo htmlspecialchars($notificacao['titulo']); ?>
                                <?php if (!$notificacao['lida']): ?>
                                    <span class="badge" style="background: #667eea; color: white; font-size: 10px; padding: 2px 8px; border-radius: 20px; margin-left: 8px;">Nova</span>
                                <?php endif; ?>
                            </div>
                            <div class="notification-message">
                                <?php echo nl2br(htmlspecialchars($notificacao['mensagem'])); ?>
                            </div>
                            <div class="notification-time">
                                <i class="far fa-clock"></i> 
                                <?php 
                                $data = new DateTime($notificacao['created_at']);
                                $agora = new DateTime();
                                $diff = $agora->diff($data);
                                
                                if ($diff->days == 0) {
                                    if ($diff->h == 0) {
                                        echo $diff->i . ' minutos atrás';
                                    } else {
                                        echo $diff->h . ' horas atrás';
                                    }
                                } elseif ($diff->days == 1) {
                                    echo 'Ontem às ' . $data->format('H:i');
                                } elseif ($diff->days < 7) {
                                    echo $diff->days . ' dias atrás';
                                } else {
                                    echo $data->format('d/m/Y \à\s H:i');
                                }
                                ?>
                            </div>
                        </div>
                        
                        <div class="notification-actions" onclick="event.stopPropagation()">
                            <?php if (!$notificacao['lida']): ?>
                                <a href="?marcar_lida=1&id=<?php echo $notificacao['id']; ?><?php echo $notificacao['link'] ? '&redirect=' . urlencode($notificacao['link']) : ''; ?>" 
                                   class="notification-btn check" title="Marcar como lida">
                                    <i class="fas fa-check"></i>
                                </a>
                            <?php endif; ?>
                            <a href="?excluir=1&id=<?php echo $notificacao['id']; ?>" 
                               class="notification-btn trash" title="Excluir" 
                               onclick="return confirm('Excluir esta notificação?')">
                                <i class="fas fa-trash-alt"></i>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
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
    </script>
</body>
</html>