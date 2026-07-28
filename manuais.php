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
// ✅ VERIFICAR SE TABELA EXISTE E CRIAR SE NECESSÁRIO
// ============================================================
try {
    $checkTable = $db->query("SHOW TABLES LIKE 'manuais'");
    if ($checkTable->rowCount() === 0) {
        $db->exec("
            CREATE TABLE `manuais` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `usuario_id` int(11) NOT NULL,
                `escritorio_id` int(11) NOT NULL,
                `titulo` varchar(255) NOT NULL,
                `categoria` varchar(100) NOT NULL,
                `conteudo` longtext NOT NULL,
                `url_video` varchar(500) DEFAULT NULL,
                `url_anexo` varchar(500) DEFAULT NULL,
                `tags` varchar(255) DEFAULT NULL,
                `destaque` tinyint(1) DEFAULT 0,
                `visualizacoes` int(11) DEFAULT 0,
                `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                `updated_at` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `usuario_id` (`usuario_id`),
                KEY `escritorio_id` (`escritorio_id`),
                KEY `categoria` (`categoria`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }
} catch (PDOException $e) {
    error_log("Erro ao verificar/criar tabela: " . $e->getMessage());
}

// ============================================================
// Categorias pré-definidas
// ============================================================
$categorias = [
    'certificado_digital' => 'Certificado Digital',
    'sistemas_tribunais' => 'Sistemas dos Tribunais',
    'softwares_advocacia' => 'Softwares para Advocacia',
    'peticionamento' => 'Peticionamento Eletrônico',
    'assinatura_digital' => 'Assinatura Digital',
    'dicas_escritorio' => 'Dicas para Escritório',
    'tutoriais_gerais' => 'Tutoriais Gerais'
];

$categorias_icons = [
    'certificado_digital' => 'fa-shield-alt',
    'sistemas_tribunais' => 'fa-gavel',
    'softwares_advocacia' => 'fa-laptop-code',
    'peticionamento' => 'fa-file-signature',
    'assinatura_digital' => 'fa-file-signature',
    'dicas_escritorio' => 'fa-lightbulb',
    'tutoriais_gerais' => 'fa-graduation-cap'
];

$categorias_cores = [
    'certificado_digital' => '#dc2626',
    'sistemas_tribunais' => '#2563eb',
    'softwares_advocacia' => '#7c3aed',
    'peticionamento' => '#059669',
    'assinatura_digital' => '#d97706',
    'dicas_escritorio' => '#0891b2',
    'tutoriais_gerais' => '#6b7280'
];

// ============================================================
// CRUD Operations
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // CREATE
    if ($action === 'create') {
        try {
            $stmt = $db->prepare("
                INSERT INTO manuais 
                (usuario_id, escritorio_id, titulo, categoria, conteudo, url_video, url_anexo, tags, destaque, created_at) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            
            // Upload de anexo
            $anexo_path = null;
            if (isset($_FILES['anexo']) && $_FILES['anexo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = __DIR__ . '/uploads/manuais/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $ext = pathinfo($_FILES['anexo']['name'], PATHINFO_EXTENSION);
                $filename = uniqid() . '.' . $ext;
                $anexo_path = 'uploads/manuais/' . $filename;
                
                move_uploaded_file($_FILES['anexo']['tmp_name'], __DIR__ . '/' . $anexo_path);
            }
            
            $stmt->execute([
                $usuario_id,
                $escritorio_id,
                trim($_POST['titulo']),
                $_POST['categoria'],
                $_POST['conteudo'],
                $_POST['url_video'] ?? null,
                $anexo_path,
                $_POST['tags'] ?? null,
                isset($_POST['destaque']) ? 1 : 0
            ]);
            
            header('Location: manuais.php?msg=criado');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao criar manual: " . $e->getMessage();
        }
    }
    
    // EDIT
    if ($action === 'edit') {
        try {
            $manual_id = (int) $_POST['id'];
            
            // Verificar se o manual pertence ao escritório
            $stmtCheck = $db->prepare("
                SELECT id FROM manuais 
                WHERE id = ? AND escritorio_id = ?
            ");
            $stmtCheck->execute([$manual_id, $escritorio_id]);
            if (!$stmtCheck->fetch()) {
                $error = "Manual não pertence ao seu escritório!";
                goto skip_edit_manual;
            }
            
            $stmt = $db->prepare("
                UPDATE manuais SET 
                    titulo = ?,
                    categoria = ?,
                    conteudo = ?,
                    url_video = ?,
                    tags = ?,
                    destaque = ?,
                    updated_at = NOW()
                WHERE id = ? AND escritorio_id = ?
            ");
            
            $stmt->execute([
                trim($_POST['titulo']),
                $_POST['categoria'],
                $_POST['conteudo'],
                $_POST['url_video'] ?? null,
                $_POST['tags'] ?? null,
                isset($_POST['destaque']) ? 1 : 0,
                $manual_id,
                $escritorio_id
            ]);
            
            header('Location: manuais.php?msg=editado');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao editar: " . $e->getMessage();
        }
        skip_edit_manual:;
    }
    
    // DELETE
    if ($action === 'delete') {
        try {
            $stmt = $db->prepare("
                DELETE FROM manuais 
                WHERE id = ? AND escritorio_id = ?
            ");
            $stmt->execute([(int) $_POST['id'], $escritorio_id]);
            header('Location: manuais.php?msg=excluido');
            exit();
        } catch (PDOException $e) {
            $error = "Erro ao excluir: " . $e->getMessage();
        }
    }
    
    // INCREMENT VISUALIZAÇÃO
    if ($action === 'view') {
        $stmt = $db->prepare("
            UPDATE manuais 
            SET visualizacoes = visualizacoes + 1 
            WHERE id = ? AND escritorio_id = ?
        ");
        $stmt->execute([(int) $_POST['id'], $escritorio_id]);
        exit();
    }
}

// ============================================================
// Buscar manual para edição
// ============================================================
$edit_manual = null;
if (isset($_GET['edit'])) {
    $stmt = $db->prepare("
        SELECT * FROM manuais 
        WHERE id = ? AND escritorio_id = ?
    ");
    $stmt->execute([(int) $_GET['edit'], $escritorio_id]);
    $edit_manual = $stmt->fetch(PDO::FETCH_ASSOC);
}

// ============================================================
// Buscar manual para visualização
// ============================================================
$view_manual = null;
if (isset($_GET['view'])) {
    $stmt = $db->prepare("
        SELECT * FROM manuais 
        WHERE id = ? AND escritorio_id = ?
    ");
    $stmt->execute([(int) $_GET['view'], $escritorio_id]);
    $view_manual = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($view_manual) {
        // Incrementar visualização via AJAX
        echo "<script>
            fetch(window.location.href, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=view&id={$view_manual['id']}'
            });
        </script>";
    }
}

// ============================================================
// Buscar todos os manuais do escritório
// ============================================================
$categoria_filtro = $_GET['categoria'] ?? '';
$busca = $_GET['busca'] ?? '';

$sql = "
    SELECT m.*, u.nome as autor_nome 
    FROM manuais m
    LEFT JOIN usuarios u ON m.usuario_id = u.id
    WHERE m.escritorio_id = :escritorio_id
";
$params = [':escritorio_id' => $escritorio_id];

if ($categoria_filtro) {
    $sql .= " AND m.categoria = :categoria";
    $params[':categoria'] = $categoria_filtro;
}

if ($busca) {
    $sql .= " AND (m.titulo LIKE :busca OR m.tags LIKE :busca OR m.conteudo LIKE :busca)";
    $params[':busca'] = "%$busca%";
}

$sql .= " ORDER BY m.destaque DESC, m.visualizacoes DESC, m.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$manuais = $stmt->fetchAll();


// ============================================================
// Estatísticas
// ============================================================
$stats = [];
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        COALESCE(SUM(visualizacoes), 0) as total_views,
        COUNT(DISTINCT categoria) as total_categorias,
        SUM(CASE WHEN destaque = 1 THEN 1 ELSE 0 END) as total_destaques
    FROM manuais 
    WHERE escritorio_id = ?
");
$stmt->execute([$escritorio_id]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Garantir que todos os valores sejam números
$stats['total'] = (int)($stats['total'] ?? 0);
$stats['total_views'] = (int)($stats['total_views'] ?? 0);
$stats['total_categorias'] = (int)($stats['total_categorias'] ?? 0);
$stats['total_destaques'] = (int)($stats['total_destaques'] ?? 0);


// ============================================================
// FUNÇÕES AUXILIARES
// ============================================================
function e(?string $s): string { 
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); 
}

function formatarTags($tags) {
    if (!$tags) return [];
    return array_map('trim', explode(',', $tags));
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manuais e Tutoriais - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; }
        .main-content { margin-left: 280px; padding: 30px; }
        
        /* Header */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px; }
        .header h1 { font-size: 1.8rem; font-weight: 700; display: flex; align-items: center; gap: 10px; }
        .header h1 i { color: #7c3aed; }
        
        /* Botões */
        .btn { padding: 10px 20px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; text-decoration: none; font-size: 0.9rem; }
        .btn-primary { background: linear-gradient(135deg, #7c3aed, #6d28d9); color: white; box-shadow: 0 4px 12px rgba(124,58,237,0.3); }
        .btn-primary:hover { transform: translateY(-2px); }
        .btn-danger { background: #ef4444; color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        .btn-outline { background: transparent; border: 2px solid #e5e7eb; color: #374151; }
        .btn-outline:hover { background: #f9fafb; border-color: #7c3aed; }
        
        /* Estatísticas */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; padding: 20px; border-radius: 16px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); text-align: center; }
        .stat-card i { font-size: 2rem; color: #7c3aed; margin-bottom: 10px; }
        .stat-card .number { font-size: 2rem; font-weight: 700; color: #111827; }
        .stat-card .label { color: #6b7280; font-size: 0.85rem; margin-top: 5px; }
        
        /* Filtros */
        .filters-bar { background: white; padding: 20px; border-radius: 16px; margin-bottom: 25px; display: flex; gap: 15px; flex-wrap: wrap; align-items: center; }
        .filters-bar input, .filters-bar select { padding: 10px 15px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.9rem; flex: 1; min-width: 200px; }
        .filters-bar input:focus, .filters-bar select:focus { outline: none; border-color: #7c3aed; }
        
        /* Grid de Manuais */
        .manuais-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 25px; }
        .manual-card { background: white; border-radius: 20px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: all 0.3s; cursor: pointer; }
        .manual-card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .manual-card.destaque { border: 2px solid #f59e0b; position: relative; }
        .manual-card.destaque::before { content: "⭐ Destaque"; position: absolute; top: 10px; right: 10px; background: #f59e0b; color: white; padding: 4px 12px; border-radius: 20px; font-size: 0.7rem; font-weight: 600; z-index: 1; }
        
        .manual-header { padding: 20px; background: linear-gradient(135deg, #f8fafc, #fff); border-bottom: 1px solid #e2e8f0; }
        .manual-categoria { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 20px; font-size: 0.7rem; font-weight: 600; margin-bottom: 12px; }
        .manual-titulo { font-size: 1.2rem; font-weight: 700; margin-bottom: 10px; color: #111827; line-height: 1.4; }
        .manual-meta { display: flex; justify-content: space-between; align-items: center; font-size: 0.75rem; color: #6b7280; }
        .manual-visualizacoes i, .manual-data i { margin-right: 4px; }
        
        .manual-body { padding: 20px; }
        .manual-conteudo { color: #4b5563; font-size: 0.9rem; line-height: 1.6; margin-bottom: 15px; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; }
        .manual-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 15px; }
        .tag { background: #f3f4f6; padding: 4px 10px; border-radius: 12px; font-size: 0.7rem; color: #6b7280; }
        
        .manual-footer { padding: 15px 20px; background: #f9fafb; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e5e7eb; }
        
        /* Modal */
        .modal { display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; z-index: 2000; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: white; border-radius: 24px; width: 100%; max-width: 800px; max-height: 90vh; overflow-y: auto; }
        .modal-content.large { max-width: 1000px; }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #7c3aed, #6d28d9); color: white; border-radius: 24px 24px 0 0; }
        .modal-header h3 { font-size: 1.2rem; }
        .modal-close { background: none; border: none; color: white; font-size: 1.5rem; cursor: pointer; text-decoration: none; }
        .modal-body { padding: 24px; }
        
        /* Formulário */
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; font-size: 0.85rem; color: #374151; }
        .form-group label i { margin-right: 6px; color: #7c3aed; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 14px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.9rem; font-family: inherit; transition: all 0.2s; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: #7c3aed; box-shadow: 0 0 0 3px rgba(124,58,237,0.1); }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 24px; padding-top: 16px; border-top: 1px solid #e5e7eb; }
        
        /* Visualização do Manual */
        .view-manual { line-height: 1.8; }
        .view-manual h1 { font-size: 1.8rem; margin-bottom: 15px; }
        .view-manual h2 { font-size: 1.4rem; margin: 20px 0 10px; color: #7c3aed; }
        .view-manual h3 { font-size: 1.2rem; margin: 15px 0 8px; }
        .view-manual p { margin-bottom: 15px; }
        .view-manual ul, .view-manual ol { margin: 15px 0 15px 25px; }
        .view-manual li { margin-bottom: 5px; }
        .view-manual pre { background: #1e293b; color: #e2e8f0; padding: 15px; border-radius: 12px; overflow-x: auto; margin: 15px 0; }
        .view-manual code { background: #f1f5f9; padding: 2px 6px; border-radius: 6px; font-family: monospace; font-size: 0.85rem; }
        .view-manual blockquote { border-left: 4px solid #7c3aed; padding-left: 20px; margin: 15px 0; color: #475569; }
        .view-manual table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        .view-manual th, .view-manual td { border: 1px solid #e2e8f0; padding: 10px; text-align: left; }
        .view-manual th { background: #f8fafc; }
        
        .video-container { position: relative; padding-bottom: 56.25%; height: 0; overflow: hidden; margin: 20px 0; border-radius: 12px; }
        .video-container iframe { position: absolute; top: 0; left: 0; width: 100%; height: 100%; }
        
        .anexo-btn { display: inline-flex; align-items: center; gap: 8px; background: #f3f4f6; padding: 10px 20px; border-radius: 12px; text-decoration: none; color: #374151; margin-top: 20px; transition: all 0.2s; }
        .anexo-btn:hover { background: #e5e7eb; }
        
        .message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; background: #d1fae5; color: #065f46; display: flex; align-items: center; gap: 10px; }
        .message.error { background: #fee2e2; color: #dc2626; }
        
        .empty-state { text-align: center; padding: 60px 20px; background: white; border-radius: 20px; }
        .empty-state i { font-size: 4rem; color: #d1d5db; margin-bottom: 20px; }
        
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 15px; } 
            .manuais-grid { grid-template-columns: 1fr; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-book-open"></i> 
                Manuais e Tutoriais
                <span class="badge-count"><?= $stats['total'] ?? 0 ?> manuais</span>
            </h1>
            <button class="btn btn-primary" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Novo Manual
            </button>
        </div>
        
        <?php if ($msg === 'criado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Manual criado com sucesso!</div>
        <?php elseif ($msg === 'editado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Manual atualizado!</div>
        <?php elseif ($msg === 'excluido'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Manual excluído!</div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="message error"><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></div>
        <?php endif; ?>
        

        <!-- Estatísticas -->
        <div class="stats-grid">
            <div class="stat-card">
                <i class="fas fa-book"></i>
                <div class="stat-value"><?= (int)($stats['total'] ?? 0) ?></div>
                <div class="stat-label">Total de Manuais</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-eye"></i>
                <div class="stat-value"><?= number_format((float)($stats['total_views'] ?? 0), 0, ',', '.') ?></div>
                <div class="stat-label">Visualizações Totais</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-tags"></i>
                <div class="stat-value"><?= (int)($stats['total_categorias'] ?? 0) ?></div>
                <div class="stat-label">Categorias</div>
            </div>
            <div class="stat-card">
                <i class="fas fa-star"></i>
                <div class="stat-value"><?= (int)($stats['total_destaques'] ?? 0) ?></div>
                <div class="stat-label">Manuais em Destaque</div>
            </div>
        </div>
        
        
        <!-- Filtros -->
        <div class="filters-bar">
            <i class="fas fa-search" style="color: #9ca3af;"></i>
            <form method="GET" style="display: flex; gap: 15px; flex: 1; flex-wrap: wrap;">
                <input type="text" name="busca" placeholder="Buscar por título, tags ou conteúdo..." value="<?= e($busca) ?>">
                <select name="categoria">
                    <option value="">Todas as categorias</option>
                    <?php foreach ($categorias as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $categoria_filtro === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-filter"></i> Filtrar
                </button>
                <?php if ($categoria_filtro || $busca): ?>
                    <a href="manuais.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-times"></i> Limpar
                    </a>
                <?php endif; ?>
            </form>
        </div>
        
        <?php if (empty($manuais)): ?>
            <div class="empty-state">
                <i class="fas fa-book-open"></i>
                <p>Nenhum manual cadastrado ainda</p>
                <button class="btn btn-primary" onclick="openCreateModal()">
                    <i class="fas fa-plus"></i> Criar primeiro manual
                </button>
            </div>
        <?php else: ?>
            <div class="manuais-grid">
                <?php foreach ($manuais as $m): ?>
                <div class="manual-card <?= $m['destaque'] ? 'destaque' : '' ?>" onclick="viewManual(<?= (int)$m['id'] ?>)">
                    <div class="manual-header">
                        <div class="manual-categoria" style="background: <?= $categorias_cores[$m['categoria']] ?? '#6b7280' ?>20; color: <?= $categorias_cores[$m['categoria']] ?? '#6b7280' ?>">
                            <i class="fas <?= $categorias_icons[$m['categoria']] ?? 'fa-folder' ?>"></i>
                            <?= $categorias[$m['categoria']] ?? ucfirst($m['categoria']) ?>
                        </div>
                        <div class="manual-titulo">
                            <?= e($m['titulo']) ?>
                        </div>
                        <div class="manual-meta">
                            <span class="manual-data"><i class="fas fa-calendar"></i> <?= date('d/m/Y', strtotime($m['created_at'])) ?></span>
                           <span class="manual-visualizacoes"><i class="fas fa-eye"></i> <?= number_format((int)$m['visualizacoes'], 0, ',', '.') ?> views</span>
                        </div>
                    </div>
                    <div class="manual-body">
                        <div class="manual-conteudo">
                            <?= nl2br(e(mb_substr(strip_tags($m['conteudo']), 0, 150))) ?>...
                        </div>
                        <?php if (!empty($m['tags'])): ?>
                            <div class="manual-tags">
                                <?php foreach (formatarTags($m['tags']) as $tag): ?>
                                    <span class="tag">#<?= e($tag) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="manual-footer" onclick="event.stopPropagation()">
                        <a href="?edit=<?= (int)$m['id'] ?>" class="btn btn-warning btn-sm">
                            <i class="fas fa-edit"></i> Editar
                        </a>
                        <form method="POST" onsubmit="return confirm('Excluir este manual?')" style="display:inline">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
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
    
    <!-- Modal Criar Manual -->
    <div class="modal" id="createModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h3><i class="fas fa-plus"></i> Novo Manual / Tutorial</h3>
                <button class="modal-close" onclick="closeCreateModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Título *</label>
                            <input type="text" name="titulo" required placeholder="Ex: Como instalar Certificado Digital A1">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-folder"></i> Categoria *</label>
                            <select name="categoria" required>
                                <option value="">Selecione...</option>
                                <?php foreach ($categorias as $key => $label): ?>
                                    <option value="<?= e($key) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-align-left"></i> Conteúdo *</label>
                        <textarea name="conteudo" rows="12" required placeholder="Escreva o tutorial passo a passo...&#10;&#10;Use HTML para formatação:&#10;- Listas com &lt;ul&gt;&lt;li&gt;&#10;- Títulos com &lt;h2&gt;&#10;- Códigos com &lt;pre&gt;&lt;code&gt;"></textarea>
                        <small style="color: #6b7280;">Você pode usar HTML básico para formatar (títulos, listas, negrito, etc.)</small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fab fa-youtube"></i> URL do Vídeo (opcional)</label>
                            <input type="url" name="url_video" placeholder="https://www.youtube.com/watch?v=... ou https://youtu.be/...">
                            <small>Cole o link do YouTube. Será incorporado automaticamente.</small>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-paperclip"></i> Anexo (PDF, DOC, etc.)</label>
                            <input type="file" name="anexo" accept=".pdf,.doc,.docx,.xls,.xlsx,.zip">
                            <small>Arquivos complementares (modelos, planilhas, etc.)</small>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-tags"></i> Tags</label>
                            <input type="text" name="tags" placeholder="certificado, instalação, a1, token">
                            <small>Separe por vírgulas. Ex: certificado, instalação, tutorial</small>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-star"></i> Destaque</label>
                            <label style="display: flex; align-items: center; gap: 10px; margin-top: 10px;">
                                <input type="checkbox" name="destaque" value="1">
                                <span>Marcar como destaque (aparecerá no topo e com borda especial)</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Publicar Manual</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Modal Editar Manual -->
    <?php if ($edit_manual): ?>
    <div class="modal active" id="editModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h3><i class="fas fa-edit"></i> Editar Manual</h3>
                <a href="manuais.php" class="modal-close">&times;</a>
            </div>
            <div class="modal-body">
                <form method="POST">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" value="<?= (int)$edit_manual['id'] ?>">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Título *</label>
                            <input type="text" name="titulo" value="<?= e($edit_manual['titulo']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-folder"></i> Categoria *</label>
                            <select name="categoria" required>
                                <?php foreach ($categorias as $key => $label): ?>
                                    <option value="<?= e($key) ?>" <?= $edit_manual['categoria'] === $key ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-align-left"></i> Conteúdo *</label>
                        <textarea name="conteudo" rows="12" required><?= e($edit_manual['conteudo']) ?></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fab fa-youtube"></i> URL do Vídeo</label>
                            <input type="url" name="url_video" value="<?= e($edit_manual['url_video']) ?>">
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-tags"></i> Tags</label>
                            <input type="text" name="tags" value="<?= e($edit_manual['tags']) ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-star"></i> Destaque</label>
                        <label style="display: flex; align-items: center; gap: 10px; margin-top: 10px;">
                            <input type="checkbox" name="destaque" value="1" <?= $edit_manual['destaque'] ? 'checked' : '' ?>>
                            <span>Marcar como destaque</span>
                        </label>
                    </div>
                    
                    <div class="form-actions">
                        <a href="manuais.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-primary">Atualizar Manual</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Modal Visualizar Manual -->
    <?php if ($view_manual): ?>
    <div class="modal active" id="viewModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h3>
                    <i class="fas <?= $categorias_icons[$view_manual['categoria']] ?? 'fa-book' ?>"></i>
                    <?= e($view_manual['titulo']) ?>
                </h3>
                <a href="manuais.php" class="modal-close">&times;</a>
            </div>
            <div class="modal-body">
                <div class="view-manual">
                    <!-- Categoria -->
                    <div style="margin-bottom: 20px;">
                        <span class="manual-categoria" style="background: <?= $categorias_cores[$view_manual['categoria']] ?? '#6b7280' ?>20; color: <?= $categorias_cores[$view_manual['categoria']] ?? '#6b7280' ?>; padding: 6px 14px;">
                            <i class="fas <?= $categorias_icons[$view_manual['categoria']] ?? 'fa-folder' ?>"></i>
                            <?= $categorias[$view_manual['categoria']] ?? ucfirst($view_manual['categoria']) ?>
                        </span>
                    </div>
                    
                    <!-- Conteúdo -->
                    <?= $view_manual['conteudo'] ?>
                    
                    <!-- Vídeo do YouTube -->
                    <?php if ($view_manual['url_video']): ?>
                        <?php
                        $video_id = '';
                        if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $view_manual['url_video'], $matches)) {
                            $video_id = $matches[1];
                        }
                        if ($video_id): ?>
                        <div class="video-container">
                            <iframe src="https://www.youtube.com/embed/<?= $video_id ?>" frameborder="0" allowfullscreen></iframe>
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <!-- Tags -->
                    <?php if (!empty($view_manual['tags'])): ?>
                        <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #e5e7eb;">
                            <strong style="color: #374151;">Tags:</strong>
                            <div class="manual-tags" style="margin-top: 10px;">
                                <?php foreach (formatarTags($view_manual['tags']) as $tag): ?>
                                    <span class="tag">#<?= e($tag) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Anexo -->
                    <?php if ($view_manual['url_anexo'] && file_exists(__DIR__ . '/' . $view_manual['url_anexo'])): ?>
                        <div style="margin-top: 20px;">
                            <a href="<?= e($view_manual['url_anexo']) ?>" class="anexo-btn" download>
                                <i class="fas fa-download"></i>
                                Baixar Anexo
                            </a>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Informações adicionais -->
                    <div style="margin-top: 30px; padding: 15px; background: #f9fafb; border-radius: 12px; font-size: 0.8rem; color: #6b7280;">
                        <div><i class="fas fa-user"></i> Criado por: <?= e($view_manual['autor_nome'] ?? 'Usuário') ?></div>
                        <div><i class="fas fa-calendar"></i> Publicado em: <?= date('d/m/Y H:i', strtotime($view_manual['created_at'])) ?></div>
                        <div><i class="fas fa-eye"></i> Visualizações: <?= number_format($view_manual['visualizacoes']) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Garantir que o modal de visualização abra corretamente
        document.getElementById('viewModal').classList.add('active');
    </script>
    <?php endif; ?>
    
    <script>
    function openCreateModal() { 
        document.getElementById('createModal').classList.add('active'); 
    }
    
    function closeCreateModal() { 
        document.getElementById('createModal').classList.remove('active'); 
    }
    
    function viewManual(id) {
        window.location.href = 'manuais.php?view=' + id;
    }
    
    // Fechar modal ao clicar fora
    document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.classList.remove('active');
                // Se for o modal de visualização, redirecionar para a lista
                if (this.id === 'viewModal') {
                    window.location.href = 'manuais.php';
                }
            }
        });
    });
    </script>
</body>
</html>