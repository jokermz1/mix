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
    die("Acesso negado. Você não tem permissão para redefinir senhas.");
}

$db = Database::getConnection();
$usuario_id = (int) ($_GET['id'] ?? 0);
$error = '';
$success = '';
$nova_senha_gerada = '';

if ($usuario_id <= 0) {
    header('Location: usuarios.php');
    exit;
}

// Buscar dados do usuário
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$usuario_id]);
$usuario = $stmt->fetch();

if (!$usuario) {
    header('Location: usuarios.php');
    exit;
}

// Processar redefinição de senha
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'gerar_senha') {
        // Gerar senha automática
        $nova_senha_gerada = gerarSenhaAleatoria();
        $senha_hash = password_hash($nova_senha_gerada, PASSWORD_DEFAULT);
        
        try {
            $stmt = $db->prepare("UPDATE usuarios SET senha = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$senha_hash, $usuario_id]);
            $success = "Senha redefinida com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao redefinir senha: " . $e->getMessage();
        }
        
    } elseif ($action === 'definir_senha') {
        $nova_senha = $_POST['nova_senha'] ?? '';
        
        if (strlen($nova_senha) < 6) {
            $error = "A senha deve ter no mínimo 6 caracteres!";
        } else {
            $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
            
            try {
                $stmt = $db->prepare("UPDATE usuarios SET senha = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$senha_hash, $usuario_id]);
                $success = "Senha alterada com sucesso!";
            } catch (PDOException $e) {
                $error = "Erro ao alterar senha: " . $e->getMessage();
            }
        }
    }
}

// Função para gerar senha aleatória
function gerarSenhaAleatoria($tamanho = 8) {
    $caracteres = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%';
    $senha = '';
    for ($i = 0; $i < $tamanho; $i++) {
        $senha .= $caracteres[random_int(0, strlen($caracteres) - 1)];
    }
    return $senha;
}

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resetar Senha - AdvSystem</title>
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
        .card { background: white; border-radius: 20px; padding: 30px; max-width: 550px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .user-info { background: #f8fafc; padding: 20px; border-radius: 16px; margin-bottom: 25px; display: flex; align-items: center; gap: 15px; }
        .user-avatar { width: 60px; height: 60px; background: linear-gradient(135deg, #667eea, #764ba2); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 24px; font-weight: 600; }
        .user-details h3 { font-size: 1.1rem; margin-bottom: 5px; }
        .user-details p { color: #6b7280; font-size: 0.85rem; }
        .alert { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d1fae5; color: #065f46; border-left: 4px solid #10b981; }
        .alert-error { background: #fee2e2; color: #dc2626; border-left: 4px solid #ef4444; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #374151; }
        .form-group input { width: 100%; padding: 12px 14px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.9rem; transition: all 0.2s; }
        .form-group input:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .btn { padding: 12px 24px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none; font-size: 0.9rem; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102,126,234,0.4); }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; transform: translateY(-2px); }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; transform: translateY(-2px); }
        .form-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 25px; }
        .senha-gerada { background: #fef3c7; padding: 15px; border-radius: 12px; margin: 20px 0; text-align: center; border: 1px dashed #f59e0b; }
        .senha-gerada code { font-size: 1.3rem; font-weight: 700; color: #d97706; letter-spacing: 1px; }
        .divider { display: flex; align-items: center; text-align: center; margin: 25px 0; }
        .divider::before, .divider::after { content: ''; flex: 1; border-bottom: 1px solid #e5e7eb; }
        .divider span { padding: 0 10px; color: #9ca3af; font-size: 0.8rem; }
        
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
        
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 15px; } 
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1><i class="fas fa-key"></i> Redefinir Senha</h1>
        </div>
        
        <div class="card">
            <!-- Informações do Usuário -->
            <div class="user-info">
                <div class="user-avatar">
                    <?= strtoupper(substr($usuario['nome'], 0, 1)) ?>
                </div>
                <div class="user-details">
                    <h3><?= e($usuario['nome']) ?></h3>
                    <p><i class="fas fa-envelope"></i> <?= e($usuario['email']) ?></p>
                    <p><i class="fas fa-tag"></i> Tipo: <?= ucfirst(e($usuario['tipo'])) ?></p>
                </div>
            </div>
            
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
            
            <?php if ($nova_senha_gerada): ?>
                <div class="senha-gerada">
                    <i class="fas fa-key" style="font-size: 1.2rem;"></i>
                    <p style="margin-bottom: 8px;">Nova senha gerada:</p>
                    <code><?= e($nova_senha_gerada) ?></code>
                    <p style="margin-top: 10px; font-size: 12px;">
                        <i class="fas fa-info-circle"></i> 
                        Recomende que o usuário altere esta senha após o primeiro acesso.
                    </p>
                </div>
            <?php endif; ?>
            
            <!-- Opção 1: Gerar senha automática -->
            <form method="POST">
                <input type="hidden" name="action" value="gerar_senha">
                <div class="form-group">
                    <label>Gerar Senha Aleatória</label>
                    <p style="font-size: 13px; color: #6b7280; margin-bottom: 15px;">
                        Clique no botão abaixo para gerar uma senha aleatória e segura para o usuário.
                    </p>
                    <button type="submit" class="btn btn-warning" style="width: 100%;">
                        <i class="fas fa-random"></i> Gerar Nova Senha
                    </button>
                </div>
            </form>
            
            <div class="divider">
                <span>ou</span>
            </div>
            
            <!-- Opção 2: Digitar nova senha manualmente -->
            <form method="POST">
                <input type="hidden" name="action" value="definir_senha">
                
                <div class="form-group">
                    <label>Digitar Nova Senha</label>
                    <div class="password-wrapper">
                        <input type="password" name="nova_senha" id="nova_senha" placeholder="Digite a nova senha" minlength="6">
                        <button type="button" class="toggle-password" onclick="togglePassword('nova_senha')">
                            <i class="fas fa-eye-slash"></i>
                        </button>
                    </div>
                    <small style="font-size: 11px; color: #6b7280;">Mínimo 6 caracteres</small>
                </div>
                
                <div class="form-group">
                    <label>Confirmar Senha</label>
                    <div class="password-wrapper">
                        <input type="password" name="confirmar_senha" id="confirmar_senha" placeholder="Confirme a nova senha" minlength="6">
                        <button type="button" class="toggle-password" onclick="togglePassword('confirmar_senha')">
                            <i class="fas fa-eye-slash"></i>
                        </button>
                    </div>
                </div>
                
                <div class="form-actions">
                    <a href="usuarios.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancelar
                    </a>
                    <button type="submit" class="btn btn-primary" onclick="return validarSenha()">
                        <i class="fas fa-save"></i> Salvar Senha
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
        
        // Validar senha antes de enviar
        function validarSenha() {
            const senha = document.querySelector('input[name="nova_senha"]').value;
            const confirmar = document.querySelector('input[name="confirmar_senha"]').value;
            
            if (senha === '' && confirmar === '') {
                alert('Digite uma nova senha ou clique em "Gerar Nova Senha"');
                return false;
            }
            
            if (senha.length < 6) {
                alert('A senha deve ter no mínimo 6 caracteres!');
                return false;
            }
            
            if (senha !== confirmar) {
                alert('As senhas não coincidem!');
                return false;
            }
            
            return true;
        }
    </script>
</body>
</html>