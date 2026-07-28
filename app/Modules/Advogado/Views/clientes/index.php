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
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            padding: 20px 30px;
        }
        
        @media (max-width: 1024px) {
            .main-content { margin-left: 80px; }
        }
        
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 15px; }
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
        
        .page-content { padding: 20px; }
        
        .clientes-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .clientes-header h2 {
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
            display: flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.2s;
        }
        
        .btn-novo:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .search-box {
            flex: 1;
            max-width: 400px;
            position: relative;
            margin-bottom: 20px;
        }
        
        .search-box input {
            width: 100%;
            padding: 12px 20px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            font-size: 14px;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .clientes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .cliente-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .cliente-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .cliente-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .cliente-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
        }
        
        .cliente-info h3 {
            font-size: 16px;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 4px;
        }
        
        .cliente-info p {
            font-size: 13px;
            color: #6b7280;
        }
        
        .cliente-details {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #e5e7eb;
        }
        
        .cliente-detail {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            font-size: 13px;
            color: #4b5563;
        }
        
        .cliente-detail i {
            color: #9ca3af;
            width: 16px;
        }
        
        .cliente-actions {
            display: flex;
            gap: 8px;
            margin-top: 15px;
        }
        
        .btn-action {
            flex: 1;
            padding: 8px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            transition: background 0.2s;
        }
        
        .btn-edit {
            background: #eff6ff;
            color: #3b82f6;
        }
        
        .btn-edit:hover { background: #dbeafe; }
        
        .btn-delete {
            background: #fef2f2;
            color: #ef4444;
        }
        
        .btn-delete:hover { background: #fee2e2; }
        
        .loading {
            text-align: center;
            padding: 40px;
            color: #6b7280;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6b7280;
        }
        
        .empty-state i {
            font-size: 48px;
            margin-bottom: 16px;
            color: #d1d5db;
        }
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
            <div class="clientes-header">
                <h2><i class="fas fa-users"></i> Clientes</h2>
                <button class="btn-novo" onclick="openClienteModal()">
                    <i class="fas fa-plus"></i> Novo Cliente
                </button>
            </div>
            
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="Buscar por nome, CPF/CNPJ ou email..." 
                       value="<?= e($search) ?>" onkeyup="searchClientes(this.value)">
                <i class="fas fa-search"></i>
            </div>
            
            <div id="clientesGrid" class="clientes-grid">
                <?php if (empty($clientes)): ?>
                    <div class="empty-state">
                        <i class="fas fa-users"></i>
                        <p>Nenhum cliente encontrado</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($clientes as $cliente): ?>
                        <div class="cliente-card">
                            <div class="cliente-header">
                                <div class="cliente-avatar">
                                    <?= strtoupper(substr($cliente['nome'] ?? 'U', 0, 1)) ?>
                                </div>
                                <div class="cliente-info">
                                    <h3><?= e($cliente['nome'] ?? 'Sem nome') ?></h3>
                                    <p><?= e($cliente['email'] ?? 'Sem email') ?></p>
                                </div>
                            </div>
                            
                            <div class="cliente-details">
                                <?php if (!empty($cliente['telefone'])): ?>
                                    <div class="cliente-detail">
                                        <i class="fas fa-phone"></i>
                                        <?= e($cliente['telefone']) ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($cliente['cpf_cnpj'])): ?>
                                    <div class="cliente-detail">
                                        <i class="fas fa-id-card"></i>
                                        <?= e($cliente['cpf_cnpj']) ?>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($cliente['cidade'])): ?>
                                    <div class="cliente-detail">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <?= e($cliente['cidade']) ?> - <?= e($cliente['estado'] ?? '') ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="cliente-actions">
                                <button class="btn-action btn-edit" onclick="editCliente(<?= $cliente['id'] ?>)">
                                    <i class="fas fa-edit"></i> Editar
                                </button>
                                <button class="btn-action btn-delete" onclick="deleteCliente(<?= $cliente['id'] ?>)">
                                    <i class="fas fa-trash"></i> Excluir
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        let searchTimeout;
        
        function searchClientes(term) {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                const url = term 
                    ? `clientes.php?search=${encodeURIComponent(term)}`
                    : 'clientes.php';
                window.location.href = url;
            }, 300);
        }
        
        function openClienteModal() {
            // Implementar modal de criação
            alert('Funcionalidade de criar cliente será implementada');
        }
        
        function editCliente(id) {
            // Implementar edição
            alert(`Editar cliente ${id} - será implementado`);
        }
        
        function deleteCliente(id) {
            if (confirm('Tem certeza que deseja excluir este cliente?')) {
                // Implementar exclusão via API
                alert(`Excluir cliente ${id} - será implementado`);
            }
        }
        
        function toggleSidebar() {
            // Implementar toggle sidebar
            document.querySelector('.main-content').style.marginLeft = 
                document.querySelector('.main-content').style.marginLeft === '0px' ? '280px' : '0px';
        }
    </script>
</body>
</html>
