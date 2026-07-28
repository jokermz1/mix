<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/functions.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php'); 
    exit();
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = getEscritorioId(); // ← FUNÇÃO DO AUTH.PHP
$msg = $_GET['msg'] ?? '';
$error = '';

// ============================================================
// ✅ CORRIGIDO: Buscar clientes do escritório
// ============================================================
try {
    $stmt = $db->prepare("SELECT id, nome, cpf_cnpj FROM clientes WHERE escritorio_id = ? ORDER BY nome ASC");
    $stmt->execute([$escritorio_id]);
    $clientes = $stmt->fetchAll();
} catch (PDOException $e) {
    $clientes = [];
}

// ============================================================
// ✅ CORRIGIDO: Buscar processos do escritório
// ============================================================
try {
    $stmt = $db->prepare("
        SELECT p.id, p.titulo, p.numero 
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE c.escritorio_id = ?
        ORDER BY p.titulo ASC
    ");
    $stmt->execute([$escritorio_id]);
    $processos = $stmt->fetchAll();
} catch (PDOException $e) {
    $processos = [];
}

// ============================================================
// CRUD Operations (CORRIGIDOS)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ✅ Create com escritorio_id
    if ($action === 'create') {
        try {
            $arquivo_nome = null;
            if (isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] === UPLOAD_ERR_OK) {
                $upload = uploadArquivo($_FILES['arquivo'], '../uploads/contratos', ['pdf', 'doc', 'docx']);
                if ($upload['success']) {
                    $arquivo_nome = $upload['nome'];
                }
            }
            
            $valor = !empty($_POST['valor']) ? (float) str_replace(',', '.', str_replace('.', '', $_POST['valor'])) : null;
            
            // Verificar se o cliente pertence ao escritório
            if (!empty($_POST['cliente_id'])) {
                $stmtCheck = $db->prepare("SELECT id FROM clientes WHERE id = ? AND escritorio_id = ?");
                $stmtCheck->execute([(int) $_POST['cliente_id'], $escritorio_id]);
                if (!$stmtCheck->fetch()) {
                    throw new Exception('Cliente não pertence ao seu escritório!');
                }
            }
            
            $stmt = $db->prepare("INSERT INTO contratos 
                (escritorio_id, cliente_id, processo_id, titulo, conteudo, data_assinatura, valor, status, arquivo, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $escritorio_id, // ← NOVO!
                !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null,
                !empty($_POST['processo_id']) ? (int) $_POST['processo_id'] : null,
                trim($_POST['titulo'] ?? ''),
                trim($_POST['conteudo'] ?? ''),
                !empty($_POST['data_assinatura']) ? $_POST['data_assinatura'] : null,
                $valor,
                $_POST['status'] ?? 'rascunho',
                $arquivo_nome
            ]);
            
            $id = $db->lastInsertId();
            if (function_exists('registrarLog')) {
                registrarLog($db, $usuario_id, 'adicionar_contrato', 'contratos', $id);
            }
            header('Location: contratos.php?msg=criado'); 
            exit();
        } catch (Exception $e) {
            $error = "Erro ao criar: " . $e->getMessage();
        }
    }
    
    // ✅ Edit com verificação de escritório
    if ($action === 'edit') {
        try {
            // Verificar se o contrato pertence ao escritório
            $stmtCheck = $db->prepare("SELECT id FROM contratos WHERE id = ? AND escritorio_id = ?");
            $stmtCheck->execute([(int) $_POST['id'], $escritorio_id]);
            if (!$stmtCheck->fetch()) {
                throw new Exception('Contrato não pertence ao seu escritório!');
            }
            
            // Buscar arquivo atual
            $stmt = $db->prepare("SELECT arquivo FROM contratos WHERE id = ?");
            $stmt->execute([(int) $_POST['id']]);
            $contrato_atual = $stmt->fetch();
            $arquivo_nome = $contrato_atual['arquivo'] ?? null;
            
            // Upload de novo arquivo se houver
            if (isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] === UPLOAD_ERR_OK) {
                $upload = uploadArquivo($_FILES['arquivo'], '../uploads/contratos', ['pdf', 'doc', 'docx']);
                if ($upload['success']) {
                    if ($arquivo_nome && file_exists('../uploads/contratos/' . $arquivo_nome)) {
                        unlink('../uploads/contratos/' . $arquivo_nome);
                    }
                    $arquivo_nome = $upload['nome'];
                }
            }
            
            $valor = !empty($_POST['valor']) ? (float) str_replace(',', '.', str_replace('.', '', $_POST['valor'])) : null;
            
            $stmt = $db->prepare("UPDATE contratos SET 
                cliente_id = ?, 
                processo_id = ?, 
                titulo = ?, 
                conteudo = ?, 
                data_assinatura = ?, 
                valor = ?, 
                status = ?, 
                arquivo = ?
                WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([
                !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null,
                !empty($_POST['processo_id']) ? (int) $_POST['processo_id'] : null,
                trim($_POST['titulo'] ?? ''),
                trim($_POST['conteudo'] ?? ''),
                !empty($_POST['data_assinatura']) ? $_POST['data_assinatura'] : null,
                $valor,
                $_POST['status'] ?? 'rascunho',
                $arquivo_nome,
                (int) $_POST['id'],
                $escritorio_id
            ]);
            
            if (function_exists('registrarLog')) {
                registrarLog($db, $usuario_id, 'editar_contrato', 'contratos', (int) $_POST['id']);
            }
            header('Location: contratos.php?msg=editado'); 
            exit();
        } catch (Exception $e) {
            $error = "Erro ao editar: " . $e->getMessage();
        }
    }
    
    // ✅ Delete com verificação de escritório
    if ($action === 'delete') {
        try {
            // Buscar arquivo para deletar
            $stmt = $db->prepare("SELECT arquivo FROM contratos WHERE id = ? AND escritorio_id = ?");
            $stmt->execute([(int) $_POST['id'], $escritorio_id]);
            $contrato = $stmt->fetch();
            
            if ($contrato) {
                if (!empty($contrato['arquivo']) && file_exists('../uploads/contratos/' . $contrato['arquivo'])) {
                    unlink('../uploads/contratos/' . $contrato['arquivo']);
                }
                
                $stmt = $db->prepare("DELETE FROM contratos WHERE id = ? AND escritorio_id = ?");
                $stmt->execute([(int) $_POST['id'], $escritorio_id]);
                
                if (function_exists('registrarLog')) {
                    registrarLog($db, $usuario_id, 'excluir_contrato', 'contratos', (int) $_POST['id']);
                }
            }
            
            header('Location: contratos.php?msg=excluido'); 
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao excluir: " . $e->getMessage();
        }
    }
}

// ============================================================
// ✅ CORRIGIDO: Buscar contrato para edição
// ============================================================
$edit_contrato = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM contratos WHERE id = ? AND escritorio_id = ?");
    $stmt->execute([(int) $_GET['edit'], $escritorio_id]);
    $edit_contrato = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ============================================================
// ✅ CORRIGIDO: Buscar todos os contratos do escritório
// ============================================================
$query = "SELECT c.*, 
          cl.nome as cliente_nome,
          cl.cpf_cnpj as cliente_documento,
          p.titulo as processo_titulo,
          p.numero as processo_numero
          FROM contratos c
          LEFT JOIN clientes cl ON c.cliente_id = cl.id
          LEFT JOIN processos p ON c.processo_id = p.id
          WHERE c.escritorio_id = ?
          ORDER BY c.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute([$escritorio_id]);
$contratos = $stmt->fetchAll();

// Estatísticas
$stats = [
    'total' => count($contratos),
    'ativos' => 0,
    'rascunhos' => 0,
    'encerrados' => 0,
    'valor_total' => 0
];

foreach ($contratos as $c) {
    if ($c['status'] === 'ativo') $stats['ativos']++;
    if ($c['status'] === 'rascunho') $stats['rascunhos']++;
    if ($c['status'] === 'encerrado') $stats['encerrados']++;
    $stats['valor_total'] += floatval($c['valor'] ?? 0);
}

$status_labels = [
    'rascunho' => 'Rascunho',
    'ativo' => 'Ativo',
    'encerrado' => 'Encerrado'
];

$status_cores = [
    'rascunho' => '#f59e0b',
    'ativo' => '#10b981',
    'encerrado' => '#6b7280'
];

function e(?string $s): string { 
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contratos - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.css" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; transition: margin-left 0.3s ease; min-height: 100vh; }
        
        @media (max-width: 1024px) { .main-content { margin-left: 80px; } }
        @media (max-width: 768px) { .main-content { margin-left: 0; padding: 15px; } }
        
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 1.8rem; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .header h1 i { color: #667eea; }
        
        .btn { padding: 10px 20px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none; font-size: 0.9rem; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; box-shadow: 0 4px 12px rgba(102,126,234,0.3); }
        .btn-primary:hover { transform: translateY(-2px); }
        .btn-danger { background: #ef4444; color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; }
        .btn-info { background: #3b82f6; color: white; }
        .btn-info:hover { background: #2563eb; }
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .stat-card { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: transform 0.2s; }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-icon { width: 48px; height: 48px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 24px; margin-bottom: 15px; }
        .stat-icon.total { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.ativos { background: #d1fae5; color: #059669; }
        .stat-icon.rascunhos { background: #fef3c7; color: #d97706; }
        .stat-icon.valor { background: #ede9fe; color: #7c3aed; }
        .stat-value { font-size: 28px; font-weight: 700; color: #1f2937; }
        .stat-label { font-size: 14px; color: #6b7280; margin-top: 5px; }
        
        .filters-bar { background: white; padding: 15px 20px; border-radius: 16px; margin-bottom: 25px; display: flex; gap: 15px; flex-wrap: wrap; align-items: center; }
        .filters-bar input, .filters-bar select { padding: 8px 15px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 0.85rem; min-width: 180px; }
        .badge-count { font-size: 0.8rem; background: #e0e7ff; color: #667eea; padding: 4px 12px; border-radius: 20px; margin-left: 10px; }
        
        .contratos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(400px, 1fr)); gap: 20px; }
        @media (max-width: 640px) { .contratos-grid { grid-template-columns: 1fr; } }
        
        .card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: all 0.3s; border-left: 4px solid; }
        .card.ativo { border-left-color: #10b981; }
        .card.rascunho { border-left-color: #f59e0b; }
        .card.encerrado { border-left-color: #6b7280; }
        .card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .card-header { padding: 20px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .card-title { font-weight: 700; font-size: 1.1rem; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
        .badge-status { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; color: white; }
        .card-body { padding: 20px; }
        .info-row { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; font-size: 0.85rem; color: #6b7280; flex-wrap: wrap; }
        .info-row i { width: 20px; color: #667eea; }
        .valor-contrato { color: #10b981; font-weight: 700; font-size: 1rem; }
        .conteudo-preview { background: #f9fafb; padding: 12px; border-radius: 12px; font-size: 0.85rem; color: #4b5563; margin-top: 12px; line-height: 1.5; max-height: 100px; overflow: hidden; position: relative; }
        .conteudo-preview::after { content: ''; position: absolute; bottom: 0; left: 0; right: 0; height: 30px; background: linear-gradient(transparent, #f9fafb); }
        .card-footer { padding: 15px 20px; background: #f9fafb; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e5e7eb; flex-wrap: wrap; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 2000; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 24px; width: 100%; max-width: 900px; max-height: 90vh; overflow-y: auto; }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 24px 24px 0 0; }
        .modal-header h3 { font-size: 1.2rem; }
        .modal-close { background: none; border: none; color: white; font-size: 1.5rem; cursor: pointer; text-decoration: none; }
        .modal-body { padding: 24px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: 600; font-size: 0.85rem; color: #374151; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 14px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.9rem; font-family: inherit; transition: all 0.2s; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .form-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px; padding-top: 16px; border-top: 1px solid #e5e7eb; }
        
        .message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; background: #d1fae5; color: #065f46; display: flex; align-items: center; gap: 10px; }
        .message.error { background: #fee2e2; color: #dc2626; }
        .empty-state { text-align: center; padding: 60px 20px; background: white; border-radius: 20px; }
        .empty-state i { font-size: 4rem; color: #d1d5db; margin-bottom: 20px; }
        
        .note-editor { border-radius: 12px; border-color: #e5e7eb; }
        
        @media (max-width: 640px) {
            .form-row { grid-template-columns: 1fr; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        .input-money { text-align: right; font-family: monospace; font-size: 1rem; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
    <h1>
        <i class="fas fa-file-signature"></i> 
        Contratos
        <span class="badge-count"><?= count($contratos) ?> total</span>
    </h1>
    <div style="display: flex; gap: 12px;">
        <a href="gerador-contratos/index.php" class="btn btn-info" target="_self">
            <i class="fas fa-magic"></i> Gerador Rápido de Contratos
        </a>
        <button class="btn btn-primary" onclick="openCreateModal()">
            <i class="fas fa-plus"></i> Novo Contrato
        </button>
    </div>
</div>
        
        <?php if ($msg === 'criado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Contrato criado com sucesso!</div>
        <?php elseif ($msg === 'editado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Contrato atualizado!</div>
        <?php elseif ($msg === 'excluido'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Contrato excluído!</div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></div>
        <?php endif; ?>
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total"><i class="fas fa-file-contract"></i></div>
                <div class="stat-value"><?= $stats['total'] ?></div>
                <div class="stat-label">Total de Contratos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon ativos"><i class="fas fa-check-circle"></i></div>
                <div class="stat-value"><?= $stats['ativos'] ?></div>
                <div class="stat-label">Ativos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon rascunhos"><i class="fas fa-pen"></i></div>
                <div class="stat-value"><?= $stats['rascunhos'] ?></div>
                <div class="stat-label">Rascunhos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon valor"><i class="fas fa-dollar-sign"></i></div>
                <div class="stat-value">R$ <?= number_format($stats['valor_total'], 2, ',', '.') ?></div>
                <div class="stat-label">Valor Total</div>
            </div>
        </div>
        
        <!-- Filtros -->
        <div class="filters-bar">
            <i class="fas fa-search" style="color: #9ca3af;"></i>
            <input type="text" id="filterSearch" placeholder="Buscar por título, cliente ou processo...">
            <select id="filterStatus">
                <option value="">Todos os status</option>
                <option value="rascunho">Rascunho</option>
                <option value="ativo">Ativo</option>
                <option value="encerrado">Encerrado</option>
            </select>
            <button class="btn btn-secondary btn-sm" onclick="clearFilters()">
                <i class="fas fa-times"></i> Limpar
            </button>
        </div>
        
        <?php if (empty($contratos)): ?>
            <div class="empty-state">
                <i class="fas fa-file-signature"></i>
                <h3>Nenhum contrato encontrado</h3>
                <p>Clique em "Novo Contrato" para criar seu primeiro documento.</p>
                <button class="btn btn-primary" onclick="openCreateModal()" style="margin-top: 20px;">
                    <i class="fas fa-plus"></i> Criar primeiro contrato
                </button>
            </div>
        <?php else: ?>
            <div class="contratos-grid" id="contratosGrid">
                <?php foreach ($contratos as $c): ?>
                <div class="card <?= e($c['status']) ?>" data-status="<?= e($c['status']) ?>" data-search="<?= e(strtolower($c['titulo'] . ' ' . ($c['cliente_nome'] ?? '') . ' ' . ($c['processo_titulo'] ?? ''))) ?>">
                    <div class="card-header">
                        <div class="card-title">
                            <span><?= e($c['titulo'] ?? 'Sem título') ?></span>
                            <span class="badge-status" style="background: <?= $status_cores[$c['status']] ?? '#6b7280' ?>">
                                <?= $status_labels[$c['status']] ?? ucfirst($c['status']) ?>
                            </span>
                        </div>
                    </div>
                    
                    <div class="card-body">
                        <div class="info-row">
                            <?php if (!empty($c['cliente_nome'])): ?>
                                <span><i class="fas fa-user"></i> <?= e($c['cliente_nome']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($c['valor'])): ?>
                                <span class="valor-contrato"><i class="fas fa-dollar-sign"></i> R$ <?= number_format((float)$c['valor'], 2, ',', '.') ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (!empty($c['processo_titulo'])): ?>
                            <div class="info-row">
                                <i class="fas fa-gavel"></i>
                                <span><?= e($c['processo_titulo']) ?> <?= !empty($c['processo_numero']) ? '- ' . e($c['processo_numero']) : '' ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($c['data_assinatura'])): ?>
                            <div class="info-row">
                                <i class="fas fa-calendar"></i>
                                <span>Assinatura: <?= date('d/m/Y', strtotime($c['data_assinatura'])) ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <div class="info-row">
                            <i class="fas fa-clock"></i>
                            <span>Criado em: <?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></span>
                        </div>
                        
                        <?php if (!empty($c['conteudo'])): ?>
                            <div class="conteudo-preview">
                                <i class="fas fa-file-alt" style="margin-right: 8px;"></i>
                                <?= e(strip_tags(mb_strlen($c['conteudo']) > 150 ? mb_substr($c['conteudo'], 0, 150) . '...' : $c['conteudo'])) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-footer">
                        <?php if (!empty($c['arquivo'])): ?>
                            <a href="../uploads/contratos/<?= e($c['arquivo']) ?>" target="_blank" class="btn btn-info btn-sm">
                                <i class="fas fa-download"></i> Baixar
                            </a>
                        <?php endif; ?>
                        <a href="?edit=<?= (int)$c['id'] ?>" class="btn btn-warning btn-sm">
                            <i class="fas fa-edit"></i> Editar
                        </a>
                        <form method="POST" onsubmit="return confirm('Excluir este contrato? Esta ação não pode ser desfeita.')" style="display:inline">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">
                                <i class="fas fa-trash"></i> Excluir
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Modal Criar Contrato -->
    <div class="modal" id="createModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus"></i> Novo Contrato</h3>
                <button class="modal-close" onclick="closeCreateModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Título *</label>
                            <input type="text" name="titulo" required placeholder="Ex: Contrato de Prestação de Serviços">
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="rascunho">Rascunho</option>
                                <option value="ativo">Ativo</option>
                                <option value="encerrado">Encerrado</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id">
                                <option value="">Selecione um cliente</option>
                                <?php foreach ($clientes as $cliente): ?>
                                    <option value="<?= (int)$cliente['id'] ?>">
                                        <?= e($cliente['nome']) ?> - <?= e($cliente['cpf_cnpj'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Processo Relacionado</label>
                            <select name="processo_id">
                                <option value="">Selecione um processo</option>
                                <?php foreach ($processos as $processo): ?>
                                    <option value="<?= (int)$processo['id'] ?>">
                                        <?= e($processo['titulo']) ?> <?= !empty($processo['numero']) ? '- ' . e($processo['numero']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data de Assinatura</label>
                            <input type="date" name="data_assinatura">
                        </div>
                        <div class="form-group">
                            <label>Valor (R$)</label>
                            <input type="text" name="valor" class="input-money" placeholder="0,00" value="0,00">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Conteúdo do Contrato *</label>
                        <textarea name="conteudo" id="conteudoCreate" class="summernote" rows="10" required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Arquivo do Contrato (PDF, DOC, DOCX)</label>
                        <input type="file" name="arquivo" accept=".pdf,.doc,.docx">
                        <small style="color: #6b7280; display: block; margin-top: 5px;">Upload opcional. Formatos aceitos: PDF, DOC, DOCX</small>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancelar</button>
                        <button type="submit" class="btn btn-success">Salvar Contrato</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal Editar Contrato -->
    <?php if ($edit_contrato): ?>
    <div class="modal active" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Editar Contrato</h3>
                <a href="contratos.php" class="modal-close">&times;</a>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" value="<?= (int)$edit_contrato['id'] ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Título *</label>
                            <input type="text" name="titulo" value="<?= e($edit_contrato['titulo']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Status</label>
                            <select name="status">
                                <option value="rascunho" <?= $edit_contrato['status'] === 'rascunho' ? 'selected' : '' ?>>Rascunho</option>
                                <option value="ativo" <?= $edit_contrato['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                                <option value="encerrado" <?= $edit_contrato['status'] === 'encerrado' ? 'selected' : '' ?>>Encerrado</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id">
                                <option value="">Selecione um cliente</option>
                                <?php foreach ($clientes as $cliente): ?>
                                    <option value="<?= (int)$cliente['id'] ?>" <?= ($edit_contrato['cliente_id'] == $cliente['id']) ? 'selected' : '' ?>>
                                        <?= e($cliente['nome']) ?> - <?= e($cliente['cpf_cnpj'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Processo Relacionado</label>
                            <select name="processo_id">
                                <option value="">Selecione um processo</option>
                                <?php foreach ($processos as $processo): ?>
                                    <option value="<?= (int)$processo['id'] ?>" <?= ($edit_contrato['processo_id'] == $processo['id']) ? 'selected' : '' ?>>
                                        <?= e($processo['titulo']) ?> <?= !empty($processo['numero']) ? '- ' . e($processo['numero']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Data de Assinatura</label>
                            <input type="date" name="data_assinatura" value="<?= e($edit_contrato['data_assinatura'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Valor (R$)</label>
                            <input type="text" name="valor" class="input-money" value="<?= !empty($edit_contrato['valor']) ? number_format((float)$edit_contrato['valor'], 2, ',', '.') : '0,00' ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Conteúdo do Contrato *</label>
                        <textarea name="conteudo" id="conteudoEdit" class="summernote" rows="10" required><?= e($edit_contrato['conteudo'] ?? '') ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Arquivo do Contrato (PDF, DOC, DOCX)</label>
                        <?php if (!empty($edit_contrato['arquivo'])): ?>
                            <div style="margin-bottom: 10px;">
                                <span style="background: #e0e7ff; padding: 5px 10px; border-radius: 8px; font-size: 0.85rem;">
                                    <i class="fas fa-file-pdf"></i> <?= e($edit_contrato['arquivo']) ?>
                                </span>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="arquivo" accept=".pdf,.doc,.docx">
                        <small style="color: #6b7280; display: block; margin-top: 5px;">Deixe em branco para manter o arquivo atual</small>
                    </div>
                    
                    <div class="form-actions">
                        <a href="contratos.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-success">Atualizar Contrato</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/summernote@0.8.18/dist/summernote-bs4.min.js"></script>
    
    <script>
        $(document).ready(function() {
            $('.summernote').summernote({
                height: 250,
                toolbar: [
                    ['style', ['style']],
                    ['font', ['bold', 'underline', 'clear']],
                    ['color', ['color']],
                    ['para', ['ul', 'ol', 'paragraph']],
                    ['table', ['table']],
                    ['insert', ['link']],
                    ['view', ['fullscreen', 'codeview', 'help']]
                ],
                placeholder: 'Digite o conteúdo do contrato aqui...'
            });
        });
        
        function openCreateModal() { 
            document.getElementById('createModal').classList.add('active'); 
            setTimeout(() => {
                let valorInput = document.querySelector('#createModal input[name="valor"]');
                if (valorInput) valorInput.value = '0,00';
                $('#conteudoCreate').summernote('code', '');
            }, 100);
        }
        
        function closeCreateModal() { 
            document.getElementById('createModal').classList.remove('active'); 
        }
        
        const filterSearch = document.getElementById('filterSearch');
        const filterStatus = document.getElementById('filterStatus');
        const cards = document.querySelectorAll('.card');
        
        function applyFilters() {
            const searchTerm = filterSearch ? filterSearch.value.toLowerCase() : '';
            const statusTerm = filterStatus ? filterStatus.value : '';
            
            cards.forEach(card => {
                const searchText = card.dataset.search || '';
                const cardStatus = card.dataset.status;
                
                let show = true;
                if (searchTerm && !searchText.includes(searchTerm)) show = false;
                if (statusTerm && cardStatus !== statusTerm) show = false;
                
                card.style.display = show ? 'block' : 'none';
            });
        }
        
        function clearFilters() { 
            if (filterSearch) filterSearch.value = ''; 
            if (filterStatus) filterStatus.value = ''; 
            applyFilters(); 
        }
        
        if (filterSearch) filterSearch.addEventListener('keyup', applyFilters);
        if (filterStatus) filterStatus.addEventListener('change', applyFilters);
        
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });
        
        function mascaraMoedaHandler(e) {
            let valor = e.target.value;
            let numero = valor.replace(/\D/g, '');
            
            if (numero === '') {
                e.target.value = '0,00';
                return;
            }
            
            let numeroFloat = parseFloat(numero) / 100;
            e.target.value = numeroFloat.toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }
        
        function apenasNumerosEVirgula(e) {
            const tecla = e.key;
            if (!/^\d$/.test(tecla) && 
                tecla !== 'Backspace' && 
                tecla !== 'Delete' && 
                tecla !== 'Tab' && 
                tecla !== 'Enter' &&
                tecla !== 'ArrowLeft' && 
                tecla !== 'ArrowRight' && 
                tecla !== 'ArrowUp' && 
                tecla !== 'ArrowDown' &&
                tecla !== 'Home' &&
                tecla !== 'End') {
                e.preventDefault();
            }
        }
        
        function aplicarMascaraMoeda() {
            document.querySelectorAll('input[name="valor"]').forEach(input => {
                input.removeEventListener('input', mascaraMoedaHandler);
                input.removeEventListener('keydown', apenasNumerosEVirgula);
                
                input.addEventListener('input', mascaraMoedaHandler);
                input.addEventListener('keydown', apenasNumerosEVirgula);
                
                let valorAtual = input.value;
                if (valorAtual && valorAtual !== '0,00') {
                    let numero = valorAtual.replace(/\D/g, '');
                    if (numero !== '' && numero !== '000') {
                        let numeroFloat = parseFloat(numero) / 100;
                        input.value = numeroFloat.toLocaleString('pt-BR', {
                            minimumFractionDigits: 2,
                            maximumFractionDigits: 2
                        });
                    }
                }
            });
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            aplicarMascaraMoeda();
        });
        
        if (document.getElementById('editModal')) {
            aplicarMascaraMoeda();
        }
    </script>
</body>
</html>