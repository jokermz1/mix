<?php
// admin/download_backup.php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
if ($nivel_acesso !== 'superadmin') {
    header('Location: ../dashboard.php?error=acesso_negado');
    exit;
}

$file = $_GET['file'] ?? '';
$backup_dir = __DIR__ . '/../backups/';
$filepath = $backup_dir . basename($file);

if (!$file || !file_exists($filepath) || !str_starts_with(basename($file), 'backup_')) {
    header('Location: backup.php?error=Arquivo não encontrado');
    exit;
}

header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . basename($file) . '"');
header('Content-Length: ' . filesize($filepath));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

readfile($filepath);
exit;
?>