<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'includes/functions.php';
require_once __DIR__ . '/config/auth.php';

$db = Database::getConnection();

// ✅ MOVER PARA CIMA: Definir escritorio_id ANTES de usar
$escritorio_id = getEscritorioId();

// Verificar se há um caixa aberto
$query = "SELECT * FROM caixas WHERE status = 'aberto' AND escritorio_id = ? ORDER BY id DESC LIMIT 1";
$stmt = $db->prepare($query);
$stmt->execute([$escritorio_id]);
$caixa_atual = $stmt->fetch();
$escritorio_id = getEscritorioId();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        // Abrir caixa
        if ($_POST['action'] == 'abrir') {
            if ($caixa_atual) {
                $error = "Já existe um caixa aberto! Feche o caixa atual antes de abrir um novo.";
            } else {
                $query = "INSERT INTO caixas (data_abertura, saldo_inicial, status, usuario_abertura, escritorio_id) 
                        VALUES (NOW(), :saldo_inicial, 'aberto', :usuario_id, :escritorio_id)";
                $stmt = $db->prepare($query);
                $result = $stmt->execute([
                    ':saldo_inicial' => str_replace(['R$', '.', ','], ['', '', '.'], $_POST['saldo_inicial']),
                    ':usuario_id' => $_SESSION['usuario_id'],
                    ':escritorio_id' => $escritorio_id
                ]);
                
                if ($result) {
                    $caixa_id = $db->lastInsertId();
                    registrarLog($db, $_SESSION['usuario_id'], 'abrir_caixa', 'caixas', $caixa_id);
                    criarNotificacao($db, $_SESSION['usuario_id'], 'Caixa aberto', 
                                   "Caixa aberto com saldo inicial de R$ {$_POST['saldo_inicial']}", 'success');
                    $success = "Caixa aberto com sucesso!";
                    
                    // Recarregar caixa atual
                    $query = "SELECT * FROM caixas WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->execute([':id' => $caixa_id]);
                    $caixa_atual = $stmt->fetch();
                } else {
                    $error = "Erro ao abrir caixa";
                }
            }
        }
        
        // Fechar caixa
        elseif ($_POST['action'] == 'fechar') {
            if (!$caixa_atual) {
                $error = "Não há caixa aberto para fechar.";
            } else {
                // Calcular saldo final
                $query = "SELECT SUM(CASE WHEN tipo = 'entrada' THEN valor ELSE -valor END) as total 
                          FROM movimentacoes_caixa 
                          WHERE caixa_id = :caixa_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':caixa_id' => $caixa_atual['id']]);
                $movimentacoes = $stmt->fetch();
                
                $saldo_final = $caixa_atual['saldo_inicial'] + ($movimentacoes['total'] ?? 0);
                
                $query = "UPDATE caixas SET 
                          data_fechamento = NOW(),
                          saldo_final = :saldo_final,
                          status = 'fechado',
                          usuario_fechamento = :usuario_id
                          WHERE id = :id";
                $stmt = $db->prepare($query);
                $result = $stmt->execute([
                    ':id' => $caixa_atual['id'],
                    ':saldo_final' => $saldo_final,
                    ':usuario_id' => $_SESSION['usuario_id']
                ]);
                
                if ($result) {
                    registrarLog($db, $_SESSION['usuario_id'], 'fechar_caixa', 'caixas', $caixa_atual['id']);
                    criarNotificacao($db, $_SESSION['usuario_id'], 'Caixa fechado', 
                                   "Caixa fechado com saldo final de R$ " . number_format($saldo_final, 2, ',', '.'), 'info');
                    $success = "Caixa fechado com sucesso!";
                    $caixa_atual = null;
                } else {
                    $error = "Erro ao fechar caixa";
                }
            }
        }
        
        // Adicionar movimentação
        elseif ($_POST['action'] == 'add_movimentacao') {
            if (!$caixa_atual) {
                $error = "Não há caixa aberto. Abra um caixa primeiro.";
            } else {
                $query = "INSERT INTO movimentacoes_caixa (caixa_id, tipo, valor, descricao, financeiro_id) 
                          VALUES (:caixa_id, :tipo, :valor, :descricao, :financeiro_id)";
                $stmt = $db->prepare($query);
                $result = $stmt->execute([
                    ':caixa_id' => $caixa_atual['id'],
                    ':tipo' => $_POST['tipo'],
                    ':valor' => str_replace(['R$', '.', ','], ['', '', '.'], $_POST['valor']),
                    ':descricao' => $_POST['descricao'],
                    ':financeiro_id' => $_POST['financeiro_id'] ?: null
                ]);
                
                if ($result) {
                    $mov_id = $db->lastInsertId();
                    registrarLog($db, $_SESSION['usuario_id'], 'adicionar_movimentacao', 'movimentacoes_caixa', $mov_id);
                    
                    // Se tiver financeiro_id, atualizar status do financeiro
                    if ($_POST['financeiro_id']) {
                        $query = "UPDATE financeiro SET status = 'pago', data_pagamento = NOW() WHERE id = :id";
                        $stmt = $db->prepare($query);
                        $stmt->execute([':id' => $_POST['financeiro_id']]);
                    }
                    
                    $success = "Movimentação adicionada com sucesso!";
                } else {
                    $error = "Erro ao adicionar movimentação";
                }
            }
        }
        
        // Excluir movimentação
        elseif ($_POST['action'] == 'delete_movimentacao') {
            $query = "DELETE FROM movimentacoes_caixa WHERE id = :id AND caixa_id = :caixa_id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':caixa_id' => $caixa_atual['id']
            ]);
            
            if ($result) {
                registrarLog($db, $_SESSION['usuario_id'], 'excluir_movimentacao', 'movimentacoes_caixa', $_POST['id']);
                $success = "Movimentação excluída!";
            } else {
                $error = "Erro ao excluir movimentação";
            }
        }
    }
}

// Buscar movimentações do caixa atual
$movimentacoes = [];
$total_entradas = 0;
$total_saidas = 0;
$saldo_atual = 0;

if ($caixa_atual) {
    $query = "SELECT m.*, f.descricao as financeiro_desc 
              FROM movimentacoes_caixa m
              LEFT JOIN financeiro f ON m.financeiro_id = f.id
              WHERE m.caixa_id = :caixa_id 
              ORDER BY m.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute([':caixa_id' => $caixa_atual['id']]);
    $movimentacoes = $stmt->fetchAll();
    
    foreach ($movimentacoes as $m) {
        if ($m['tipo'] == 'entrada') {
            $total_entradas += $m['valor'];
        } else {
            $total_saidas += $m['valor'];
        }
    }
    $saldo_atual = $caixa_atual['saldo_inicial'] + $total_entradas - $total_saidas;
}

// Buscar caixas anteriores
// ✅ CORRIGIDO
$query = "SELECT c.*, 
          u1.nome as usuario_abertura_nome,
          u2.nome as usuario_fechamento_nome
          FROM caixas c
          LEFT JOIN usuarios u1 ON c.usuario_abertura = u1.id
          LEFT JOIN usuarios u2 ON c.usuario_fechamento = u2.id
          WHERE c.status = 'fechado' AND c.escritorio_id = :escritorio_id
          ORDER BY c.data_abertura DESC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute([':escritorio_id' => $escritorio_id]);
$caixas_anteriores = $stmt->fetchAll();

// Buscar contas a receber/pagar para vincular
// ✅ CORRIGIDO
$query = "SELECT id, descricao, valor, tipo FROM financeiro 
          WHERE status = 'pendente' AND escritorio_id = :escritorio_id
          ORDER BY data_vencimento ASC";
$stmt = $db->prepare($query);
$stmt->execute([':escritorio_id' => $escritorio_id]);
$contas_pendentes = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Caixa - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        /* Main Content */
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
        
        .sidebar.collapsed ~ .main-content {
            margin-left: 80px;
        }
        
        @media (max-width: 768px) {
            .sidebar.collapsed ~ .main-content {
                margin-left: 0;
            }
        }
        
        /* Top Bar */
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
        
        /* Page Header */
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
        
        /* Status Card */
        .status-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            border-left: 4px solid;
        }
        
        .status-card.aberto { border-left-color: #10b981; }
        .status-card.fechado { border-left-color: #6b7280; }
        
        .status-title {
            font-size: 14px;
            font-weight: 600;
            color: #6b7280;
            margin-bottom: 5px;
        }
        
        .status-value {
            font-size: 32px;
            font-weight: 700;
            color: #1f2937;
        }
        
        /* Stats Grid */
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
        
        .stat-icon.saldo { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.entradas { background: #d1fae5; color: #10b981; }
        .stat-icon.saidas { background: #fee2e2; color: #dc2626; }
        .stat-icon.movimentacoes { background: #fef3c7; color: #d97706; }
        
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
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .btn-success {
            background: #10b981;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .btn-danger {
            background: #ef4444;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .btn-warning {
            background: #f59e0b;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .btn-primary:hover, .btn-success:hover, .btn-danger:hover, .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        /* Tables */
        .table-container {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }
        
        .table-header {
            padding: 15px 20px;
            background: #f9fafb;
            border-bottom: 1px solid #e5e7eb;
            font-weight: 600;
            color: #374151;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th {
            text-align: left;
            padding: 12px 15px;
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .data-table td {
            padding: 12px 15px;
            border-bottom: 1px solid #f3f4f6;
            color: #4b5563;
        }
        
        .data-table tr:hover {
            background: #f9fafb;
        }
        
        .badge-entrada {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            background: #d1fae5;
            color: #059669;
        }
        
        .badge-saida {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            background: #fee2e2;
            color: #dc2626;
        }
        
        .valor-entrada {
            color: #10b981;
            font-weight: 600;
        }
        
        .valor-saida {
            color: #dc2626;
            font-weight: 600;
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
        
        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 500px;
            width: 90%;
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
        }
        
        .modal-body {
            padding: 25px;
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
        }
        
        .form-group input:focus, .form-group select:focus {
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
        
        /* Toast */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 12px 20px;
            border-radius: 10px;
            color: white;
            z-index: 2000;
            animation: slideInRight 0.3s ease;
        }
        
        .toast.success { background: #10b981; }
        .toast.error { background: #ef4444; }
        
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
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
        }

        .btn-cancel {
    background: #e5e7eb;
    color: #374151;
    border: none;
    padding: 8px 16px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 500;
    transition: all 0.2s;
}
.btn-cancel:hover {
    background: #d1d5db;
}
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <!-- Top Bar -->
        <div class="top-bar">
            <div class="toggle-sidebar" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </div>
            <div class="user-menu">
                <span><?php echo $_SESSION['usuario_nome']; ?></span>
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
            </div>
        </div>
        
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-cash-register" style="color: #667eea;"></i> Caixa
            </h1>
            <p class="page-subtitle">Gestão de fluxo de caixa e movimentações financeiras</p>
        </div>
        
        <?php if (isset($success)): ?>
            <div class="toast success" style="position: relative; margin-bottom: 20px; right: auto; bottom: auto;">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="toast error" style="position: relative; margin-bottom: 20px; right: auto; bottom: auto;">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <!-- Status do Caixa -->
        <div class="status-card <?php echo $caixa_atual ? 'aberto' : 'fechado'; ?>">
            <div class="status-title">
                <i class="fas fa-<?php echo $caixa_atual ? 'unlock' : 'lock'; ?>"></i> 
                Status do Caixa
            </div>
            <div class="status-value">
                <?php echo $caixa_atual ? 'CAIXA ABERTO' : 'CAIXA FECHADO'; ?>
            </div>
            <?php if ($caixa_atual): ?>
                <div style="margin-top: 10px; font-size: 14px; color: #6b7280;">
                    Aberto em: <?php echo date('d/m/Y H:i', strtotime($caixa_atual['data_abertura'])); ?><br>
                    Saldo inicial: R$ <?php echo number_format($caixa_atual['saldo_inicial'], 2, ',', '.'); ?>
                </div>
            <?php endif; ?>
        </div>
        
        <?php if ($caixa_atual): ?>
            <!-- Stats do Caixa Atual -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon saldo"><i class="fas fa-wallet"></i></div>
                    <div class="stat-value">R$ <?php echo number_format($saldo_atual, 2, ',', '.'); ?></div>
                    <div class="stat-label">Saldo Atual</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon entradas"><i class="fas fa-arrow-up"></i></div>
                    <div class="stat-value">R$ <?php echo number_format($total_entradas, 2, ',', '.'); ?></div>
                    <div class="stat-label">Total Entradas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon saidas"><i class="fas fa-arrow-down"></i></div>
                    <div class="stat-value">R$ <?php echo number_format($total_saidas, 2, ',', '.'); ?></div>
                    <div class="stat-label">Total Saídas</div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon movimentacoes"><i class="fas fa-exchange-alt"></i></div>
                    <div class="stat-value"><?php echo count($movimentacoes); ?></div>
                    <div class="stat-label">Movimentações</div>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="action-buttons">
                <button class="btn-primary" onclick="openMovimentacaoModal('entrada')">
                    <i class="fas fa-plus-circle"></i> Entrada
                </button>
                <button class="btn-warning" onclick="openMovimentacaoModal('saida')">
                    <i class="fas fa-minus-circle"></i> Saída
                </button>
                <button class="btn-danger" onclick="fecharCaixa()">
                    <i class="fas fa-lock"></i> Fechar Caixa
                </button>
            </div>
            
            <!-- Movimentações do Caixa -->
            <div class="table-container">
                <div class="table-header">
                    <i class="fas fa-list"></i> Movimentações do Caixa
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Data/Hora</th>
                            <th>Tipo</th>
                            <th>Descrição</th>
                            <th>Valor</th>
                            <th>Vinculado a</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimentacoes)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 40px;">Nenhuma movimentação registrada</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movimentacoes as $mov): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y H:i', strtotime($mov['created_at'])); ?></td>
                                    <td>
                                        <span class="<?php echo $mov['tipo'] == 'entrada' ? 'badge-entrada' : 'badge-saida'; ?>">
                                            <?php echo $mov['tipo'] == 'entrada' ? 'Entrada' : 'Saída'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($mov['descricao']); ?></td>
                                    <td class="<?php echo $mov['tipo'] == 'entrada' ? 'valor-entrada' : 'valor-saida'; ?>">
                                        R$ <?php echo number_format($mov['valor'], 2, ',', '.'); ?>
                                    </td>
                                    <td><?php echo $mov['financeiro_desc'] ? htmlspecialchars($mov['financeiro_desc']) : '-'; ?></td>
                                    <td>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Excluir esta movimentação?')">
                                            <input type="hidden" name="action" value="delete_movimentacao">
                                            <input type="hidden" name="id" value="<?php echo $mov['id']; ?>">
                                            <button type="submit" class="btn-sm" style="background: #fee2e2; color: #dc2626; border: none; padding: 5px 10px; border-radius: 6px; cursor: pointer;">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <!-- Sem caixa aberto - Mostrar botão para abrir -->
            <div class="action-buttons">
                <button class="btn-success" onclick="openAbrirCaixaModal()">
                    <i class="fas fa-unlock-alt"></i> Abrir Caixa
                </button>
            </div>
            
            <!-- Caixas Anteriores -->
            <?php if (!empty($caixas_anteriores)): ?>
                <div class="table-container">
                    <div class="table-header">
                        <i class="fas fa-history"></i> Últimos Caixas Fechados
                    </div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Data Abertura</th>
                                <th>Data Fechamento</th>
                                <th>Saldo Inicial</th>
                                <th>Saldo Final</th>
                                <th>Aberto por</th>
                                <th>Fechado por</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($caixas_anteriores as $caixa): ?>
                                <tr>
                                    <td><?php echo date('d/m/Y H:i', strtotime($caixa['data_abertura'])); ?></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($caixa['data_fechamento'])); ?></td>
                                    <td>R$ <?php echo number_format($caixa['saldo_inicial'], 2, ',', '.'); ?></td>
                                    <td>R$ <?php echo number_format($caixa['saldo_final'], 2, ',', '.'); ?></td>
                                    <td><?php echo htmlspecialchars($caixa['usuario_abertura_nome']); ?></td>
                                    <td><?php echo htmlspecialchars($caixa['usuario_fechamento_nome']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    
    <!-- Modal Abrir Caixa -->
    <div id="abrirCaixaModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Abrir Caixa</h3>
                <span class="close-modal" onclick="closeModal('abrirCaixaModal')">&times;</span>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="abrir">
                    <div class="form-group">
                        <label>Saldo Inicial (R$)</label>
                        <input type="text" name="saldo_inicial" id="saldo_inicial" placeholder="0,00" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-cancel" onclick="closeModal('abrirCaixaModal')">Cancelar</button>
                    <button type="submit" class="btn-success">Abrir Caixa</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Movimentação -->
<div id="movimentacaoModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modalMovTitle">Nova Movimentação</h3>
            <span class="close-modal" onclick="closeModal('movimentacaoModal')">&times;</span>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="add_movimentacao">
                <input type="hidden" name="tipo" id="mov_tipo">
                
                <div class="form-group">
                    <label>Valor (R$)</label>
                    <input type="text" name="valor" id="mov_valor" placeholder="0,00" required>
                </div>
                
                <div class="form-group">
                    <label>Descrição</label>
                    <textarea name="descricao" id="mov_descricao" rows="3" required placeholder="Descreva a movimentação..."></textarea>
                </div>
                
                <div class="form-group">
                    <label>Vincular a conta (opcional)</label>
                    <select name="financeiro_id" id="mov_financeiro">
                        <option value="">Nenhum</option>
                        <?php foreach ($contas_pendentes as $conta): ?>
                            <option value="<?php echo $conta['id']; ?>">
                                <?php echo htmlspecialchars($conta['descricao']); ?> - 
                                R$ <?php echo number_format($conta['valor'], 2, ',', '.'); ?>
                                (<?php echo $conta['tipo'] == 'receber' ? 'A Receber' : 'A Pagar'; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <!-- ✅ BOTÃO CORRIGIDO -->
                <button type="button" class="btn-cancel" onclick="closeModal('movimentacaoModal')">Cancelar</button>
                <button type="submit" class="btn-primary">Registrar</button>
            </div>
        </form>
    </div>
</div>
    
    <!-- Form Fechar Caixa -->
    <form id="fecharForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="fechar">
    </form>
    
    <script>
        //
        function toggleSidebar() {
            return;
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
                sidebar.classList.add('collapsed');
            }
        });
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        function openAbrirCaixaModal() {
            document.getElementById('abrirCaixaModal').style.display = 'flex';
            document.getElementById('saldo_inicial').value = '';
        }
        
        function openMovimentacaoModal(tipo) {
            document.getElementById('mov_tipo').value = tipo;
            document.getElementById('modalMovTitle').innerHTML = tipo == 'entrada' ? 'Registrar Entrada' : 'Registrar Saída';
            document.getElementById('mov_valor').value = '';
            document.getElementById('mov_descricao').value = '';
            document.getElementById('mov_financeiro').value = '';
            document.getElementById('movimentacaoModal').style.display = 'flex';
        }
        
        function fecharCaixa() {
            if (confirm('Tem certeza que deseja fechar o caixa? O saldo final será calculado automaticamente.')) {
                document.getElementById('fecharForm').submit();
            }
        }
        
        // Máscara para valor
        document.getElementById('saldo_inicial')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = (parseInt(value) / 100).toFixed(2);
            e.target.value = value.replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        });
        
        document.getElementById('mov_valor')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            value = (parseInt(value) / 100).toFixed(2);
            e.target.value = value.replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        });
        
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        };
    </script>
</body>
</html>