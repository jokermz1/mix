<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'NÃ£o autorizado!']);
    exit;
}

if (isset($_GET['id'])) {
    $documento_id = $_GET['id'];
    
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        $query = "SELECT titulo, conteudo, configs FROM documentos WHERE id = :id AND usuario_id = :usuario_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $documento_id);
        $stmt->bindParam(':usuario_id', $_SESSION['user_id']);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $documento = $stmt->fetch(PDO::FETCH_ASSOC);
            echo json_encode(['success' => true, 'documento' => $documento]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Documento nÃ£o encontrado!']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro de conexÃ£o!']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'ID nÃ£o especificado!']);
}
?>



