<?php
require __DIR__ . '/../app/init.php';
session_start();
if (isset($_SESSION['user_id'])) {
    header('Location: editor.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - Editor JurÃ­dico</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .register-container {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 400px;
        }

        .logo {
            text-align: center;
            margin-bottom: 30px;
        }

        .logo h1 {
            color: #6366f1;
            font-size: 28px;
            margin-bottom: 10px;
        }

        .logo p {
            color: #6b7280;
            font-size: 14px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #374151;
            font-weight: 500;
        }

        input[type="text"],
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 16px;
            transition: border-color 0.3s;
        }

        input:focus {
            outline: none;
            border-color: #6366f1;
        }

        .btn-register {
            width: 100%;
            padding: 12px;
            background: #6366f1;
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.3s;
        }

        .btn-register:hover {
            background: #5b5cdb;
        }

        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }

        .alert-error {
            background: #fee2e2;
            color: #dc2626;
            border: 1px solid #fecaca;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .login-link {
            text-align: center;
            margin-top: 20px;
            color: #6b7280;
        }

        .login-link a {
            color: #6366f1;
            text-decoration: none;
        }

        .login-link a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="logo">
            <h1>ðŸ“ Criar Conta</h1>
            <p>Registre-se para comeÃ§ar a usar</p>
        </div>

        <div id="alert" class="alert"></div>

        <form id="registerForm">
            <div class="form-group">
                <label for="nome">Nome Completo</label>
                <input type="text" id="nome" name="nome" required>
            </div>

            <div class="form-group">
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" required>
            </div>

            <div class="form-group">
                <label for="senha">Senha (mÃ­nimo 6 caracteres)</label>
                <input type="password" id="senha" name="senha" minlength="6" required>
            </div>

            <div class="form-group">
                <label for="confirmar_senha">Confirmar Senha</label>
                <input type="password" id="confirmar_senha" name="confirmar_senha" required>
            </div>

            <button type="submit" class="btn-register">Criar Conta</button>
        </form>

        <div class="login-link">
            JÃ¡ tem conta? <a href="index.php">FaÃ§a login</a>
        </div>
    </div>

    <script>
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const senha = document.getElementById('senha').value;
            const confirmarSenha = document.getElementById('confirmar_senha').value;
            const alert = document.getElementById('alert');
            
            if (senha !== confirmarSenha) {
                alert.className = 'alert alert-error';
                alert.textContent = 'As senhas nÃ£o coincidem!';
                alert.style.display = 'block';
                return;
            }
            
            if (senha.length < 6) {
                alert.className = 'alert alert-error';
                alert.textContent = 'A senha deve ter pelo menos 6 caracteres!';
                alert.style.display = 'block';
                return;
            }
            
            const formData = new FormData(this);
            
            fetch('registro.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert.className = 'alert alert-success';
                    alert.textContent = data.message;
                    alert.style.display = 'block';
                    
                    setTimeout(() => {
                        window.location.href = 'index.php';
                    }, 2000);
                } else {
                    alert.className = 'alert alert-error';
                    alert.textContent = data.message;
                    alert.style.display = 'block';
                }
            })
            .catch(error => {
                alert.className = 'alert alert-error';
                alert.textContent = 'Erro ao criar conta!';
                alert.style.display = 'block';
            });
        });
    </script>

    <?php
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_once 'config/database.php';
        
        $nome = filter_var($_POST['nome'], FILTER_SANITIZE_STRING);
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);
        $senha = $_POST['senha'];
        
        $database = new Database();
        $db = $database->getConnection();
        
        if ($db) {
            // Verificar se email jÃ¡ existe
            $checkQuery = "SELECT id FROM usuarios WHERE email = :email";
            $checkStmt = $db->prepare($checkQuery);
            $checkStmt->bindParam(':email', $email);
            $checkStmt->execute();
            
            if ($checkStmt->rowCount() > 0) {
                echo "<script>
                    document.getElementById('alert').className = 'alert alert-error';
                    document.getElementById('alert').textContent = 'Este e-mail jÃ¡ estÃ¡ cadastrado!';
                    document.getElementById('alert').style.display = 'block';
                </script>";
            } else {
                // Inserir novo usuÃ¡rio
                $hashedPassword = password_hash($senha, PASSWORD_DEFAULT);
                $insertQuery = "INSERT INTO usuarios (nome, email, senha) VALUES (:nome, :email, :senha)";
                $insertStmt = $db->prepare($insertQuery);
                $insertStmt->bindParam(':nome', $nome);
                $insertStmt->bindParam(':email', $email);
                $insertStmt->bindParam(':senha', $hashedPassword);
                
                if ($insertStmt->execute()) {
                    echo "<script>
                        document.getElementById('alert').className = 'alert alert-success';
                        document.getElementById('alert').textContent = 'Conta criada com sucesso! Redirecionando...';
                        document.getElementById('alert').style.display = 'block';
                    </script>";
                } else {
                    echo "<script>
                        document.getElementById('alert').className = 'alert alert-error';
                        document.getElementById('alert').textContent = 'Erro ao criar conta!';
                        document.getElementById('alert').style.display = 'block';
                    </script>";
                }
            }
        }
    }
    ?>
</body>
</html>



