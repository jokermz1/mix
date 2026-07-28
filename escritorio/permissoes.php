<?php
// escritorio/permissoes.php
session_start();
require_once '../config/database.php';

// Verificar se está logado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
$cargo_sessao = $_SESSION['cargo'] ?? '';
$escritorio_id = $_SESSION['escritorio_id'] ?? null;

// Verificar se é admin do escritório
if ($nivel_acesso !== 'admin' && $cargo_sessao !== 'admin') {
    header('Location: ../dashboard.php?error=acesso_negado');
    exit;
}

// Processar ações
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = (int) ($_POST['user_id'] ?? 0);
    $nivel = $_POST['nivel_acesso'] ?? 'usuario';
    $tipo = $_POST['tipo'] ?? 'advogado';
    $ativo = isset($_POST['ativo']) ? 1 : 0;
    $permissoes = $_POST['permissoes'] ?? [];
    
    // Não permitir alterar o próprio nível para admin
    if ($user_id == $usuario_id) {
        $error = "Você não pode alterar suas próprias permissões!";
    } else {
        try {
            // Atualizar dados básicos
            $stmt = $db->prepare("UPDATE usuarios SET cargo = ?, ativo = ?, updated_at = NOW() WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([$tipo, $ativo, $user_id, $escritorio_id]);
            
            // Atualizar permissões específicas (se tiver tabela)
            // Por enquanto, usamos o nível de acesso
            $stmt_nivel = $db->prepare("UPDATE usuarios SET nivel_acesso = ? WHERE id = ? AND escritorio_id = ?");
            $stmt_nivel->execute([$nivel, $user_id, $escritorio_id]);
            
            $message = "Permissões atualizadas com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao atualizar: " . $e->getMessage();
        }
    }
}

// Buscar usuários do mesmo escritório (apenas funcionários, não o admin)
$stmt = $db->prepare("SELECT * FROM usuarios 
                      WHERE escritorio_id = ? 
                      AND id != ?
                      ORDER BY created_at DESC");
$stmt->execute([$escritorio_id, $usuario_id]);
$funcionarios = $stmt->fetchAll();

// Permissões disponíveis para o escritório
$permissoes_disponiveis = [
    'clientes' => ['label' => 'Clientes', 'descricao' => 'Acessar e gerenciar clientes', 'icone' => 'fa-users'],
    'processos' => ['label' => 'Processos', 'descricao' => 'Acessar e gerenciar processos', 'icone' => 'fa-gavel'],
    'kanban' => ['label' => 'Kanban', 'descricao' => 'Visualizar e mover cards no Kanban', 'icone' => 'fa-columns'],
    'agenda' => ['label' => 'Agenda', 'descricao' => 'Acessar agenda e compromissos', 'icone' => 'fa-calendar-alt'],
    'audiencias' => ['label' => 'Audiências', 'descricao' => 'Gerenciar audiências', 'icone' => 'fa-balance-scale'],
    'financeiro' => ['label' => 'Financeiro', 'descricao' => 'Acessar controle financeiro', 'icone' => 'fa-chart-line'],
    'contratos' => ['label' => 'Contratos', 'descricao' => 'Gerenciar contratos', 'icone' => 'fa-file-signature'],
    'peticoes' => ['label' => 'Petições', 'descricao' => 'Acessar modelos de petição', 'icone' => 'fa-file-alt'],
    'relatorios' => ['label' => 'Relatórios', 'descricao' => 'Gerar relatórios', 'icone' => 'fa-chart-bar'],
];

// Níveis de acesso disponíveis para o escritório
$niveis_disponiveis = [
    'admin' => ['nome' => 'Administrador', 'cor' => '#667eea', 'icone' => 'fa-user-shield', 'descricao' => 'Acesso total ao escritório'],
    'usuario' => ['nome' => 'Usuário', 'cor' => '#10b981', 'icone' => 'fa-user', 'descricao' => 'Acesso básico às funcionalidades'],
];

// Tipos de usuário
$tipos_disponiveis = [
    'advogado' => ['nome' => 'Advogado', 'cor' => '#667eea', 'icone' => 'fa-gavel'],
    'assistente' => ['nome' => 'Assistente', 'cor' => '#8b5cf6', 'icone' => 'fa-user-tie'],
];

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permissões do Escritório - AdvSystem</title>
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
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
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
        
        .alert-info {
            background: #e0e7ff;
            color: #4338ca;
            border-left: 4px solid #667eea;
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
        
        .badge-admin { background: #e0e7ff; color: #4f46e5; }
        .badge-usuario { background: #d1fae5; color: #059669; }
        .badge-advogado { background: #e0e7ff; color: #4f46e5; }
        .badge-assistente { background: #fef3c7; color: #d97706; }
        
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
        
        /* Modal */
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
            max-width: 550px;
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
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
        }
        
        .checkbox-group label {
            margin-bottom: 0;
            font-weight: normal;
        }
        
        .form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }
        
        .perm-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 15px;
        }
        
        .perm-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px;
            background: #f9fafb;
            border-radius: 10px;
            transition: all 0.2s;
        }
        
        .perm-item:hover {
            background: #f3f4f6;
        }
        
        .perm-item input {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        .perm-item label {
            cursor: pointer;
            flex: 1;
        }
        
        .perm-icon {
            width: 30px;
            color: #667eea;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            .perm-grid {
                grid-template-columns: 1fr;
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
                Permissões do Escritório
            </h1>
            <a href="usuarios.php" class="btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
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
            <div class="info-box">
                <i class="fas fa-building"></i>
                <div>
                    <strong>Gerencie as permissões dos seus funcionários:</strong><br>
                    • <strong>Administrador:</strong> Acesso total ao escritório, pode gerenciar outros usuários<br>
                    • <strong>Usuário:</strong> Acesso básico às funcionalidades do sistema<br>
                    • <strong>Advogado/Assistente:</strong> Define o tipo de função do usuário
                </div>
            </div>
        </div>
        
        <h2 style="margin-bottom: 20px;">
            <i class="fas fa-users"></i> 
            Funcionários do Escritório
        </h2>
        
        <?php if (empty($funcionarios)): ?>
            <div class="card" style="text-align: center;">
                <i class="fas fa-users-slash" style="font-size: 48px; color: #d1d5db; margin-bottom: 15px;"></i>
                <p>Nenhum funcionário cadastrado neste escritório.</p>
                <a href="novo_usuario.php" class="btn-primary" style="margin-top: 15px; display: inline-flex;">
                    <i class="fas fa-plus"></i> Adicionar Funcionário
                </a>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Funcionário</th>
                            <th>Email</th>
                            <th>Tipo</th>
                            <th>Nível</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($funcionarios as $f): ?>
                            <tr>
                                <td>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <div class="user-avatar-small">
                                            <?= strtoupper(substr($f['nome'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <strong><?= e($f['nome']) ?></strong>
                                        </div>
                                    </div>
                                 </div>
                                <td><?= e($f['email']) ?></div>
                                <td>
                                    <span class="badge badge-<?= e($f['cargo']) ?>">
                                        <i class="fas <?= $tipos_disponiveis[$f['cargo']]['icone'] ?? 'fa-user' ?>"></i>
                                        <?= $tipos_disponiveis[$f['cargo']]['nome'] ?? ucfirst($f['cargo'] ?? 'Usuário') ?>
                                    </span>
                                 </div>
                                <td>
                                    <span class="badge badge-<?= e($f['nivel_acesso']) ?>">
                                        <i class="fas <?= $niveis_disponiveis[$f['nivel_acesso']]['icone'] ?? 'fa-user' ?>"></i>
                                        <?= $niveis_disponiveis[$f['nivel_acesso']]['nome'] ?? ucfirst($f['nivel_acesso']) ?>
                                    </span>
                                 </div>
                                <td>
                                    <span class="badge" style="background: <?= $f['ativo'] ? '#d1fae5' : '#fee2e2' ?>; color: <?= $f['ativo'] ? '#059669' : '#dc2626' ?>">
                                        <i class="fas fa-<?= $f['ativo'] ? 'check-circle' : 'times-circle' ?>"></i>
                                        <?= $f['ativo'] ? 'Ativo' : 'Inativo' ?>
                                    </span>
                                 </div>
                                <td>
                                    <button class="btn-secondary btn-sm" onclick="editarPermissoes(<?= (int)$f['id'] ?>, '<?= e($f['nome']) ?>', '<?= e($f['nivel_acesso']) ?>', '<?= e($f['cargo']) ?>', <?= $f['ativo'] ? 1 : 0 ?>)">
                                        <i class="fas fa-edit"></i> Editar
                                    </button>
                                 </div>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <h2>
                <i class="fas fa-chart-simple"></i> 
                Níveis de Acesso
            </h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px;">
                <?php foreach ($niveis_disponiveis as $key => $nivel): ?>
                    <div style="background: #f9fafb; border-radius: 16px; padding: 20px;">
                        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 15px;">
                            <div style="width: 45px; height: 45px; background: <?= $nivel['cor'] ?>20; border-radius: 50%; display: flex; align-items: center; justify-content: center;">
                                <i class="fas <?= $nivel['icone'] ?>" style="color: <?= $nivel['cor'] ?>; font-size: 20px;"></i>
                            </div>
                            <div>
                                <strong style="font-size: 1rem;"><?= $nivel['nome'] ?></strong>
                                <p style="font-size: 12px; color: #6b7280;"><?= $nivel['descricao'] ?></p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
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
                        <label>Funcionário</label>
                        <p id="perm_user_nome" style="padding: 10px; background: #f3f4f6; border-radius: 8px;"></p>
                    </div>
                    
                    <div class="form-group">
                        <label>Nível de Acesso</label>
                        <select name="nivel_acesso" id="perm_nivel">
                            <option value="usuario">Usuário Comum (acesso básico)</option>
                            <option value="admin">Administrador (acesso total ao escritório)</option>
                        </select>
                        <small style="color: #6b7280; font-size: 12px;">Administradores podem gerenciar outros usuários do escritório.</small>
                    </div>
                    
                    <div class="form-group">
                        <label>Tipo de Funcionário</label>
                        <select name="tipo" id="perm_tipo">
                            <option value="advogado">Advogado</option>
                            <option value="assistente">Assistente</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                            <input type="checkbox" name="ativo" value="1" id="perm_ativo">
                            <span>Usuário Ativo</span>
                        </label>
                        <small style="color: #6b7280; font-size: 12px;">Usuários inativos não podem acessar o sistema.</small>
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
        function editarPermissoes(id, nome, nivel, cargo, ativo) {
            document.getElementById('perm_user_id').value = id;
            document.getElementById('perm_user_nome').innerHTML = '<i class="fas fa-user"></i> ' + nome;
            document.getElementById('perm_nivel').value = nivel;
            document.getElementById('perm_tipo').value = cargo;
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