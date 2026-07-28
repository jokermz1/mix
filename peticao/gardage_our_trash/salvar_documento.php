<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'NÃ£o autorizado!']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo = $_POST['titulo'] ?? 'Documento sem tÃ­tulo';
    $conteudo = $_POST['conteudo'] ?? '';
    $configs = $_POST['configs'] ?? '{}';
    $documento_id = $_POST['documento_id'] ?? null;
    
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        try {
            if ($documento_id) {
                // Atualizar documento existente
                $query = "UPDATE documentos SET titulo = :titulo, conteudo = :conteudo, configs = :configs, updated_at = NOW() WHERE id = :id AND usuario_id = :usuario_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $documento_id);
                $stmt->bindParam(':titulo', $titulo);
                $stmt->bindParam(':conteudo', $conteudo);
                $stmt->bindParam(':configs', $configs);
                $stmt->bindParam(':usuario_id', $_SESSION['user_id']);
                $stmt->execute();
                
                echo json_encode(['success' => true, 'documento_id' => $documento_id]);
            } else {
                // Criar novo documento
                $public_id = uniqid();
                $query = "INSERT INTO documentos (usuario_id, titulo, conteudo, configs, public_id) VALUES (:usuario_id, :titulo, :conteudo, :configs, :public_id)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':usuario_id', $_SESSION['user_id']);
                $stmt->bindParam(':titulo', $titulo);
                $stmt->bindParam(':conteudo', $conteudo);
                $stmt->bindParam(':configs', $configs);
                $stmt->bindParam(':public_id', $public_id);
                $stmt->execute();
                
                $novo_id = $db->lastInsertId();
                echo json_encode(['success' => true, 'documento_id' => $novo_id, 'public_id' => $public_id]);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Erro ao salvar: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Erro de conexÃ£o!']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'MÃ©todo nÃ£o permitido!']);
}
?>



