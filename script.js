// ============================================
// SISTEMA PRINCIPAL
// ============================================

// Aguardar o DOM carregar completamente
document.addEventListener('DOMContentLoaded', function() {
    console.log('Sistema AdvSystem iniciado');
    
    inicializarMenu();
    inicializarSidebar();
    inicializarFormularioCliente();
});

// Inicializar menu lateral
function inicializarMenu() {
    const menuItems = document.querySelectorAll('.menu-item[data-url]');
    console.log('Menu items encontrados:', menuItems.length);
    
    menuItems.forEach(item => {
        // Remover event listeners antigos para evitar duplicação
        item.removeEventListener('click', handleMenuClick);
        item.addEventListener('click', handleMenuClick);
    });
}

function handleMenuClick(e) {
    e.preventDefault();
    e.stopPropagation();
    
    const url = this.dataset.url;
    console.log('Clicou no menu:', url);
    
    if (url) {
        carregarPagina(url);
    }
    
    // Atualizar estado ativo
    document.querySelectorAll('.menu-item').forEach(m => m.classList.remove('active'));
    this.classList.add('active');
}

// Carregar página via AJAX
function carregarPagina(url) {
    const contentDiv = document.getElementById('page-content');
    if (!contentDiv) {
        console.error('Elemento page-content não encontrado');
        return;
    }
    
    // Mostrar loading
    contentDiv.innerHTML = '<div style="text-align: center; padding: 50px;"><i class="fas fa-spinner fa-spin fa-3x"></i><p>Carregando...</p></div>';
    
    fetch(url)
        .then(response => {
            if (!response.ok) {
                throw new Error('HTTP error ' + response.status);
            }
            return response.text();
        })
        .then(html => {
            contentDiv.innerHTML = html;
            
            // Executar scripts da página carregada
            const scripts = contentDiv.querySelectorAll('script');
            scripts.forEach(oldScript => {
                const newScript = document.createElement('script');
                Array.from(oldScript.attributes).forEach(attr => {
                    newScript.setAttribute(attr.name, attr.value);
                });
                newScript.appendChild(document.createTextNode(oldScript.innerHTML));
                oldScript.parentNode.replaceChild(newScript, oldScript);
            });
        })
        .catch(error => {
            console.error('Erro:', error);
            contentDiv.innerHTML = '<div style="text-align: center; padding: 50px; color: red;">' +
                '<i class="fas fa-exclamation-circle fa-3x"></i>' +
                '<p>Erro ao carregar a página: ' + error.message + '</p>' +
                '<button onclick="location.reload()" class="btn btn-primary">Recarregar</button>' +
                '</div>';
        });
}

// Inicializar sidebar toggle
function inicializarSidebar() {
    const toggleBtn = document.querySelector('.toggle-sidebar');
    const sidebar = document.getElementById('sidebar');
    
    if (toggleBtn) {
        toggleBtn.onclick = function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (sidebar) {
                sidebar.classList.toggle('collapsed');
                if (window.innerWidth <= 768) {
                    sidebar.classList.toggle('mobile-open');
                }
                localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed'));
            }
        };
    }
    
    // Carregar estado salvo
    if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
        sidebar.classList.add('collapsed');
    }
    
    // Logout
    const logoutBtn = document.getElementById('logout-btn');
    if (logoutBtn) {
        logoutBtn.onclick = function(e) {
            e.preventDefault();
            if (confirm('Deseja realmente sair?')) {
                window.location.href = 'logout.php';
            }
        };
    }
}

// Inicializar formulário de cliente
function inicializarFormularioCliente() {
    const form = document.getElementById('clienteForm');
    if (!form) return;
    
    form.onsubmit = function(e) {
        e.preventDefault();
        salvarCliente();
    };
    
    // Upload de foto
    const fotoInput = document.getElementById('fotoInput');
    if (fotoInput) {
        fotoInput.onchange = function(e) {
            const file = e.target.files[0];
            if (file) {
                const formData = new FormData();
                formData.append('foto', file);
                
                fetch('api/upload_foto.php', { 
                    method: 'POST', 
                    body: formData 
                })
                .then(response => response.json())
                .then(result => {
                    if (result.success) {
                        window.currentFoto = result.filename;
                        document.getElementById('fotoPreview').src = currentFoto;
                        showToast('Foto enviada com sucesso!', 'success');
                    }
                });
            }
        };
    }
}

// Salvar cliente
function salvarCliente() {
    const formData = {
        id: document.getElementById('clienteId')?.value || '',
        nome: document.getElementById('nome')?.value || '',
        telefone: document.getElementById('telefone')?.value || '',
        nascimento: document.getElementById('nascimento')?.value || '',
        tipo_pessoa: document.getElementById('tipo_pessoa')?.value || 'fisica',
        cpf_cnpj: document.getElementById('cpf_cnpj')?.value || '',
        rg: document.getElementById('rg')?.value || '',
        nit_pis: document.getElementById('nit_pis')?.value || '',
        senha_gov: document.getElementById('senha_gov')?.value || '',
        foto: window.currentFoto || '',
        email: document.getElementById('email')?.value || '',
        cep: document.getElementById('cep')?.value || '',
        endereco: document.getElementById('endereco')?.value || '',
        numero: document.getElementById('numero')?.value || '',
        complemento: document.getElementById('complemento')?.value || '',
        bairro: document.getElementById('bairro')?.value || '',
        cidade: document.getElementById('cidade')?.value || '',
        estado: document.getElementById('estado')?.value || '',
        profissao: document.getElementById('profissao')?.value || '',
        nacionalidade: document.getElementById('nacionalidade')?.value || '',
        estado_civil: document.getElementById('estado_civil')?.value || '',
        nome_pai: document.getElementById('nome_pai')?.value || '',
        nome_mae: document.getElementById('nome_mae')?.value || '',
        indicador_por: document.getElementById('indicador_por')?.value || '',
        visto_por: document.getElementById('visto_por')?.value || '',
        resumo_fatos: document.getElementById('resumo_fatos')?.value || ''
    };
    
    fetch('api/clientes.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(result => {
        if (result.success) {
            showToast('Cliente salvo com sucesso!', 'success');
            closeModal('clienteModal');
            carregarPagina('clientes.php');
        } else {
            showToast('Erro ao salvar: ' + (result.error || 'Erro desconhecido'), 'error');
        }
    })
    .catch(error => {
        showToast('Erro ao salvar', 'error');
        console.error(error);
    });
}

// Funções globais
window.openClienteModal = function() {
    const modal = document.getElementById('clienteModal');
    if (modal) {
        document.getElementById('modalTitle').innerText = 'Novo Cliente';
        document.getElementById('clienteForm')?.reset();
        document.getElementById('clienteId').value = '';
        window.currentFoto = '';
        document.getElementById('fotoPreview').src = 'https://via.placeholder.com/120?text=Foto';
        togglePessoaFields();
        modal.style.display = 'flex';
    }
};

window.closeModal = function(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.style.display = 'none';
    }
};

window.editCliente = function(id) {
    fetch(`api/clientes.php?id=${id}`)
        .then(response => response.json())
        .then(cliente => {
            document.getElementById('modalTitle').innerText = 'Editar Cliente';
            document.getElementById('clienteId').value = cliente.id;
            document.getElementById('nome').value = cliente.nome || '';
            document.getElementById('telefone').value = cliente.telefone || '';
            document.getElementById('nascimento').value = cliente.nascimento || '';
            document.getElementById('tipo_pessoa').value = cliente.tipo_pessoa || 'fisica';
            document.getElementById('cpf_cnpj').value = cliente.cpf_cnpj || '';
            document.getElementById('rg').value = cliente.rg || '';
            document.getElementById('nit_pis').value = cliente.nit_pis || '';
            document.getElementById('senha_gov').value = cliente.senha_gov || '';
            document.getElementById('email').value = cliente.email || '';
            document.getElementById('cep').value = cliente.cep || '';
            document.getElementById('endereco').value = cliente.endereco || '';
            document.getElementById('numero').value = cliente.numero || '';
            document.getElementById('complemento').value = cliente.complemento || '';
            document.getElementById('bairro').value = cliente.bairro || '';
            document.getElementById('cidade').value = cliente.cidade || '';
            document.getElementById('estado').value = cliente.estado || '';
            document.getElementById('profissao').value = cliente.profissao || '';
            document.getElementById('nacionalidade').value = cliente.nacionalidade || '';
            document.getElementById('estado_civil').value = cliente.estado_civil || '';
            document.getElementById('nome_pai').value = cliente.nome_pai || '';
            document.getElementById('nome_mae').value = cliente.nome_mae || '';
            document.getElementById('indicador_por').value = cliente.indicador_por || '';
            document.getElementById('visto_por').value = cliente.visto_por || '';
            document.getElementById('resumo_fatos').value = cliente.resumo_fatos || '';
            
            if (cliente.foto) {
                window.currentFoto = cliente.foto;
                document.getElementById('fotoPreview').src = cliente.foto;
            }
            
            togglePessoaFields();
            document.getElementById('clienteModal').style.display = 'flex';
        });
};

window.deleteCliente = function(id) {
    if (confirm('Tem certeza que deseja excluir este cliente?')) {
        fetch(`api/clientes.php?id=${id}`, { method: 'DELETE' })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    showToast('Cliente excluído com sucesso!', 'success');
                    carregarPagina('clientes.php');
                } else {
                    showToast(result.error || 'Erro ao excluir', 'error');
                }
            });
    }
    if (event) event.stopPropagation();
};

window.togglePessoaFields = function() {
    const tipoPessoa = document.getElementById('tipo_pessoa');
    if (!tipoPessoa) return;
    
    const tipo = tipoPessoa.value;
    const cpfField = document.getElementById('cpfField');
    const cnpjField = document.getElementById('cnpjField');
    
    if (tipo === 'fisica') {
        if (cpfField) cpfField.style.display = 'grid';
        if (cnpjField) cnpjField.style.display = 'none';
    } else {
        if (cpfField) cpfField.style.display = 'none';
        if (cnpjField) cnpjField.style.display = 'grid';
    }
};

window.buscarCep = function() {
    const cep = document.getElementById('cep').value.replace(/\D/g, '');
    if (cep.length === 8) {
        fetch(`api/buscar_endereco.php?cep=${cep}`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('endereco').value = data.logradouro || '';
                    document.getElementById('bairro').value = data.bairro || '';
                    document.getElementById('cidade').value = data.cidade || '';
                    document.getElementById('estado').value = data.estado || '';
                    showToast('Endereço encontrado!', 'success');
                } else {
                    showToast('CEP não encontrado', 'error');
                }
            });
    }
};

window.showToast = function(message, type) {
    const toast = document.createElement('div');
    toast.style.cssText = `
        position: fixed;
        bottom: 20px;
        right: 20px;
        background: ${type === 'success' ? '#10b981' : '#ef4444'};
        color: white;
        padding: 12px 20px;
        border-radius: 10px;
        z-index: 9999;
        animation: fadeInUp 0.3s ease;
    `;
    toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
    document.body.appendChild(toast);
    
    setTimeout(() => toast.remove(), 3000);
};

// Fechar modal ao clicar fora
window.onclick = function(event) {
    if (event.target.classList && event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
};

// Máscaras
document.addEventListener('input', function(e) {
    if (e.target.id === 'telefone') {
        let value = e.target.value.replace(/\D/g, '');
        if (value.length <= 10) {
            value = value.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
        } else {
            value = value.replace(/^(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
        }
        e.target.value = value;
    }
    if (e.target.id === 'cpf_cnpj') {
        let value = e.target.value.replace(/\D/g, '');
        const tipo = document.getElementById('tipo_pessoa')?.value || 'fisica';
        if (tipo === 'fisica' && value.length <= 11) {
            value = value.replace(/^(\d{3})(\d{3})(\d{3})(\d{0,2})/, '$1.$2.$3-$4');
        } else if (tipo === 'juridica' && value.length <= 14) {
            value = value.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{0,2})/, '$1.$2.$3/$4-$5');
        }
        e.target.value = value;
    }
    if (e.target.id === 'cep') {
        let value = e.target.value.replace(/\D/g, '');
        if (value.length >= 5) {
            value = value.replace(/^(\d{5})(\d{0,3})/, '$1-$2');
        }
        e.target.value = value;
    }
});

// Adicionar animação CSS
const style = document.createElement('style');
style.textContent = `
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
`;
document.head.appendChild(style);