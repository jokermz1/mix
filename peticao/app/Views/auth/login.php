<?php
/** @var string $erro */
/** @var string $mensagem_logout */
$erro = $erro ?? '';
$mensagem_logout = $mensagem_logout ?? '';
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - Sistema de Peticionamento</title>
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
    
    .login-container {
      background: white;
      border-radius: 20px;
      padding: 40px;
      width: 100%;
      max-width: 400px;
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
    
    .btn-login {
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
    }
    
    .btn-login:hover {
      background: var(--roxo-escuro);
      transform: translateY(-2px);
      box-shadow: 0 8px 20px rgba(124, 58, 237, 0.3);
    }
    
    .error-message {
      background: #fee2e2;
      color: #dc2626;
      padding: 12px;
      border-radius: 8px;
      margin-bottom: 20px;
      font-size: 0.9rem;
      display: <?php echo $erro ? 'block' : 'none'; ?>;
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
    
    .loading {
      display: none;
      text-align: center;
      margin: 10px 0;
    }
    
    .spinner {
      border: 3px solid #f3f3f3;
      border-top: 3px solid var(--roxo-claro);
      border-radius: 50%;
      width: 30px;
      height: 30px;
      animation: spin 1s linear infinite;
      margin: 0 auto;
    }
    
    @keyframes spin {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }
    
    @media (max-width: 480px) {
      .login-container {
        padding: 30px 20px;
      }
      
      .logo h1 {
        font-size: 2rem;
      }
    }
  </style>
</head>
<body>
  <div class="login-container">
    
    <div class="logo">
      <h1><i class="fas fa-balance-scale"></i> JurisFlow</h1>
      <p>Sistema de Peticionamento Online</p>
    </div>
    
    <div class="error-message" id="errorMessage">
      <?php echo htmlspecialchars($erro); ?>
    </div>

    <?php if ($mensagem_logout): ?>
        <script>alert('<?= htmlspecialchars($mensagem_logout) ?>');</script>
    <?php endif; ?>
    
    <form id="loginForm" method="POST">
      <div class="form-group">
        <label for="email">E-mail</label>
        <div class="input-with-icon">
          <i class="fas fa-envelope"></i>
          <input type="email" id="email" name="email" required placeholder="seu@email.com">
        </div>
      </div>
      
      <div class="form-group">
        <label for="senha">Senha</label>
        <div class="input-with-icon">
          <i class="fas fa-lock"></i>
          <input type="password" id="senha" name="senha" required placeholder="Sua senha">
        </div>
      </div>
      
      <div class="loading" id="loading">
        <div class="spinner"></div>
        <p>Entrando...</p>
      </div>
      
      <button type="submit" class="btn-login" id="btnLogin">
        <i class="fas fa-sign-in-alt"></i> Entrar
      </button>
    </form>
    
    <div class="links">
      <p>Não tem conta?.. <a href="criar_usuario.php">Criar conta</a></p>
    </div>
  </div>

  <script>
    console.log('LOGIN VIEW: script carregou âœ…');
  </script>

  <script>
    document.getElementById('loginForm').addEventListener('submit', async function(e) {
      e.preventDefault();
      
      const email = document.getElementById('email').value;
      const senha = document.getElementById('senha').value;
      const btnLogin = document.getElementById('btnLogin');
      const loading = document.getElementById('loading');
      const errorMessage = document.getElementById('errorMessage');
      
      // ValidaÃ§Ã£o bÃ¡sica
      if (!email || !senha) {
        errorMessage.textContent = 'Por favor, preencha todos os campos';
        errorMessage.style.display = 'block';
        return;
      }
      
      // Mostrar loading
      btnLogin.disabled = true;
      loading.style.display = 'block';
      errorMessage.style.display = 'none';
      
      try {
        const formData = new FormData();
        formData.append('email', email);
        formData.append('senha', senha);
        
       
        
        // Verificar se a resposta Ã© JSON
        const response = await fetch('login.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData,
        credentials: 'same-origin'
        });

        const text = await response.text();  // <- pega tudo
        console.log('HTTP status:', response.status);
        console.log('Resposta crua:', text);

        let data;
        try {
        data = JSON.parse(text);
        } catch (e) {
        console.error('Servidor nÃ£o retornou JSON. Resposta:', text);
        throw new Error('Servidor retornou erro (nÃ£o-JSON). Veja Console/Network.');
        }

         console.log('JSON parseado:', data); 

        if (data.success) {
        //window.location.href = data.redirect || 'editor.php';
        window.location.href = data.redirect || '/editor.php';
        } else {
        throw new Error(data.message || 'Erro ao fazer login');
        }
      } catch (error) {
        console.error('Erro no login:', error);
        errorMessage.textContent = error.message || 'Erro ao conectar com o servidor';
        errorMessage.style.display = 'block';
      } finally {
        btnLogin.disabled = false;
        loading.style.display = 'none';
      }
    });
  </script>
</body>
</html>



