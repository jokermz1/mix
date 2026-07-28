<?php
require_once 'config/database.php';
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit();
}

// Garantir que o escritorio_id está na sessão
$db = Database::getConnection();
if (!isset($_SESSION['escritorio_id']) && isset($_SESSION['usuario_id'])) {
    $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $user = $stmt->fetch();
    if ($user && $user['escritorio_id']) {
        $_SESSION['escritorio_id'] = $user['escritorio_id'];
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes - AdvSystem</title>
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
            background: #f5f7fa;
        }
        
        .main-content {
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            padding: 20px 30px;
        }
        
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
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
        
        .page-content {
            padding: 20px;
        }
        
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
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .search-box i {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
        }
        
        .clientes-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .cliente-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0,0,0,0.07);
            transition: all 0.3s;
        }
        
        .cliente-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .card-header {
            background: linear-gradient(135deg, #667eea, #764ba2);
            padding: 20px;
            color: white;
            cursor: pointer;
        }
        
        .cliente-foto {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 15px;
            overflow: hidden;
        }
        
        .cliente-foto img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .cliente-foto i {
            color: #667eea;
            font-size: 40px;
        }
        
        .cliente-nome {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .cliente-info {
            padding: 20px;
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 12px;
            color: #4b5563;
            font-size: 14px;
        }
        
        .info-item i {
            width: 20px;
            color: #667eea;
        }
        
        .card-actions {
            display: flex;
            gap: 10px;
            padding: 15px 20px;
            border-top: 1px solid #f3f4f6;
        }
        
        .btn-edit, .btn-delete {
            flex: 1;
            padding: 8px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .btn-edit {
            background: #e0e7ff;
            color: #4f46e5;
        }
        
        .btn-delete {
            background: #fee2e2;
            color: #dc2626;
        }
        
        .btn-edit:hover, .btn-delete:hover {
            transform: translateY(-1px);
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
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background: white;
            border-radius: 20px;
            max-width: 800px;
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
            background: none;
            border: none;
        }
        
        .modal-body {
            padding: 25px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 15px;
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
            font-family: inherit;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .foto-preview {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: #f3f4f6;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            overflow: hidden;
            cursor: pointer;
            border: 2px dashed #d1d5db;
        }
        
        .foto-preview:hover {
            border-color: #667eea;
        }
        
        .foto-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        
        .btn-secondary {
            background: #e5e7eb;
            color: #374151;
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }
        
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            padding: 12px 20px;
            border-radius: 8px;
            color: white;
            z-index: 9999;
            animation: slideInRight 0.3s ease;
        }
        
        .toast.success {
            background: #10b981;
        }
        
        .toast.error {
            background: #ef4444;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        .loading {
            text-align: center;
            padding: 50px;
            color: #9ca3af;
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
            .clientes-grid {
                grid-template-columns: 1fr;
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
                <span><?php echo $_SESSION['usuario_nome'] ?? 'Usuário'; ?></span>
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
                <input type="text" id="searchInput" placeholder="Buscar por nome, CPF/CNPJ ou email...">
                <i class="fas fa-search"></i>
            </div>
            
            <div id="clientesGrid" class="clientes-grid">
                <div class="loading">Carregando clientes...</div>
            </div>
        </div>
    </div>
    
    <!-- Modal Cliente -->
    <div id="clienteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Novo Cliente</h3>
                <button class="close-modal" onclick="closeModal('clienteModal')">&times;</button>
            </div>
            
            <form id="clienteForm">
                <div class="modal-body">
                    <input type="hidden" id="clienteId" name="id">
                    
                    <div style="text-align: center;">
                        <div class="foto-preview" onclick="document.getElementById('fotoInput').click()">
                            <img id="fotoPreview" src="https://via.placeholder.com/120?text=Foto" alt="Foto">
                        </div>
                        <input type="file" id="fotoInput" style="display: none;" accept="image/*">
                        <small>Clique para adicionar foto</small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome Completo *</label>
                            <input type="text" id="nome" name="nome" required>
                        </div>
                        <div class="form-group">
                            <label>Telefone</label>
                            <input type="text" id="telefone" name="telefone" placeholder="(00) 0000-0000">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Celular</label>
                            <input type="text" id="celular" name="celular" placeholder="(00) 00000-0000">
                        </div>
                        <div class="form-group">
                            <label>Data de Nascimento</label>
                            <input type="date" id="nascimento" name="nascimento">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Tipo de Pessoa</label>
                            <select id="tipo_pessoa" name="tipo_pessoa">
                                <option value="fisica">Física</option>
                                <option value="juridica">Jurídica</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>CPF/CNPJ</label>
                            <input type="text" id="cpf_cnpj" name="cpf_cnpj" placeholder="000.000.000-00">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>RG</label>
                            <input type="text" id="rg" name="rg" placeholder="Número do RG">
                        </div>
                        <div class="form-group">
                            <label>NIT / PIS</label>
                            <input type="text" id="nit_pis" name="nit_pis" placeholder="000.00000.00-0">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" id="email" name="email">
                        </div>
                        <div class="form-group">
                            <label>Senha Gov.br</label>
                            <input type="text" id="senha_gov" name="senha_gov">
                        </div>
                    </div>
                    
                    <h4 style="margin-top: 20px;">Endereço</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>CEP</label>
                            <input type="text" id="cep" name="cep" placeholder="00000-000" onblur="buscarCep()">
                        </div>
                        <div class="form-group">
                            <label>Rua</label>
                            <input type="text" id="endereco" name="endereco">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Número</label>
                            <input type="text" id="numero" name="numero">
                        </div>
                        <div class="form-group">
                            <label>Complemento</label>
                            <input type="text" id="complemento" name="complemento">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Bairro</label>
                            <input type="text" id="bairro" name="bairro">
                        </div>
                        <div class="form-group">
                            <label>Cidade</label>
                            <input type="text" id="cidade" name="cidade">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Estado</label>
                            <select id="estado" name="estado">
                                <option value="">Selecione</option>
                                <option value="AC">Acre</option>
                                <option value="AL">Alagoas</option>
                                <option value="AP">Amapá</option>
                                <option value="AM">Amazonas</option>
                                <option value="BA">Bahia</option>
                                <option value="CE">Ceará</option>
                                <option value="DF">Distrito Federal</option>
                                <option value="ES">Espírito Santo</option>
                                <option value="GO">Goiás</option>
                                <option value="MA">Maranhão</option>
                                <option value="MT">Mato Grosso</option>
                                <option value="MS">Mato Grosso do Sul</option>
                                <option value="MG">Minas Gerais</option>
                                <option value="PA">Pará</option>
                                <option value="PB">Paraíba</option>
                                <option value="PR">Paraná</option>
                                <option value="PE">Pernambuco</option>
                                <option value="PI">Piauí</option>
                                <option value="RJ">Rio de Janeiro</option>
                                <option value="RN">Rio Grande do Norte</option>
                                <option value="RS">Rio Grande do Sul</option>
                                <option value="RO">Rondônia</option>
                                <option value="RR">Roraima</option>
                                <option value="SC">Santa Catarina</option>
                                <option value="SP">São Paulo</option>
                                <option value="SE">Sergipe</option>
                                <option value="TO">Tocantins</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Profissão</label>
                            <input type="text" id="profissao" name="profissao">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nacionalidade</label>
                            <input type="text" id="nacionalidade" name="nacionalidade" placeholder="Brasileiro">
                        </div>
                        <div class="form-group">
                            <label>Estado Civil</label>
                            <select id="estado_civil" name="estado_civil">
                                <option value="">Selecione</option>
                                <option value="solteiro">Solteiro(a)</option>
                                <option value="casado">Casado(a)</option>
                                <option value="divorciado">Divorciado(a)</option>
                                <option value="viuvo">Viúvo(a)</option>
                                <option value="uniao_estavel">União Estável</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome do Pai</label>
                            <input type="text" id="nome_pai" name="nome_pai">
                        </div>
                        <div class="form-group">
                            <label>Nome da Mãe</label>
                            <input type="text" id="nome_mae" name="nome_mae">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Indicador Por</label>
                            <input type="text" id="indicador_por" name="indicador_por">
                        </div>
                        <div class="form-group">
                            <label>Visto Por</label>
                            <input type="text" id="visto_por" name="visto_por">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Resumo dos Fatos</label>
                        <textarea id="resumo_fatos" name="resumo_fatos" rows="3" placeholder="Informações relevantes sobre o cliente..."></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Observações</label>
                        <textarea id="observacoes" name="observacoes" rows="3" placeholder="Observações adicionais..."></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="padding: 20px 25px; border-top: 1px solid #e5e7eb; display: flex; gap: 10px; justify-content: flex-end;">
                    <button type="button" class="btn-secondary" onclick="closeModal('clienteModal')">Cancelar</button>
                    <button type="submit" class="btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        let currentFoto = '';
        
        function toggleSidebar() {
            const sidebar = document.querySelector('.sidebar');
            if (sidebar) {
                sidebar.classList.toggle('collapsed');
                localStorage.setItem('sidebarCollapsed', sidebar.classList.contains('collapsed'));
            }
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i> ${message}`;
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 3000);
        }
        
        function formatDate(date) {
            if (!date) return 'Não informada';
            return new Date(date).toLocaleDateString('pt-BR');
        }
        
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        function loadClientes(search = '') {
            const grid = document.getElementById('clientesGrid');
            grid.innerHTML = '<div class="loading">Carregando clientes...</div>';
            
            let url = 'api/clientes.php';
            if (search) url += '?search=' + encodeURIComponent(search);
            
            fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.error) {
                        grid.innerHTML = `<div class="loading">Erro: ${data.error}</div>`;
                        return;
                    }
                    
                    if (!Array.isArray(data)) {
                        grid.innerHTML = '<div class="loading">Erro: Dados inválidos</div>';
                        return;
                    }
                    
                    if (data.length === 0) {
                        grid.innerHTML = '<div style="text-align: center; padding: 50px;">Nenhum cliente encontrado</div>';
                        return;
                    }
                    
                    grid.innerHTML = data.map(cliente => `
                        <div class="cliente-card">
                            <div class="card-header" onclick="editCliente(${cliente.id})">
                                <div class="cliente-foto">
                                    ${cliente.foto && cliente.foto !== 'null' && cliente.foto !== '' ? 
                                        `<img src="${cliente.foto}" alt="${escapeHtml(cliente.nome)}">` : 
                                        `<i class="fas fa-user"></i>`
                                    }
                                </div>
                                <div class="cliente-nome">${escapeHtml(cliente.nome)}</div>
                                <small>${cliente.tipo_pessoa === 'fisica' ? 'Pessoa Física' : 'Pessoa Jurídica'}</small>
                            </div>
                            <div class="cliente-info">
                                <div class="info-item"><i class="fas fa-id-card"></i><span>${cliente.cpf_cnpj || 'Não informado'}</span></div>
                                <div class="info-item"><i class="fas fa-phone"></i><span>${cliente.celular || cliente.telefone || 'Não informado'}</span></div>
                                <div class="info-item"><i class="fas fa-envelope"></i><span>${cliente.email || 'Não informado'}</span></div>
                                <div class="info-item"><i class="fas fa-calendar"></i><span>${formatDate(cliente.nascimento)}</span></div>
                            </div>
                            <div class="card-actions">
                                <button class="btn-edit" onclick="editCliente(${cliente.id})"><i class="fas fa-edit"></i> Editar</button>
                                <button class="btn-delete" onclick="deleteCliente(${cliente.id})"><i class="fas fa-trash"></i> Excluir</button>
                            </div>
                        </div>
                    `).join('');
                })
                .catch(error => {
                    console.error('Erro:', error);
                    grid.innerHTML = '<div class="loading">Erro ao carregar clientes</div>';
                });
        }
        
        function openClienteModal() {
            document.getElementById('modalTitle').innerText = 'Novo Cliente';
            document.getElementById('clienteForm').reset();
            document.getElementById('clienteId').value = '';
            currentFoto = '';
            document.getElementById('fotoPreview').src = 'https://via.placeholder.com/120?text=Foto';
            document.getElementById('tipo_pessoa').value = 'fisica';
            document.getElementById('clienteModal').style.display = 'flex';
        }
        
        function editCliente(id) {
            fetch(`api/clientes.php?id=${id}`)
                .then(response => response.json())
                .then(cliente => {
                    document.getElementById('modalTitle').innerText = 'Editar Cliente';
                    document.getElementById('clienteId').value = cliente.id;
                    document.getElementById('nome').value = cliente.nome || '';
                    document.getElementById('telefone').value = cliente.telefone || '';
                    document.getElementById('celular').value = cliente.celular || '';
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
                    document.getElementById('observacoes').value = cliente.observacoes || '';
                    
                    if (cliente.foto && cliente.foto !== 'null' && cliente.foto !== '') {
                        currentFoto = cliente.foto;
                        document.getElementById('fotoPreview').src = cliente.foto;
                    } else {
                        currentFoto = '';
                        document.getElementById('fotoPreview').src = 'https://via.placeholder.com/120?text=Foto';
                    }
                    
                    document.getElementById('clienteModal').style.display = 'flex';
                })
                .catch(error => {
                    showToast('Erro ao carregar cliente', 'error');
                });
        }
        
        function deleteCliente(id) {
            if (confirm('Tem certeza que deseja excluir este cliente?')) {
                fetch(`api/clientes.php?id=${id}`, { method: 'DELETE' })
                    .then(response => response.json())
                    .then(result => {
                        if (result.success) {
                            showToast('Cliente excluído com sucesso!', 'success');
                            loadClientes(document.getElementById('searchInput').value);
                        } else {
                            showToast(result.error || 'Erro ao excluir', 'error');
                        }
                    })
                    .catch(error => {
                        showToast('Erro ao excluir cliente', 'error');
                    });
            }
        }
        
        document.getElementById('fotoInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const formData = new FormData();
                formData.append('foto', file);
                
                fetch('api/upload_foto.php', { method: 'POST', body: formData })
                    .then(response => response.json())
                    .then(result => {
                        if (result.success) {
                            currentFoto = result.filename;
                            document.getElementById('fotoPreview').src = currentFoto;
                            showToast('Foto enviada!', 'success');
                        } else {
                            showToast(result.error || 'Erro ao enviar foto', 'error');
                        }
                    })
                    .catch(error => {
                        showToast('Erro ao enviar foto', 'error');
                    });
            }
        });
        
        function buscarCep() {
            const cep = document.getElementById('cep').value.replace(/\D/g, '');
            if (cep.length === 8) {
                fetch(`https://viacep.com.br/ws/${cep}/json/`)
                    .then(response => response.json())
                    .then(data => {
                        if (!data.erro) {
                            document.getElementById('endereco').value = data.logradouro || '';
                            document.getElementById('bairro').value = data.bairro || '';
                            document.getElementById('cidade').value = data.localidade || '';
                            document.getElementById('estado').value = data.uf || '';
                        } else {
                            showToast('CEP não encontrado', 'error');
                        }
                    })
                    .catch(error => {
                        showToast('Erro ao buscar CEP', 'error');
                    });
            }
        }
        
        document.getElementById('clienteForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = {
                id: document.getElementById('clienteId').value || null,
                nome: document.getElementById('nome').value,
                telefone: document.getElementById('telefone').value,
                celular: document.getElementById('celular').value,
                nascimento: document.getElementById('nascimento').value,
                tipo_pessoa: document.getElementById('tipo_pessoa').value,
                cpf_cnpj: document.getElementById('cpf_cnpj').value,
                rg: document.getElementById('rg').value,
                nit_pis: document.getElementById('nit_pis').value,
                senha_gov: document.getElementById('senha_gov').value,
                foto: currentFoto,
                email: document.getElementById('email').value,
                cep: document.getElementById('cep').value,
                endereco: document.getElementById('endereco').value,
                numero: document.getElementById('numero').value,
                complemento: document.getElementById('complemento').value,
                bairro: document.getElementById('bairro').value,
                cidade: document.getElementById('cidade').value,
                estado: document.getElementById('estado').value,
                profissao: document.getElementById('profissao').value,
                nacionalidade: document.getElementById('nacionalidade').value,
                estado_civil: document.getElementById('estado_civil').value,
                nome_pai: document.getElementById('nome_pai').value,
                nome_mae: document.getElementById('nome_mae').value,
                indicador_por: document.getElementById('indicador_por').value,
                visto_por: document.getElementById('visto_por').value,
                resumo_fatos: document.getElementById('resumo_fatos').value,
                observacoes: document.getElementById('observacoes').value
            };
            
            fetch('api/clientes.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(formData)
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    showToast(result.message || 'Cliente salvo com sucesso!', 'success');
                    closeModal('clienteModal');
                    loadClientes(document.getElementById('searchInput').value);
                } else {
                    showToast(result.error || 'Erro ao salvar cliente', 'error');
                }
            })
            .catch(error => {
                console.error('Erro:', error);
                showToast('Erro ao salvar cliente', 'error');
            });
        });
        
        // Máscaras
        document.getElementById('celular')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 11) {
                value = value.replace(/^(\d{2})(\d{5})(\d{0,4})/, '($1) $2-$3');
            } else if (value.length >= 10) {
                value = value.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
            }
            e.target.value = value;
        });
        
        document.getElementById('cpf_cnpj')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length <= 11) {
                value = value.replace(/^(\d{3})(\d{3})(\d{3})(\d{0,2})/, '$1.$2.$3-$4');
            } else {
                value = value.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{0,2})/, '$1.$2.$3/$4-$5');
            }
            e.target.value = value;
        });
        
        document.getElementById('cep')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 5) {
                value = value.replace(/^(\d{5})(\d{0,3})/, '$1-$2');
            }
            e.target.value = value;
        });
        
        document.getElementById('telefone')?.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length >= 10) {
                value = value.replace(/^(\d{2})(\d{4})(\d{0,4})/, '($1) $2-$3');
            }
            e.target.value = value;
        });
        
        // Inicializar
        document.addEventListener('DOMContentLoaded', function() {
            loadClientes();
            
            const sidebar = document.querySelector('.sidebar');
            if (sidebar && localStorage.getItem('sidebarCollapsed') === 'true') {
                sidebar.classList.add('collapsed');
            }
        });
        
        document.getElementById('searchInput').addEventListener('input', function(e) {
            loadClientes(e.target.value);
        });
        
        window.onclick = function(event) {
            if (event.target.classList && event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        };
    </script>
</body>
</html>