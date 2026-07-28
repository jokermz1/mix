<?php
// admin/restaurar.php
session_start();
require_once '../config/database.php';

// Verificar se é Super Admin
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
if ($nivel_acesso !== 'superadmin') {
    header('Location: ../dashboard.php?error=acesso_negado');
    exit;
}

$message = '';
$error = '';
$warning = '';

$backup_dir = __DIR__ . '/../backups/';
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
    } elseif (!str_starts_with(basename($file), 'backup_')) {
        $error = "Arquivo inválido.";
    } else {
        try {
            $db = Database::getConnection();
            
            // Ler o arquivo SQL
            $sql = file_get_contents($filepath);
            if ($sql === false) {
                throw new Exception("Erro ao ler o arquivo de backup.");
            }
            
            // Remover comentários e linhas vazias
            $sql_lines = explode("\n", $sql);
            $clean_sql = [];
            foreach ($sql_lines as $line) {
                $line = trim($line);
                if (!empty($line) && !str_starts_with($line, '--')) {
                    $clean_sql[] = $line;
                }
            }
            $sql = implode("\n", $clean_sql);
            
            // Desabilitar verificação de chaves estrangeiras
            $db->exec("SET FOREIGN_KEY_CHECKS = 0");
            
            // Executar comandos SQL
            $queries = explode(";\n", $sql);
            $success_count = 0;
            $error_count = 0;
            
            foreach ($queries as $query) {
                $query = trim($query);
                if (!empty($query)) {
                    try {
                        $db->exec($query);
                        $success_count++;
                    } catch (PDOException $e) {
                        $error_count++;
                        error_log("Erro na query: " . $e->getMessage());
                    }
                }
            }
            
            // Reabilitar verificação de chaves estrangeiras
            $db->exec("SET FOREIGN_KEY_CHECKS = 1");
            
            $message = "Backup restaurado com sucesso! {$success_count} comandos executados.";
            if ($error_count > 0) {
                $warning = "{$error_count} comandos falharam. Verifique os logs para mais detalhes.";
            }
            
        } catch (Exception $e) {
            $error = "Erro ao restaurar backup: " . $e->getMessage();
            // Garantir que as chaves estrangeiras sejam reativadas
            try {
                $db->exec("SET FOREIGN_KEY_CHECKS = 1");
            } catch (Exception $e) {}
        }
    }
}

// Listar backups disponíveis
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
    <title>Restaurar Backup - AdvSystem</title>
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
            text-decoration: none;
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
        
        .btn-warning {
            background: #f59e0b;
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
        
        .btn-warning:hover {
            background: #d97706;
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
        
        .alert-info {
            background: #e0e7ff;
            color: #4338ca;
            border-left: 4px solid #667eea;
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
        
        .warning-box {
            background: #fef3c7;
            padding: 15px;
            border-radius: 12px;
            margin-top: 20px;
            font-size: 14px;
            color: #92400e;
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
                <i class="fas fa-undo-alt"></i> 
                Restaurar Backup
            </h1>
            <a href="backup.php" class="btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($warning): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($warning) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <h2>
                <i class="fas fa-exclamation-triangle" style="color: #f59e0b;"></i>
                Atenção!
            </h2>
            
            <div class="warning-box">
                <i class="fas fa-shield-alt"></i>
                <div>
                    <strong>⚠️ Cuidado ao restaurar um backup:</strong><br>
                    • A restauração substituirá TODOS os dados atuais do sistema<br>
                    • Recomenda-se fazer um backup antes de restaurar<br>
                    • O processo pode demorar dependendo do tamanho do arquivo<br>
                    • Após a restauração, faça login novamente
                </div>
            </div>
            
            <div class="info-box">
                <i class="fas fa-info-circle"></i>
                <div>
                    <strong>Como restaurar:</strong><br>
                    1. Selecione um arquivo de backup da lista abaixo<br>
                    2. Clique no botão "Restaurar"<br>
                    3. Confirme a operação<br>
                    4. Aguarde a conclusão do processo
                </div>
            </div>
        </div>
        
        <h2 style="margin-bottom: 20px;">
            <i class="fas fa-database"></i> 
            Backups Disponíveis para Restauração
        </h2>
        
        <?php if (empty($backup_files)): ?>
            <div class="empty-state">
                <i class="fas fa-database"></i>
                <p>Nenhum backup encontrado</p>
                <p style="color: #6b7280; font-size: 14px; margin-top: 10px;">
                    <a href="backup.php" style="color: #667eea;">Clique aqui</a> para criar um backup primeiro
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
                                    <button onclick="confirmarRestauracao('<?= htmlspecialchars($filename) ?>')" class="btn-warning" style="padding: 6px 12px;">
                                        <i class="fas fa-undo-alt"></i> Restaurar
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Modal de confirmação de restauração -->
    <div id="restoreModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 2000; align-items: center; justify-content: center;">
        <div style="background: white; border-radius: 20px; max-width: 450px; width: 90%; padding: 25px; text-align: center;">
            <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: #f59e0b; margin-bottom: 15px;"></i>
            <h3 style="margin-bottom: 10px;">Confirmar restauração</h3>
            <p id="restoreMessage" style="color: #6b7280; margin-bottom: 20px;">Tem certeza que deseja restaurar este backup?</p>
            <div class="alert alert-info" style="margin-bottom: 20px; font-size: 13px;">
                <i class="fas fa-info-circle"></i>
                <span>Todos os dados atuais serão SUBSTITUÍDOS pelos dados do backup!</span>
            </div>
            <div style="display: flex; gap: 10px; justify-content: center;">
                <button onclick="fecharModalRestauracao()" class="btn-secondary">Cancelar</button>
                <button id="confirmRestoreBtn" class="btn-warning">Confirmar Restauração</button>
            </div>
        </div>
    </div>
    
    <script>
        let fileToRestore = '';
        
        function confirmarRestauracao(filename) {
            fileToRestore = filename;
            document.getElementById('restoreMessage').innerHTML = `Tem certeza que deseja restaurar o backup <strong>${filename}</strong>?`;
            document.getElementById('restoreModal').style.display = 'flex';
        }
        
        function fecharModalRestauracao() {
            document.getElementById('restoreModal').style.display = 'none';
            fileToRestore = '';
        }
        
        document.getElementById('confirmRestoreBtn').addEventListener('click', function() {
            if (fileToRestore) {
                window.location.href = 'restaurar.php?action=restaurar&file=' + encodeURIComponent(fileToRestore);
            }
        });
        
        // Fechar modal ao clicar fora
        document.getElementById('restoreModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                fecharModalRestauracao();
            }
        });
    </script>
</body>
</html>