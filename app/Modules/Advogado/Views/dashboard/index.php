<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'Dashboard') ?> - Sistema do Advogado</title>
    <link rel="icon" type="image/png" href="<?= asset('favicon.png') ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f5f7fa; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .header { background: linear-gradient(135deg, #0F172A 0%, #1E3A8A 100%); color: white; padding: 20px; border-radius: 10px; margin-bottom: 30px; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stat-card h3 { color: #64748b; font-size: 14px; margin-bottom: 10px; }
        .stat-card .value { font-size: 32px; font-weight: 700; color: #0F172A; }
        .stat-card .icon { float: right; font-size: 24px; color: #F59E0B; }
        .section { background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 20px; }
        .section h2 { color: #0F172A; margin-bottom: 20px; font-size: 20px; }
        .table { width: 100%; border-collapse: collapse; }
        .table th, .table td { padding: 12px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        .table th { background: #f8fafc; font-weight: 600; color: #475569; }
        .badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-balance-scale"></i> Sistema do Advogado</h1>
            <p>Dashboard - Visão Geral</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-users icon"></i>
                <h3>Clientes</h3>
                <div class="value"><?= $stats['clientes'] ?></div>
            </div>
            <div class="stat-card">
                <i class="fas fa-folder-open icon"></i>
                <h3>Processos</h3>
                <div class="value"><?= $stats['processos'] ?></div>
            </div>
            <div class="stat-card">
                <i class="fas fa-gavel icon"></i>
                <h3>Audiências</h3>
                <div class="value"><?= $stats['audiencias'] ?></div>
            </div>
            <div class="stat-card">
                <i class="fas fa-tasks icon"></i>
                <h3>Tarefas Pendentes</h3>
                <div class="value"><?= $stats['tarefas'] ?></div>
            </div>
        </div>

        <?php if (!empty($processosPendentes)): ?>
        <div class="section">
            <h2><i class="fas fa-exclamation-triangle"></i> Processos Pendentes</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Processo</th>
                        <th>Cliente</th>
                        <th>Status</th>
                        <th>Prazo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($processosPendentes as $processo): ?>
                    <tr>
                        <td><?= e($processo['numero'] ?? 'N/A') ?></td>
                        <td><?= e($processo['cliente_nome'] ?? 'N/A') ?></td>
                        <td>
                            <span class="badge badge-warning">
                                <?= e($processo['status'] ?? 'Pendente') ?>
                            </span>
                        </td>
                        <td><?= formatarData($processo['prazo'] ?? null) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if (!empty($atividades)): ?>
        <div class="section">
            <h2><i class="fas fa-history"></i> Atividades Recentes</h2>
            <table class="table">
                <thead>
                    <tr>
                        <th>Descrição</th>
                        <th>Data</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($atividades as $atividade): ?>
                    <tr>
                        <td><?= e($atividade['descricao'] ?? 'N/A') ?></td>
                        <td><?= formatarData($atividade['created_at'] ?? null) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
