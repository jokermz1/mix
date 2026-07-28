<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once '../config/database.php';

// Verificar permissão
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
$cargo_sessao = $_SESSION['cargo'] ?? '';
$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = $_SESSION['escritorio_id'] ?? null;

// Se não tem escritorio_id, tentar buscar do banco
if (!$escritorio_id) {
    try {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
        $stmt->execute([$usuario_id]);
        $escritorio_id = $stmt->fetchColumn();
        $_SESSION['escritorio_id'] = $escritorio_id;
    } catch (Exception $e) {
        error_log("Erro ao buscar escritorio_id: " . $e->getMessage());
    }
}

// Permissão: admin do escritório (não superadmin)
$acesso_permitido = false;
if ($nivel_acesso === 'admin' || $cargo_sessao === 'admin') {
    $acesso_permitido = true;
}

// Super admin não usa esta página, redireciona
if ($nivel_acesso === 'superadmin') {
    header('Location: ../usuarios.php');
    exit;
}

$db = Database::getConnection();

// Buscar TODOS os usuários do MESMO escritório (incluindo o próprio)
if ($acesso_permitido && $escritorio_id) {
    $stmt = $db->prepare("SELECT * FROM usuarios 
                          WHERE escritorio_id = ? 
                          AND (nivel_acesso != 'superadmin' OR nivel_acesso IS NULL)
                          ORDER BY nome ASC");
    $stmt->execute([$escritorio_id]);
    $usuarios = $stmt->fetchAll();
} elseif ($acesso_permitido) {
    $stmt = $db->prepare("SELECT * FROM usuarios 
                          WHERE (cargo = 'advogado' OR cargo = 'assistente')
                          AND (nivel_acesso != 'superadmin' OR nivel_acesso IS NULL)
                          ORDER BY nome ASC");
    $stmt->execute();
    $usuarios = $stmt->fetchAll();
} else {
    $usuarios = [];
}

function e($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

// Mapeamento de cargos para exibição
$cargos_exibicao = [
    'advogado' => ['icon' => '⚖️', 'label' => 'Advogado', 'class' => 'badge-advogado'],
    'assistente' => ['icon' => '👤', 'label' => 'Assistente', 'class' => 'badge-assistente'],
    'estagiario' => ['icon' => '📚', 'label' => 'Estagiário', 'class' => 'badge-estagiario'],
    'contador' => ['icon' => '🧮', 'label' => 'Contador', 'class' => 'badge-contador'],
    'secretaria' => ['icon' => '📋', 'label' => 'Secretária', 'class' => 'badge-secretaria'],
    'admin' => ['icon' => '⚙️', 'label' => 'Admin', 'class' => 'badge-admin'],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Usuários do Escritório - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 1.8rem; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .header h1 i { color: #667eea; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; border: none; padding: 12px 24px; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none; }
        .btn-primary:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(102,126,234,0.4); }
        .btn-secondary { background: #e5e7eb; color: #374151; border: none; padding: 12px 24px; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; }
        .table-container { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 15px 20px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; font-weight: 600; color: #374151; font-size: 0.85rem; text-transform: uppercase; }
        tr:hover { background: #f9fafb; }
        tr.current-user { background: #f0f4ff; }
        tr.current-user:hover { background: #e0e7ff; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-advogado { background: #d1fae5; color: #059669; }
        .badge-assistente { background: #fef3c7; color: #d97706; }
        .badge-estagiario { background: #e0e7ff; color: #4f46e5; }
        .badge-contador { background: #fce7f3; color: #be185d; }
        .badge-secretaria { background: #f0fdf4; color: #15803d; }
        .badge-admin { background: #ddd6fe; color: #6d28d9; }
        .badge-you { background: #667eea; color: white; margin-left: 8px; font-size: 10px; padding: 2px 8px; }
        .status-ativo { color: #10b981; font-weight: 600; }
        .status-inativo { color: #ef4444; font-weight: 600; }
        .btn-sm { padding: 8px 14px; border-radius: 8px; border: none; cursor: pointer; margin: 0 3px; font-size: 12px; font-weight: 600; transition: all 0.2s; display: inline-flex; align-items: center; gap: 5px; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-info { background: #3b82f6; color: white; }
        .btn-success { background: #10b981; color: white; }
        .btn-sm:hover { transform: translateY(-2px); box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
        .empty-state { text-align: center; padding: 60px 20px; background: white; border-radius: 20px; }
        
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
        .modal.active { display: flex; }
        .modal-content {
            background: white;
            border-radius: 24px;
            width: 100%;
            max-width: 550px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalFadeIn 0.3s ease;
        }
        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 24px 24px 0 0;
        }
        .modal-header h3 { margin: 0; display: flex; align-items: center; gap: 10px; }
        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }
        .modal-body { padding: 24px; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #374151; }
        .form-group input, .form-group select { width: 100%; padding: 10px 14px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.9rem; font-family: 'Inter', sans-serif; }
        .form-group input:focus, .form-group select:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .checkbox-group { display: flex; align-items: center; gap: 10px; margin-top: 10px; }
        .form-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 25px; padding-top: 20px; border-top: 1px solid #e5e7eb; }
        .btn { padding: 10px 20px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        
        /* Campo de senha */
        .password-wrapper { position: relative; display: flex; align-items: center; }
        .password-wrapper input { flex: 1; padding-right: 45px; }
        .toggle-password {
            position: absolute;
            right: 12px;
            background: none;
            border: none;
            cursor: pointer;
            color: #9ca3af;
            font-size: 1.1rem;
        }
        .toggle-password:hover { color: #667eea; }
        
        /* Força da senha */
        .password-strength { margin-top: 8px; }
        .strength-bar { height: 4px; border-radius: 2px; transition: all 0.3s; margin-bottom: 4px; }
        .strength-text { font-size: 11px; font-weight: 600; }
        .strength-0 { background: #e5e7eb; width: 0%; }
        .strength-1 { background: #ef4444; width: 25%; }
        .strength-2 { background: #f59e0b; width: 50%; }
        .strength-3 { background: #fbbf24; width: 75%; }
        .strength-4 { background: #10b981; width: 100%; }
        
        /* Senha gerada */
        .senha-gerada { 
            background: #f0fdf4; 
            padding: 20px; 
            border-radius: 16px; 
            margin: 15px 0; 
            text-align: center;
            border: 2px solid #86efac;
        }
        .senha-gerada code { 
            font-size: 1.5rem; 
            font-weight: 700; 
            color: #059669; 
            letter-spacing: 2px;
            background: white;
            padding: 8px 16px;
            border-radius: 8px;
            display: inline-block;
            margin: 10px 0;
        }
        .btn-copy {
            background: #10b981;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }
        .btn-copy:hover { background: #059669; }
        .btn-copy.copied { background: #6366f1; }
        
        small { font-size: 11px; color: #6b7280; margin-top: 5px; display: block; }
        
        .text-muted { color: #9ca3af; font-size: 0.85rem; }
        
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 15px; } 
            .form-row { grid-template-columns: 1fr; gap: 0; }
        }

                /* Tela de acesso restrito (com sidebar) */
        .restricted-card {
            background: white;
            border-radius: 20px;
            padding: 60px 40px;
            text-align: center;
            max-width: 600px;
            margin: 0 auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .restricted-icon {
            width: 90px;
            height: 90px;
            background: linear-gradient(135deg, #fef2f2, #fee2e2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 25px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }
        
        .restricted-icon i {
            font-size: 42px;
            color: #ef4444;
        }
        
        .restricted-card h2 {
            font-size: 1.5rem;
            color: #1f2937;
            margin-bottom: 12px;
        }
        
        .restricted-text {
            color: #6b7280;
            font-size: 1rem;
            line-height: 1.6;
            margin-bottom: 25px;
        }
        
        .restricted-info {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 12px;
            padding: 15px 20px;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
            text-align: left;
        }
        
        .restricted-info i {
            color: #10b981;
            font-size: 18px;
        }
        
        .restricted-info span {
            color: #065f46;
            font-size: 0.9rem;
        }
        
        .restricted-actions {
            display: flex;
            gap: 12px;
            justify-content: center;
        }

    </style>
</head>
<body>
    <?php include '../sidebar.php'; ?>
    
    <div class="main-content">
        <?php if (!$acesso_permitido): ?>
            <!-- ==================== TELA DE ACESSO RESTRITO (COM SIDEBAR) ==================== -->
            <div class="header">
                <h1><i class="fas fa-users"></i> Usuários do Escritório</h1>
            </div>
            
            <div class="restricted-card">
                <div class="restricted-icon">
                    <i class="fas fa-lock"></i>
                </div>
                <h2>Acesso Restrito</h2>
                <p class="restricted-text">
                    Apenas <strong>Administradores do Escritório</strong> podem acessar o gerenciamento de usuários.
                </p>
                <div class="restricted-info">
                    <i class="fas fa-info-circle"></i>
                    <span>Seu nível de acesso atual é: <strong><?= ucfirst($nivel_acesso) ?></strong></span>
                </div>
                <div class="restricted-actions">
                    <a href="../dashboard.php" class="btn btn-primary">
                        <i class="fas fa-home"></i> Ir para Dashboard
                    </a>
                </div>
            </div>
            
        <?php elseif (empty($usuarios)): ?>
            <!-- ==================== NENHUM USUÁRIO ==================== -->
            <div class="header">
                <h1><i class="fas fa-users"></i> Usuários do Escritório</h1>
                <button class="btn-primary" onclick="openModal('novo')">
                    <i class="fas fa-plus"></i> Novo Usuário
                </button>
            </div>
            <div class="empty-state">
                <i class="fas fa-users-slash" style="font-size: 48px; color: #d1d5db; margin-bottom: 20px;"></i>
                <p style="font-size: 1.1rem; color: #6b7280;">Nenhum usuário cadastrado neste escritório.</p>
                <button class="btn-primary" style="margin-top: 20px;" onclick="openModal('novo')">
                    <i class="fas fa-plus"></i> Criar primeiro usuário
                </button>
            </div>
                <?php else: ?>
            <!-- ==================== LISTA DE USUÁRIOS ==================== -->
            <div class="header">
                <h1><i class="fas fa-users"></i> Usuários do Escritório</h1>
                <button class="btn-primary" onclick="openModal('novo')">
                    <i class="fas fa-plus"></i> Novo Usuário
                </button>
            </div>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Usuário</th>
                            <th>Email</th>
                            <th>Cargo</th>
                            <th>Status</th>
                            <th>Criado em</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): 
                            $cargo_info = $cargos_exibicao[$u['cargo']] ?? ['icon' => '👤', 'label' => ucfirst($u['cargo'] ?? 'Usuário'), 'class' => 'badge-assistente'];
                            $is_current = $u['id'] == $usuario_id;
                        ?>
                        <tr class="<?= $is_current ? 'current-user' : '' ?>">
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #667eea, #764ba2); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 16px;">
                                        <?= strtoupper(substr($u['nome'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <strong><?= e($u['nome']) ?></strong>
                                        <?php if ($is_current): ?>
                                            <span class="badge badge-you">Você</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><span style="font-size: 0.9rem;"><?= e($u['email']) ?></span></td>
                            <td><span class="badge <?= $cargo_info['class'] ?>"><?= $cargo_info['icon'] ?> <?= $cargo_info['label'] ?></span></td>
                            <td>
                                <span class="<?= $u['ativo'] ? 'status-ativo' : 'status-inativo' ?>">
                                    <i class="fas fa-<?= $u['ativo'] ? 'check-circle' : 'times-circle' ?>"></i>
                                    <?= $u['ativo'] ? 'Ativo' : 'Inativo' ?>
                                </span>
                            </td>
                            <td class="text-muted"><?= date('d/m/Y', strtotime($u['created_at'])) ?></td>
                            <td>
                                <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                    <button class="btn-sm btn-info" onclick="openModal('edit', <?= $u['id'] ?>)" title="Editar usuário">
                                        <i class="fas fa-edit"></i> Editar
                                    </button>
                                    <button class="btn-sm btn-warning" onclick="openModal('reset', <?= $u['id'] ?>, '<?= e($u['nome']) ?>', '<?= e($u['email']) ?>')" title="Alterar senha">
                                        <i class="fas fa-key"></i> Senha
                                    </button>
                                    <?php if (!$is_current): ?>
                                    <button class="btn-sm btn-danger" onclick="confirmarExcluirUsuario(<?= $u['id'] ?>, '<?= e($u['nome']) ?>')" title="Excluir usuário">
                                        <i class="fas fa-trash"></i> Excluir
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        
        
    
    <!-- ==================== MODAL NOVO USUÁRIO ==================== -->
    <div id="modalNovo" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Novo Usuário</h3>
                <button class="modal-close" onclick="closeModal('novo')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="formNovo" method="POST" action="ajax/novo_usuario_ajax.php">
                    <div class="form-group">
                        <label>Nome Completo *</label>
                        <input type="text" name="nome" id="novo_nome" required placeholder="Ex: João Silva">
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" id="novo_email" required placeholder="exemplo@email.com">
                    </div>
                    <div class="form-group">
                        <label>Telefone</label>
                        <input type="text" name="telefone" id="novo_telefone" class="telefone-mask" placeholder="(00) 00000-0000">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Cargo</label>
                            <select name="tipo" id="novo_tipo">
                                <option value="advogado">⚖️ Advogado</option>
                                <option value="assistente">👤 Assistente</option>
                                <option value="estagiario">📚 Estagiário</option>
                                <option value="contador">🧮 Contador</option>
                                <option value="secretaria">📋 Secretária</option>
                            </select>
                        </div>
                        <div class="checkbox-group">
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                                <input type="checkbox" name="ativo" value="1" checked>
                                Usuário Ativo
                            </label>
                        </div>
                    </div>
                    
                    <!-- SENHA COM GERADOR, INDICADOR DE FORÇA E CONFIRMAÇÃO -->
                    <div class="form-group">
                        <label>Senha *</label>
                        <div class="password-wrapper">
                            <input type="password" name="senha" id="nova_senha" required minlength="6" placeholder="Digite ou gere uma senha forte">
                            <button type="button" class="toggle-password" onclick="togglePassword('nova_senha')">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </div>
                        <div style="display: flex; gap: 8px; margin-top: 8px; align-items: center;">
                            <button type="button" class="btn-sm btn-success" onclick="gerarSenhaForte()" style="font-size: 11px;">
                                <i class="fas fa-magic"></i> Gerar Senha Forte
                            </button>
                            <div class="password-strength" style="flex: 1;">
                                <div id="strengthBar" class="strength-bar strength-0"></div>
                                <span id="strengthText" class="strength-text" style="color: #9ca3af;">Força da senha</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Confirmar Senha *</label>
                        <div class="password-wrapper">
                            <input type="password" name="confirmar_senha" id="nova_confirmar_senha" required minlength="6" placeholder="Repita a senha">
                            <button type="button" class="toggle-password" onclick="togglePassword('nova_confirmar_senha')">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </div>
                        <small id="confirmarSenhaMsg" style="display: none; color: #ef4444;">As senhas não coincidem</small>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('novo')">Cancelar</button>
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-user-plus"></i> Criar Usuário
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- ==================== MODAL EDITAR USUÁRIO ==================== -->
    <div id="modalEdit" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-edit"></i> Editar Usuário</h3>
                <button class="modal-close" onclick="closeModal('edit')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="formEdit" method="POST" action="ajax/editar_usuario_ajax.php">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    
                    <div class="form-group">
                        <label>Nome Completo *</label>
                        <input type="text" name="nome" id="edit_nome" required placeholder="Ex: João Silva">
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" id="edit_email" required placeholder="exemplo@email.com">
                    </div>
                    <div class="form-group">
                        <label>Telefone</label>
                        <input type="text" name="telefone" id="edit_telefone" class="telefone-mask" placeholder="(00) 00000-0000">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Cargo</label>
                            <select name="tipo" id="edit_tipo">
                                <option value="advogado">⚖️ Advogado</option>
                                <option value="assistente">👤 Assistente</option>
                                <option value="estagiario">📚 Estagiário</option>
                                <option value="contador">🧮 Contador</option>
                                <option value="secretaria">📋 Secretária</option>
                            </select>
                        </div>
                        <div class="checkbox-group">
                            <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
                                <input type="checkbox" name="ativo" value="1" id="edit_ativo">
                                Usuário Ativo
                            </label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Nova Senha (opcional)</label>
                        <div class="password-wrapper">
                            <input type="password" name="senha" id="edit_senha" placeholder="Deixe em branco para manter a atual">
                            <button type="button" class="toggle-password" onclick="togglePassword('edit_senha')">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </div>
                        <small>Preencha apenas se quiser alterar a senha (mínimo 6 caracteres)</small>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('edit')">Cancelar</button>
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Salvar Alterações
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- ==================== MODAL RESETAR SENHA ==================== -->
    <div id="modalReset" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-key"></i> Redefinir Senha</h3>
                <button class="modal-close" onclick="closeModal('reset')">&times;</button>
            </div>
            <div class="modal-body">
                <div style="background: #f8fafc; padding: 15px; border-radius: 16px; margin-bottom: 20px;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 50px; height: 50px; background: linear-gradient(135deg, #667eea, #764ba2); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 20px; font-weight: bold;" id="resetAvatar">U</div>
                        <div>
                            <h4 id="resetNome" style="margin-bottom: 4px;">Carregando...</h4>
                            <p id="resetEmail" style="color: #6b7280; font-size: 13px;"></p>
                        </div>
                    </div>
                </div>
                
                <div id="senhaGeradaDisplay" class="senha-gerada" style="display: none;">
                    <i class="fas fa-check-circle" style="font-size: 24px; color: #10b981;"></i>
                    <p style="margin: 8px 0; font-weight: 600; color: #059669;">Senha gerada com sucesso!</p>
                    <code id="senhaGeradaValue"></code>
                    <div style="margin-top: 10px;">
                        <button class="btn-copy" onclick="copiarSenha()">
                            <i class="fas fa-copy"></i> Copiar Senha
                        </button>
                    </div>
                </div>
                
                <button type="button" class="btn-primary" style="width: 100%; margin-bottom: 20px;" onclick="gerarSenhaAleatoria()">
                    <i class="fas fa-random"></i> Gerar Senha Aleatória Forte
                </button>
                
                <div style="display: flex; align-items: center; text-align: center; margin: 20px 0;">
                    <hr style="flex: 1; border: none; border-top: 1px solid #e5e7eb;">
                    <span style="padding: 0 10px; color: #9ca3af; font-size: 12px;">ou defina manualmente</span>
                    <hr style="flex: 1; border: none; border-top: 1px solid #e5e7eb;">
                </div>
                
                <form id="formResetDefinir" method="POST" action="ajax/resetar_senha_ajax.php">
                    <input type="hidden" name="user_id" id="resetUserId2">
                    <input type="hidden" name="action" value="definir_senha">
                    <div class="form-group">
                        <label>Nova Senha</label>
                        <div class="password-wrapper">
                            <input type="password" name="nova_senha" id="modal_nova_senha" placeholder="Digite a nova senha" minlength="6">
                            <button type="button" class="toggle-password" onclick="togglePassword('modal_nova_senha')">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Confirmar Senha</label>
                        <div class="password-wrapper">
                            <input type="password" name="confirmar_senha" id="modal_confirmar_senha" placeholder="Confirme a nova senha" minlength="6">
                            <button type="button" class="toggle-password" onclick="togglePassword('modal_confirmar_senha')">
                                <i class="fas fa-eye-slash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('reset')">Cancelar</button>
                        <button type="submit" class="btn-primary">
                            <i class="fas fa-save"></i> Salvar Senha
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- ==================== MODAL DE CONFIRMAÇÃO DE EXCLUSÃO ==================== -->
    <div id="modalConfirmarExcluir" class="modal">
        <div class="modal-content" style="max-width: 420px; text-align: center;">
            <div class="modal-header" style="background: linear-gradient(135deg, #ef4444, #dc2626);">
                <h3><i class="fas fa-exclamation-triangle"></i> Confirmar Exclusão</h3>
                <button class="modal-close" onclick="closeModal('confirmarExcluir')">&times;</button>
            </div>
            <div class="modal-body" style="padding: 30px;">
                <div style="font-size: 48px; color: #ef4444; margin-bottom: 20px;">
                    <i class="fas fa-user-slash"></i>
                </div>
                <h4 style="margin-bottom: 15px; color: #1f2937;">Deseja realmente excluir este usuário?</h4>
                <div style="background: #fef2f2; padding: 12px; border-radius: 12px; margin-bottom: 25px;">
                    <p id="excluirUsuarioNome" style="color: #dc2626; font-weight: 600; margin: 0;">Carregando...</p>
                </div>
                <p style="font-size: 0.85rem; color: #6b7280; margin-bottom: 20px;">Esta ação não pode ser desfeita.</p>
                <div style="display: flex; gap: 12px; justify-content: center;">
                    <button class="btn btn-secondary" onclick="closeModal('confirmarExcluir')" style="padding: 10px 24px;">
                        <i class="fas fa-times"></i> Cancelar
                    </button>
                    <button id="btnConfirmarExcluir" class="btn-primary" style="background: linear-gradient(135deg, #ef4444, #dc2626); padding: 10px 24px; border: none; border-radius: 12px; font-weight: 600; color: white; cursor: pointer;">
                        <i class="fas fa-trash"></i> Sim, Excluir
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Formulário oculto para exclusão -->
    <form id="deleteForm" method="POST" action="ajax/excluir_usuario_ajax.php" style="display: none;">
        <input type="hidden" name="user_id" id="deleteUserId">
    </form>
    
    <script>
        var usuarioParaExcluir = { id: null, nome: null };
        
        // ============================================================
        // ABRIR MODAIS
        // ============================================================
        function openModal(tipo, id = null, nome = '', email = '') {
            if (tipo === 'novo') {
                document.getElementById('modalNovo').classList.add('active');
                document.getElementById('formNovo').reset();
                document.getElementById('strengthBar').className = 'strength-bar strength-0';
                document.getElementById('strengthText').textContent = 'Força da senha';
                document.getElementById('strengthText').style.color = '#9ca3af';
            } else if (tipo === 'edit') {
                fetch('ajax/buscar_usuario.php?id=' + id)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            document.getElementById('edit_user_id').value = data.id;
                            document.getElementById('edit_nome').value = data.nome;
                            document.getElementById('edit_email').value = data.email;
                            document.getElementById('edit_telefone').value = data.telefone || '';
                            document.getElementById('edit_tipo').value = data.tipo;
                            document.getElementById('edit_ativo').checked = data.ativo == 1;
                            document.getElementById('edit_senha').value = '';
                            document.getElementById('modalEdit').classList.add('active');
                        } else {
                            alert('Erro ao carregar dados do usuário');
                        }
                    })
                    .catch(error => alert('Erro ao carregar: ' + error));
            } else if (tipo === 'reset') {
                const userId = parseInt(id);
                if (isNaN(userId) || userId <= 0) { alert('ID inválido'); return; }
                
                document.getElementById('resetUserId2').value = userId;
                document.getElementById('resetNome').innerText = nome;
                document.getElementById('resetEmail').innerText = email;
                document.getElementById('resetAvatar').innerText = nome.charAt(0).toUpperCase();
                document.getElementById('senhaGeradaDisplay').style.display = 'none';
                document.getElementById('modal_nova_senha').value = '';
                document.getElementById('modal_confirmar_senha').value = '';
                document.getElementById('modalReset').classList.add('active');
            }
        }
        
        function closeModal(tipo) {
            const modals = { 'novo': 'modalNovo', 'edit': 'modalEdit', 'reset': 'modalReset', 'confirmarExcluir': 'modalConfirmarExcluir' };
            const modalId = modals[tipo];
            if (modalId) document.getElementById(modalId).classList.remove('active');
        }
        
        // ============================================================
        // TOGGLE SENHA
        // ============================================================
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.parentElement.querySelector('.toggle-password i');
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            }
        }
        
        // ============================================================
        // GERADOR DE SENHA FORTE
        // ============================================================
        function gerarSenhaForte(tamanho = 16) {
            const maiusculas = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
            const minusculas = 'abcdefghijklmnopqrstuvwxyz';
            const numeros = '0123456789';
            const especiais = '!@#$%&*()_+-=[]{}|;:,.<>?';
            const todos = maiusculas + minusculas + numeros + especiais;
            
            let senha = '';
            // Garantir pelo menos um de cada tipo
            senha += maiusculas[Math.floor(Math.random() * maiusculas.length)];
            senha += minusculas[Math.floor(Math.random() * minusculas.length)];
            senha += numeros[Math.floor(Math.random() * numeros.length)];
            senha += especiais[Math.floor(Math.random() * especiais.length)];
            
            // Completar o restante
            for (let i = senha.length; i < tamanho; i++) {
                senha += todos[Math.floor(Math.random() * todos.length)];
            }
            
            // Embaralhar
            senha = senha.split('').sort(() => Math.random() - 0.5).join('');
            
            document.getElementById('nova_senha').value = senha;
            verificarForcaSenha(senha);
        }
        
        // ============================================================
        // VERIFICAR FORÇA DA SENHA
        // ============================================================
        function verificarForcaSenha(senha) {
            let forca = 0;
            if (senha.length >= 8) forca++;
            if (senha.length >= 12) forca++;
            if (/[A-Z]/.test(senha) && /[a-z]/.test(senha)) forca++;
            if (/\d/.test(senha)) forca++;
            if (/[!@#$%&*()_+\-=\[\]{}|;:,.<>?]/.test(senha)) forca++;
            
            forca = Math.min(4, forca);
            
            const bar = document.getElementById('strengthBar');
            const text = document.getElementById('strengthText');
            
            bar.className = 'strength-bar strength-' + forca;
            
            const labels = ['Muito fraca', 'Fraca', 'Média', 'Forte', 'Muito forte'];
            const colors = ['#ef4444', '#f59e0b', '#fbbf24', '#10b981', '#059669'];
            
            text.textContent = labels[forca];
            text.style.color = colors[forca];
        }
        
        // ============================================================
        // GERAR SENHA NO MODAL DE RESET
        // ============================================================
        function gerarSenhaAleatoria() {
            const userId = document.getElementById('resetUserId2').value;
            if (!userId || userId <= 0) { alert('ID inválido'); return; }
            
            const formData = new FormData();
            formData.append('user_id', userId);
            formData.append('action', 'gerar_senha');
            
            fetch('ajax/resetar_senha_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('senhaGeradaValue').innerText = data.nova_senha;
                    document.getElementById('senhaGeradaDisplay').style.display = 'block';
                } else {
                    alert('Erro: ' + data.error);
                }
            })
            .catch(error => alert('Erro ao gerar senha: ' + error));
        }
        
        // ============================================================
        // COPIAR SENHA
        // ============================================================
        function copiarSenha() {
            const senha = document.getElementById('senhaGeradaValue').innerText;
            if (!senha) return;
            
            navigator.clipboard.writeText(senha).then(() => {
                const btn = document.querySelector('.btn-copy');
                btn.innerHTML = '<i class="fas fa-check"></i> Copiado!';
                btn.classList.add('copied');
                setTimeout(() => {
                    btn.innerHTML = '<i class="fas fa-copy"></i> Copiar Senha';
                    btn.classList.remove('copied');
                }, 2000);
            }).catch(() => {
                // Fallback
                const textarea = document.createElement('textarea');
                textarea.value = senha;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                alert('Senha copiada!');
            });
        }
        
        // ============================================================
        // CONFIRMAR EXCLUSÃO
        // ============================================================
        function confirmarExcluirUsuario(id, nome) {
            usuarioParaExcluir.id = id;
            usuarioParaExcluir.nome = nome;
            document.getElementById('excluirUsuarioNome').innerHTML = '<strong>' + nome + '</strong><br><span style="font-size: 12px;">ID: ' + id + '</span>';
            document.getElementById('modalConfirmarExcluir').classList.add('active');
        }
        
        document.getElementById('btnConfirmarExcluir')?.addEventListener('click', function() {
            if (usuarioParaExcluir.id) {
                document.getElementById('deleteUserId').value = usuarioParaExcluir.id;
                document.getElementById('deleteForm').submit();
            }
            closeModal('confirmarExcluir');
        });
        
        // ============================================================
        // MÁSCARA DE TELEFONE
        // ============================================================
        function aplicarMascaraTelefone(input) {
            let value = input.value.replace(/\D/g, '');
            if (value.length >= 11) {
                value = value.replace(/^(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
            } else if (value.length >= 10) {
                value = value.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
            }
            input.value = value;
        }
        
        document.querySelectorAll('.telefone-mask').forEach(input => {
            input.addEventListener('input', function() { aplicarMascaraTelefone(this); });
        });
        
        // ============================================================
        // VERIFICAR FORÇA DA SENHA AO DIGITAR
        // ============================================================
        document.getElementById('nova_senha')?.addEventListener('input', function() {
            verificarForcaSenha(this.value);
        });
        
        // ============================================================
        // ENVIO: NOVO USUÁRIO (COM VALIDAÇÃO DE SENHA)
        // ============================================================
        document.getElementById('formNovo')?.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const senha = document.getElementById('nova_senha').value;
            const confirmar = document.getElementById('nova_confirmar_senha').value;
            
            if (senha !== confirmar) {
                alert('❌ As senhas não coincidem!');
                document.getElementById('nova_confirmar_senha').focus();
                return;
            }
            
            if (senha.length < 6) {
                alert('❌ A senha deve ter no mínimo 6 caracteres!');
                document.getElementById('nova_senha').focus();
                return;
            }
            
            const formData = new FormData(this);
            const btn = this.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Criando...';
            btn.disabled = true;
            
            fetch(this.action, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) { 
                        alert('✅ ' + data.message); 
                        location.reload(); 
                    } else { 
                        alert('❌ Erro: ' + data.error); 
                    }
                })
                .catch(error => { alert('❌ Erro: ' + error); })
                .finally(() => { btn.innerHTML = originalText; btn.disabled = false; });
        });
        
        // ============================================================
        // ENVIO: EDITAR USUÁRIO
        // ============================================================
        document.getElementById('formEdit')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            const btn = this.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
            btn.disabled = true;
            
            fetch(this.action, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) { alert('✅ ' + data.message); location.reload(); }
                    else { alert('❌ Erro: ' + data.error); }
                })
                .catch(error => { alert('❌ Erro: ' + error); })
                .finally(() => { btn.innerHTML = originalText; btn.disabled = false; });
        });
        
        // ============================================================
        // ENVIO: REDEFINIR SENHA
        // ============================================================
        document.getElementById('formResetDefinir')?.addEventListener('submit', function(e) {
            e.preventDefault();
            const userId = document.getElementById('resetUserId2').value;
            const senha = document.getElementById('modal_nova_senha').value;
            const confirmar = document.getElementById('modal_confirmar_senha').value;
            
            if (!userId || userId <= 0) { alert('❌ ID inválido'); return; }
            if (senha.length < 6) { alert('❌ Senha deve ter no mínimo 6 caracteres!'); return; }
            if (senha !== confirmar) { alert('❌ As senhas não coincidem!'); return; }
            
            const formData = new FormData();
            formData.append('user_id', userId);
            formData.append('action', 'definir_senha');
            formData.append('nova_senha', senha);
            formData.append('confirmar_senha', confirmar);
            
            const btn = this.querySelector('button[type="submit"]');
            const originalText = btn.innerHTML;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
            btn.disabled = true;
            
            fetch('ajax/resetar_senha_ajax.php', { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) { alert('✅ ' + data.message); closeModal('reset'); }
                    else { alert('❌ Erro: ' + data.error); }
                })
                .catch(error => { alert('❌ Erro: ' + error); })
                .finally(() => { btn.innerHTML = originalText; btn.disabled = false; });
        });

        // ============================================================
        // VALIDAR CONFIRMAÇÃO DE SENHA EM TEMPO REAL
        // ============================================================
        document.getElementById('nova_confirmar_senha')?.addEventListener('input', function() {
            const senha = document.getElementById('nova_senha').value;
            const confirmar = this.value;
            const msg = document.getElementById('confirmarSenhaMsg');
            
            if (confirmar.length > 0 && senha !== confirmar) {
                msg.style.display = 'block';
                this.style.borderColor = '#ef4444';
            } else if (confirmar.length > 0 && senha === confirmar) {
                msg.style.display = 'none';
                this.style.borderColor = '#10b981';
            } else {
                msg.style.display = 'none';
                this.style.borderColor = '#e5e7eb';
            }
        });
        
        // ============================================================
        // FECHAR MODAL AO CLICAR FORA
        // ============================================================
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        };
        
        // Fechar com ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal.active').forEach(m => m.classList.remove('active'));
            }
        });
    </script>
</body>
</html>