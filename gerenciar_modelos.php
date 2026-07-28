<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once '../config/database.php';
require_once '../includes/functions.php';

$db = Database::getConnection();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            $query = "INSERT INTO modelos_peticao (titulo, categoria, conteudo, usuario_id) 
                      VALUES (:titulo, :categoria, :conteudo, :usuario_id)";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':titulo' => $_POST['titulo'],
                ':categoria' => $_POST['categoria'],
                ':conteudo' => $_POST['conteudo'],
                ':usuario_id' => $_SESSION['usuario_id']
            ]);
            
            if ($result) {
                $id = $db->lastInsertId();
                registrarLog($db, $_SESSION['usuario_id'], 'adicionar_modelo', 'modelos_peticao', $id);
                $success = "Modelo adicionado com sucesso!";
            } else {
                $error = "Erro ao adicionar modelo";
            }
        } elseif ($_POST['action'] == 'edit') {
            $query = "UPDATE modelos_peticao SET 
                      titulo = :titulo,
                      categoria = :categoria,
                      conteudo = :conteudo
                      WHERE id = :id AND (usuario_id = :usuario_id OR :nivel = 'admin')";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':titulo' => $_POST['titulo'],
                ':categoria' => $_POST['categoria'],
                ':conteudo' => $_POST['conteudo'],
                ':usuario_id' => $_SESSION['usuario_id'],
                ':nivel' => $_SESSION['usuario_nivel'] ?? 'usuario'
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'editar_modelo', 'modelos_peticao', $_POST['id']);
                $success = "Modelo atualizado com sucesso!";
            } else {
                $error = "Erro ao atualizar modelo";
            }
        } elseif ($_POST['action'] == 'delete') {
            $query = "DELETE FROM modelos_peticao WHERE id = :id AND (usuario_id = :usuario_id OR :nivel = 'admin')";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':usuario_id' => $_SESSION['usuario_id'],
                ':nivel' => $_SESSION['usuario_nivel'] ?? 'usuario'
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'excluir_modelo', 'modelos_peticao', $_POST['id']);
                $success = "Modelo excluído com sucesso!";
            } else {
                $error = "Erro ao excluir modelo";
            }
        }
    }
}

// Buscar modelos
$query = "SELECT m.*, u.nome as usuario_nome 
          FROM modelos_peticao m
          LEFT JOIN usuarios u ON m.usuario_id = u.id
          ORDER BY m.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$modelos = $stmt->fetchAll();

// Buscar categorias únicas
$query = "SELECT DISTINCT categoria FROM modelos_peticao WHERE categoria IS NOT NULL ORDER BY categoria";
$stmt = $db->prepare($query);
$stmt->execute();
$categorias = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modelos de Petição - Sistema Jurídico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        .modelo-card {
            transition: all 0.3s;
            margin-bottom: 20px;
        }
        .modelo-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        .modelo-preview {
            max-height: 150px;
            overflow: hidden;
            position: relative;
        }
        .modelo-preview::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 50px;
            background: linear-gradient(transparent, white);
        }
    </style>
</head>
<body>
    <div class="container-fluid mt-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">
                                <i class="bi bi-file-text"></i> 
                                Modelos de Petição
                            </h4>
                            <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#modalModelo" onclick="clearForm()">
                                <i class="bi bi-plus-circle"></i> Novo Modelo
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (isset($success)): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Filtros -->
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <select id="filtroCategoria" class="form-select">
                                    <option value="">Todas as categorias</option>
                                    <?php foreach ($categorias as $categoria): ?>
                                        <option value="<?php echo htmlspecialchars($categoria['categoria']); ?>">
                                            <?php echo htmlspecialchars($categoria['categoria']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <input type="text" id="filtroBusca" class="form-control" placeholder="Buscar modelos...">
                            </div>
                        </div>
                        
                        <div class="row" id="modelosContainer">
                            <?php foreach ($modelos as $modelo): ?>
                                <div class="col-md-6 col-lg-4 modelo-item" 
                                     data-categoria="<?php echo htmlspecialchars($modelo['categoria']); ?>"
                                     data-titulo="<?php echo htmlspecialchars($modelo['titulo']); ?>">
                                    <div class="card modelo-card">
                                        <div class="card-body">
                                            <h5 class="card-title">
                                                <?php echo htmlspecialchars($modelo['titulo']); ?>
                                                <?php if ($modelo['categoria']): ?>
                                                    <span class="badge bg-secondary"><?php echo htmlspecialchars($modelo['categoria']); ?></span>
                                                <?php endif; ?>
                                            </h5>
                                            <div class="modelo-preview">
                                                <?php echo substr(strip_tags($modelo['conteudo']), 0, 200); ?>...
                                            </div>
                                            <div class="mt-3">
                                                <small class="text-muted">
                                                    <i class="bi bi-person"></i> <?php echo htmlspecialchars($modelo['usuario_nome']); ?><br>
                                                    <i class="bi bi-calendar"></i> <?php echo date('d/m/Y', strtotime($modelo['created_at'])); ?>
                                                </small>
                                            </div>
                                            <div class="btn-group mt-3 w-100">
                                                <button class="btn btn-sm btn-primary" onclick="visualizarModelo(<?php echo htmlspecialchars(json_encode($modelo)); ?>)">
                                                    <i class="bi bi-eye"></i> Visualizar
                                                </button>
                                                <button class="btn btn-sm btn-warning" onclick="editModelo(<?php echo htmlspecialchars(json_encode($modelo)); ?>)">
                                                    <i class="bi bi-pencil"></i> Editar
                                                </button>
                                                <button class="btn btn-sm btn-danger" onclick="deleteModelo(<?php echo $modelo['id']; ?>)">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal para adicionar/editar modelo -->
    <div class="modal fade" id="modalModelo" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Modelo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" id="action" value="add">
                        <input type="hidden" name="id" id="modelo_id">
                        
                        <div class="row">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="titulo" class="form-label">Título *</label>
                                    <input type="text" class="form-control" id="titulo" name="titulo" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label for="categoria" class="form-label">Categoria</label>
                                    <input type="text" class="form-control" id="categoria" name="categoria" list="categoriasList">
                                    <datalist id="categoriasList">
                                        <?php foreach ($categorias as $categoria): ?>
                                            <option value="<?php echo htmlspecialchars($categoria['categoria']); ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="conteudo" class="form-label">Conteúdo do Modelo *</label>
                            <textarea class="form-control" id="conteudo" name="conteudo" rows="15" required></textarea>
                            <small class="text-muted">
                                Dicas: Use as variáveis disponíveis: {NOME_CLIENTE}, {NUMERO_PROCESSO}, {DATA_ATUAL}, {NOME_ADVOGADO}
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal para visualizar modelo -->
    <div class="modal fade" id="modalVisualizar" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="visualizarTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="visualizarConteudo"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary" onclick="copiarConteudo()">
                        <i class="bi bi-clipboard"></i> Copiar Conteúdo
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Form para excluir -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.js"></script>
    <script>
        $(document).ready(function() {
            // Inicializar Summernote
            $('#conteudo').summernote({
                height: 400,
                toolbar: [
                    ['style', ['style']],
                    ['font', ['bold', 'underline', 'clear']],
                    ['color', ['color']],
                    ['para', ['ul', 'ol', 'paragraph']],
                    ['table', ['table']],
                    ['insert', ['link', 'picture']],
                    ['view', ['fullscreen', 'codeview', 'help']]
                ]
            });
            
            // Filtros
            $('#filtroCategoria, #filtroBusca').on('keyup change', function() {
                var categoria = $('#filtroCategoria').val();
                var busca = $('#filtroBusca').val().toLowerCase();
                
                $('.modelo-item').each(function() {
                    var itemCategoria = $(this).data('categoria');
                    var itemTitulo = $(this).data('titulo').toLowerCase();
                    
                    var showCategoria = !categoria || itemCategoria == categoria;
                    var showBusca = !busca || itemTitulo.indexOf(busca) > -1;
                    
                    if (showCategoria && showBusca) {
                        $(this).show();
                    } else {
                        $(this).hide();
                    }
                });
            });
        });
        
        function clearForm() {
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Novo Modelo';
            document.getElementById('modelo_id').value = '';
            document.getElementById('titulo').value = '';
            document.getElementById('categoria').value = '';
            $('#conteudo').summernote('code', '');
        }
        
        function editModelo(modelo) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Modelo';
            document.getElementById('modelo_id').value = modelo.id;
            document.getElementById('titulo').value = modelo.titulo;
            document.getElementById('categoria').value = modelo.categoria || '';
            $('#conteudo').summernote('code', modelo.conteudo);
            
            new bootstrap.Modal(document.getElementById('modalModelo')).show();
        }
        
        function visualizarModelo(modelo) {
            document.getElementById('visualizarTitle').innerHTML = modelo.titulo;
            
            // Substituir variáveis de exemplo
            var conteudo = modelo.conteudo;
            conteudo = conteudo.replace(/{NOME_CLIENTE}/g, '[NOME DO CLIENTE]');
            conteudo = conteudo.replace(/{NUMERO_PROCESSO}/g, '[NÚMERO DO PROCESSO]');
            conteudo = conteudo.replace(/{DATA_ATUAL}/g, '<?php echo date('d/m/Y'); ?>');
            conteudo = conteudo.replace(/{NOME_ADVOGADO}/g, '<?php echo $_SESSION['usuario_nome'] ?? '[NOME DO ADVOGADO]'; ?>');
            
            document.getElementById('visualizarConteudo').innerHTML = conteudo;
            new bootstrap.Modal(document.getElementById('modalVisualizar')).show();
        }
        
        function copiarConteudo() {
            var conteudo = document.getElementById('visualizarConteudo').innerText;
            navigator.clipboard.writeText(conteudo).then(function() {
                alert('Conteúdo copiado para a área de transferência!');
            });
        }
        
        function deleteModelo(id) {
            if (confirm('Tem certeza que deseja excluir este modelo?')) {
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
    </script>
</body>
</html>