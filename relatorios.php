<?php
session_start();

// ========== HEADER CSP CORRIGIDO (resolve o bloqueio) ==========
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com https://fonts.googleapis.com; font-src 'self' https://cdnjs.cloudflare.com https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self';");

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

$db = Database::getConnection();
$escritorio_id = getEscritorioId();

if (!$escritorio_id) {
    die("Erro: Escritório não identificado. Contate o administrador.");
}

// Parâmetros de filtro
$data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-01');
$data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-t');
$tipo_relatorio = isset($_GET['tipo']) ? $_GET['tipo'] : 'financeiro';
$cliente_id = isset($_GET['cliente_id']) ? $_GET['cliente_id'] : null;
$status_processo = isset($_GET['status_processo']) ? $_GET['status_processo'] : 'todos';

$dados = [];

// ============================================================
// RELATÓRIO: PROCESSOS POR CLIENTE (NOVO)
// ============================================================
if ($tipo_relatorio == 'processos_cliente') {
    // Buscar lista de clientes para o select
    if (isSuperAdmin()) {
        $stmt = $db->prepare("SELECT id, nome FROM clientes ORDER BY nome");
        $stmt->execute();
    } else {
        $stmt = $db->prepare("SELECT id, nome FROM clientes WHERE escritorio_id = ? ORDER BY nome");
        $stmt->execute([$escritorio_id]);
    }
    $dados['clientes_select'] = $stmt->fetchAll();
    
    // Se um cliente foi selecionado, buscar os processos dele
    if ($cliente_id) {
        $sql = "SELECT p.*, c.nome as cliente_nome, c.email as cliente_email, c.telefone as cliente_telefone,
                       tp.nome as tipo_processo_nome
                FROM processos p
                INNER JOIN clientes c ON p.cliente_id = c.id
                LEFT JOIN tipos_processo tp ON p.tipo_id = tp.id
                WHERE p.cliente_id = ?";
        
        $params = [$cliente_id];
        
        if ($status_processo && $status_processo != 'todos') {
            $sql .= " AND p.status = ?";
            $params[] = $status_processo;
        }
        
        // Só filtra por data se o formulário foi submetido com datas diferentes do padrão
        $filtrar_por_data = isset($_GET['data_inicio']) && isset($_GET['data_fim']) 
            && $_GET['data_inicio'] != date('Y-m-01') 
            && $_GET['data_fim'] != date('Y-m-t');

        if ($filtrar_por_data) {
            $sql .= " AND p.created_at BETWEEN ? AND ?";
            $params[] = $_GET['data_inicio'] . ' 00:00:00';
            $params[] = $_GET['data_fim'] . ' 23:59:59';
        }
        
        $sql .= " ORDER BY p.created_at DESC";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $dados['processos'] = $stmt->fetchAll();
        
        // Resumo do cliente
        if (isSuperAdmin()) {
            $stmt = $db->prepare("SELECT nome, email, telefone, cpf_cnpj, created_at FROM clientes WHERE id = ?");
            $stmt->execute([$cliente_id]);
        } else {
            $stmt = $db->prepare("SELECT nome, email, telefone, cpf_cnpj, created_at FROM clientes WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([$cliente_id, $escritorio_id]);
        }
        $dados['cliente'] = $stmt->fetch();
        
        // Estatísticas dos processos
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'ativo' THEN 1 ELSE 0 END) as ativos,
                SUM(CASE WHEN status = 'aguardando' THEN 1 ELSE 0 END) as aguardando,
                SUM(CASE WHEN status = 'arquivado' THEN 1 ELSE 0 END) as arquivados,
                SUM(CASE WHEN valor_causa IS NOT NULL THEN valor_causa ELSE 0 END) as total_valor
            FROM processos 
            WHERE cliente_id = ?
        ");
        $stmt->execute([$cliente_id]);
        $dados['estatisticas'] = $stmt->fetch();
    }
}

// ============================================================
// RELATÓRIO FINANCEIRO
// ============================================================
if ($tipo_relatorio == 'financeiro') {
    try {
        $query = "SELECT 
                    tipo,
                    SUM(CASE WHEN status = 'pago' THEN valor ELSE 0 END) as total_pago,
                    SUM(CASE WHEN status = 'pendente' THEN valor ELSE 0 END) as total_pendente,
                    SUM(CASE WHEN status = 'vencido' THEN valor ELSE 0 END) as total_vencido,
                    COUNT(*) as total_transacoes
                  FROM financeiro
                  WHERE data_vencimento BETWEEN :data_inicio AND :data_fim
                  AND escritorio_id = :escritorio_id
                  GROUP BY tipo";
        $stmt = $db->prepare($query);
        $stmt->execute([':data_inicio' => $data_inicio, ':data_fim' => $data_fim, ':escritorio_id' => $escritorio_id]);
        $dados['financeiro'] = $stmt->fetchAll();
        
        $query = "SELECT 
                    SUM(CASE WHEN tipo = 'receber' AND status = 'pago' THEN valor ELSE 0 END) as total_receitas,
                    SUM(CASE WHEN tipo = 'pagar' AND status = 'pago' THEN valor ELSE 0 END) as total_despesas,
                    SUM(CASE WHEN tipo = 'receber' AND status = 'pendente' THEN valor ELSE 0 END) as receber_pendente,
                    SUM(CASE WHEN tipo = 'pagar' AND status = 'pendente' THEN valor ELSE 0 END) as pagar_pendente
                  FROM financeiro
                  WHERE data_vencimento BETWEEN :data_inicio AND :data_fim
                  AND escritorio_id = :escritorio_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':data_inicio' => $data_inicio, ':data_fim' => $data_fim, ':escritorio_id' => $escritorio_id]);
        $dados['resumo'] = $stmt->fetch();
    } catch (PDOException $e) {
        $dados['financeiro'] = [];
        $dados['resumo'] = ['total_receitas' => 0, 'total_despesas' => 0, 'receber_pendente' => 0, 'pagar_pendente' => 0];
    }
} 

// ============================================================
// RELATÓRIO DE PROCESSOS (GERAL)
// ============================================================
elseif ($tipo_relatorio == 'processos') {
    try {
        $query = "SELECT 
                    p.fase, p.status, COUNT(*) as total_processos,
                    SUM(CASE WHEN p.valor_causa IS NOT NULL THEN p.valor_causa ELSE 0 END) as total_valor_causa
                  FROM processos p
                  INNER JOIN clientes c ON p.cliente_id = c.id
                  WHERE p.created_at BETWEEN :data_inicio AND :data_fim
                  AND c.escritorio_id = :escritorio_id
                  GROUP BY p.fase, p.status";
        $stmt = $db->prepare($query);
        $stmt->execute([':data_inicio' => $data_inicio, ':data_fim' => $data_fim, ':escritorio_id' => $escritorio_id]);
        $dados['processos'] = $stmt->fetchAll();
        
        $query = "SELECT 
                    c.nome as cliente_nome,
                    COUNT(p.id) as total_processos,
                    SUM(CASE WHEN p.status = 'ativo' THEN 1 ELSE 0 END) as ativos,
                    SUM(CASE WHEN p.status = 'arquivado' THEN 1 ELSE 0 END) as arquivados
                  FROM processos p
                  INNER JOIN clientes c ON p.cliente_id = c.id
                  WHERE c.escritorio_id = :escritorio_id
                  GROUP BY p.cliente_id
                  ORDER BY total_processos DESC
                  LIMIT 10";
        $stmt = $db->prepare($query);
        $stmt->execute([':escritorio_id' => $escritorio_id]);
        $dados['processos_cliente'] = $stmt->fetchAll();
    } catch (PDOException $e) {
        $dados['processos'] = [];
        $dados['processos_cliente'] = [];
    }
} 

// ============================================================
// RELATÓRIO DE CLIENTES
// ============================================================
elseif ($tipo_relatorio == 'clientes') {
    try {
        $query = "SELECT 
                    COUNT(*) as total_clientes,
                    SUM(CASE WHEN created_at BETWEEN :data_inicio AND :data_fim THEN 1 ELSE 0 END) as novos_clientes,
                    SUM(CASE WHEN tipo_pessoa = 'fisica' THEN 1 ELSE 0 END) as pessoas_fisicas,
                    SUM(CASE WHEN tipo_pessoa = 'juridica' THEN 1 ELSE 0 END) as pessoas_juridicas
                  FROM clientes
                  WHERE escritorio_id = :escritorio_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':data_inicio' => $data_inicio, ':data_fim' => $data_fim, ':escritorio_id' => $escritorio_id]);
        $dados['clientes'] = $stmt->fetch();
        
        $query = "SELECT 
                    c.nome,
                    COUNT(p.id) as total_processos,
                    MAX(p.created_at) as ultimo_processo
                  FROM clientes c
                  LEFT JOIN processos p ON c.id = p.cliente_id
                  WHERE c.escritorio_id = :escritorio_id
                  GROUP BY c.id
                  ORDER BY total_processos DESC
                  LIMIT 10";
        $stmt = $db->prepare($query);
        $stmt->execute([':escritorio_id' => $escritorio_id]);
        $dados['clientes_top'] = $stmt->fetchAll();
    } catch (PDOException $e) {
        $dados['clientes'] = ['total_clientes' => 0, 'novos_clientes' => 0, 'pessoas_fisicas' => 0, 'pessoas_juridicas' => 0];
        $dados['clientes_top'] = [];
    }
} 

// ============================================================
// RELATÓRIO DE ANDAMENTOS
// ============================================================
elseif ($tipo_relatorio == 'andamentos') {
    try {
        $query = "SELECT 
                    u.nome as usuario_nome,
                    COUNT(a.id) as total_andamentos,
                    DATE(a.created_at) as data
                  FROM andamentos a
                  INNER JOIN usuarios u ON a.usuario_id = u.id
                  WHERE a.created_at BETWEEN :data_inicio AND :data_fim
                  AND u.escritorio_id = :escritorio_id
                  GROUP BY u.id, DATE(a.created_at)
                  ORDER BY data DESC";
        $stmt = $db->prepare($query);
        $stmt->execute([':data_inicio' => $data_inicio, ':data_fim' => $data_fim, ':escritorio_id' => $escritorio_id]);
        $dados['atividades'] = $stmt->fetchAll();
    } catch (PDOException $e) {
        $dados['atividades'] = [];
    }
}

// Gráfico de atividades
try {
    $query = "SELECT 
                DATE(l.created_at) as data,
                COUNT(*) as total
              FROM logs_atividades l
              INNER JOIN usuarios u ON l.usuario_id = u.id
              WHERE l.created_at BETWEEN :data_inicio AND :data_fim
              AND u.escritorio_id = :escritorio_id
              GROUP BY DATE(l.created_at)
              ORDER BY data";
    $stmt = $db->prepare($query);
    $stmt->execute([':data_inicio' => $data_inicio, ':data_fim' => $data_fim, ':escritorio_id' => $escritorio_id]);
    $dados['grafico'] = $stmt->fetchAll();
} catch (PDOException $e) {
    $dados['grafico'] = [];
}

function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatórios - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <script src="assets/js/chart.min.js"></script>
    <script src="assets/js/html2pdf.bundle.min.js"></script>
    <script src="assets/js/xlsx.full.min.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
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
        
        @media (max-width: 1024px) { .main-content { margin-left: 80px; } }
        @media (max-width: 768px) { .main-content { margin-left: 0; padding: 15px; } }
        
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
        
        .page-header { margin-bottom: 25px; }
        .page-title { font-size: 24px; font-weight: 700; color: #1f2937; margin-bottom: 5px; }
        .page-subtitle { color: #6b7280; font-size: 14px; }
        
        .filters-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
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
            letter-spacing: 0.5px;
        }
        
        .filter-group select, .filter-group input {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
            background: white;
            transition: all 0.2s;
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
            transition: all 0.2s;
        }
        
        .btn-filter:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.3);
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
            transition: all 0.2s;
            border-left: 4px solid;
        }
        
        .stat-card.receitas { border-left-color: #10b981; }
        .stat-card.despesas { border-left-color: #ef4444; }
        .stat-card.saldo { border-left-color: #3b82f6; }
        .stat-card.pendente { border-left-color: #f59e0b; }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            width: 48px; height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center; justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }
        
        .stat-value { font-size: 28px; font-weight: 700; color: #1f2937; margin-bottom: 5px; }
        .stat-label { font-size: 13px; color: #6b7280; }
        
        .report-section {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .report-section h3 {
            font-size: 18px; font-weight: 600;
            color: #1f2937; margin-bottom: 20px;
            padding-bottom: 12px; border-bottom: 2px solid #f3f4f6;
        }
        
        .report-section h3 i { color: #667eea; margin-right: 8px; }
        
        .table-responsive { overflow-x: auto; }
        
        .data-table { width: 100%; border-collapse: collapse; }
        
        .data-table th {
            text-align: left; padding: 12px;
            background: #f9fafb; font-weight: 600;
            color: #374151; border-bottom: 1px solid #e5e7eb;
        }
        
        .data-table td { padding: 12px; border-bottom: 1px solid #f3f4f6; color: #4b5563; }
        .data-table tr:hover { background: #f9fafb; }
        
        .badge {
            display: inline-block; padding: 4px 10px;
            border-radius: 20px; font-size: 11px; font-weight: 600;
        }
        
        .badge-success { background: #d1fae5; color: #059669; }
        .badge-warning { background: #fef3c7; color: #d97706; }
        .badge-danger { background: #fee2e2; color: #dc2626; }
        .badge-info { background: #e0e7ff; color: #4f46e5; }
        
        .status-badge {
            display: inline-flex; align-items: center; gap: 5px;
            padding: 4px 10px; border-radius: 20px;
            font-size: 12px; font-weight: 500;
        }
        
        .status-ativo { background: #d1fae5; color: #059669; }
        .status-arquivado { background: #fee2e2; color: #dc2626; }
        .status-aguardando { background: #fef3c7; color: #d97706; }
        .status-suspenso { background: #f3f4f6; color: #6b7280; }
        
        .action-buttons {
            display: flex; gap: 10px;
            justify-content: flex-end; margin-bottom: 20px;
        }
        
        .btn-action {
            padding: 8px 16px; border-radius: 10px;
            font-size: 13px; font-weight: 500;
            cursor: pointer; border: none;
            transition: all 0.2s; color: white;
        }
        
        .btn-pdf { background: #ef4444; }
        .btn-excel { background: #10b981; }
        .btn-print { background: #6b7280; }
        
        .btn-action:hover { transform: translateY(-2px); }
        
        /* Cliente Info Card */
        .cliente-info-card {
            background: #f9fafb;
            border-radius: 12px; padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .cliente-info-item label {
            display: block; font-size: 11px;
            color: #6b7280; text-transform: uppercase;
            letter-spacing: 0.5px; margin-bottom: 4px;
        }
        
        .cliente-info-item span { font-size: 14px; color: #1f2937; font-weight: 500; }
        
        .chart-container { max-width: 100%; height: 300px; }
        
        .empty-state {
            text-align: center; padding: 40px; color: #9ca3af;
        }
        
        .empty-state i { font-size: 48px; margin-bottom: 15px; }
        
        @media (max-width: 1024px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 640px) {
            .stats-grid { grid-template-columns: 1fr; }
            .filters-grid { grid-template-columns: 1fr; }
            .main-content { padding: 15px; }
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
                <span><?php echo e($_SESSION['usuario_nome']); ?></span>
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
            </div>
        </div>
        
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chart-line" style="color: #667eea;"></i> Relatórios
            </h1>
            <p class="page-subtitle">Análise completa de dados financeiros, processos e clientes</p>
        </div>
        
        <!-- Filtros -->
        <div class="filters-card">
            <form method="GET" action="">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label><i class="fas fa-chart-pie"></i> Tipo de Relatório</label>
                        <select name="tipo" onchange="this.form.submit()">
                            <option value="financeiro" <?php echo $tipo_relatorio == 'financeiro' ? 'selected' : ''; ?>>📊 Financeiro</option>
                            <option value="processos" <?php echo $tipo_relatorio == 'processos' ? 'selected' : ''; ?>>⚖️ Processos (Geral)</option>
                            <option value="processos_cliente" <?php echo $tipo_relatorio == 'processos_cliente' ? 'selected' : ''; ?>>👤 Processos por Cliente</option>
                            <option value="clientes" <?php echo $tipo_relatorio == 'clientes' ? 'selected' : ''; ?>>👥 Clientes</option>
                            <option value="andamentos" <?php echo $tipo_relatorio == 'andamentos' ? 'selected' : ''; ?>>📝 Atividades</option>
                        </select>
                    </div>
                    
                    <?php if ($tipo_relatorio == 'processos_cliente'): ?>
                    <div class="filter-group">
                        <label><i class="fas fa-user"></i> Selecione o Cliente</label>
                        <select name="cliente_id" required>
                            <option value="">-- Selecione um cliente --</option>
                            <?php foreach ($dados['clientes_select'] as $cliente): ?>
                                <option value="<?php echo $cliente['id']; ?>" <?php echo $cliente_id == $cliente['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cliente['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-filter"></i> Status do Processo</label>
                        <select name="status_processo">
                            <option value="todos" <?php echo $status_processo == 'todos' ? 'selected' : ''; ?>>Todos</option>
                            <option value="ativo" <?php echo $status_processo == 'ativo' ? 'selected' : ''; ?>>Ativos</option>
                            <option value="aguardando" <?php echo $status_processo == 'aguardando' ? 'selected' : ''; ?>>Aguardando</option>
                            <option value="arquivado" <?php echo $status_processo == 'arquivado' ? 'selected' : ''; ?>>Arquivados</option>
                            <option value="suspenso" <?php echo $status_processo == 'suspenso' ? 'selected' : ''; ?>>Suspensos</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    
                    <div class="filter-group">
                        <label><i class="fas fa-calendar-alt"></i> Data Início</label>
                        <input type="date" name="data_inicio" value="<?php echo e($data_inicio); ?>">
                    </div>
                    <div class="filter-group">
                        <label><i class="fas fa-calendar-alt"></i> Data Fim</label>
                        <input type="date" name="data_fim" value="<?php echo e($data_fim); ?>">
                    </div>
                    <div class="filter-group">
                        <button type="submit" class="btn-filter">
                            <i class="fas fa-filter"></i> Filtrar
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- Botões de Ação -->
        <div class="action-buttons">
            <button class="btn-action btn-pdf" onclick="exportarPDF()">
                <i class="fas fa-file-pdf"></i> Exportar PDF
            </button>
            <button class="btn-action btn-excel" onclick="exportarExcel()">
                <i class="fas fa-file-excel"></i> Exportar Excel
            </button>
            <button class="btn-action btn-print" onclick="window.print()">
                <i class="fas fa-print"></i> Imprimir
            </button>
        </div>
        
        <!-- Conteúdo do Relatório -->
        <div id="relatorioConteudo">
            
            <!-- ============================================================ -->
            <!-- RELATÓRIO: PROCESSOS POR CLIENTE (NOVO)                     -->
            <!-- ============================================================ -->
            <?php if ($tipo_relatorio == 'processos_cliente'): ?>
                
                <?php if (!$cliente_id): ?>
                    <div class="empty-state">
                        <i class="fas fa-search"></i>
                        <p>Selecione um cliente para visualizar seus processos</p>
                        <p style="font-size: 13px; color: #9ca3af;">Use o filtro acima para buscar um cliente</p>
                    </div>
                <?php elseif (empty($dados['processos'])): ?>
                    <div class="empty-state">
                        <i class="fas fa-folder-open"></i>
                        <p>Nenhum processo encontrado para este cliente</p>
                        <p style="font-size: 13px; color: #9ca3af;">Tente ajustar os filtros de data ou status</p>
                    </div>
                <?php else: ?>
                    <!-- Informações do Cliente -->
                    <div class="cliente-info-card">
                        <div class="cliente-info-item">
                            <label><i class="fas fa-user"></i> Cliente</label>
                            <span><?php echo htmlspecialchars($dados['cliente']['nome'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="cliente-info-item">
                            <label><i class="fas fa-envelope"></i> Email</label>
                            <span><?php echo htmlspecialchars($dados['cliente']['email'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="cliente-info-item">
                            <label><i class="fas fa-phone"></i> Telefone</label>
                            <span><?php echo htmlspecialchars($dados['cliente']['telefone'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="cliente-info-item">
                            <label><i class="fas fa-id-card"></i> Documento</label>
                            <span><?php echo htmlspecialchars($dados['cliente']['cpf_cnpj'] ?? 'N/A'); ?></span>
                        </div>
                    </div>
                    
                    <!-- Estatísticas -->
                    <div class="stats-grid">
                        <div class="stat-card saldo">
                            <div class="stat-icon" style="background: #e0e7ff; color: #3b82f6;">
                                <i class="fas fa-gavel"></i>
                            </div>
                            <div class="stat-value"><?php echo $dados['estatisticas']['total'] ?? 0; ?></div>
                            <div class="stat-label">Total de Processos</div>
                        </div>
                        <div class="stat-card receitas">
                            <div class="stat-icon" style="background: #d1fae5; color: #10b981;">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-value"><?php echo $dados['estatisticas']['ativos'] ?? 0; ?></div>
                            <div class="stat-label">Ativos</div>
                        </div>
                        <div class="stat-card pendente">
                            <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                            <div class="stat-value"><?php echo $dados['estatisticas']['aguardando'] ?? 0; ?></div>
                            <div class="stat-label">Aguardando</div>
                        </div>
                        <div class="stat-card despesas">
                            <div class="stat-icon" style="background: #fee2e2; color: #dc2626;">
                                <i class="fas fa-archive"></i>
                            </div>
                            <div class="stat-value"><?php echo $dados['estatisticas']['arquivados'] ?? 0; ?></div>
                            <div class="stat-label">Arquivados</div>
                        </div>
                    </div>
                    
                    <!-- Tabela de Processos -->
                    <div class="report-section">
                        <h3><i class="fas fa-list"></i> Processos de <?php echo htmlspecialchars($dados['cliente']['nome'] ?? ''); ?></h3>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Nº Processo</th>
                                        <th>Tipo</th>
                                        <th>Status</th>
                                        <th>Fase</th>
                                        <th>Vara/Tribunal</th>
                                        <th>Valor Causa</th>
                                        <th>Data Abertura</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dados['processos'] as $proc): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($proc['numero_processo'] ?? 'N/A'); ?></strong></td>
                                            <td><?php echo htmlspecialchars($proc['tipo_processo_nome'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $proc['status']; ?>">
                                                    <?php echo ucfirst($proc['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($proc['fase'] ?? 'N/A'); ?></td>
                                            <td><?php echo htmlspecialchars($proc['vara'] ?? 'N/A'); ?></td>
                                            <td>R$ <?php echo number_format($proc['valor_causa'] ?? 0, 2, ',', '.'); ?></td>
                                            <td><?php echo date('d/m/Y', strtotime($proc['created_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
                
            <?php elseif ($tipo_relatorio == 'financeiro'): ?>
                <!-- Relatório Financeiro (ORIGINAL MANTIDO) -->
                <div class="stats-grid">
                    <div class="stat-card receitas">
                        <div class="stat-icon" style="background: #d1fae5; color: #10b981;">
                            <i class="fas fa-arrow-up"></i>
                        </div>
                        <div class="stat-value">R$ <?php echo number_format($dados['resumo']['total_receitas'] ?? 0, 2, ',', '.'); ?></div>
                        <div class="stat-label">Total Receitas</div>
                    </div>
                    <div class="stat-card despesas">
                        <div class="stat-icon" style="background: #fee2e2; color: #ef4444;">
                            <i class="fas fa-arrow-down"></i>
                        </div>
                        <div class="stat-value">R$ <?php echo number_format($dados['resumo']['total_despesas'] ?? 0, 2, ',', '.'); ?></div>
                        <div class="stat-label">Total Despesas</div>
                    </div>
                    <div class="stat-card saldo">
                        <div class="stat-icon" style="background: #e0e7ff; color: #3b82f6;">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <div class="stat-value">R$ <?php echo number_format(($dados['resumo']['total_receitas'] ?? 0) - ($dados['resumo']['total_despesas'] ?? 0), 2, ',', '.'); ?></div>
                        <div class="stat-label">Saldo do Período</div>
                    </div>
                    <div class="stat-card pendente">
                        <div class="stat-icon" style="background: #fef3c7; color: #f59e0b;">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-value">R$ <?php echo number_format(($dados['resumo']['receber_pendente'] ?? 0) + ($dados['resumo']['pagar_pendente'] ?? 0), 2, ',', '.'); ?></div>
                        <div class="stat-label">Pendente</div>
                    </div>
                </div>
                
                <div class="report-section">
                    <h3><i class="fas fa-table"></i> Detalhamento por Tipo</h3>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Total Pago</th>
                                    <th>Total Pendente</th>
                                    <th>Total Vencido</th>
                                    <th>Transações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dados['financeiro'] as $item): ?>
                                    <tr>
                                        <td><strong><?php echo $item['tipo'] == 'receber' ? '📈 Receitas' : '📉 Despesas'; ?></strong></td>
                                        <td>R$ <?php echo number_format($item['total_pago'], 2, ',', '.'); ?></td>
                                        <td>R$ <?php echo number_format($item['total_pendente'], 2, ',', '.'); ?></td>
                                        <td>R$ <?php echo number_format($item['total_vencido'], 2, ',', '.'); ?></td>
                                        <td><?php echo $item['total_transacoes']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
            <?php elseif ($tipo_relatorio == 'processos'): ?>
                <!-- Relatório de Processos Geral (ORIGINAL MANTIDO) -->
                <div class="stats-grid">
                    <div class="stat-card saldo">
                        <div class="stat-icon" style="background: #e0e7ff; color: #4f46e5;">
                            <i class="fas fa-gavel"></i>
                        </div>
                        <div class="stat-value"><?php echo array_sum(array_column($dados['processos'], 'total_processos')); ?></div>
                        <div class="stat-label">Total de Processos</div>
                    </div>
                    <div class="stat-card receitas">
                        <div class="stat-icon" style="background: #d1fae5; color: #10b981;">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-value"><?php echo array_sum(array_column(array_filter($dados['processos'], function($p) { return $p['status'] == 'ativo'; }), 'total_processos')); ?></div>
                        <div class="stat-label">Ativos</div>
                    </div>
                    <div class="stat-card pendente">
                        <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
                            <i class="fas fa-hourglass-half"></i>
                        </div>
                        <div class="stat-value"><?php echo array_sum(array_column(array_filter($dados['processos'], function($p) { return $p['status'] == 'aguardando'; }), 'total_processos')); ?></div>
                        <div class="stat-label">Aguardando</div>
                    </div>
                    <div class="stat-card despesas">
                        <div class="stat-icon" style="background: #fee2e2; color: #dc2626;">
                            <i class="fas fa-archive"></i>
                        </div>
                        <div class="stat-value"><?php echo array_sum(array_column(array_filter($dados['processos'], function($p) { return $p['status'] == 'arquivado'; }), 'total_processos')); ?></div>
                        <div class="stat-label">Arquivados</div>
                    </div>
                </div>
                
                <div class="report-section">
                    <h3><i class="fas fa-chart-bar"></i> Processos por Fase e Status</h3>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Fase</th>
                                    <th>Status</th>
                                    <th>Total Processos</th>
                                    <th>Valor Total da Causa</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dados['processos'] as $item): ?>
                                    <tr>
                                        <td><?php echo ucfirst($item['fase']); ?></td>
                                        <td>
                                            <span class="badge <?php echo $item['status'] == 'ativo' ? 'badge-success' : ($item['status'] == 'aguardando' ? 'badge-warning' : 'badge-danger'); ?>">
                                                <?php echo ucfirst($item['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo $item['total_processos']; ?></td>
                                        <td>R$ <?php echo number_format($item['total_valor_causa'], 2, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="report-section">
                    <h3><i class="fas fa-trophy"></i> Top 10 Clientes com Mais Processos</h3>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>Total Processos</th>
                                    <th>Ativos</th>
                                    <th>Arquivados</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dados['processos_cliente'] as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['cliente_nome'] ?? 'Sem cliente'); ?></td>
                                        <td><?php echo $item['total_processos']; ?></td>
                                        <td><?php echo $item['ativos']; ?></td>
                                        <td><?php echo $item['arquivados']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
            <?php elseif ($tipo_relatorio == 'clientes'): ?>
                <!-- Relatório de Clientes (ORIGINAL MANTIDO) -->
                <div class="stats-grid">
                    <div class="stat-card saldo">
                        <div class="stat-icon" style="background: #e0e7ff; color: #4f46e5;">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-value"><?php echo $dados['clientes']['total_clientes'] ?? 0; ?></div>
                        <div class="stat-label">Total de Clientes</div>
                    </div>
                    <div class="stat-card receitas">
                        <div class="stat-icon" style="background: #d1fae5; color: #10b981;">
                            <i class="fas fa-user-plus"></i>
                        </div>
                        <div class="stat-value"><?php echo $dados['clientes']['novos_clientes'] ?? 0; ?></div>
                        <div class="stat-label">Novos Clientes</div>
                    </div>
                    <div class="stat-card pendente">
                        <div class="stat-icon" style="background: #fef3c7; color: #d97706;">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="stat-value"><?php echo $dados['clientes']['pessoas_fisicas'] ?? 0; ?></div>
                        <div class="stat-label">Pessoas Físicas</div>
                    </div>
                    <div class="stat-card despesas">
                        <div class="stat-icon" style="background: #fee2e2; color: #dc2626;">
                            <i class="fas fa-building"></i>
                        </div>
                        <div class="stat-value"><?php echo $dados['clientes']['pessoas_juridicas'] ?? 0; ?></div>
                        <div class="stat-label">Pessoas Jurídicas</div>
                    </div>
                </div>
                
                <div class="report-section">
                    <h3><i class="fas fa-trophy"></i> Top Clientes por Processos</h3>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>Total Processos</th>
                                    <th>Último Processo</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dados['clientes_top'] as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['nome']); ?></td>
                                        <td><?php echo $item['total_processos']; ?></td>
                                        <td><?php echo $item['ultimo_processo'] ? date('d/m/Y', strtotime($item['ultimo_processo'])) : '-'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
            <?php elseif ($tipo_relatorio == 'andamentos'): ?>
                <!-- Relatório de Atividades (ORIGINAL MANTIDO) -->
                <div class="stats-grid">
                    <div class="stat-card saldo">
                        <div class="stat-icon" style="background: #e0e7ff; color: #4f46e5;">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <div class="stat-value"><?php echo array_sum(array_column($dados['atividades'], 'total_andamentos')); ?></div>
                        <div class="stat-label">Total de Atividades</div>
                    </div>
                    <div class="stat-card receitas">
                        <div class="stat-icon" style="background: #d1fae5; color: #10b981;">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="stat-value"><?php echo count(array_unique(array_column($dados['atividades'], 'usuario_nome'))); ?></div>
                        <div class="stat-label">Usuários Ativos</div>
                    </div>
                </div>
                
                <div class="report-section">
                    <h3><i class="fas fa-calendar-alt"></i> Atividades por Usuário</h3>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Usuário</th>
                                    <th>Total Andamentos</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dados['atividades'] as $item): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y', strtotime($item['data'])); ?></td>
                                        <td><?php echo htmlspecialchars($item['usuario_nome']); ?></td>
                                        <td><?php echo $item['total_andamentos']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Gráfico de Atividades -->
            <div class="report-section">
                <h3><i class="fas fa-chart-line"></i> Movimentações no Sistema</h3>
                <div class="chart-container">
                    <canvas id="graficoAtividades"></canvas>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx/dist/xlsx.full.min.js"></script>
    <script>
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.classList.toggle('collapsed');
                localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed'));
            }
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
                sidebar.classList.add('collapsed');
            }
        });
        
        // Gráfico
        var ctx = document.getElementById('graficoAtividades').getContext('2d');
        var dadosGrafico = <?php 
            $labels = [];
            $valores = [];
            foreach ($dados['grafico'] as $item) {
                $labels[] = date('d/m', strtotime($item['data']));
                $valores[] = $item['total'];
            }
            echo json_encode(['labels' => $labels, 'valores' => $valores]);
        ?>;
        
        if (dadosGrafico.labels.length > 0) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: dadosGrafico.labels,
                    datasets: [{
                        label: 'Atividades por Dia',
                        data: dadosGrafico.valores,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        borderWidth: 3,
                        pointBackgroundColor: '#667eea',
                        pointBorderColor: 'white',
                        pointBorderWidth: 2,
                        pointRadius: 5,
                        pointHoverRadius: 7,
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: true,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                usePointStyle: true,
                                boxWidth: 10
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: '#f3f4f6' },
                            title: { display: true, text: 'Quantidade de Atividades', color: '#6b7280' }
                        },
                        x: {
                            grid: { display: false },
                            title: { display: true, text: 'Data', color: '#6b7280' }
                        }
                    }
                }
            });
        } else {
            ctx.canvas.parentElement.innerHTML = '<div class="empty-state"><i class="fas fa-chart-line"></i><p>Nenhum dado disponível para o gráfico</p></div>';
        }
        
        function exportarPDF() {
    // Mostrar loading
    const btn = document.querySelector('.btn-pdf');
    const originalHTML = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Gerando PDF...';
    btn.disabled = true;
    
    const tipo = '<?php echo $tipo_relatorio; ?>';
    const dataInicio = '<?php echo date('d/m/Y', strtotime($data_inicio)); ?>';
    const dataFim = '<?php echo date('d/m/Y', strtotime($data_fim)); ?>';
    const dataGeracao = '<?php echo date('d/m/Y H:i'); ?>';
    
    <?php if ($tipo_relatorio == 'processos_cliente' && $cliente_id): ?>
    const clienteNome = '<?php echo addslashes(htmlspecialchars($dados['cliente']['nome'] ?? '')); ?>';
    const clienteEmail = '<?php echo addslashes(htmlspecialchars($dados['cliente']['email'] ?? '')); ?>';
    const clienteTelefone = '<?php echo addslashes(htmlspecialchars($dados['cliente']['telefone'] ?? '')); ?>';
    const clienteDocumento = '<?php echo addslashes(htmlspecialchars($dados['cliente']['cpf_cnpj'] ?? '')); ?>';
    const statusFiltro = '<?php echo $status_processo; ?>';
    <?php endif; ?>
    
    // Construir HTML do relatório
    let conteudoHTML = '';
    
    // Cabeçalho
    conteudoHTML += `
    <div style="text-align: center; border-bottom: 3px solid #1a365d; padding-bottom: 20px; margin-bottom: 25px;">
        <h1 style="color: #1a365d; font-size: 24px; margin: 0 0 5px 0; font-family: 'Inter', sans-serif;">
            ⚖️ Sistema do Advogado
        </h1>
        <h2 style="color: #2d3748; font-size: 18px; margin: 0 0 10px 0; font-weight: 600;">
            RELATÓRIO DE PROCESSOS POR CLIENTE
        </h2>
        <div style="display: flex; justify-content: space-between; font-size: 12px; color: #718096; margin-top: 15px;">
            <span>Período: ${dataInicio} a ${dataFim}</span>
            <span>Gerado em: ${dataGeracao}</span>
        </div>
    </div>`;
    
    <?php if ($tipo_relatorio == 'processos_cliente' && $cliente_id && !empty($dados['processos'])): ?>
    
    // Dados do Cliente
    conteudoHTML += `
    <div style="background: #f7fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; margin-bottom: 25px;">
        <h3 style="color: #2d3748; font-size: 14px; margin: 0 0 12px 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;">
            📋 Dados do Cliente
        </h3>
        <table style="width: 100%; font-size: 12px; border-collapse: collapse;">
            <tr>
                <td style="padding: 5px 10px; color: #718096; width: 100px;"><strong>Nome:</strong></td>
                <td style="padding: 5px 10px; color: #2d3748;">${clienteNome}</td>
                <td style="padding: 5px 10px; color: #718096; width: 100px;"><strong>Documento:</strong></td>
                <td style="padding: 5px 10px; color: #2d3748;">${clienteDocumento || 'N/A'}</td>
            </tr>
            <tr>
                <td style="padding: 5px 10px; color: #718096;"><strong>Email:</strong></td>
                <td style="padding: 5px 10px; color: #2d3748;">${clienteEmail || 'N/A'}</td>
                <td style="padding: 5px 10px; color: #718096;"><strong>Telefone:</strong></td>
                <td style="padding: 5px 10px; color: #2d3748;">${clienteTelefone || 'N/A'}</td>
            </tr>
        </table>
    </div>`;
    
    // Resumo Estatístico
    conteudoHTML += `
    <div style="display: flex; gap: 15px; margin-bottom: 25px; flex-wrap: wrap;">
        <div style="flex: 1; min-width: 130px; background: #ebf8ff; border-left: 4px solid #3182ce; padding: 12px; border-radius: 4px;">
            <div style="font-size: 22px; font-weight: bold; color: #2b6cb0;"><?php echo $dados['estatisticas']['total'] ?? 0; ?></div>
            <div style="font-size: 11px; color: #4a5568;">Total de Processos</div>
        </div>
        <div style="flex: 1; min-width: 130px; background: #f0fff4; border-left: 4px solid #38a169; padding: 12px; border-radius: 4px;">
            <div style="font-size: 22px; font-weight: bold; color: #276749;"><?php echo $dados['estatisticas']['ativos'] ?? 0; ?></div>
            <div style="font-size: 11px; color: #4a5568;">Ativos</div>
        </div>
        <div style="flex: 1; min-width: 130px; background: #fffbeb; border-left: 4px solid #d69e2e; padding: 12px; border-radius: 4px;">
            <div style="font-size: 22px; font-weight: bold; color: #975a16;"><?php echo $dados['estatisticas']['aguardando'] ?? 0; ?></div>
            <div style="font-size: 11px; color: #4a5568;">Aguardando</div>
        </div>
        <div style="flex: 1; min-width: 130px; background: #fff5f5; border-left: 4px solid #e53e3e; padding: 12px; border-radius: 4px;">
            <div style="font-size: 22px; font-weight: bold; color: #c53030;"><?php echo $dados['estatisticas']['arquivados'] ?? 0; ?></div>
            <div style="font-size: 11px; color: #4a5568;">Arquivados</div>
        </div>
    </div>`;
    
    <?php if ($status_processo && $status_processo != 'todos'): ?>
    conteudoHTML += `
    <div style="background: #edf2f7; padding: 8px 15px; border-radius: 4px; margin-bottom: 20px; font-size: 12px; color: #4a5568;">
        <strong>Filtro de Status:</strong> ${statusFiltro.charAt(0).toUpperCase() + statusFiltro.slice(1)}
    </div>`;
    <?php endif; ?>
    
    // Tabela de Processos
    conteudoHTML += `
    <h3 style="color: #2d3748; font-size: 14px; margin: 0 0 12px 0; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;">
        📊 Lista de Processos
    </h3>
    <table style="width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 25px;">
        <thead>
            <tr style="background: #2d3748; color: white;">
                <th style="padding: 10px 8px; text-align: left; border: 1px solid #4a5568;">Nº Processo</th>
                <th style="padding: 10px 8px; text-align: left; border: 1px solid #4a5568;">Tipo</th>
                <th style="padding: 10px 8px; text-align: center; border: 1px solid #4a5568;">Status</th>
                <th style="padding: 10px 8px; text-align: left; border: 1px solid #4a5568;">Fase</th>
                <th style="padding: 10px 8px; text-align: left; border: 1px solid #4a5568;">Vara/Tribunal</th>
                <th style="padding: 10px 8px; text-align: right; border: 1px solid #4a5568;">Valor Causa</th>
                <th style="padding: 10px 8px; text-align: center; border: 1px solid #4a5568;">Abertura</th>
            </tr>
        </thead>
        <tbody>`;
    
    <?php foreach ($dados['processos'] as $index => $proc): ?>
    const rowBg<?php echo $index; ?> = <?php echo $index % 2 == 0 ? "'#ffffff'" : "'#f7fafc'"; ?>;
    conteudoHTML += `
            <tr style="background: ${rowBg<?php echo $index; ?>};">
                <td style="padding: 8px; border: 1px solid #e2e8f0; font-weight: 600;"><?php echo addslashes(htmlspecialchars($proc['numero_processo'] ?? 'N/A')); ?></td>
                <td style="padding: 8px; border: 1px solid #e2e8f0;"><?php echo addslashes(htmlspecialchars($proc['tipo_processo_nome'] ?? 'N/A')); ?></td>
                <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;">
                    <span style="display: inline-block; padding: 3px 8px; border-radius: 12px; font-size: 10px; font-weight: 600;
                    <?php if ($proc['status'] == 'ativo'): ?>
                    background: #c6f6d5; color: #276749;
                    <?php elseif ($proc['status'] == 'arquivado'): ?>
                    background: #fed7d7; color: #c53030;
                    <?php elseif ($proc['status'] == 'aguardando'): ?>
                    background: #feebc8; color: #975a16;
                    <?php else: ?>
                    background: #e2e8f0; color: #4a5568;
                    <?php endif; ?>
                    "><?php echo ucfirst($proc['status']); ?></span>
                </td>
                <td style="padding: 8px; border: 1px solid #e2e8f0;"><?php echo addslashes(htmlspecialchars($proc['fase'] ?? 'N/A')); ?></td>
                <td style="padding: 8px; border: 1px solid #e2e8f0;"><?php echo addslashes(htmlspecialchars($proc['vara'] ?? 'N/A')); ?></td>
                <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: right;">R$ <?php echo number_format($proc['valor_causa'] ?? 0, 2, ',', '.'); ?></td>
                <td style="padding: 8px; border: 1px solid #e2e8f0; text-align: center;"><?php echo date('d/m/Y', strtotime($proc['created_at'])); ?></td>
            </tr>`;
    <?php endforeach; ?>
    
    // Totalizador
    conteudoHTML += `
            <tr style="background: #edf2f7; font-weight: bold;">
                <td colspan="5" style="padding: 10px 8px; border: 1px solid #e2e8f0; text-align: right;">Total de Processos:</td>
                <td style="padding: 10px 8px; border: 1px solid #e2e8f0; text-align: right; font-size: 13px;"><?php echo count($dados['processos']); ?></td>
                <td style="padding: 10px 8px; border: 1px solid #e2e8f0;"></td>
            </tr>
        </tbody>
    </table>`;
    
    <?php else: ?>
    conteudoHTML += `
    <div style="text-align: center; padding: 60px 20px; color: #a0aec0;">
        <p style="font-size: 16px;">Nenhum processo encontrado para este cliente.</p>
        <p style="font-size: 12px;">Verifique os filtros aplicados e tente novamente.</p>
    </div>`;
    <?php endif; ?>
    
    // Rodapé
    conteudoHTML += `
    <div style="margin-top: 30px; padding-top: 15px; border-top: 1px solid #e2e8f0; font-size: 10px; color: #a0aec0; text-align: center;">
        <p>Sistema do Advogado - ERP Jurídico | Relatório gerado em ${dataGeracao}</p>
        <p>Este cpf_cnpj é confidencial e destinado ao uso exclusivo do escritório.</p>
    </div>`;
    
    // Criar elemento temporário para gerar PDF
    const tempDiv = document.createElement('div');
    tempDiv.innerHTML = conteudoHTML;
    tempDiv.style.cssText = `
        font-family: 'Inter', 'Helvetica', 'Arial', sans-serif;
        color: #2d3748;
        padding: 30px;
        background: white;
        max-width: 210mm;
        margin: 0 auto;
    `;
    document.body.appendChild(tempDiv);
    
    // Opções do PDF
    const opt = {
        margin: [10, 15, 10, 15],
        filename: 'relatorio_processos_<?php echo $cliente_id ? addslashes(htmlspecialchars(substr($dados['cliente']['nome'] ?? 'cliente', 0, 30))) : 'cliente'; ?>_<?php echo date('Ymd_His'); ?>.pdf',
        image: { type: 'jpeg', quality: 0.98 },
        html2canvas: { 
            scale: 2, 
            logging: false,
            useCORS: true,
            letterRendering: true
        },
        jsPDF: { 
            unit: 'mm', 
            format: 'a4', 
            orientation: 'landscape'
        },
        pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
    };
    
    // Gerar PDF
    html2pdf().set(opt).from(tempDiv).save().then(function() {
        // Limpar elemento temporário
        document.body.removeChild(tempDiv);
        // Restaurar botão
        btn.innerHTML = originalHTML;
        btn.disabled = false;
    }).catch(function(error) {
        console.error('Erro ao gerar PDF:', error);
        document.body.removeChild(tempDiv);
        btn.innerHTML = originalHTML;
        btn.disabled = false;
        alert('Erro ao gerar PDF. Tente usar o botão Imprimir como alternativa.');
    });
}
        
        function exportarExcel() {
            var tabela = document.querySelector('.data-table');
            if (tabela) {
                var wb = XLSX.utils.book_new();
                var ws = XLSX.utils.table_to_sheet(tabela, { raw: true });
                XLSX.utils.book_append_sheet(wb, ws, 'Relatório');
                XLSX.writeFile(wb, 'relatorio_<?php echo $tipo_relatorio; ?>_<?php echo date('Ymd'); ?>.xlsx');
            } else {
                alert('Nenhuma tabela disponível para exportar');
            }
        }
    </script>
</body>
</html>