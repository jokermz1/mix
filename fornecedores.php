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
        $razao_social = trim($_POST['razao_social']);
        $cnpj = preg_replace('/[^0-9]/', '', $_POST['cnpj']);
        $ie = trim($_POST['ie']);
        $email = trim($_POST['email']);
        $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone']);
        $celular = preg_replace('/[^0-9]/', '', $_POST['celular']);
        $contato_nome = trim($_POST['contato_nome']);
        $contato_cargo = trim($_POST['contato_cargo']);
        $cep = preg_replace('/[^0-9]/', '', $_POST['cep']);
        $endereco = trim($_POST['endereco']);
        $numero = trim($_POST['numero']);
        $complemento = trim($_POST['complemento']);
        $bairro = trim($_POST['bairro']);
        $cidade = trim($_POST['cidade']);
        $uf = trim($_POST['uf']);
        $categoria = trim($_POST['categoria']);
        $observacoes = trim($_POST['observacoes']);
        $status = $_POST['status'] ?? 'ativo';
        
        if (empty($nome)) {
            $error = "Nome do fornecedor é obrigatório!";
        } else {
            try {
                $stmt = $db->prepare("INSERT INTO fornecedores 
                    (nome, razao_social, cnpj, ie, email, telefone, celular, contato_nome, contato_cargo,
                     cep, endereco, numero, complemento, bairro, cidade, uf, categoria, observacoes, 
                     status, usuario_id, escritorio_id, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                $stmt->execute([
                    $nome, $razao_social, $cnpj, $ie, $email, $telefone, $celular, $contato_nome, $contato_cargo,
                    $cep, $endereco, $numero, $complemento, $bairro, $cidade, $uf, $categoria, $observacoes,
                    $status, $usuario_id, $escritorio_id
                ]);
                $message = "Fornecedor cadastrado com sucesso!";
                header('Location: fornecedores.php?msg=sucesso');
                exit;
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    $error = "Este CNPJ já está cadastrado!";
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
        $razao_social = trim($_POST['razao_social']);
        $cnpj = preg_replace('/[^0-9]/', '', $_POST['cnpj']);
        $ie = trim($_POST['ie']);
        $email = trim($_POST['email']);
        $telefone = preg_replace('/[^0-9]/', '', $_POST['telefone']);
        $celular = preg_replace('/[^0-9]/', '', $_POST['celular']);
        $contato_nome = trim($_POST['contato_nome']);
        $contato_cargo = trim($_POST['contato_cargo']);
        $cep = preg_replace('/[^0-9]/', '', $_POST['cep']);
        $endereco = trim($_POST['endereco']);
        $numero = trim($_POST['numero']);
        $complemento = trim($_POST['complemento']);
        $bairro = trim($_POST['bairro']);
        $cidade = trim($_POST['cidade']);
        $uf = trim($_POST['uf']);
        $categoria = trim($_POST['categoria']);
        $observacoes = trim($_POST['observacoes']);
        $status = $_POST['status'] ?? 'ativo';
        
        if (empty($nome)) {
            $error = "Nome do fornecedor é obrigatório!";
        } else {
            try {
                $stmt = $db->prepare("UPDATE fornecedores 
                    SET nome = ?, razao_social = ?, cnpj = ?, ie = ?, email = ?, telefone = ?, celular = ?,
                        contato_nome = ?, contato_cargo = ?, cep = ?, endereco = ?, numero = ?, complemento = ?,
                        bairro = ?, cidade = ?, uf = ?, categoria = ?, observacoes = ?, status = ?, updated_at = NOW() 
                    WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
                $stmt->execute([
                    $nome, $razao_social, $cnpj, $ie, $email, $telefone, $celular,
                    $contato_nome, $contato_cargo, $cep, $endereco, $numero, $complemento,
                    $bairro, $cidade, $uf, $categoria, $observacoes, $status, $id, $escritorio_id, $usuario_id
                ]);
                $message = "Fornecedor atualizado com sucesso!";
            } catch (PDOException $e) {
                $error = "Erro ao atualizar: " . $e->getMessage();
            }
        }
    }
    
    // DELETE
    if ($_POST['action'] === 'delete') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("DELETE FROM fornecedores WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Fornecedor removido com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao remover: " . $e->getMessage();
        }
    }
}

// Buscar dados para edição
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM fornecedores WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
    $stmt->execute([$edit_id, $escritorio_id, $usuario_id]);
    $edit_data = $stmt->fetch();
    if (!$edit_data) {
        $error = "Fornecedor não encontrado!";
    }
}

// Parâmetros de filtro e paginação
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 15;
$offset = ($page - 1) * $limit;
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$categoria_filter = $_GET['categoria'] ?? '';

// Construir query com filtros
$where_conditions = ["(escritorio_id = ? OR usuario_id = ?)"];
$params = [$escritorio_id, $usuario_id];

if (!empty($search)) {
    $where_conditions[] = "(nome LIKE ? OR razao_social LIKE ? OR cnpj LIKE ? OR email LIKE ? OR telefone LIKE ? OR contato_nome LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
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

if (!empty($categoria_filter)) {
    $where_conditions[] = "categoria = ?";
    $params[] = $categoria_filter;
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Buscar fornecedores com paginação
$sql = "SELECT * FROM fornecedores $where_clause ORDER BY nome ASC LIMIT ? OFFSET ?";
$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$stmt->execute($params);
$fornecedores = $stmt->fetchAll();

// Contar total para paginação
$count_sql = "SELECT COUNT(*) as total FROM fornecedores $where_clause";
$stmt = $db->prepare($count_sql);
$params_count = array_slice($params, 0, -2);
$stmt->execute($params_count);
$total_fornecedores = $stmt->fetch()['total'];
$total_pages = ceil($total_fornecedores / $limit);

// Buscar categorias únicas para filtro
$stmt = $db->prepare("SELECT DISTINCT categoria FROM fornecedores WHERE categoria IS NOT NULL AND categoria != '' ORDER BY categoria");
$stmt->execute();
$categorias_lista = $stmt->fetchAll(PDO::FETCH_COLUMN);

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function formatarCnpjCpf($valor) {
    $valor = preg_replace('/[^0-9]/', '', $valor);
    if (strlen($valor) == 11) {
        return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $valor);
    } elseif (strlen($valor) == 14) {
        return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $valor);
    }
    return $valor;
}

function getStatusBadge($status) {
    if ($status == 'ativo') {
        return '<span class="badge badge-success"><i class="fas fa-check-circle"></i> Ativo</span>';
    } else {
        return '<span class="badge badge-danger"><i class="fas fa-ban"></i> Inativo</span>';
    }
}

function getUfNome($uf) {
    $ufs = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia',
        'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás',
        'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais',
        'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco', 'PI' => 'Piauí',
        'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul',
        'RO' => 'Rondônia', 'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo',
        'SE' => 'Sergipe', 'TO' => 'Tocantins'
    ];
    return $ufs[$uf] ?? $uf;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fornecedores - AdvSystem</title>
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
            min-width: 800px;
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
            max-width: 800px;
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
                <i class="fas fa-truck"></i> 
                Fornecedores
                <span class="badge" style="background:#e0e7ff; color:#667eea;"><?= $total_fornecedores ?> total</span>
            </h1>
            <button class="btn-primary" onclick="openModal()">
                <i class="fas fa-plus"></i> Novo Fornecedor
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
                    <input type="text" name="search" placeholder="Nome, CNPJ, email ou contato" value="<?= e($search) ?>">
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">Todos</option>
                        <option value="ativo" <?= $status_filter === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                        <option value="inativo" <?= $status_filter === 'inativo' ? 'selected' : '' ?>>Inativo</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Categoria</label>
                    <select name="categoria">
                        <option value="">Todas</option>
                        <?php foreach ($categorias_lista as $cat): ?>
                            <option value="<?= e($cat) ?>" <?= $categoria_filter === $cat ? 'selected' : '' ?>>
                                <?= e($cat) ?>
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
                    <a href="fornecedores.php" class="btn-secondary" style="display: block; text-align: center;">
                        <i class="fas fa-undo"></i> Limpar
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Lista de Fornecedores -->
        <?php if (empty($fornecedores)): ?>
            <div class="empty-state">
                <i class="fas fa-truck"></i>
                <p>Nenhum fornecedor encontrado</p>
                <button class="btn-primary" style="margin-top: 15px;" onclick="openModal()">
                    <i class="fas fa-plus"></i> Cadastrar primeiro fornecedor
                </button>
            </div>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Fornecedor</th>
                            <th>CNPJ/CPF</th>
                            <th>Contato</th>
                            <th>Telefone</th>
                            <th>Categoria</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fornecedores as $f): ?>
                        <tr>
                            <td>
                                <strong><?= e($f['nome']) ?></strong>
                                <?php if (!empty($f['razao_social'])): ?>
                                    <br><small style="color: #6b7280;"><?= e($f['razao_social']) ?></small>
                                <?php endif; ?>
                                <br><small style="color: #667eea;">ID: <?= $f['id'] ?></small>
                            </td>
                            <td><?= !empty($f['cnpj']) ? formatarCnpjCpf($f['cnpj']) : '-' ?></td>
                            <td>
                                <?php if (!empty($f['contato_nome'])): ?>
                                    <strong><?= e($f['contato_nome']) ?></strong>
                                    <?php if (!empty($f['contato_cargo'])): ?>
                                        <br><small><?= e($f['contato_cargo']) ?></small>
                                    <?php endif; ?>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($f['telefone'])): ?>
                                    <i class="fas fa-phone"></i> <?= e($f['telefone']) ?><br>
                                <?php endif; ?>
                                <?php if (!empty($f['email'])): ?>
                                    <i class="fas fa-envelope"></i> <?= e($f['email']) ?>
                                <?php endif; ?>
                            </td>
                            <td><?= e($f['categoria'] ?? '-') ?></td>
                            <td><?= getStatusBadge($f['status']) ?></td>
                            <td>
                                <div class="action-buttons" style="display: flex; gap: 8px;">
                                    <a href="fornecedores.php?edit=<?= $f['id'] ?>" class="btn-warning" style="padding: 6px 12px; border-radius: 8px; text-decoration: none;">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Remover este fornecedor?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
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
                        <a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&categoria=<?= urlencode($categoria_filter) ?>">
                            <i class="fas fa-chevron-left"></i> Anterior
                        </a>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <?php if ($i == $page): ?>
                            <span class="active"><?= $i ?></span>
                        <?php else: ?>
                            <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&categoria=<?= urlencode($categoria_filter) ?>">
                                <?= $i ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&categoria=<?= urlencode($categoria_filter) ?>">
                            Próximo <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- Modal Novo/Editar Fornecedor -->
    <div id="fornecedorModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-<?= $edit_data ? 'edit' : 'truck' ?>"></i> 
                    <?= $edit_data ? 'Editar Fornecedor' : 'Novo Fornecedor' ?>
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
                            <label>Nome Fantasia *</label>
                            <input type="text" name="nome" required value="<?= $edit_data ? e($edit_data['nome']) : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Razão Social</label>
                            <input type="text" name="razao_social" value="<?= $edit_data ? e($edit_data['razao_social']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>CNPJ/CPF</label>
                            <input type="text" name="cnpj" id="cnpj" value="<?= $edit_data ? formatarCnpjCpf($edit_data['cnpj']) : '' ?>" placeholder="00.000.000/0000-00">
                        </div>
                        <div class="form-group">
                            <label>Inscrição Estadual</label>
                            <input type="text" name="ie" value="<?= $edit_data ? e($edit_data['ie']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" value="<?= $edit_data ? e($edit_data['email']) : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Telefone</label>
                            <input type="tel" name="telefone" id="telefone" value="<?= $edit_data ? e($edit_data['telefone']) : '' ?>" placeholder="(00) 0000-0000">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Celular</label>
                            <input type="tel" name="celular" id="celular" value="<?= $edit_data ? e($edit_data['celular']) : '' ?>" placeholder="(00) 00000-0000">
                        </div>
                        <div class="form-group">
                            <label>Categoria</label>
                            <select name="categoria">
                                <option value="">Selecione...</option>
                                <option value="Tecnologia" <?= $edit_data && $edit_data['categoria'] == 'Tecnologia' ? 'selected' : '' ?>>Tecnologia</option>
                                <option value="Material de Escritório" <?= $edit_data && $edit_data['categoria'] == 'Material de Escritório' ? 'selected' : '' ?>>Material de Escritório</option>
                                <option value="Serviços Jurídicos" <?= $edit_data && $edit_data['categoria'] == 'Serviços Jurídicos' ? 'selected' : '' ?>>Serviços Jurídicos</option>
                                <option value="Marketing" <?= $edit_data && $edit_data['categoria'] == 'Marketing' ? 'selected' : '' ?>>Marketing</option>
                                <option value="Limpeza" <?= $edit_data && $edit_data['categoria'] == 'Limpeza' ? 'selected' : '' ?>>Limpeza</option>
                                <option value="Alimentação" <?= $edit_data && $edit_data['categoria'] == 'Alimentação' ? 'selected' : '' ?>>Alimentação</option>
                                <option value="Transporte" <?= $edit_data && $edit_data['categoria'] == 'Transporte' ? 'selected' : '' ?>>Transporte</option>
                                <option value="Outros" <?= $edit_data && $edit_data['categoria'] == 'Outros' ? 'selected' : '' ?>>Outros</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome do Contato</label>
                            <input type="text" name="contato_nome" value="<?= $edit_data ? e($edit_data['contato_nome']) : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Cargo do Contato</label>
                            <input type="text" name="contato_cargo" value="<?= $edit_data ? e($edit_data['contato_cargo']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>CEP</label>
                            <input type="text" name="cep" id="cep" value="<?= $edit_data ? e($edit_data['cep']) : '' ?>" placeholder="00000-000">
                        </div>
                        <div class="form-group">
                            <label>Endereço</label>
                            <input type="text" name="endereco" value="<?= $edit_data ? e($edit_data['endereco']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Número</label>
                            <input type="text" name="numero" value="<?= $edit_data ? e($edit_data['numero']) : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Complemento</label>
                            <input type="text" name="complemento" value="<?= $edit_data ? e($edit_data['complemento']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Bairro</label>
                            <input type="text" name="bairro" value="<?= $edit_data ? e($edit_data['bairro']) : '' ?>">
                        </div>
                        <div class="form-group">
                            <label>Cidade</label>
                            <input type="text" name="cidade" value="<?= $edit_data ? e($edit_data['cidade']) : '' ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>UF</label>
                            <select name="uf">
                                <option value="">Selecione</option>
                                <?php foreach(['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
                                    <option value="<?= $uf ?>" <?= $edit_data && $edit_data['uf'] == $uf ? 'selected' : '' ?>><?= $uf ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="ativo" <?= $edit_data && $edit_data['status'] == 'ativo' ? 'selected' : '' ?>>Ativo</option>
                                <option value="inativo" <?= $edit_data && $edit_data['status'] == 'inativo' ? 'selected' : '' ?>>Inativo</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Observações</label>
                        <textarea name="observacoes" rows="3" placeholder="Observações sobre o fornecedor..."><?= $edit_data ? e($edit_data['observacoes']) : '' ?></textarea>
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
            document.getElementById('fornecedorModal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('fornecedorModal').classList.remove('active');
            if (window.location.href.includes('?edit=')) {
                window.location.href = 'fornecedores.php';
            }
        }
        
        document.getElementById('fornecedorModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('fornecedorModal');
                if (modal && modal.classList.contains('active')) closeModal();
            }
        });
        
        <?php if ($edit_data): ?>
            openModal();
        <?php endif; ?>
        
        // Máscaras e formatações
        document.getElementById('cnpj')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length <= 11) {
                e.target.value = value.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
            } else {
                e.target.value = value.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
            }
        });
        
        document.getElementById('telefone')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length <= 10) {
                e.target.value = value.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3');
            } else {
                e.target.value = value.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
            }
        });
        
        document.getElementById('celular')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            e.target.value = value.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3');
        });
        
        document.getElementById('cep')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            e.target.value = value.replace(/(\d{5})(\d{3})/, '$1-$2');
        });
    </script>
</body>
</html>