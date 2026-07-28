<?php
declare(strict_types=1);
// ============================================================
// CONFIGURAÇÃO DE ERROS
// ============================================================
ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

session_start();

// ============================================================
// REQUISIÇÕES NECESSÁRIAS
// ============================================================
require_once '../config/database.php';
require_once '../config/auth.php';
if (file_exists(__DIR__ . '/../config/asaas.php')) {
    require_once __DIR__ . '/../config/asaas.php';
    require_once __DIR__ . '/../config/AsaasService.php';
}

// ============================================================
// VERIFICAÇÃO DE SEGURANÇA
// ============================================================
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit();
}

if (!requireLevel('admin')) {
    header('Location: ../dashboard.php');
    exit();
}

// ============================================================
// INICIALIZAÇÃO
// ============================================================
$db = Database::getConnection();
$message = '';
$error = '';

// ============================================================
// FUNÇÕES AUXILIARES
// ============================================================
function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function formatarData(?string $data): string {
    if (empty($data)) return '-';
    try {
        return date('d/m/Y H:i', strtotime($data));
    } catch (Exception $e) {
        return '-';
    }
}

function formatarCNPJ(?string $cnpj): string {
    if (empty($cnpj)) return '-';
    $cnpj = preg_replace('/\D/', '', $cnpj);
    if (strlen($cnpj) == 14) {
        return substr($cnpj, 0, 2) . '.' . substr($cnpj, 2, 3) . '.' . substr($cnpj, 5, 3) . '/' . substr($cnpj, 8, 4) . '-' . substr($cnpj, 12, 2);
    }
    return $cnpj;
}

// ============================================================
// 1. SALVAR ESCRITÓRIO (CRIAR OU EDITAR)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_office') {
    $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $nome = trim($_POST['nome'] ?? '');
    $cnpj = trim($_POST['cnpj'] ?? '');
    $telefone = trim($_POST['telefone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $endereco = trim($_POST['endereco'] ?? '');
    $status = (int)($_POST['status'] ?? 1);
    
    // Dados do usuário admin (se for criação e checkbox marcado)
    $criar_usuario = !$id && isset($_POST['criar_usuario']) && $_POST['criar_usuario'] === '1';
    $admin_nome = trim($_POST['admin_nome'] ?? '');
    $admin_email = trim($_POST['admin_email'] ?? '');
    $admin_senha = $_POST['admin_senha'] ?? '';
    $admin_telefone = trim($_POST['admin_telefone'] ?? '');
    $admin_cpf = preg_replace('/\D/', '', $_POST['admin_cpf'] ?? '');
    $plano_slug = $_POST['plano_slug'] ?? 'basico';
    
    $errors = [];
    if (!$nome) $errors[] = 'Nome do escritório é obrigatório.';
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail do escritório inválido.';
    
    // Validações do usuário admin
    if ($criar_usuario) {
        if (!$admin_nome) $errors[] = 'Nome do administrador é obrigatório.';
        if (!$admin_email || !filter_var($admin_email, FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail do administrador inválido.';
        if (strlen($admin_senha) < 6) $errors[] = 'Senha deve ter no mínimo 6 caracteres.';
        
        // Verificar se email já existe
        if ($admin_email) {
            $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
            $stmt->execute([$admin_email]);
            if ($stmt->fetch()) $errors[] = 'Este e-mail de administrador já está cadastrado.';
        }
        
        // Verificar CPF duplicado
        if ($admin_cpf) {
            $stmt = $db->prepare("SELECT id FROM usuarios WHERE cpf_cnpj = ? AND cpf_cnpj != ''");
            $stmt->execute([$admin_cpf]);
            if ($stmt->fetch()) $errors[] = 'Este CPF já está associado a outro usuário.';
        }
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            if ($id) {
                // UPDATE - Atualizar escritório existente
                $stmt = $db->prepare("
                    UPDATE escritorios 
                    SET nome = ?, cnpj = ?, telefone = ?, email = ?, endereco = ?, ativo = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([$nome, $cnpj ?: null, $telefone ?: null, $email ?: null, $endereco ?: null, $status, $id]);
                
                $db->commit();
                $message = '✅ Escritório atualizado com sucesso!';
                
            } else {
                // INSERT - Criar novo escritório
                $stmt = $db->prepare("
                    INSERT INTO escritorios (nome, cnpj, telefone, email, endereco, ativo, criado_por, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([$nome, $cnpj ?: null, $telefone ?: null, $email ?: null, $endereco ?: null, $status, $_SESSION['usuario_id']]);
                $escritorio_id = (int)$db->lastInsertId();
                
                // Criar usuário admin se solicitado
                $usuario_id = null;
                if ($criar_usuario) {
                    $hash = password_hash($admin_senha, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("
                        INSERT INTO usuarios 
                            (nome, email, senha, cargo, nivel_acesso, escritorio_id, 
                             plano_atual, ativo, cpf_cnpj, telefone, created_at, updated_at)
                        VALUES (?, ?, ?, 'advogado', 'admin', ?, ?, 1, ?, ?, NOW(), NOW())
                    ");
                    $stmt->execute([
                        $admin_nome, 
                        $admin_email, 
                        $hash, 
                        $escritorio_id, 
                        $plano_slug, 
                        $admin_cpf ?: null, 
                        $admin_telefone ?: null
                    ]);
                    $usuario_id = (int)$db->lastInsertId();
                }
                
                $db->commit();
                
                // Criar assinatura no Asaas (se disponível)
                $invoiceUrl = null;
                if ($usuario_id && class_exists('AsaasService')) {
                    try {
                        // Buscar ID do plano pelo slug
                        $stmt = $db->prepare("SELECT id, dias_vencimento FROM planos WHERE slug = ? AND ativo = 1 LIMIT 1");
                        $stmt->execute([$plano_slug]);
                        $plano = $stmt->fetch();
                        
                        if ($plano) {
                            $diasVenc = max(1, (int)($plano['dias_vencimento'] ?? 3));
                            $next_due = date('Y-m-d', strtotime("+{$diasVenc} days"));
                            
                            $service = new AsaasService();
                            $resultado = $service->criarAssinatura($usuario_id, $plano['id'], 'PIX', 'MONTHLY', $next_due);
                            $invoiceUrl = $resultado['invoiceUrl'] ?? null;
                        }
                    } catch (Throwable $ae) {
                        error_log('[Escritorios create Asaas] ' . $ae->getMessage());
                    }
                }
                
                $msg = "✅ Escritório \"{$nome}\" criado com sucesso!";
                if ($criar_usuario) {
                    $msg .= " Usuário admin: {$admin_email}";
                }
                if ($invoiceUrl) {
                    $msg .= " | <a href=\"{$invoiceUrl}\" target=\"_blank\" style=\"color:#059669;font-weight:700;\">📄 Link pagamento Asaas</a>";
                }
                $message = $msg;
            }
            
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = '❌ Erro ao salvar: ' . $e->getMessage();
        }
    } else {
        $error = '❌ ' . implode(' ', $errors);
    }
    
    header('Location: escritorios.php?msg=' . urlencode($message ?: $error));
    exit();
}

/// ============================================================
// 2. EXCLUIR ESCRITÓRIO
// ============================================================
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $escritorio_id = (int)$_GET['delete'];
    $usuario_atual_id = (int)$_SESSION['usuario_id'];
    
    $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
    $stmt->execute([$usuario_atual_id]);
    $meu_escritorio = $stmt->fetchColumn();
    
    if ($escritorio_id == $meu_escritorio) {
        $error = '❌ Você não pode excluir seu próprio escritório!';
    } else {
        $stmt = $db->prepare("SELECT nome FROM escritorios WHERE id = ?");
        $stmt->execute([$escritorio_id]);
        $escritorio = $stmt->fetch();
        
        if (!$escritorio) {
            $error = '❌ Escritório não encontrado!';
        } else {
            try {
                $db->beginTransaction();
                
                // DESABILITAR verificação de chaves estrangeiras
                $db->exec("SET FOREIGN_KEY_CHECKS = 0");
                
                $tabelas = [
                    'clientes', 'processos', 'financeiro', 'agenda',
                    'caixas', 'movimentacoes_caixa', 'contratos',
                    'modelos_peticao', 'recibos', 'promissorias',
                    'profissionais', 'fornecedores', 'avisos',
                    'notificacoes', 'logs_atividades', 'documentos',
                    'tarefas', 'prazos', 'feriados', 'honorarios',
                    'andamentos', 'assinaturas'
                ];
                
                $total_removidos = 0;
                foreach ($tabelas as $tabela) {
                    try {
                        $check = $db->query("SHOW TABLES LIKE '$tabela'");
                        if ($check->rowCount() > 0) {
                            // Verificar se a tabela tem coluna escritorio_id
                            $colCheck = $db->query("SHOW COLUMNS FROM `$tabela` LIKE 'escritorio_id'");
                            if ($colCheck->rowCount() > 0) {
                                $stmt = $db->prepare("DELETE FROM `$tabela` WHERE escritorio_id = ?");
                                $stmt->execute([$escritorio_id]);
                                $total_removidos += $stmt->rowCount();
                            }
                        }
                    } catch (Exception $e) {
                        continue;
                    }
                }
                
                // Remover usuários do escritório
                $stmt = $db->prepare("DELETE FROM usuarios WHERE escritorio_id = ?");
                $stmt->execute([$escritorio_id]);
                $usuarios_removidos = $stmt->rowCount();
                
                // Remover o escritório
                $stmt = $db->prepare("DELETE FROM escritorios WHERE id = ?");
                $stmt->execute([$escritorio_id]);
                
                // HABILITAR verificação de chaves estrangeiras novamente
                $db->exec("SET FOREIGN_KEY_CHECKS = 1");
                
                $db->commit();
                $message = "✅ Escritório \"{$escritorio['nome']}\" excluído! ($usuarios_removidos usuários, $total_removidos registros removidos)";
            } catch (Exception $e) {
                // Garantir que FKs sejam reabilitadas mesmo em caso de erro
                $db->exec("SET FOREIGN_KEY_CHECKS = 1");
                if ($db->inTransaction()) $db->rollBack();
                $error = '❌ Erro ao excluir escritório: ' . $e->getMessage();
            }
        }
    }
    
    header('Location: escritorios.php?msg=' . urlencode($message ?: $error));
    exit();
}

// ============================================================
// 3. ALTERNAR STATUS DO ESCRITÓRIO
// ============================================================
if (isset($_GET['toggle_status']) && is_numeric($_GET['toggle_status'])) {
    $id = (int)$_GET['toggle_status'];
    
    $stmt = $db->prepare("SELECT ativo FROM escritorios WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();
    $novo_status = $current ? 0 : 1;
    
    $stmt = $db->prepare("UPDATE escritorios SET ativo = ? WHERE id = ?");
    $stmt->execute([$novo_status, $id]);
    
    $message = $novo_status ? '✅ Escritório ativado!' : '⚠️ Escritório desativado!';
    header('Location: escritorios.php?msg=' . urlencode($message));
    exit();
}

// ============================================================
// 4. ADICIONAR CAMPO 'ativo' SE NÃO EXISTIR
// ============================================================
try {
    $check = $db->query("SHOW COLUMNS FROM escritorios LIKE 'ativo'");
    if ($check->rowCount() == 0) {
        $db->exec("ALTER TABLE escritorios ADD COLUMN ativo TINYINT(1) DEFAULT 1 AFTER endereco");
    }
} catch (Exception $e) {
    // Campo já existe ou erro ignorado
}

// ============================================================
// 5. BUSCA E PAGINAÇÃO
// ============================================================
$search = $_GET['search'] ?? '';
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

$where = "";
$params = [];

if ($search) {
    $where = "WHERE e.nome LIKE ? OR e.email LIKE ? OR e.cnpj LIKE ?";
    $params = ["%{$search}%", "%{$search}%", "%{$search}%"];
}

$sql = "
    SELECT 
        e.*,
        COUNT(DISTINCT u.id) as total_usuarios,
        COUNT(DISTINCT c.id) as total_clientes,
        COUNT(DISTINCT p.id) as total_processos,
        u_owner.nome as criado_por_nome
    FROM escritorios e
    LEFT JOIN usuarios u ON u.escritorio_id = e.id
    LEFT JOIN clientes c ON c.escritorio_id = e.id
    LEFT JOIN processos p ON p.escritorio_id = e.id
    LEFT JOIN usuarios u_owner ON u_owner.id = e.criado_por
    {$where}
    GROUP BY e.id
    ORDER BY e.created_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
$allParams = array_merge($params, [$limit, $offset]);
$stmt->execute($allParams);
$escritorios = $stmt->fetchAll();

// Total para paginação
$countSql = "SELECT COUNT(*) FROM escritorios e {$where}";
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$total = $countStmt->fetchColumn();
$total_pages = ceil($total / $limit);

// ============================================================
// 6. BUSCAR PLANOS DISPONÍVEIS
// ============================================================
$planos_disponiveis = [];
try {
    $planos_disponiveis = $db->query("SELECT id, nome, slug, valor_mensal FROM planos WHERE ativo = 1 ORDER BY valor_mensal ASC")->fetchAll();
} catch (Throwable $e) {
    $planos_disponiveis = [
        ['id' => 1, 'nome' => 'Básico', 'slug' => 'basico', 'valor_mensal' => 49.90],
        ['id' => 2, 'nome' => 'Profissional', 'slug' => 'pro', 'valor_mensal' => 99.90],
        ['id' => 3, 'nome' => 'Enterprise', 'slug' => 'enterprise', 'valor_mensal' => 199.90],
    ];
}

// ============================================================
// 7. DADOS PARA EDIÇÃO
// ============================================================
$edit_office = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM escritorios WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_office = $stmt->fetch();
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Escritórios | AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', sans-serif;
            background: #f3f4f6;
            overflow-x: hidden;
        }

        .admin-wrapper {
            display: flex;
            min-height: 100vh;
        }

        .main-content {
            flex: 1;
            margin-left: 280px;
            min-height: 100vh;
            padding: 30px;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Cards */
        .card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .card-header h1 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            color: #1f2937;
        }

        .card-header h1 i { color: #667eea; }

        /* Estatísticas */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            border-radius: 15px;
        }

        .stat-card h3 {
            font-size: 0.85rem;
            opacity: 0.9;
            margin-bottom: 8px;
        }

        .stat-card .value {
            font-size: 2rem;
            font-weight: 700;
        }

        /* Botões */
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            transition: all 0.2s;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.3);
        }

        .btn-danger { background: #ef4444; color: white; }
        .btn-danger:hover { background: #dc2626; }
        .btn-success { background: #10b981; color: white; }
        .btn-success:hover { background: #059669; }
        .btn-warning { background: #f59e0b; color: white; }
        .btn-warning:hover { background: #d97706; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        .btn-sm { padding: 4px 10px; font-size: 0.75rem; }

        /* Barra de busca */
        .search-bar {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .search-bar input {
            flex: 1;
            padding: 10px 15px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .search-bar input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }

        /* Mensagens */
        .message {
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .message.success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }

        .message.error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        /* Tabela */
        .table-container {
            background: white;
            border-radius: 20px;
            overflow-x: auto;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
        }

        th, td {
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }

        th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
            font-size: 0.85rem;
            text-transform: uppercase;
        }

        tr:hover { background: #f9fafb; }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-active { background: #d1fae5; color: #059669; }
        .badge-inactive { background: #fee2e2; color: #dc2626; }
        .badge-info { background: #e0e7ff; color: #4f46e5; }

        .actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* Paginação */
        .pagination {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin-top: 25px;
            flex-wrap: wrap;
        }

        .pagination a, .pagination span {
            padding: 8px 14px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            text-decoration: none;
            color: #374151;
            background: white;
            transition: all 0.2s;
        }

        .pagination a:hover {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .pagination .active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal.active { display: flex; }

        .modal-content {
            background: white;
            border-radius: 24px;
            width: 100%;
            max-width: 650px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalFadeIn 0.3s ease;
        }

        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            padding: 20px 25px;
            border-bottom: 1px solid #e5e7eb;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 24px 24px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 1.5rem;
            cursor: pointer;
        }

        .modal-body { padding: 25px; }

        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .form-group { margin-bottom: 20px; }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
            font-size: 0.85rem;
        }

        .form-group input, 
        .form-group select, 
        .form-group textarea {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 0.9rem;
            transition: all 0.2s;
            font-family: 'Inter', sans-serif;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 80px;
        }

        .form-group input:focus, 
        .form-group select:focus, 
        .form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        /* Checkbox customizado */
        .checkbox-wrapper {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 15px;
            background: #f0fdf4;
            border: 2px solid #bbf7d0;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .checkbox-wrapper:hover {
            background: #dcfce7;
            border-color: #86efac;
        }

        .checkbox-wrapper input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .checkbox-wrapper .checkbox-label {
            font-weight: 600;
            color: #15803d;
            cursor: pointer;
        }

        /* Seção de usuário admin */
        .admin-section {
            margin-top: 20px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
            border: 2px dashed #cbd5e1;
            display: none;
        }

        .admin-section.visible {
            display: block;
            border-color: #667eea;
            background: #f0f4ff;
        }

        .section-title {
            font-size: 0.85rem;
            font-weight: 700;
            color: #4f46e5;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .input-password {
            position: relative;
        }

        .input-password input {
            padding-right: 45px;
        }

        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #9ca3af;
            font-size: 1.1rem;
        }

        /* Responsivo */
        @media (max-width: 1024px) {
            .main-content {
                margin-left: 80px;
                padding: 20px;
            }
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
            .card-header { flex-direction: column; align-items: flex-start; }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/../sidebar.php'; ?>

        <main class="main-content">
            <div class="container">
                <div class="card">
                    <div class="card-header">
                        <h1>
                            <i class="fas fa-building"></i>
                            Gerenciar Escritórios
                        </h1>
                        <div style="display: flex; gap: 10px;">
                            <a href="users.php" class="btn btn-secondary">
                                <i class="fas fa-users"></i> Usuários
                            </a>
                            <button class="btn btn-primary" onclick="openCreateModal()">
                                <i class="fas fa-plus"></i> Novo Escritório
                            </button>
                        </div>
                    </div>

                    <!-- Mensagens -->
                    <?php if (isset($_GET['msg']) && !empty($_GET['msg'])): ?>
                        <div class="message <?= strpos($_GET['msg'], '✅') !== false ? 'success' : 'error' ?>">
                            <i class="fas <?= strpos($_GET['msg'], '✅') !== false ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i>
                            <?= $_GET['msg'] ?>
                        </div>
                    <?php endif; ?>

                    <!-- Estatísticas -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <h3><i class="fas fa-building"></i> Total Escritórios</h3>
                            <div class="value"><?= $total ?></div>
                        </div>
                        <div class="stat-card" style="background: linear-gradient(135deg, #10b981, #059669);">
                            <h3><i class="fas fa-check-circle"></i> Ativos</h3>
                            <div class="value">
                                <?php
                                $stmt = $db->query("SELECT COUNT(*) FROM escritorios WHERE ativo = 1 OR ativo IS NULL");
                                echo $stmt->fetchColumn();
                                ?>
                            </div>
                        </div>
                        <div class="stat-card" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                            <h3><i class="fas fa-users"></i> Total Usuários</h3>
                            <div class="value">
                                <?php
                                $stmt = $db->query("SELECT COUNT(*) FROM usuarios");
                                echo $stmt->fetchColumn();
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- Busca -->
                    <form class="search-bar" method="GET">
                        <input type="text" name="search" placeholder="🔍 Buscar por nome, email ou CNPJ..." value="<?= e($search) ?>">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Buscar
                        </button>
                        <?php if ($search): ?>
                            <a href="escritorios.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Limpar
                            </a>
                        <?php endif; ?>
                    </form>

                    <!-- Tabela de Escritórios -->
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Escritório</th>
                                    <th>CNPJ</th>
                                    <th>Contato</th>
                                    <th>Usuários</th>
                                    <th>Clientes</th>
                                    <th>Processos</th>
                                    <th>Status</th>
                                    <th>Criado em</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($escritorios)): ?>
                                    <tr>
                                        <td colspan="10" style="text-align: center; padding: 60px;">
                                            <i class="fas fa-building" style="font-size: 48px; color: #d1d5db; margin-bottom: 15px;"></i>
                                            <p>Nenhum escritório encontrado</p>
                                            <button class="btn btn-primary" style="margin-top: 15px;" onclick="openCreateModal()">
                                                <i class="fas fa-plus"></i> Criar primeiro escritório
                                            </button>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($escritorios as $esc): ?>
                                    <tr>
                                        <td><strong>#<?= $esc['id'] ?></strong></td>
                                        <td>
                                            <strong><?= e($esc['nome']) ?></strong>
                                            <?php if ($esc['id'] == ($_SESSION['escritorio_id'] ?? 0)): ?>
                                                <span class="badge badge-info" style="margin-left: 8px;">Seu</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= formatarCNPJ($esc['cnpj']) ?></td>
                                        <td>
                                            <?php if ($esc['email']): ?>
                                                <div><i class="fas fa-envelope" style="color: #9ca3af; margin-right: 4px;"></i> <?= e($esc['email']) ?></div>
                                            <?php endif; ?>
                                            <?php if ($esc['telefone']): ?>
                                                <div><i class="fas fa-phone" style="color: #9ca3af; margin-right: 4px;"></i> <?= e($esc['telefone']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-info">
                                                <i class="fas fa-users"></i> <?= $esc['total_usuarios'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge" style="background: #e0e7ff; color: #4f46e5;">
                                                <i class="fas fa-user-tie"></i> <?= $esc['total_clientes'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge" style="background: #fef3c7; color: #92400e;">
                                                <i class="fas fa-balance-scale"></i> <?= $esc['total_processos'] ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($esc['ativo'] ?? 1): ?>
                                                <span class="badge badge-active">Ativo</span>
                                            <?php else: ?>
                                                <span class="badge badge-inactive">Inativo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= formatarData($esc['created_at']) ?></td>
                                        <td class="actions">
                                            <button class="btn btn-primary btn-sm" 
                                                onclick="openEditModal(<?= $esc['id'] ?>, '<?= e($esc['nome']) ?>', '<?= e($esc['cnpj'] ?? '') ?>', '<?= e($esc['telefone'] ?? '') ?>', '<?= e($esc['email'] ?? '') ?>', '<?= e($esc['endereco'] ?? '') ?>', <?= $esc['ativo'] ?? 1 ?>)"
                                                title="Editar">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <a href="?toggle_status=<?= $esc['id'] ?>" class="btn btn-warning btn-sm" title="<?= ($esc['ativo'] ?? 1) ? 'Desativar' : 'Ativar' ?>">
                                                <i class="fas fa-power-off"></i>
                                            </a>
                                            <a href="users.php?escritorio_id=<?= $esc['id'] ?>" class="btn btn-secondary btn-sm" title="Ver Usuários">
                                                <i class="fas fa-users"></i>
                                            </a>
                                            <?php if ($esc['id'] != ($_SESSION['escritorio_id'] ?? 0)): ?>
                                                <a href="?delete=<?= $esc['id'] ?>" class="btn btn-danger btn-sm" title="Excluir Escritório" 
                                                   onclick="return confirm('⚠️ ATENÇÃO! Isso excluirá TODOS os dados deste escritório (usuários, clientes, processos, etc). Tem certeza?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginação -->
                    <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php if ($page > 1): ?>
                                <a href="?page=<?= $page-1 ?><?= $search ? '&search='.urlencode($search) : '' ?>">
                                    <i class="fas fa-chevron-left"></i> Anterior
                                </a>
                            <?php endif; ?>
                            
                            <?php
                            $start = max(1, $page - 2);
                            $end = min($total_pages, $page + 2);
                            for ($i = $start; $i <= $end; $i++):
                            ?>
                                <a href="?page=<?= $i ?><?= $search ? '&search='.urlencode($search) : '' ?>" class="<?= $i === $page ? 'active' : '' ?>">
                                    <?= $i ?>
                                </a>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="?page=<?= $page+1 ?><?= $search ? '&search='.urlencode($search) : '' ?>">
                                    Próximo <i class="fas fa-chevron-right"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- =========================================================== -->
    <!-- MODAL: Criar/Editar Escritório -->
    <!-- =========================================================== -->
    <div id="modal-office" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modal-title">
                    <i class="fas fa-building"></i> 
                    <span id="modal-title-text">Novo Escritório</span>
                </h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" action="escritorios.php" id="form-office">
                <div class="modal-body">
                    <input type="hidden" name="action" value="save_office">
                    <input type="hidden" name="id" id="office_id">
                    
                    <!-- DADOS DO ESCRITÓRIO -->
                    <p style="font-size:.75rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px">
                        <i class="fas fa-building"></i> Dados do Escritório
                    </p>

                    <div class="form-row">
                        <div class="form-group">
                            <label>Nome do Escritório *</label>
                            <input type="text" name="nome" id="office_nome" required placeholder="Ex: Silva & Associados">
                        </div>
                        <div class="form-group">
                            <label>CNPJ</label>
                            <input type="text" name="cnpj" id="office_cnpj" placeholder="00.000.000/0001-00" maxlength="18">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label>E-mail</label>
                            <input type="email" name="email" id="office_email" placeholder="contato@escritorio.com.br">
                        </div>
                        <div class="form-group">
                            <label>Telefone</label>
                            <input type="text" name="telefone" id="office_telefone" placeholder="(00) 00000-0000">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Endereço</label>
                        <textarea name="endereco" id="office_endereco" placeholder="Rua, número, bairro, cidade - UF"></textarea>
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" id="office_status">
                            <option value="1">✅ Ativo</option>
                            <option value="0">❌ Inativo</option>
                        </select>
                    </div>

                    <!-- CHECKBOX: CRIAR USUÁRIO ADMIN -->
                    <div id="section-checkbox" style="margin-top: 20px;">
                        <label class="checkbox-wrapper" for="criar_usuario">
                            <input type="checkbox" name="criar_usuario" id="criar_usuario" value="1" onchange="toggleAdminSection()">
                            <span class="checkbox-label">
                                <i class="fas fa-user-plus"></i> Criar usuário administrador para este escritório
                            </span>
                        </label>
                    </div>

                    <!-- SEÇÃO: DADOS DO USUÁRIO ADMIN -->
                    <div id="admin-section" class="admin-section">
                        <div class="section-title">
                            <i class="fas fa-user-tie"></i> Dados do Administrador
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>Nome Completo *</label>
                                <input type="text" name="admin_nome" id="admin_nome" placeholder="Nome do responsável">
                            </div>
                            <div class="form-group">
                                <label>E-mail de Acesso *</label>
                                <input type="email" name="admin_email" id="admin_email" placeholder="admin@escritorio.com">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group input-password">
                                <label>Senha *</label>
                                <input type="password" name="admin_senha" id="admin_senha" placeholder="Mínimo 6 caracteres">
                                <button type="button" class="toggle-password" onclick="togglePassword('admin_senha')">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <div class="form-group">
                                <label>CPF</label>
                                <input type="text" name="admin_cpf" id="admin_cpf" placeholder="000.000.000-00" maxlength="14">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label>Telefone / WhatsApp</label>
                                <input type="tel" name="admin_telefone" id="admin_telefone" placeholder="(00) 00000-0000">
                            </div>
                            <div class="form-group">
                                <label>Plano *</label>
                                <select name="plano_slug" id="plano_slug">
                                    <?php foreach ($planos_disponiveis as $plano): ?>
                                        <option value="<?= $plano['slug'] ?>">
                                            <?= $plano['nome'] ?> — R$ <?= number_format((float)$plano['valor_mensal'], 2, ',', '.') ?>/mês
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div style="padding:12px 16px;background:#f0fdf4;border-radius:10px;border:1px solid #bbf7d0;font-size:.83rem;color:#15803d;margin-top:8px">
                            <i class="fas fa-info-circle"></i>
                            O usuário será criado como <strong>Administrador do Escritório</strong> e terá acesso imediato ao sistema.
                            <?php if (class_exists('AsaasService')): ?>
                                A cobrança será gerada automaticamente via Asaas.
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal()">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="btn-save">
                        <i class="fas fa-save"></i> Salvar Escritório
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ============================================================
        // MÁSCARA CNPJ
        // ============================================================
        const cnpjInput = document.getElementById('office_cnpj');
        if (cnpjInput) {
            cnpjInput.addEventListener('input', function() {
                let v = this.value.replace(/\D/g, '');
                if (v.length <= 14) {
                    v = v.replace(/^(\d{2})(\d)/, '$1.$2');
                    v = v.replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3');
                    v = v.replace(/\.(\d{3})(\d)/, '.$1/$2');
                    v = v.replace(/(\d{4})(\d)/, '$1-$2');
                }
                this.value = v;
            });
        }

        // ============================================================
        // MÁSCARA CPF
        // ============================================================
        const cpfInput = document.getElementById('admin_cpf');
        if (cpfInput) {
            cpfInput.addEventListener('input', function() {
                let v = this.value.replace(/\D/g, '');
                if (v.length <= 11) {
                    v = v.replace(/(\d{3})(\d)/, '$1.$2');
                    v = v.replace(/(\d{3})(\d)/, '$1.$2');
                    v = v.replace(/(\d{3})(\d{1,2})$/, '$1-$2');
                }
                this.value = v;
            });
        }

        // ============================================================
        // TOGGLE SEÇÃO ADMIN
        // ============================================================
        function toggleAdminSection() {
            const checkbox = document.getElementById('criar_usuario');
            const section = document.getElementById('admin-section');
            const sectionCheckbox = document.getElementById('section-checkbox');
            
            if (checkbox.checked) {
                section.classList.add('visible');
                // Tornar campos obrigatórios
                document.getElementById('admin_nome').setAttribute('required', 'required');
                document.getElementById('admin_email').setAttribute('required', 'required');
                document.getElementById('admin_senha').setAttribute('required', 'required');
            } else {
                section.classList.remove('visible');
                // Remover obrigatoriedade
                document.getElementById('admin_nome').removeAttribute('required');
                document.getElementById('admin_email').removeAttribute('required');
                document.getElementById('admin_senha').removeAttribute('required');
            }
        }

        // ============================================================
        // TOGGLE SENHA
        // ============================================================
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const icon = input.parentElement.querySelector('.toggle-password i');
            
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        }

        // ============================================================
        // MODAL: CRIAR
        // ============================================================
        function openCreateModal() {
            document.getElementById('modal-title-text').textContent = 'Novo Escritório';
            document.getElementById('office_id').value = '';
            document.getElementById('office_nome').value = '';
            document.getElementById('office_cnpj').value = '';
            document.getElementById('office_email').value = '';
            document.getElementById('office_telefone').value = '';
            document.getElementById('office_endereco').value = '';
            document.getElementById('office_status').value = '1';
            
            // Resetar seção admin
            document.getElementById('criar_usuario').checked = false;
            document.getElementById('admin_nome').value = '';
            document.getElementById('admin_email').value = '';
            document.getElementById('admin_senha').value = '';
            document.getElementById('admin_cpf').value = '';
            document.getElementById('admin_telefone').value = '';
            document.getElementById('admin-section').classList.remove('visible');
            document.getElementById('section-checkbox').style.display = 'block';
            
            document.getElementById('modal-office').classList.add('active');
        }

        // ============================================================
        // MODAL: EDITAR (sem seção de usuário)
        // ============================================================
        function openEditModal(id, nome, cnpj, telefone, email, endereco, status) {
            document.getElementById('modal-title-text').textContent = 'Editar Escritório';
            document.getElementById('office_id').value = id;
            document.getElementById('office_nome').value = nome;
            document.getElementById('office_cnpj').value = cnpj;
            document.getElementById('office_email').value = email;
            document.getElementById('office_telefone').value = telefone;
            document.getElementById('office_endereco').value = endereco;
            document.getElementById('office_status').value = status;
            
            // Esconder seção de criação de usuário na edição
            document.getElementById('section-checkbox').style.display = 'none';
            document.getElementById('admin-section').classList.remove('visible');
            document.getElementById('criar_usuario').checked = false;
            
            document.getElementById('modal-office').classList.add('active');
        }

        // ============================================================
        // FECHAR MODAL
        // ============================================================
        function closeModal() {
            document.getElementById('modal-office').classList.remove('active');
        }

        // Fechar ao clicar fora
        document.getElementById('modal-office').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });

        // Fechar com ESC
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeModal();
        });

        // ============================================================
        // VALIDAÇÃO DO FORMULÁRIO
        // ============================================================
        document.getElementById('form-office').addEventListener('submit', function(e) {
            const criarUsuario = document.getElementById('criar_usuario').checked;
            
            if (criarUsuario) {
                const adminNome = document.getElementById('admin_nome').value.trim();
                const adminEmail = document.getElementById('admin_email').value.trim();
                const adminSenha = document.getElementById('admin_senha').value;
                
                let errors = [];
                if (!adminNome) errors.push('Nome do administrador é obrigatório');
                if (!adminEmail) errors.push('E-mail do administrador é obrigatório');
                if (adminSenha.length < 6) errors.push('Senha deve ter no mínimo 6 caracteres');
                
                if (errors.length > 0) {
                    e.preventDefault();
                    alert('❌ ' + errors.join('\n'));
                    return false;
                }
            }
            
            // Mostrar loading
            const btn = document.getElementById('btn-save');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
        });
    </script>
</body>
</html>