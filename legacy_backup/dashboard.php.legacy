<?php
declare(strict_types=1);

// Usar novo core para compatibilidade
require_once 'app/Core/legacy.php';

// Se quiser usar o novo controller MVC, descomente abaixo:
// require_once 'app/Core/bootstrap.php';
// Core\Config\Database::fromLegacyConstants();
// $controller = new Modules\Advogado\Controllers\DashboardController();
// $controller->index();
// exit;

// OU acesse via index_new.php?dashboard para usar MVC
// if (isset($_GET['mvc'])) {
//     require_once 'app/Core/bootstrap.php';
//     Core\Config\Database::fromLegacyConstants();
//     $controller = new Modules\Advogado\Controllers\DashboardController();
//     $controller->index();
//     exit;
// }

// 🔐 Proteção de rota com redirect seguro
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php', true, 303);
    exit();
}

// 🔐 GARANTIR QUE O ESCRITORIO_ID ESTÁ NA SESSÃO
$db = Database::getConnection();
if (!isset($_SESSION['escritorio_id']) && isset($_SESSION['usuario_id'])) {
    $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $user = $stmt->fetch();
    if ($user && $user['escritorio_id']) {
        $_SESSION['escritorio_id'] = $user['escritorio_id'];
    }
}

$escritorio_id = $_SESSION['escritorio_id'] ?? 0;

// Se não tem escritório, não pode acessar (exceto superadmin)
if (!$escritorio_id && !isSuperAdmin()) {
    die("Acesso negado: escritório não identificado.");
}

// 🛡️ Headers de segurança
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com; font-src https://fonts.gstatic.com https://cdnjs.cloudflare.com; connect-src 'self' https://cdn.jsdelivr.net; img-src 'self' data:;");

// ============================================================================
// FUNÇÕES AUXILIARES (otimizadas)
// ============================================================================

function e(?string $string): string {
    return htmlspecialchars($string ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function formatarData(?string $data, string $formato = 'd/m/Y H:i'): string {
    if (!$data) return '-';
    try {
        $timestamp = is_numeric($data) ? (int)$data : strtotime($data);
        return $timestamp ? date($formato, $timestamp) : '-';
    } catch (Throwable $e) {
        error_log("Erro ao formatar data: {$e->getMessage()}");
        return '-';
    }
}

function formatarMoeda(float $valor): string {
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

function formatarNumero(float $valor, int $decimais = 0): string {
    return number_format($valor, $decimais, ',', '.');
}

// ============================================================================
// BUSCA DE MÉTRICAS (COM FILTRO POR ESCRITÓRIO)
// ============================================================================

$metricas = [
    'totalClientes' => 0,
    'totalProcessos' => 0,
    'receberVencidas' => 0.0,
    'pagarVencidas' => 0.0,
    'saldoMes' => 0.0,
    'dadosGraficoFinanceiro' => [],
    'fasesDados' => [],
    'processosPorMes' => [],
    'topClientes' => []
];

try {
    // ✅ CORRIGIDO: Total de clientes do escritório
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM clientes WHERE escritorio_id = ?");
    $stmt->execute([$escritorio_id]);
    $metricas['totalClientes'] = (int) ($stmt->fetch()['total'] ?? 0);

    // ✅ CORRIGIDO: Total de processos do escritório ativos
    $stmt = $db->prepare("SELECT COUNT(*) as total FROM processos p 
        INNER JOIN clientes c ON p.cliente_id = c.id 
        WHERE c.escritorio_id = ? AND p.status != 'arquivado'");
    $stmt->execute([$escritorio_id]);
    $metricas['totalProcessos'] = (int) ($stmt->fetch()['total'] ?? 0);

    // ✅ CORRIGIDO: Receber vencidas do escritório
    $stmt = $db->prepare("SELECT COALESCE(SUM(f.valor), 0) as total 
        FROM financeiro f
        INNER JOIN clientes c ON f.cliente_id = c.id
        WHERE f.tipo = 'receber' 
        AND f.status = 'pendente' 
        AND f.data_vencimento < CURDATE()
        AND c.escritorio_id = ?");
    $stmt->execute([$escritorio_id]);
    $metricas['receberVencidas'] = (float) ($stmt->fetch()['total'] ?? 0);

    // ✅ CORRIGIDO: Pagar vencidas do escritório
    $stmt = $db->prepare("SELECT COALESCE(SUM(f.valor), 0) as total 
        FROM financeiro f
        INNER JOIN clientes c ON f.cliente_id = c.id
        WHERE f.tipo = 'pagar' 
        AND f.status = 'pendente' 
        AND f.data_vencimento < CURDATE()
        AND c.escritorio_id = ?");
    $stmt->execute([$escritorio_id]);
    $metricas['pagarVencidas'] = (float) ($stmt->fetch()['total'] ?? 0);

    // ✅ CORRIGIDO: Saldo do mês atual
    $stmt = $db->prepare("SELECT 
        COALESCE(SUM(CASE WHEN f.tipo='receber' AND f.status='pago' THEN f.valor ELSE 0 END), 0) as recebido,
        COALESCE(SUM(CASE WHEN f.tipo='pagar' AND f.status='pago' THEN f.valor ELSE 0 END), 0) as pago
        FROM financeiro f
        INNER JOIN clientes c ON f.cliente_id = c.id
        WHERE MONTH(f.data_pagamento) = MONTH(CURRENT_DATE()) 
        AND YEAR(f.data_pagamento) = YEAR(CURRENT_DATE())
        AND c.escritorio_id = ?");
    $stmt->execute([$escritorio_id]);
    $financas = $stmt->fetch();
    $metricas['saldoMes'] = ((float) ($financas['recebido'] ?? 0)) - ((float) ($financas['pago'] ?? 0));

    // 📊 Dados para gráfico financeiro (últimos 12 meses)
    $mesesNomes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
    for ($i = 1; $i <= 12; $i++) {
        $metricas['dadosGraficoFinanceiro'][] = [
            'mes' => $mesesNomes[$i-1],
            'recebido' => 0,
            'pago' => 0
        ];
    }
    
    $stmt = $db->prepare("SELECT 
        MONTH(f.data_pagamento) as mes,
        COALESCE(SUM(CASE WHEN f.tipo='receber' AND f.status='pago' THEN f.valor ELSE 0 END), 0) as recebido,
        COALESCE(SUM(CASE WHEN f.tipo='pagar' AND f.status='pago' THEN f.valor ELSE 0 END), 0) as pago
        FROM financeiro f
        INNER JOIN clientes c ON f.cliente_id = c.id
        WHERE YEAR(f.data_pagamento) = YEAR(CURRENT_DATE())
        AND c.escritorio_id = ?
        GROUP BY MONTH(f.data_pagamento)");
    $stmt->execute([$escritorio_id]);
    foreach ($stmt->fetchAll() as $row) {
        $mesIdx = ((int) $row['mes']) - 1;
        if (isset($metricas['dadosGraficoFinanceiro'][$mesIdx])) {
            $metricas['dadosGraficoFinanceiro'][$mesIdx]['recebido'] = (float) ($row['recebido'] ?? 0);
            $metricas['dadosGraficoFinanceiro'][$mesIdx]['pago'] = (float) ($row['pago'] ?? 0);
        }
    }

    // 📊 Processos por Fase do escritório
    $fasesMap = [
        'tratativa' => '1ª Tratativa',
        'analise' => '2ª Análise', 
        'administrativo' => '3ª Administrativo',
        'judicial' => '4ª Judicial',
        'concluido' => '5ª Concluído',
        'desistente' => '6ª Desistente'
    ];
    
    foreach ($fasesMap as $valor) {
        $metricas['fasesDados'][$valor] = 0;
    }
    
    $stmt = $db->prepare("SELECT p.fase, COUNT(*) as total 
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE p.status != 'arquivado' AND c.escritorio_id = ?
        GROUP BY p.fase");
    $stmt->execute([$escritorio_id]);
    foreach ($stmt->fetchAll() as $p) {
        if (isset($fasesMap[$p['fase']])) {
            $metricas['fasesDados'][$fasesMap[$p['fase']]] = (int) $p['total'];
        }
    }

    // 📊 Processos criados por mês (últimos 12 meses)
    for ($i = 11; $i >= 0; $i--) {
        $data = strtotime("-$i months");
        $metricas['processosPorMes'][] = [
            'mes' => date('M/Y', $data),
            'total' => 0
        ];
    }
    
    $stmt = $db->prepare("SELECT 
        DATE_FORMAT(p.created_at, '%b/%Y') as mes,
        COUNT(*) as total
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE p.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
        AND c.escritorio_id = ?
        GROUP BY YEAR(p.created_at), MONTH(p.created_at)");
    $stmt->execute([$escritorio_id]);
    foreach ($stmt->fetchAll() as $row) {
        foreach ($metricas['processosPorMes'] as &$item) {
            if ($item['mes'] === $row['mes']) {
                $item['total'] = (int) $row['total'];
                break;
            }
        }
    }

    // ✅ CORRIGIDO: Top 5 clientes do escritório com mais processos
    $stmt = $db->prepare("SELECT 
        c.nome,
        COUNT(p.id) as total_processos
        FROM clientes c
        LEFT JOIN processos p ON p.cliente_id = c.id
        WHERE c.escritorio_id = ?
        GROUP BY c.id
        ORDER BY total_processos DESC
        LIMIT 5");
    $stmt->execute([$escritorio_id]);
    $metricas['topClientes'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Erro ao buscar métricas: " . $e->getMessage());
}

// Extrair variáveis para o template
extract($metricas, EXTR_SKIP);

// ============================================================================
// AGENDA E COMPROMISSOS (COM FILTRO POR ESCRITÓRIO)
// ============================================================================

$proximosCompromissos = $audiencias = $tarefasPendentes = [];

try {
    $stmt = $db->prepare("SELECT a.*, c.nome as cliente_nome, p.numero as processo_numero 
        FROM agenda a 
        LEFT JOIN clientes c ON a.cliente_id = c.id 
        LEFT JOIN processos p ON a.processo_id = p.id 
        WHERE a.data_inicio >= NOW() 
        AND a.status = 'pendente'
        AND c.escritorio_id = ?
        ORDER BY a.data_inicio ASC LIMIT 10");
    $stmt->execute([$escritorio_id]);
    $proximosCompromissos = $stmt->fetchAll();

    $stmt = $db->prepare("SELECT a.*, c.nome as cliente_nome, p.numero as processo_numero 
        FROM agenda a 
        LEFT JOIN clientes c ON a.cliente_id = c.id 
        LEFT JOIN processos p ON a.processo_id = p.id 
        WHERE a.tipo = 'audiencia' 
        AND a.data_inicio >= NOW() 
        AND c.escritorio_id = ?
        ORDER BY a.data_inicio ASC LIMIT 5");
    $stmt->execute([$escritorio_id]);
    $audiencias = $stmt->fetchAll();

    $stmt = $db->prepare("SELECT a.*, c.nome as cliente_nome, p.numero as processo_numero 
        FROM agenda a 
        LEFT JOIN clientes c ON a.cliente_id = c.id 
        LEFT JOIN processos p ON a.processo_id = p.id 
        WHERE a.tipo = 'tarefa' 
        AND a.status = 'pendente'
        AND c.escritorio_id = ?
        ORDER BY a.data_inicio ASC LIMIT 5");
    $stmt->execute([$escritorio_id]);
    $tarefasPendentes = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Erro ao buscar agenda: " . $e->getMessage());
}

// ============================================================================
// LISTAS RECENTES (COM FILTRO POR ESCRITÓRIO)
// ============================================================================

$ultimosClientes = $processosRecentes = $ultimosAndamentos = [];

try {
    $stmt = $db->prepare("SELECT id, nome, cpf_cnpj, telefone, email, created_at 
        FROM clientes 
        WHERE escritorio_id = ? 
        ORDER BY created_at DESC LIMIT 5");
    $stmt->execute([$escritorio_id]);
    $ultimosClientes = $stmt->fetchAll();

    $stmt = $db->prepare("SELECT 
        p.id, p.numero, p.valor_causa, p.fase, p.status,
        c.nome as cliente_nome,
        COALESCE(tp.nome, 'Não definido') as tipo_nome
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        LEFT JOIN tipos_processo tp ON p.tipo_id = tp.id
        WHERE c.escritorio_id = ?
        ORDER BY p.created_at DESC LIMIT 5");
    $stmt->execute([$escritorio_id]);
    $processosRecentes = $stmt->fetchAll();

    $stmt = $db->prepare("SELECT 
        a.data, a.descricao,
        p.numero as processo_numero,
        c.nome as cliente_nome
        FROM andamentos a
        JOIN processos p ON a.processo_id = p.id
        JOIN clientes c ON p.cliente_id = c.id
        WHERE c.escritorio_id = ?
        ORDER BY a.created_at DESC LIMIT 10");
    $stmt->execute([$escritorio_id]);
    $ultimosAndamentos = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Erro ao buscar listas: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Dashboard jurídico Sistema do Advogado - Gestão de processos e clientes">
    <title>Sistema do Advogado - Dashboard</title>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0"></script>
    
    <style>
        :root {
            --primary: #667eea;
            --primary-dark: #5568d3;
            --secondary: #764ba2;
            --success: #10b981;
            --danger: #ef4444;
            --warning: #f59e0b;
            --info: #6366f1;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-500: #6b7280;
            --gray-700: #374151;
            --gray-900: #111827;
            --shadow-sm: 0 1px 2px rgba(0,0,0,0.05);
            --shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
            --radius: 16px;
            --radius-sm: 10px;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: var(--gray-100);
            color: var(--gray-900);
            line-height: 1.5;
        }

        .main-content {
            margin-left: 280px;
            min-height: 100vh;
        }

        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            padding: 20px;
        }

        .card {
            background: white;
            border-radius: var(--radius);
            padding: 24px;
            box-shadow: var(--shadow);
            transition: transform 0.2s, box-shadow 0.2s;
            position: relative;
            overflow: hidden;
        }

        .card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .card-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
        }

        .card-value {
            font-size: 32px;
            font-weight: 700;
            color: var(--gray-900);
            margin-bottom: 4px;
        }

        .card-label {
            color: var(--gray-500);
            font-size: 14px;
            font-weight: 500;
        }

        .card-link {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            margin-top: 12px;
            color: var(--primary);
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            transition: gap 0.2s;
        }

        .card-link:hover {
            gap: 8px;
        }

        .grid-2col {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            padding: 0 20px;
        }

        .grid-3col {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            padding: 0 20px;
        }

        @media (max-width: 1200px) {
            .grid-3col { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 992px) {
            .grid-2col, .grid-3col { grid-template-columns: 1fr; }
        }

        .table-container, .agenda-container {
            background: white;
            border-radius: var(--radius);
            padding: 24px;
            margin: 20px;
            box-shadow: var(--shadow);
        }

        .table-container h3, .agenda-container h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            color: var(--gray-900);
            font-size: 18px;
            font-weight: 600;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        thead {
            background: var(--gray-50);
            border-bottom: 2px solid var(--gray-200);
        }

        th {
            padding: 14px 16px;
            text-align: left;
            font-weight: 600;
            color: var(--gray-700);
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        td {
            padding: 14px 16px;
            border-bottom: 1px solid var(--gray-200);
            color: var(--gray-900);
        }

        tbody tr:hover {
            background: var(--gray-50);
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .badge-audiencia { background: #fee2e2; color: #dc2626; }
        .badge-tarefa { background: #e0e7ff; color: #4f46e5; }
        .badge-reuniao { background: #d1fae5; color: #059669; }

        .evento-item {
            padding: 14px 16px;
            border-left: 4px solid var(--primary);
            margin-bottom: 12px;
            background: var(--gray-50);
            border-radius: 0 8px 8px 0;
            transition: all 0.2s;
        }

        .evento-item:hover {
            background: var(--gray-100);
            transform: translateX(4px);
        }

        .evento-titulo {
            font-weight: 600;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .evento-data {
            font-size: 13px;
            color: var(--gray-500);
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            font-size: 12px;
            font-weight: 500;
            border: none;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }
        .btn-primary:hover { transform: translateY(-2px); }

        .btn-success {
            background: linear-gradient(135deg, var(--success), #059669);
            color: white;
        }
        .btn-success:hover { transform: translateY(-2px); }

        .btn-info {
            background: linear-gradient(135deg, var(--info), #8b5cf6);
            color: white;
        }
        .btn-info:hover { transform: translateY(-2px); }

        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }

        /* ESTILOS DO ÍCONE DA CALCULADORA */
        .calculator-icon {
            transition: all 0.3s ease;
            position: relative;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 25px;
            padding: 8px 20px !important;
            margin-left: 15px;
            color: white !important;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            border: none;
            font-size: 14px;
            font-weight: 500;
        }
        
        .calculator-icon i {
            font-size: 1.2rem;
        }
        
        .calculator-icon:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
            color: white !important;
        }
        
        /* MODAL CUSTOMIZADO DA CALCULADORA */
        .calculator-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            z-index: 10000;
            justify-content: center;
            align-items: center;
            backdrop-filter: blur(4px);
        }

        .calculator-modal.show {
            display: flex;
        }

        .calculator-modal-content {
            background: white;
            border-radius: 20px;
            width: 90%;
            max-width: 520px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalSlideIn 0.3s ease;
            box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(-30px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .calculator-modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px 24px;
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-radius: 20px 20px 0 0;
        }

        .calculator-modal-header h5 {
            margin: 0;
            font-size: 18px;
            font-weight: 600;
        }

        .calculator-modal-header h5 i {
            margin-right: 10px;
        }

        .calculator-modal-header .close {
            background: none;
            border: none;
            color: white;
            font-size: 28px;
            cursor: pointer;
            line-height: 1;
            transition: transform 0.2s;
        }

        .calculator-modal-header .close:hover {
            transform: scale(1.1);
        }

        .calculator-modal-body {
            padding: 24px;
        }

        /* Tabs da Calculadora */
        .calculator-tabs {
            display: flex;
            gap: 12px;
            margin-bottom: 24px;
            border-bottom: 2px solid var(--gray-200);
            padding-bottom: 8px;
        }

        .tab-btn {
            background: none;
            border: none;
            padding: 10px 20px;
            cursor: pointer;
            font-weight: 600;
            color: var(--gray-500);
            transition: all 0.3s;
            font-size: 14px;
            border-radius: 8px;
        }

        .tab-btn:hover {
            color: var(--primary);
            background: var(--gray-50);
        }

        .tab-btn.active {
            color: var(--primary);
            border-bottom: 3px solid var(--primary);
            border-radius: 0;
        }

        .tab-pane {
            display: none;
        }

        .tab-pane.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Display da Calculadora */
        .calculator-display {
            margin-bottom: 20px;
        }

        .calculator-display input {
            width: 100%;
            padding: 16px;
            font-size: 28px;
            text-align: right;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            font-family: 'Courier New', monospace;
            background: var(--gray-50);
            font-weight: 600;
        }

        .calculator-display input:focus {
            outline: none;
            border-color: var(--primary);
        }

       /* Botões da Calculadora */
.calculator-buttons {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.calc-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 10px;
}

.calc-btn {
    padding: 14px;
    font-size: 18px;
    font-weight: 600;
    border: none;
    border-radius: 12px;
    cursor: pointer;
    background: #f3f4f6;
    transition: all 0.2s;
    color: #374151;
}

.calc-btn:hover {
    transform: scale(0.96);
    background: #d1d5db;  /* Cinza mais escuro */
    color: #111827;
}

.operator {
    background: #fef3c7;
    color: #d97706;
}

.operator:hover {
    background: #fde68a;  /* Amarelo mais escuro */
    color: #b45309;
}

.equal {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
}

.equal:hover {
    background: linear-gradient(135deg, #059669, #047857);
    transform: scale(0.96);
}

.clear {
    background: #fee2e2;
    color: #dc2626;
}

.clear:hover {
    background: #fecaca;  /* Vermelho mais escuro */
    color: #b91c1c;
}

.compound-link {
    background: linear-gradient(135deg, #8b5cf6, #6366f1);
    color: white;
}

.compound-link:hover {
    background: linear-gradient(135deg, #7c3aed, #5b21b6);
    transform: scale(0.96);
}

        /* Formulário Juros Compostos */
        .compound-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-weight: 600;
            color: var(--gray-700);
            font-size: 14px;
        }

        .form-group label i {
            margin-right: 8px;
            color: var(--primary);
        }

        .form-group input {
            padding: 12px 16px;
            border: 2px solid var(--gray-200);
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.2s;
        }

        .form-group input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .calc-compound-btn {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border: none;
            padding: 14px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            font-size: 15px;
            transition: all 0.2s;
        }

        .calc-compound-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .compound-result {
            margin-top: 20px;
            padding: 16px;
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            border-radius: 12px;
            border-left: 4px solid #10b981;
        }

        .compound-result #result-value {
            font-size: 14px;
            line-height: 1.6;
        }

        .compound-result #result-value strong {
            color: #065f46;
        }

        .top-bar {
            position: sticky;
            top: 0;
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 24px;
            background: white;
            border-bottom: 1px solid var(--gray-200);
            z-index: 100;
        }

        .search-bar input {
            padding: 10px 16px;
            border: 1px solid var(--gray-200);
            border-radius: var(--radius-sm);
            font-size: 14px;
            width: 280px;
        }

        .search-bar input:focus {
            border-color: var(--primary);
            outline: none;
        }

        .user-menu {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            position: relative;
        }

        .user-name {
            font-size: 14px;
            font-weight: 500;
            color: var(--gray-700);
            display: none;
        }

        @media (min-width: 768px) {
            .user-name {
                display: inline-block;
            }
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .user-avatar:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .user-dropdown {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            width: 280px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            z-index: 1000;
            overflow: hidden;
            animation: dropdownFadeIn 0.2s ease;
            display: none;
        }

        .user-dropdown.show {
            display: block !important;
        }

        @keyframes dropdownFadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dropdown-header {
            padding: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }

        .dropdown-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .dropdown-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .dropdown-avatar i {
            font-size: 32px;
        }

        .dropdown-info {
            flex: 1;
        }

        .dropdown-info strong {
            display: block;
            font-size: 14px;
            margin-bottom: 4px;
        }

        .dropdown-info small {
            font-size: 11px;
            opacity: 0.8;
        }

        .dropdown-divider {
            height: 1px;
            background: var(--gray-200);
            margin: 8px 0;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            color: var(--gray-700);
            text-decoration: none;
            transition: background 0.2s;
            font-size: 14px;
        }

        .dropdown-item:hover {
            background: var(--gray-50);
        }

        .dropdown-item i {
            width: 20px;
            color: var(--gray-500);
        }

        .logout-item {
            color: var(--danger);
        }

        .logout-item i {
            color: var(--danger);
        }

        .notifications-wrapper {
            position: relative;
        }

        .notifications-trigger {
            cursor: pointer;
            padding: 8px;
            border-radius: 8px;
            transition: background 0.2s;
            position: relative;
        }

        .notifications-trigger:hover {
            background: var(--gray-50);
        }

        .notification-badge {
            position: absolute;
            top: -2px;
            right: -2px;
            background: var(--danger);
            color: white;
            font-size: 10px;
            padding: 2px 6px;
            border-radius: 10px;
            min-width: 18px;
            text-align: center;
        }

        .notifications-modal {
            position: absolute;
            top: calc(100% + 10px);
            right: 0;
            width: 380px;
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            z-index: 1000;
            overflow: hidden;
            animation: modalFadeIn 0.2s ease;
            display: none;
        }

        .notifications-modal.show {
            display: block;
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .top-cliente-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid var(--gray-200);
        }
        .top-cliente-item:last-child { border-bottom: none; }
        .top-cliente-nome { font-weight: 500; }
        .top-cliente-count {
            background: var(--primary);
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        @media (max-width: 768px) {
            .main-content { margin-left: 0; }
            .dashboard-cards { padding: 16px; }
            .table-container, .agenda-container { margin: 16px; padding: 20px; }
            .top-bar { flex-wrap: wrap; }
            .search-bar input { width: 100%; }
            .calculator-icon span { display: none; }
            .calculator-icon { padding: 8px 12px !important; }
        }

        @media print {
            .sidebar, .top-bar, .btn-action { display: none; }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <header class="top-bar">
            <button class="toggle-sidebar" onclick="toggleSidebar()" style="background:none;border:none;font-size:20px;cursor:pointer;">
                <i class="fas fa-bars"></i>
            </button>
            
            <div class="search-bar">
                <input type="search" id="globalSearch" placeholder="Pesquisar clientes, processos...">
            </div>
            
            <!-- ÍCONE DA CALCULADORA - CUSTOMIZADO -->
            <button class="calculator-icon" id="openCalculatorBtn">
                <i class="fas fa-calculator"></i>
                <span>Calculadora</span>
            </button>
            
            <!-- NOTIFICAÇÕES -->
            <div class="notifications-wrapper">
                <div class="notifications-trigger" id="notificationsBtn">
                    <i class="fas fa-bell"></i>
                    <?php 
                    $totalNotificacoes = 0;
                    if ($receberVencidas > 0) $totalNotificacoes++;
                    if ($pagarVencidas > 0) $totalNotificacoes++;
                    if ($totalNotificacoes > 0): 
                    ?>
                        <span class="notification-badge"><?= min($totalNotificacoes, 9) ?>+</span>
                    <?php endif; ?>
                </div>
                
                <div id="notificationsModal" class="notifications-modal">
                    <div style="padding:16px; border-bottom:1px solid #e5e7eb; background:#f9fafb;">
                        <h3 style="font-size:16px; margin:0;">
                            <i class="fas fa-bell"></i> Notificações
                            <span style="float:right; font-size:12px; color:#6b7280; font-weight:normal;">
                                <?= $totalNotificacoes ?> pendente(s)
                            </span>
                        </h3>
                    </div>
                    <div style="max-height:400px; overflow-y:auto;">
                        <?php if ($receberVencidas > 0): ?>
                            <div onclick="window.location.href='financeiro.php?tipo=receber&status=vencido'" 
                                 style="padding:16px; border-bottom:1px solid #e5e7eb; cursor:pointer; transition:background 0.2s;" 
                                 onmouseover="this.style.background='#f9fafb'" 
                                 onmouseout="this.style.background='white'">
                                <div style="display:flex; align-items:center; gap:12px;">
                                    <div style="width:40px; height:40px; border-radius:50%; background:#d1fae5; display:flex; align-items:center; justify-content:center;">
                                        <i class="fas fa-arrow-up" style="color:#10b981;"></i>
                                    </div>
                                    <div style="flex:1;">
                                        <strong style="font-size:14px;">📥 Receber Vencidas</strong>
                                        <p style="font-size:12px; color:#6b7280; margin:4px 0 0;">
                                            Total em aberto: <strong style="color:#dc2626;"><?= formatarMoeda($receberVencidas) ?></strong>
                                        </p>
                                    </div>
                                    <i class="fas fa-chevron-right" style="color:#9ca3af;"></i>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($pagarVencidas > 0): ?>
                            <div onclick="window.location.href='financeiro.php?tipo=pagar&status=vencido'" 
                                 style="padding:16px; border-bottom:1px solid #e5e7eb; cursor:pointer; transition:background 0.2s;" 
                                 onmouseover="this.style.background='#f9fafb'" 
                                 onmouseout="this.style.background='white'">
                                <div style="display:flex; align-items:center; gap:12px;">
                                    <div style="width:40px; height:40px; border-radius:50%; background:#fee2e2; display:flex; align-items:center; justify-content:center;">
                                        <i class="fas fa-arrow-down" style="color:#ef4444;"></i>
                                    </div>
                                    <div style="flex:1;">
                                        <strong style="font-size:14px;">📤 Despesas Vencidas</strong>
                                        <p style="font-size:12px; color:#6b7280; margin:4px 0 0;">
                                            Total em aberto: <strong style="color:#dc2626;"><?= formatarMoeda($pagarVencidas) ?></strong>
                                        </p>
                                    </div>
                                    <i class="fas fa-chevron-right" style="color:#9ca3af;"></i>
                                </div>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($totalNotificacoes == 0): ?>
                            <div style="padding:60px 40px; text-align:center; color:#9ca3af;">
                                <i class="fas fa-check-circle fa-3x" style="margin-bottom:16px; color:#10b981;"></i>
                                <p style="font-size:14px;">Tudo em dia!</p>
                                <p style="font-size:12px; margin-top:8px;">Nenhuma notificação pendente</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- MENU DO USUÁRIO -->
            <div class="user-menu">
                <span class="user-name"><?= e($_SESSION['usuario_nome'] ?? 'Usuário') ?></span>
                <div class="user-avatar" id="userMenuBtn">
                    <i class="fas fa-user"></i>
                </div>
                
                <div id="userDropdown" class="user-dropdown">
                    <div class="dropdown-header">
                        <div class="dropdown-avatar">
                            <?php 
                            $avatarPath = __DIR__ . '/uploads/avatars/' . ($_SESSION['usuario_avatar'] ?? '');
                            if (!empty($_SESSION['usuario_avatar']) && file_exists($avatarPath)): 
                            ?>
                                <img src="uploads/avatars/<?= e($_SESSION['usuario_avatar']) ?>" alt="Avatar">
                            <?php else: ?>
                                <i class="fas fa-user-circle"></i>
                            <?php endif; ?>
                        </div>
                        <div class="dropdown-info">
                            <strong><?= e($_SESSION['usuario_nome'] ?? 'Usuário') ?></strong>
                            <small><?= e($_SESSION['usuario_email'] ?? '') ?></small>
                        </div>
                    </div>
                    <div class="dropdown-divider"></div>
                    <a href="configuracoes.php" class="dropdown-item">
                        <i class="fas fa-cog"></i> Configurações
                    </a>
                    <a href="perfil.php" class="dropdown-item">
                        <i class="fas fa-user"></i> Meu Perfil
                    </a>
                    <div class="dropdown-divider"></div>
                    <a href="logout.php" class="dropdown-item logout-item" onclick="return confirm('Tem certeza que deseja sair?')">
                        <i class="fas fa-sign-out-alt"></i> Sair
                    </a>
                </div>
            </div>
        </header>
        
        <main class="page-content">
            <!-- CARDS DE MÉTRICAS -->
            <section class="dashboard-cards">
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                            <i class="fas fa-users"></i>
                        </div>
                    </div>
                    <div class="card-value"><?= formatarNumero($totalClientes) ?></div>
                    <div class="card-label">Total de Clientes</div>
                    <a href="clientes.php" class="card-link">Ver todos <i class="fas fa-arrow-right"></i></a>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon" style="background: linear-gradient(135deg, #8b5cf6, #6366f1);">
                            <i class="fas fa-gavel"></i>
                        </div>
                    </div>
                    <div class="card-value"><?= formatarNumero($totalProcessos) ?></div>
                    <div class="card-label">Processos Ativos</div>
                    <a href="processos.php" class="card-link">Ver todos <i class="fas fa-arrow-right"></i></a>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon" style="background: linear-gradient(135deg, #f59e0b, #ef4444);">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                    </div>
                    <div class="card-value" style="color: var(--danger);"><?= formatarMoeda($pagarVencidas) ?></div>
                    <div class="card-label">Despesas Vencidas</div>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <div class="card-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                            <i class="fas fa-arrow-up"></i>
                        </div>
                    </div>
                    <div class="card-value" style="color: var(--success);"><?= formatarMoeda($receberVencidas) ?></div>
                    <div class="card-label">Receber Vencidas</div>
                </div>
            </section>
            
            <!-- GRÁFICOS - 3 colunas -->
            <section class="grid-3col">
                <div class="table-container">
                    <h3><i class="fas fa-chart-line"></i> Fluxo Financeiro <?= date('Y') ?></h3>
                    <div class="chart-container">
                        <canvas id="financeChart"></canvas>
                    </div>
                </div>
                
                <div class="table-container">
                    <h3><i class="fas fa-chart-pie"></i> Processos por Fase</h3>
                    <div class="chart-container">
                        <canvas id="fasesChart"></canvas>
                    </div>
                </div>
                
                <div class="table-container">
                    <h3><i class="fas fa-chart-bar"></i> Processos por Mês</h3>
                    <div class="chart-container">
                        <canvas id="processosMesChart"></canvas>
                    </div>
                </div>
            </section>
            
            <!-- SEGUNDA LINHA -->
            <section class="grid-2col">
                <div class="table-container">
                    <h3><i class="fas fa-trophy"></i> Top Clientes</h3>
                    <div id="topClientesList">
                        <?php if (!empty($topClientes)): ?>
                            <?php foreach ($topClientes as $cliente): ?>
                                <div class="top-cliente-item">
                                    <span class="top-cliente-nome"><?= e($cliente['nome']) ?></span>
                                    <span class="top-cliente-count"><?= $cliente['total_processos'] ?> processos</span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 40px; color: #9ca3af;">
                                <i class="fas fa-users fa-3x" style="margin-bottom: 12px; opacity: 0.5;"></i>
                                <p>Nenhum cliente cadastrado</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="table-container">
                    <h3><i class="fas fa-calculator"></i> Resumo do Mês</h3>
                    <div style="display: grid; gap: 16px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: var(--gray-50); border-radius: 12px;">
                            <span><i class="fas fa-arrow-down" style="color: var(--success);"></i> Recebido</span>
                            <strong style="color: var(--success); font-size: 18px;"><?= formatarMoeda($dadosGraficoFinanceiro[date('n')-1]['recebido'] ?? 0) ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: var(--gray-50); border-radius: 12px;">
                            <span><i class="fas fa-arrow-up" style="color: var(--danger);"></i> Pago</span>
                            <strong style="color: var(--danger); font-size: 18px;"><?= formatarMoeda($dadosGraficoFinanceiro[date('n')-1]['pago'] ?? 0) ?></strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 12px; color: white;">
                            <span><i class="fas fa-chart-line"></i> Saldo do Mês</span>
                            <strong style="font-size: 20px;"><?= formatarMoeda($saldoMes) ?></strong>
                        </div>
                    </div>
                </div>
            </section>
            
            <!-- PRÓXIMOS COMPROMISSOS -->
            <section class="grid-2col">
                <div class="agenda-container">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h3><i class="fas fa-calendar-alt"></i> Próximos Compromissos</h3>
                        <button class="btn-action btn-primary" onclick="window.location.href='agenda.php'">
                            <i class="fas fa-plus"></i> Agendar
                        </button>
                    </div>
                    
                    <?php if (!empty($proximosCompromissos)): ?>
                        <?php foreach ($proximosCompromissos as $compromisso): ?>
                            <div class="evento-item">
                                <div class="evento-titulo"><?= e($compromisso['titulo']) ?></div>
                                <div class="evento-data"><i class="fas fa-calendar"></i> <?= formatarData($compromisso['data_inicio']) ?></div>
                                <?php if (!empty($compromisso['cliente_nome'])): ?>
                                    <div class="evento-data"><i class="fas fa-user"></i> <?= e($compromisso['cliente_nome']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 40px; color: #9ca3af;">
                            <i class="fas fa-calendar-plus fa-3x" style="margin-bottom: 12px; opacity: 0.5;"></i>
                            <p>Nenhum compromisso agendado</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="agenda-container">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                        <h3><i class="fas fa-balance-scale"></i> Próximas Audiências</h3>
                        <button class="btn-action btn-primary" onclick="window.location.href='agenda.php?tipo=audiencia'">
                            <i class="fas fa-plus"></i> Nova
                        </button>
                    </div>
                    
                    <?php if (!empty($audiencias)): ?>
                        <?php foreach ($audiencias as $audiencia): ?>
                            <div class="evento-item" style="border-left-color: #dc2626;">
                                <div class="evento-titulo">
                                    <?= e($audiencia['titulo']) ?>
                                    <span class="badge badge-audiencia">🎙️ Audiência</span>
                                </div>
                                <div class="evento-data"><i class="fas fa-calendar"></i> <?= formatarData($audiencia['data_inicio']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="text-align: center; padding: 40px; color: #9ca3af;">
                            <i class="fas fa-gavel fa-3x" style="margin-bottom: 12px; opacity: 0.5;"></i>
                            <p>Nenhuma audiência agendada</p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
            
            <!-- PROCESSOS RECENTES -->
            <section class="table-container">
                <h3><i class="fas fa-gavel"></i> Processos Recentes</h3>
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr><th>Número</th><th>Cliente</th><th>Tipo</th><th>Fase</th><th>Valor</th><th>Ações</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($processosRecentes)): ?>
                                <?php foreach ($processosRecentes as $processo): ?>
                                <tr>
                                    <td><strong><?= e($processo['numero']) ?></strong></td>
                                    <td><?= e($processo['cliente_nome'] ?? '-') ?></td>
                                    <td><?= e($processo['tipo_nome'] ?? '-') ?></td>
                                    <td><span class="badge"><?= ucfirst(e($processo['fase'] ?? 'N/A')) ?></span></td>
                                    <td><?= formatarMoeda((float)($processo['valor_causa'] ?? 0)) ?></td>
                                    <td>
                                        <button class="btn-action btn-info" onclick="window.location.href='processos.php?id=<?= (int)$processo['id'] ?>'">
                                            <i class="fas fa-eye"></i> Ver
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6" style="text-align: center;">Nenhum processo cadastrado</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>

    <!-- ============================================ -->
    <!-- MODAL CUSTOMIZADO DA CALCULADORA -->
    <!-- ============================================ -->
    <div id="calculatorModal" class="calculator-modal">
        <div class="calculator-modal-content">
            <div class="calculator-modal-header">
                <h5><i class="fas fa-calculator"></i> Calculadora Financeira</h5>
                <button class="close" id="closeCalculatorBtn">&times;</button>
            </div>
            <div class="calculator-modal-body">
                <!-- Tabs -->
                <div class="calculator-tabs">
                    <button class="tab-btn active" data-tab="simple">📱 Calculadora Simples</button>
                    <button class="tab-btn" data-tab="compound">📈 Juros Compostos</button>
                </div>
                
                <!-- Aba Calculadora Simples -->
                <div id="simple-tab" class="tab-pane active">
                    <div class="calculator-display">
                        <input type="text" id="calc-display" readonly value="0">
                    </div>
                    <div class="calculator-buttons">
                        <div class="calc-row">
                            <button class="calc-btn" data-value="7">7</button>
                            <button class="calc-btn" data-value="8">8</button>
                            <button class="calc-btn" data-value="9">9</button>
                            <button class="calc-btn operator" data-value="/">/</button>
                        </div>
                        <div class="calc-row">
                            <button class="calc-btn" data-value="4">4</button>
                            <button class="calc-btn" data-value="5">5</button>
                            <button class="calc-btn" data-value="6">6</button>
                            <button class="calc-btn operator" data-value="*">*</button>
                        </div>
                        <div class="calc-row">
                            <button class="calc-btn" data-value="1">1</button>
                            <button class="calc-btn" data-value="2">2</button>
                            <button class="calc-btn" data-value="3">3</button>
                            <button class="calc-btn operator" data-value="-">-</button>
                        </div>
                        <div class="calc-row">
                            <button class="calc-btn" data-value="0">0</button>
                            <button class="calc-btn" data-value=".">.</button>
                            <button class="calc-btn clear" id="calc-clear">C</button>
                            <button class="calc-btn operator" data-value="+">+</button>
                        </div>
                        <div class="calc-row">
                            <button class="calc-btn equal" id="calc-equal">=</button>
                            <button class="calc-btn compound-link" id="calc-acess-compound">Juros →</button>
                        </div>
                    </div>
                </div>
                
                <!-- Aba Juros Compostos -->
                <div id="compound-tab" class="tab-pane">
                    <div class="compound-form">
                        <div class="form-group">
                            <label><i class="fas fa-money-bill-wave"></i> Valor Presente (R$)</label>
                            <input type="number" id="present-value" step="0.01" placeholder="Ex: 1000">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-percent"></i> Taxa de Juros (% ao mês)</label>
                            <input type="number" id="interest-rate" step="0.01" placeholder="Ex: 2.5">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Período (meses)</label>
                            <input type="number" id="period" step="1" placeholder="Ex: 12">
                        </div>
                        <button class="calc-compound-btn" id="calculate-compound">
                            <i class="fas fa-calculator"></i> Calcular Juros Compostos
                        </button>
                        <div id="compound-result" style="display: none;" class="compound-result">
                            <div id="result-value"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    // ==================== MODAL DA CALCULADORA ====================
    const modal = document.getElementById('calculatorModal');
    const openBtn = document.getElementById('openCalculatorBtn');
    const closeBtn = document.getElementById('closeCalculatorBtn');

    if (openBtn && modal && closeBtn) {
        openBtn.addEventListener('click', function(e) {
            e.preventDefault();
            modal.classList.add('show');
            document.body.style.overflow = 'hidden';
        });
        
        closeBtn.addEventListener('click', function() {
            modal.classList.remove('show');
            document.body.style.overflow = '';
        });
        
        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                modal.classList.remove('show');
                document.body.style.overflow = '';
            }
        });
        
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && modal.classList.contains('show')) {
                modal.classList.remove('show');
                document.body.style.overflow = '';
            }
        });
    }

    // ==================== TABS DA CALCULADORA ====================
    const tabBtns = document.querySelectorAll('.tab-btn');
    const tabPanes = document.querySelectorAll('.tab-pane');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', function() {
            const tabId = this.dataset.tab;
            
            tabBtns.forEach(b => b.classList.remove('active'));
            tabPanes.forEach(p => p.classList.remove('active'));
            
            this.classList.add('active');
            document.getElementById(tabId + '-tab').classList.add('active');
        });
    });

    // ==================== CALCULADORA SIMPLES ====================
    let currentInput = '';
    let previousInput = '';
    let operation = null;
    let shouldReset = false;

    function updateDisplay(value) {
        const display = document.getElementById('calc-display');
        if (display) display.value = value;
    }

    function appendNumber(num) {
        if (shouldReset) {
            currentInput = '';
            shouldReset = false;
        }
        currentInput += num;
        updateDisplay(currentInput);
    }

    document.querySelectorAll('.calc-btn[data-value]').forEach(btn => {
        btn.addEventListener('click', function() {
            const value = this.dataset.value;
            
            if (['+', '-', '*', '/'].includes(value)) {
                if (currentInput !== '') {
                    previousInput = currentInput;
                    currentInput = '';
                    operation = value;
                }
            } else {
                appendNumber(value);
            }
        });
    });

    const clearBtn = document.getElementById('calc-clear');
    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            currentInput = '';
            previousInput = '';
            operation = null;
            shouldReset = false;
            updateDisplay('0');
        });
    }

    const equalBtn = document.getElementById('calc-equal');
    if (equalBtn) {
        equalBtn.addEventListener('click', function() {
            if (previousInput && currentInput && operation) {
                const prev = parseFloat(previousInput);
                const curr = parseFloat(currentInput);
                let result;
                
                if (isNaN(prev) || isNaN(curr)) {
                    alert('Erro: Valores inválidos!');
                    return;
                }
                
                switch(operation) {
                    case '+': result = prev + curr; break;
                    case '-': result = prev - curr; break;
                    case '*': result = prev * curr; break;
                    case '/': 
                        if (curr === 0) {
                            alert('Divisão por zero!');
                            return;
                        }
                        result = prev / curr; 
                        break;
                    default: return;
                }
                
                currentInput = result.toString();
                previousInput = '';
                operation = null;
                shouldReset = true;
                updateDisplay(currentInput);
            }
        });
    }

    const compoundLink = document.getElementById('calc-acess-compound');
    if (compoundLink) {
        compoundLink.addEventListener('click', function() {
            document.querySelector('.tab-btn[data-tab="compound"]').click();
        });
    }

    // ==================== JUROS COMPOSTOS ====================
    const calcCompoundBtn = document.getElementById('calculate-compound');
    if (calcCompoundBtn) {
        calcCompoundBtn.addEventListener('click', function() {
            const pv = parseFloat(document.getElementById('present-value').value);
            const rate = parseFloat(document.getElementById('interest-rate').value);
            const period = parseFloat(document.getElementById('period').value);
            
            if (isNaN(pv) || pv <= 0) {
                alert('Por favor, insira um valor presente válido (maior que zero)!');
                return;
            }
            if (isNaN(rate) || rate < 0) {
                alert('Por favor, insira uma taxa de juros válida!');
                return;
            }
            if (isNaN(period) || period <= 0) {
                alert('Por favor, insira um período válido (maior que zero)!');
                return;
            }
            
            const futureValue = pv * Math.pow(1 + (rate / 100), period);
            const totalInterest = futureValue - pv;
            
            const formatMoney = (value) => {
                return 'R$ ' + value.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            };
            
            document.getElementById('result-value').innerHTML = `
                <strong>📊 Resultado:</strong><br><br>
                <strong>Valor Futuro:</strong> ${formatMoney(futureValue)}<br>
                <strong>Total de Juros:</strong> ${formatMoney(totalInterest)}<br>
                <strong>Valor Presente:</strong> ${formatMoney(pv)}<br>
                <strong>Taxa:</strong> ${rate}% ao mês<br>
                <strong>Período:</strong> ${period} ${period === 1 ? 'mês' : 'meses'}
            `;
            document.getElementById('compound-result').style.display = 'block';
        });
    }

    // Limpar resultado quando os campos mudarem
    const inputs = ['present-value', 'interest-rate', 'period'];
    inputs.forEach(id => {
        const input = document.getElementById(id);
        if (input) {
            input.addEventListener('input', function() {
                document.getElementById('compound-result').style.display = 'none';
            });
        }
    });

    // ==================== GRÁFICOS ====================
    function initFinanceChart() {
        const canvas = document.getElementById('financeChart');
        if (!canvas) return;
        
        let dados = <?= json_encode($dadosGraficoFinanceiro, JSON_NUMERIC_CHECK) ?>;
        
        if (!dados || dados.length === 0) {
            dados = [];
            const meses = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
            for (let i = 0; i < 12; i++) {
                dados.push({ mes: meses[i], recebido: 0, pago: 0 });
            }
        }
        
        new Chart(canvas, {
            type: 'line',
            data: {
                labels: dados.map(d => d.mes),
                datasets: [
                    { label: 'Recebimentos', data: dados.map(d => d.recebido || 0), borderColor: '#10b981', backgroundColor: 'rgba(16, 185, 129, 0.1)', borderWidth: 3, tension: 0.4, fill: true, pointRadius: 4 },
                    { label: 'Despesas', data: dados.map(d => d.pago || 0), borderColor: '#ef4444', backgroundColor: 'rgba(239, 68, 68, 0.1)', borderWidth: 3, tension: 0.4, fill: true, pointRadius: 4 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: true,
                plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: R$ ${ctx.parsed.y.toLocaleString('pt-BR')}` } } },
                scales: { y: { beginAtZero: true, ticks: { callback: (v) => 'R$ ' + v.toLocaleString('pt-BR') } } }
            }
        });
    }

    function initFasesChart() {
        const canvas = document.getElementById('fasesChart');
        if (!canvas) return;
        
        let dados = <?= json_encode($fasesDados, JSON_NUMERIC_CHECK) ?>;
        
        if (!dados || Object.keys(dados).length === 0) {
            dados = { '1ª Tratativa': 0, '2ª Análise': 0, '3ª Administrativo': 0, '4ª Judicial': 0, '5ª Concluído': 0, '6ª Desistente': 0 };
        }
        
        const labels = Object.keys(dados);
        const values = Object.values(dados);
        const cores = ['#667eea', '#8b5cf6', '#6366f1', '#4f46e5', '#10b981', '#ef4444'];
        const total = values.reduce((a, b) => a + b, 0);
        
        new Chart(canvas, {
            type: 'doughnut',
            data: { labels: labels, datasets: [{ data: values, backgroundColor: cores.slice(0, values.length), borderWidth: 0, hoverOffset: 10 }] },
            options: {
                responsive: true, maintainAspectRatio: true, cutout: '60%',
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: { callbacks: { label: (ctx) => { const pct = total > 0 ? Math.round((ctx.parsed / total) * 100) : 0; return `${ctx.label}: ${ctx.parsed} processos (${pct}%)`; } } }
                }
            }
        });
    }

    function initProcessosMesChart() {
        const canvas = document.getElementById('processosMesChart');
        if (!canvas) return;
        
        let dados = <?= json_encode($processosPorMes, JSON_NUMERIC_CHECK) ?>;
        
        if (!dados || dados.length === 0) {
            dados = [];
            for (let i = 11; i >= 0; i--) {
                const data = new Date();
                data.setMonth(data.getMonth() - i);
                dados.push({ mes: data.toLocaleString('pt-BR', { month: 'short' }) + '/' + data.getFullYear(), total: 0 });
            }
        }
        
        new Chart(canvas, {
            type: 'bar',
            data: { labels: dados.map(d => d.mes), datasets: [{ label: 'Novos Processos', data: dados.map(d => d.total || 0), backgroundColor: 'rgba(102, 126, 234, 0.7)', borderColor: '#667eea', borderWidth: 2, borderRadius: 8 }] },
            options: {
                responsive: true, maintainAspectRatio: true,
                plugins: { legend: { position: 'bottom' }, tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y} processos` } } },
                scales: { y: { beginAtZero: true, ticks: { stepSize: 1, precision: 0 } } }
            }
        });
    }

    // ==================== DROPDOWN DO USUÁRIO ====================
    const userMenuBtn = document.getElementById('userMenuBtn');
    const userDropdown = document.getElementById('userDropdown');

    if (userMenuBtn && userDropdown) {
        userMenuBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            userDropdown.classList.toggle('show');
        });
        
        document.addEventListener('click', function(e) {
            if (!userMenuBtn.contains(e.target) && !userDropdown.contains(e.target)) {
                userDropdown.classList.remove('show');
            }
        });
    }

    // ==================== NOTIFICAÇÕES ====================
    const notifBtn = document.getElementById('notificationsBtn');
    const notifModal = document.getElementById('notificationsModal');

    if (notifBtn && notifModal) {
        notifBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            notifModal.classList.toggle('show');
        });

        document.addEventListener('click', function(e) {
            if (!notifBtn.contains(e.target) && !notifModal.contains(e.target)) {
                notifModal.classList.remove('show');
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && notifModal.classList.contains('show')) {
                notifModal.classList.remove('show');
            }
        });
    }

    // ==================== INICIALIZAÇÃO ====================
    function toggleSidebar() {
        // Função existente do sidebar
    }

    document.addEventListener('DOMContentLoaded', function() {
        initFinanceChart();
        initFasesChart();
        initProcessosMesChart();
    });
    </script>
</body>
</html>