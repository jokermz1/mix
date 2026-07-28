<?php
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("Erro na conexÃ£o com o banco de dados");
}

$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome = $_POST['nome'] ?? '';
    $email = $_POST['email'] ?? '';
    $senha = $_POST['senha'] ?? '';
    $confirmar_senha = $_POST['confirmar_senha'] ?? '';
    
    // ValidaÃ§Ãµes
    if (empty($nome) || empty($email) || empty($senha)) {
        $erro = 'Todos os campos sÃ£o obrigatÃ³rios';
    } elseif ($senha !== $confirmar_senha) {
        $erro = 'As senhas nÃ£o conferem';
    } elseif (strlen($senha) < 6) {
        $erro = 'A senha deve ter pelo menos 6 caracteres';
    } else {
        // Verificar se email jÃ¡ existe
        $query = "SELECT id FROM usuarios WHERE email = :email";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        if ($stmt->fetch()) {
            $erro = 'Este email jÃ¡ estÃ¡ cadastrado';
        } else {
            // Criar hash da senha
            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            
            // Inserir usuÃ¡rio
            $query = "INSERT INTO usuarios (nome, email, senha) VALUES (:nome, :email, :senha)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':nome', $nome);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':senha', $senha_hash);
            
            if ($stmt->execute()) {
                $sucesso = 'UsuÃ¡rio criado com sucesso! VocÃª pode fazer login agora.';
                // Limpar formulÃ¡rio
                $_POST = [];
            } else {
                $erro = 'Erro ao criar usuÃ¡rio';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Criar UsuÃ¡rio - Sistema de Peticionamento</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    :root {
      --roxo-claro: #8b5cf6;
      --roxo-escuro: #7c3aed;
      --gradiente-principal: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    }
    
    body {
      background: var(--gradiente-principal);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }
    
    .container {
      background: white;
      border-radius: 20px;
      padding: 40px;
      width: 100%;
      max-width: 500px;
      box-shadow: 0 20px 40px rgba(0,0,0,0.2);
    }
    
    .logo {
      text-align: center;
      margin-bottom: 30px;
    }
    
    .logo h1 {
      color: var(--roxo-escuro);
      font-size: 2.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
    }
    
    .logo i {
      font-size: 2.8rem;
    }
    
    .logo p {
      color: #64748b;
      margin-top: 10px;
    }
    
    .form-group {
      margin-bottom: 20px;
    }
    
    .form-group label {
      display: block;
      margin-bottom: 8px;
      color: #475569;
      font-weight: 500;
    }
    
    .input-with-icon {
      position: relative;
    }
    
    .input-with-icon i {
      position: absolute;
      left: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
    }
    
    .input-with-icon input {
      width: 100%;
      padding: 12px 15px 12px 45px;
      border: 2px solid #e2e8f0;
      border-radius: 10px;
      font-size: 1rem;
      transition: border-color 0.3s;
    }
    
    .input-with-icon input:focus {
      outline: none;
      border-color: var(--roxo-claro);
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
    }
    
    .btn {
      width: 100%;
      background: var(--gradiente-principal);
      color: white;
      border: none;
      padding: 15px;
      font-size: 1.1rem;
      font-weight: 600;
      border-radius: 10px;
      cursor: pointer;
      transition: all 0.3s;
      margin-top: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
    }
    
    .btn:hover {
      background: var(--roxo-escuro);
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(124, 58, 237, 0.3);
    }
    
    .btn-secondary {
      background: #64748b;
    }
    
    .btn-secondary:hover {
      background: #475569;
    }
    
    .alert {
      padding: 12px;
      border-radius: 8px;
      margin-bottom: 20px;
      font-size: 0.9rem;
    }
    
    .alert-error {
      background: #fee2e2;
      color: #dc2626;
      display: <?php echo $erro ? 'block' : 'none'; ?>;
    }
    
    .alert-success {
      background: #d1fae5;
      color: #065f46;
      display: <?php echo $sucesso ? 'block' : 'none'; ?>;
    }
    
    .links {
      text-align: center;
      margin-top: 20px;
      color: #64748b;
    }
    
    .links a {
      color: var(--roxo-claro);
      text-decoration: none;
    }
    
    .links a:hover {
      text-decoration: underline;
    }
    
    @media (max-width: 480px) {
      .container {
        padding: 30px 20px;
      }
      
      .logo h1 {
        font-size: 2rem;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="logo">
      <h1><i class="fas fa-user-plus"></i> Criar Conta</h1>
      <p>Sistema de Peticionamento Online</p>
    </div>
    
    <?php if ($erro): ?>
      <div class="alert alert-error" id="errorMessage">
        <?php echo htmlspecialchars($erro); ?>
      </div>
    <?php endif; ?>
    
    <?php if ($sucesso): ?>
      <div class="alert alert-success" id="successMessage">
        <?php echo htmlspecialchars($sucesso); ?>
      </div>
    <?php endif; ?>
    
    <form method="POST" action="">
      <div class="form-group">
        <label for="nome">Nome completo</label>
        <div class="input-with-icon">
          <i class="fas fa-user"></i>
          <input type="text" id="nome" name="nome" required 
                 value="<?php echo htmlspecialchars($_POST['nome'] ?? ''); ?>"
                 placeholder="Seu nome completo">
        </div>
      </div>
      
      <div class="form-group">
        <label for="email">E-mail</label>
        <div class="input-with-icon">
          <i class="fas fa-envelope"></i>
          <input type="email" id="email" name="email" required 
                 value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                 placeholder="seu@email.com">
        </div>
      </div>
      
      <div class="form-group">
        <label for="senha">Senha</label>
        <div class="input-with-icon">
          <i class="fas fa-lock"></i>
          <input type="password" id="senha" name="senha" required 
                 placeholder="MÃ­nimo 6 caracteres">
        </div>
      </div>
      
      <div class="form-group">
        <label for="confirmar_senha">Confirmar Senha</label>
        <div class="input-with-icon">
          <i class="fas fa-lock"></i>
          <input type="password" id="confirmar_senha" name="confirmar_senha" required 
                 placeholder="Digite a senha novamente">
        </div>
      </div>
      
      <button type="submit" class="btn">
        <i class="fas fa-user-plus"></i> Criar Conta
      </button>
      
      <div class="links">
        <p>JÃ¡ tem uma conta? <a href="login.php">FaÃ§a login</a></p>
      </div>
    </form>
  </div>
</body>
</html>



