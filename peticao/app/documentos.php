<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$database = new Database();
$db = $database->getConnection();

// ⬇️ Prefixo opcional
$prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';

// Buscar documentos
$query = "SELECT d.*, 
          COUNT(dv.id) as versoes,
          MAX(dv.created_at) as ultima_versao
          FROM `{$prefix}documentos` d
          LEFT JOIN `{$prefix}documento_versoes` dv ON d.id = dv.documento_id
          WHERE d.usuario_id = :usuario_id
          GROUP BY d.id
          ORDER BY d.updated_at DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':usuario_id', $_SESSION['user_id']);
$stmt->execute();
$documentos = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Meus Documentos - JurisFlow</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    <?php include 'style.css'; ?>
    
    .documentos-container {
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
      transition: transform 0.3s;
    }
    
    .btn-novo:hover {
      transform: translateY(-2px);
    }
    
    .documentos-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
      gap: 25px;
    }
    
    .documento-card {
      background: white;
      border-radius: 15px;
      padding: 25px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.08);
      transition: all 0.3s;
      border: 2px solid transparent;
    }
    
    .documento-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 10px 25px rgba(124, 58, 237, 0.15);
      border-color: #e2e8f0;
    }
    
    .doc-header {
      display: flex;
      justify-content: space-between;
      align-items: start;
      margin-bottom: 15px;
    }
    
    .doc-icon {
      font-size: 2rem;
      color: var(--roxo-claro);
      background: linear-gradient(135deg, var(--roxo-claro), var(--azul));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    
    .doc-actions {
      display: flex;
      gap: 8px;
    }
    
    .doc-action-btn {
      background: none;
      border: none;
      color: #94a3b8;
      cursor: pointer;
      padding: 5px;
      border-radius: 5px;
      transition: all 0.3s;
    }
    
    .doc-action-btn:hover {
      color: var(--roxo-escuro);
      background: #f1f5f9;
    }
    
    .doc-title {
      font-size: 1.3rem;
      font-weight: 600;
      color: #1e293b;
      margin-bottom: 10px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }
    
    .doc-meta {
      display: flex;
      flex-direction: column;
      gap: 8px;
      color: #64748b;
      font-size: 0.9rem;
      margin-top: 15px;
    }
    
    .doc-meta-item {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .doc-tags {
      display: flex;
      gap: 5px;
      flex-wrap: wrap;
      margin-top: 15px;
    }
    
    .doc-tag {
      background: #e0e7ff;
      color: var(--roxo-escuro);
      padding: 3px 10px;
      border-radius: 20px;
      font-size: 0.8rem;
    }
    
    .empty-state {
      text-align: center;
      padding: 80px 20px;
      color: #64748b;
    }
    
    .empty-state i {
      font-size: 4rem;
      color: #cbd5e1;
      margin-bottom: 20px;
    }
    
    .empty-state h3 {
      color: #475569;
      margin-bottom: 10px;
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
      max-width: 500px;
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
      
      .documentos-grid {
        grid-template-columns: 1fr;
      }
    }
  </style>
</head>
<body>
  <?php include 'menu.php'; ?>
  
  <div class="documentos-container">
    <div class="page-header">
      <h1><i class="fas fa-file-alt"></i> Meus Documentos</h1>
      <button class="btn-novo" onclick="abrirModalNovoDocumento()">
        <i class="fas fa-plus"></i> Novo Documento
      </button>
    </div>
    
    <?php if(empty($documentos)): ?>
      <div class="empty-state">
        <i class="fas fa-folder-open"></i>
        <h3>Nenhum documento encontrado</h3>
        <p>Crie seu primeiro documento para comeÃ§ar</p>
        <button class="btn-novo" onclick="abrirModalNovoDocumento()" style="margin-top: 20px;">
          <i class="fas fa-plus"></i> Criar Documento
        </button>
      </div>
    <?php else: ?>
      <div class="documentos-grid">
        <?php foreach($documentos as $doc): ?>
          <div class="documento-card">
            <div class="doc-header">
              <div class="doc-icon">
                <i class="fas fa-file-contract"></i>
              </div>
              <div class="doc-actions">
                <button class="doc-action-btn" onclick="editarDocumento(<?php echo $doc['id']; ?>)">
                  <i class="fas fa-edit"></i>
                </button>
                <button class="doc-action-btn" onclick="visualizarDocumento('<?php echo $doc['public_id']; ?>')">
                  <i class="fas fa-eye"></i>
                </button>
                <button class="doc-action-btn" onclick="excluirDocumento(<?php echo $doc['id']; ?>)">
                  <i class="fas fa-trash"></i>
                </button>
              </div>
            </div>
            
            <h3 class="doc-title"><?php echo htmlspecialchars($doc['titulo'] ?: 'Documento sem tÃ­tulo'); ?></h3>
            <p style="color: #64748b; font-size: 0.9rem; margin-bottom: 15px;">
              <?php echo substr(strip_tags($doc['descricao'] ?: 'Sem descriÃ§Ã£o'), 0, 100); ?>...
            </p>
            
            <div class="doc-meta">
              <div class="doc-meta-item">
                <i class="far fa-clock"></i>
                <span>Criado: <?php echo date('d/m/Y', strtotime($doc['created_at'])); ?></span>
              </div>
              <div class="doc-meta-item">
                <i class="fas fa-history"></i>
                <span>VersÃµes: <?php echo $doc['versoes']; ?></span>
              </div>
              <div class="doc-meta-item">
                <i class="fas fa-sync-alt"></i>
                <span>Atualizado: <?php echo date('d/m/Y', strtotime($doc['ultima_versao'] ?: $doc['updated_at'])); ?></span>
              </div>
            </div>
            
            <div class="doc-tags">
              <span class="doc-tag"><?php echo $doc['tipo'] ?: 'Geral'; ?></span>
              <span class="doc-tag"><?php echo $doc['status'] ?: 'Rascunho'; ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  
  <!-- Modal Novo Documento -->
  <div id="modalNovoDocumento" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Novo Documento</h2>
        <button class="modal-close" onclick="fecharModalNovoDocumento()">Ã—</button>
      </div>
      
      <form id="formNovoDocumento" action="api/criar_documento.php" method="POST">
        <div class="form-group">
          <label for="titulo">TÃ­tulo *</label>
          <input type="text" id="titulo" name="titulo" required>
        </div>
        
        <div class="form-group">
          <label for="descricao">DescriÃ§Ã£o</label>
          <textarea id="descricao" name="descricao" rows="3"></textarea>
        </div>
        
        <div class="form-group">
          <label for="tipo">Tipo de Documento</label>
          <select id="tipo" name="tipo">
            <option value="">Selecione...</option>
            <option value="PetiÃ§Ã£o Inicial">PetiÃ§Ã£o Inicial</option>
            <option value="ContestaÃ§Ã£o">ContestaÃ§Ã£o</option>
            <option value="Recurso">Recurso</option>
            <option value="Memorial">Memorial</option>
            <option value="Parecer">Parecer</option>
            <option value="Contrato">Contrato</option>
            <option value="Outro">Outro</option>
          </select>
        </div>
        
        <div class="form-actions">
          <button type="button" class="btn-secondary" onclick="fecharModalNovoDocumento()">Cancelar</button>
          <button type="submit" class="btn-primary">Criar Documento</button>
        </div>
      </form>
    </div>
  </div>
  
  <script>
    function abrirModalNovoDocumento() {
      document.getElementById('modalNovoDocumento').style.display = 'flex';
    }
    
    function fecharModalNovoDocumento() {
      document.getElementById('modalNovoDocumento').style.display = 'none';
      document.getElementById('formNovoDocumento').reset();
    }
    
    function editarDocumento(id) {
      window.location.href = `editor.php?documento=${id}`;
    }
    
    function visualizarDocumento(publicId) {
      window.open(`view.php?id=${publicId}`, '_blank');
    }
    
    function excluirDocumento(id) {
      if(confirm('Tem certeza que deseja excluir este documento?')) {
        fetch(`api/excluir_documento.php?id=${id}`, {
          method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
          if(data.success) {
            location.reload();
          } else {
            alert('Erro ao excluir documento: ' + data.message);
          }
        });
      }
    }
    
    // Form submission
    document.getElementById('formNovoDocumento').addEventListener('submit', function(e) {
      e.preventDefault();
      
      const formData = new FormData(this);
      
      fetch('api/criar_documento.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if(data.success) {
          window.location.href = `editor.php?documento=${data.documento_id}`;
        } else {
          alert('Erro ao criar documento: ' + data.message);
        }
      });
    });
    
    // Fechar modal ao clicar fora
    window.onclick = function(event) {
      const modal = document.getElementById('modalNovoDocumento');
      if (event.target === modal) {
        fecharModalNovoDocumento();
      }
    }
  </script>
</body>
</html>



