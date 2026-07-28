<?php
session_start();
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

// Buscar modelos pÃºblicos
$query = "SELECT m.*, u.nome as autor_nome 
          FROM modelos m
          LEFT JOIN usuarios u ON m.usuario_id = u.id
          WHERE m.publico = 1
          ORDER BY m.usos DESC, m.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$modelos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Categorias disponÃ­veis
$categorias = ['CÃ­vel', 'Penal', 'Trabalhista', 'TributÃ¡rio', 'Administrativo', 'Empresarial', 'FamÃ­lia', 'SucessÃµes', 'Outros'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Modelos Prontos - JurisFlow</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    <?php include 'style.css'; ?>
    
    .modelos-lista-container {
      max-width: 1200px;
      margin: 100px auto 50px;
      padding: 0 20px;
    }
    
    .page-header {
      text-align: center;
      margin-bottom: 50px;
    }
    
    .page-header h1 {
      color: #4f46e5;
      font-size: 2.8rem;
      margin-bottom: 15px;
    }
    
    .page-header p {
      color: #64748b;
      font-size: 1.2rem;
      max-width: 600px;
      margin: 0 auto;
    }
    
    .categorias {
      display: flex;
      justify-content: center;
      flex-wrap: wrap;
      gap: 15px;
      margin-bottom: 40px;
    }
    
    .categoria-btn {
      background: #f1f5f9;
      border: none;
      padding: 12px 25px;
      border-radius: 50px;
      color: #475569;
      cursor: pointer;
      transition: all 0.3s;
      font-weight: 500;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .categoria-btn.active,
    .categoria-btn:hover {
      background: var(--gradiente-principal);
      color: white;
      transform: translateY(-2px);
    }
    
    .modelos-lista {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
      gap: 30px;
    }
    
    .modelo-item {
      background: white;
      border-radius: 15px;
      overflow: hidden;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      transition: all 0.3s;
      border: 2px solid transparent;
    }
    
    .modelo-item:hover {
      transform: translateY(-5px);
      box-shadow: 0 15px 30px rgba(124, 58, 237, 0.15);
      border-color: #e2e8f0;
    }
    
    .modelo-header {
      background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      color: white;
      padding: 25px;
      position: relative;
    }
    
    .modelo-badge {
      position: absolute;
      top: 20px;
      right: 20px;
      background: rgba(255,255,255,0.2);
      padding: 5px 15px;
      border-radius: 20px;
      font-size: 0.9rem;
      display: flex;
      align-items: center;
      gap: 5px;
    }
    
    .modelo-categoria {
      display: inline-block;
      background: rgba(255,255,255,0.2);
      padding: 5px 15px;
      border-radius: 20px;
      font-size: 0.9rem;
      margin-bottom: 15px;
    }
    
    .modelo-titulo {
      font-size: 1.5rem;
      margin: 10px 0;
    }
    
    .modelo-descricao {
      opacity: 0.9;
      font-size: 0.95rem;
      line-height: 1.6;
    }
    
    .modelo-body {
      padding: 25px;
    }
    
    .modelo-info {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
      padding-bottom: 20px;
      border-bottom: 1px solid #e2e8f0;
    }
    
    .modelo-autor {
      display: flex;
      align-items: center;
      gap: 10px;
      color: #64748b;
    }
    
    .autor-avatar {
      width: 40px;
      height: 40px;
      background: var(--gradiente-principal);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      color: white;
      font-weight: 600;
    }
    
    .modelo-stats {
      display: flex;
      gap: 20px;
    }
    
    .stat-item {
      display: flex;
      align-items: center;
      gap: 8px;
      color: #64748b;
    }
    
    .modelo-tags {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      margin-bottom: 25px;
    }
    
    .modelo-tag {
      background: #e0e7ff;
      color: var(--roxo-escuro);
      padding: 5px 12px;
      border-radius: 20px;
      font-size: 0.85rem;
    }
    
    .modelo-actions {
      display: flex;
      gap: 15px;
    }
    
    .btn-usar {
      flex: 1;
      background: var(--gradiente-principal);
      color: white;
      border: none;
      padding: 12px;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: transform 0.3s;
    }
    
    .btn-usar:hover {
      transform: translateY(-2px);
    }
    
    .btn-preview {
      background: #f1f5f9;
      color: #475569;
      border: none;
      padding: 12px 20px;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
      transition: all 0.3s;
    }
    
    .btn-preview:hover {
      background: #e2e8f0;
    }
    
    .empty-state {
      text-align: center;
      padding: 80px 20px;
      color: #64748b;
      grid-column: 1 / -1;
    }
    
    .search-box {
      max-width: 600px;
      margin: 0 auto 40px;
      position: relative;
    }
    
    .search-input {
      width: 100%;
      padding: 15px 20px 15px 50px;
      border: 2px solid #e2e8f0;
      border-radius: 15px;
      font-size: 1.1rem;
      transition: all 0.3s;
    }
    
    .search-input:focus {
      outline: none;
      border-color: var(--roxo-claro);
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
    }
    
    .search-icon {
      position: absolute;
      left: 20px;
      top: 50%;
      transform: translateY(-50%);
      color: #94a3b8;
    }
    
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0,0,0,0.5);
      z-index: 2000;
      align-items: center;
      justify-content: center;
    }
    
    .modal-content {
      background: white;
      padding: 40px;
      border-radius: 20px;
      width: 90%;
      max-width: 800px;
      max-height: 90vh;
      overflow-y: auto;
    }
    
    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 30px;
    }
    
    .modal-close {
      background: none;
      border: none;
      font-size: 1.5rem;
      cursor: pointer;
      color: #64748b;
    }
    
    @media (max-width: 768px) {
      .modelos-lista {
        grid-template-columns: 1fr;
      }
      
      .categorias {
        overflow-x: auto;
        justify-content: flex-start;
        padding-bottom: 10px;
      }
      
      .modelo-actions {
        flex-direction: column;
      }
    }
  </style>
</head>
<body>
  <?php include 'menu.php'; ?>
  
  <div class="modelos-lista-container">
    <div class="page-header">
      <h1><i class="fas fa-clone"></i> Modelos Prontos</h1>
      <p>Modelos pÃºblicos compartilhados pela comunidade jurÃ­dica</p>
    </div>
    
    <div class="search-box">
      <i class="fas fa-search search-icon"></i>
      <input type="text" class="search-input" id="searchInput" placeholder="Buscar modelos por tÃ­tulo, descriÃ§Ã£o ou tags...">
    </div>
    
    <div class="categorias" id="categoriasContainer">
      <button class="categoria-btn active" onclick="filtrarPorCategoria('todos')">
        <i class="fas fa-layer-group"></i> Todos
      </button>
      <?php foreach($categorias as $cat): ?>
        <button class="categoria-btn" onclick="filtrarPorCategoria('<?php echo $cat; ?>')">
          <i class="fas fa-folder"></i> <?php echo $cat; ?>
        </button>
      <?php endforeach; ?>
    </div>
    
    <?php if(empty($modelos)): ?>
      <div class="empty-state">
        <i class="fas fa-clone" style="font-size: 4rem; color: #cbd5e1; margin-bottom: 20px;"></i>
        <h3>Nenhum modelo pÃºblico encontrado</h3>
        <p>Seja o primeiro a compartilhar um modelo!</p>
      </div>
    <?php else: ?>
      <div class="modelos-lista" id="modelosLista">
        <?php foreach($modelos as $modelo): ?>
          <div class="modelo-item" data-categoria="<?php echo $modelo['categoria']; ?>" 
               data-search="<?php echo strtolower($modelo['titulo'] . ' ' . $modelo['descricao'] . ' ' . $modelo['tags']); ?>">
            <div class="modelo-header">
              <div class="modelo-badge">
                <i class="fas fa-download"></i>
                <?php echo $modelo['usos']; ?> usos
              </div>
              
              <div class="modelo-categoria">
                <?php echo $modelo['categoria']; ?>
              </div>
              
              <h3 class="modelo-titulo"><?php echo htmlspecialchars($modelo['titulo']); ?></h3>
              <p class="modelo-descricao"><?php echo htmlspecialchars($modelo['descricao']); ?></p>
            </div>
            
            <div class="modelo-body">
              <div class="modelo-info">
                <div class="modelo-autor">
                  <div class="autor-avatar">
                    <?php echo strtoupper(substr($modelo['autor_nome'], 0, 1)); ?>
                  </div>
                  <div>
                    <strong><?php echo $modelo['autor_nome']; ?></strong>
                    <div style="font-size: 0.85rem; opacity: 0.8;">
                      <?php echo date('d/m/Y', strtotime($modelo['created_at'])); ?>
                    </div>
                  </div>
                </div>
                
                <div class="modelo-stats">
                  <div class="stat-item">
                    <i class="far fa-star"></i>
                    <span><?php echo rand(4, 5); ?>.0</span>
                  </div>
                </div>
              </div>
              
              <?php if($modelo['tags']): ?>
                <div class="modelo-tags">
                  <?php 
                  $tags = explode(',', $modelo['tags']);
                  $count = 0;
                  foreach($tags as $tag):
                    if(trim($tag) && $count < 3):
                      $count++;
                  ?>
                    <span class="modelo-tag"><?php echo trim($tag); ?></span>
                  <?php 
                    endif;
                  endforeach; 
                  ?>
                </div>
              <?php endif; ?>
              
              <div class="modelo-actions">
                <?php if(isset($_SESSION['user_id'])): ?>
                  <button class="btn-usar" onclick="usarModelo(<?php echo $modelo['id']; ?>)">
                    <i class="fas fa-play"></i> Usar Modelo
                  </button>
                <?php else: ?>
                  <button class="btn-usar" onclick="abrirModalLogin()">
                    <i class="fas fa-sign-in-alt"></i> Entrar para Usar
                  </button>
                <?php endif; ?>
                <button class="btn-preview" onclick="visualizarModelo(<?php echo $modelo['id']; ?>)">
                  <i class="fas fa-eye"></i> PrÃ©-visualizar
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  
  <!-- Modal PrÃ©-visualizaÃ§Ã£o -->
  <div id="modalPreview" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2 id="modalPreviewTitulo"></h2>
        <button class="modal-close" onclick="fecharModalPreview()">Ã—</button>
      </div>
      <div id="modalPreviewConteudo" style="line-height: 1.8; color: #374151;"></div>
    </div>
  </div>
  
  <script>
    let categoriaAtiva = 'todos';
    
    function filtrarPorCategoria(categoria) {
      categoriaAtiva = categoria;
      
      // Atualizar botÃµes ativos
      document.querySelectorAll('.categoria-btn').forEach(btn => {
        btn.classList.remove('active');
      });
      event.target.classList.add('active');
      
      // Filtrar modelos
      filtrarModelos();
    }
    
    function filtrarModelos() {
      const searchTerm = document.getElementById('searchInput').value.toLowerCase();
      const modelos = document.querySelectorAll('.modelo-item');
      
      modelos.forEach(modelo => {
        const categoria = modelo.dataset.categoria;
        const searchText = modelo.dataset.search;
        
        let mostrar = true;
        
        // Filtrar por categoria
        if(categoriaAtiva !== 'todos' && categoria !== categoriaAtiva) {
          mostrar = false;
        }
        
        // Filtrar por busca
        if(searchTerm && !searchText.includes(searchTerm)) {
          mostrar = false;
        }
        
        modelo.style.display = mostrar ? 'block' : 'none';
      });
    }
    
    function usarModelo(id) {
      if(confirm('Usar este modelo para criar um novo documento?')) {
        window.location.href = `editor.php?modelo=${id}`;
      }
    }
    
    function visualizarModelo(id) {
      fetch(`api/carregar_modelo.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
          if(data.success) {
            document.getElementById('modalPreviewTitulo').textContent = data.modelo.titulo;
            document.getElementById('modalPreviewConteudo').innerHTML = data.modelo.conteudo;
            document.getElementById('modalPreview').style.display = 'flex';
          }
        });
    }
    
    function fecharModalPreview() {
      document.getElementById('modalPreview').style.display = 'none';
    }
    
    // Busca em tempo real
    document.getElementById('searchInput').addEventListener('input', filtrarModelos);
    
    // Fechar modal ao clicar fora
    window.onclick = function(event) {
      const modal = document.getElementById('modalPreview');
      if (event.target === modal) {
        fecharModalPreview();
      }
    }
  </script>
</body>
</html>



