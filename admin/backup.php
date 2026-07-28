<?php
// admin/backup.php
session_start();
require_once '../config/database.php';

// Verificar se é Super Admin
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

// Verificar nível de acesso
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
if ($nivel_acesso !== 'superadmin') {
    header('Location: ../dashboard.php?error=acesso_negado');
    exit;
}

$message = '';
$error = '';
$backup_files = [];

// Criar pasta de backups se não existir
$backup_dir = __DIR__ . '/../backups/';
if (!file_exists($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

// Processar ações
$action = $_GET['action'] ?? '';
$file = $_GET['file'] ?? '';

if ($action === 'gerar' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db = Database::getConnection();
        
        // Nome do arquivo de backup
        $filename = 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        $filepath = $backup_dir . $filename;
        
        // Buscar todas as tabelas
        $stmt = $db->query("SHOW TABLES");
        $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        $sql = "-- =============================================\n";
        $sql .= "-- Backup do Banco de Dados\n";
        $sql .= "-- Data: " . date('d/m/Y H:i:s') . "\n";
        $sql .= "-- Banco: " . DB_NAME . "\n";
        $sql .= "-- =============================================\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
        
        foreach ($tables as $table) {
            // Estrutura da tabela
            $stmt = $db->query("SHOW CREATE TABLE `$table`");
            $create = $stmt->fetch(PDO::FETCH_ASSOC);
            $sql .= "-- Estrutura da tabela `$table`\n";
            $sql .= "DROP TABLE IF EXISTS `$table`;\n";
            $sql .= $create['Create Table'] . ";\n\n";
            
            // Dados da tabela
            $stmt = $db->query("SELECT * FROM `$table`");
            $rows = $stmt->fetchAll();
            
            if (count($rows) > 0) {
                $sql .= "-- Dados da tabela `$table`\n";
                foreach ($rows as $row) {
                    $columns = array_keys($row);
                    $values = array_map(function($value) use ($db) {
                        if ($value === null) return 'NULL';
                        return $db->quote($value);
                    }, array_values($row));
                    
                    $sql .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES (" . implode(', ', $values) . ");\n";
                }
                $sql .= "\n";
            }
        }
        
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        
        // Salvar arquivo
        file_put_contents($filepath, $sql);
        
        // Limpar backups antigos (manter apenas últimos 30)
        $files = glob($backup_dir . 'backup_*.sql');
        usort($files, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        
        foreach (array_slice($files, 30) as $old_file) {
            unlink($old_file);
        }
        
        $message = "Backup gerado com sucesso! Arquivo: " . $filename;
        
    } catch (Exception $e) {
        $error = "Erro ao gerar backup: " . $e->getMessage();
    }
}

// Listar backups existentes
$backup_files = glob($backup_dir . 'backup_*.sql');
usort($backup_files, function($a, $b) {
    return filemtime($b) - filemtime($a);
});

function formatarTamanho($bytes) {
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return round($bytes / 1024, 2) . ' KB';
    }
    return $bytes . ' B';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        
        .main-content {
            margin-left: 280px;
            padding: 30px;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .header h1 {
            font-size: 1.8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .header h1 i {
            color: #667eea;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-secondary {
            background: #e5e7eb;
            color: #374151;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            text-decoration: none;
        }
        
        .btn-secondary:hover {
            background: #d1d5db;
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }
        
        .card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .card h2 {
            font-size: 1.2rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #dc2626;
            border-left: 4px solid #ef4444;
        }
        
        .alert-warning {
            background: #fef3c7;
            color: #92400e;
            border-left: 4px solid #f59e0b;
        }
        
        .info-box {
            background: #f0fdf4;
            padding: 15px;
            border-radius: 12px;
            margin-top: 20px;
            font-size: 14px;
            color: #166534;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .table-container {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
        }
        
        tr:hover {
            background: #f9fafb;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 20px;
        }
        
        .empty-state i {
            font-size: 48px;
            color: #d1d5db;
            margin-bottom: 20px;
        }
        
        .file-size {
            font-family: monospace;
            color: #6b7280;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-database"></i> 
                Backup do Banco de Dados
            </h1>
            <form method="POST" action="?action=gerar" style="display: inline;">
                <button type="submit" name="action" value="gerar" class="btn-primary">
                    <i class="fas fa-plus"></i> Gerar Novo Backup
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
        
        <div class="card">
            <h2>
                <i class="fas fa-info-circle" style="color: #667eea;"></i>
                Sobre o Backup
            </h2>
            <p style="margin-bottom: 15px;">O backup cria uma cópia completa do banco de dados, incluindo todas as tabelas, estruturas e dados.</p>
            
            <div class="info-box">
                <i class="fas fa-shield-alt"></i>
                <div>
                    <strong>Informações importantes:</strong><br>
                    • Os backups são salvos na pasta <code>/backups/</code><br>
                    • São mantidos apenas os últimos 30 backups automaticamente<br>
                    • O arquivo de backup pode ser baixado e restaurado posteriormente<br>
                    • Recomenda-se fazer backup regularmente
                </div>
            </div>
        </div>
        
        <h2 style="margin-bottom: 20px;">
            <i class="fas fa-history"></i> 
            Backups Disponíveis
        </h2>
        
        <?php if (empty($backup_files)): ?>
            <div class="empty-state">
                <i class="fas fa-database"></i>
                <p>Nenhum backup encontrado</p>
                <p style="color: #6b7280; font-size: 14px; margin-top: 10px;">
                    Clique em "Gerar Novo Backup" para criar seu primeiro backup
                </p>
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
                                </td>
                                <td><?= date('d/m/Y H:i:s', $filetime) ?></td>
                                <td class="file-size"><?= formatarTamanho($filesize) ?></td>
                                <td>
                                    <a href="download_backup.php?file=<?= urlencode($filename) ?>" class="btn-secondary" style="padding: 6px 12px; text-decoration: none;">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                    <button onclick="confirmarExclusao('<?= htmlspecialchars($filename) ?>')" class="btn-danger" style="padding: 6px 12px; margin-left: 5px;">
                                        <i class="fas fa-trash"></i> Excluir
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Modal de confirmação de exclusão -->
    <div id="deleteModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center;">
        <div style="background: white; border-radius: 20px; max-width: 400px; width: 90%; padding: 25px; text-align: center;">
            <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #ef4444; margin-bottom: 15px;"></i>
            <h3 style="margin-bottom: 10px;">Confirmar exclusão</h3>
            <p id="deleteMessage" style="color: #6b7280; margin-bottom: 20px;">Tem certeza que deseja excluir este backup?</p>
            <div style="display: flex; gap: 10px; justify-content: center;">
                <button onclick="fecharModalExclusao()" class="btn-secondary">Cancelar</button>
                <button id="confirmDeleteBtn" class="btn-danger">Excluir</button>
            </div>
        </div>
    </div>
    
    <script>
        let fileToDelete = '';
        
        function confirmarExclusao(filename) {
            fileToDelete = filename;
            document.getElementById('deleteMessage').innerHTML = `Tem certeza que deseja excluir o backup <strong>${filename}</strong>?`;
            document.getElementById('deleteModal').style.display = 'flex';
        }
        
        function fecharModalExclusao() {
            document.getElementById('deleteModal').style.display = 'none';
            fileToDelete = '';
        }
        
        document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
            if (fileToDelete) {
                window.location.href = 'delete_backup.php?file=' + encodeURIComponent(fileToDelete);
            }
        });
        
        // Fechar modal ao clicar fora
        document.getElementById('deleteModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                fecharModalExclusao();
            }
        });
    </script>
</body>
</html>