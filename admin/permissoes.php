<?php
// admin/permissoes.php
session_start();
require_once '../config/database.php';

// Verificar se é Super Admin
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
if ($nivel_acesso !== 'superadmin') {
    header('Location: ../dashboard.php?error=acesso_negado');
    exit;
}

$db = Database::getConnection();
$message = '';
$error = '';

// Processar ações
$action = $_GET['action'] ?? '';
$id = (int) ($_GET['id'] ?? 0);

// Atualizar permissões de usuário
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $nivel = $_POST['nivel_acesso'] ?? 'usuario';
    $tipo = $_POST['tipo'] ?? 'advogado';
    $ativo = isset($_POST['ativo']) ? 1 : 0;
    
    // Não permitir alterar o próprio nível para algo menor que superadmin
    if ($user_id == $_SESSION['usuario_id'] && $nivel !== 'superadmin') {
        $error = "Você não pode rebaixar seu próprio nível de acesso!";
    } else {
        try {
            $stmt = $db->prepare("UPDATE usuarios SET nivel_acesso = ?, tipo = ?, ativo = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$nivel, $tipo, $ativo, $user_id]);
            $message = "Permissões atualizadas com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao atualizar: " . $e->getMessage();
        }
    }
}

// Buscar todos os usuários
$stmt = $db->prepare("SELECT * FROM usuarios ORDER BY 
    FIELD(nivel_acesso, 'superadmin', 'admin', 'usuario'), 
    created_at DESC");
$stmt->execute();
$usuarios = $stmt->fetchAll();

// Definir permissões padrão
$permissoes = [
    'dashboard' => ['label' => 'Dashboard', 'descricao' => 'Acesso ao painel principal'],
    'clientes' => ['label' => 'Clientes', 'descricao' => 'Gerenciar clientes'],
    'processos' => ['label' => 'Processos', 'descricao' => 'Gerenciar processos'],
    'kanban' => ['label' => 'Kanban', 'descricao' => 'Quadro Kanban'],
    'agenda' => ['label' => 'Agenda', 'descricao' => 'Agenda e compromissos'],
    'audiencias' => ['label' => 'Audiências', 'descricao' => 'Gerenciar audiências'],
    'financeiro' => ['label' => 'Financeiro', 'descricao' => 'Controle financeiro'],
    'caixas' => ['label' => 'Caixas', 'descricao' => 'Gestão de caixas'],
    'contratos' => ['label' => 'Contratos', 'descricao' => 'Gerenciar contratos'],
    'peticoes' => ['label' => 'Petições', 'descricao' => 'Modelos de petição'],
    'relatorios' => ['label' => 'Relatórios', 'descricao' => 'Gerar relatórios'],
    'usuarios' => ['label' => 'Usuários', 'descricao' => 'Gerenciar usuários do escritório', 'nivel_minimo' => 'admin'],
    'configuracoes' => ['label' => 'Configurações', 'descricao' => 'Configurações do sistema', 'nivel_minimo' => 'admin'],
    'backup' => ['label' => 'Backup', 'descricao' => 'Backup do sistema', 'nivel_minimo' => 'superadmin'],
    'restaurar' => ['label' => 'Restaurar', 'descricao' => 'Restaurar backup', 'nivel_minimo' => 'superadmin'],
    'permissoes' => ['label' => 'Permissões', 'descricao' => 'Gerenciar permissões', 'nivel_minimo' => 'superadmin'],
];

$niveis = [
    'superadmin' => ['nome' => 'Super Admin', 'cor' => '#f59e0b', 'icone' => 'fa-crown'],
    'admin' => ['nome' => 'Administrador', 'cor' => '#667eea', 'icone' => 'fa-user-shield'],
    'usuario' => ['nome' => 'Usuário', 'cor' => '#10b981', 'icone' => 'fa-user'],
];

$tipos = [
    'advogado' => ['nome' => 'Advogado', 'cor' => '#667eea'],
    'assistente' => ['nome' => 'Assistente', 'cor' => '#8b5cf6'],
    'admin' => ['nome' => 'Admin', 'cor' => '#f59e0b'],
    'escritorio' => ['nome' => 'Escritório', 'cor' => '#10b981'],
];

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permissões - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        
        .main-content {
            margin-left: 280px;
            padding: 30px;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .header h1 {
            font-size: 1.8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .header h1 i {
            color: #667eea;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-secondary {
            background: #e5e7eb;
            color: #374151;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .btn-secondary:hover {
            background: #d1d5db;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #dc2626;
            border-left: 4px solid #ef4444;
        }
        
        .card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .card h2 {
            font-size: 1.2rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-box {
            background: #e0e7ff;
            padding: 15px;
            border-radius: 12px;
            font-size: 14px;
            color: #4338ca;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 15px;
        }
        
        .table-container {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
        }
        
        tr:hover {
            background: #f9fafb;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .badge-superadmin { background: #fef3c7; color: #d97706; }
        .badge-admin { background: #e0e7ff; color: #4f46e5; }
        .badge-usuario { background: #d1fae5; color: #059669; }
        
        .perm-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .perm-table th {
            background: #f9fafb;
            padding: 12px;
            font-size: 13px;
        }
        
        .perm-table td {
            padding: 12px;
            text-align: center;
        }
        
        .perm-table td:first-child {
            text-align: left;
            font-weight: 500;
        }
        
        .perm-check {
            color: #10b981;
            font-size: 18px;
        }
        
        .perm-x {
            color: #ef4444;
            font-size: 18px;
        }
        
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 20px 20px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 24px;
            cursor: pointer;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }
        
        .form-group select,
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
        }
        
        .form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }
        
        .user-avatar-small {
            width: 35px;
            height: 35px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }
    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-lock"></i> 
                Permissões do Sistema
            </h1>
        </div>
        
        <?php if ($message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?= e($message) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-triangle"></i> <?= e($error) ?>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <h2>
                <i class="fas fa-info-circle" style="color: #667eea;"></i>
                Sobre as Permissões
            </h2>
            <p>Os níveis de acesso determinam o que cada usuário pode fazer no sistema:</p>
            
            <div class="info-box">
                <i class="fas fa-crown"></i>
                <div>
                    <strong>Super Admin:</strong> Acesso total ao sistema, incluindo configurações globais, backups e gerenciamento de todos os usuários.
                </div>
            </div>
            
            <div class="info-box" style="background: #e0e7ff; margin-top: 10px;">
                <i class="fas fa-user-shield"></i>
                <div>
                    <strong>Administrador:</strong> Gerencia usuários do escritório, configurações e tem acesso a todas as funcionalidades do escritório.
                </div>
            </div>
            
            <div class="info-box" style="background: #d1fae5; margin-top: 10px;">
                <i class="fas fa-user"></i>
                <div>
                    <strong>Usuário:</strong> Acesso básico ao sistema (clientes, processos, agenda, financeiro).
                </div>
            </div>
        </div>
        
        <h2 style="margin-bottom: 20px;">
            <i class="fas fa-users"></i> 
            Usuários do Sistema
        </h2>
        
        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Usuário</th>
                        <th>Email</th>
                        <th>Tipo</th>
                        <th>Nível</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios as $u): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="user-avatar-small">
                                        <?= strtoupper(substr($u['nome'], 0, 1)) ?>
                                    </div>
                                    <strong><?= e($u['nome']) ?></strong>
                                    <?php if ($u['id'] == $_SESSION['usuario_id']): ?>
                                        <span class="badge badge-superadmin" style="font-size: 10px;">Você</span>
                                    <?php endif; ?>
                                </div>
                             </div>
                            <td><?= e($u['email']) ?></div>
                            <td>
                                <span class="badge" style="background: <?= $tipos[$u['tipo']]['cor'] ?? '#6b7280' ?>20; color: <?= $tipos[$u['tipo']]['cor'] ?? '#6b7280' ?>">
                                    <?= $tipos[$u['tipo']]['nome'] ?? ucfirst($u['tipo']) ?>
                                </span>
                             </div>
                            <td>
                                <span class="badge badge-<?= e($u['nivel_acesso']) ?>">
                                    <i class="fas <?= $niveis[$u['nivel_acesso']]['icone'] ?? 'fa-user' ?>"></i>
                                    <?= $niveis[$u['nivel_acesso']]['nome'] ?? ucfirst($u['nivel_acesso']) ?>
                                </span>
                             </div>
                            <td>
                                <span class="badge" style="background: <?= $u['ativo'] ? '#d1fae5' : '#fee2e2' ?>; color: <?= $u['ativo'] ? '#059669' : '#dc2626' ?>">
                                    <i class="fas fa-<?= $u['ativo'] ? 'check-circle' : 'times-circle' ?>"></i>
                                    <?= $u['ativo'] ? 'Ativo' : 'Inativo' ?>
                                </span>
                             </div>
                            <td>
                                <button class="btn-secondary" onclick="editarPermissoes(<?= (int)$u['id'] ?>, '<?= e($u['nome']) ?>', '<?= e($u['nivel_acesso']) ?>', '<?= e($u['tipo']) ?>', <?= $u['ativo'] ? 1 : 0 ?>)">
                                    <i class="fas fa-edit"></i> Editar
                                </button>
                             </div>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <h2 style="margin-bottom: 20px;">
            <i class="fas fa-chart-simple"></i> 
            Matriz de Permissões
        </h2>
        
        <div class="table-container">
            <table class="perm-table">
                <thead>
                    <tr>
                        <th>Funcionalidade</th>
                        <th><i class="fas fa-crown"></i> Super Admin</th>
                        <th><i class="fas fa-user-shield"></i> Admin</th>
                        <th><i class="fas fa-user"></i> Usuário</th>
                    </thead>
                    <tbody>
                        <?php foreach ($permissoes as $key => $perm): ?>
                            <tr>
                                <td>
                                    <strong><?= e($perm['label']) ?></strong><br>
                                    <small style="color: #6b7280;"><?= e($perm['descricao']) ?></small>
                                </td>
                                <td class="perm-check"><i class="fas fa-check-circle"></i></td>
                                <td class="<?= isset($perm['nivel_minimo']) && $perm['nivel_minimo'] === 'admin' ? 'perm-check' : 'perm-x' ?>">
                                    <?php if (isset($perm['nivel_minimo']) && $perm['nivel_minimo'] === 'admin'): ?>
                                        <i class="fas fa-check-circle"></i>
                                    <?php elseif (!isset($perm['nivel_minimo']) || $perm['nivel_minimo'] === 'usuario'): ?>
                                        <i class="fas fa-check-circle"></i>
                                    <?php else: ?>
                                        <i class="fas fa-times-circle"></i>
                                    <?php endif; ?>
                                </td>
                                <td class="<?= (!isset($perm['nivel_minimo']) || $perm['nivel_minimo'] === 'usuario') ? 'perm-check' : 'perm-x' ?>">
                                    <?php if (!isset($perm['nivel_minimo']) || $perm['nivel_minimo'] === 'usuario'): ?>
                                        <i class="fas fa-check-circle"></i>
                                    <?php else: ?>
                                        <i class="fas fa-times-circle"></i>
                                    <?php endif; ?>
                                </td>
                             ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Modal Editar Permissões -->
        <div id="permModal" class="modal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-user-edit"></i> Editar Permissões</h3>
                    <button class="modal-close" onclick="fecharModal()">&times;</button>
                </div>
                <div class="modal-body">
                    <form method="POST">
                        <input type="hidden" name="user_id" id="perm_user_id">
                        
                        <div class="form-group">
                            <label>Usuário</label>
                            <p id="perm_user_nome" style="padding: 10px; background: #f3f4f6; border-radius: 8px;"></p>
                        </div>
                        
                        <div class="form-group">
                            <label>Nível de Acesso</label>
                            <select name="nivel_acesso" id="perm_nivel">
                                <option value="usuario">Usuário Comum</option>
                                <option value="admin">Administrador</option>
                                <option value="superadmin">Super Admin</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Tipo de Usuário</label>
                            <select name="tipo" id="perm_tipo">
                                <option value="advogado">Advogado</option>
                                <option value="assistente">Assistente</option>
                                <option value="admin">Administrador</option>
                                <option value="escritorio">Escritório</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label style="display: flex; align-items: center; gap: 10px;">
                                <input type="checkbox" name="ativo" value="1" id="perm_ativo">
                                Usuário Ativo
                            </label>
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" class="btn-secondary" onclick="fecharModal()">Cancelar</button>
                            <button type="submit" class="btn-primary">Salvar Permissões</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        
        <script>
            function editarPermissoes(id, nome, nivel, tipo, ativo) {
                document.getElementById('perm_user_id').value = id;
                document.getElementById('perm_user_nome').innerHTML = '<i class="fas fa-user"></i> ' + nome;
                document.getElementById('perm_nivel').value = nivel;
                document.getElementById('perm_tipo').value = tipo;
                document.getElementById('perm_ativo').checked = ativo == 1;
                document.getElementById('permModal').classList.add('active');
            }
            
            function fecharModal() {
                document.getElementById('permModal').classList.remove('active');
            }
            
            // Fechar modal ao clicar fora
            document.getElementById('permModal')?.addEventListener('click', function(e) {
                if (e.target === this) {
                    fecharModal();
                }
            });
            
            // Fechar com ESC
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    const modal = document.getElementById('permModal');
                    if (modal && modal.classList.contains('active')) {
                        fecharModal();
                    }
                }
            });
        </script>
    </body>
    </html>