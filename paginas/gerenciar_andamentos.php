<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once '../config/database.php';
require_once '../includes/functions.php';

$database = new Database();
$db = $database->getConnection();

$processo_id = isset($_GET['processo_id']) ? $_GET['processo_id'] : 0;
$processo_nome = '';

if ($processo_id) {
    $query = "SELECT titulo, numero FROM processos WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->execute([':id' => $processo_id]);
    $processo = $stmt->fetch(PDO::FETCH_ASSOC);
    $processo_nome = $processo['titulo'] . ' - ' . $processo['numero'];
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            $query = "INSERT INTO andamentos (processo_id, data, titulo, descricao, tipo, prazo, usuario_id) 
                      VALUES (:processo_id, :data, :titulo, :descricao, :tipo, :prazo, :usuario_id)";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':processo_id' => $_POST['processo_id'],
                ':data' => $_POST['data'],
                ':titulo' => $_POST['titulo'],
                ':descricao' => $_POST['descricao'],
                ':tipo' => $_POST['tipo'],
                ':prazo' => $_POST['prazo'] ?: null,
                ':usuario_id' => $_SESSION['usuario_id']
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'adicionar_andamento', 'andamentos', $db->lastInsertId());
                criarNotificacao($db, $_SESSION['usuario_id'], 'Andamento adicionado', 
                               "Novo andamento adicionado ao processo", 'success');
                $success = "Andamento adicionado com sucesso!";
            } else {
                $error = "Erro ao adicionar andamento";
            }
        } elseif ($_POST['action'] == 'edit') {
            $query = "UPDATE andamentos SET data = :data, titulo = :titulo, descricao = :descricao, 
                      tipo = :tipo, prazo = :prazo WHERE id = :id";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':data' => $_POST['data'],
                ':titulo' => $_POST['titulo'],
                ':descricao' => $_POST['descricao'],
                ':tipo' => $_POST['tipo'],
                ':prazo' => $_POST['prazo'] ?: null
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'editar_andamento', 'andamentos', $_POST['id']);
                $success = "Andamento atualizado com sucesso!";
            } else {
                $error = "Erro ao atualizar andamento";
            }
        } elseif ($_POST['action'] == 'delete') {
            $query = "DELETE FROM andamentos WHERE id = :id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id']]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'excluir_andamento', 'andamentos', $_POST['id']);
                $success = "Andamento excluído com sucesso!";
            } else {
                $error = "Erro ao excluir andamento";
            }
        }
    }
}

// Buscar andamentos
$andamentos = [];
if ($processo_id) {
    $query = "SELECT a.*, u.nome as usuario_nome 
              FROM andamentos a
              LEFT JOIN usuarios u ON a.usuario_id = u.id
              WHERE a.processo_id = :processo_id 
              ORDER BY a.data DESC, a.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute([':processo_id' => $processo_id]);
    $andamentos = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Andamentos - Sistema Jurídico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .timeline {
            position: relative;
            padding: 20px 0;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 30px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e0e0e0;
        }
        .timeline-item {
            position: relative;
            padding-left: 70px;
            margin-bottom: 30px;
        }
        .timeline-badge {
            position: absolute;
            left: 15px;
            top: 0;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #667eea;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1;
        }
        .timeline-content {
            background: white;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .timeline-date {
            color: #666;
            font-size: 0.85em;
            margin-bottom: 5px;
        }
        .timeline-title {
            font-weight: bold;
            margin-bottom: 10px;
            color: #333;
        }
        .badge-tipo {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 0.75em;
            margin-left: 10px;
        }
        .tipo-peticao { background: #4299e1; color: white; }
        .tipo-despacho { background: #48bb78; color: white; }
        .tipo-sentenca { background: #ed8936; color: white; }
        .tipo-recurso { background: #9f7aea; color: white; }
        .tipo-oficio { background: #f56565; color: white; }
        .tipo-outro { background: #a0aec0; color: white; }
    </style>
</head>
<body>
    <div class="container mt-4">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4>
                            <i class="bi bi-clock-history"></i> 
                            Gerenciar Andamentos
                            <small class="text-light">Processo: <?php echo htmlspecialchars($processo_nome); ?></small>
                        </h4>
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
                        
                        <!-- Botão para adicionar -->
                        <button type="button" class="btn btn-success mb-3" data-bs-toggle="modal" data-bs-target="#modalAndamento" onclick="clearForm()">
                            <i class="bi bi-plus-circle"></i> Novo Andamento
                        </button>
                        
                        <!-- Timeline de andamentos -->
                        <div class="timeline">
                            <?php if (empty($andamentos)): ?>
                                <div class="alert alert-info">Nenhum andamento registrado ainda.</div>
                            <?php else: ?>
                                <?php foreach ($andamentos as $andamento): ?>
                                    <div class="timeline-item">
                                        <div class="timeline-badge">
                                            <i class="bi bi-file-text"></i>
                                        </div>
                                        <div class="timeline-content">
                                            <div class="timeline-date">
                                                <i class="bi bi-calendar"></i> <?php echo date('d/m/Y', strtotime($andamento['data'])); ?>
                                                <span class="badge-tipo tipo-<?php echo $andamento['tipo']; ?>">
                                                    <?php echo ucfirst($andamento['tipo']); ?>
                                                </span>
                                                <?php if ($andamento['prazo']): ?>
                                                    <span class="badge bg-warning">
                                                        <i class="bi bi-hourglass"></i> Prazo: <?php echo date('d/m/Y', strtotime($andamento['prazo'])); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="timeline-title">
                                                <?php echo htmlspecialchars($andamento['titulo']); ?>
                                            </div>
                                            <div class="timeline-description">
                                                <?php echo nl2br(htmlspecialchars($andamento['descricao'])); ?>
                                            </div>
                                            <div class="timeline-footer mt-2">
                                                <small class="text-muted">
                                                    <i class="bi bi-person"></i> <?php echo htmlspecialchars($andamento['usuario_nome']); ?>
                                                </small>
                                                <div class="btn-group float-end">
                                                    <button class="btn btn-sm btn-info" onclick="editAndamento(<?php echo htmlspecialchars(json_encode($andamento)); ?>)">
                                                        <i class="bi bi-pencil"></i> Editar
                                                    </button>
                                                    <button class="btn btn-sm btn-danger" onclick="deleteAndamento(<?php echo $andamento['id']; ?>)">
                                                        <i class="bi bi-trash"></i> Excluir
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal para adicionar/editar andamento -->
    <div class="modal fade" id="modalAndamento" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Andamento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="action" id="action" value="add">
                        <input type="hidden" name="id" id="andamento_id">
                        <input type="hidden" name="processo_id" value="<?php echo $processo_id; ?>">
                        
                        <div class="mb-3">
                            <label for="data" class="form-label">Data *</label>
                            <input type="date" class="form-control" id="data" name="data" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="titulo" class="form-label">Título *</label>
                            <input type="text" class="form-control" id="titulo" name="titulo" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="tipo" class="form-label">Tipo *</label>
                            <select class="form-select" id="tipo" name="tipo" required>
                                <option value="peticao">Petição</option>
                                <option value="despacho">Despacho</option>
                                <option value="sentenca">Sentença</option>
                                <option value="recurso">Recurso</option>
                                <option value="oficio">Ofício</option>
                                <option value="outro">Outro</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="descricao" class="form-label">Descrição *</label>
                            <textarea class="form-control" id="descricao" name="descricao" rows="5" required></textarea>
                        </div>
                        
                        <div class="mb-3">
                            <label for="prazo" class="form-label">Prazo (opcional)</label>
                            <input type="date" class="form-control" id="prazo" name="prazo">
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
    
    <!-- Form para excluir -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function clearForm() {
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Novo Andamento';
            document.getElementById('andamento_id').value = '';
            document.getElementById('data').value = '';
            document.getElementById('titulo').value = '';
            document.getElementById('tipo').value = 'peticao';
            document.getElementById('descricao').value = '';
            document.getElementById('prazo').value = '';
        }
        
        function editAndamento(andamento) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Andamento';
            document.getElementById('andamento_id').value = andamento.id;
            document.getElementById('data').value = andamento.data;
            document.getElementById('titulo').value = andamento.titulo;
            document.getElementById('tipo').value = andamento.tipo;
            document.getElementById('descricao').value = andamento.descricao;
            document.getElementById('prazo').value = andamento.prazo;
            
            new bootstrap.Modal(document.getElementById('modalAndamento')).show();
        }
        
        function deleteAndamento(id) {
            if (confirm('Tem certeza que deseja excluir este andamento?')) {
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        // Set default date to today
        document.getElementById('data').value = '<?php echo date('Y-m-d'); ?>';
    </script>
</body>
</html>