<?php
declare(strict_types=1);
// ============================================================
// CONFIGURAÇÃO DE ERROS (sem exibir no HTML)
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
        return date('d/m/Y', strtotime($data));
    } catch (Exception $e) {
        return '-';
    }
}

// ============================================================
// 1. DELETAR USUÁRIO
// ============================================================
if (isset($_GET['delete_user']) && is_numeric($_GET['delete_user'])) {
    $id = (int) $_GET['delete_user'];
    $usuario_atual = (int) ($_SESSION['usuario_id'] ?? 0);
    
    if ($id === $usuario_atual) {
        $error = '❌ Você não pode excluir sua própria conta!';
    } else {
        try {
            $stmt = $db->prepare("DELETE FROM usuarios WHERE id = ?");
            $stmt->execute([$id]);
            $message = '✅ Usuário excluído com sucesso!';
        } catch (PDOException $e) {
            $error = '❌ Erro ao excluir usuário: ' . $e->getMessage();
        }
    }
    header('Location: users.php?msg=' . urlencode($message ?: $error));
    exit();
}

// ============================================================
// 2. DELETAR ESCRITÓRIO COMPLETO
// ============================================================
if (isset($_GET['delete_office']) && is_numeric($_GET['delete_office'])) {
    $escritorio_id = (int) $_GET['delete_office'];
    $usuario_atual_id = (int) ($_SESSION['usuario_id'] ?? 0);
    
    // Verificar escritório do usuário atual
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
                
                // Todas as tabelas que dependem do escritório
                $tabelas = [
                    'clientes', 'processos', 'financeiro', 'agenda',
                    'caixas', 'movimentacoes_caixa', 'contratos',
                    'modelos_peticao', 'recibos', 'promissorias',
                    'profissionais', 'fornecedores', 'avisos',
                    'notificacoes', 'logs_atividades'
                ];
                
                $total_removidos = 0;
                foreach ($tabelas as $tabela) {
                    $check = $db->query("SHOW TABLES LIKE '$tabela'");
                    if ($check->rowCount() > 0) {
                        $stmt = $db->prepare("DELETE FROM $tabela WHERE escritorio_id = ?");
                        $stmt->execute([$escritorio_id]);
                        $total_removidos += $stmt->rowCount();
                    }
                }
                
                // Remover usuários do escritório
                $stmt = $db->prepare("DELETE FROM usuarios WHERE escritorio_id = ?");
                $stmt->execute([$escritorio_id]);
                $usuarios_removidos = $stmt->rowCount();
                
                // Remover o escritório
                $stmt = $db->prepare("DELETE FROM escritorios WHERE id = ?");
                $stmt->execute([$escritorio_id]);
                
                $db->commit();
                $message = "✅ Escritório \"{$escritorio['nome']}\" removido! ($usuarios_removidos usuários, $total_removidos registros)";
            } catch (Exception $e) {
                $db->rollBack();
                $error = '❌ Erro ao excluir escritório: ' . $e->getMessage();
            }
        }
    }
    header('Location: users.php?msg=' . urlencode($message ?: $error));
    exit();
}

// ============================================================
// 3. ATIVAR/DESATIVAR USUÁRIO
// ============================================================
if (isset($_GET['toggle_active']) && is_numeric($_GET['toggle_active'])) {
    $id = (int) $_GET['toggle_active'];
    $stmt = $db->prepare("SELECT ativo FROM usuarios WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetchColumn();
    $novo_status = $current ? 0 : 1;
    
    $stmt = $db->prepare("UPDATE usuarios SET ativo = ? WHERE id = ?");
    $stmt->execute([$novo_status, $id]);
    $message = '✅ Status atualizado!';
    header('Location: users.php?msg=' . urlencode($message));
    exit();
}

// ============================================================
// 4. ALTERAR SENHA
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $id = (int) ($_POST['user_id'] ?? 0);
    $nova_senha = $_POST['nova_senha'] ?? '';
    
    if (strlen($nova_senha) < 6) {
        $error = '❌ A senha deve ter no mínimo 6 caracteres!';
    } else {
        $stmt = $db->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
        $stmt->execute([password_hash($nova_senha, PASSWORD_DEFAULT), $id]);
        $message = '✅ Senha alterada com sucesso!';
    }
    header('Location: users.php?msg=' . urlencode($message ?: $error));
    exit();
}

// ============================================================
// 5. ALTERAR PLANO
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_plan') {
    $id = (int) ($_POST['user_id'] ?? 0);
    $plano = $_POST['plano'] ?? 'basico';
    $planos_validos = ['basico', 'pro', 'enterprise'];
    
    if (in_array($plano, $planos_validos)) {
        $stmt = $db->prepare("UPDATE usuarios SET plano_atual = ? WHERE id = ?");
        $stmt->execute([$plano, $id]);
        $message = '✅ Plano atualizado!';
    } else {
        $error = '❌ Plano inválido!';
    }
    header('Location: users.php?msg=' . urlencode($message ?: $error));
    exit();
}

// ============================================================
// 6. ALTERAR TIPO/NÍVEL
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_type') {
    $id = (int) ($_POST['user_id'] ?? 0);
    $tipo = $_POST['tipo'] ?? 'advogado';
    $tipos_validos = ['advogado', 'assistente', 'admin', 'escritorio'];
    
    if (in_array($tipo, $tipos_validos)) {
        // Nível só pode ser alterado por Super Admin
        $nivel = $_SESSION['nivel_acesso'] === 'superadmin' 
            ? ($_POST['nivel_acesso'] ?? 'usuario') 
            : 'usuario';
        
        $stmt = $db->prepare("UPDATE usuarios SET cargo = ?, nivel_acesso = ? WHERE id = ?");
        $stmt->execute([$tipo, $nivel, $id]);
        $message = '✅ Tipo alterado com sucesso!';
    } else {
        $error = '❌ Tipo inválido!';
    }
    header('Location: users.php?msg=' . urlencode($message ?: $error));
    exit();
}

// ============================================================
// 7. CRIAR NOVO ESCRITÓRIO (admin + escritório + assinatura Asaas)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'create') {
    $nome        = trim($_POST['nome']  ?? '');
    $email       = trim($_POST['email'] ?? '');
    $senha       = $_POST['senha']      ?? '';
    $telefone    = trim($_POST['telefone'] ?? '');
    $cpf_cnpj    = preg_replace('/\D/', '', $_POST['cpf_cnpj'] ?? '');

    // Escritório
    $esc_nome     = trim($_POST['escritorio_nome']     ?? '');
    $esc_cnpj     = trim($_POST['escritorio_cnpj']     ?? '');
    $esc_telefone = trim($_POST['escritorio_telefone'] ?? '');
    $esc_email    = trim($_POST['escritorio_email']    ?? $email);

    // Plano e cobrança
    $plano_id     = (int)($_POST['plano_id']     ?? 0);
    $billing_type = strtoupper($_POST['billing_type'] ?? 'PIX');
    $next_due     = $_POST['next_due_date'] ?? date('Y-m-d', strtotime('+1 day'));

    $errors = [];
    if (!$nome)              $errors[] = 'Nome obrigatório.';
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'E-mail inválido.';
    if (strlen($senha) < 6)  $errors[] = 'Senha deve ter no mínimo 6 caracteres.';
    if (!$esc_nome)          $errors[] = 'Nome do escritório obrigatório.';
    if (!$plano_id)          $errors[] = 'Selecione um plano.';

    if (empty($errors)) {
        // Verifica e-mail duplicado
        $st = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
        $st->execute([$email]);
        if ($st->fetch()) $errors[] = 'Este e-mail já está cadastrado.';

        // Verifica CPF/CNPJ duplicado (se informado)
        if (empty($errors) && $cpf_cnpj) {
            $st2 = $db->prepare("SELECT id FROM usuarios WHERE cpf_cnpj = ? AND cpf_cnpj != ''");
            $st2->execute([$cpf_cnpj]);
            if ($st2->fetch()) $errors[] = 'Este CPF/CNPJ já está associado a outro usuário.';
        }
    }

    if (empty($errors)) {
        try {
            $db->beginTransaction();

            // 1. Cria escritório
            $st = $db->prepare("INSERT INTO escritorios (nome, cnpj, telefone, email, created_at) VALUES (?,?,?,?,NOW())");
            $st->execute([$esc_nome, $esc_cnpj ?: null, $esc_telefone ?: null, $esc_email]);
            $escritorio_id = (int)$db->lastInsertId();

            // 2. Busca slug do plano
            $stP = $db->prepare("SELECT slug FROM planos WHERE id = ? AND ativo = 1");
            $stP->execute([$plano_id]);
            $plano = $stP->fetch();
            if (!$plano) throw new RuntimeException("Plano inválido.");

            // 3. Cria usuário admin ATIVO (já pago pelo superadmin — ativação imediata)
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $st2  = $db->prepare("
                INSERT INTO usuarios
                    (nome, email, senha, cargo, nivel_acesso, escritorio_id,
                     plano_atual, ativo, cpf_cnpj, telefone, created_at, updated_at)
                VALUES (?,?,?,'advogado','admin',?,?,1,?,?,NOW(),NOW())
            ");
            $st2->execute([$nome, $email, $hash, $escritorio_id, $plano['slug'], $cpf_cnpj ?: null, $telefone ?: null]);
            $usuario_id = (int)$db->lastInsertId();

            $db->commit();

            // 4. Cria assinatura no Asaas (fora da transação)
            $invoiceUrl = null;
            $asaasId    = null;
            if (class_exists('AsaasService')) {
                try {
                    // Calcula next_due com dias_vencimento do plano
                    $stDias = $db->prepare("SELECT COALESCE(dias_vencimento, 3) as dias FROM planos WHERE id = ?");
                    $stDias->execute([$plano_id]);
                    $rowDias  = $stDias->fetch();
                    $diasVenc = max(1, (int)($rowDias['dias'] ?? 3));
                    $next_due   = date('Y-m-d', strtotime("+{$diasVenc} days"));
                    $service    = new AsaasService();
                    $resultado  = $service->criarAssinatura($usuario_id, $plano_id, $billing_type, 'MONTHLY', $next_due);
                    $invoiceUrl = $resultado['invoiceUrl'] ?? null;
                    $asaasId    = $resultado['id'] ?? null;
                } catch (Throwable $ae) {
                    error_log('[Users create Asaas] ' . $ae->getMessage());
                    // Não bloqueia: usuário foi criado, assinatura pode ser vinculada depois
                }
            }

            $msg = "✅ Escritório \"{$esc_nome}\" e usuário admin criados! O acesso será liberado após o primeiro pagamento.";
            if ($invoiceUrl) {
                $msg .= " &nbsp;<a href=\"{$invoiceUrl}\" target=\"_blank\" style=\"font-weight:700;color:#059669\"><i class=\"fas fa-external-link-alt\"></i> Abrir link de pagamento Asaas</a>";
            } elseif ($asaasId) {
                $msg .= " Assinatura Asaas: {$asaasId}";
            }
            $message = $msg;

        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $error = '❌ Erro: ' . $e->getMessage();
        }
    } else {
        $error = '❌ ' . implode(' ', $errors);
    }

    header('Location: users.php?msg=' . urlencode($message ?? $error ?? ''));
    exit();
}
// ============================================================
// 8. BUSCA E PAGINAÇÃO
// ============================================================
$search = $_GET['search'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

if ($search) {
    $stmt = $db->prepare("
        SELECT u.*, e.nome as escritorio_nome 
        FROM usuarios u
        LEFT JOIN escritorios e ON u.escritorio_id = e.id
        WHERE u.nome LIKE ? OR u.email LIKE ? 
        ORDER BY u.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->execute(["%{$search}%", "%{$search}%", $limit, $offset]);
    
    $total_stmt = $db->prepare("SELECT COUNT(*) FROM usuarios WHERE nome LIKE ? OR email LIKE ?");
    $total_stmt->execute(["%{$search}%", "%{$search}%"]);
    $total = $total_stmt->fetchColumn();
} else {
    $stmt = $db->prepare("
        SELECT u.*, e.nome as escritorio_nome 
        FROM usuarios u
        LEFT JOIN escritorios e ON u.escritorio_id = e.id
        ORDER BY u.created_at DESC 
        LIMIT ? OFFSET ?
    ");
    $stmt->execute([$limit, $offset]);
    
    $total_stmt = $db->query("SELECT COUNT(*) FROM usuarios");
    $total = $total_stmt->fetchColumn();
}

$usuarios = $stmt->fetchAll();
$total_pages = ceil($total / $limit);

// ============================================================
// 9. LISTA DE ESCRITÓRIOS PARA O SELECT
// ============================================================
$stmt_escritorios = $db->query("SELECT id, nome FROM escritorios ORDER BY nome");
$escritorios_lista = $stmt_escritorios->fetchAll();

// ============================================================
// MAPEAMENTOS
// ============================================================
$tipos_usuario = [
    'advogado' => '⚖️ Advogado',
    'assistente' => '👤 Assistente',
    'admin' => '⚙️ Admin',
    'escritorio' => '🏢 Escritório'
];

$tipos_nivel = [
    'usuario' => 'Usuário',
    'admin' => 'Admin',
    'superadmin' => 'Super Admin'
];

$planos = ['basico' => 'Básico', 'pro' => 'Profissional', 'enterprise' => 'Enterprise'];
// Sobrescreve com planos reais do banco
try {
    $planosDB = $db->query("SELECT id, nome, slug, CAST(valor_mensal AS DECIMAL(10,2)) as valor_mensal FROM planos WHERE ativo = 1 ORDER BY valor_mensal ASC")->fetchAll();
    foreach ($planosDB as $p) {
        $planos[$p['slug']] = $p['nome'];
    }
} catch (Throwable) {}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Usuários | AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="../assets/favicon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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

        .card-header h1 i {
            color: #667eea;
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

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .btn-warning {
            background: #f59e0b;
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
        }

        .btn-secondary {
            background: #e5e7eb;
            color: #374151;
        }

        .btn-secondary:hover {
            background: #d1d5db;
        }

        .btn-sm {
            padding: 4px 10px;
            font-size: 0.75rem;
        }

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

        tr:hover {
            background: #f9fafb;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-active {
            background: #d1fae5;
            color: #059669;
        }

        .badge-inactive {
            background: #fee2e2;
            color: #dc2626;
        }

        .badge-plan {
            background: #e0e7ff;
            color: #4f46e5;
        }

        .badge-superadmin {
            background: linear-gradient(135deg, #f59e0b, #ef4444);
            color: white;
        }

        .badge-admin {
            background: #6366f1;
            color: white;
        }

        /* Ações */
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

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            width: 100%;
            max-width: 520px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalFadeIn 0.3s ease;
        }

        @keyframes modalFadeIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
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

        .modal-body {
            padding: 25px;
        }

        .modal-footer {
            padding: 20px 25px;
            border-top: 1px solid #e5e7eb;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #374151;
            font-size: 0.85rem;
        }

        .form-group input, .form-group select {
            width: 100%;
            padding: 10px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 0.9rem;
            transition: all 0.2s;
        }

        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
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
            .card-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <?php include __DIR__ . '/../sidebar.php'; ?>

        <main class="main-content">
            <div class="container">
                <!-- Card Principal -->
                <div class="card">
                    <div class="card-header">
                        <h1>
                            <i class="fas fa-users-cog"></i>
                            Gerenciar Usuários e Escritórios
                        </h1>
                        <a href="../dashboard.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Voltar ao Dashboard
                        </a>
                    </div>

                    <!-- Mensagens -->
                    <?php if (isset($_GET['msg']) && !empty($_GET['msg'])): ?>
                        <div class="message <?= strpos($_GET['msg'], '✅') !== false ? 'success' : 'error' ?>">
                            <i class="fas <?= strpos($_GET['msg'], '✅') !== false ? 'fa-check-circle' : 'fa-exclamation-triangle' ?>"></i>
                            <?= $_GET['msg'] ?>
                        </div>
                    <?php endif; ?>

                    <!-- Botões de ação -->
                    <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 20px;">
                        <button class="btn btn-primary" onclick="openModal('create')">
                            <i class="fas fa-plus"></i> Novo Usuário
                        </button>
                        <?php if (isSuperAdmin()): ?>
                            <a href="plans.php" class="btn btn-secondary">
                                <i class="fas fa-crown"></i> Gerenciar Planos
                            </a>
                            <a href="limpar_dados.php" class="btn btn-danger">
                                <i class="fas fa-eraser"></i> Limpar Dados
                            </a>
                        <?php endif; ?>
                    </div>

                    <!-- Busca -->
                    <form class="search-bar" method="GET">
                        <input type="text" name="search" placeholder="🔍 Buscar por nome ou email..." value="<?= e($search) ?>">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search"></i> Buscar
                        </button>
                        <?php if ($search): ?>
                            <a href="users.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Limpar
                            </a>
                        <?php endif; ?>
                    </form>

                    <!-- Tabela de Usuários -->
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Nome</th>
                                    <th>Email</th>
                                    <th>Escritório</th>
                                    <th>Plano</th>
                                    <th>Tipo</th>
                                    <th>Nível</th>
                                    <th>Status</th>
                                    <th>Cadastro</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
    <?php if (empty($usuarios)): ?>
        <tr>
            <td colspan="10" style="text-align: center; padding: 60px;">
                <i class="fas fa-users-slash" style="font-size: 48px; color: #d1d5db; margin-bottom: 15px;"></i>
                <p>Nenhum usuário encontrado</p>
                <button class="btn btn-primary" style="margin-top: 15px;" onclick="openModal('create')">
                    <i class="fas fa-plus"></i> Criar primeiro usuário
                </button>
            </td>
        </tr>
    <?php else: ?>
        <?php foreach ($usuarios as $u): ?>
        <tr>
            <td><?= (int) $u['id'] ?></td>
            <td>
                <strong><?= e($u['nome']) ?></strong>
                <?php if ((int) $u['id'] === (int) ($_SESSION['usuario_id'] ?? 0)): ?>
                    <span class="badge" style="background: #e0e7ff; margin-left: 8px;">Você</span>
                <?php endif; ?>
            </td>
            <td><?= e($u['email']) ?></td>
            <td>
                <?= e($u['escritorio_nome'] ?? '—') ?>
                <?php if ($u['escritorio_id'] && isSuperAdmin() && (int) $u['escritorio_id'] !== (int) ($_SESSION['escritorio_id'] ?? 0)): ?>
                    <a href="?delete_office=<?= (int) $u['escritorio_id'] ?>" 
                       class="btn btn-danger btn-sm" 
                       style="margin-left: 8px;"
                       onclick="return confirm('⚠️ ATENÇÃO! Isso excluirá TODO o escritório e TODOS os dados vinculados. Tem certeza?')">
                        <i class="fas fa-building"></i> Excluir Escritório
                    </a>
                <?php endif; ?>
            </td>
            <td><span class="badge badge-plan"><?= e($planos[$u['plano_atual']] ?? $u['plano_atual']) ?></span></td>
            <td>
                <?php 
                // ✅ CORRIGIDO: usar 'cargo' em vez de 'tipo'
                $cargo = $u['cargo'] ?? 'advogado';
                echo $tipos_usuario[$cargo] ?? ucfirst($cargo);
                ?>
            </td>
            <td>
                <?php 
                $nivel = $u['nivel_acesso'] ?? 'usuario';
                if ($nivel === 'superadmin'): ?>
                    <span class="badge badge-superadmin">Super Admin</span>
                <?php elseif ($nivel === 'admin'): ?>
                    <span class="badge badge-admin">Admin</span>
                <?php else: ?>
                    <span class="badge">Usuário</span>
                <?php endif; ?>
            </td>
            <td>
                <span class="badge <?= $u['ativo'] ? 'badge-active' : 'badge-inactive' ?>">
                    <?= $u['ativo'] ? 'Ativo' : 'Inativo' ?>
                </span>
            </td>
            <td><?= formatarData($u['created_at']) ?></td>
            <td class="actions">
                <button class="btn btn-warning btn-sm" onclick="openModal('type', <?= (int) $u['id'] ?>, '<?= e($u['cargo']) ?>', '<?= e($u['nivel_acesso']) ?>')" title="Alterar Tipo">
                    <i class="fas fa-user-tag"></i>
                </button>
                <button class="btn btn-primary btn-sm" onclick="openModal('plan', <?= (int) $u['id'] ?>, '<?= e($u['plano_atual']) ?>')" title="Alterar Plano">
                    <i class="fas fa-crown"></i>
                </button>
                <button class="btn btn-success btn-sm" onclick="openModal('password', <?= (int) $u['id'] ?>)" title="Alterar Senha">
                    <i class="fas fa-key"></i>
                </button>
                <a href="?toggle_active=<?= (int) $u['id'] ?>" class="btn btn-secondary btn-sm" title="Ativar/Desativar" onclick="return confirm('Alternar status deste usuário?')">
                    <i class="fas fa-power-off"></i>
                </a>
                <?php if ((int) $u['id'] !== (int) ($_SESSION['usuario_id'] ?? 0)): ?>
                    <a href="?delete_user=<?= (int) $u['id'] ?>" class="btn btn-danger btn-sm" title="Excluir Usuário" onclick="return confirm('Excluir este usuário permanentemente?')">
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
<!-- MODAL: Criar Novo Escritório (Admin + Escritório + Asaas) -->
<!-- =========================================================== -->
<div id="modal-create" class="modal">
    <div class="modal-content" style="max-width:620px">
        <div class="modal-header" style="background:linear-gradient(135deg,#667eea,#764ba2)">
            <h3 style="color:#fff"><i class="fas fa-building"></i> Cadastrar Novo Escritório</h3>
            <button class="modal-close" onclick="closeModal('create')" style="color:#fff">&times;</button>
        </div>
        <form method="POST" action="users.php?action=create" id="form-create-escritorio">
            <div class="modal-body">

                <!-- SEÇÃO: Responsável Admin -->
                <p style="font-size:.75rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px">
                    <i class="fas fa-user-tie"></i> Responsável pelo Escritório (Acesso Admin)
                </p>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div class="form-group" style="grid-column:1/-1">
                        <label>Nome Completo *</label>
                        <input type="text" name="nome" required placeholder="Nome do responsável">
                    </div>
                    <div class="form-group">
                        <label>E-mail *</label>
                        <input type="email" name="email" required placeholder="email@escritorio.com">
                    </div>
                    <div class="form-group">
                        <label>CPF ou CNPJ</label>
                        <input type="text" name="cpf_cnpj" placeholder="000.000.000-00" maxlength="18" id="create_cpf">
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div class="form-group input-password">
                        <label>Senha de Acesso *</label>
                        <input type="password" name="senha" id="create_senha" required minlength="6" placeholder="Mín. 6 caracteres">
                        <button type="button" class="toggle-password" onclick="togglePassword('create_senha')">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="form-group">
                        <label>Telefone / WhatsApp</label>
                        <input type="tel" name="telefone" placeholder="(00) 00000-0000">
                    </div>
                </div>

                <hr style="border:none;border-top:1px solid #f3f4f6;margin:8px 0 16px">

                <!-- SEÇÃO: Dados do Escritório -->
                <p style="font-size:.75rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px">
                    <i class="fas fa-building"></i> Dados do Escritório
                </p>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div class="form-group" style="grid-column:1/-1">
                        <label>Nome do Escritório *</label>
                        <input type="text" name="escritorio_nome" required placeholder="Ex: Silva & Associados">
                    </div>
                    <div class="form-group">
                        <label>CNPJ (opcional)</label>
                        <input type="text" name="escritorio_cnpj" placeholder="00.000.000/0001-00">
                    </div>
                    <div class="form-group">
                        <label>Telefone do Escritório</label>
                        <input type="text" name="escritorio_telefone" placeholder="(00) 0000-0000">
                    </div>
                    <div class="form-group" style="grid-column:1/-1">
                        <label>E-mail do Escritório</label>
                        <input type="email" name="escritorio_email" placeholder="contato@escritorio.com.br">
                    </div>
                </div>

                <hr style="border:none;border-top:1px solid #f3f4f6;margin:8px 0 16px">

                <!-- SEÇÃO: Plano e Cobrança -->
                <p style="font-size:.75rem;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em;margin-bottom:12px">
                    <i class="fas fa-credit-card"></i> Plano e Cobrança (Asaas)
                </p>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                    <div class="form-group">
                        <label>Plano *</label>
                        <select name="plano_id" required id="create_plano_id">
                            <option value="">Selecione...</option>
                            <?php foreach ($planosDB ?? [] as $p): ?>
                            <option value="<?= $p['id'] ?>"
                                data-valor="<?= number_format((float)$p['valor_mensal'], 2, ',', '.') ?>">
                                <?= htmlspecialchars($p['nome']) ?> — R$ <?= number_format((float)$p['valor_mensal'], 2, ',', '.') ?>/mês
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Forma de Pagamento</label>
                        <select name="billing_type">
                            <option value="PIX">PIX</option>
                            <option value="BOLETO">Boleto Bancário</option>
                            <option value="CREDIT_CARD">Cartão de Crédito</option>
                        </select>
                    </div>
                </div>

                <div style="padding:12px 16px;background:#f0fdf4;border-radius:10px;border:1px solid #bbf7d0;font-size:.83rem;color:#15803d;margin-top:4px">
                    <i class="fas fa-info-circle"></i>
                    O escritório é criado <strong>ativo imediatamente</strong>. A data de vencimento da 1ª cobrança é definida automaticamente pelo plano escolhido.
                    A cobrança é gerada no Asaas e o link aparece na mensagem de confirmação.
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('create')">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="btn-criar-escritorio">
                    <i class="fas fa-plus-circle"></i> Criar Escritório
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Máscara CPF/CNPJ no modal de criação de escritório
var cpfInput = document.getElementById('create_cpf');
if (cpfInput) {
    cpfInput.addEventListener('input', function() {
        var v = this.value.replace(/\D/g,'');
        if (v.length <= 11) {
            v = v.replace(/(\d{3})(\d)/,'$1.$2').replace(/(\d{3})(\d)/,'$1.$2').replace(/(\d{3})(\d{1,2})$/,'$1-$2');
        } else {
            v = v.replace(/^(\d{2})(\d)/,'$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/,'$1.$2.$3')
                 .replace(/\.(\d{3})(\d)/,'.$1/$2').replace(/(\d{4})(\d)/,'$1-$2');
        }
        this.value = v;
    });
}

// Loader no botão de criar escritório
var formCriar = document.getElementById('form-create-escritorio');
if (formCriar) {
    formCriar.addEventListener('submit', function() {
        var btn = document.getElementById('btn-criar-escritorio');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Criando...';
        }
    });
}
</script>

    <!-- =========================================================== -->
    <!-- MODAL: Alterar Tipo -->
    <!-- =========================================================== -->
    <div id="modal-type" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-user-tag"></i> Alterar Tipo de Usuário</h3>
                <button class="modal-close" onclick="closeModal('type')">&times;</button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_type">
                    <input type="hidden" name="user_id" id="type_user_id">
                    
                    <div class="form-group">
                        <label>Tipo</label>
                        <select name="tipo" id="type_tipo">
                            <option value="advogado">⚖️ Advogado</option>
                            <option value="assistente">👤 Assistente</option>
                            <option value="escritorio">🏢 Escritório (Cliente SaaS)</option>
                            <?php if (isSuperAdmin()): ?>
                                <option value="admin">⚙️ Admin</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    
                    <?php if (isSuperAdmin()): ?>
                        <div class="form-group">
                            <label>Nível de Acesso</label>
                            <select name="nivel_acesso" id="type_nivel">
                                <option value="usuario">Usuário Comum</option>
                                <option value="admin">Administrador</option>
                                <option value="superadmin">Super Admin</option>
                            </select>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('type')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>

    <!-- =========================================================== -->
    <!-- MODAL: Alterar Plano -->
    <!-- =========================================================== -->
    <div id="modal-plan" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-crown"></i> Alterar Plano</h3>
                <button class="modal-close" onclick="closeModal('plan')">&times;</button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_plan">
                    <input type="hidden" name="user_id" id="plan_user_id">
                    
                    <div class="form-group">
                        <label>Plano</label>
                        <select name="plano" id="plan_plano">
                            <option value="basico">📋 Básico - R$ 49,90/mês</option>
                            <option value="pro">⭐ Profissional - R$ 99,90/mês</option>
                            <option value="enterprise">🏢 Enterprise - R$ 199,90/mês</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('plan')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Plano</button>
                </div>
            </form>
        </div>
    </div>

    <!-- =========================================================== -->
    <!-- MODAL: Alterar Senha -->
    <!-- =========================================================== -->
    <div id="modal-password" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-key"></i> Alterar Senha</h3>
                <button class="modal-close" onclick="closeModal('password')">&times;</button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_password">
                    <input type="hidden" name="user_id" id="password_user_id">
                    
                    <div class="form-group input-password">
                        <label>Nova Senha *</label>
                        <input type="password" name="nova_senha" id="nova_senha" required minlength="6">
                        <button type="button" class="toggle-password" onclick="togglePassword('nova_senha')">
                            <i class="fas fa-eye"></i>
                        </button>
                        <small style="color: #6b7280;">Mínimo 6 caracteres</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeModal('password')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Alterar Senha</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ============================================================
        // ABRIR/FECHAR MODAIS
        // ============================================================
        function openModal(type, userId = null, val1 = null, val2 = null) {
            if (type === 'create') {
                document.getElementById('modal-create').classList.add('active');
                return;
            }
            
            if (type === 'type' && userId) {
                document.getElementById('type_user_id').value = userId;
                if (val1) document.getElementById('type_tipo').value = val1;
                if (val2 && document.getElementById('type_nivel')) {
                    document.getElementById('type_nivel').value = val2;
                }
                document.getElementById('modal-type').classList.add('active');
                return;
            }
            
            if (type === 'plan' && userId) {
                document.getElementById('plan_user_id').value = userId;
                if (val1) document.getElementById('plan_plano').value = val1;
                document.getElementById('modal-plan').classList.add('active');
                return;
            }
            
            if (type === 'password' && userId) {
                document.getElementById('password_user_id').value = userId;
                document.getElementById('nova_senha').value = '';
                document.getElementById('modal-password').classList.add('active');
                return;
            }
        }

        function closeModal(type) {
            const modal = document.getElementById('modal-' + type);
            if (modal) modal.classList.remove('active');
        }

        // ============================================================
        // TOGGLE SENHA
        // ============================================================
        function togglePassword(inputId) {
            const input = document.getElementById(inputId);
            const btn = input.nextElementSibling;
            const icon = btn?.querySelector('i');
            
            if (input && icon) {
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
        }

        // ============================================================
        // FECHAR MODAL AO CLICAR FORA
        // ============================================================
        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.classList.remove('active');
                }
            });
        });

        // ============================================================
        // FECHAR MODAL COM ESC
        // ============================================================
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal.active').forEach(modal => {
                    modal.classList.remove('active');
                });
            }
        });
    </script>
</body>
</html>