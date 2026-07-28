<?php
require __DIR__ . '/../app/init.php';

// Verificar se usuÃ¡rio estÃ¡ logado
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Usar conexÃ£o jÃ¡ criada no init.php (ideal)
$db = $conn; // se o init.php define $conn

$documentos = [];
if ($db) {
    $query = "SELECT id, titulo, public_id, created_at FROM documentos WHERE usuario_id = :usuario_id ORDER BY updated_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':usuario_id', $_SESSION['user_id']);
    $stmt->execute();
    $documentos = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Nexus Editor - <?php echo htmlspecialchars($_SESSION['user_name']); ?></title>
    <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&family=Inter:wght@300;400;500;600;700&display=swap">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <!-- Nexus Top Navigation -->
    <div class="nexus-top-bar">
        <div class="user-holo-card">
            <div class="hologram-avatar">
                <?php echo strtoupper(substr($_SESSION['user_name'], 0, 1)); ?>
            </div>
            <div class="user-greeting">
                <h3><?php echo htmlspecialchars($_SESSION['user_name']); ?></h3>
                <p>Editor Nexus v2.0</p>
            </div>
        </div>
        
        <div class="nexus-actions">
            <button class="nexus-btn" id="btn-documents">
                <i class="fas fa-cube"></i>
                <span>Meus Projetos</span>
            </button>
            <button class="nexus-btn primary" id="btn-save">
                <i class="fas fa-cloud-upload-alt"></i>
                <span>Sincronizar</span>
            </button>
            <button class="nexus-btn danger" id="btn-logout">
                <i class="fas fa-power-off"></i>
                <span>Logout</span>
            </button>
        </div>
    </div>

    <!-- Main Editor Interface -->
    <div class="nexus-editor-container">
        <!-- Left Sidebar - Insert Tools -->
        <div class="nexus-sidebar left">
            <div class="sidebar-title">
                <i class="fas fa-plus-circle"></i> Inserir Elementos
            </div>
            <div class="insert-buttons-grid">
                <button class="insert-btn" data-type="texto">
                    <i class="fas fa-font"></i>
                    <span>Texto</span>
                </button>
                <button class="insert-btn" data-type="imagem">
                    <i class="fas fa-image"></i>
                    <span>Imagem</span>
                </button>
                <button class="insert-btn" data-type="video">
                    <i class="fas fa-video"></i>
                    <span>VÃ­deo</span>
                </button>
                <button class="insert-btn" data-type="audio">
                    <i class="fas fa-music"></i>
                    <span>Ãudio</span>
                </button>
                <button class="insert-btn" data-type="divisor">
                    <i class="fas fa-grip-lines"></i>
                    <span>Divisor</span>
                </button>
            </div>
        </div>

        <!-- Center Editor -->
        <div class="nexus-editor-main">
            <div class="title-holo" contenteditable="true" id="titulo">
                Novo Documento
            </div>
            
            <div class="content-holo-area" id="conteudo">
                <!-- Content will be inserted here -->
                <div class="empty-holo-state">
                    <div class="empty-icon">
                        <i class="fas fa-sparkles"></i>
                    </div>
                    <div class="empty-title">Comece a criar</div>
                    <div class="empty-subtitle">
                        Clique em um elemento na barra lateral ou arraste arquivos aqui
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Sidebar - Properties -->
        <div class="nexus-sidebar right">
            <div class="sidebar-title">
                <i class="fas fa-sliders-h"></i> Propriedades
            </div>
            <div class="property-controls">
                <div class="property-item">
                    <label class="property-label">Cor do TÃ­tulo</label>
                    <input type="color" id="cor-titulo" value="#6366f1" class="property-input">
                </div>
                <div class="property-item">
                    <label class="property-label">Tamanho da Fonte</label>
                    <input type="number" id="tamanho-titulo" min="16" max="72" value="36" class="property-number">
                    <span class="property-unit">px</span>
                </div>
                <div class="property-item">
                    <label class="property-label">Estilo do TÃ­tulo</label>
                    <div class="style-buttons">
                        <button class="style-btn active" data-style="normal">Normal</button>
                        <button class="style-btn" data-style="bold">Negrito</button>
                        <button class="style-btn" data-style="italic">ItÃ¡lico</button>
                    </div>
                </div>
            </div>
            
            <div class="sidebar-title">
                <i class="fas fa-tools"></i> Ferramentas
            </div>
            <div class="tool-controls">
                <button class="tool-btn" id="btn-visualizar">
                    <i class="fas fa-eye"></i>
                    <span>Visualizar</span>
                </button>
                <button class="tool-btn" id="btn-export">
                    <i class="fas fa-download"></i>
                    <span>Exportar</span>
                </button>
                <button class="tool-btn" id="btn-ai">
                    <i class="fas fa-robot"></i>
                    <span>IA Assistente</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Floating Action Bar -->
    <div class="nexus-floating-bar">
        <button class="nexus-btn small" id="btn-add-text">
            <i class="fas fa-font"></i>
            <span>Texto</span>
        </button>
        <button class="nexus-btn small" id="btn-add-image">
            <i class="fas fa-image"></i>
            <span>Imagem</span>
        </button>
        <button class="nexus-btn small" id="btn-add-video">
            <i class="fas fa-video"></i>
            <span>VÃ­deo</span>
        </button>
        <button class="nexus-btn small primary" id="btn-save-floating">
            <i class="fas fa-save"></i>
            <span>Salvar</span>
        </button>
    </div>

    <!-- Documents Modal -->
    <div class="nexus-modal" id="modal-documentos">
        <div class="nexus-modal-content">
            <div class="nexus-modal-header">
                <div class="nexus-modal-title">
                    <i class="fas fa-cube"></i>
                    Meus Documentos
                </div>
                <button class="modal-close" id="fechar-documentos">Ã—</button>
            </div>
            
            <div id="lista-documentos">
                <?php if (empty($documentos)): ?>
                    <div class="empty-holo-state">
                        <div class="empty-icon">
                            <i class="fas fa-cube"></i>
                        </div>
                        <div class="empty-title">Nenhum documento encontrado</div>
                        <div class="empty-subtitle">
                            Crie seu primeiro documento para comeÃ§ar
                        </div>
                    </div>
                <?php else: ?>
                    <div class="document-holo-grid">
                        <?php foreach($documentos as $doc): ?>
                            <div class="holo-card" data-id="<?php echo $doc['id']; ?>">
                                <div class="doc-header">
                                    <div class="doc-icon">
                                        <i class="fas fa-file-alt"></i>
                                    </div>
                                    <div class="doc-actions">
                                        <button class="doc-action-btn" onclick="carregarDocumento(<?php echo $doc['id']; ?>)">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                        <button class="doc-action-btn" onclick="visualizarDocumentoPublico('<?php echo $doc['public_id']; ?>')">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button class="doc-action-btn" onclick="excluirDocumento(<?php echo $doc['id']; ?>, this)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="doc-title">
                                    <?php echo htmlspecialchars($doc['titulo'] ?: 'Documento sem tÃ­tulo'); ?>
                                </div>
                                <div class="doc-meta">
                                    <div class="meta-item">
                                        <i class="far fa-calendar"></i>
                                        <span><?php echo date('d/m/Y', strtotime($doc['created_at'])); ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="modal-footer">
                <button class="nexus-btn primary" id="btn-novo-documento">
                    <i class="fas fa-plus"></i>
                    <span>Novo Documento</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Preview Modal -->
    <div class="nexus-modal" id="modal-visualizar">
        <div class="nexus-modal-content">
            <div class="nexus-modal-header">
                <div class="nexus-modal-title">
                    <i class="fas fa-eye"></i>
                    VisualizaÃ§Ã£o
                </div>
                <button class="modal-close" id="fechar-modal">Ã—</button>
            </div>
            <div id="conteudo-visualizacao">
                <!-- Preview content will be inserted here -->
            </div>
        </div>
    </div>

    <!-- Barra flutuante de formataÃ§Ã£o de texto -->
    <div id="barra-formatar" class="barra-formatar">
        <button class="btn-formato" data-acao="bold">B</button>
        <button class="btn-formato" data-acao="italic">I</button>
        <button class="btn-formato" data-acao="underline">U</button>
        <button class="btn-formato" data-acao="alignLeft">â—€</button>
        <button class="btn-formato" data-acao="alignCenter">â—</button>
        <button class="btn-formato" data-acao="alignRight">â–¶</button>
        <button class="btn-formato" data-acao="fontSizeUp">A+</button>
        <button class="btn-formato" data-acao="fontSizeDown">Aâˆ’</button>
    </div>

    <!-- Modal de exclusÃ£o -->
    <div id="modal-excluir" class="nexus-modal">
        <div class="nexus-modal-content small">
            <div class="nexus-modal-header">
                <div class="nexus-modal-title">
                    <i class="fas fa-exclamation-triangle"></i>
                    Confirmar ExclusÃ£o
                </div>
            </div>
            <div class="modal-body">
                <p>Tem certeza que deseja excluir este item?</p>
                <div class="modal-buttons">
                    <button class="nexus-btn" id="btn-cancelar-excluir">Cancelar</button>
                    <button class="nexus-btn danger" id="btn-confirmar-excluir">Excluir</button>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/script.js"></script>
    <script>
    // VariÃ¡veis globais
    let currentDocumentId = null;
    let itemParaExcluir = null;
    
    // FunÃ§Ãµes do sistema
    function carregarDocumento(id) {
        showToast('Carregando documento...', 'info');
        
        fetch(`api/carregar_documento.php?id=${id}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('titulo').textContent = data.documento.titulo;
                    document.getElementById('conteudo').innerHTML = data.documento.conteudo;
                    currentDocumentId = id;
                    hideModal('modal-documentos');
                    
                    // Reaplicar eventos aos itens
                    setTimeout(() => {
                        reaplicarEventosItens();
                        atualizarNumerosSequenciais();
                        showToast('Documento carregado com sucesso!', 'success');
                    }, 100);
                } else {
                    showToast('Erro ao carregar documento: ' + data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Erro:', error);
                showToast('Erro ao carregar documento', 'error');
            });
    }
    
    function visualizarDocumentoPublico(publicId) {
        if (publicId) {
            window.open(`view.php?id=${publicId}`, '_blank');
        } else {
            showToast('Este documento nÃ£o tem uma versÃ£o pÃºblica.', 'warning');
        }
    }
    
    function excluirDocumento(id, button) {
        if (confirm('Tem certeza que deseja excluir este documento? Esta aÃ§Ã£o nÃ£o pode ser desfeita.')) {
            fetch(`api/excluir_documento.php`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ id: id })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    button.closest('.holo-card').remove();
                    showToast('Documento excluÃ­do com sucesso!', 'success');
                    
                    // Atualizar lista se estiver vazia
                    const documentosRestantes = document.querySelectorAll('.holo-card');
                    if (documentosRestantes.length === 0) {
                        document.getElementById('lista-documentos').innerHTML = `
                            <div class="empty-holo-state">
                                <div class="empty-icon">
                                    <i class="fas fa-cube"></i>
                                </div>
                                <div class="empty-title">Nenhum documento encontrado</div>
                                <div class="empty-subtitle">
                                    Crie seu primeiro documento para comeÃ§ar
                                </div>
                            </div>
                        `;
                    }
                    
                    // Se o documento atual foi excluÃ­do, resetar editor
                    if (currentDocumentId == id) {
                        currentDocumentId = null;
                        document.getElementById('titulo').textContent = 'Novo Documento';
                        document.getElementById('conteudo').innerHTML = `
                            <div class="empty-holo-state">
                                <div class="empty-icon">
                                    <i class="fas fa-sparkles"></i>
                                </div>
                                <div class="empty-title">Comece a criar</div>
                                <div class="empty-subtitle">
                                    Clique em um elemento na barra lateral ou arraste arquivos aqui
                                </div>
                            </div>
                        `;
                    }
                } else {
                    showToast('Erro ao excluir documento: ' + data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Erro:', error);
                showToast('Erro ao excluir documento!', 'error');
            });
        }
    }
    
    function salvarDocumento() {
        const titulo = document.getElementById('titulo').textContent.trim() || 'Documento sem tÃ­tulo';
        const conteudo = document.getElementById('conteudo').innerHTML;
        const corTitulo = document.getElementById('cor-titulo').value;
        const tamanhoTitulo = document.getElementById('tamanho-titulo').value;
        
        // Verificar se hÃ¡ conteÃºdo
        const conteudoVazio = conteudo.includes('empty-holo-state') || 
                             conteudo.trim() === '' || 
                             conteudo === '<div class="empty-holo-state">';
        
        if (conteudoVazio) {
            showToast('Adicione algum conteÃºdo ao documento antes de salvar.', 'warning');
            return;
        }
        
        const dados = {
            titulo: titulo,
            conteudo: conteudo,
            configs: JSON.stringify({
                corTitulo: corTitulo,
                tamanhoTitulo: tamanhoTitulo
            })
        };
        
        if (currentDocumentId) {
            dados.documento_id = currentDocumentId;
        }
        
        // Mostrar indicador de carregamento
        const btnSalvar = document.getElementById('btn-save');
        const btnSaveFloating = document.getElementById('btn-save-floating');
        const originalText = btnSalvar.innerHTML;
        const originalTextFloating = btnSaveFloating ? btnSaveFloating.innerHTML : '';
        
        btnSalvar.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
        btnSalvar.disabled = true;
        
        if (btnSaveFloating) {
            btnSaveFloating.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            btnSaveFloating.disabled = true;
        }
        
        fetch('api/salvar_documento.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(dados)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (!currentDocumentId) {
                    currentDocumentId = data.documento_id;
                    showToast('Documento salvo com sucesso!', 'success');
                    // Recarregar a pÃ¡gina para atualizar a lista
                    setTimeout(() => {
                        location.reload();
                    }, 2000);
                } else {
                    showToast('Documento atualizado com sucesso!', 'success');
                }
            } else {
                throw new Error(data.message || 'Erro ao salvar documento');
            }
        })
        .catch(error => {
            console.error('Erro:', error);
            showToast('Erro ao salvar documento: ' + error.message, 'error');
        })
        .finally(() => {
            // Restaurar botÃµes
            btnSalvar.innerHTML = originalText;
            btnSalvar.disabled = false;
            if (btnSaveFloating) {
                btnSaveFloating.innerHTML = originalTextFloating;
                btnSaveFloating.disabled = false;
            }
        });
    }
    
    function fazerLogout() {
        if (confirm('Tem certeza que deseja sair do sistema?')) {
            // Limpar localStorage antes de sair
            localStorage.removeItem('editor-datos');
            
            // Redirecionar para logout
            window.location.href = 'logout.php';
        }
    }
    
    function showModal(modalId) {
        document.getElementById(modalId).style.display = 'flex';
    }
    
    function hideModal(modalId) {
        document.getElementById(modalId).style.display = 'none';
    }
    
    function showToast(message, type = 'info') {
        // Remover toast existente
        const existingToast = document.querySelector('.nexus-toast');
        if (existingToast) {
            existingToast.remove();
        }
        
        const toast = document.createElement('div');
        toast.className = `nexus-toast ${type}`;
        
        let icon = 'info-circle';
        if (type === 'success') icon = 'check-circle';
        if (type === 'error') icon = 'exclamation-circle';
        if (type === 'warning') icon = 'exclamation-triangle';
        
        toast.innerHTML = `
            <div class="toast-content">
                <i class="fas fa-${icon}"></i>
                <span>${message}</span>
            </div>
            <button class="toast-close">&times;</button>
        `;
        
        document.body.appendChild(toast);
        
        // Estilos inline para garantir funcionamento
        toast.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background: ${type === 'success' ? '#10b981' : 
                        type === 'error' ? '#ef4444' : 
                        type === 'warning' ? '#f59e0b' : '#3b82f6'};
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            z-index: 9999;
            animation: slideIn 0.3s ease-out;
            max-width: 400px;
            min-width: 300px;
        `;
        
        const closeBtn = toast.querySelector('.toast-close');
        closeBtn.addEventListener('click', () => {
            toast.style.animation = 'slideOut 0.3s ease-out';
            setTimeout(() => toast.remove(), 300);
        });
        
        // Auto-remover apÃ³s 5 segundos
        setTimeout(() => {
            if (toast.parentNode) {
                toast.style.animation = 'slideOut 0.3s ease-out';
                setTimeout(() => toast.remove(), 300);
            }
        }, 5000);
    }
    
    // Inicializar eventos do editor
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Editor Nexus inicializado');
        
        // BotÃ£o de documentos
        document.getElementById('btn-documents').addEventListener('click', () => {
            showModal('modal-documentos');
        });
        
        // BotÃ£o de logout
        document.getElementById('btn-logout').addEventListener('click', fazerLogout);
        
        // BotÃ£o salvar documento
        document.getElementById('btn-save').addEventListener('click', salvarDocumento);
        document.getElementById('btn-save-floating')?.addEventListener('click', salvarDocumento);
        
        // Fechar modais
        document.getElementById('fechar-documentos').addEventListener('click', () => {
            hideModal('modal-documentos');
        });
        
        document.getElementById('fechar-modal').addEventListener('click', () => {
            hideModal('modal-visualizar');
        });
        
        // BotÃ£o novo documento
        document.getElementById('btn-novo-documento').addEventListener('click', () => {
            hideModal('modal-documentos');
            currentDocumentId = null;
            document.getElementById('titulo').textContent = 'Novo Documento';
            document.getElementById('conteudo').innerHTML = `
                <div class="empty-holo-state">
                    <div class="empty-icon">
                        <i class="fas fa-sparkles"></i>
                    </div>
                    <div class="empty-title">Comece a criar</div>
                    <div class="empty-subtitle">
                        Clique em um elemento na barla lateral ou arraste arquivos aqui
                    </div>
                </div>
            `;
            showToast('Novo documento criado!', 'success');
        });
        
        // BotÃµes de inserÃ§Ã£o na sidebar
        document.querySelectorAll('.insert-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const tipo = e.currentTarget.dataset.type;
                if (tipo === 'divisor') {
                    adicionarDivisor();
                } else {
                    adicionarItem(tipo);
                }
                atualizarNumerosSequenciais();
            });
        });
        
        // BotÃµes flutuantes de inserÃ§Ã£o
        document.getElementById('btn-add-text')?.addEventListener('click', () => adicionarItem('texto'));
        document.getElementById('btn-add-image')?.addEventListener('click', () => adicionarItem('imagem'));
        document.getElementById('btn-add-video')?.addEventListener('click', () => adicionarItem('video'));
        
        // BotÃ£o visualizar
        document.getElementById('btn-visualizar')?.addEventListener('click', visualizarDocumento);
        
        // Controles de tÃ­tulo
        document.getElementById('cor-titulo').addEventListener('input', function() {
            document.getElementById('titulo').style.color = this.value;
        });
        
        document.getElementById('tamanho-titulo').addEventListener('change', function() {
            const valor = Math.max(16, Math.min(72, parseInt(this.value) || 36));
            this.value = valor;
            document.getElementById('titulo').style.fontSize = valor + 'px';
        });
        
        // Fechar modais ao clicar fora
        window.addEventListener('click', function(event) {
            if (event.target.classList.contains('nexus-modal')) {
                event.target.style.display = 'none';
            }
        });
        
        // Modal de exclusÃ£o
        document.getElementById('btn-cancelar-excluir')?.addEventListener('click', () => {
            hideModal('modal-excluir');
            itemParaExcluir = null;
        });
        
        document.getElementById('btn-confirmar-excluir')?.addEventListener('click', () => {
            if (itemParaExcluir) {
                itemParaExcluir.remove();
                atualizarNumerosSequenciais();
                itemParaExcluir = null;
                showToast('Item excluÃ­do com sucesso!', 'success');
            }
            hideModal('modal-excluir');
        });
        
        // Mostrar mensagem de boas-vindas
        setTimeout(() => {
            const nomeUsuario = '<?php echo $_SESSION["usuario_nome"]; ?>';
            if (!localStorage.getItem('welcome_shown')) {
                showToast(`Bem-vindo, ${nomeUsuario}!`, 'success');
                localStorage.setItem('welcome_shown', 'true');
            }
        }, 1000);
        
        // Adicionar animaÃ§Ãµes CSS
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from {
                    transform: translateX(100%);
                    opacity: 0;
                }
                to {
                    transform: translateX(0);
                    opacity: 1;
                }
            }
            
            @keyframes slideOut {
                from {
                    transform: translateX(0);
                    opacity: 1;
                }
                to {
                    transform: translateX(100%);
                    opacity: 0;
                }
            }
        `;
        document.head.appendChild(style);
    });
    
    // FunÃ§Ãµes que devem estar disponÃ­veis globalmente
    window.carregarDocumento = carregarDocumento;
    window.visualizarDocumentoPublico = visualizarDocumentoPublico;
    window.excluirDocumento = excluirDocumento;
    window.salvarDocumento = salvarDocumento;
    window.fazerLogout = fazerLogout;
    
    // Adicionar atalhos de teclado
    document.addEventListener('keydown', function(e) {
        // Ctrl + S para salvar
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            salvarDocumento();
        }
        
        // Ctrl + L para logout
        if ((e.ctrlKey || e.metaKey) && e.key === 'l') {
            e.preventDefault();
            fazerLogout();
        }
        
        // Ctrl + D para documentos
        if ((e.ctrlKey || e.metaKey) && e.key === 'd') {
            e.preventDefault();
            showModal('modal-documentos');
        }
        
        // Ctrl + N para novo documento
        if ((e.ctrlKey || e.metaKey) && e.key === 'n') {
            e.preventDefault();
            currentDocumentId = null;
            document.getElementById('titulo').textContent = 'Novo Documento';
            document.getElementById('conteudo').innerHTML = `
                <div class="empty-holo-state">
                    <div class="empty-icon">
                        <i class="fas fa-sparkles"></i>
                    </div>
                    <div class="empty-title">Comece a criar</div>
                    <div class="empty-subtitle">
                        Clique em um elemento na barra lateral ou arraste arquivos aqui
                    </div>
                </div>
            `;
            showToast('Novo documento criado!', 'success');
        }
    });

    
    </script>
</body>
</html>



