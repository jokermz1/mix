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
        
        .agenda-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .agenda-header h2 {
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
            <div class="agenda-header">
                <h2><i class="fas fa-calendar"></i> Agenda</h2>
                <button class="btn-novo" onclick="openEventoModal()">
                    <i class="fas fa-plus"></i> Novo Evento
                </button>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Título</th>
                            <th>Cliente</th>
                            <th>Processo</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($eventos)): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; padding: 40px;">
                                    Nenhum evento encontrado
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($eventos as $evento): ?>
                                <tr>
                                    <td><?= formatarData($evento['data_inicio'] ?? null, 'd/m/Y H:i') ?></td>
                                    <td><?= e($evento['titulo'] ?? 'Sem título') ?></td>
                                    <td><?= e($evento['cliente_nome'] ?? '-') ?></td>
                                    <td><?= e($evento['processo_titulo'] ?? '-') ?></td>
                                    <td>
                                        <span class="badge badge-<?= $evento['status'] ?? 'pendente' ?>">
                                            <?= e(ucfirst($evento['status'] ?? 'Pendente')) ?>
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
        function openEventoModal() {
            alert('Funcionalidade de criar evento será implementada');
        }
    </script>
</body>
</html>
