<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/database.php';
require_once 'config/auth.php'; // ← ADICIONADO

$db = Database::getConnection();
$escritorio_id = getEscritorioId(); // ← FUNÇÃO DO AUTH.PHP

if (!$escritorio_id) {
    die("Erro: Escritório não identificado");
}

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] == 'add') {
            // ✅ CORRIGIDO: Inserir com escritorio_id
            $query = "INSERT INTO avisos (titulo, conteudo, prioridade, usuario_id, escritorio_id) 
                      VALUES (:titulo, :conteudo, :prioridade, :usuario_id, :escritorio_id)";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':titulo' => $_POST['titulo'],
                ':conteudo' => $_POST['conteudo'],
                ':prioridade' => $_POST['prioridade'],
                ':usuario_id' => $_SESSION['usuario_id'],
                ':escritorio_id' => $escritorio_id
            ]);
            
            if ($result) {
                $id = $db->lastInsertId();
                if (function_exists('registrarLog')) {
                    registrarLog($db, $_SESSION['usuario_id'], 'adicionar_aviso', 'avisos', $id);
                }
                
                // ✅ CORRIGIDO: Notificar SOMENTE usuários do mesmo escritório
                $query = "SELECT id FROM usuarios WHERE ativo = 1 AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':escritorio_id' => $escritorio_id]);
                $usuarios = $stmt->fetchAll();
                
                foreach ($usuarios as $usuario) {
                    if (function_exists('criarNotificacao')) {
                        criarNotificacao($db, $usuario['id'], 'Novo aviso no mural', 
                                       "Novo aviso: {$_POST['titulo']}", 'info', 'mural.php');
                    }
                }
                
                $success = "Aviso publicado com sucesso!";
            } else {
                $error = "Erro ao publicar aviso";
            }
        } elseif ($_POST['action'] == 'edit') {
            // ✅ CORRIGIDO: Verificar se o aviso pertence ao escritório
            $query = "UPDATE avisos SET 
                      titulo = :titulo,
                      conteudo = :conteudo,
                      prioridade = :prioridade
                      WHERE id = :id AND escritorio_id = :escritorio_id";
            
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':titulo' => $_POST['titulo'],
                ':conteudo' => $_POST['conteudo'],
                ':prioridade' => $_POST['prioridade'],
                ':escritorio_id' => $escritorio_id
            ]);
            
            if ($result) {
                if (function_exists('registrarLog')) {
                    registrarLog($db, $_SESSION['usuario_id'], 'editar_aviso', 'avisos', $_POST['id']);
                }
                $success = "Aviso atualizado com sucesso!";
            } else {
                $error = "Erro ao atualizar aviso";
            }
        } elseif ($_POST['action'] == 'delete') {
            // ✅ CORRIGIDO: Verificar se o aviso pertence ao escritório
            $query = "DELETE FROM avisos WHERE id = :id AND escritorio_id = :escritorio_id";
            $stmt = $db->prepare($query);
            $result = $stmt->execute([
                ':id' => $_POST['id'],
                ':escritorio_id' => $escritorio_id
            ]);
            
            if ($result) {
                if (function_exists('registrarLog')) {
                    registrarLog($db, $_SESSION['usuario_id'], 'excluir_aviso', 'avisos', $_POST['id']);
                }
                $success = "Aviso excluído com sucesso!";
            } else {
                $error = "Erro ao excluir aviso";
            }
        }
    }
}

// ✅ CORRIGIDO: Buscar avisos APENAS do escritório
$query = "SELECT a.*, u.nome as usuario_nome, u.avatar 
          FROM avisos a
          LEFT JOIN usuarios u ON a.usuario_id = u.id
          WHERE a.escritorio_id = :escritorio_id
          ORDER BY CASE a.prioridade WHEN 'alta' THEN 1 WHEN 'media' THEN 2 WHEN 'baixa' THEN 3 END, a.created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute([':escritorio_id' => $escritorio_id]);
$avisos = $stmt->fetchAll();

// Buscar categorias/prioridades para filtro
$prioridades = ['baixa', 'media', 'alta'];

// Estatísticas
$stats = [
    'total' => count($avisos),
    'alta' => 0,
    'media' => 0,
    'baixa' => 0,
    'hoje' => 0,
    'semana' => 0
];

foreach ($avisos as $aviso) {
    if ($aviso['prioridade'] == 'alta') $stats['alta']++;
    if ($aviso['prioridade'] == 'media') $stats['media']++;
    if ($aviso['prioridade'] == 'baixa') $stats['baixa']++;
    
    $data_aviso = date('Y-m-d', strtotime($aviso['created_at']));
    if ($data_aviso == date('Y-m-d')) $stats['hoje']++;
    if ($data_aviso >= date('Y-m-d', strtotime('-7 days'))) $stats['semana']++;
}

// Função para escaping
function e($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

// Verificar se usuário pode editar/excluir (admin do escritório)
$pode_editar = in_array($_SESSION['nivel_acesso'] ?? '', ['admin', 'superadmin']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mural de Avisos - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f8fafc;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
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
            padding: 15px 30px;
            background: white;
            border-bottom: 1px solid #e5e7eb;
            position: sticky;
            top: 0;
            z-index: 100;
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
            padding: 25px 30px 0 30px;
        }
        
        .page-title {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
            margin-bottom: 8px;
        }
        
        .page-subtitle {
            color: #6b7280;
            font-size: 14px;
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 20px;
            padding: 25px 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: transform 0.2s;
            text-align: center;
        }
        
        .stat-card:hover {
            transform: translateY(-3px);
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 15px;
        }
        
        .stat-icon.total { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.alta { background: #fee2e2; color: #dc2626; }
        .stat-icon.media { background: #fef3c7; color: #d97706; }
        .stat-icon.hoje { background: #d1fae5; color: #059669; }
        
        .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #1f2937;
        }
        
        .stat-label {
            font-size: 14px;
            color: #6b7280;
            margin-top: 5px;
        }
        
        /* Filters */
        .filters-bar {
            background: white;
            margin: 0 30px 25px 30px;
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        
        .filters-grid {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
        }
        
        .filter-group {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }
        
        .filter-group label {
            font-size: 14px;
            font-weight: 500;
            color: #4b5563;
        }
        
        .filter-group select, .filter-group input {
            padding: 8px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            font-size: 14px;
        }
        
        .btn-filter {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 10px;
            cursor: pointer;
        }
        
        /* Action Buttons */
        .action-buttons {
            padding: 0 30px 20px 30px;
            display: flex;
            justify-content: flex-end;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(102,126,234,0.4);
        }
        
        /* Mural */
        .mural-container {
            padding: 0 30px 30px 30px;
        }
        
        .aviso-card {
            background: white;
            border-radius: 20px;
            margin-bottom: 20px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            transition: all 0.3s;
            border-left: 4px solid;
        }
        
        .aviso-card.alta { border-left-color: #dc2626; }
        .aviso-card.media { border-left-color: #f59e0b; }
        .aviso-card.baixa { border-left-color: #10b981; }
        
        .aviso-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .aviso-content {
            padding: 20px;
        }
        
        .aviso-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .aviso-title {
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
        }
        
        .prioridade-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .prioridade-alta { background: #fee2e2; color: #dc2626; }
        .prioridade-media { background: #fef3c7; color: #d97706; }
        .prioridade-baixa { background: #d1fae5; color: #059669; }
        
        .aviso-meta {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
            font-size: 13px;
            color: #6b7280;
            flex-wrap: wrap;
        }
        
        .aviso-conteudo {
            color: #4b5563;
            line-height: 1.6;
            margin-bottom: 15px;
            white-space: pre-wrap;
        }
        
        .aviso-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            padding-top: 15px;
            border-top: 1px solid #f3f4f6;
        }
        
        .btn-group {
            display: flex;
            gap: 8px;
        }
        
        .btn-sm {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }
        
        .btn-warning { background: #f59e0b; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-secondary { background: #6b7280; color: white; }
        
        .btn-sm:hover { transform: translateY(-1px); }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 16px;
        }
        
        .empty-state i {
            font-size: 64px;
            color: #cbd5e0;
            margin-bottom: 20px;
        }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 25px;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 20px 20px 0 0;
        }
        
        .modal-header h3 {
            margin: 0;
        }
        
        .close-modal {
            font-size: 28px;
            cursor: pointer;
            color: white;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #374151;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            border-radius: 10px;
            font-size: 14px;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        /* Toast */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 12px 20px;
            border-radius: 10px;
            color: white;
            z-index: 2000;
            animation: slideInRight 0.3s ease;
        }
        
        .toast.success { background: #10b981; }
        .toast.error { background: #ef4444; }
        
        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .filters-grid {
                flex-direction: column;
                align-items: stretch;
            }
            .filter-group {
                justify-content: space-between;
            }
            .page-header, .stats-grid, .filters-bar, .action-buttons, .mural-container {
                padding-left: 15px;
                padding-right: 15px;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <div class="main-content">
        <div class="top-bar">
            <div class="toggle-sidebar" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </div>
            <div class="user-menu">
                <span><?php echo e($_SESSION['usuario_nome']); ?></span>
                <div class="user-avatar">
                    <i class="fas fa-user"></i>
                </div>
            </div>
        </div>
        
        <div class="page-header">
            <h1 class="page-title">
                <i class="fas fa-chalkboard" style="color: #667eea;"></i> 
                Mural de Avisos
            </h1>
            <p class="page-subtitle">Comunicados importantes do escritório</p>
        </div>
        
        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total"><i class="fas fa-newspaper"></i></div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total de Avisos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon alta"><i class="fas fa-exclamation-circle"></i></div>
                <div class="stat-value"><?php echo $stats['alta']; ?></div>
                <div class="stat-label">Prioridade Alta</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon media"><i class="fas fa-chart-line"></i></div>
                <div class="stat-value"><?php echo $stats['media']; ?></div>
                <div class="stat-label">Prioridade Média</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon hoje"><i class="fas fa-calendar-day"></i></div>
                <div class="stat-value"><?php echo $stats['hoje']; ?></div>
                <div class="stat-label">Publicados Hoje</div>
            </div>
        </div>
        
        <!-- Filters -->
        <div class="filters-bar">
            <div class="filters-grid">
                <div class="filter-group">
                    <label><i class="fas fa-filter"></i> Prioridade:</label>
                    <select id="prioridadeFilter">
                        <option value="">Todas</option>
                        <option value="alta">Alta</option>
                        <option value="media">Média</option>
                        <option value="baixa">Baixa</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label><i class="fas fa-search"></i> Buscar:</label>
                    <input type="text" id="searchInput" placeholder="Título ou conteúdo...">
                </div>
                <button class="btn-filter" onclick="filtrarAvisos()">
                    <i class="fas fa-search"></i> Filtrar
                </button>
                <button class="btn-filter" onclick="limparFiltros()" style="background: #6b7280;">
                    <i class="fas fa-undo"></i> Limpar
                </button>
            </div>
        </div>
        
        <!-- Action Buttons -->
        <?php if ($pode_editar): ?>
        <div class="action-buttons">
            <button class="btn-primary" onclick="openAvisoModal()">
                <i class="fas fa-plus"></i> Novo Aviso
            </button>
        </div>
        <?php endif; ?>
        
        <!-- Mural -->
        <div class="mural-container" id="muralContainer">
            <?php if (empty($avisos)): ?>
                <div class="empty-state">
                    <i class="fas fa-chalkboard"></i>
                    <h3>Nenhum aviso publicado</h3>
                    <p>Não há avisos no momento. Volte em breve!</p>
                    <?php if ($pode_editar): ?>
                        <button class="btn-primary" onclick="openAvisoModal()" style="margin-top: 15px;">
                            <i class="fas fa-plus"></i> Publicar primeiro aviso
                        </button>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php foreach ($avisos as $aviso): ?>
                    <div class="aviso-card <?php echo e($aviso['prioridade']); ?>" 
                         data-prioridade="<?php echo e($aviso['prioridade']); ?>"
                         data-titulo="<?php echo e(strtolower($aviso['titulo'])); ?>"
                         data-conteudo="<?php echo e(strtolower(strip_tags($aviso['conteudo']))); ?>">
                        <div class="aviso-content">
                            <div class="aviso-header">
                                <div class="aviso-title">
                                    <?php echo e($aviso['titulo']); ?>
                                </div>
                                <div class="prioridade-badge prioridade-<?php echo e($aviso['prioridade']); ?>">
                                    <i class="fas fa-<?php 
                                        echo $aviso['prioridade'] == 'alta' ? 'exclamation-circle' : 
                                            ($aviso['prioridade'] == 'media' ? 'chart-line' : 'info-circle'); 
                                    ?>"></i>
                                    <?php echo ucfirst(e($aviso['prioridade'])); ?>
                                </div>
                            </div>
                            
                            <div class="aviso-meta">
                                <span><i class="fas fa-user"></i> <?php echo e($aviso['usuario_nome']); ?></span>
                                <span><i class="fas fa-calendar"></i> <?php echo date('d/m/Y \à\s H:i', strtotime($aviso['created_at'])); ?></span>
                            </div>
                            
                            <div class="aviso-conteudo">
                                <?php echo nl2br(e($aviso['conteudo'])); ?>
                            </div>
                            
                            <?php if ($pode_editar): ?>
                            <div class="aviso-footer">
                                <div></div>
                                <div class="btn-group">
                                    <button class="btn-sm btn-warning" onclick="editAviso(<?php echo htmlspecialchars(json_encode($aviso)); ?>)">
                                        <i class="fas fa-edit"></i> Editar
                                    </button>
                                    <button class="btn-sm btn-danger" onclick="deleteAviso(<?php echo $aviso['id']; ?>, '<?php echo e(addslashes($aviso['titulo'])); ?>')">
                                        <i class="fas fa-trash"></i> Excluir
                                    </button>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Modal -->
    <div id="avisoModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Novo Aviso</h3>
                <span class="close-modal" onclick="closeModal()">&times;</span>
            </div>
            <form id="avisoForm" method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" id="action" value="add">
                    <input type="hidden" name="id" id="aviso_id">
                    
                    <div class="form-group">
                        <label>Título *</label>
                        <input type="text" name="titulo" id="titulo" required placeholder="Ex: Reunião do escritório">
                    </div>
                    
                    <div class="form-group">
                        <label>Prioridade *</label>
                        <select name="prioridade" id="prioridade" required>
                            <option value="baixa">Baixa - Informativo</option>
                            <option value="media">Média - Importante</option>
                            <option value="alta">Alta - Urgente</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Conteúdo *</label>
                        <textarea name="conteudo" id="conteudo" rows="6" required placeholder="Digite o conteúdo do aviso..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-sm" onclick="closeModal()" style="background: #e5e7eb;">Cancelar</button>
                    <button type="submit" class="btn-sm" style="background: #10b981; color: white;">Publicar</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Delete Form -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="delete_id">
    </form>
    
    <script>
        function toggleSidebar() {
            return;
        }
        
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
                sidebar.classList.add('collapsed');
            }
        });
        
        function closeModal() {
            document.getElementById('avisoModal').style.display = 'none';
        }
        
        function openAvisoModal() {
            document.getElementById('action').value = 'add';
            document.getElementById('modalTitle').innerText = 'Novo Aviso';
            document.getElementById('avisoForm').reset();
            document.getElementById('aviso_id').value = '';
            document.getElementById('avisoModal').style.display = 'flex';
        }
        
        function editAviso(aviso) {
            document.getElementById('action').value = 'edit';
            document.getElementById('modalTitle').innerText = 'Editar Aviso';
            document.getElementById('aviso_id').value = aviso.id;
            document.getElementById('titulo').value = aviso.titulo;
            document.getElementById('prioridade').value = aviso.prioridade;
            document.getElementById('conteudo').value = aviso.conteudo;
            document.getElementById('avisoModal').style.display = 'flex';
        }
        
        function deleteAviso(id, titulo) {
            if (confirm(`Tem certeza que deseja excluir o aviso "${titulo}"?`)) {
                document.getElementById('delete_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        function filtrarAvisos() {
            const prioridade = document.getElementById('prioridadeFilter').value;
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            
            document.querySelectorAll('.aviso-card').forEach(card => {
                const cardPrioridade = card.dataset.prioridade;
                const cardTitulo = card.dataset.titulo || '';
                const cardConteudo = card.dataset.conteudo || '';
                
                const matchPrioridade = !prioridade || cardPrioridade === prioridade;
                const matchSearch = !searchTerm || cardTitulo.includes(searchTerm) || cardConteudo.includes(searchTerm);
                
                card.style.display = (matchPrioridade && matchSearch) ? 'block' : 'none';
            });
        }
        
        function limparFiltros() {
            document.getElementById('prioridadeFilter').value = '';
            document.getElementById('searchInput').value = '';
            filtrarAvisos();
        }
        
        document.getElementById('prioridadeFilter')?.addEventListener('change', filtrarAvisos);
        document.getElementById('searchInput')?.addEventListener('keyup', filtrarAvisos);
        
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        };
    </script>
</body>
</html>