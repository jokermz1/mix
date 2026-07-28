<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id']) || !isset($_GET['id'])) {
    echo json_encode(['success' => false]);
    exit();
}

$db = Database::getConnection();
$stmt = $db->prepare("SELECT * FROM processos WHERE id = ? AND usuario_id = ?");
$stmt->execute([$_GET['id'], $_SESSION['user_id']]);
$processo = $stmt->fetch();

if ($processo) {
    echo json_encode(['success' => true] + $processo);
} else {
    echo json_encode(['success' => false]);
}
?>