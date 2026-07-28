<?php
// escritorio/delete_backup.php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$usuario_id = (int) $_SESSION['usuario_id'];

// Buscar escritorio_id
$db = Database::getConnection();
$stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
$stmt->execute([$usuario_id]);
$escritorio_id = $stmt->fetchColumn();

$file = $_GET['file'] ?? '';
$backup_dir = __DIR__ . '/../backups/escritorio_' . $escritorio_id . '/';
$filepath = $backup_dir . basename($file);

if ($file && file_exists($filepath) && str_starts_with(basename($file), 'backup_escritorio_')) {
    unlink($filepath);
}

header('Location: backup.php?message=Backup excluído');
exit;
?>