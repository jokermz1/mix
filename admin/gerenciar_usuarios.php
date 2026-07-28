<?php
// admin/gerenciar_usuarios.php
session_start();
require_once '../config/database.php';
require_once '../config/auth.php';

if (!isSuperAdmin()) {
    header('Location: ../dashboard.php');
    exit;
}

$db = Database::getConnection();

// Atualizar escritório do usuário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_escritorio') {
    $usuario_id = (int) $_POST['usuario_id'];
    $escritorio_id = (int) $_POST['escritorio_id'];
    
    $stmt = $db->prepare("UPDATE usuarios SET escritorio_id = ? WHERE id = ?");
    $stmt->execute([$escritorio_id, $usuario_id]);
    
    header('Location: gerenciar_usuarios.php?msg=sucesso');
    exit;
}

// Buscar todos os usuários
$stmt = $db->query("
    SELECT u.*, e.nome as escritorio_nome 
    FROM usuarios u
    LEFT JOIN escritorios e ON u.escritorio_id = e.id
    ORDER BY u.id
");
$usuarios = $stmt->fetchAll();

$stmt = $db->query("SELECT id, nome FROM escritorios ORDER BY nome");
$escritorios = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Gerenciar Usuários</title>
    <style>
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 10px; border: 1px solid #ddd; text-align: left; }
        th { background: #f5f5f5; }
        .success { background: #d1fae5; color: #065f46; padding: 10px; margin-bottom: 20px; }
    </style>
</head>
<body>
    <h1>Gerenciar Usuários</h1>
    
    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'sucesso'): ?>
        <div class="success">✅ Escritório atualizado com sucesso!</div>
    <?php endif; ?>
    
    <table>
        <thead>
            <tr><th>ID</th><th>Nome</th><th>Email</th><th>Escritório Atual</th><th>Alterar Escritório</th><th>Ações</th></tr>
        </thead>
        <tbody>
            <?php foreach ($usuarios as $u): ?>
            <tr>
                <td><?= $u['id'] ?></td>
                <td><?= htmlspecialchars($u['nome']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td>
                    <?= $u['escritorio_id'] ? htmlspecialchars($u['escritorio_nome']) : '<span style="color:red;">SEM ESCRITÓRIO!</span>' ?>
                </td>
                <td>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_escritorio">
                        <input type="hidden" name="usuario_id" value="<?= $u['id'] ?>">
                        <select name="escritorio_id" required>
                            <option value="">Selecione...</option>
                            <?php foreach ($escritorios as $e): ?>
                                <option value="<?= $e['id'] ?>" <?= $u['escritorio_id'] == $e['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($e['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit">Salvar</button>
                    </form>
                </td>
                <td>
                    <?php if (!$u['escritorio_id']): ?>
                        <span style="color:red;">⚠️ Precisa de escritório</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>