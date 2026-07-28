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

// ✅ Melhor: Buscar clientes do escritório ou criados pelo usuário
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

// Função para gerar número de promissória
function gerarNumeroPromissoria($db, $escritorio_id, $usuario_id) {
    $ano = date('Y');
    $max_seq = 0;
    
    if ($escritorio_id) {
        try {
            $stmt = $db->prepare("SELECT MAX(CAST(SUBSTRING_INDEX(numero, '/', -1) AS UNSIGNED)) as max_seq 
                                  FROM promissorias 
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
                                  FROM promissorias 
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
    $numero_tentativa = "P$ano/" . str_pad((string)$sequencial, 4, '0', STR_PAD_LEFT);
    
    $stmt_check = $db->prepare("SELECT COUNT(*) FROM promissorias WHERE numero = ?");
    $stmt_check->execute([$numero_tentativa]);
    if ($stmt_check->fetchColumn() > 0) {
        while (true) {
            $sequencial++;
            $numero_tentativa = "P$ano/" . str_pad((string)$sequencial, 4, '0', STR_PAD_LEFT);
            $stmt_check = $db->prepare("SELECT COUNT(*) FROM promissorias WHERE numero = ?");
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
        $data_vencimento = $_POST['data_vencimento'] ?? date('Y-m-d', strtotime('+30 days'));
        $numero_promissoria = gerarNumeroPromissoria($db, $escritorio_id, $usuario_id);
        
        if (empty($cliente_id)) {
            $error = "Selecione um cliente!";
        } elseif ($valor <= 0) {
            $error = "O valor deve ser maior que zero!";
        } elseif (empty($descricao)) {
            $error = "A descrição é obrigatória!";
        } elseif (empty($data_vencimento)) {
            $error = "A data de vencimento é obrigatória!";
        } else {
            try {
                $stmt = $db->prepare("INSERT INTO promissorias 
                    (numero, cliente_id, valor, descricao, data_emissao, data_vencimento, usuario_id, escritorio_id, status, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendente', NOW())");
                $stmt->execute([
                    $numero_promissoria,
                    $cliente_id,
                    $valor,
                    $descricao,
                    $data_emissao,
                    $data_vencimento,
                    $usuario_id,
                    $escritorio_id
                ]);
                $message = "Nota Promissória emitida com sucesso! Número: " . $numero_promissoria;
                header('Location: promissorias.php?msg=sucesso');
                exit;
            } catch (PDOException $e) {
                $error = "Erro ao emitir promissória: " . $e->getMessage();
            }
        }
    }
    
    if ($_POST['action'] === 'edit') {
        $id = (int) $_POST['id'];
        $cliente_id = !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null;
        $valor = (float) str_replace(',', '.', str_replace('.', '', $_POST['valor']));
        $descricao = trim($_POST['descricao']);
        $data_emissao = $_POST['data_emissao'];
        $data_vencimento = $_POST['data_vencimento'];
        
        if ($valor <= 0) {
            $error = "O valor deve ser maior que zero!";
        } elseif (empty($descricao)) {
            $error = "A descrição é obrigatória!";
        } else {
            try {
                $stmt = $db->prepare("UPDATE promissorias 
                    SET cliente_id = ?, valor = ?, descricao = ?, data_emissao = ?, data_vencimento = ?, updated_at = NOW() 
                    WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status != 'deleted'");
                $stmt->execute([$cliente_id, $valor, $descricao, $data_emissao, $data_vencimento, $id, $escritorio_id, $usuario_id]);
                $message = "Nota Promissória atualizada com sucesso!";
            } catch (PDOException $e) {
                $error = "Erro ao atualizar promissória: " . $e->getMessage();
            }
        }
    }
    
    if ($_POST['action'] === 'delete') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("UPDATE promissorias SET status = 'deleted', deleted_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?)");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Nota Promissória removida com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao remover promissória: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'pagar') {
        $id = (int) $_POST['id'];
        $data_pagamento = $_POST['data_pagamento'] ?? date('Y-m-d');
        try {
            $stmt = $db->prepare("UPDATE promissorias SET status = 'pago', data_pagamento = ?, updated_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'pendente'");
            $stmt->execute([$data_pagamento, $id, $escritorio_id, $usuario_id]);
            $message = "Nota Promissória marcada como paga!";
        } catch (PDOException $e) {
            $error = "Erro ao registrar pagamento: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'cancelar') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("UPDATE promissorias SET status = 'cancelado', updated_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'pendente'");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Nota Promissória cancelada com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao cancelar promissória: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'reativar') {
        $id = (int) $_POST['id'];
        try {
            $stmt = $db->prepare("UPDATE promissorias SET status = 'pendente', updated_at = NOW() WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'cancelado'");
            $stmt->execute([$id, $escritorio_id, $usuario_id]);
            $message = "Nota Promissória reativada com sucesso!";
        } catch (PDOException $e) {
            $error = "Erro ao reativar promissória: " . $e->getMessage();
        }
    }
    
    if ($_POST['action'] === 'delete_permanent') {
        $id = (int) $_POST['id'];
        if ($nivel_acesso === 'admin') {
            try {
                $stmt = $db->prepare("DELETE FROM promissorias WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status = 'deleted'");
                $stmt->execute([$id, $escritorio_id, $usuario_id]);
                $message = "Nota Promissória removida permanentemente!";
            } catch (PDOException $e) {
                $error = "Erro ao remover permanentemente: " . $e->getMessage();
            }
        } else {
            $error = "Apenas administradores podem remover permanentemente!";
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'sucesso') {
    $message = "Nota Promissória emitida com sucesso!";
}

// Buscar dados para edição
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int) $_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM promissorias WHERE id = ? AND (escritorio_id = ? OR usuario_id = ?) AND status != 'deleted'");
    $stmt->execute([$edit_id, $escritorio_id, $usuario_id]);
    $edit_data = $stmt->fetch();
    if (!$edit_data) {
        $error = "Nota Promissória não encontrada!";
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

// Construir query com filtros
if ($escritorio_id) {
    $where_conditions = ["(p.escritorio_id = ? OR p.usuario_id = ?)", "p.status != 'deleted'"];
    $params = [$escritorio_id, $usuario_id];
} else {
    $where_conditions = ["p.usuario_id = ?", "p.status != 'deleted'"];
    $params = [$usuario_id];
}

if (!empty($search)) {
    $where_conditions[] = "(p.numero LIKE ? OR c.nome LIKE ? OR p.descricao LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($status_filter) && $status_filter !== 'todos') {
    $where_conditions[] = "p.status = ?";
    $params[] = $status_filter;
}

if ($cliente_filter > 0) {
    $where_conditions[] = "p.cliente_id = ?";
    $params[] = $cliente_filter;
}

if (!empty($data_inicio)) {
    $where_conditions[] = "DATE(p.data_emissao) >= ?";
    $params[] = $data_inicio;
}

if (!empty($data_fim)) {
    $where_conditions[] = "DATE(p.data_emissao) <= ?";
    $params[] = $data_fim;
}

$where_clause = "WHERE " . implode(" AND ", $where_conditions);

// Buscar promissorias com paginação
$sql = "SELECT p.*, c.nome as cliente_nome, u.nome as usuario_nome 
    FROM promissorias p 
    LEFT JOIN clientes c ON p.cliente_id = c.id 
    LEFT JOIN usuarios u ON p.usuario_id = u.id 
    $where_clause 
    ORDER BY p.data_vencimento ASC, p.created_at DESC 
    LIMIT ? OFFSET ?";
$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$stmt->execute($params);
$promissorias = $stmt->fetchAll();

// Contar total para paginação
$count_sql = "SELECT COUNT(*) as total 
    FROM promissorias p 
    LEFT JOIN clientes c ON p.cliente_id = c.id 
    $where_clause";
$stmt = $db->prepare($count_sql);
$params_count = array_slice($params, 0, -2);
$stmt->execute($params_count);
$total_promissorias = $stmt->fetch()['total'];
$total_pages = ceil($total_promissorias / $limit);

// Calcular totais
$total_sql = "SELECT 
    SUM(CASE WHEN p.status = 'pendente' THEN p.valor ELSE 0 END) as total_pendente,
    SUM(CASE WHEN p.status = 'pago' THEN p.valor ELSE 0 END) as total_pago,
    SUM(CASE WHEN p.status = 'cancelado' THEN p.valor ELSE 0 END) as total_cancelado
    FROM promissorias p 
    LEFT JOIN clientes c ON p.cliente_id = c.id 
    $where_clause";
$stmt = $db->prepare($total_sql);
$stmt->execute($params_count);
$totais = $stmt->fetch(PDO::FETCH_ASSOC);
$total_pendente = $totais['total_pendente'] ?? 0;
$total_pago = $totais['total_pago'] ?? 0;
$total_cancelado = $totais['total_cancelado'] ?? 0;

// Buscar promissorias deletadas
$deleted_promissorias = [];
if ($nivel_acesso === 'admin') {
    if ($escritorio_id) {
        $stmt = $db->prepare("SELECT p.*, c.nome as cliente_nome 
            FROM promissorias p 
            LEFT JOIN clientes c ON p.cliente_id = c.id 
            WHERE (p.escritorio_id = ? OR p.usuario_id = ?) AND p.status = 'deleted' 
            ORDER BY p.deleted_at DESC");
        $stmt->execute([$escritorio_id, $usuario_id]);
    } else {
        $stmt = $db->prepare("SELECT p.*, c.nome as cliente_nome 
            FROM promissorias p 
            LEFT JOIN clientes c ON p.cliente_id = c.id 
            WHERE p.usuario_id = ? AND p.status = 'deleted' 
            ORDER BY p.deleted_at DESC");
        $stmt->execute([$usuario_id]);
    }
    $deleted_promissorias = $stmt->fetchAll();
}

function formatarMoeda($valor) {
    if (is_string($valor)) {
        $valor = str_replace(['R$', ' ', '.', ','], ['', '', '', '.'], $valor);
        $valor = (float) $valor;
    }
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function statusBadge($status) {
    $badges = [
        'pendente' => ['class' => 'badge-pendente', 'icon' => 'fa-clock', 'text' => 'Pendente'],
        'pago' => ['class' => 'badge-pago', 'icon' => 'fa-check-circle', 'text' => 'Pago'],
        'cancelado' => ['class' => 'badge-cancelado', 'icon' => 'fa-times-circle', 'text' => 'Cancelado'],
        'deleted' => ['class' => 'badge-deleted', 'icon' => 'fa-trash', 'text' => 'Removido']
    ];
    $badge = $badges[$status] ?? $badges['pendente'];
    return '<span class="badge ' . $badge['class'] . '"><i class="fas ' . $badge['icon'] . '"></i> ' . $badge['text'] . '</span>';
}

function alertaVencimento($data_vencimento, $status) {
    if ($status !== 'pendente') return '';
    
    $hoje = new DateTime();
    $vencimento = new DateTime($data_vencimento);
    $diferenca = $hoje->diff($vencimento)->days;
    
    if ($vencimento < $hoje) {
        return '<span class="alerta-vencido"><i class="fas fa-exclamation-triangle"></i> Vencido!</span>';
    } elseif ($diferenca <= 7) {
        return '<span class="alerta-proximo"><i class="fas fa-bell"></i> Vence em ' . $diferenca . ' dias</span>';
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notas Promissórias - AdvSystem</title>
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
            color: #10b981;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #10b981, #059669);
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
            box-shadow: 0 4px 12px rgba(16,185,129,0.4);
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
            border-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16,185,129,0.1);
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
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 20px;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: all 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.1);
        }
        
        .stat-card.pendente {
            border-left: 4px solid #f59e0b;
        }
        
        .stat-card.pago {
            border-left: 4px solid #10b981;
        }
        
        .stat-card.total {
            border-left: 4px solid #667eea;
        }
        
        .stat-info h3 {
            font-size: 0.85rem;
            font-weight: 500;
            color: #6b7280;
            margin-bottom: 8px;
        }
        
        .stat-info .valor {
            font-size: 1.8rem;
            font-weight: 700;
        }
        
        .stat-icon i {
            font-size: 2.5rem;
            opacity: 0.5;
        }
        
        .stat-card.pendente .stat-info .valor { color: #f59e0b; }
        .stat-card.pago .stat-info .valor { color: #10b981; }
        .stat-card.total .stat-info .valor { color: #667eea; }
        
        .table-container {
            background: white;
            border-radius: 20px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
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
        
        .badge-pendente {
            background: #fef3c7;
            color: #d97706;
        }
        
        .badge-pago {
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
        
        .alerta-vencido {
            display: inline-block;
            background: #fee2e2;
            color: #dc2626;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
            margin-left: 8px;
        }
        
        .alerta-proximo {
            display: inline-block;
            background: #fef3c7;
            color: #d97706;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 10px;
            font-weight: 600;
            margin-left: 8px;
        }
        
        .vencido {
            background: #fee2e2 !important;
        }
        
        .proximo-vencer {
            background: #fef3c7 !important;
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
            max-width: 550px;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, #10b981, #059669);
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
            background: #10b981;
            color: white;
            border-color: #10b981;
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
            color: #10b981;
            border-bottom: 2px solid #10b981;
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
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-file-invoice-dollar"></i> 
                Notas Promissórias
                <span class="badge" style="background:#e0e7ff; color:#667eea;"><?= $total_promissorias ?> total</span>
            </h1>
            <button class="btn-primary" onclick="openModal()">
                <i class="fas fa-plus"></i> Nova Promissória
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
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card pendente">
                <div class="stat-info">
                    <h3><i class="fas fa-clock"></i> Total Pendente</h3>
                    <div class="valor"><?= formatarMoeda($total_pendente) ?></div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-hourglass-half"></i>
                </div>
            </div>
            <div class="stat-card pago">
                <div class="stat-info">
                    <h3><i class="fas fa-check-circle"></i> Total Recebido</h3>
                    <div class="valor"><?= formatarMoeda($total_pago) ?></div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
            </div>
            <div class="stat-card total">
                <div class="stat-info">
                    <h3><i class="fas fa-chart-line"></i> Total Geral</h3>
                    <div class="valor"><?= formatarMoeda($total_pendente + $total_pago) ?></div>
                </div>
                <div class="stat-icon">
                    <i class="fas fa-chart-line"></i>
                </div>
            </div>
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
                        <option value="pendente" <?= $status_filter === 'pendente' ? 'selected' : '' ?>>Pendente</option>
                        <option value="pago" <?= $status_filter === 'pago' ? 'selected' : '' ?>>Pago</option>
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
                    <a href="promissorias.php" class="btn-secondary" style="display: block; text-align: center;">
                        <i class="fas fa-undo"></i> Limpar
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" onclick="showTab('ativos')">Ativas</button>
            <?php if ($nivel_acesso === 'admin' && !empty($deleted_promissorias)): ?>
                <button class="tab" onclick="showTab('lixeira')">
                    Lixeira <span style="background:#ef4444; color:white; padding:2px 8px; border-radius:12px; margin-left:5px;"><?= count($deleted_promissorias) ?></span>
                </button>
            <?php endif; ?>
        </div>
        
        <!-- Tab de Promissórias Ativas -->
        <div id="tab-ativos" class="tab-content">
            <?php if (empty($promissorias)): ?>
                <div class="empty-state">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <p>Nenhuma nota promissória encontrada</p>
                    <button class="btn-primary" style="margin-top: 15px;" onclick="openModal()">
                        <i class="fas fa-plus"></i> Emitir primeira promissória
                    </button>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Nº</th>
                                <th>Cliente</th>
                                <th>Valor</th>
                                <th>Descrição</th>
                                <th>Emissão</th>
                                <th>Vencimento</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $hoje = new DateTime();
                            foreach ($promissorias as $p): 
                                $vencimento = new DateTime($p['data_vencimento']);
                                $rowClass = '';
                                if ($p['status'] === 'pendente') {
                                    if ($vencimento < $hoje) {
                                        $rowClass = 'vencido';
                                    } elseif ($hoje->diff($vencimento)->days <= 7) {
                                        $rowClass = 'proximo-vencer';
                                    }
                                }
                            ?>
                            <tr class="<?= $rowClass ?>">
                                <td>
                                    <strong><?= e($p['numero']) ?></strong>
                                    <br>
                                    <small style="color: #6b7280;">ID: <?= $p['id'] ?></small>
                                </td>
                                <td><?= e($p['cliente_nome']) ?></td>
                                <td><strong><?= formatarMoeda($p['valor']) ?></strong></td>
                                <td><?= e(mb_strlen($p['descricao']) > 40 ? mb_substr($p['descricao'], 0, 40) . '...' : $p['descricao']) ?></td>
                                <td><?= date('d/m/Y', strtotime($p['data_emissao'])) ?></td>
                                <td>
                                    <?= date('d/m/Y', strtotime($p['data_vencimento'])) ?>
                                    <?= alertaVencimento($p['data_vencimento'], $p['status']) ?>
                                </td>
                                <td><?= statusBadge($p['status']) ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="visualizar_promissoria.php?id=<?= $p['id'] ?>" class="btn-info" target="_blank">
                                            <i class="fas fa-eye"></i> Ver
                                        </a>
                                        <a href="promissorias.php?edit=<?= $p['id'] ?>" class="btn-warning">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <?php if ($p['status'] === 'pendente'): ?>
                                            <button onclick="openPagarModal(<?= $p['id'] ?>, '<?= e($p['numero']) ?>', <?= $p['valor'] ?>)" class="btn-success">
                                                <i class="fas fa-money-bill-wave"></i>
                                            </button>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Cancelar esta promissória?')">
                                                <input type="hidden" name="action" value="cancelar">
                                                <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                <button type="submit" class="btn-danger">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                            </form>
                                        <?php elseif ($p['status'] === 'cancelado'): ?>
                                            <form method="POST" style="display: inline;" onsubmit="return confirm('Reativar esta promissória?')">
                                                <input type="hidden" name="action" value="reativar">
                                                <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                                <button type="submit" class="btn-success">
                                                    <i class="fas fa-undo"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Mover para a lixeira?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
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
        
        <!-- Tab de Lixeira -->
        <?php if ($nivel_acesso === 'admin' && !empty($deleted_promissorias)): ?>
            <div id="tab-lixeira" class="tab-content" style="display: none;">
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Nº</th>
                                <th>Cliente</th>
                                <th>Valor</th>
                                <th>Data Remoção</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($deleted_promissorias as $p): ?>
                            <tr>
                                <td>
                                    <strong><?= e($p['numero']) ?></strong>
                                    <br>
                                    <small style="color: #6b7280;">ID: <?= $p['id'] ?></small>
                                </td>
                                <td><?= e($p['cliente_nome']) ?></td>
                                <td><?= formatarMoeda($p['valor']) ?></td>
                                <td><?= date('d/m/Y H:i', strtotime($p['deleted_at'])) ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Restaurar esta promissória?')">
                                            <input type="hidden" name="action" value="reativar">
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn-success">
                                                <i class="fas fa-trash-restore"></i> Restaurar
                                            </button>
                                        </form>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('ATENÇÃO: Esta ação é irreversível! Remover permanentemente?')">
                                            <input type="hidden" name="action" value="delete_permanent">
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
                                            <button type="submit" class="btn-danger">
                                                <i class="fas fa-trash-alt"></i> Excluir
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
    
    <!-- Modal Novo/Editar Promissória -->
    <div id="promissoriaModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-<?= $edit_data ? 'edit' : 'file-invoice-dollar' ?>"></i> 
                    <?= $edit_data ? 'Editar Promissória' : 'Nova Promissória' ?>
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
                            <input type="text" name="valor" id="valor_promissoria" class="input-money" required placeholder="0,00" 
                                value="<?= $edit_data ? number_format($edit_data['valor'], 2, ',', '.') : '0,00' ?>">
                        </div>
                        <div class="form-group">
                            <label>Data de Emissão</label>
                            <input type="date" name="data_emissao" 
                                value="<?= $edit_data ? $edit_data['data_emissao'] : date('Y-m-d') ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data de Vencimento *</label>
                            <input type="date" name="data_vencimento" required
                                value="<?= $edit_data ? $edit_data['data_vencimento'] : date('Y-m-d', strtotime('+30 days')) ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Descrição / Serviço *</label>
                        <textarea name="descricao" rows="3" required placeholder="Ex: Serviços advocatícios, Honorários, etc."><?= $edit_data ? e($edit_data['descricao']) : '' ?></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-secondary" onclick="closeModal()">Cancelar</button>
                        <button type="submit" class="btn-primary">
                            <?= $edit_data ? 'Atualizar' : 'Emitir' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal Pagamento -->
    <div id="pagarModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-money-bill-wave"></i> Registrar Pagamento</h3>
                <button class="modal-close" onclick="closePagarModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="pagar">
                    <input type="hidden" name="id" id="pagar_id">
                    
                    <div class="form-group">
                        <label>Promissória</label>
                        <input type="text" id="pagar_numero" class="form-control" readonly style="background: #f3f4f6;">
                    </div>
                    
                    <div class="form-group">
                        <label>Valor</label>
                        <input type="text" id="pagar_valor" class="form-control" readonly style="background: #f3f4f6;">
                    </div>
                    
                    <div class="form-group">
                        <label>Data do Pagamento</label>
                        <input type="date" name="data_pagamento" required value="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn-secondary" onclick="closePagarModal()">Cancelar</button>
                        <button type="submit" class="btn-success">
                            <i class="fas fa-check"></i> Confirmar Pagamento
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        function openModal() {
            document.getElementById('promissoriaModal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('promissoriaModal').classList.remove('active');
            if (window.location.href.includes('?edit=')) {
                window.location.href = 'promissorias.php';
            }
        }
        
        function openPagarModal(id, numero, valor) {
            document.getElementById('pagar_id').value = id;
            document.getElementById('pagar_numero').value = numero;
            document.getElementById('pagar_valor').value = formatarMoedaDisplay(valor);
            document.getElementById('pagarModal').classList.add('active');
        }
        
        function closePagarModal() {
            document.getElementById('pagarModal').classList.remove('active');
        }
        
        function formatarMoedaDisplay(valor) {
            return 'R$ ' + valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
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
        
        const valorInput = document.getElementById('valor_promissoria');
        if (valorInput) {
            valorInput.addEventListener('input', mascaraMoedaHandler);
            valorInput.addEventListener('keydown', apenasNumerosEVirgula);
        }
        
        document.getElementById('promissoriaModal')?.addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
        
        document.getElementById('pagarModal')?.addEventListener('click', function(e) {
            if (e.target === this) closePagarModal();
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                let modal = document.getElementById('promissoriaModal');
                if (modal && modal.classList.contains('active')) closeModal();
                modal = document.getElementById('pagarModal');
                if (modal && modal.classList.contains('active')) closePagarModal();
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
            if (tabElement) tabElement.style.display = 'block';
            
            document.querySelectorAll('.tab').forEach(btn => btn.classList.remove('active'));
            if (event && event.target) event.target.classList.add('active');
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('tab-ativos').style.display = 'block';
        });
    </script>
</body>
</html>