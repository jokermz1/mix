<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> - Sistema do Advogado</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="<?= asset('favicon.png') ?>">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f5f7fa; }
        
        .main-content {
            margin-left: 280px;
            padding: 20px 30px;
            min-height: 100vh;
        }
        
        .page-content { padding: 20px; }
        
        .financeiro-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .financeiro-header h2 {
            font-size: 24px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .btn-novo {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 12px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        .stat-card h3 {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 8px;
        }
        
        .stat-card .value {
            font-size: 24px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .stat-card.receitas .value { color: #10b981; }
        .stat-card.despesas .value { color: #ef4444; }
        .stat-card.saldo .value { color: #3b82f6; }
        
        .table-container {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        
        th {
            background: #f9fafb;
            font-weight: 600;
            color: #4b5563;
        }
    </style>
</head>
<body>
    <?php include ROOT_PATH . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="page-content">
            <div class="financeiro-header">
                <h2><i class="fas fa-dollar-sign"></i> Financeiro</h2>
                <button class="btn-novo" onclick="openMovimentacaoModal()">
                    <i class="fas fa-plus"></i> Nova Movimentação
                </button>
            </div>
            
            <div class="stats-grid">
                <div class="stat-card receitas">
                    <h3>Receitas</h3>
                    <div class="value"><?= formatarMoeda($resumo['receitas'] ?? 0) ?></div>
                </div>
                <div class="stat-card despesas">
                    <h3>Despesas</h3>
                    <div class="value"><?= formatarMoeda($resumo['despesas'] ?? 0) ?></div>
                </div>
                <div class="stat-card">
                    <h3>Recebidas</h3>
                    <div class="value"><?= formatarMoeda($resumo['recebidas'] ?? 0) ?></div>
                </div>
                <div class="stat-card">
                    <h3>Pagas</h3>
                    <div class="value"><?= formatarMoeda($resumo['pagas'] ?? 0) ?></div>
                </div>
                <div class="stat-card saldo">
                    <h3>Saldo</h3>
                    <div class="value"><?= formatarMoeda($resumo['saldo'] ?? 0) ?></div>
                </div>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Descrição</th>
                            <th>Cliente</th>
                            <th>Tipo</th>
                            <th>Valor</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($movimentacoes)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 40px;">
                                    Nenhuma movimentação encontrada
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($movimentacoes as $mov): ?>
                                <tr>
                                    <td><?= formatarData($mov['data_vencimento'] ?? null) ?></td>
                                    <td><?= e($mov['descricao'] ?? 'Sem descrição') ?></td>
                                    <td><?= e($mov['cliente_nome'] ?? '-') ?></td>
                                    <td><?= e(ucfirst($mov['tipo'] ?? 'receber')) ?></td>
                                    <td><?= formatarMoeda($mov['valor'] ?? 0) ?></td>
                                    <td>
                                        <span class="badge badge-<?= $mov['status'] ?? 'pendente' ?>">
                                            <?= e(ucfirst($mov['status'] ?? 'Pendente')) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script>
        function openMovimentacaoModal() {
            alert('Funcionalidade de criar movimentação será implementada');
        }
    </script>
</body>
</html>
