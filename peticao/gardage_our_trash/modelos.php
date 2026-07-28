<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$database = new Database();
$db = $database->getConnection();

// Buscar modelos do usuÃ¡rio
$query = "SELECT * FROM modelos WHERE usuario_id = :usuario_id ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':usuario_id', $_SESSION['user_id']);
$stmt->execute();
$modelos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Categorias disponÃ­veis
$categorias = [
    'CÃ­vel',
    'Penal', 
    'Trabalhista',
    'TributÃ¡rio',
    'Administrativo',
    'Empresarial',
    'FamÃ­lia',
    'SucessÃµes',
    'Outros'
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Meus Modelos - JurisFlow</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    <?php include 'style.css'; ?>
    
    .modelos-container {
      max-width: 1200px;
      margin: 100px auto 50px;
      padding: 0 20px;
    }
    
    .page-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 40px;
    }
    
    .page-header h1 {
      color: #4f46e5;
      font-size: 2.5rem;
    }
    
    .btn-novo {
      background: var(--gradiente-principal);
      color: white;
      border: none;
      padding: 12px 30px;
      border-radius: 10px;
      font-size: 1.1rem;
      font-weight: 600;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .filtros {
      display: flex;
      gap: 15px;
      margin-bottom: 30px;
      flex-wrap: wrap;
    }
    
    .filtro-select {
      padding: 10px 15px;
      border: 2px solid #e2e8f0;
      border-radius: 10px;
      background: white;
      color: #475569;
      min-width: 200px;
    }
    
    .filtro-btn {
      background: #f1f5f9;
      border: none;
      padding: 10px 20px;
      border-radius: 10px;
      color: #475569;
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .filtro-btn.active {
      background: var(--gradiente-principal);
      color: white;
    }
    
    .modelos-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
      gap: 25px;
    }
    
    .modelo-card {
      background: white;
      border-radius: 15px;
      overflow: hidden;
      box-shadow: 0 4px 15px rgba(0,0,0,0.08);
      transition: all 0.3s;
      border: 2px solid transparent;
    }
    
    .modelo-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 10px 25px rgba(124, 58, 237, 0.15);
    }
    
    .modelo-header {
      background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      color: white;
      padding: 25px;
      position: relative;
    }
    
    .modelo-actions {
      position: absolute;
      top: 15px;
      right: 15px;
      display: flex;
      gap: 10px;
    }
    
    .modelo-action-btn {
      background: rgba(255,255,255,0.2);
      border: none;
      color: white;
      width: 35px;
      height: 35px;
      border-radius: 50%;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: background 0.3s;
    }
    
    .modelo-action-btn:hover {
      background: rgba(255,255,255,0.3);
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
      font-size: 1.4rem;
      margin: 10px 0;
    }
    
    .modelo-descricao {
      opacity: 0.9;
      font-size: 0.95rem;
    }
    
    .modelo-body {
      padding: 25px;
    }
    
    .modelo-stats {
      display: flex;
      gap: 20px;
      margin-bottom: 20px;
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
    }
    
    .modelo-tag {
      background: #e0e7ff;
      color: var(--roxo-escuro);
      padding: 5px 12px;
      border-radius: 20px;
      font-size: 0.85rem;
    }
    
    .empty-state {
      text-align: center;
      padding: 80px 20px;
      color: #64748b;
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
      max-width: 600px;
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
    
    .form-group {
      margin-bottom: 20px;
    }
    
    .form-group label {
      display: block;
      margin-bottom: 8px;
      color: #475569;
      font-weight: 500;
    }
    
    .form-group input,
    .form-group textarea,
    .form-group select {
      width: 100%;
      padding: 12px 15px;
      border: 2px solid #e2e8f0;
      border-radius: 10px;
      font-size: 1rem;
    }
    
    .form-group textarea {
      min-height: 100px;
      resize: vertical;
    }
    
    .form-actions {
      display: flex;
      gap: 15px;
      justify-content: flex-end;
      margin-top: 30px;
    }
    
    .btn-primary {
      background: var(--gradiente-principal);
      color: white;
      border: none;
      padding: 12px 25px;
      border-radius: 10px;
      cursor: pointer;
      font-weight: 600;
    }
    
    .btn-secondary {
      background: #f1f5f9;
      color: #475569;
      border: none;
      padding: 12px 25px;
      border-radius: 10px;
      cursor: pointer;
      font-weight: 600;
    }
    
    @media (max-width: 768px) {
      .page-header {
        flex-direction: column;
        gap: 20px;
        align-items: flex-start;
      }
      
      .modelos-grid {
        grid-template-columns: 1fr;
      }
      
      .filtros {
        flex-direction: column;
      }
      
      .filtro-select {
        min-width: 100%;
      }
    }
  </style>
</head>
<body>
  <?php include 'menu.php'; ?>
  
  <div class="modelos-container">
    <div class="page-header">
      <h1><i class="fas fa-clone"></i> Meus Modelos</h1>
      <button class="btn-novo" onclick="abrirModalNovoModelo()">
        <i class="fas fa-plus"></i> Novo Modelo
      </button>
    </div>
    
    <div class="filtros">
      <select class="filtro-select" id="filtroCategoria">
        <option value="">Todas as Categorias</option>
        <?php foreach($categorias as $cat): ?>
          <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
        <?php endforeach; ?>
      </select>
      
      <select class="filtro-select" id="filtroOrdenacao">
        <option value="recentes">Mais Recentes</option>
        <option value="antigos">Mais Antigos</option>
        <option value="az">A-Z</option>
        <option value="za">Z-A</option>
      </select>
      
      <button class="filtro-btn active" onclick="filtrarModelos('todos')">
        <i class="fas fa-layer-group"></i> Todos
      </button>
      <button class="filtro-btn" onclick="filtrarModelos('favoritos')">
        <i class="fas fa-star"></i> Favoritos
      </button>
      <button class="filtro-btn" onclick="filtrarModelos('publicos')">
        <i class="fas fa-globe"></i> PÃºblicos
      </button>
    </div>
    
    <?php if(empty($modelos)): ?>
      <div class="empty-state">
        <i class="fas fa-clone"></i>
        <h3>Nenhum modelo encontrado</h3>
        <p>Crie seu primeiro modelo para agilizar seu trabalho</p>
        <button class="btn-novo" onclick="abrirModalNovoModelo()" style="margin-top: 20px;">
          <i class="fas fa-plus"></i> Criar Modelo
        </button>
      </div>
    <?php else: ?>
      <div class="modelos-grid">
        <?php foreach($modelos as $modelo): ?>
          <div class="modelo-card" data-categoria="<?php echo $modelo['categoria']; ?>" 
               data-favorito="<?php echo $modelo['favorito']; ?>"
               data-publico="<?php echo $modelo['publico']; ?>">
            <div class="modelo-header">
              <div class="modelo-actions">
                <button class="modelo-action-btn" onclick="usarModelo(<?php echo $modelo['id']; ?>)">
                  <i class="fas fa-play"></i>
                </button>
                <button class="modelo-action-btn" onclick="editarModelo(<?php echo $modelo['id']; ?>)">
                  <i class="fas fa-edit"></i>
                </button>
                <button class="modelo-action-btn" onclick="excluirModelo(<?php echo $modelo['id']; ?>)">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
              
              <div class="modelo-categoria">
                <?php echo $modelo['categoria']; ?>
              </div>
              
              <h3 class="modelo-titulo"><?php echo htmlspecialchars($modelo['titulo']); ?></h3>
              <p class="modelo-descricao"><?php echo htmlspecialchars($modelo['descricao'] ?: 'Sem descriÃ§Ã£o'); ?></p>
            </div>
            
            <div class="modelo-body">
              <div class="modelo-stats">
                <div class="stat-item">
                  <i class="far fa-copy"></i>
                  <span>Usos: <?php echo $modelo['usos']; ?></span>
                </div>
                <div class="stat-item">
                  <i class="far fa-calendar"></i>
                  <span><?php echo date('d/m/Y', strtotime($modelo['created_at'])); ?></span>
                </div>
                <?php if($modelo['favorito']): ?>
                  <div class="stat-item">
                    <i class="fas fa-star" style="color: #f59e0b;"></i>
                    <span>Favorito</span>
                  </div>
                <?php endif; ?>
              </div>
              
              <?php if($modelo['tags']): ?>
                <div class="modelo-tags">
                  <?php 
                  $tags = explode(',', $modelo['tags']);
                  foreach($tags as $tag):
                    if(trim($tag)):
                  ?>
                    <span class="modelo-tag"><?php echo trim($tag); ?></span>
                  <?php 
                    endif;
                  endforeach; 
                  ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  
  <!-- Modal Novo Modelo -->
  <div id="modalNovoModelo" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Novo Modelo</h2>
        <button class="modal-close" onclick="fecharModalNovoModelo()">Ã—</button>
      </div>
      
      <form id="formNovoModelo">
        <div class="form-group">
          <label for="modeloTitulo">TÃ­tulo *</label>
          <input type="text" id="modeloTitulo" name="titulo" required>
        </div>
        
        <div class="form-group">
          <label for="modeloDescricao">DescriÃ§Ã£o</label>
          <textarea id="modeloDescricao" name="descricao" rows="3"></textarea>
        </div>
        
        <div class="form-group">
          <label for="modeloCategoria">Categoria *</label>
          <select id="modeloCategoria" name="categoria" required>
            <option value="">Selecione...</option>
            <?php foreach($categorias as $cat): ?>
              <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label for="modeloTags">Tags (separadas por vÃ­rgula)</label>
          <input type="text" id="modeloTags" name="tags" placeholder="Ex: petiÃ§Ã£o, cÃ­vel, danos morais">
        </div>
        
        <div class="form-group">
          <label for="modeloConteudo">ConteÃºdo do Modelo *</label>
          <textarea id="modeloConteudo" name="conteudo" rows="10" required></textarea>
          <small style="color: #64748b;">Use HTML para formataÃ§Ã£o avanÃ§ada</small>
        </div>
        
        <div class="form-group" style="display: flex; gap: 20px; align-items: center;">
          <label style="display: flex; align-items: center; gap: 8px;">
            <input type="checkbox" id="modeloFavorito" name="favorito">
            <span>Marcar como favorito</span>
          </label>
          <label style="display: flex; align-items: center; gap: 8px;">
            <input type="checkbox" id="modeloPublico" name="publico">
            <span>Tornar pÃºblico</span>
          </label>
        </div>
        
        <div class="form-actions">
          <button type="button" class="btn-secondary" onclick="fecharModalNovoModelo()">Cancelar</button>
          <button type="submit" class="btn-primary">Salvar Modelo</button>
        </div>
      </form>
    </div>
  </div>
  
  <script>
    let filtroAtivo = 'todos';
    
    function abrirModalNovoModelo() {
      document.getElementById('modalNovoModelo').style.display = 'flex';
    }
    
    function fecharModalNovoModelo() {
      document.getElementById('modalNovoModelo').style.display = 'none';
      document.getElementById('formNovoModelo').reset();
    }
    
    function filtrarModelos(tipo) {
      filtroAtivo = tipo;
      
      // Atualizar botÃµes ativos
      document.querySelectorAll('.filtro-btn').forEach(btn => {
        btn.classList.remove('active');
      });
      event.target.classList.add('active');
      
      // Filtrar cards
      const cards = document.querySelectorAll('.modelo-card');
      cards.forEach(card => {
        let mostrar = true;
        
        // Filtrar por tipo
        if(tipo === 'favoritos' && card.dataset.favorito !== '1') {
          mostrar = false;
        } else if(tipo === 'publicos' && card.dataset.publico !== '1') {
          mostrar = false;
        }
        
        // Filtrar por categoria
        const categoriaFiltro = document.getElementById('filtroCategoria').value;
        if(categoriaFiltro && card.dataset.categoria !== categoriaFiltro) {
          mostrar = false;
        }
        
        card.style.display = mostrar ? 'block' : 'none';
      });
    }
    
    function usarModelo(id) {
      if(confirm('Usar este modelo para criar um novo documento?')) {
        window.location.href = `editor.php?modelo=${id}`;
      }
    }
    
    function editarModelo(id) {
      // Carregar dados do modelo
      fetch(`api/carregar_modelo.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
          if(data.success) {
            document.getElementById('modeloTitulo').value = data.modelo.titulo;
            document.getElementById('modeloDescricao').value = data.modelo.descricao;
            document.getElementById('modeloCategoria').value = data.modelo.categoria;
            document.getElementById('modeloTags').value = data.modelo.tags;
            document.getElementById('modeloConteudo').value = data.modelo.conteudo;
            document.getElementById('modeloFavorito').checked = data.modelo.favorito == 1;
            document.getElementById('modeloPublico').checked = data.modelo.publico == 1;
            
            // Alterar formulÃ¡rio para ediÃ§Ã£o
            const form = document.getElementById('formNovoModelo');
            form.dataset.edicao = id;
            document.querySelector('.modal-header h2').textContent = 'Editar Modelo';
            
            abrirModalNovoModelo();
          }
        });
    }
    
    function excluirModelo(id) {
      if(confirm('Tem certeza que deseja excluir este modelo?')) {
        fetch(`api/excluir_modelo.php?id=${id}`, {
          method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
          if(data.success) {
            location.reload();
          }
        });
      }
    }
    
    // Form submission
    document.getElementById('formNovoModelo').addEventListener('submit', function(e) {
      e.preventDefault();
      
      const formData = new FormData(this);
      const modeloId = this.dataset.edicao;
      
      let url = 'api/criar_modelo.php';
      if(modeloId) {
        url = 'api/atualizar_modelo.php';
        formData.append('id', modeloId);
      }
      
      fetch(url, {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if(data.success) {
          location.reload();
        } else {
          alert('Erro ao salvar modelo: ' + data.message);
        }
      });
    });
    
    // Filtros
    document.getElementById('filtroCategoria').addEventListener('change', () => {
      filtrarModelos(filtroAtivo);
    });
    
    document.getElementById('filtroOrdenacao').addEventListener('change', function() {
      const cards = Array.from(document.querySelectorAll('.modelo-card'));
      
      cards.sort((a, b) => {
        const tituloA = a.querySelector('.modelo-titulo').textContent.toLowerCase();
        const tituloB = b.querySelector('.modelo-titulo').textContent.toLowerCase();
        const dataA = new Date(a.querySelector('.stat-item:nth-child(2) span').textContent.split('/').reverse().join('-'));
        const dataB = new Date(b.querySelector('.stat-item:nth-child(2) span').textContent.split('/').reverse().join('-'));
        
        switch(this.value) {
          case 'az':
            return tituloA.localeCompare(tituloB);
          case 'za':
            return tituloB.localeCompare(tituloA);
          case 'recentes':
            return dataB - dataA;
          case 'antigos':
            return dataA - dataB;
        }
      });
      
      const container = document.querySelector('.modelos-grid');
      container.innerHTML = '';
      cards.forEach(card => container.appendChild(card));
    });
    
    // Fechar modal ao clicar fora
    window.onclick = function(event) {
      const modal = document.getElementById('modalNovoModelo');
      if (event.target === modal) {
        fecharModalNovoModelo();
      }
    }
  </script>
</body>
</html>



