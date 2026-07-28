<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/metodos_pagamento.php';

if (!isset($_SESSION['usuario_id']) || $_SESSION['nivel_acesso'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$db = Database::getConnection();
$metodosPagamento = new MetodosPagamento($db);

$message = '';
$error = '';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $result = $metodosPagamento->add($_POST['nome'], $_POST['icone'], (int)$_POST['ordem']);
        $message = $result ? 'Método adicionado!' : 'Erro ao adicionar.';
    } elseif ($action === 'edit') {
        $result = $metodosPagamento->update($_POST['id'], $_POST['nome'], $_POST['icone'], $_POST['ativo'], $_POST['ordem']);
        $message = $result ? 'Método atualizado!' : 'Erro ao atualizar.';
    } elseif ($action === 'delete') {
        $result = $metodosPagamento->delete($_POST['id']);
        $message = $result ? 'Método removido!' : 'Erro ao remover.';
    } elseif ($action === 'toggle') {
        $result = $metodosPagamento->toggleStatus($_POST['id']);
        $message = $result ? 'Status alterado!' : 'Erro ao alterar.';
    }
}

$metodos = $metodosPagamento->getAll(false);

$icones_disponiveis = [
    'credit-card' => 'Cartão de Crédito/Débito',
    'qrcode' => 'QR Code (PIX)',
    'barcode' => 'Código de Barras (Boleto)',
    'money-bill' => 'Dinheiro',
    'exchange-alt' => 'Transferência',
    'handshake' => 'Permuta',
    'receipt' => 'Recibo/Cheque',
    'bank' => 'Banco',
    'wallet' => 'Carteira',
    'piggy-bank' => 'Poupança'
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Métodos de Pagamento - Admin</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; padding: 30px; }
        .container { max-width: 1200px; margin: 0 auto; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .btn { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; }
        .btn-primary { background: #667eea; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-success { background: #10b981; color: white; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        table { width: 100%; background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        th, td { padding: 15px; text-align: left; border-bottom: 1px solid #e5e7eb; }
        th { background: #f9fafb; font-weight: 600; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; }
        .badge-success { background: #d1fae5; color: #059669; }
        .badge-danger { background: #fee2e2; color: #dc2626; }
        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 16px; max-width: 500px; width: 90%; padding: 25px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 8px; }
        .message { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .message.success { background: #d1fae5; color: #065f46; }
        .message.error { background: #fee2e2; color: #991b1b; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-credit-card"></i> Métodos de Pagamento</h1>
            <button class="btn btn-primary" onclick="openModal()">
                <i class="fas fa-plus"></i> Novo Método
            </button>
        </div>
        
        <?php if ($message): ?>
            <div class="message success"><?= $message ?></div>
        <?php endif; ?>
        
        <table>
            <thead>
                <td><th>ID</th><th>Nome</th><th>Ícone</th><th>Ordem</th><th>Status</th><th>Ações</th></tr>
            </thead>
            <tbody>
                <?php foreach ($metodos as $m): ?>
                <tr>
                    <td><?= $m['id'] ?></td>
                    <td><i class="fas <?= MetodosPagamento::getIcone($m['icone']) ?>"></i> <?= $m['nome'] ?></td>
                    <td><?= $m['icone'] ?></td>
                    <td><?= $m['ordem'] ?></td>
                    <td>
                        <span class="badge <?= $m['ativo'] ? 'badge-success' : 'badge-danger' ?>">
                            <?= $m['ativo'] ? 'Ativo' : 'Inativo' ?>
                        </span>
                    </td>
                    <td>
                        <button class="btn btn-secondary" onclick="editMetodo(<?= htmlspecialchars(json_encode($m)) ?>)">
                            <i class="fas fa-edit"></i>
                        </button>
                        <form method="POST" style="display: inline;" onsubmit="return confirm('Remover?')">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
                            <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i></button>
                        </form>
                        <form method="POST" style="display: inline;">
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
                            <button type="submit" class="btn btn-secondary">
                                <i class="fas fa-<?= $m['ativo'] ? 'ban' : 'check' ?>"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    
    <!-- Modal -->
    <div id="modal" class="modal">
        <div class="modal-content">
            <h3 id="modalTitle">Novo Método</h3>
            <form method="POST">
                <input type="hidden" name="action" id="action" value="add">
                <input type="hidden" name="id" id="edit_id">
                
                <div class="form-group">
                    <label>Nome</label>
                    <input type="text" name="nome" id="nome" required>
                </div>
                
                <div class="form-group">
                    <label>Ícone FontAwesome</label>
                    <select name="icone" id="icone">
                        <?php foreach ($icones_disponiveis as $icone => $label): ?>
                            <option value="<?= $icone ?>"><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Ordem</label>
                    <input type="number" name="ordem" id="ordem" value="0">
                </div>
                
                <div class="form-group" id="ativo_group" style="display: none;">
                    <label>Ativo</label>
                    <select name="ativo" id="ativo">
                        <option value="1">Sim</option>
                        <option value="0">Não</option>
                    </select>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        function openModal() {
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Novo Método';
            document.getElementById('edit_id').value = '';
            document.getElementById('nome').value = '';
            document.getElementById('icone').value = 'credit-card';
            document.getElementById('ordem').value = '0';
            document.getElementById('ativo_group').style.display = 'none';
            document.getElementById('modal').classList.add('active');
        }
        
        function editMetodo(metodo) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Método';
            document.getElementById('edit_id').value = metodo.id;
            document.getElementById('nome').value = metodo.nome;
            document.getElementById('icone').value = metodo.icone;
            document.getElementById('ordem').value = metodo.ordem;
            document.getElementById('ativo').value = metodo.ativo;
            document.getElementById('ativo_group').style.display = 'block';
            document.getElementById('modal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('modal').classList.remove('active');
        }
        
        document.getElementById('modal')?.addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
    </script>
</body>
</html>