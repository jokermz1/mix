<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
$escritorio_id = $_SESSION['escritorio_id'] ?? null;

$message = '';
$error = '';
$edit_data = null;

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // CREATE
    if ($_POST['action'] === 'create') {
        $nome = trim($_POST['nome']);
        $email = trim($_POST['email']);
        $telefone = trim($_POST['telefone']);
        $cargo = trim($_POST['cargo']);
        $oab = trim($_POST['oab']);
        $especialidade = trim($_POST['especialidade']);
        $data_nascimento = $_POST['data_nascimento'] ?? null;
        $data_admissao = $_POST['data_admissao'] ?? date('Y-m-d');
        $status = $_POST['status'] ?? 'ativo';
        
        // Validações
        if (empty($nome)) {
            $error = "Nome é obrigatório!";
        } elseif (empty($email)) {
            $error = "Email é obrigatório!";
        } else {
            try {
                $stmt = $db->prepare("INSERT INTO profissionais 
                    (nome, email, telefone, cargo, oab, especialidade, data_nascimento, data_admissao, status, usuario_id, escritorio_id, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([
                    $nome, $email, $telefone, $cargo, $oab, $especialidade, $data_nascimento, $data_admissao, $status, $usuario_id, $escritorio_id
                ]);
                $message = "Profissional cadastrado com sucesso!";
                header('Location: profissionais.php?msg=sucesso#close');
                exit;
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    $error = "Este email já está cadastrado!";
                } else {
                    $error = "Erro ao cadastrar: " . $e->getMessage();
                }
            }
        }
    }
    
    // UPDATE
    if ($_POST['action'] === 'edit') {
        $id = (int) $_POST['id'];
        $nome = trim($_POST['nome']);
        $email = trim($_POST['email']);
        $telefone = trim($_POST['telefone']);
        $cargo = trim($_POST['cargo']);
        $oab = trim($_POST['oab']);
        $especialidade = trim($_POST['especialidade']);
        $data_nascimento = $_POST['data_nascimento'] ?? null;
        $data_admissao = $_POST['data_admissao'] ?? null;
        $status = $_POST['status'] ?? 'ativo';
        
        if (empty($nome)) {
            $error = "Nome é obrigatório!";
        } elseif (empty($email)) {
            $error = "Email é obrigatório!";
        } else {
            try {
                $stmt = $db->prepare("UPDATE profissionais 
                    SET nome = ?, email = ?, telefone = ?, cargo = ?, oab = ?, especialidade = ?, 
                        data_nascimento = ?, data_admissao = ?, status = ?, updated_at = NOW() 
                    WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
                $stmt->execute([$nome, $email, $telefone, $cargo, $oab, $especialidade, $data_nascimento, $data_admissao, $status, $id, $escritorio_id, $usuario_id]);
                $message = "Profissional atualizado com sucesso!";
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    $error = "Este email já está em uso por outro profissional!";
                } else {
                    $error = "Erro ao atualizar: " . $e->getMessage();
                }
            }
        }
    }
    
    // DELETE (soft delete)
    if ($_POST['action'] === 'delete') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("DELETE FROM profissionais WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Profissional removido com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao remover: " . $e->getMessage();
        }
    }
}

// Buscar dados para edição
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM profissionais WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
    $stmt->execute([$edit_id, $escritorio_id, $usuario_id]);
    $edit_data = $stmt->fetch();
    if (!$edit_data) {
        $error = "Profissional não encontrado!";
    }
}

// Parâmetros de filtro e paginação
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 15;
$offset = ($page - 1) * $limit;
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$cargo_filter = $_GET['cargo'] ?? '';

// Construir query com filtros
$where_conditions = ["(escritorio_id = ? OR usuario_id = ?)"];
$params = [$escritorio_id, $usuario_id];

if (!empty($search)) {
    $where_conditions[] = "(nome LIKE ? OR email LIKE ? OR telefone LIKE ? OR cargo LIKE ? OR oab LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($status_filter)) {
    $where_conditions[] = "status = ?";
    $params[] = $status_filter;
}

if (!empty($cargo_filter)) {
    $where_conditions[] = "cargo = ?";
    $params[] = $cargo_filter;
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Buscar profissionais com paginação
$sql = "SELECT * FROM profissionais $where_clause ORDER BY nome ASC LIMIT ? OFFSET ?";
$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$stmt->execute($params);
$profissionais = $stmt->fetchAll();

// Contar total para paginação
$count_sql = "SELECT COUNT(*) as total FROM profissionais $where_clause";
$stmt = $db->prepare($count_sql);
$params_count = array_slice($params, 0, -2);
$stmt->execute($params_count);
$total_profissionais = $stmt->fetch()['total'];
$total_pages = ceil($total_profissionais / $limit);

// Buscar cargos únicos para filtro
$stmt = $db->prepare("SELECT DISTINCT cargo FROM profissionais WHERE (escritorio_id = ? OR usuario_id = ?) AND cargo IS NOT NULL AND cargo != '' ORDER BY cargo");
$stmt->execute([$escritorio_id, $usuario_id]);
$cargos_lista = $stmt->fetchAll(PDO::FETCH_COLUMN);

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function getStatusBadge($status) {
    $badges = [
        'ativo' => ['class' => 'badge-success', 'text' => 'Ativo'],
        'inativo' => ['class' => 'badge-danger', 'text' => 'Inativo'],
        'ferias' => ['class' => 'badge-warning', 'text' => 'Férias']
    ];
    $badge = $badges[$status] ?? $badges['ativo'];
    return "<span class='badge {$badge['class']}'>{$badge['text']}</span>";
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profissionais - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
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
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
            text-decoration: none;
        }
        
        .btn-secondary:hover {
            background: #d1d5db;
        }
        
        .btn-warning {
            background: #f59e0b;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .btn-warning:hover {
            background: #d97706;
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .btn-danger:hover {
            background: #dc2626;
        }
        
        .card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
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
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 0.9rem;
            font-family: inherit;
            transition: all 0.2s;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }
        
        .form-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
        }
        
        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
            align-items: flex-end;
        }
        
        .filter-group {
            flex: 1;
            min-width: 150px;
        }
        
        .filter-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 5px;
            color: #6b7280;
        }
        
        .filter-group input, .filter-group select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
        }
        
        .table-container {
            background: white;
            border-radius: 20px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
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
            font-size: 11px;
            font-weight: 600;
        }
        
        .badge-success {
            background: #d1fae5;
            color: #059669;
        }
        
        .badge-danger {
            background: #fee2e2;
            color: #dc2626;
        }
        
        .badge-warning {
            background: #fef3c7;
            color: #d97706;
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
            border-radius: 24px;
            width: 100%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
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
        
        .modal-header h3 {
            margin: 0;
        }
        
        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }
        
        .modal-body {
            padding: 24px;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 20px;
        }
        
        .empty-state i {
            font-size: 48px;
            color: #d1d5db;
            margin-bottom: 20px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 30px;
        }
        
        .pagination a, .pagination span {
            padding: 8px 12px;
            border-radius: 8px;
            text-decoration: none;
            color: #374151;
            background: white;
            border: 1px solid #e5e7eb;
        }
        
        .pagination .active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
            .filters {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-users"></i> 
                Profissionais
                <span class="badge" style="background:#e0e7ff; color:#667eea;"><?= $total_profissionais ?> total</span>
            </h1>
            <button class="btn-primary" onclick="openModal()">
                <i class="fas fa-plus"></i> Novo Profissional
            </button>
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
        
        <!-- Filtros -->
        <div class="card">
            <h2 style="margin-bottom: 15px;"><i class="fas fa-filter"></i> Filtros</h2>
            <form method="GET" class="filters">
                <div class="filter-group">
                    <label>Buscar</label>
                    <input type="text" name="search" placeholder="Nome, email, cargo ou OAB" value="<?= e($search) ?>">
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">Todos</option>
                        <option value="ativo" <?= $status_filter === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                        <option value="inativo" <?= $status_filter === 'inativo' ? 'selected' : '' ?>>Inativo</option>
                        <option value="ferias" <?= $status_filter === 'ferias' ? 'selected' : '' ?>>Férias</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Cargo</label>
                    <select name="cargo">
                        <option value="">Todos</option>
                        <?php foreach ($cargos_lista as $cargo): ?>
                            <option value="<?= e($cargo) ?>" <?= $cargo_filter === $cargo ? 'selected' : '' ?>>
                                <?= e($cargo) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn-secondary" style="width: 100%;">
                        <i class="fas fa-search"></i> Filtrar
                    </button>
                </div>
                <div class="filter-group">
                    <label>&nbsp;</label>
                    <a href="profissionais.php" class="btn-secondary" style="display: block; text-align: center;">
                        <i class="fas fa-undo"></i> Limpar
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Lista de Profissionais -->
        <?php if (empty($profissionais)): ?>
            <div class="empty-state">
                <i class="fas fa-users"></i>
                <p>Nenhum profissional encontrado</p>
                <button class="btn-primary" style="margin-top: 15px;" onclick="openModal()">
                    <i class="fas fa-plus"></i> Cadastrar primeiro profissional
                </button>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Cargo/OAB</th>
                            <th>Email/Telefone</th>
                            <th>Admissão</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($profissionais as $p): ?>
                        <tr>
                            <td>
                                <strong><?= e($p['nome']) ?></strong>
                                <br>
                                <small style="color: #6b7280;">ID: <?= $p['id'] ?></small>
                            </td>
                            <td>
                                <?= e($p['cargo']) ?>
                                <?php if (!empty($p['oab'])): ?>
                                    <br>
                                    <small style="color: #667eea;">OAB: <?= e($p['oab']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($p['email']) ?>
                                <?php if (!empty($p['telefone'])): ?>
                                    <br>
                                    <small><?= e($p['telefone']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= $p['data_admissao'] ? date('d/m/Y', strtotime($p['data_admissao'])) : '-' ?></td>
                            <td><?= getStatusBadge($p['status']) ?></td>
                            <td>
                                <div class="action-buttons" style="display: flex; gap: 8px;">
                                    <a href="profissionais.php?edit=<?= $p['id'] ?>" class="btn-warning" style="padding: 6px 12px; border-radius: 8px; text-decoration: none;">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Remover este profissional?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                        <button type="submit" class="btn-danger" style="padding: 6px 12px; border-radius: 8px;">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Paginação -->
            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&cargo=<?= urlencode($cargo_filter) ?>">
                            <i class="fas fa-chevron-left"></i> Anterior
                        </a>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <?php if ($i == $page): ?>
                            <span class="active"><?= $i ?></span>
                        <?php else: ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&cargo=<?= urlencode($cargo_filter) ?>">
                                <?= $i ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&cargo=<?= urlencode($cargo_filter) ?>">
                            Próximo <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- Modal Novo/Editar Profissional -->
    <div id="profissionalModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-<?= $edit_data ? 'edit' : 'user-plus' ?>"></i> 
                    <?= $edit_data ? 'Editar Profissional' : 'Novo Profissional' ?>
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $edit_data ? 'edit' : 'create' ?>">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="id" value="<?= $edit_data['id'] ?>">
                    <?php endif; ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome Completo *</label>
                            <input type="text" name="nome" required value="<?= $edit_data ? e($edit_data['nome']) : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Email *</label>
                            <input type="email" name="email" required value="<?= $edit_data ? e($edit_data['email']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Telefone</label>
                            <input type="tel" name="telefone" value="<?= $edit_data ? e($edit_data['telefone']) : '' ?>" placeholder="(00) 00000-0000">
                        </div>
                        <div class="form-group">
                            <label>Cargo</label>
                            <input type="text" name="cargo" value="<?= $edit_data ? e($edit_data['cargo']) : '' ?>" placeholder="Ex: Advogado, Auxiliar, Estagiário">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>OAB (Número)</label>
                            <input type="text" name="oab" value="<?= $edit_data ? e($edit_data['oab']) : '' ?>" placeholder="Ex: SP123456">
                        </div>
                        <div class="form-group">
                            <label>Especialidade</label>
                            <input type="text" name="especialidade" value="<?= $edit_data ? e($edit_data['especialidade']) : '' ?>" placeholder="Ex: Direito Civil, Trabalhista">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data de Nascimento</label>
                            <input type="date" name="data_nascimento" value="<?= $edit_data ? $edit_data['data_nascimento'] : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Data de Admissão</label>
                            <input type="date" name="data_admissao" value="<?= $edit_data ? $edit_data['data_admissao'] : date('Y-m-d') ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="ativo" <?= $edit_data && $edit_data['status'] == 'ativo' ? 'selected' : '' ?>>Ativo</option>
                            <option value="inativo" <?= $edit_data && $edit_data['status'] == 'inativo' ? 'selected' : '' ?>>Inativo</option>
                            <option value="ferias" <?= $edit_data && $edit_data['status'] == 'ferias' ? 'selected' : '' ?>>Férias</option>
                        </select>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal()">Cancelar</button>
                        <button type="submit" class="btn-primary">
                            <?= $edit_data ? 'Atualizar' : 'Cadastrar' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        function openModal() {
            document.getElementById('profissionalModal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('profissionalModal').classList.remove('active');
            if (window.location.href.includes('?edit=')) {
                window.location.href = 'profissionais.php';
            }
        }
        
        document.getElementById('profissionalModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('profissionalModal');
                if (modal && modal.classList.contains('active')) closeModal();
            }
        });
        
        <?php if ($edit_data): ?>
            openModal();
        <?php endif; ?>
    </script>
</body>
</html>