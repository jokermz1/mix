<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once '../config/database.php';
require_once '../includes/functions.php';

$database = new Database();
$db = $database->getConnection();

// Marcar notificação como lida
if (isset($_GET['marcar_lida']) && isset($_GET['id'])) {
    marcarNotificacaoLida($db, $_GET['id'], $_SESSION['usuario_id']);
    if (isset($_GET['redirect'])) {
        header('Location: ' . $_GET['redirect']);
        exit;
    }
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

// Buscar todas as notificações
$query = "SELECT * FROM notificacoes 
          WHERE usuario_id = :usuario_id 
          ORDER BY created_at DESC 
          LIMIT 100";
$stmt = $db->prepare($query);
$stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
$notificacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contar não lidas
$query = "SELECT COUNT(*) as total FROM notificacoes 
          WHERE usuario_id = :usuario_id AND lida = 0";
$stmt = $db->prepare($query);
$stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
$nao_lidas = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificações - Sistema Jurídico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .notification-item {
            transition: all 0.3s;
            border-left: 4px solid transparent;
        }
        .notification-item:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
        }
        .notification-unread {
            background-color: #f0f7ff;
            border-left-color: #667eea;
        }
        .notification-read {
            opacity: 0.7;
        }
        .notification-type-info { border-left-color: #4299e1; }
        .notification-type-success { border-left-color: #48bb78; }
        .notification-type-warning { border-left-color: #ed8936; }
        .notification-type-danger { border-left-color: #f56565; }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="row">
            <div class="col-md-8 mx-auto">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">
                                <i class="bi bi-bell"></i> 
                                Notificações
                                <?php if ($nao_lidas > 0): ?>
                                    <span class="badge bg-warning ms-2"><?php echo $nao_lidas; ?> não lidas</span>
                                <?php endif; ?>
                            </h4>
                            <?php if ($nao_lidas > 0): ?>
                                <a href="?marcar_todas=1" class="btn btn-light btn-sm">
                                    <i class="bi bi-check-all"></i> Marcar todas como lidas
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($notificacoes)): ?>
                            <div class="text-center py-5">
                                <i class="bi bi-bell-slash" style="font-size: 48px; color: #ccc;"></i>
                                <p class="mt-3 text-muted">Nenhuma notificação encontrada</p>
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach ($notificacoes as $notificacao): ?>
                                    <div class="list-group-item notification-item 
                                                <?php echo $notificacao['lida'] ? 'notification-read' : 'notification-unread'; ?>
                                                notification-type-<?php echo $notificacao['tipo']; ?>">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div class="flex-grow-1">
                                                <div class="d-flex align-items-center mb-2">
                                                    <?php 
                                                    $icones = [
                                                        'info' => 'bi-info-circle',
                                                        'success' => 'bi-check-circle',
                                                        'warning' => 'bi-exclamation-triangle',
                                                        'danger' => 'bi-x-circle'
                                                    ];
                                                    $icone = $icones[$notificacao['tipo']] ?? 'bi-bell';
                                                    ?>
                                                    <i class="bi <?php echo $icone; ?> me-2" style="color: #667eea;"></i>
                                                    <strong><?php echo htmlspecialchars($notificacao['titulo']); ?></strong>
                                                    <?php if (!$notificacao['lida']): ?>
                                                        <span class="badge bg-primary ms-2">Nova</span>
                                                    <?php endif; ?>
                                                </div>
                                                <p class="mb-2"><?php echo htmlspecialchars($notificacao['mensagem']); ?></p>
                                                <small class="text-muted">
                                                    <i class="bi bi-clock"></i> 
                                                    <?php echo date('d/m/Y H:i', strtotime($notificacao['created_at'])); ?>
                                                </small>
                                            </div>
                                            <div class="btn-group">
                                                <?php if (!$notificacao['lida']): ?>
                                                    <a href="?marcar_lida=1&id=<?php echo $notificacao['id']; ?><?php echo $notificacao['link'] ? '&redirect=' . urlencode($notificacao['link']) : ''; ?>" 
                                                       class="btn btn-sm btn-outline-primary">
                                                        <i class="bi bi-check"></i> Marcar como lida
                                                    </a>
                                                <?php endif; ?>
                                                <?php if ($notificacao['link']): ?>
                                                    <a href="<?php echo htmlspecialchars($notificacao['link']); ?>" class="btn btn-sm btn-outline-secondary">
                                                        <i class="bi bi-arrow-right"></i> Ver
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>