<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'NÃ£o autorizado!']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $documento_id = $_POST['id'];
    
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        $query = "DELETE FROM documentos WHERE id = :id AND usuario_id = :usuario_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $documento_id);
        $stmt->bindParam(':usuario_id', $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Erro ao excluir!']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro de conexÃ£o!']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'RequisiÃ§Ã£o invÃ¡lida!']);
}
?>



