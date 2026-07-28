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
        
        .page-content { padding: 20px; }
        
        .processos-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .processos-header h2 {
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
        
        tr:hover { background: #f9fafb; }
        
        .badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .badge-inicial { background: #dbeafe; color: #1e40af; }
        .badge-andamento { background: #fef3c7; color: #92400e; }
        .badge-concluido { background: #dcfce7; color: #166534; }
        
        .btn-action {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            margin-right: 5px;
        }
        
        .btn-edit { background: #eff6ff; color: #3b82f6; }
        .btn-delete { background: #fef2f2; color: #ef4444; }
    </style>
</head>
<body>
    <?php include ROOT_PATH . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="top-bar">
            <div class="toggle-sidebar" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </div>
            <div class="user-menu">
                <span><?= e($_SESSION['usuario_nome'] ?? 'Usuário') ?></span>
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
            </div>
        </div>
        
        <div class="page-content">
            <div class="processos-header">
                <h2><i class="fas fa-folder-open"></i> Processos</h2>
                <button class="btn-novo" onclick="openProcessoModal()">
                    <i class="fas fa-plus"></i> Novo Processo
                </button>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Número</th>
                            <th>Cliente</th>
                            <th>Tipo</th>
                            <th>Fase</th>
                            <th>Valor</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($processos)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 40px;">
                                    Nenhum processo encontrado
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($processos as $processo): ?>
                                <tr>
                                    <td><?= e($processo['numero'] ?? 'N/A') ?></td>
                                    <td><?= e($processo['cliente_nome'] ?? 'N/A') ?></td>
                                    <td><?= e($processo['tipo_nome'] ?? 'N/A') ?></td>
                                    <td>
                                        <span class="badge badge-<?= $processo['fase'] ?? 'inicial' ?>">
                                            <?= e(ucfirst($processo['fase'] ?? 'Inicial')) ?>
                                        </span>
                                    </td>
                                    <td><?= formatarMoeda($processo['valor_causa'] ?? 0) ?></td>
                                    <td>
                                        <button class="btn-action btn-edit" onclick="editProcesso(<?= $processo['id'] ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="btn-action btn-delete" onclick="deleteProcesso(<?= $processo['id'] ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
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
        function openProcessoModal() {
            alert('Funcionalidade de criar processo será implementada');
        }
        
        function editProcesso(id) {
            alert(`Editar processo ${id} - será implementado`);
        }
        
        function deleteProcesso(id) {
            if (confirm('Tem certeza que deseja excluir este processo?')) {
                alert(`Excluir processo ${id} - será implementado`);
            }
        }
        
        function toggleSidebar() {
            document.querySelector('.main-content').style.marginLeft = 
                document.querySelector('.main-content').style.marginLeft === '0px' ? '280px' : '0px';
        }
    </script>
</body>
</html>
