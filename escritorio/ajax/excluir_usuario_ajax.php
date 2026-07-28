<?php
session_start();
// CORREÇÃO: caminho relativo (está em escritorio/ajax/)
require_once '../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'error' => 'Não autorizado']);
    exit;
}

$db = Database::getConnection();
$user_id = (int) ($_POST['user_id'] ?? 0);

if ($user_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID inválido']);
    exit;
}

if ($user_id == $_SESSION['usuario_id']) {
    echo json_encode(['success' => false, 'error' => 'Não é possível excluir seu próprio usuário']);
    exit;
}

try {
    $stmt = $db->prepare("DELETE FROM usuarios WHERE id = ?");
    $stmt->execute([$user_id]);
    
    echo json_encode(['success' => true, 'message' => 'Usuário excluído com sucesso']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>