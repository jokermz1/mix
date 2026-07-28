<?php
require __DIR__ . '/../app/init.php';
session_start();
$usuarioLogado = isset($_SESSION['user_id']);
?>
<nav class="navbar">
  <div class="nav-container">
    <a href="index.php" class="logo">
      <i class="fas fa-balance-scale"></i>
      <span>JurisFlow</span>
    </a>
    
    <button class="mobile-menu-btn">
      <i class="fas fa-bars"></i>
    </button>
    
    <div class="nav-links">
      <a href="index.php"><i class="fas fa-home"></i> InÃ­cio</a>
      <a href="documentos.php"><i class="fas fa-file-alt"></i> Documentos</a>
      <a href="modelos.php"><i class="fas fa-clone"></i> Modelos</a>
      <a href="modelos_lista.php"><i class="fas fa-list"></i> Modelos Prontos</a>
      
      <?php if($usuarioLogado): ?>
        <a href="editor.php"><i class="fas fa-edit"></i> Editor</a>
        <div class="user-dropdown">
          <button class="user-btn">
            <i class="fas fa-user"></i> <?php echo $_SESSION['user_name']; ?>
          </button>
          <div class="dropdown-content">
            <a href="perfil.php"><i class="fas fa-user-cog"></i> Perfil</a>
            <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Sair</a>
          </div>
        </div>
      <?php else: ?>
        <a href="javascript:void(0)" onclick="abrirModalLogin()" class="btn-login">
          <i class="fas fa-sign-in-alt"></i> Entrar
        </a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<style>
  .user-dropdown {
    position: relative;
    display: inline-block;
  }
  
  .user-btn {
    background: var(--gradiente-principal);
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 10px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: 500;
  }
  
  .dropdown-content {
    display: none;
    position: absolute;
    right: 0;
    background: white;
    min-width: 200px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    border-radius: 10px;
    z-index: 1;
    overflow: hidden;
  }
  
  .dropdown-content a {
    color: #475569;
    padding: 12px 20px;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 10px;
    transition: background 0.3s;
  }
  
  .dropdown-content a:hover {
    background: #f1f5f9;
    color: var(--roxo-escuro);
  }
  
  .user-dropdown:hover .dropdown-content {
    display: block;
  }
</style>



