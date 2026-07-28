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
            $query = "INSERT INTO contratos (cliente_id, processo_id, titulo, conteudo, data_assinatura, valor, status, arquivo) 
                      VALUES (:cliente_id, :processo_id, :titulo, :conteudo, :data_assinatura, :valor, :status, :arquivo)";
            
            $stmt = $db->prepare($query);
            
            // Upload do arquivo se houver
            $arquivo_nome = null;
            if (isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] == UPLOAD_ERR_OK) {
                $upload = uploadArquivo($_FILES['arquivo'], '../uploads/contratos', ['pdf', 'doc', 'docx']);
                if ($upload['success']) {
                    $arquivo_nome = $upload['nome'];
                }
            }
            
            $result = $stmt->execute([
                ':cliente_id' => $_POST['cliente_id'] ?: null,
                ':processo_id' => $_POST['processo_id'] ?: null,
                ':titulo' => $_POST['titulo'],
                ':conteudo' => $_POST['conteudo'],
                ':data_assinatura' => $_POST['data_assinatura'] ?: null,
                ':valor' => $_POST['valor'] ?: null,
                ':status' => $_POST['status'],
                ':arquivo' => $arquivo_nome
            ]);
            
            if ($result) {
                $id = $db->lastInsertId();
                registrarLog($db, $_SESSION['usuario_id'], 'adicionar_contrato', 'contratos', $id);
                criarNotificacao($db, $_SESSION['usuario_id'], 'Contrato adicionado', 
                               "Contrato '{$_POST['titulo']}' foi adicionado com sucesso!", 'success');
                $success = "Contrato adicionado com sucesso!";
            } else {
                $error = "Erro ao adicionar contrato";
            }
        } elseif ($_POST['action'] == 'edit') {
            // Buscar arquivo atual
            $query = "SELECT arquivo FROM contratos WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $_POST['id']]);
            $contrato_atual = $stmt->fetch();
            
            $arquivo_nome = $contrato_atual['arquivo'];
            
            // Upload de novo arquivo se houver
            if (isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] == UPLOAD_ERR_OK) {
                $upload = uploadArquivo($_FILES['arquivo'], '../uploads/contratos', ['pdf', 'doc', 'docx']);
                if ($upload['success']) {
                    // Remover arquivo antigo
                    if ($arquivo_nome && file_exists('../uploads/contratos/' . $arquivo_nome)) {
                        unlink('../uploads/contratos/' . $arquivo_nome);
                    }
                    $arquivo_nome = $upload['nome'];
                }
            }
            
            $query = "UPDATE contratos SET 
                      cliente_id = :cliente_id,
                      processo_id = :processo_id,
                      titulo = :titulo,
                      conteudo = :conteudo,
                      data_assinatura = :data_assinatura,
                      valor = :valor,
                      status = :status,
                      arquivo = :arquivo
                      WHERE id = :id";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':cliente_id' => $_POST['cliente_id'] ?: null,
                ':processo_id' => $_POST['processo_id'] ?: null,
                ':titulo' => $_POST['titulo'],
                ':conteudo' => $_POST['conteudo'],
                ':data_assinatura' => $_POST['data_assinatura'] ?: null,
                ':valor' => $_POST['valor'] ?: null,
                ':status' => $_POST['status'],
                ':arquivo' => $arquivo_nome
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'editar_contrato', 'contratos', $_POST['id']);
                $success = "Contrato atualizado com sucesso!";
            } else {
                $error = "Erro ao atualizar contrato";
            }
        } elseif ($_POST['action'] == 'delete') {
            // Buscar arquivo para deletar
            $query = "SELECT arquivo FROM contratos WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->execute([':id' => $_POST['id']]);
            $contrato = $stmt->fetch();
            
            if ($contrato['arquivo'] && file_exists('../uploads/contratos/' . $contrato['arquivo'])) {
                unlink('../uploads/contratos/' . $contrato['arquivo']);
            }
            
            $query = "DELETE FROM contratos WHERE id = :id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id']]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'excluir_contrato', 'contratos', $_POST['id']);
                $success = "Contrato excluído com sucesso!";
            } else {
                $error = "Erro ao excluir contrato";
            }
        }
    }
}

// Buscar contratos
$query = "SELECT c.*, 
          cl.nome as cliente_nome,
          p.titulo as processo_titulo,
          p.numero as processo_numero
          FROM contratos c
          LEFT JOIN clientes cl ON c.cliente_id = cl.id
          LEFT JOIN processos p ON c.processo_id = p.id
          ORDER BY c.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$contratos = $stmt->fetchAll();

// Buscar clientes para o select
$query = "SELECT id, nome FROM clientes ORDER BY nome";
$stmt = $db->prepare($query);
$stmt->execute();
$clientes = $stmt->fetchAll();

// Buscar processos para o select
$query = "SELECT id, titulo, numero FROM processos ORDER BY titulo";
$stmt = $db->prepare($query);
$stmt->execute();
$processos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Contratos - Sistema Jurídico</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.75em;
            font-weight: bold;
        }
        .status-ativo { background: #48bb78; color: white; }
        .status-rascunho { background: #a0aec0; color: white; }
        .status-encerrado { background: #f56565; color: white; }
        .contrato-card {
            transition: all 0.3s;
            cursor: pointer;
        }
        .contrato-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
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
                                <i class="bi bi-file-contract"></i> 
                                Gerenciar Contratos
                            </h4>
                            <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#modalContrato" onclick="clearForm()">
                                <i class="bi bi-plus-circle"></i> Novo Contrato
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
                        
                        <div class="table-responsive">
                            <table id="tabelaContratos" class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Título</th>
                                        <th>Cliente</th>
                                        <th>Processo</th>
                                        <th>Data Assinatura</th>
                                        <th>Valor</th>
                                        <th>Status</th>
                                        <th>Arquivo</th>
                                        <th>Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($contratos as $contrato): ?>
                                        <tr>
                                            <td><?php echo $contrato['id']; ?></td>
                                            <td><?php echo htmlspecialchars($contrato['titulo']); ?></td>
                                            <td><?php echo htmlspecialchars($contrato['cliente_nome'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($contrato['processo_titulo'] ?? '-'); ?></td>
                                            <td><?php echo $contrato['data_assinatura'] ? date('d/m/Y', strtotime($contrato['data_assinatura'])) : '-'; ?></td>
                                            <td><?php echo $contrato['valor'] ? 'R$ ' . number_format($contrato['valor'], 2, ',', '.') : '-'; ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $contrato['status']; ?>">
                                                    <?php echo ucfirst($contrato['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($contrato['arquivo']): ?>
                                                    <a href="../uploads/contratos/<?php echo $contrato['arquivo']; ?>" target="_blank" class="btn btn-sm btn-info">
                                                        <i class="bi bi-download"></i> Baixar
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">Nenhum</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-sm btn-warning" onclick="editContrato(<?php echo htmlspecialchars(json_encode($contrato)); ?>)">
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button class="btn btn-sm btn-danger" onclick="deleteContrato(<?php echo $contrato['id']; ?>)">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modal para adicionar/editar contrato -->
    <div class="modal fade" id="modalContrato" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Novo Contrato</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="action" id="action" value="add">
                        <input type="hidden" name="id" id="contrato_id">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="titulo" class="form-label">Título *</label>
                                    <input type="text" class="form-control" id="titulo" name="titulo" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="status" class="form-label">Status *</label>
                                    <select class="form-select" id="status" name="status" required>
                                        <option value="rascunho">Rascunho</option>
                                        <option value="ativo">Ativo</option>
                                        <option value="encerrado">Encerrado</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="cliente_id" class="form-label">Cliente</label>
                                    <select class="form-select" id="cliente_id" name="cliente_id">
                                        <option value="">Selecione um cliente</option>
                                        <?php foreach ($clientes as $cliente): ?>
                                            <option value="<?php echo $cliente['id']; ?>">
                                                <?php echo htmlspecialchars($cliente['nome']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="processo_id" class="form-label">Processo</label>
                                    <select class="form-select" id="processo_id" name="processo_id">
                                        <option value="">Selecione um processo</option>
                                        <?php foreach ($processos as $processo): ?>
                                            <option value="<?php echo $processo['id']; ?>">
                                                <?php echo htmlspecialchars($processo['titulo'] . ' - ' . $processo['numero']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="data_assinatura" class="form-label">Data de Assinatura</label>
                                    <input type="date" class="form-control" id="data_assinatura" name="data_assinatura">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="valor" class="form-label">Valor (R$)</label>
                                    <input type="number" step="0.01" class="form-control" id="valor" name="valor">
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="conteudo" class="form-label">Conteúdo do Contrato *</label>
                            <textarea class="form-control" id="conteudo" name="conteudo" rows="10" required></textarea>
                            <small class="text-muted">Você pode usar HTML para formatar o contrato</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="arquivo" class="form-label">Arquivo do Contrato (PDF, DOC, DOCX)</label>
                            <input type="file" class="form-control" id="arquivo" name="arquivo" accept=".pdf,.doc,.docx">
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
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.11.5/js/dataTables.bootstrap5.min.js"></script>
    <script>
        $(document).ready(function() {
            $('#tabelaContratos').DataTable({
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.11.5/i18n/pt-BR.json'
                },
                order: [[0, 'desc']]
            });
        });
        
        function clearForm() {
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Novo Contrato';
            document.getElementById('contrato_id').value = '';
            document.getElementById('titulo').value = '';
            document.getElementById('status').value = 'rascunho';
            document.getElementById('cliente_id').value = '';
            document.getElementById('processo_id').value = '';
            document.getElementById('data_assinatura').value = '';
            document.getElementById('valor').value = '';
            document.getElementById('conteudo').value = '';
            document.getElementById('arquivo').value = '';
        }
        
        function editContrato(contrato) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Contrato';
            document.getElementById('contrato_id').value = contrato.id;
            document.getElementById('titulo').value = contrato.titulo;
            document.getElementById('status').value = contrato.status;
            document.getElementById('cliente_id').value = contrato.cliente_id || '';
            document.getElementById('processo_id').value = contrato.processo_id || '';
            document.getElementById('data_assinatura').value = contrato.data_assinatura || '';
            document.getElementById('valor').value = contrato.valor || '';
            document.getElementById('conteudo').value = contrato.conteudo;
            
            new bootstrap.Modal(document.getElementById('modalContrato')).show();
        }
        
        function deleteContrato(id) {
            if (confirm('Tem certeza que deseja excluir este contrato? Esta ação não pode ser desfeita.')) {
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
    </script>
</body>
</html>