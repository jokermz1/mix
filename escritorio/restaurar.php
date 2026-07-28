<?php
// escritorio/restaurar.php - VERSÃO CORRIGIDA
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
$tipo = $_SESSION['tipo'] ?? '';
$usuario_id = (int) $_SESSION['usuario_id'];

if ($nivel_acesso !== 'admin' && $tipo !== 'admin') {
    header('Location: ../dashboard.php?error=acesso_negado');
    exit;
}

$db = Database::getConnection();
$message = '';
$error = '';

$backup_dir = __DIR__ . '/../backups/usuario_' . $usuario_id . '/';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

// Processar restauração
$action = $_GET['action'] ?? '';
$file = $_GET['file'] ?? '';

if ($action === 'restaurar' && $file) {
    $filepath = $backup_dir . basename($file);
    
    if (!file_exists($filepath)) {
        $error = "Arquivo de backup não encontrado.";
    } elseif (!str_starts_with(basename($file), 'backup_usuario_')) {
        $error = "Arquivo inválido.";
    } else {
        try {
            $sql = file_get_contents($filepath);
            if ($sql === false) {
                throw new Exception("Erro ao ler o arquivo.");
            }
            
            $db->exec("SET FOREIGN_KEY_CHECKS = 0");
            
            $queries = explode(";\n", $sql);
            $success_count = 0;
            
            foreach ($queries as $query) {
                $query = trim($query);
                if (!empty($query) && !str_starts_with($query, '--')) {
                    try {
                        $db->exec($query);
                        $success_count++;
                    } catch (PDOException $e) {
                        error_log("Erro na query: " . $e->getMessage());
                    }
                }
            }
            
            $db->exec("SET FOREIGN_KEY_CHECKS = 1");
            $message = "Backup restaurado com sucesso! {$success_count} comandos executados.";
            
        } catch (Exception $e) {
            $error = "Erro: " . $e->getMessage();
            $db->exec("SET FOREIGN_KEY_CHECKS = 1");
        }
    }
}

// Listar backups
$backup_files = glob($backup_dir . 'backup_usuario_*.sql');
usort($backup_files, function($a, $b) {
    return filemtime($b) - filemtime($a);
});

function formatarTamanho($bytes) {
    if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
    return $bytes . ' B';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Restaurar Backup</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .btn-secondary { background: #e5e7eb; color: #374151; border: none; padding: 8px 16px; border-radius: 8px; cursor: pointer; text-decoration: none; }
        .btn-warning { background: #f59e0b; color: white; border: none; padding: 6px 12px; border-radius: 8px; cursor: pointer; }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-error { background: #fee2e2; color: #dc2626; }
        .alert-info { background: #e0e7ff; color: #4338ca; }
        table { width: 100%; background: white; border-radius: 16px; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 16px; max-width: 400px; width: 90%; padding: 25px; text-align: center; }
        @media (max-width: 768px) { .main-content { margin-left: 0; } }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1><i class="fas fa-undo-alt"></i> Restaurar Backup</h1>
            <a href="backup.php" class="btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <div class="alert alert-info" style="margin-bottom: 20px;">
            <i class="fas fa-info-circle"></i> <strong>Atenção:</strong> A restauração substituirá TODOS os seus dados atuais pelos dados do backup selecionado.
        </div>
        
        <h2>Backups Disponíveis</h2>
        <?php if (empty($backup_files)): ?>
            <p>Nenhum backup encontrado.</p>
        <?php else: ?>
            <table>
                <thead><tr><th>Arquivo</th><th>Data</th><th>Tamanho</th><th>Ações</th></tr></thead>
                <tbody>
                    <?php foreach ($backup_files as $file): ?>
                        <tr>
                            <td><?= basename($file) ?></td>
                            <td><?= date('d/m/Y H:i:s', filemtime($file)) ?></td>
                            <td><?= formatarTamanho(filesize($file)) ?></td>
                            <td>
                                <button class="btn-warning" onclick="confirmarRestauracao('<?= urlencode(basename($file)) ?>')">
                                    <i class="fas fa-undo-alt"></i> Restaurar
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    
    <div id="restoreModal" class="modal">
        <div class="modal-content">
            <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #f59e0b; margin-bottom: 15px;"></i>
            <h3>Confirmar restauração</h3>
            <p id="restoreMessage" style="margin: 15px 0;">Tem certeza?</p>
            <div style="display: flex; gap: 10px; justify-content: center;">
                <button class="btn-secondary" onclick="fecharModal()">Cancelar</button>
                <button id="confirmRestoreBtn" class="btn-warning">Confirmar</button>
            </div>
        </div>
    </div>
    
    <script>
        let fileToRestore = '';
        function confirmarRestauracao(filename) {
            fileToRestore = filename;
            document.getElementById('restoreMessage').innerHTML = `Restaurar backup <strong>${filename}</strong>? Todos os dados atuais serão substituídos.`;
            document.getElementById('restoreModal').classList.add('active');
        }
        function fecharModal() { document.getElementById('restoreModal').classList.remove('active'); }
        document.getElementById('confirmRestoreBtn').addEventListener('click', function() {
            if (fileToRestore) window.location.href = 'restaurar.php?action=restaurar&file=' + encodeURIComponent(fileToRestore);
        });
        document.getElementById('restoreModal')?.addEventListener('click', function(e) { if (e.target === this) fecharModal(); });
    </script>
</body>
</html>