<?php
// Iniciar sessão se não estiver ativa
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Incluir auth.php para ter acesso às funções de autenticação
require_once __DIR__ . '/config/auth.php';

// ============================================================
// CORREÇÃO: DETECTAR NÍVEL DE PROFUNDIDADE CORRETAMENTE
// ============================================================
$script_path = $_SERVER['SCRIPT_NAME'];
$base_path = '';

// Verifica se está em subpastas conhecidas
if (strpos($script_path, '/gerador-contratos/') !== false) {
    $base_path = '../';
} elseif (strpos($script_path, '/escritorio/') !== false) {
    $base_path = '../';
} elseif (strpos($script_path, '/admin/') !== false) {
    $base_path = '../';
} elseif (strpos($script_path, '/api/') !== false) {
    $base_path = '../';
} else {
    $base_path = '';
}

// Verificar se está em subpasta admin para ajustar caminhos relativos
$is_admin_page = (strpos($_SERVER['SCRIPT_NAME'], '/admin/') !== false);
$dashboard_link = $is_admin_page ? '../dashboard.php' : $base_path . 'dashboard.php';

// Usar a função isSuperAdmin() que já existe no auth.php
$isSuperAdmin = isSuperAdmin();

// ---------- DADOS DO USUÁRIO PARA O PERFIL ----------
$nomeUsuario = $_SESSION['usuario_nome'] ?? 'Usuário';
$emailUsuario = $_SESSION['usuario_email'] ?? '';
$avatar = $_SESSION['usuario_avatar'] ?? null;

// Monta caminho do avatar
$avatarPath = '';
if ($avatar) {
    if (strpos($avatar, 'uploads/avatars/') === 0) {
        $avatarPath = $avatar;
    } else {
        $avatarPath = 'uploads/avatars/' . $avatar;
    }
}

// Gera iniciais para o fallback (ex: "João Silva" → "JS")
$partes = explode(' ', trim($nomeUsuario));
$iniciais = '';
if (count($partes) >= 2) {
    $iniciais = strtoupper(substr($partes[0], 0, 1) . substr($partes[1], 0, 1));
} else {
    $iniciais = strtoupper(substr($nomeUsuario, 0, 2));
}
?>

<style>
.modal-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.6);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;
}

.modal-box {
    background: #1e293b;
    padding: 25px;
    border-radius: 16px;
    width: 320px;
    text-align: center;
    color: #fff;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    animation: fadeIn 0.2s ease;
}

.modal-box h3 {
    margin-bottom: 10px;
}

.modal-box p {
    font-size: 0.9rem;
    opacity: 0.8;
}

.modal-actions {
    margin-top: 20px;
    display: flex;
    gap: 10px;
    justify-content: center;
}

.btn-cancel {
    background: #334155;
    border: none;
    padding: 10px 15px;
    border-radius: 10px;
    color: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-confirm {
    background: #ef4444;
    border: none;
    padding: 10px 15px;
    border-radius: 10px;
    color: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
}

.btn-confirm:hover {
    background: #dc2626;
    transform: scale(1.02);
}

.btn-cancel:hover {
    background: #475569;
    transform: scale(1.02);
}

@keyframes fadeIn {
    from {opacity:0; transform: scale(0.9);}
    to {opacity:1; transform: scale(1);}
}

/* Estilo para o logotipo no sidebar - Versão Corrigida */
.sidebar-header {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 25px 20px 20px;
}

/* ===== ESTILO DO LOGOTIPO REDONDO GRANDE ===== */
.sidebar-header {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 30px 20px 25px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.sidebar-logo {
    display: flex;
    justify-content: center;
    align-items: center;
    width: 100%;
}

.logo-img {
    display: block;
    width: 140px;
    height: 140px;
    border-radius: 50%;
    object-fit: cover;
    object-position: center;
    transition: all 0.3s ease;
    box-shadow: 0 6px 15px rgba(0, 0, 0, 0.25);
    border: 3px solid rgba(255, 255, 255, 0.2);
}

/* Tablet - sidebar recolhido */
@media (max-width: 1024px) {
    .sidebar .logo-img {
        width: 60px;
        height: 60px;
        border-width: 2px;
    }
}

/* Mobile - sidebar expandido */
@media (max-width: 768px) {
    .sidebar.open .logo-img {
        width: 100px;
        height: 100px;
        border-width: 2px;
    }
}

/* Efeito hover para dar destaque */
.logo-img:hover {
    transform: scale(1.05);
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.35);
    border-color: rgba(241, 196, 15, 0.6);
}

</style>

<aside class="sidebar" id="sidebar" role="navigation" aria-label="Menu principal">
    
<!-- Cabeçalho do Sidebar com Logo -->
<header class="sidebar-header">
    <div class="sidebar-logo">
        <img src="<?= $base_path ?>assets/logotipo.png" 
     alt="Sistema do Advogado" 
     class="logo-img">
        </a>
    </div>
    
    <?php if ($isSuperAdmin): ?>
        <span class="badge-superadmin" aria-label="Conta Super Admin">
            <i class="fas fa-crown" aria-hidden="true"></i> Super Admin
        </span>
    <?php endif; ?>
</header>
    
    <!-- Menu de Navegação -->
    <nav class="sidebar-menu" role="menubar">
        
        <!-- Menu Principal (visível para todos) -->
        <a href="<?= $dashboard_link ?>" class="menu-item" role="menuitem" aria-label="Dashboard">
            <i class="fas fa-tachometer-alt" aria-hidden="true"></i>
            <span>Dashboard</span>
        </a>
        
        <!-- Clientes -->
        <a href="<?= $base_path ?>clientes.php" class="menu-item" role="menuitem" aria-label="Gerenciar Clientes">
            <i class="fas fa-users" aria-hidden="true"></i>
            <span>Clientes</span>
        </a>

        <!-- Profissionais -->
        <a href="<?= $base_path ?>profissionais.php" class="menu-item" role="menuitem" aria-label="Gerenciar Profissionais">
            <i class="fas fa-user-tie" aria-hidden="true"></i>
            <span>Profissionais</span>
        </a>

        <!-- Fornecedores -->
        <a href="<?= $base_path ?>fornecedores.php" class="menu-item" role="menuitem" aria-label="Gerenciar Fornecedores">
            <i class="fas fa-truck" aria-hidden="true"></i>
            <span>Fornecedores</span>
        </a>
        
        <a href="<?= $base_path ?>processos.php" class="menu-item" role="menuitem" aria-label="Gerenciar Processos">
            <i class="fas fa-gavel" aria-hidden="true"></i>
            <span>Processos</span>
        </a>
        
        <a href="<?= $base_path ?>kanban.php" class="menu-item" role="menuitem" aria-label="Pipeline Kanban">
            <i class="fas fa-columns" aria-hidden="true"></i>
            <span>Pipeline</span>
        </a>
        
        <a href="<?= $base_path ?>agenda.php" class="menu-item" role="menuitem" aria-label="Agenda e Compromissos">
            <i class="fas fa-calendar-alt" aria-hidden="true"></i>
            <span>Agenda</span>
        </a>
        
        <a href="<?= $base_path ?>audiencias.php" class="menu-item" role="menuitem" aria-label="Audiências">
            <i class="fas fa-balance-scale" aria-hidden="true"></i>
            <span>Audiências</span>
        </a>
        
        <a href="<?= $base_path ?>financeiro.php" class="menu-item" role="menuitem" aria-label="Controle Financeiro">
            <i class="fas fa-chart-line" aria-hidden="true"></i>
            <span>Financeiro</span>
        </a>
        
        <a href="<?= $base_path ?>caixas.php" class="menu-item" role="menuitem" aria-label="Gestão de Caixas">
            <i class="fas fa-cash-register" aria-hidden="true"></i>
            <span>Caixas</span>
        </a>
        
        <a href="<?= $base_path ?>contratos.php" class="menu-item" role="menuitem" aria-label="Contratos">
            <i class="fas fa-file-signature" aria-hidden="true"></i>
            <span>Contratos</span>
        </a>
        
        <a href="<?= $base_path ?>peticoes.php" class="menu-item" role="menuitem" aria-label="Modelos de Petição">
            <i class="fas fa-file-alt" aria-hidden="true"></i>
            <span>Modelos de Petição</span>
        </a>

        <!-- Recibos -->
        <a href="<?= $base_path ?>recibos.php" class="menu-item" role="menuitem" aria-label="Recibos">
            <i class="fas fa-receipt" aria-hidden="true"></i>
            <span>Recibos</span>
        </a>

        <!-- Promissórias -->
        <a href="<?= $base_path ?>promissorias.php" class="menu-item" role="menuitem" aria-label="Promissorias">
            <i class="fas fa-receipt" aria-hidden="true"></i>
            <span>Promissórias</span>
        </a>

        <!-- ========== RELATÓRIOS ========== -->
        <div class="menu-item has-submenu" id="menu-relatorios" onclick="toggleSubmenu()" style="cursor: pointer; display: flex; align-items: center; gap: 12px; padding: 12px 15px; border-radius: 12px; color: #cbd5e1; font-size: 0.9rem; font-weight: 500;">
            <i class="fas fa-file-invoice-dollar" style="width: 22px; font-size: 1.1rem; text-align: center;"></i>
            <span>Relatórios</span>
            <i id="submenu-arrow" class="fas fa-chevron-down" style="margin-left: auto; font-size: 0.7rem; transition: transform 0.3s ease;"></i>
        </div>
        <div id="submenu-relatorios" style="display: none; padding-left: 25px; margin-bottom: 5px;">
            <a href="<?= $base_path ?>relatorios.php" class="submenu-item" style="display: flex; align-items: center; gap: 10px; padding: 10px 15px; border-radius: 8px; color: #cbd5e1; text-decoration: none; font-size: 0.85rem;">
                <i class="fas fa-chart-bar" style="width: 18px; text-align: center;"></i>
                <span>Relatórios Gerais</span>
            </a>
            <a href="<?= $base_path ?>relatorios.php?tipo=processos_cliente" class="submenu-item" style="display: flex; align-items: center; gap: 10px; padding: 10px 15px; border-radius: 8px; color: #cbd5e1; text-decoration: none; font-size: 0.85rem;">
                <i class="fas fa-user-check" style="width: 18px; text-align: center;"></i>
                <span>Processos por Cliente</span>
            </a>
        </div>
        
        <!-- Notificações com badge -->
        <a href="<?= $base_path ?>notificacoes.php" class="menu-item" id="notificacoes-menu" role="menuitem" aria-label="Notificações">
            <i class="fas fa-bell" aria-hidden="true"></i>
            <span>Notificações</span>
            <span class="notificacao-badge" id="notificacao-count" style="display: none;">0</span>
        </a>
        
        <a href="<?= $base_path ?>mural.php" class="menu-item" role="menuitem" aria-label="Mural de Avisos">
            <i class="fas fa-chalkboard" aria-hidden="true"></i>
            <span>Mural</span>
        </a>

        <a href="<?= $base_path ?>manuais.php" class="menu-item" role="menuitem" aria-label="Manuais">
            <i class="fas fa-book-open" aria-hidden="true"></i>
            <span>Manuais</span>
        </a>

        <a href="<?= $base_path ?>ir_peticao.php" class="menu-item" role="menuitem" aria-label="Peticionamento Digital">
            <i class="fas fa-gavel" aria-hidden="true"></i>
            <span>Peticionar Digital</span>
        </a>

        <a href="https://vbcertificacao.gfsis.com.br/gestaofacil/publico/RealizarPedido?local=1000&indicacao=512271&idProduto=2" 
        target="_blank"
        class="menu-item" 
        role="menuitem" 
        aria-label="Renocação de Certificado Digital A1">
            <i class="fas fa-certificate" aria-hidden="true"></i>
            <span>Renovar Certificado</span>
        </a>
        
        <!-- Gestão de Usuários do Escritório -->
        <a href="<?= $base_path ?>usuarios.php" class="menu-item">
            <i class="fas fa-user-shield"></i>
            <span>Usuários do Escritório</span>
        </a>

        <!-- Permissões (apenas para admin do escritório) -->
        <?php if (isset($_SESSION['nivel_acesso']) && ($_SESSION['nivel_acesso'] === 'admin' || ($_SESSION['tipo'] ?? '') === 'admin')): ?>
            <a href="<?= $base_path ?>escritorio/permissoes.php" class="menu-item">
                <i class="fas fa-lock"></i>
                <span>Permissões</span>
            </a>
            
            <!-- Backup e Restaurar para Admin do Escritório -->
            <a href="<?= $base_path ?>escritorio/backup.php" class="menu-item">
                <i class="fas fa-database"></i>
                <span>Backup</span>
            </a>
            
            <a href="<?= $base_path ?>escritorio/restaurar.php" class="menu-item">
                <i class="fas fa-undo-alt"></i>
                <span>Restaurar Backup</span>
            </a>
        <?php endif; ?>
        
        <!-- Configurações da Conta -->
        <a href="<?= $base_path ?>configuracoes.php" class="menu-item" role="menuitem" aria-label="Configurações da Conta">
            <i class="fas fa-cog" aria-hidden="true"></i>
            <span>Configurações</span>
        </a>
        
        <!-- =============================================================== -->
        <!-- ÁREA ADMIN - Apenas para Super Admin                           -->
        <!-- =============================================================== -->
        <?php if ($isSuperAdmin): ?>
            <div class="menu-divider" role="separator" aria-hidden="true"></div>
            
            <div class="menu-section-title">
                <i class="fas fa-crown" aria-hidden="true"></i>
                <span>Administração SaaS</span>
            </div>
            
            <a href="<?= $base_path ?>admin/escritorios.php" class="menu-item menu-item-admin" role="menuitem" aria-label="Gerenciar Escritórios">
                <i class="fas fa-building" aria-hidden="true"></i>
                <span>Gerenciar Escritórios</span>
            </a>

            <a href="<?= $base_path ?>admin/plans.php" class="menu-item menu-item-admin" role="menuitem" aria-label="Gerenciar Planos">
                <i class="fas fa-crown" aria-hidden="true"></i>
                <span>Planos & Preços</span>
            </a>

            <a href="<?= $base_path ?>admin/limpar_dados.php" class="menu-item menu-item-admin">
                <i class="fas fa-eraser"></i> Limpar Dados por Escritório
            </a>
            
            <a href="<?= $base_path ?>admin/metrics.php" class="menu-item menu-item-admin" role="menuitem" aria-label="Métricas da Plataforma">
                <i class="fas fa-chart-pie" aria-hidden="true"></i>
                <span>Métricas</span>
            </a>
            
            <!-- ========================================================= -->
            <!-- NOVOS LINKS: BACKUP, RESTAURAR, PERMISSÕES               -->
            <!-- ========================================================= -->
            <div class="menu-section-title" style="margin-top: 10px;">
                <i class="fas fa-database" aria-hidden="true"></i>
                <span>Manutenção</span>
            </div>
            
            <a href="<?= $base_path ?>admin/backup.php" class="menu-item menu-item-admin" role="menuitem" aria-label="Fazer Backup">
                <i class="fas fa-database" aria-hidden="true"></i>
                <span>Backup</span>
            </a>
            
            <a href="<?= $base_path ?>admin/restaurar.php" class="menu-item menu-item-admin" role="menuitem" aria-label="Restaurar Backup">
                <i class="fas fa-undo-alt" aria-hidden="true"></i>
                <span>Restaurar Backup</span>
            </a>
            
            <a href="<?= $base_path ?>admin/permissoes.php" class="menu-item menu-item-admin" role="menuitem" aria-label="Gerenciar Permissões">
                <i class="fas fa-lock" aria-hidden="true"></i>
                <span>Permissões</span>
            </a>
        <?php endif; ?>
        
        <!-- Botão de Logout (ainda no menu) -->
        <a href="#" class="menu-item menu-item-logout" id="logout-btn" role="menuitem" aria-label="Sair do sistema">
            <i class="fas fa-sign-out-alt" aria-hidden="true"></i>
            <span>Sair</span>
        </a>
        
    </nav>

    <!-- =============================================================== -->
    <!-- PERFIL DO USUÁRIO (RODAPÉ DO SIDEBAR)                          -->
    <!-- =============================================================== -->
    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar-wrapper">
                <?php if ($avatarPath && file_exists(__DIR__ . '/' . $avatarPath)): ?>
                    <img src="<?= $base_path . $avatarPath ?>" alt="Avatar" class="user-avatar">
                <?php else: ?>
                    <div class="user-avatar-fallback"><?= $iniciais ?></div>
                <?php endif; ?>
            </div>
            <div class="user-info">
                <span class="user-name"><?= htmlspecialchars($nomeUsuario) ?></span>
                <span class="user-email"><?= htmlspecialchars($emailUsuario) ?></span>
            </div>
            <button class="user-menu-toggle" id="userMenuToggle" aria-label="Menu do usuário">
                <i class="fas fa-chevron-up"></i>
            </button>
        </div>
        <!-- Dropdown do perfil -->
        <div class="user-dropdown" id="userDropdown" style="display: none;">
            <a href="<?= $base_path ?>perfil.php" class="dropdown-item">
                <i class="fas fa-user-circle"></i> Meu Perfil
            </a>
            <a href="<?= $base_path ?>configuracoes.php" class="dropdown-item">
                <i class="fas fa-cog"></i> Configurações
            </a>
            <div class="dropdown-divider"></div>
            <a href="#" class="dropdown-item logout-item" id="sidebarLogoutBtn">
                <i class="fas fa-sign-out-alt"></i> Sair
            </a>
        </div>
    </div>


<script>
function toggleSubmenu() {
    const submenu = document.getElementById("submenu-relatorios");
    const arrow = document.getElementById("submenu-arrow");
    if (submenu.style.display === "none" || submenu.style.display === "") {
        submenu.style.display = "block";
        arrow.style.transform = "rotate(180deg)";
    } else {
        submenu.style.display = "none";
        arrow.style.transform = "rotate(0deg)";
    }
}
</script></aside>

<!-- Modal de Confirmação de Logout -->
<div id="logoutModal" class="modal-overlay">
    <div class="modal-box">
        <i class="fas fa-sign-out-alt" style="font-size: 48px; color: #ef4444; margin-bottom: 15px;"></i>
        <h3>Confirmar saída</h3>
        <p>Tem certeza que deseja sair do sistema?</p>
        
        <div class="modal-actions">
            <button class="btn-cancel" onclick="fecharModal()">
                <i class="fas fa-times"></i> Cancelar
            </button>
            <button class="btn-confirm" onclick="confirmarLogout()">
                <i class="fas fa-check"></i> Sair
            </button>
        </div>
    </div>
</div>

<script>
// Modal de Logout
document.getElementById('logout-btn')?.addEventListener('click', function(e) {
    e.preventDefault();
    document.getElementById('logoutModal').style.display = 'flex';
});

function fecharModal() {
    document.getElementById('logoutModal').style.display = 'none';
}

function confirmarLogout() {
    const btn = document.querySelector('.btn-confirm');
    if (btn) {
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saindo...';
        btn.disabled = true;
    }
    
    const url = new URL(window.location.href);
    let pathname = url.pathname;
    const systemSubfolders = ['/escritorio/', '/admin/', '/api/', '/config/'];
    
    for (const folder of systemSubfolders) {
        if (pathname.includes(folder)) {
            const index = pathname.indexOf(folder);
            pathname = pathname.substring(0, index + 1);
            break;
        }
    }
    
    const lastSlash = pathname.lastIndexOf('/');
    const basePath = pathname.substring(0, lastSlash + 1);
    url.pathname = basePath + 'logout.php';
    url.search = '';
    window.location.href = url.toString();
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('logoutModal');
        if (modal && modal.style.display === 'flex') fecharModal();
    }
});

document.getElementById('logoutModal')?.addEventListener('click', function(e) {
    if (e.target === this) fecharModal();
});

// Notificações
function carregarNotificacoes() {
    fetch('<?= $base_path ?>api/notificacoes.php?action=nao_lidas_count')
        .then(response => response.json())
        .then(data => {
            if (data.count && data.count > 0) {
                const badge = document.getElementById('notificacao-count');
                badge.textContent = data.count;
                badge.style.display = 'inline-flex';
            }
        })
        .catch(error => console.log('Erro ao carregar notificações:', error));
}
if (document.getElementById('notificacao-count')) carregarNotificacoes();
</script>

<style>
/* ======================================================================= */
/* ESTILOS DO SIDEBAR                                                     */
/* ======================================================================= */
:root {
    --sidebar-width: 280px;
    --sidebar-width-collapsed: 80px;
    --sidebar-bg: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
    --sidebar-hover: #334155;
    --sidebar-active: #667eea;
    --sidebar-text: #cbd5e1;
    --sidebar-text-hover: #ffffff;
    --transition-default: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: var(--sidebar-width);
    height: 100vh;
    background: var(--sidebar-bg);
    color: var(--sidebar-text);
    overflow-y: auto;
    overflow-x: hidden;
    z-index: 1000;
    transition: var(--transition-default);
    box-shadow: 4px 0 20px rgba(0, 0, 0, 0.1);
    display: flex;
    flex-direction: column;
}

.sidebar::-webkit-scrollbar {
    width: 5px;
}
.sidebar::-webkit-scrollbar-track {
    background: #1e293b;
}
.sidebar::-webkit-scrollbar-thumb {
    background: #475569;
    border-radius: 5px;
}
.sidebar::-webkit-scrollbar-thumb:hover {
    background: #667eea;
}

.sidebar-header {
    padding: 30px 20px 20px;
    text-align: center;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    margin-bottom: 20px;
}

.sidebar-logo {
    font-size: 1.8rem;
    font-weight: 700;
    margin-bottom: 5px;
}

.sidebar-logo a {
    text-decoration: none;
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.logo-text {
    font-size: 1.5rem;
}

.sidebar-subtitle {
    font-size: 0.7rem;
    opacity: 0.6;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.badge-superadmin {
    display: inline-block;
    margin-top: 10px;
    padding: 4px 12px;
    background: linear-gradient(135deg, #f59e0b, #ef4444);
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 600;
    color: white;
}

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 0 15px 20px;
    flex: 1;
}

.menu-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 15px;
    border-radius: 12px;
    color: var(--sidebar-text);
    text-decoration: none;
    transition: var(--transition-default);
    font-size: 0.9rem;
    font-weight: 500;
    position: relative;
}

.menu-item i {
    width: 22px;
    font-size: 1.1rem;
    text-align: center;
}

.menu-item:hover {
    background: var(--sidebar-hover);
    color: var(--sidebar-text-hover);
    transform: translateX(5px);
}

.menu-item.active {
    background: linear-gradient(135deg, #667eea20, #764ba220);
    color: #667eea;
    border-left: 3px solid #667eea;
}

.menu-item-admin {
    background: rgba(102, 126, 234, 0.1);
    border-left: 2px solid #667eea;
}
.menu-item-admin:hover {
    background: rgba(102, 126, 234, 0.2);
}

.menu-item-logout {
    margin-top: 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 0;
    padding-top: 20px;
    color: #ef4444;
}
.menu-item-logout:hover {
    background: rgba(239, 68, 68, 0.1);
    color: #ef4444;
}

.menu-divider {
    height: 1px;
    background: rgba(255, 255, 255, 0.1);
    margin: 15px 0;
}

.menu-section-title {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 15px 15px 8px;
    font-size: 0.7rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #64748b;
    font-weight: 600;
}
.menu-section-title i {
    font-size: 0.8rem;
}

.notificacao-badge {
    position: absolute;
    right: 15px;
    top: 50%;
    transform: translateY(-50%);
    background: #ef4444;
    color: white;
    border-radius: 20px;
    padding: 2px 8px;
    font-size: 0.7rem;
    font-weight: 600;
    min-width: 20px;
    text-align: center;
}

/* ======================================================================= */
/* PERFIL DO USUÁRIO                                                      */
/* ======================================================================= */
.sidebar-footer {
    margin-top: auto;
    padding: 15px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
}

.user-profile {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.03);
    transition: background 0.2s;
    cursor: pointer;
}
.user-profile:hover {
    background: rgba(255, 255, 255, 0.08);
}

.user-avatar-wrapper {
    flex-shrink: 0;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    overflow: hidden;
    background: linear-gradient(135deg, #667eea, #764ba2);
    display: flex;
    align-items: center;
    justify-content: center;
}
.user-avatar {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.user-avatar-fallback {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 1rem;
    color: white;
    text-transform: uppercase;
}

.user-info {
    flex: 1;
    min-width: 0;
}
.user-name {
    display: block;
    font-weight: 600;
    font-size: 0.9rem;
    color: #f1f5f9;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.user-email {
    display: block;
    font-size: 0.75rem;
    color: #94a3b8;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.user-menu-toggle {
    background: transparent;
    border: none;
    color: #94a3b8;
    cursor: pointer;
    padding: 5px;
    border-radius: 4px;
    transition: all 0.2s;
}
.user-menu-toggle:hover {
    color: white;
    background: rgba(255, 255, 255, 0.1);
}

.user-dropdown {
    margin-top: 8px;
    padding: 8px 0;
    background: #1e293b;
    border-radius: 8px;
    box-shadow: 0 4px 6px rgba(0,0,0,0.3);
    border: 1px solid #334155;
}
.dropdown-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 15px;
    color: #cbd5e1;
    text-decoration: none;
    font-size: 0.85rem;
    transition: background 0.2s;
}
.dropdown-item i {
    width: 20px;
    text-align: center;
}
.dropdown-item:hover {
    background: #334155;
    color: white;
}
.dropdown-divider {
    height: 1px;
    background: #334155;
    margin: 5px 0;
}
.logout-item {
    color: #f87171;
}
.logout-item:hover {
    background: rgba(239, 68, 68, 0.1);
    color: #fca5a5;
}

/* Responsividade */
@media (max-width: 1024px) {
    /* Mantém o comportamento de tablet com apenas ícones */
    .sidebar {
        width: var(--sidebar-width-collapsed);
    }
    .sidebar-header {
        padding: 20px 10px;
    }
    .logo-text, .sidebar-subtitle, .badge-superadmin, .menu-item span, .menu-section-title span,
    .user-info, .user-menu-toggle {
        display: none;
    }
    .menu-item {
        justify-content: center;
        padding: 12px;
    }
    .menu-item i {
        margin: 0;
        font-size: 1.3rem;
    }
    .menu-section-title i {
        margin: 0 auto;
    }
    .menu-section-title {
        justify-content: center;
    }
    .notificacao-badge {
        right: 5px;
        top: 5px;
        transform: none;
    }
    .user-profile {
        justify-content: center;
        padding: 8px 0;
    }
    .user-avatar-wrapper {
        width: 45px;
        height: 45px;
    }
}

@media (max-width: 768px) {
    /* No mobile, o sidebar é oculto por padrão e expande com texto */
    .sidebar {
        transform: translateX(-100%);
        width: 280px; /* Largura total para mostrar textos */
        height: 100vh;
        position: fixed;
        z-index: 1000;
        transition: transform 0.3s ease;
    }
    
    .sidebar.open {
        transform: translateX(0);
    }
    
    /* Força a exibição de todos os textos no modo mobile quando aberto */
    .sidebar .logo-text,
    .sidebar .sidebar-subtitle,
    .sidebar .badge-superadmin,
    .sidebar .menu-item span,
    .sidebar .menu-section-title span,
    .sidebar .user-info,
    .sidebar .user-menu-toggle {
        display: block !important;
    }
    
    /* Ajustes específicos para o cabeçalho */
    .sidebar .sidebar-header {
        padding: 30px 20px 20px !important;
        text-align: center;
    }
    
    .sidebar .sidebar-logo .logo-text {
        display: inline !important;
        font-size: 1.5rem;
    }
    
    .sidebar .badge-superadmin {
        display: inline-block !important;
        margin-top: 10px;
    }
    
    /* Ajustes nos itens do menu */
    .sidebar .menu-item {
        justify-content: flex-start !important;
        padding: 12px 15px !important;
    }
    
    .sidebar .menu-item i {
        margin-right: 12px !important;
        font-size: 1.1rem;
        width: 22px;
        text-align: center;
    }
    
    .sidebar .menu-section-title {
        justify-content: flex-start !important;
        padding: 15px 15px 8px !important;
    }
    
    .sidebar .menu-section-title i {
        margin-right: 8px !important;
    }
    
    /* Perfil do usuário */
    .sidebar .user-profile {
        justify-content: flex-start !important;
        padding: 8px !important;
        gap: 12px;
    }
    
    .sidebar .user-info {
        display: block !important;
        flex: 1;
    }
    
    .sidebar .user-menu-toggle {
        display: block !important;
    }
    
    .sidebar .user-avatar-wrapper {
        width: 40px;
        height: 40px;
    }
    
    /* Badge de notificação */
    .sidebar .notificacao-badge {
        position: absolute;
        right: 15px;
        top: 50%;
        transform: translateY(-50%);
    }
    
    /* Botão toggle */
    .sidebar-toggle {
        position: fixed;
        bottom: 20px;
        left: 20px;
        z-index: 1001;
        background: #667eea;
        color: white;
        border: none;
        border-radius: 50%;
        width: 50px;
        height: 50px;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        display: flex;
        align-items: center;
        justify-content: center;
        transition: var(--transition-default);
    }
    .sidebar-toggle:hover {
        transform: scale(1.1);
    }
}

@keyframes slideIn {
    from { opacity: 0; transform: translateX(-20px); }
    to { opacity: 1; transform: translateX(0); }
}
.menu-item {
    animation: slideIn 0.3s ease forwards;
    animation-delay: calc(var(--item-index, 0) * 0.02s);
}
</style>

<!-- ========== MENU HAMBÚRGUER MOBILE ========== -->
<script>
(function() {
    'use strict';
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMobileSidebar);
    } else {
        initMobileSidebar();
    }

    function initMobileSidebar() {
        const sidebar = document.getElementById('sidebar');
        if (!sidebar) return;

        let toggleBtn = null;
        let overlay = null;
        const breakpoint = 768;

        function createMobileElements() {
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.className = 'sidebar-overlay';
                overlay.setAttribute('aria-hidden', 'true');
                overlay.style.cssText = `
                    position: fixed; top: 0; left: 0; width: 100%; height: 100%;
                    background: rgba(0,0,0,0.5); z-index: 999; opacity: 0;
                    visibility: hidden; transition: opacity 0.3s ease, visibility 0.3s ease;
                `;
                document.body.appendChild(overlay);
                overlay.addEventListener('click', closeSidebar);
            }
            if (!toggleBtn) {
                toggleBtn = document.createElement('button');
                toggleBtn.className = 'sidebar-toggle';
                toggleBtn.setAttribute('aria-label', 'Abrir menu');
                toggleBtn.setAttribute('aria-expanded', 'false');
                toggleBtn.innerHTML = '<i class="fas fa-bars"></i>';
                toggleBtn.style.cssText = `
                    position: fixed; bottom: 20px; left: 20px; z-index: 1001;
                    background: #667eea; color: white; border: none; border-radius: 50%;
                    width: 50px; height: 50px; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.2);
                    display: flex; align-items: center; justify-content: center;
                    transition: all 0.3s ease; font-size: 20px;
                `;
                document.body.appendChild(toggleBtn);
                toggleBtn.addEventListener('click', toggleSidebar);
            }
        }

        function removeMobileElements() {
            if (overlay) { overlay.remove(); overlay = null; }
            if (toggleBtn) { toggleBtn.remove(); toggleBtn = null; }
            sidebar.classList.remove('open');
            sidebar.style.transform = '';
        }

        function toggleSidebar() {
            sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
        }

        function openSidebar() {
            sidebar.classList.add('open');
            if (overlay) { overlay.style.opacity = '1'; overlay.style.visibility = 'visible'; }
            if (toggleBtn) {
                toggleBtn.setAttribute('aria-expanded', 'true');
                toggleBtn.innerHTML = '<i class="fas fa-times"></i>';
            }
            document.body.style.overflow = 'hidden';
        }

        function closeSidebar() {
            sidebar.classList.remove('open');
            if (overlay) { overlay.style.opacity = '0'; overlay.style.visibility = 'hidden'; }
            if (toggleBtn) {
                toggleBtn.setAttribute('aria-expanded', 'false');
                toggleBtn.innerHTML = '<i class="fas fa-bars"></i>';
            }
            document.body.style.overflow = '';
        }

        function checkScreenSize() {
            if (window.innerWidth <= breakpoint) {
                createMobileElements();
            } else {
                removeMobileElements();
                document.body.style.overflow = '';
            }
        }

        function handleEscape(e) {
            if (e.key === 'Escape' && sidebar.classList.contains('open')) closeSidebar();
        }

        checkScreenSize();
        let resizeTimer;
        window.addEventListener('resize', function() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(checkScreenSize, 100);
        });
        document.addEventListener('keydown', handleEscape);

        sidebar.addEventListener('click', function(e) {
            if (window.innerWidth <= breakpoint && e.target.closest('a')) {
                setTimeout(closeSidebar, 150);
            }
        });
    }

    // Marcar item ativo
    const currentPath = window.location.pathname;
    document.querySelectorAll('.menu-item').forEach(item => {
        const href = item.getAttribute('href');
        if (href && href !== '#' && currentPath.includes(href.replace(/\.\.\//g, ''))) {
            item.classList.add('active');
        }
    });
})();
</script>

<!-- ========== DROPDOWN DO PERFIL ========== -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const profileToggle = document.getElementById('userMenuToggle');
    const dropdown = document.getElementById('userDropdown');
    
    if (profileToggle && dropdown) {
        profileToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            const isVisible = dropdown.style.display === 'block';
            dropdown.style.display = isVisible ? 'none' : 'block';
            const icon = this.querySelector('i');
            if (icon) {
                icon.classList.toggle('fa-chevron-up');
                icon.classList.toggle('fa-chevron-down');
            }
        });
        
        document.addEventListener('click', function(e) {
            if (!profileToggle.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.style.display = 'none';
                const icon = profileToggle.querySelector('i');
                if (icon) {
                    icon.classList.add('fa-chevron-up');
                    icon.classList.remove('fa-chevron-down');
                }
            }
        });
        
        dropdown.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    }
    
    const sidebarLogoutBtn = document.getElementById('sidebarLogoutBtn');
    if (sidebarLogoutBtn) {
        sidebarLogoutBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const logoutModal = document.getElementById('logoutModal');
            if (logoutModal) logoutModal.style.display = 'flex';
            if (dropdown) dropdown.style.display = 'none';
        });
    }
    
    const userProfile = document.querySelector('.user-profile');
    if (userProfile && profileToggle) {
        userProfile.addEventListener('click', function(e) {
            if (e.target.closest('.user-menu-toggle')) return;
            profileToggle.click();
        });
    }
});
</script>