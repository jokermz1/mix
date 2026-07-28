<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'includes/functions.php';

$db = Database::getConnection();
$usuario_id = $_SESSION['usuario_id'];

// Garantir que o escritorio_id está correto na sessão
if (!isset($_SESSION['escritorio_id']) || $_SESSION['escritorio_id'] == '') {
    // Buscar escritorio_id do usuário logado
    $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
    $stmt->execute([$usuario_id]);
    $user = $stmt->fetch();
    
    if ($user && $user['escritorio_id']) {
        $_SESSION['escritorio_id'] = $user['escritorio_id'];
    } else {
        // Se o usuário não tem escritório, pega o primeiro disponível
        $stmt = $db->query("SELECT id FROM escritorios LIMIT 1");
        $escritorio = $stmt->fetch();
        if ($escritorio) {
            $_SESSION['escritorio_id'] = $escritorio['id'];
        }
    }
}

$escritorio_id = $_SESSION['escritorio_id'];

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            $query = "INSERT INTO financeiro (tipo, descricao, valor, data_vencimento, 
                      processo_id, cliente_id, categoria, observacoes, usuario_id, escritorio_id) 
                      VALUES (:tipo, :descricao, :valor, :data_vencimento, 
                      :processo_id, :cliente_id, :categoria, :observacoes, :usuario_id, :escritorio_id)";
            
            $stmt = $db->prepare($query);
            
            // Converter valor (aceita 1.234,56 ou 1234.56)
            $valor_limpo = str_replace(['R$', ' ', '.'], '', $_POST['valor']);
            $valor_limpo = str_replace(',', '.', $valor_limpo);
            $valor_float = (float) $valor_limpo;
            
            $result = $stmt->execute([
                ':tipo' => $_POST['tipo'],
                ':descricao' => $_POST['descricao'],
                ':valor' => $valor_float,
                ':data_vencimento' => $_POST['data_vencimento'],
                ':processo_id' => !empty($_POST['processo_id']) ? $_POST['processo_id'] : null,
                ':cliente_id' => !empty($_POST['cliente_id']) ? $_POST['cliente_id'] : null,
                ':categoria' => $_POST['categoria'] ?? null,
                ':observacoes' => $_POST['observacoes'] ?? null,
                ':usuario_id' => $usuario_id,
                ':escritorio_id' => $escritorio_id
            ]);
            
            if ($result) {
                $id = $db->lastInsertId();
                if (function_exists('registrarLog')) {
                    registrarLog($db, $usuario_id, 'adicionar_conta', 'financeiro', $id);
                }
                $success = "Conta adicionada com sucesso!";
            } else {
                $error = "Erro ao adicionar conta";
            }
        } elseif ($_POST['action'] == 'edit') {
            $query = "UPDATE financeiro SET 
                      tipo = :tipo,
                      descricao = :descricao,
                      valor = :valor,
                      data_vencimento = :data_vencimento,
                      processo_id = :processo_id,
                      cliente_id = :cliente_id,
                      categoria = :categoria,
                      observacoes = :observacoes
                      WHERE id = :id AND escritorio_id = :escritorio_id";
            
            $stmt = $db->prepare($query);
            
            $valor_limpo = str_replace(['R$', ' ', '.'], '', $_POST['valor']);
            $valor_limpo = str_replace(',', '.', $valor_limpo);
            $valor_float = (float) $valor_limpo;
            
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':tipo' => $_POST['tipo'],
                ':descricao' => $_POST['descricao'],
                ':valor' => $valor_float,
                ':data_vencimento' => $_POST['data_vencimento'],
                ':processo_id' => !empty($_POST['processo_id']) ? $_POST['processo_id'] : null,
                ':cliente_id' => !empty($_POST['cliente_id']) ? $_POST['cliente_id'] : null,
                ':categoria' => $_POST['categoria'] ?? null,
                ':observacoes' => $_POST['observacoes'] ?? null,
                ':escritorio_id' => $escritorio_id
            ]);
            
            if ($result) {
                if (function_exists('registrarLog')) {
                    registrarLog($db, $usuario_id, 'editar_conta', 'financeiro', $_POST['id']);
                }
                $success = "Conta atualizada com sucesso!";
            } else {
                $error = "Erro ao atualizar conta";
            }
        } elseif ($_POST['action'] == 'delete') {
            $query = "DELETE FROM financeiro WHERE id = :id AND escritorio_id = :escritorio_id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id'], ':escritorio_id' => $escritorio_id]);
            
            if ($result) {
                if (function_exists('registrarLog')) {
                    registrarLog($db, $usuario_id, 'excluir_conta', 'financeiro', $_POST['id']);
                }
                $success = "Conta excluída com sucesso!";
            } else {
                $error = "Erro ao excluir conta";
            }
        } elseif ($_POST['action'] == 'baixar') {
            $query = "UPDATE financeiro SET 
                      status = 'pago', 
                      data_pagamento = NOW() 
                      WHERE id = :id AND escritorio_id = :escritorio_id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id'], ':escritorio_id' => $escritorio_id]);
            
            if ($result) {
                if (function_exists('registrarLog')) {
                    registrarLog($db, $usuario_id, 'baixar_conta', 'financeiro', $_POST['id']);
                }
                $success = "Conta baixada com sucesso!";
            } else {
                $error = "Erro ao baixar conta";
            }
        } elseif ($_POST['action'] == 'estornar') {
            $query = "UPDATE financeiro SET 
                      status = 'pendente', 
                      data_pagamento = NULL 
                      WHERE id = :id AND escritorio_id = :escritorio_id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([':id' => $_POST['id'], ':escritorio_id' => $escritorio_id]);
            
            if ($result) {
                if (function_exists('registrarLog')) {
                    registrarLog($db, $usuario_id, 'estornar_conta', 'financeiro', $_POST['id']);
                }
                $success = "Estorno realizado com sucesso!";
            } else {
                $error = "Erro ao estornar conta";
            }
        }
        
        // Redirect para evitar reenvio do formulário
        if (isset($success) || isset($error)) {
            header('Location: financeiro.php?' . http_build_query($_GET));
            exit;
        }
    }
}

// Filtros
$tipo_filtro = isset($_GET['tipo']) ? $_GET['tipo'] : '';
$status_filtro = isset($_GET['status']) ? $_GET['status'] : '';
$categoria_filtro = isset($_GET['categoria']) ? $_GET['categoria'] : '';
$data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-01');
$data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-t');

// Buscar contas
$query = "SELECT f.*, 
          p.titulo as processo_titulo, 
          c.nome as cliente_nome 
          FROM financeiro f
          LEFT JOIN processos p ON f.processo_id = p.id
          LEFT JOIN clientes c ON f.cliente_id = c.id
          WHERE f.escritorio_id = :escritorio_id
          AND f.data_vencimento BETWEEN :data_inicio AND :data_fim";
$params = [
    ':escritorio_id' => $escritorio_id,
    ':data_inicio' => $data_inicio,
    ':data_fim' => $data_fim
];

if ($tipo_filtro) {
    $query .= " AND f.tipo = :tipo";
    $params[':tipo'] = $tipo_filtro;
}

if ($status_filtro) {
    $query .= " AND f.status = :status";
    $params[':status'] = $status_filtro;
}

if ($categoria_filtro) {
    $query .= " AND f.categoria = :categoria";
    $params[':categoria'] = $categoria_filtro;
}

$query .= " ORDER BY f.data_vencimento ASC";

$stmt = $db->prepare($query);
$stmt->execute($params);
$contas = $stmt->fetchAll();

// Atualizar status vencido
$hoje = date('Y-m-d');
foreach ($contas as &$conta) {
    if ($conta['status'] == 'pendente' && $conta['data_vencimento'] < $hoje) {
        $conta['status'] = 'vencido';
    }
}

// Buscar clientes para o select - VERSÃO SIMPLES (SEM FILTRO PARA GARANTIR QUE APARECEM)
$clientes = [];
try {
    $stmt = $db->prepare("SELECT id, nome FROM clientes WHERE escritorio_id = :escritorio_id ORDER BY nome ASC");
    $stmt->execute([':escritorio_id' => $escritorio_id]);
    $clientes = $stmt->fetchAll();
} catch (PDOException $e) {
    $clientes = [];
}

// Buscar processos para o select
$processos = [];
try {
    // Verificar se a tabela processos existe
    $stmt = $db->query("SHOW TABLES LIKE 'processos'");
    if ($stmt->rowCount() > 0) {
        $stmt = $db->prepare("SELECT id, titulo, numero FROM processos ORDER BY titulo ASC");
        $stmt->execute();
        $processos = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $processos = [];
}

// Buscar categorias para filtro
$categorias = [];
try {
    $stmt = $db->prepare("SELECT DISTINCT categoria FROM financeiro WHERE escritorio_id = :escritorio_id AND categoria IS NOT NULL AND categoria != '' ORDER BY categoria");
    $stmt->execute([':escritorio_id' => $escritorio_id]);
    $categorias = $stmt->fetchAll();
} catch (PDOException $e) {
    $categorias = [];
}

// Estatísticas
$stats = [
    'total_receber' => 0,
    'total_pagar' => 0,
    'recebido' => 0,
    'pago' => 0,
    'pendente_receber' => 0,
    'pendente_pagar' => 0,
    'vencido_receber' => 0,
    'vencido_pagar' => 0
];

foreach ($contas as $conta) {
    if ($conta['tipo'] == 'receber') {
        $stats['total_receber'] += $conta['valor'];
        if ($conta['status'] == 'pago') $stats['recebido'] += $conta['valor'];
        if ($conta['status'] == 'pendente') $stats['pendente_receber'] += $conta['valor'];
        if ($conta['status'] == 'vencido') $stats['vencido_receber'] += $conta['valor'];
    } else {
        $stats['total_pagar'] += $conta['valor'];
        if ($conta['status'] == 'pago') $stats['pago'] += $conta['valor'];
        if ($conta['status'] == 'pendente') $stats['pendente_pagar'] += $conta['valor'];
        if ($conta['status'] == 'vencido') $stats['vencido_pagar'] += $conta['valor'];
    }
}

$stats['saldo'] = $stats['recebido'] - $stats['pago'];
$stats['previsao'] = ($stats['total_receber'] - $stats['recebido']) - ($stats['total_pagar'] - $stats['pago']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financeiro - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7fa;
        }
        
        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            padding: 20px 30px;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }
        
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 20px;
            background: white;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .toggle-sidebar {
            cursor: pointer;
            font-size: 20px;
            color: #4b5563;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        
        .page-header {
            margin-bottom: 25px;
        }
        
        .page-title {
            font-size: 24px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 5px;
        }
        
        .page-subtitle {
            color: #6b7280;
            font-size: 14px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 12px;
        }
        
        .stat-icon.receitas { background: #d1fae5; color: #10b981; }
        .stat-icon.despesas { background: #fee2e2; color: #dc2626; }
        .stat-icon.saldo { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.previsao { background: #fef3c7; color: #d97706; }
        
        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .stat-label {
            font-size: 13px;
            color: #6b7280;
            margin-top: 5px;
        }
        
        .stat-small {
            font-size: 11px;
            color: #9ca3af;
            margin-top: 8px;
            display: block;
        }
        
        .filters-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            align-items: end;
        }
        
        .filter-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #6b7280;
            margin-bottom: 6px;
            text-transform: uppercase;
        }
        
        .filter-group select, .filter-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
        }
        
        .filter-group select:focus, .filter-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .btn-filter {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            width: 100%;
        }
        
        .btn-filter:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.3);
        }
        
        .action-buttons {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .table-container {
            background: white;
            border-radius: 16px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }
        
        .data-table th {
            text-align: left;
            padding: 15px;
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .data-table td {
            padding: 15px;
            border-bottom: 1px solid #f3f4f6;
            color: #4b5563;
        }
        
        .data-table tr:hover {
            background: #f9fafb;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .badge-receber { background: #d1fae5; color: #059669; }
        .badge-pagar { background: #fee2e2; color: #dc2626; }
        .badge-pago { background: #d1fae5; color: #059669; }
        .badge-pendente { background: #fef3c7; color: #d97706; }
        .badge-vencido { background: #fee2e2; color: #dc2626; }
        
        .valor-receber { color: #10b981; font-weight: 600; }
        .valor-pagar { color: #dc2626; font-weight: 600; }
        
        .btn-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .btn-sm {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }
        
        .btn-success { background: #10b981; color: white; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-info { background: #3b82f6; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        
        .btn-sm:hover { transform: translateY(-1px); }
        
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
        
        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 25px;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 20px 20px 0 0;
        }
        
        .modal-header h3 {
            margin: 0;
        }
        
        .close-modal {
            font-size: 28px;
            cursor: pointer;
            color: white;
            background: none;
            border: none;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 15px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #374151;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            font-size: 14px;
            font-family: inherit;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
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
        
        @media (max-width: 1024px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="top-bar">
            <div class="toggle-sidebar" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </div>
            <div class="user-menu">
                <span><?php echo $_SESSION['usuario_nome'] ?? 'Usuário'; ?></span>
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
            </div>
        </div>
        
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chart-line" style="color: #667eea;"></i> Financeiro
            </h1>
            <p class="page-subtitle">Gestão de contas a receber e a pagar</p>
        </div>
        
        <?php if (isset($success) && !empty($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error) && !empty($error)): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon receitas"><i class="fas fa-arrow-up"></i></div>
                <div class="stat-value">R$ <?php echo number_format($stats['recebido'], 2, ',', '.'); ?></div>
                <div class="stat-label">Receitas Realizadas</div>
                <small class="stat-small">Total a receber: R$ <?php echo number_format($stats['total_receber'], 2, ',', '.'); ?></small>
            </div>
            <div class="stat-card">
                <div class="stat-icon despesas"><i class="fas fa-arrow-down"></i></div>
                <div class="stat-value">R$ <?php echo number_format($stats['pago'], 2, ',', '.'); ?></div>
                <div class="stat-label">Despesas Realizadas</div>
                <small class="stat-small">Total a pagar: R$ <?php echo number_format($stats['total_pagar'], 2, ',', '.'); ?></small>
            </div>
            <div class="stat-card">
                <div class="stat-icon saldo"><i class="fas fa-wallet"></i></div>
                <div class="stat-value">R$ <?php echo number_format($stats['saldo'], 2, ',', '.'); ?></div>
                <div class="stat-label">Saldo Realizado</div>
                <small class="stat-small">Receitas - Despesas</small>
            </div>
            <div class="stat-card">
                <div class="stat-icon previsao"><i class="fas fa-chart-line"></i></div>
                <div class="stat-value">R$ <?php echo number_format($stats['previsao'], 2, ',', '.'); ?></div>
                <div class="stat-label">Previsão Futura</div>
                <small class="stat-small">Projeção de saldo</small>
            </div>
        </div>
        
        <div class="filters-card">
            <form method="GET" action="">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label><i class="fas fa-exchange-alt"></i> Tipo</label>
                        <select name="tipo">
                            <option value="">Todos</option>
                            <option value="receber" <?php echo $tipo_filtro == 'receber' ? 'selected' : ''; ?>>A Receber</option>
                            <option value="pagar" <?php echo $tipo_filtro == 'pagar' ? 'selected' : ''; ?>>A Pagar</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-tag"></i> Status</label>
                        <select name="status">
                            <option value="">Todos</option>
                            <option value="pendente" <?php echo $status_filtro == 'pendente' ? 'selected' : ''; ?>>Pendente</option>
                            <option value="pago" <?php echo $status_filtro == 'pago' ? 'selected' : ''; ?>>Pago</option>
                            <option value="vencido" <?php echo $status_filtro == 'vencido' ? 'selected' : ''; ?>>Vencido</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-folder"></i> Categoria</label>
                        <select name="categoria">
                            <option value="">Todas</option>
                            <?php foreach ($categorias as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat['categoria']); ?>" <?php echo $categoria_filtro == $cat['categoria'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['categoria']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-calendar-alt"></i> Data Início</label>
                        <input type="date" name="data_inicio" value="<?php echo $data_inicio; ?>">
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-calendar-alt"></i> Data Fim</label>
                        <input type="date" name="data_fim" value="<?php echo $data_fim; ?>">
                    </div>
                    <div class="filter-group">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-filter"></i> Filtrar
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <div class="action-buttons">
            <button class="btn-primary" id="btnNovaConta">
                <i class="fas fa-plus"></i> Nova Conta
            </button>
        </div>
        
        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Descrição</th>
                        <th>Categoria</th>
                        <th>Valor</th>
                        <th>Vencimento</th>
                        <th>Status</th>
                        <th>Cliente/Processo</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($contas)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 60px;">
                                <i class="fas fa-chart-line" style="font-size: 48px; color: #d1d5db; margin-bottom: 15px; display: block;"></i>
                                Nenhuma conta encontrada
                                <br>
                                <small style="color: #6b7280;">Clique em "Nova Conta" para começar</small>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($contas as $conta): ?>
                            <tr>
                                <td>
                                    <span class="badge <?php echo $conta['tipo'] == 'receber' ? 'badge-receber' : 'badge-pagar'; ?>">
                                        <?php echo $conta['tipo'] == 'receber' ? '📈 Receber' : '📉 Pagar'; ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($conta['descricao']); ?></td>
                                <td><?php echo htmlspecialchars($conta['categoria'] ?? '-'); ?></td>
                                <td class="<?php echo $conta['tipo'] == 'receber' ? 'valor-receber' : 'valor-pagar'; ?>">
                                    R$ <?php echo number_format($conta['valor'], 2, ',', '.'); ?>
                                </td>
                                <td>
                                    <?php echo date('d/m/Y', strtotime($conta['data_vencimento'])); ?>
                                    <?php if ($conta['data_vencimento'] < date('Y-m-d') && $conta['status'] == 'pendente'): ?>
                                        <span class="badge badge-vencido" style="margin-left: 5px;">Atrasado</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?php 
                                        echo $conta['status'] == 'pago' ? 'badge-pago' : 
                                            ($conta['status'] == 'pendente' ? 'badge-pendente' : 'badge-vencido'); 
                                    ?>">
                                        <?php 
                                        echo $conta['status'] == 'pago' ? '✅ Pago' : 
                                            ($conta['status'] == 'pendente' ? '⏳ Pendente' : '⚠️ Vencido'); 
                                        ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($conta['cliente_nome']): ?>
                                        <div><i class="fas fa-user"></i> <?php echo htmlspecialchars($conta['cliente_nome']); ?></div>
                                    <?php endif; ?>
                                    <?php if ($conta['processo_titulo']): ?>
                                        <div><i class="fas fa-gavel"></i> <?php echo htmlspecialchars($conta['processo_titulo']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!$conta['cliente_nome'] && !$conta['processo_titulo']): ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <?php if ($conta['status'] != 'pago'): ?>
                                            <button class="btn-sm btn-success" onclick="baixarConta(<?php echo $conta['id']; ?>)">
                                                <i class="fas fa-check"></i> Baixar
                                            </button>
                                        <?php else: ?>
                                            <button class="btn-sm btn-warning" onclick="estornarConta(<?php echo $conta['id']; ?>)">
                                                <i class="fas fa-undo"></i> Estornar
                                            </button>
                                        <?php endif; ?>
                                        <button class="btn-sm btn-info" onclick="editConta(<?php echo htmlspecialchars(json_encode($conta)); ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn-sm btn-danger" onclick="deleteConta(<?php echo $conta['id']; ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Modal Conta -->
    <div id="contaModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Nova Conta</h3>
                <button class="close-modal" onclick="closeModal('contaModal')">&times;</button>
            </div>
            <form method="POST" id="contaForm">
                <div class="modal-body">
                    <input type="hidden" name="action" id="action" value="add">
                    <input type="hidden" name="id" id="conta_id">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Tipo *</label>
                            <select name="tipo" id="tipo" required>
                                <option value="receber">A Receber (Entrada)</option>
                                <option value="pagar">A Pagar (Saída)</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Valor (R$) *</label>
                            <input type="text" name="valor" id="valor" placeholder="0,00" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Descrição *</label>
                        <input type="text" name="descricao" id="descricao" required placeholder="Ex: Honorários Advocatícios">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data de Vencimento *</label>
                            <input type="date" name="data_vencimento" id="data_vencimento" required>
                        </div>
                        <div class="form-group">
                            <label>Categoria</label>
                            <input type="text" name="categoria" id="categoria" placeholder="Ex: Honorários, Custas, etc.">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id" id="cliente_id">
                                <option value="">Selecione um cliente</option>
                                <?php foreach ($clientes as $cliente): ?>
                                    <option value="<?php echo $cliente['id']; ?>">
                                        <?php echo htmlspecialchars($cliente['nome']); ?>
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
                        <div class="form-group">
                            <label>Processo</label>
                            <select name="processo_id" id="processo_id">
                                <option value="">Selecione um processo</option>
                                <?php foreach ($processos as $processo): ?>
                                    <option value="<?php echo $processo['id']; ?>">
                                        <?php echo htmlspecialchars($processo['titulo'] . ' - ' . $processo['numero']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Observações</label>
                        <textarea name="observacoes" id="observacoes" rows="3" placeholder="Informações adicionais..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-sm" onclick="closeModal('contaModal')" style="background: #e5e7eb;">Cancelar</button>
                    <button type="submit" class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Forms ocultos para ações -->
    <form id="baixarForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="baixar">
        <input type="hidden" name="id" id="baixar_id">
    </form>
    
    <form id="estornarForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="estornar">
        <input type="hidden" name="id" id="estornar_id">
    </form>
    
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>
    
    <script>
        // Função para toggle da sidebar
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.classList.toggle('collapsed');
                localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed'));
            }
        }
        
        // Função para fechar modal
        function closeModal(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.style.display = 'none';
            }
        }
        
        // Função para abrir modal de nova conta
        function openContaModal() {
            const modal = document.getElementById('contaModal');
            if (!modal) {
                console.error('Modal não encontrado!');
                return;
            }
            
            // Resetar formulário
            const form = document.getElementById('contaForm');
            if (form) {
                form.reset();
            }
            
            // Setar valores padrão
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Nova Conta';
            document.getElementById('conta_id').value = '';
            document.getElementById('data_vencimento').value = new Date().toISOString().split('T')[0];
            
            // Mostrar modal
            modal.style.display = 'flex';
        }
        
        // Função para editar conta
        function editConta(conta) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Conta';
            document.getElementById('conta_id').value = conta.id;
            document.getElementById('tipo').value = conta.tipo;
            document.getElementById('descricao').value = conta.descricao;
            document.getElementById('valor').value = formatarValorInput(conta.valor);
            document.getElementById('data_vencimento').value = conta.data_vencimento;
            document.getElementById('categoria').value = conta.categoria || '';
            document.getElementById('cliente_id').value = conta.cliente_id || '';
            document.getElementById('processo_id').value = conta.processo_id || '';
            document.getElementById('observacoes').value = conta.observacoes || '';
            
            document.getElementById('contaModal').style.display = 'flex';
        }
        
        function formatarValorInput(valor) {
            if (!valor) return '';
            return new Intl.NumberFormat('pt-BR', { 
                minimumFractionDigits: 2, 
                maximumFractionDigits: 2 
            }).format(valor);
        }
        
        function baixarConta(id) {
            if (confirm('Baixar esta conta como paga?')) {
                document.getElementById('baixar_id').value = id;
                document.getElementById('baixarForm').submit();
            }
        }
        
        function estornarConta(id) {
            if (confirm('Estornar esta conta? Ela voltará para pendente.')) {
                document.getElementById('estornar_id').value = id;
                document.getElementById('estornarForm').submit();
            }
        }
        
        function deleteConta(id) {
            if (confirm('Tem certeza que deseja excluir esta conta?')) {
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        // Máscara para valor
        function setupValorMask() {
            const valorInput = document.getElementById('valor');
            if (valorInput) {
                valorInput.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\D/g, '');
                    if (value === '') {
                        e.target.value = '';
                        return;
                    }
                    let numero = (parseInt(value) / 100).toFixed(2);
                    e.target.value = numero.replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                });
            }
        }
        
        // Inicialização
        document.addEventListener('DOMContentLoaded', function() {
            // Carregar estado da sidebar
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
                sidebar.classList.add('collapsed');
            }
            
            // Configurar máscara de valor
            setupValorMask();
            
            // Configurar botão Nova Conta
            const btnNovaConta = document.getElementById('btnNovaConta');
            if (btnNovaConta) {
                btnNovaConta.addEventListener('click', openContaModal);
            }
        });
        
        // Fechar modal ao clicar fora
        window.onclick = function(event) {
            if (event.target.classList && event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        };
    </script>
</body>
</html>