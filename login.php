<?php
declare(strict_types=1);

session_start();
require_once 'config/database.php';
require_once 'config/auth.php';

// Se já estiver logado, redireciona
if (isset($_SESSION['usuario_id'])) {
    header('Location: dashboard.php', true, 303);
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    
    if (!$email || !$senha) {
        $error = 'Preencha email e senha!';
    } else {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if (!$user || !password_verify($senha, $user['senha'])) {
                $error = 'E-mail ou senha inválidos.';
            } elseif (!(int)$user['ativo']) {
                // Conta inativa — verifica assinatura pendente
                $ass = null;
                try {
                    $st2 = $db->prepare("SELECT status, invoice_url FROM assinaturas WHERE usuario_id = ? ORDER BY id DESC LIMIT 1");
                    $st2->execute([$user['id']]);
                    $ass = $st2->fetch();
                } catch (Throwable) {}
                
                $invoiceUrl = $ass['invoice_url'] ?? null;
                $assStatus  = $ass['status']      ?? null;
                
                if ($invoiceUrl && in_array($assStatus, ['pendente','trial'])) {
                    $error = 'pagamento_pendente:' . $invoiceUrl;
                } elseif ($assStatus === 'cancelada' || $assStatus === 'expirada') {
                    $error = '🔒 Assinatura ' . ($assStatus === 'cancelada' ? 'cancelada' : 'expirada') . '. Entre em contato com o suporte para reativar.';
                } else {
                    $error = '🔒 Conta inativa. Entre em contato com o administrador.';
                }
            } else {
                // Usuário ativo — verifica assinatura vigente (só para admin de escritório)
                if ($user['nivel_acesso'] === 'admin' && !empty($user['escritorio_id'])) {
                    try {
                        $stAss = $db->prepare("SELECT status, invoice_url FROM assinaturas WHERE usuario_id = ? ORDER BY id DESC LIMIT 1");
                        $stAss->execute([$user['id']]);
                        $assAtiva = $stAss->fetch();
                        // Bloqueia se ainda pendente (ativo=1 mas sem pagamento confirmado)
                        if ($assAtiva && in_array($assAtiva['status'], ['pendente']) && !empty($assAtiva['invoice_url'])) {
                            $error = 'pagamento_pendente:' . $assAtiva['invoice_url'];
                            goto fim_login;
                        }
                    } catch (Throwable) {}
                }
                
                // Popula sessão
                $_SESSION['usuario_id']     = $user['id'];
                $_SESSION['usuario_nome']   = $user['nome'];
                $_SESSION['usuario_tipo']   = $user['tipo']          ?? null;
                $_SESSION['usuario_email']  = $user['email'];
                $_SESSION['nivel_acesso']   = $user['nivel_acesso']  ?? 'usuario';
                $_SESSION['usuario_avatar'] = $user['avatar']        ?? null;
                $_SESSION['escritorio_id']  = $user['escritorio_id'] ?? null;
                
                if (empty($user['escritorio_id']) && $user['nivel_acesso'] !== 'superadmin') {
                    session_destroy();
                    $error = '🏢 Conta não associada a nenhum escritório. Contate o administrador.';
                } else {
                    header('Location: dashboard.php', true, 303);
                    exit();
                }
            }
            fim_login:
        } catch (PDOException $e) {
            error_log("Erro no login: " . $e->getMessage());
            $error = 'Erro ao conectar. Tente novamente.';
        }
    }
}

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistema do Advogado</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #0F172A 0%, #1E3A8A 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow-x: hidden;
        }

        /* Efeito de bolinhas flutuantes */
        .bubble {
            position: fixed;
            bottom: -100px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 50%;
            pointer-events: none;
            animation: rise 15s infinite ease-in;
            z-index: 0;
        }

        @keyframes rise {
            0% {
                bottom: -100px;
                transform: translateX(0);
                opacity: 0;
            }
            10% {
                opacity: 0.5;
            }
            90% {
                opacity: 0.5;
            }
            100% {
                bottom: 100%;
                transform: translateX(100px);
                opacity: 0;
            }
        }

        .login-container {
            width: 100%;
            max-width: 480px;
            position: relative;
            z-index: 2;
            animation: fadeInUp 0.6s ease;
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-card {
            background: white;
            border-radius: 32px;
            padding: 45px 40px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4);
            transition: transform 0.3s;
        }

        .login-card:hover {
            transform: translateY(-5px);
        }

        .logo {
            text-align: center;
            margin-bottom: 35px;
        }

        .logo i {
            font-size: 3.5rem;
            background: linear-gradient(135deg, #1E3A8A, #3B82F6);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 10px;
        }

        .logo h1 {
            font-size: 1.8rem;
            font-weight: 800;
            background: linear-gradient(135deg, #0F172A, #1E3A8A);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        .logo p {
            color: #64748B;
            font-size: 0.9rem;
            margin-top: 8px;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .form-group label i {
            margin-right: 8px;
            color: #1E3A8A;
        }

        .form-group input {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #E2E8F0;
            border-radius: 16px;
            font-size: 1rem;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
        }

        .form-group input:focus {
            outline: none;
            border-color: #1E3A8A;
            box-shadow: 0 0 0 3px rgba(30, 58, 138, 0.2);
        }

        .senha-wrapper {
            position: relative;
        }

        .senha-wrapper i {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #1E3A8A;
            transition: color 0.2s;
        }

        .senha-wrapper i:hover {
            color: #3B82F6;
        }

        .btn-login {
            width: 100%;
            padding: 16px 24px;
            background: linear-gradient(135deg, #1E3A8A 0%, #0F172A 100%);
            color: white;
            border: none;
            border-radius: 50px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            letter-spacing: 0.5px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
            position: relative;
            isolation: isolate;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            background: linear-gradient(135deg, #2563EB 0%, #1E3A8A 100%);
            box-shadow: 0 12px 28px rgba(37, 99, 235, 0.3);
        }

        .btn-login:active {
            transform: scale(0.98);
        }

        .btn-login i {
            transition: transform 0.2s ease;
        }

        .btn-login:hover i {
            transform: translateX(5px);
        }

        .btn-login::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: 50px;
            background: linear-gradient(135deg, rgba(255,255,255,0.15), transparent);
            opacity: 0;
            transition: opacity 0.3s;
            pointer-events: none;
        }

        .btn-login:hover::after {
            opacity: 1;
        }

        .btn-login .ripple {
            position: absolute;
            border-radius: 50%;
            background-color: rgba(255, 255, 255, 0.3);
            transform: scale(0);
            animation: ripple-animation 0.6s linear;
            pointer-events: none;
        }

        @keyframes ripple-animation {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }

        .error-message {
            background: #FEF2F2;
            color: #DC2626;
            padding: 12px 16px;
            border-radius: 16px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.9rem;
            border-left: 4px solid #DC2626;
        }

        .error-message i {
            font-size: 1.1rem;
        }

        /* Mensagem de pagamento pendente - estilo aprimorado */
        .payment-pending {
            background: linear-gradient(135deg, #FEF3C7 0%, #FFFBEB 100%);
            border: 1px solid #F59E0B;
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            margin-bottom: 24px;
            position: relative;
            overflow: hidden;
        }

        .payment-pending::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #F59E0B, #EA580C);
        }

        .payment-pending .emoji {
            font-size: 2.5rem;
            margin-bottom: 8px;
        }

        .payment-pending h4 {
            font-weight: 700;
            color: #92400E;
            font-size: 1rem;
            margin-bottom: 6px;
        }

        .payment-pending p {
            color: #78350F;
            font-size: 0.88rem;
            margin-bottom: 14px;
        }

        .btn-payment {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #F59E0B, #EA580C);
            color: white;
            border-radius: 12px;
            font-weight: 700;
            text-decoration: none;
            font-size: 0.95rem;
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        .btn-payment:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(245, 158, 11, 0.4);
        }

        .payment-note {
            margin-top: 12px;
            font-size: 0.75rem;
            color: #9CA3AF;
        }

        .signup-link {
            text-align: center;
            margin-top: 30px;
            padding-top: 25px;
            border-top: 1px solid #E2E8F0;
        }

        .signup-link p {
            color: #64748B;
            font-size: 0.9rem;
        }

        .signup-link a {
            color: #1E3A8A;
            text-decoration: none;
            font-weight: 700;
            transition: color 0.2s;
        }

        .signup-link a:hover {
            color: #3B82F6;
            text-decoration: underline;
        }

        .signup-link a i {
            margin-left: 5px;
            transition: transform 0.2s;
        }

        .signup-link a:hover i {
            transform: translateX(3px);
        }

        .forgot-password {
            text-align: right;
            margin-top: -15px;
            margin-bottom: 20px;
        }

        .forgot-password a {
            color: #94A3B8;
            text-decoration: none;
            font-size: 0.85rem;
            transition: color 0.2s;
        }

        .forgot-password a:hover {
            color: #1E3A8A;
        }
    </style>
</head>
<body>

<?php
// Gera 30 bolinhas flutuantes
for ($i = 1; $i <= 30; $i++) {
    $size = rand(20, 150);
    $left = rand(0, 100);
    $duration = rand(8, 20);
    $delay = rand(0, 15);
    echo "<div class='bubble' style='width: {$size}px; height: {$size}px; left: {$left}%; animation-duration: {$duration}s; animation-delay: -{$delay}s;'></div>";
}
?>

<div class="login-container">
    <div class="login-card">
        <div class="logo">
            <i class="fas fa-gavel"></i>
            <h1>Sistema do Advogado</h1>
            <p>Gerencie seus processos com eficiência</p>
        </div>
        
        <?php
        $isPagamentoPendente = $error && str_starts_with($error, 'pagamento_pendente:');
        $invoiceUrlLogin = $isPagamentoPendente ? substr($error, strlen('pagamento_pendente:')) : null;
        ?>
        
        <?php if ($isPagamentoPendente): ?>
            <div class="payment-pending">
                <div class="emoji">⏳</div>
                <h4>Pagamento Pendente</h4>
                <p>Sua conta está criada, mas o pagamento ainda não foi confirmado.<br>Efetue o pagamento para liberar o acesso ao sistema.</p>
                <a href="<?= htmlspecialchars($invoiceUrlLogin) ?>" target="_blank" class="btn-payment">
                    <i class="fas fa-credit-card"></i> Ir para o pagamento
                </a>
                <div class="payment-note">
                    <i class="fas fa-clock"></i> Após o pagamento, aguarde alguns instantes e tente fazer login novamente.
                </div>
            </div>
        <?php elseif ($error): ?>
            <div class="error-message">
                <i class="fas fa-exclamation-circle"></i>
                <span><?= htmlspecialchars($error) ?></span>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label><i class="fas fa-envelope"></i> Email</label>
                <input type="email" name="email" required placeholder="seu@email.com" value="<?= e($_POST['email'] ?? '') ?>">
            </div>
            
            <div class="form-group">
                <label><i class="fas fa-lock"></i> Senha</label>
                <div class="senha-wrapper">
                    <input type="password" name="senha" id="senha" required placeholder="Digite sua senha">
                    <i class="fas fa-eye" id="toggleSenha"></i>
                </div>
            </div>
            
            <div class="forgot-password">
                <a href="recuperar_senha.php">Esqueceu a senha?</a>
            </div>
            
            <button type="submit" class="btn-login">
                <i class="fas fa-sign-in-alt"></i> Entrar no Sistema
            </button>
        </form>
        
        <div class="signup-link">
            <p>Não tem conta? <a href="cadastro.php">Criar conta gratuita por 1 semana <i class="fas fa-arrow-right"></i></a></p>
        </div>
    </div>
</div>

<script>
// Toggle para mostrar/ocultar senha
const toggleSenha = document.getElementById('toggleSenha');
const senhaInput = document.getElementById('senha');

if (toggleSenha && senhaInput) {
    toggleSenha.addEventListener('click', function() {
        const type = senhaInput.getAttribute('type') === 'password' ? 'text' : 'password';
        senhaInput.setAttribute('type', type);
        this.classList.toggle('fa-eye');
        this.classList.toggle('fa-eye-slash');
    });
}

// Efeito de ripple no botão
const buttons = document.querySelectorAll('.btn-login');
buttons.forEach(btn => {
    btn.addEventListener('click', function(e) {
        const x = e.clientX - e.target.offsetLeft;
        const y = e.clientY - e.target.offsetTop;
        
        const ripple = document.createElement('span');
        ripple.classList.add('ripple');
        ripple.style.left = `${x}px`;
        ripple.style.top = `${y}px`;
        
        this.appendChild(ripple);
        
        setTimeout(() => {
            ripple.remove();
        }, 600);
    });
});
</script>

</body>
</html>