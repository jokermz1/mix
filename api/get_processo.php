<?php
// api/get_processo.php
header('Content-Type: application/json');
session_start();

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'error' => 'Não autorizado']);
    exit();
}

require_once __DIR__ . '/../config/database.php';

$id = (int) ($_GET['id'] ?? 0);
$usuario_id = (int) $_SESSION['usuario_id'];

if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID inválido']);
    exit();
}

try {
    $db = Database::getConnection();
    $stmt = $db->prepare("SELECT * FROM processos WHERE id = ? AND usuario_id = ?");
    $stmt->execute([$id, $usuario_id]);
    $processo = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($processo) {
        echo json_encode(['success' => true] + $processo);
    } else {
        echo json_encode(['success' => false, 'error' => 'Processo não encontrado']);
    }
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>