<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/database.php';

// Verificar permissão
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
$tipo = $_SESSION['tipo'] ?? '';

if ($nivel_acesso !== 'admin' && $tipo !== 'admin' && $nivel_acesso !== 'superadmin') {
    die("Acesso negado. Você não tem permissão para editar usuários.");
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$edit_id = (int) ($_GET['id'] ?? 0);

if ($edit_id <= 0) {
    header('Location: usuarios.php');
    exit;
}

// Buscar usuário para editar
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$edit_id]);
$usuario = $stmt->fetch();

if (!$usuario) {
    header('Location: usuarios.php');
    exit;
}

// Processar formulário
$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');
    $tipo = $_POST['tipo'] ?? 'advogado';
    $ativo = isset($_POST['ativo']) ? 1 : 0;
    $nova_senha = $_POST['nova_senha'] ?? '';
    
    if (!$nome || !$email) {
        $error = "Nome e email são obrigatórios!";
    } else {
        try {
            if (!empty($nova_senha)) {
                if (strlen($nova_senha) < 6) {
                    $error = "A nova senha deve ter no mínimo 6 caracteres!";
                } else {
                    $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("UPDATE usuarios SET 
                        nome = ?, email = ?, telefone = ?, tipo = ?, ativo = ?, senha = ?, updated_at = NOW()
                        WHERE id = ?");
                    $stmt->execute([$nome, $email, $telefone, $tipo, $ativo, $senha_hash, $edit_id]);
                    $success = "Usuário atualizado com sucesso!";
                }
            } else {
                $stmt = $db->prepare("UPDATE usuarios SET 
                    nome = ?, email = ?, telefone = ?, tipo = ?, ativo = ?, updated_at = NOW()
                    WHERE id = ?");
                $stmt->execute([$nome, $email, $telefone, $tipo, $ativo, $edit_id]);
                $success = "Usuário atualizado com sucesso!";
            }
            
            // Atualizar dados na variável
            $usuario['nome'] = $nome;
            $usuario['email'] = $email;
            $usuario['telefone'] = $telefone;
            $usuario['tipo'] = $tipo;
            $usuario['ativo'] = $ativo;
            
        } catch (PDOException $e) {
            $error = "Erro ao atualizar: " . $e->getMessage();
        }
    }
}

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Usuário - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
        .header { margin-bottom: 30px; }
        .header h1 { font-size: 1.8rem; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .header h1 i { color: #667eea; }
        .card { background: white; border-radius: 20px; padding: 30px; max-width: 600px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #374151; }
        .form-group input, .form-group select { width: 100%; padding: 10px 14px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.9rem; transition: all 0.2s; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .checkbox-group { display: flex; align-items: center; gap: 10px; margin-top: 10px; }
        .checkbox-group input { width: auto; }
        .btn { padding: 10px 20px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102,126,234,0.4); }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        .alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
        .alert-error { background: #fee2e2; color: #dc2626; border-left: 4px solid #ef4444; }
        .form-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb; }
        
        /* Campo de senha com olho */
        .password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        .password-wrapper input {
            flex: 1;
            padding-right: 45px;
        }
        .toggle-password {
            position: absolute;
            right: 12px;
            background: none;
            border: none;
            cursor: pointer;
            color: #9ca3af;
            font-size: 1.1rem;
            padding: 5px;
            transition: color 0.2s;
        }
        .toggle-password:hover {
            color: #667eea;
        }
        small {
            font-size: 11px;
            color: #6b7280;
            margin-top: 5px;
            display: block;
        }
        .info-text {
            background: #f0fdf4;
            padding: 12px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 13px;
            color: #166534;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 15px; } 
            .form-row { grid-template-columns: 1fr; gap: 0; }
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1><i class="fas fa-user-edit"></i> Editar Usuário</h1>
        </div>
        
        <div class="card">
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i> <?= e($success) ?>
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-triangle"></i> <?= e($error) ?>
                </div>
            <?php endif; ?>
            
            <div class="info-text">
                <i class="fas fa-info-circle"></i>
                Editando usuário: <strong><?= e($usuario['nome']) ?></strong> (ID: <?= $usuario['id'] ?>)
            </div>
            
            <form method="POST">
                <div class="form-group">
                    <label>Nome Completo *</label>
                    <input type="text" name="nome" value="<?= e($usuario['nome']) ?>" required placeholder="Ex: João Silva">
                </div>
                
                <div class="form-group">
                    <label>Email *</label>
                    <input type="email" name="email" value="<?= e($usuario['email']) ?>" required placeholder="exemplo@email.com">
                </div>
                
                <div class="form-group">
                    <label>Telefone</label>
                    <input type="text" name="telefone" id="telefone" value="<?= e($usuario['telefone']) ?>" placeholder="(00) 00000-0000">
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo">
                            <option value="advogado" <?= $usuario['tipo'] == 'advogado' ? 'selected' : '' ?>>⚖️ Advogado</option>
                            <option value="assistente" <?= $usuario['tipo'] == 'assistente' ? 'selected' : '' ?>>👤 Assistente</option>
                            <?php if ($_SESSION['nivel_acesso'] == 'superadmin'): ?>
                            <option value="admin" <?= $usuario['tipo'] == 'admin' ? 'selected' : '' ?>>⚙️ Administrador</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    
                    <div class="checkbox-group">
                        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                            <input type="checkbox" name="ativo" value="1" <?= $usuario['ativo'] ? 'checked' : '' ?>>
                            <span>Usuário Ativo</span>
                        </label>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Nova Senha</label>
                    <div class="password-wrapper">
                        <input type="password" name="nova_senha" id="nova_senha" placeholder="••••••••">
                        <button type="button" class="toggle-password" onclick="togglePassword('nova_senha')">
                            <i class="fas fa-eye-slash"></i>
                        </button>
                    </div>
                    <small>Deixe em branco para manter a senha atual. Mínimo 6 caracteres se quiser alterar.</small>
                </div>
                
                <div class="form-actions">
                    <a href="usuarios.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancelar
                    </a>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Função para mostrar/esconder senha
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const button = input.nextElementSibling;
            const icon = button.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            }
        }
        
        // Máscara de telefone
        const telefoneInput = document.getElementById('telefone');
        if (telefoneInput) {
            telefoneInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                if (value.length >= 11) {
                    value = value.replace(/^(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
                } else if (value.length >= 10) {
                    value = value.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
                }
                e.target.value = value;
            });
        }
    </script>
</body>
</html>