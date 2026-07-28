<?php
// api/notificacoes.php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Não autorizado']);
    exit;
}

$db = Database::getConnection();
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Buscar quantidade de notificações não lidas
if ($action == 'nao_lidas_count') {
    $query = "SELECT COUNT(*) as count FROM notificacoes 
              WHERE usuario_id = :usuario_id AND lida = 0";
    $stmt = $db->prepare($query);
    $stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode(['count' => (int)$result['count']]);
    exit;
}

// Buscar todas as notificações não lidas
if ($action == 'listar') {
    $query = "SELECT * FROM notificacoes 
              WHERE usuario_id = :usuario_id 
              ORDER BY created_at DESC 
              LIMIT 20";
    $stmt = $db->prepare($query);
    $stmt->execute([':usuario_id' => $_SESSION['usuario_id']]);
    $notificacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'notificacoes' => $notificacoes]);
    exit;
}

// Marcar notificação como lida
if ($action == 'marcar_lida' && isset($_GET['id'])) {
    $query = "UPDATE notificacoes SET lida = 1 
              WHERE id = :id AND usuario_id = :usuario_id";
    $stmt = $db->prepare($query);
    $stmt->execute([
        ':id' => $_GET['id'],
        ':usuario_id' => $_SESSION['usuario_id']
    ]);
    
    echo json_encode(['success' => true]);
    exit;
}

// Se não encontrou action
echo json_encode(['count' => 0]);
?>