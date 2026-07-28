<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php'); 
    exit();
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = getEscritorioId();
$msg = $_GET['msg'] ?? '';
$error = '';

// ============================================================
// ✅ BUSCAR CLIENTES DO ESCRITÓRIO (PARA O SELECT)
// ============================================================
$clientes = [];
try {
    $stmt = $db->prepare("
        SELECT id, nome 
        FROM clientes 
        WHERE escritorio_id = :escritorio_id 
        ORDER BY nome ASC
    ");
    $stmt->execute([':escritorio_id' => $escritorio_id]);
    $clientes = $stmt->fetchAll();
} catch (PDOException $e) {
    $clientes = [];
    error_log("Erro ao buscar clientes: " . $e->getMessage());
}

// ============================================================
// ✅ BUSCAR PROCESSOS DO ESCRITÓRIO (PARA O SELECT)
// ============================================================
$processosSelect = [];
try {
    $stmt = $db->prepare("
        SELECT p.id, p.titulo, p.numero 
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE c.escritorio_id = :escritorio_id 
        ORDER BY p.titulo ASC
    ");
    $stmt->execute([':escritorio_id' => $escritorio_id]);
    $processosSelect = $stmt->fetchAll();
} catch (PDOException $e) {
    $processosSelect = [];
}

// ============================================================
// CRUD Operations (CORRIGIDOS)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ✅ CORRIGIDO: Create com escritorio_id
    if ($action === 'create') {
        try {
            $stmt = $db->prepare("INSERT INTO processos 
                (usuario_id, escritorio_id, titulo, numero_processo, cliente_id, fase, valor_causa, vara, comarca, uf, observacoes, created_at) 
                VALUES (?, ?, ?, ?, ?, 'tratativa', ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $usuario_id,
                $escritorio_id,
                trim($_POST['titulo'] ?? ''),
                trim($_POST['numero_processo'] ?? ''),
                !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null,
                (float) str_replace(',', '.', str_replace('.', '', $_POST['valor_causa'] ?? '0')),
                trim($_POST['vara'] ?? ''),
                trim($_POST['comarca'] ?? ''),
                trim($_POST['uf'] ?? ''),
                trim($_POST['observacoes'] ?? '')
            ]);
            header('Location: processos.php?msg=criado'); 
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao criar: " . $e->getMessage();
        }
    }
    
    // ✅ CORRIGIDO: Edit verifica escritório via cliente
    if ($action === 'edit') {
        try {
            // Primeiro verifica se o cliente pertence ao escritório
            $stmtCheck = $db->prepare("
                SELECT id FROM clientes 
                WHERE id = ? AND escritorio_id = ?
            ");
            $cliente_id = !empty($_POST['cliente_id']) ? (int) $_POST['cliente_id'] : null;
            if ($cliente_id) {
                $stmtCheck->execute([$cliente_id, $escritorio_id]);
                if (!$stmtCheck->fetch()) {
                    $error = "Cliente não pertence ao seu escritório!";
                    goto skip_edit;
                }
            }
            
            $stmt = $db->prepare("UPDATE processos SET 
                titulo = ?, 
                numero_processo = ?, 
                cliente_id = ?, 
                valor_causa = ?, 
                vara = ?, 
                comarca = ?, 
                uf = ?, 
                observacoes = ?,
                updated_at = NOW()
                WHERE id = ? AND usuario_id = ?");
            $stmt->execute([
                trim($_POST['titulo'] ?? ''),
                trim($_POST['numero_processo'] ?? ''),
                $cliente_id,
                (float) str_replace(',', '.', str_replace('.', '', $_POST['valor_causa'] ?? '0')),
                trim($_POST['vara'] ?? ''),
                trim($_POST['comarca'] ?? ''),
                trim($_POST['uf'] ?? ''),
                trim($_POST['observacoes'] ?? ''),
                (int) $_POST['id'],
                $usuario_id
            ]);
            header('Location: processos.php?msg=editado'); 
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao editar: " . $e->getMessage();
        }
        skip_edit:;
    }
    
    // ✅ CORRIGIDO: Update Fase
    if ($action === 'update_fase') {
        $stmt = $db->prepare("
            UPDATE processos p
            INNER JOIN clientes c ON p.cliente_id = c.id
            SET p.fase = ?, p.updated_at = NOW()
            WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
        ");
        $stmt->execute([$_POST['fase'], (int) $_POST['id'], $usuario_id, $escritorio_id]);
        header('Location: processos.php?msg=fase_alterada'); 
        exit();
    }
    
    // ✅ CORRIGIDO: Delete verifica escritório
    if ($action === 'delete') {
        $stmt = $db->prepare("
            DELETE p FROM processos p
            INNER JOIN clientes c ON p.cliente_id = c.id
            WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
        ");
        $stmt->execute([(int) $_POST['id'], $usuario_id, $escritorio_id]);
        header('Location: processos.php?msg=excluido'); 
        exit();
    }
}

// ============================================================
// ✅ CORRIGIDO: Buscar processo para edição
// ============================================================
$edit_processo = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("
        SELECT p.* 
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
    ");
    $stmt->execute([(int) $_GET['edit'], $usuario_id, $escritorio_id]);
    $edit_processo = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ============================================================
// ✅ CORRIGIDO: Buscar todos os processos do escritório
// ============================================================
$stmt = $db->prepare("
    SELECT p.*, c.nome as cliente_nome 
    FROM processos p 
    INNER JOIN clientes c ON p.cliente_id = c.id 
    WHERE c.escritorio_id = ?
    ORDER BY p.created_at DESC
");
$stmt->execute([$escritorio_id]);
$processos = $stmt->fetchAll();

// ============================================================
// FUNÇÕES AUXILIARES
// ============================================================
function e(?string $s): string { 
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}

$fases_labels = [
    'tratativa' => '1ª Tratativa',
    'analise' => '2ª Análise', 
    'administrativo' => '3ª Administrativo',
    'judicial' => '4ª Judicial',
    'concluido' => '5ª Concluído',
    'desistente' => '6ª Desistente'
];

$fases_cores = [
    'tratativa' => '#667eea',
    'analise' => '#8b5cf6',
    'administrativo' => '#f59e0b',
    'judicial' => '#ef4444',
    'concluido' => '#10b981',
    'desistente' => '#6b7280'
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processos - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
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
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        
        .processos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 20px; }
        .card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: all 0.3s; }
        .card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .card-header { padding: 20px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .card-title { font-weight: 700; font-size: 1.1rem; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
        .card-number { font-family: monospace; font-size: 0.85rem; color: #667eea; background: #e0e7ff; padding: 4px 10px; border-radius: 20px; display: inline-block; }
        .badge-fase { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 600; color: white; }
        .card-body { padding: 20px; }
        .info-row { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; font-size: 0.85rem; color: #6b7280; flex-wrap: wrap; }
        .info-row i { width: 20px; color: #667eea; }
        .valor-causa { color: #10b981; font-weight: 700; font-size: 1rem; }
        .observacoes { background: #f9fafb; padding: 12px; border-radius: 12px; font-size: 0.85rem; color: #4b5563; margin-top: 12px; line-height: 1.5; }
        .card-footer { padding: 15px 20px; background: #f9fafb; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e5e7eb; flex-wrap: wrap; }
        
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 2000; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 24px; width: 100%; max-width: 600px; max-height: 90vh; overflow-y: auto; }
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
        .filters-bar { background: white; padding: 15px 20px; border-radius: 16px; margin-bottom: 25px; display: flex; gap: 15px; flex-wrap: wrap; align-items: center; }
        .filters-bar input, .filters-bar select { padding: 8px 15px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 0.85rem; min-width: 180px; }
        .badge-count { font-size: 0.8rem; background: #e0e7ff; color: #667eea; padding: 4px 12px; border-radius: 20px; margin-left: 10px; }
        
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 15px; } 
            .processos-grid { grid-template-columns: 1fr; } 
            .form-row { grid-template-columns: 1fr; }
        }

        .input-money {
            text-align: right;
            font-family: monospace;
            font-size: 1rem;
        }
        .input-money:focus {
            text-align: right;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-gavel"></i> 
                Meus Processos
                <span class="badge-count"><?= count($processos) ?> total</span>
            </h1>
            <button class="btn btn-primary" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Novo Processo
            </button>
        </div>
        
        <?php if ($msg === 'criado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Processo criado com sucesso!</div>
        <?php elseif ($msg === 'editado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Processo atualizado!</div>
        <?php elseif ($msg === 'excluido'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Processo excluído!</div>
        <?php elseif ($msg === 'fase_alterada'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Fase alterada!</div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></div>
        <?php endif; ?>
        
        <div class="filters-bar">
            <i class="fas fa-search" style="color: #9ca3af;"></i>
            <input type="text" id="filterSearch" placeholder="Buscar por título, número ou cliente...">
            <select id="filterFase">
                <option value="">Todas as fases</option>
                <?php foreach ($fases_labels as $key => $label): ?>
                    <option value="<?= e($key) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-secondary btn-sm" onclick="clearFilters()">
                <i class="fas fa-times"></i> Limpar
            </button>
        </div>
        
        <?php if (empty($processos)): ?>
            <div class="empty-state">
                <i class="fas fa-folder-open"></i>
                <p>Nenhum processo cadastrado ainda</p>
                <button class="btn btn-primary" onclick="openCreateModal()">
                    <i class="fas fa-plus"></i> Criar primeiro processo
                </button>
            </div>
        <?php else: ?>
            <div class="processos-grid" id="processosGrid">
                <?php foreach ($processos as $p): ?>
                <div class="card" data-fase="<?= e($p['fase']) ?>" data-search="<?= e(strtolower($p['titulo'] . ' ' . ($p['numero_processo'] ?? '') . ' ' . ($p['cliente_nome'] ?? ''))) ?>">
                    <div class="card-header">
                        <div class="card-title">
                            <span><?= e($p['titulo'] ?? 'Sem título') ?></span>
                            <span class="badge-fase" style="background: <?= $fases_cores[$p['fase']] ?? '#6b7280' ?>">
                                <?= $fases_labels[$p['fase']] ?? ucfirst($p['fase']) ?>
                            </span>
                        </div>
                        <?php if (!empty($p['numero_processo'])): ?>
                            <div class="card-number">
                                <i class="fas fa-hashtag"></i> <?= e($p['numero_processo']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-body">
                        <div class="info-row">
                            <?php if (!empty($p['cliente_nome'])): ?>
                                <span><i class="fas fa-user"></i> <?= e($p['cliente_nome']) ?></span>
                            <?php endif; ?>
                           <?php if ($p['valor_causa'] > 0): ?>
                                <span class="valor-causa"><i class="fas fa-dollar-sign"></i> R$ <?= number_format((float)($p['valor_causa'] ?? 0), 2, ',', '.') ?></span>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (!empty($p['vara']) || !empty($p['comarca'])): ?>
                            <div class="info-row">
                                <i class="fas fa-building"></i>
                                <span><?= e($p['vara']) ?> <?= e($p['comarca']) ?> <?= e($p['uf']) ?></span>
                            </div>
                        <?php endif; ?>
                        
                        <div class="info-row">
                            <i class="fas fa-calendar"></i>
                            <span>Criado em: <?= date('d/m/Y', strtotime($p['created_at'])) ?></span>
                        </div>
                        
                        <?php if (!empty($p['observacoes'])): ?>
                            <div class="observacoes">
                                <i class="fas fa-file-alt" style="margin-right: 8px;"></i>
                                <?= e(mb_strlen($p['observacoes']) > 100 ? mb_substr($p['observacoes'], 0, 100) . '...' : $p['observacoes']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-footer">
                        <select class="btn btn-sm" style="background: #f3f4f6;" onchange="updateFase(this, <?= (int)$p['id'] ?>)">
                            <?php foreach ($fases_labels as $key => $label): ?>
                                <option value="<?= e($key) ?>" <?= $p['fase'] === $key ? 'selected' : '' ?>>
                                    <?= e($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <a href="?edit=<?= (int)$p['id'] ?>" class="btn btn-warning btn-sm">
                            <i class="fas fa-edit"></i> Editar
                        </a>
                        <form method="POST" onsubmit="return confirm('Excluir este processo?')" style="display:inline">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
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
    
    <!-- Modal Criar Processo -->
    <div class="modal" id="createModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus"></i> Novo Processo</h3>
                <button class="modal-close" onclick="closeCreateModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="create">
                    
                    <div class="form-group">
                        <label>Título do Processo *</label>
                        <input type="text" name="titulo" required placeholder="Ex: Ação de Cobrança - João Silva">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Número do Processo</label>
                            <input type="text" name="numero_processo" placeholder="Ex: 0012345-67.2024.8.26.0100">
                        </div>
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id">
                                <option value="">Selecione um cliente</option>
                                <?php foreach ($clientes as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Vara</label>
                            <input type="text" name="vara" placeholder="Ex: 2ª Vara Cível">
                        </div>
                        <div class="form-group">
                            <label>Comarca</label>
                            <input type="text" name="comarca" placeholder="Ex: São Paulo">
                        </div>
                        <div class="form-group">
                            <label>UF</label>
                            <select name="uf">
                                <option value="">Selecione</option>
                                <?php foreach(['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
                                    <option value="<?= e($uf) ?>"><?= e($uf) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Valor da Causa (R$)</label>
                        <input type="text" name="valor_causa" class="input-money" 
                               placeholder="Ex: 1.500,00" value="0,00">
                    </div>
                    
                    <div class="form-group">
                        <label>Observações</label>
                        <textarea name="observacoes" rows="3" placeholder="Detalhes do processo, prazos importantes, partes envolvidas..."></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar Processo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal Editar Processo -->
    <?php if ($edit_processo): ?>
    <div class="modal active" id="editModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Editar Processo</h3>
                <a href="processos.php" class="modal-close">&times;</a>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" value="<?= (int)$edit_processo['id'] ?>">
                    
                    <div class="form-group">
                        <label>Título do Processo *</label>
                        <input type="text" name="titulo" value="<?= e($edit_processo['titulo']) ?>" required>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Número do Processo</label>
                            <input type="text" name="numero_processo" value="<?= e($edit_processo['numero_processo']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Cliente</label>
                            <select name="cliente_id">
                                <option value="">Selecione um cliente</option>
                                <?php foreach ($clientes as $c): ?>
                                    <option value="<?= (int)$c['id'] ?>" <?= ($edit_processo['cliente_id'] == $c['id']) ? 'selected' : '' ?>>
                                        <?= e($c['nome']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Vara</label>
                            <input type="text" name="vara" value="<?= e($edit_processo['vara']) ?>">
                        </div>
                        <div class="form-group">
                            <label>Comarca</label>
                            <input type="text" name="comarca" value="<?= e($edit_processo['comarca']) ?>">
                        </div>
                        <div class="form-group">
                            <label>UF</label>
                            <select name="uf">
                                <option value="">Selecione</option>
                                <?php foreach(['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
                                    <option value="<?= e($uf) ?>" <?= ($edit_processo['uf'] == $uf) ? 'selected' : '' ?>>
                                        <?= e($uf) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Valor da Causa (R$)</label>
                        <input type="text" name="valor_causa" class="input-money" 
                               value="<?= number_format((float)($edit_processo['valor_causa'] ?? 0), 2, ',', '.') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Observações</label>
                        <textarea name="observacoes" rows="3"><?= e($edit_processo['observacoes']) ?></textarea>
                    </div>
                    
                    <div class="form-actions">
                        <a href="processos.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">Atualizar Processo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <script>
    function openCreateModal() { 
        document.getElementById('createModal').classList.add('active'); 
        setTimeout(() => {
            let valorInput = document.querySelector('#createModal input[name="valor_causa"]');
            if (valorInput) valorInput.value = '0,00';
        }, 100);
    }
    
    function closeCreateModal() { 
        document.getElementById('createModal').classList.remove('active'); 
    }
    
    function updateFase(select, id) {
        const fase = select.value;
        const form = document.createElement('form');
        form.method = 'POST';
        form.style.display = 'none';
        form.innerHTML = `
            <input type="hidden" name="action" value="update_fase">
            <input type="hidden" name="id" value="${id}">
            <input type="hidden" name="fase" value="${fase}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
    
    const filterSearch = document.getElementById('filterSearch');
    const filterFase = document.getElementById('filterFase');
    const cards = document.querySelectorAll('.card');
    
    function applyFilters() {
        const searchTerm = filterSearch.value.toLowerCase();
        const faseTerm = filterFase.value;
        
        cards.forEach(card => {
            const searchText = card.dataset.search || '';
            const cardFase = card.dataset.fase;
            
            let show = true;
            if (searchTerm && !searchText.includes(searchTerm)) show = false;
            if (faseTerm && cardFase !== faseTerm) show = false;
            
            card.style.display = show ? 'block' : 'none';
        });
    }
    
    function clearFilters() { 
        filterSearch.value = ''; 
        filterFase.value = ''; 
        applyFilters(); 
    }
    
    filterSearch.addEventListener('keyup', applyFilters);
    filterFase.addEventListener('change', applyFilters);
    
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
        document.querySelectorAll('input[name="valor_causa"]').forEach(input => {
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
    </script>
</body>
</html>