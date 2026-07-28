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

// Buscar clientes
try {
    $stmt = $db->prepare("
        SELECT id, nome FROM clientes 
        WHERE escritorio_id = ? OR usuario_id = ?
        ORDER BY nome ASC
    ");
    $stmt->execute([$escritorio_id, $usuario_id]);
    $clientes = $stmt->fetchAll();
    
    if (empty($clientes)) {
        $stmt = $db->query("SELECT id, nome FROM clientes ORDER BY nome ASC");
        $clientes = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $stmt = $db->query("SELECT id, nome FROM clientes ORDER BY nome ASC");
    $clientes = $stmt->fetchAll();
}

// Função para gerar número de recibo
function gerarNumeroRecibo($db, $escritorio_id, $usuario_id) {
    $ano = date('Y');
    $max_seq = 0;
    
    if ($escritorio_id) {
        try {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(numero, '/', -1) AS UNSIGNED)) as max_seq 
                                  FROM recibos 
                                  WHERE escritorio_id = ? 
                                  AND YEAR(created_at) = ?");
            $stmt->execute([$escritorio_id, $ano]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $max_seq = (int)($result['max_seq'] ?? 0);
        } catch (PDOException $e) {
            $max_seq = 0;
        }
    }
    
    if ($max_seq === 0) {
        try {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(numero, '/', -1) AS UNSIGNED)) as max_seq 
                                  FROM recibos 
                                  WHERE usuario_id = ? 
                                  AND YEAR(created_at) = ?");
            $stmt->execute([$usuario_id, $ano]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $max_seq = (int)($result['max_seq'] ?? 0);
        } catch (PDOException $e) {
            $max_seq = 0;
        }
    }
    
    $sequencial = $max_seq + 1;
    $numero_tentativa = "R$ano/" . str_pad((string)$sequencial, 4, '0', STR_PAD_LEFT);
    
    $stmt_check = $db->prepare("SELECT COUNT(*) FROM recibos WHERE numero = ?");
    $stmt_check->execute([$numero_tentativa]);
    if ($stmt_check->fetchColumn() > 0) {
        while (true) {
            $sequencial++;
            $numero_tentativa = "R$ano/" . str_pad((string)$sequencial, 4, '0', STR_PAD_LEFT);
            $stmt_check = $db->prepare("SELECT COUNT(*) FROM recibos WHERE numero = ?");
            $stmt_check->execute([$numero_tentativa]);
            if ($stmt_check->fetchColumn() == 0) {
                break;
            }
        }
    }
    
    return $numero_tentativa;
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    if ($_POST['action'] === 'create') {
        $cliente_id = !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null;
        $valor = (float) str_replace(',', '.', str_replace('.', '', $_POST['valor']));
        $descricao = trim($_POST['descricao']);
        $data_emissao = $_POST['data_emissao'] ?? date('Y-m-d');
        $numero_recibo = gerarNumeroRecibo($db, $escritorio_id, $usuario_id);
        
        if (empty($cliente_id)) {
            $error = "Selecione um cliente!";
        } elseif ($valor <= 0) {
            $error = "O valor deve ser maior que zero!";
        } elseif (empty($descricao)) {
            $error = "A descrição é obrigatória!";
        } else {
            try {
                $stmt = $db->prepare("INSERT INTO recibos 
                    (numero, cliente_id, valor, descricao, data_emissao, usuario_id, escritorio_id, status, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'emitido', NOW())");
                $stmt->execute([
                    $numero_recibo,
                    $cliente_id,
                    $valor,
                    $descricao,
                    $data_emissao,
                    $usuario_id,
                    $escritorio_id
                ]);
                $message = "Recibo emitido com sucesso! Número: " . $numero_recibo;
                // Limpar o POST para evitar reenvio
                header('Location: recibos.php?msg=sucesso');
                exit;
            } catch (PDOException $e) {
                $error = "Erro ao emitir recibo: " . $e->getMessage();
            }
        }
    }
    
    if ($_POST['action'] === 'edit') {
        $id = (int) $_POST['id'];
        $cliente_id = !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null;
        $valor = (float) str_replace(',', '.', str_replace('.', '', $_POST['valor']));
        $descricao = trim($_POST['descricao']);
        $data_emissao = $_POST['data_emissao'];
        
        if ($valor <= 0) {
            $error = "O valor deve ser maior que zero!";
        } elseif (empty($descricao)) {
            $error = "A descrição é obrigatória!";
        } else {
            try {
                $stmt = $db->prepare("UPDATE recibos 
                    SET cliente_id = ?, valor = ?, descricao = ?, data_emissao = ?, updated_at = NOW() 
                    WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status != 'deleted'");
                $stmt->execute([$cliente_id, $valor, $descricao, $data_emissao, $id, $escritorio_id, $usuario_id]);
                $message = "Recibo atualizado com sucesso!";
            } catch (PDOException $e) {
                $error = "Erro ao atualizar recibo: " . $e->getMessage();
            }
        }
    }
    
    if ($_POST['action'] === 'delete') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("UPDATE recibos SET status = 'deleted', deleted_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Recibo removido com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao remover recibo: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'cancelar') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("UPDATE recibos SET status = 'cancelado', updated_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'emitido'");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Recibo cancelado com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao cancelar recibo: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'reativar') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("UPDATE recibos SET status = 'emitido', updated_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'cancelado'");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Recibo reativado com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao reativar recibo: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'delete_permanent') {
        $id = (int) $_POST['id'];
        if ($nivel_acesso === 'admin') {
            try {
                $stmt = $db->prepare("DELETE FROM recibos WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'deleted'");
                $stmt->execute([$id, $escritorio_id, $usuario_id]);
                $message = "Recibo removido permanentemente!";
            } catch (PDOException $e) {
                $error = "Erro ao remover permanentemente: " . $e->getMessage();
            }
        } else {
            $error = "Apenas administradores podem remover permanentemente!";
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'sucesso') {
    $message = "Recibo emitido com sucesso!";
}

// Buscar dados para edição
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM recibos WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status != 'deleted'");
    $stmt->execute([$edit_id, $escritorio_id, $usuario_id]);
    $edit_data = $stmt->fetch();
    if (!$edit_data) {
        $error = "Recibo não encontrado!";
    }
}

// Parâmetros de filtro e paginação
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 15;
$offset = ($page - 1) * $limit;
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$cliente_filter = isset($_GET['cliente']) ? (int) $_GET['cliente'] : 0;
$data_inicio = $_GET['data_inicio'] ?? '';
$data_fim = $_GET['data_fim'] ?? '';

// Construir query com filtros - CORRIGIDO para incluir recibos sem escritorio_id
if ($escritorio_id) {
    $where_conditions = ["(r.escritorio_id = ? OR r.usuario_id = ?)", "r.status != 'deleted'"];
    $params = [$escritorio_id, $usuario_id];
} else {
    $where_conditions = ["r.usuario_id = ?", "r.status != 'deleted'"];
    $params = [$usuario_id];
}

if (!empty($search)) {
    $where_conditions[] = "(r.numero LIKE ? OR c.nome LIKE ? OR r.descricao LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($status_filter) && $status_filter !== 'todos') {
    $where_conditions[] = "r.status = ?";
    $params[] = $status_filter;
}

if ($cliente_filter > 0) {
    $where_conditions[] = "r.cliente_id = ?";
    $params[] = $cliente_filter;
}

if (!empty($data_inicio)) {
    $where_conditions[] = "DATE(r.data_emissao) >= ?";
    $params[] = $data_inicio;
}

if (!empty($data_fim)) {
    $where_conditions[] = "DATE(r.data_emissao) <= ?";
    $params[] = $data_fim;
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Buscar recibos com paginação
$sql = "SELECT r.*, c.nome as cliente_nome, u.nome as usuario_nome 
    FROM recibos r 
    LEFT JOIN clientes c ON r.cliente_id = c.id 
    LEFT JOIN usuarios u ON r.usuario_id = u.id 
    $where_clause 
    ORDER BY r.created_at DESC 
    LIMIT ? OFFSET ?";
$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$stmt->execute($params);
$recibos = $stmt->fetchAll();

// Contar total para paginação
$count_sql = "SELECT COUNT(*) as total 
    FROM recibos r 
    LEFT JOIN clientes c ON r.cliente_id = c.id 
    $where_clause";
$stmt = $db->prepare($count_sql);
$params_count = array_slice($params, 0, -2);
$stmt->execute($params_count);
$total_recibos = $stmt->fetch()['total'];
$total_pages = ceil($total_recibos / $limit);

// Calcular total recebido
$total_sql = "SELECT SUM(r.valor) as total 
    FROM recibos r 
    LEFT JOIN clientes c ON r.cliente_id = c.id 
    $where_clause AND r.status = 'emitido'";
$stmt = $db->prepare($total_sql);
$stmt->execute($params_count);
$total_recebido = $stmt->fetch()['total'] ?? 0;

// Buscar recibos deletados
$deleted_recibos = [];
if ($nivel_acesso === 'admin') {
    if ($escritorio_id) {
        $stmt = $db->prepare("SELECT r.*, c.nome as cliente_nome 
            FROM recibos r 
            LEFT JOIN clientes c ON r.cliente_id = c.id 
            WHERE (r.escritorio_id = ? OR r.usuario_id = ?) AND r.status = 'deleted' 
            ORDER BY r.deleted_at DESC");
        $stmt->execute([$escritorio_id, $usuario_id]);
    } else {
        $stmt = $db->prepare("SELECT r.*, c.nome as cliente_nome 
            FROM recibos r 
            LEFT JOIN clientes c ON r.cliente_id = c.id 
            WHERE r.usuario_id = ? AND r.status = 'deleted' 
            ORDER BY r.deleted_at DESC");
        $stmt->execute([$usuario_id]);
    }
    $deleted_recibos = $stmt->fetchAll();
}

function formatarMoeda($valor) {
    // Se for string, converte para float (remove R$, pontos e troca vírgula por ponto)
    if (is_string($valor)) {
        $valor = str_replace(['R$', ' ', '.', ','], ['', '', '', '.'], $valor);
        $valor = (float) $valor;
    }
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibos - AdvSystem</title>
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
        
        .btn-success {
            background: #10b981;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 12px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-success:hover {
            background: #059669;
        }
        
        .btn-info {
            background: #3b82f6;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 12px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .btn-info:hover {
            background: #2563eb;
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
            grid-template-columns: 1fr 1fr;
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
            font-size: 12px;
            font-weight: 600;
        }
        
        .badge-emitido {
            background: #d1fae5;
            color: #059669;
        }
        
        .badge-cancelado {
            background: #fee2e2;
            color: #dc2626;
        }
        
        .badge-deleted {
            background: #f3f4f6;
            color: #6b7280;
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
            max-width: 500px;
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
        
        .total-recebido {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            border-radius: 16px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .total-recebido span {
            font-size: 1rem;
            opacity: 0.9;
        }
        
        .total-recebido strong {
            font-size: 1.8rem;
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
        
        .pagination a:hover {
            background: #f3f4f6;
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
        }
        
        .tab {
            padding: 10px 20px;
            cursor: pointer;
            border: none;
            background: none;
            font-weight: 600;
            color: #6b7280;
            transition: all 0.2s;
        }
        
        .tab.active {
            color: #667eea;
            border-bottom: 2px solid #667eea;
            margin-bottom: -2px;
        }
        
        .input-money {
            text-align: right;
            font-family: monospace;
            font-size: 1rem;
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
                <i class="fas fa-receipt"></i> 
                Recibos
                <span class="badge" style="background:#e0e7ff; color:#667eea;"><?= $total_recibos ?> total</span>
            </h1>
            <button class="btn-primary" onclick="openModal()">
                <i class="fas fa-plus"></i> Novo Recibo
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
        
        <!-- Total Recebido -->
        <div class="total-recebido">
            <span><i class="fas fa-chart-line"></i> Total recebido (recibos ativos)</span>
            <strong><?= formatarMoeda($total_recebido) ?></strong>
        </div>
        
        <!-- Filtros -->
        <div class="card">
            <h2 style="margin-bottom: 15px;"><i class="fas fa-filter"></i> Filtros</h2>
            <form method="GET" class="filters">
                <div class="filter-group">
                    <label>Buscar</label>
                    <input type="text" name="search" placeholder="Nº, cliente ou descrição" value="<?= e($search) ?>">
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">Todos</option>
                        <option value="emitido" <?= $status_filter === 'emitido' ? 'selected' : '' ?>>Emitido</option>
                        <option value="cancelado" <?= $status_filter === 'cancelado' ? 'selected' : '' ?>>Cancelado</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Cliente</label>
                    <select name="cliente">
                        <option value="0">Todos</option>
                        <?php foreach ($clientes as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= $cliente_filter === $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Data Início</label>
                    <input type="date" name="data_inicio" value="<?= e($data_inicio) ?>">
                </div>
                <div class="filter-group">
                    <label>Data Fim</label>
                    <input type="date" name="data_fim" value="<?= e($data_fim) ?>">
                </div>
                <div class="filter-group">
                    <label>&nbsp;</label>
                    <button type="submit" class="btn-secondary" style="width: 100%;">
                        <i class="fas fa-search"></i> Filtrar
                    </button>
                </div>
                <div class="filter-group">
                    <label>&nbsp;</label>
                    <a href="recibos.php" class="btn-secondary" style="display: block; text-align: center;">
                        <i class="fas fa-undo"></i> Limpar
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" onclick="showTab('ativos')">Recibos Ativos</button>
            <?php if ($nivel_acesso === 'admin' && !empty($deleted_recibos)): ?>
                <button class="tab" onclick="showTab('lixeira')">
                    Lixeira <span style="background:#ef4444; color:white; padding:2px 8px; border-radius:12px; margin-left:5px;"><?= count($deleted_recibos) ?></span>
                </button>
            <?php endif; ?>
        </div>
        
        <!-- Tab de Recibos Ativos -->
        <div id="tab-ativos" class="tab-content">
            <?php if (empty($recibos)): ?>
                <div class="empty-state">
                    <i class="fas fa-receipt"></i>
                    <p>Nenhum recibo encontrado</p>
                    <button class="btn-primary" style="margin-top: 15px;" onclick="openModal()">
                        <i class="fas fa-plus"></i> Emitir primeiro recibo
                    </button>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Nº Recibo</th>
                                <th>Cliente</th>
                                <th>Valor</th>
                                <th>Descrição</th>
                                <th>Data Emissão</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recibos as $r): ?>
                            <tr>
                                <td>
                                    <strong><?= e($r['numero']) ?></strong>
                                    <br>
                                    <small style="color: #6b7280;">ID: <?= $r['id'] ?></small>
                                </td>
                                <td><?= e($r['cliente_nome']) ?></td>
                                <td><strong><?= formatarMoeda($r['valor']) ?></strong></td>
                                <td><?= e(mb_strlen($r['descricao']) > 40 ? mb_substr($r['descricao'], 0, 40) . '...' : $r['descricao']) ?></td>
                                <td><?= date('d/m/Y', strtotime($r['data_emissao'])) ?></td>
                                <td>
                                    <span class="badge badge-<?= $r['status'] ?>">
                                        <i class="fas fa-<?= $r['status'] === 'emitido' ? 'check-circle' : 'times-circle' ?>"></i>
                                        <?= $r['status'] === 'emitido' ? 'Emitido' : 'Cancelado' ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="visualizar_recibo.php?id=<?= $r['id'] ?>" class="btn-info" target="_blank">
                                            <i class="fas fa-eye"></i> Ver
                                        </a>
                                        <a href="recibos.php?edit=<?= $r['id'] ?>" class="btn-warning">
                                            <i class="fas fa-edit"></i> Editar
                                        </a>
                                        <?php if ($r['status'] !== 'cancelado'): ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Cancelar este recibo?')">
                                                <input type="hidden" name="action" value="cancelar">
                                                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                                <button type="submit" class="btn-danger">
                                                    <i class="fas fa-ban"></i> Cancelar
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Reativar este recibo?')">
                                                <input type="hidden" name="action" value="reativar">
                                                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                                <button type="submit" class="btn-success">
                                                    <i class="fas fa-undo"></i> Reativar
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Mover este recibo para a lixeira?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                            <button type="submit" class="btn-danger">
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
                            <a href="?page=<?= $page-1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&cliente=<?= $cliente_filter ?>&data_inicio=<?= urlencode($data_inicio) ?>&data_fim=<?= urlencode($data_fim) ?>">
                                <i class="fas fa-chevron-left"></i> Anterior
                            </a>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <?php if ($i == $page): ?>
                                <span class="active"><?= $i ?></span>
                            <?php else: ?>
                                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&cliente=<?= $cliente_filter ?>&data_inicio=<?= urlencode($data_inicio) ?>&data_fim=<?= urlencode($data_fim) ?>">
                                    <?= $i ?>
                                </a>
                            <?php endif; ?>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?= $page+1 ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&cliente=<?= $cliente_filter ?>&data_inicio=<?= urlencode($data_inicio) ?>&data_fim=<?= urlencode($data_fim) ?>">
                                Próximo <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        
        <!-- Tab de Lixeira (Soft Delete) -->
        <?php if ($nivel_acesso === 'admin' && !empty($deleted_recibos)): ?>
            <div id="tab-lixeira" class="tab-content" style="display: none;">
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Nº Recibo</th>
                                <th>Cliente</th>
                                <th>Valor</th>
                                <th>Data Remoção</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deleted_recibos as $r): ?>
                            <tr>
                                <td>
                                    <strong><?= e($r['numero']) ?></strong>
                                    <br>
                                    <small style="color: #6b7280;">ID: <?= $r['id'] ?></small>
                                </td>
                                <td><?= e($r['cliente_nome']) ?></td>
                                <td><?= formatarMoeda($r['valor']) ?></td>
                                <td><?= date('d/m/Y H:i', strtotime($r['deleted_at'])) ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Restaurar este recibo?')">
                                            <input type="hidden" name="action" value="reativar">
                                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                            <button type="submit" class="btn-success">
                                                <i class="fas fa-trash-restore"></i> Restaurar
                                            </button>
                                        </form>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('ATENÇÃO: Esta ação é irreversível! Remover permanentemente?')">
                                            <input type="hidden" name="action" value="delete_permanent">
                                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                            <button type="submit" class="btn-danger">
                                                <i class="fas fa-trash-alt"></i> Remover Permanentemente
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Modal Novo/Editar Recibo -->
    <div id="reciboModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-<?= $edit_data ? 'edit' : 'receipt' ?>"></i> 
                    <?= $edit_data ? 'Editar Recibo' : 'Novo Recibo' ?>
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $edit_data ? 'edit' : 'create' ?>">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="id" value="<?= $edit_data['id'] ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>Cliente *</label>
                        <select name="cliente_id" required>
                            <option value="">Selecione um cliente</option>
                            <?php foreach ($clientes as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" 
                                    <?= $edit_data && $edit_data['cliente_id'] == $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (empty($clientes)): ?>
                            <small style="color: #ef4444; display: block; margin-top: 5px;">
                                <i class="fas fa-exclamation-triangle"></i> 
                                <a href="clientes.php" style="color: #ef4444;">Cadastre um cliente primeiro</a>
                            </small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Valor (R$) *</label>
                            <input type="text" name="valor" id="valor_recibo" class="input-money" required placeholder="0,00" 
                                value="<?= $edit_data ? number_format($edit_data['valor'], 2, ',', '.') : '0,00' ?>">
                        </div>
                        <div class="form-group">
                            <label>Data de Emissão</label>
                            <input type="date" name="data_emissao" 
                                value="<?= $edit_data ? $edit_data['data_emissao'] : date('Y-m-d') ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Descrição / Serviço Prestado *</label>
                        <textarea name="descricao" rows="3" required placeholder="Ex: Consultoria jurídica, Honorários advocatícios, etc."><?= $edit_data ? e($edit_data['descricao']) : '' ?></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal()">Cancelar</button>
                        <button type="submit" class="btn-primary">
                            <?= $edit_data ? 'Atualizar Recibo' : 'Emitir Recibo' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        function openModal() {
            document.getElementById('reciboModal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('reciboModal').classList.remove('active');
            if (window.location.href.includes('?edit=')) {
                window.location.href = 'recibos.php';
            }
        }
        
        // Máscara de moeda
        function mascaraMoedaHandler(e) {
            let valor = e.target.value;
            let numero = valor.replace(/\D/g, '');
            
            if (numero === '') {
                e.target.value = '0,00';
                return;
            }
            
            if (numero.length > 10) numero = numero.slice(0, 10);
            
            let numeroFloat = parseFloat(numero) / 100;
            e.target.value = numeroFloat.toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }
        
        function apenasNumerosEVirgula(e) {
            const tecla = e.key;
            if (!/^\d$/.test(tecla) && 
                tecla !== 'Backspace' && 
                tecla !== 'Delete' && 
                tecla !== 'Tab' && 
                tecla !== 'Enter' &&
                tecla !== 'ArrowLeft' && 
                tecla !== 'ArrowRight' && 
                tecla !== 'ArrowUp' && 
                tecla !== 'ArrowDown' &&
                tecla !== 'Home' &&
                tecla !== 'End') {
                e.preventDefault();
            }
        }
        
        const valorInput = document.getElementById('valor_recibo');
        if (valorInput) {
            valorInput.addEventListener('input', mascaraMoedaHandler);
            valorInput.addEventListener('keydown', apenasNumerosEVirgula);
        }
        
        document.getElementById('reciboModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const modal = document.getElementById('reciboModal');
                if (modal && modal.classList.contains('active')) {
                    closeModal();
                }
            }
        });
        
        <?php if ($edit_data): ?>
            openModal();
        <?php endif; ?>
        
        function showTab(tab) {
            document.querySelectorAll('.tab-content').forEach(content => {
                content.style.display = 'none';
            });
            const tabElement = document.getElementById('tab-' + tab);
            if (tabElement) {
                tabElement.style.display = 'block';
            }
            
            document.querySelectorAll('.tab').forEach(btn => {
                btn.classList.remove('active');
            });
            if (event && event.target) {
                event.target.classList.add('active');
            }
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('tab-ativos').style.display = 'block';
        });
    </script>
</body>
</html>