<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    exit();
}

$db = Database::getConnection();
$data = json_decode(file_get_contents('php://input'), true);

if ($data['action'] === 'update_phase') {
    $stmt = $db->prepare("UPDATE processos SET fase = ? WHERE id = ?");
    $stmt->execute([$data['phase'], $data['processo_id']]);
    echo json_encode(['success' => true]);
}
?>