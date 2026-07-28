<?php
declare(strict_types=1);

session_start();

// Redirecionar se não estiver logado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

// Caminhos corrigidos (estamos dentro da pasta admin/)
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$db = Database::getConnection();

// 🔐 Proteção: apenas superadmin
$isSuperAdmin = false;

// Verifica se é superadmin pela sessão
if (isset($_SESSION['nivel_acesso']) && isset($_SESSION['usuario_email']) && 
    $_SESSION['nivel_acesso'] === 'superadmin' && 
    $_SESSION['usuario_email'] === 'contato@dmacher.com.br') {
    $isSuperAdmin = true;
} else {
    // Fallback: busca do banco de dados
    try {
        $query = "SELECT nivel_acesso, email FROM usuarios WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->execute([':id' => $_SESSION['usuario_id']]);
        $usuario = $stmt->fetch();
        
        if ($usuario && $usuario['nivel_acesso'] === 'superadmin' && 
            $usuario['email'] === 'contato@dmacher.com.br') {
            $isSuperAdmin = true;
            $_SESSION['nivel_acesso'] = 'superadmin';
            $_SESSION['usuario_email'] = $usuario['email'];
        }
    } catch (Exception $e) {
        // Erro na conexão
    }
}

if (!$isSuperAdmin) {
    header('Location: ../dashboard.php');
    exit;
}

$metrics = [];
$error = '';

try {
    // Métricas seguras
    $stmt = $db->query("SELECT COUNT(*) FROM usuarios WHERE ativo = 1 AND nivel_acesso != 'superadmin'");
    $metrics['total_escritorios'] = $stmt ? (int)$stmt->fetchColumn() : 0;
    
    $stmt = $db->query("SELECT COUNT(*) FROM usuarios WHERE ativo = 1");
    $metrics['total_usuarios'] = $stmt ? (int)$stmt->fetchColumn() : 0;
    
    $stmt = $db->query("SELECT COALESCE(SUM(valor), 0) FROM pagamentos WHERE mp_status = 'approved'");
    $metrics['receita_total'] = $stmt ? (float)$stmt->fetchColumn() : 0;
    
    $stmt = $db->query("SELECT COALESCE(SUM(valor), 0) FROM pagamentos WHERE mp_status = 'approved' AND MONTH(data_aprovacao) = MONTH(CURRENT_DATE()) AND YEAR(data_aprovacao) = YEAR(CURRENT_DATE())");
    $metrics['receita_mes'] = $stmt ? (float)$stmt->fetchColumn() : 0;
    
    $stmt = $db->query("SELECT COUNT(*) FROM pagamentos WHERE mp_status = 'pending'");
    $metrics['pendentes'] = $stmt ? (int)$stmt->fetchColumn() : 0;
    
    // Planos populares
    $stmt = $db->query("SELECT plano_atual, COUNT(*) as total FROM usuarios WHERE ativo = 1 GROUP BY plano_atual ORDER BY total DESC LIMIT 5");
    $metrics['planos_populares'] = $stmt ? $stmt->fetchAll() : [];
    
    // Crescimento mensal
    $stmt = $db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') as mes, COUNT(*) as novos FROM usuarios WHERE created_at >= DATE_SUB(CURRENT_DATE, INTERVAL 6 MONTH) GROUP BY DATE_FORMAT(created_at, '%Y-%m') ORDER BY mes ASC");
    $metrics['crescimento'] = $stmt ? $stmt->fetchAll() : [];
    
    // Últimos cadastros
    $stmt = $db->query("SELECT nome, email, plano_atual, created_at FROM usuarios WHERE nivel_acesso != 'superadmin' ORDER BY created_at DESC LIMIT 10");
    $ultimos = $stmt ? $stmt->fetchAll() : [];
    
} catch (Throwable $e) {
    $error = "Erro: " . $e->getMessage();
    $metrics = [
        'total_escritorios' => 0,
        'total_usuarios' => 0,
        'receita_total' => 0,
        'receita_mes' => 0,
        'pendentes' => 0,
        'planos_populares' => [],
        'crescimento' => []
    ];
    $ultimos = [];
}

function e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Métricas - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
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
        
        /* Main Content com Sidebar */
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            transition: transform 0.2s;
            text-align: center;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 12px;
        }
        
        .stat-icon.blue { background: #dbeafe; color: #3b82f6; }
        .stat-icon.purple { background: #e0e7ff; color: #6366f1; }
        .stat-icon.green { background: #d1fae5; color: #10b981; }
        .stat-icon.orange { background: #ffedd5; color: #f97316; }
        .stat-icon.red { background: #fee2e2; color: #dc2626; }
        
        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .stat-label {
            font-size: 13px;
            color: #6b7280;
            margin-top: 5px;
        }
        
        /* Charts Grid */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
            margin-bottom: 30px;
        }
        
        .chart-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .chart-card h3 {
            font-size: 16px;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f3f4f6;
        }
        
        .chart-card h3 i {
            color: #667eea;
            margin-right: 8px;
        }
        
        .chart-container {
            position: relative;
            height: 280px;
        }
        
        /* Table Card */
        .table-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .table-card h3 {
            font-size: 16px;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f3f4f6;
        }
        
        .table-card h3 i {
            color: #667eea;
            margin-right: 8px;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .data-table th {
            text-align: left;
            padding: 12px;
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .data-table td {
            padding: 12px;
            border-bottom: 1px solid #f3f4f6;
            color: #4b5563;
        }
        
        .data-table tr:hover {
            background: #f9fafb;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            background: #e0e7ff;
            color: #4f46e5;
        }
        
        .badge.basico { background: #e0e7ff; color: #4f46e5; }
        .badge.profissional { background: #d1fae5; color: #059669; }
        .badge.enterprise { background: #fef3c7; color: #d97706; }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }
        
        .error-box {
            background: #fee2e2;
            color: #dc2626;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        @media (max-width: 1024px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }
            .charts-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../sidebar.php'; ?>
    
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
                <i class="fas fa-chart-pie" style="color: #667eea;"></i> Métricas da Plataforma
            </h1>
            <p class="page-subtitle">Visão geral do desempenho e crescimento do sistema</p>
        </div>
        
        <?php if ($error): ?>
            <div class="error-box">
                <i class="fas fa-exclamation-triangle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon blue"><i class="fas fa-building"></i></div>
                <div class="stat-value"><?php echo $metrics['total_escritorios']; ?></div>
                <div class="stat-label">Escritórios</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon purple"><i class="fas fa-users"></i></div>
                <div class="stat-value"><?php echo $metrics['total_usuarios']; ?></div>
                <div class="stat-label">Usuários</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon green"><i class="fas fa-coins"></i></div>
                <div class="stat-value">R$ <?php echo number_format($metrics['receita_total'], 2, ',', '.'); ?></div>
                <div class="stat-label">Receita Total</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon orange"><i class="fas fa-calendar-week"></i></div>
                <div class="stat-value">R$ <?php echo number_format($metrics['receita_mes'], 2, ',', '.'); ?></div>
                <div class="stat-label">Receita do Mês</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon red"><i class="fas fa-clock"></i></div>
                <div class="stat-value"><?php echo $metrics['pendentes']; ?></div>
                <div class="stat-label">Pagamentos Pendentes</div>
            </div>
        </div>
        
        <!-- Charts -->
        <?php if (!empty($metrics['crescimento']) || !empty($metrics['planos_populares'])): ?>
        <div class="charts-grid">
            <?php if (!empty($metrics['crescimento'])): ?>
            <div class="chart-card">
                <h3><i class="fas fa-chart-line"></i> Crescimento de Usuários</h3>
                <div class="chart-container">
                    <canvas id="growthChart"></canvas>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($metrics['planos_populares'])): ?>
            <div class="chart-card">
                <h3><i class="fas fa-chart-pie"></i> Distribuição de Planos</h3>
                <div class="chart-container">
                    <canvas id="plansChart"></canvas>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- Últimos Cadastros -->
        <div class="table-card">
            <h3><i class="fas fa-clock"></i> Últimos Escritórios Cadastrados</h3>
            <?php if (!empty($ultimos)): ?>
                <div style="overflow-x: auto;">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nome</th>
                                <th>Email</th>
                                <th>Plano</th>
                                <th>Data de Cadastro</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ultimos as $u): ?>
                                <tr>
                                    <td><strong><?php echo e($u['nome']); ?></strong></td>
                                    <td><?php echo e($u['email']); ?></td>
                                    <td>
                                        <span class="badge <?php echo $u['plano_atual']; ?>">
                                            <?php echo ucfirst(e($u['plano_atual'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($u['created_at'])); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>Nenhum cadastro recente encontrado</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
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
        
        // Gráfico de Crescimento
        <?php if (!empty($metrics['crescimento'])): ?>
        const growthData = <?php echo json_encode($metrics['crescimento']); ?>;
        if (growthData.length > 0) {
            const ctx = document.getElementById('growthChart')?.getContext('2d');
            if (ctx) {
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: growthData.map(d => d.mes),
                        datasets: [{
                            label: 'Novos Usuários',
                            data: growthData.map(d => d.novos),
                            borderColor: '#667eea',
                            backgroundColor: 'rgba(102, 126, 234, 0.1)',
                            borderWidth: 3,
                            pointBackgroundColor: '#667eea',
                            pointBorderColor: 'white',
                            pointBorderWidth: 2,
                            pointRadius: 5,
                            tension: 0.4,
                            fill: true
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'top',
                            },
                            tooltip: {
                                backgroundColor: '#1f2937',
                                titleColor: '#f3f4f6',
                                bodyColor: '#d1d5db'
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: { stepSize: 1, precision: 0 },
                                grid: { color: '#f3f4f6' }
                            },
                            x: {
                                grid: { display: false }
                            }
                        }
                    }
                });
            }
        }
        <?php endif; ?>
        
        // Gráfico de Planos
        <?php if (!empty($metrics['planos_populares'])): ?>
        const plansData = <?php echo json_encode($metrics['planos_populares']); ?>;
        if (plansData.length > 0) {
            const ctx = document.getElementById('plansChart')?.getContext('2d');
            if (ctx) {
                const planColors = {
                    'basico': '#667eea',
                    'profissional': '#10b981',
                    'enterprise': '#f59e0b'
                };
                
                new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: plansData.map(d => d.plano_atual.charAt(0).toUpperCase() + d.plano_atual.slice(1)),
                        datasets: [{
                            data: plansData.map(d => d.total),
                            backgroundColor: plansData.map(d => planColors[d.plano_atual] || '#8b5cf6'),
                            borderWidth: 0,
                            hoverOffset: 10
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    usePointStyle: true,
                                    boxWidth: 10
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const label = context.label || '';
                                        const value = context.raw || 0;
                                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                        const percent = ((value / total) * 100).toFixed(1);
                                        return `${label}: ${value} (${percent}%)`;
                                    }
                                }
                            }
                        },
                        cutout: '60%'
                    }
                });
            }
        }
        <?php endif; ?>
    </script>
</body>
</html>