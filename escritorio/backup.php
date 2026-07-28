<?php
// escritorio/backup.php - VERSÃO CORRIGIDA COM ESCRITORIO_ID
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

// Buscar o escritorio_id do usuário
$stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
$stmt->execute([$usuario_id]);
$escritorio_id = $stmt->fetchColumn();

if (!$escritorio_id) {
    $error = "Você não está associado a nenhum escritório. Contate o administrador.";
} else {
    $_SESSION['escritorio_id'] = $escritorio_id;
}

$message = '';
$error = '';

// Criar pasta de backups do escritório
$backup_dir = __DIR__ . '/../backups/escritorio_' . $escritorio_id . '/';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

// Gerar backup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'gerar') {
    try {
        $filename = 'backup_escritorio_' . $escritorio_id . '_' . date('Y-m-d_H-i-s') . '.sql';
        $filepath = $backup_dir . $filename;
        
        // Tabelas que fazem parte do escritório
        $tabelas = ['clientes', 'processos', 'agenda', 'financeiro', 'contratos', 'usuarios'];
        
        $sql = "-- =============================================\n";
        $sql .= "-- Backup do Escritório\n";
        $sql .= "-- Data: " . date('d/m/Y H:i:s') . "\n";
        $sql .= "-- Escritório ID: " . $escritorio_id . "\n";
        $sql .= "-- =============================================\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
        
        foreach ($tabelas as $tabela) {
            // Verificar se a tabela existe
            $check = $db->query("SHOW TABLES LIKE '$tabela'");
            if ($check->rowCount() == 0) continue;
            
            // Verificar colunas da tabela
            $colunas = $db->query("SHOW COLUMNS FROM $tabela")->fetchAll(PDO::FETCH_COLUMN);
            
            // Buscar registros do escritório
            if (in_array('escritorio_id', $colunas)) {
                $stmt = $db->prepare("SELECT * FROM $tabela WHERE escritorio_id = ?");
                $stmt->execute([$escritorio_id]);
                $rows = $stmt->fetchAll();
            } elseif ($tabela === 'usuarios') {
                // Para a tabela usuarios, buscar apenas usuários do escritório
                $stmt = $db->prepare("SELECT * FROM $tabela WHERE escritorio_id = ?");
                $stmt->execute([$escritorio_id]);
                $rows = $stmt->fetchAll();
            } else {
                continue;
            }
            
            if (count($rows) > 0) {
                $sql .= "-- Dados da tabela `$tabela`\n";
                foreach ($rows as $row) {
                    $columns = array_keys($row);
                    $values = array_map(function($value) use ($db) {
                        if ($value === null) return 'NULL';
                        return $db->quote($value);
                    }, array_values($row));
                    $sql .= "INSERT INTO `$tabela` (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', $values) . ");\n";
                }
                $sql .= "\n";
            }
        }
        
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        file_put_contents($filepath, $sql);
        $message = "Backup gerado com sucesso!";
        
    } catch (Exception $e) {
        $error = "Erro ao gerar backup: " . $e->getMessage();
    }
}

// Listar backups
$backup_files = glob($backup_dir . 'backup_escritorio_*.sql');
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup do Escritório - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 1.8rem; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .header h1 i { color: #667eea; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; border: none; padding: 12px 24px; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102,126,234,0.4); }
        .btn-secondary { background: #e5e7eb; color: #374151; border: none; padding: 8px 16px; border-radius: 8px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .btn-secondary:hover { background: #d1d5db; }
        .btn-danger { background: #ef4444; color: white; border: none; padding: 6px 12px; border-radius: 8px; cursor: pointer; }
        .btn-danger:hover { background: #dc2626; }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-error { background: #fee2e2; color: #dc2626; }
        table { width: 100%; background: white; border-radius: 16px; border-collapse: collapse; overflow: hidden; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; font-weight: 600; }
        .empty-state { text-align: center; padding: 60px 20px; background: white; border-radius: 16px; }
        .empty-state i { font-size: 48px; color: #d1d5db; margin-bottom: 15px; }
        @media (max-width: 768px) { .main-content { margin-left: 0; padding: 15px; } }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1><i class="fas fa-database"></i> Backup do Escritório</h1>
            <form method="POST">
                <input type="hidden" name="action" value="gerar">
                <button type="submit" class="btn-primary">
                    <i class="fas fa-plus"></i> Gerar Backup
                </button>
            </form>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        
        <h2 style="margin-bottom: 20px;">Backups Disponíveis</h2>
        
        <?php if (empty($backup_files)): ?>
            <div class="empty-state">
                <i class="fas fa-database"></i>
                <p>Nenhum backup encontrado.</p>
                <p style="color: #6b7280; font-size: 14px;">Clique em "Gerar Backup" para criar seu primeiro backup.</p>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Arquivo</th>
                            <th>Data</th>
                            <th>Tamanho</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($backup_files as $file): ?>
                            <?php
                            $filename = basename($file);
                            $filetime = filemtime($file);
                            $filesize = filesize($file);
                            ?>
                            <tr>
                                <td>
                                    <i class="fas fa-file-archive" style="color: #667eea; margin-right: 8px;"></i>
                                    <?= htmlspecialchars($filename) ?>
                                 </div>
                                <td><?= date('d/m/Y H:i:s', $filetime) ?></div>
                                <td><?= formatarTamanho($filesize) ?></div>
                                <td>
                                    <a href="download_backup.php?file=<?= urlencode($filename) ?>" class="btn-secondary">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                    <button onclick="if(confirm('Excluir este backup?')) window.location.href='delete_backup.php?file=<?= urlencode($filename) ?>'" class="btn-danger">
                                        <i class="fas fa-trash"></i> Excluir
                                    </button>
                                 </div>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>