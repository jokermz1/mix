<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';

// Verificar se é Super Admin
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';

if ($nivel_acesso !== 'superadmin') {
    // Redirecionar para a página do escritório
    header('Location: escritorio/usuarios.php');
    exit;
}

$db = Database::getConnection();

// Super Admin vê todos os usuários
$stmt = $db->prepare("SELECT u.*, e.nome as escritorio_nome 
                       FROM usuarios u 
                       LEFT JOIN escritorios e ON u.escritorio_id = e.id 
                       ORDER BY u.created_at DESC");
$stmt->execute();
$usuarios = $stmt->fetchAll();

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Usuários - Super Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; border: none; padding: 10px 20px; border-radius: 12px; cursor: pointer; }
        table { width: 100%; background: white; border-radius: 16px; overflow: hidden; border-collapse: collapse; }
        th, td { padding: 15px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; }
        .badge-superadmin { background: #fef3c7; color: #d97706; }
        .badge-admin { background: #e0e7ff; color: #4f46e5; }
        .badge-escritorio { background: #d1fae5; color: #059669; }
        @media (max-width: 768px) { .main-content { margin-left: 0; } }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1><i class="fas fa-building"></i> Todos os Usuários - Gestão SaaS</h1>
        </div>
        
        <table>
            <thead>
                <tr><th>ID</th><th>Usuário</th><th>Email</th><th>Escritório</th><th>Tipo</th><th>Nível</th><th>Status</th></tr>
            </thead>
            <tbody>
                <?php foreach ($usuarios as $u): ?>
                <tr>
                    <td><?= $u['id'] ?></div>
                    <td><?= e($u['nome']) ?></div>
                    <td><?= e($u['email']) ?></div>
                    <td><?= e($u['escritorio_nome'] ?? 'Sem escritório') ?></div>
                    <td><?= ucfirst($u['tipo'] ?? 'advogado') ?></div>
                    <td>
                        <?php if ($u['nivel_acesso'] === 'superadmin'): ?>
                            <span class="badge badge-superadmin">Super Admin</span>
                        <?php elseif ($u['nivel_acesso'] === 'admin'): ?>
                            <span class="badge badge-admin">Admin</span>
                        <?php else: ?>
                            <span class="badge">Usuário</span>
                        <?php endif; ?>
                    </div>
                    <td><?= $u['ativo'] ? 'Ativo' : 'Inativo' ?></div>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</body>
</html>