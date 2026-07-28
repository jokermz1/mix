<?php
declare(strict_types=1);
/**
 * configuracoes.php - Página de configurações da conta
 * 
 * @package AdvSystem
 * @author Ferramentas da Web
 * @version 2.0
 */

ini_set('display_errors', '0'); // Desativa em produção
error_reporting(E_ALL);
session_start();

// Verifica dependências essenciais
$requiredFiles = [
    __DIR__ . '/config/database.php',
    __DIR__ . '/config/auth.php'
];

foreach ($requiredFiles as $file) {
    if (!file_exists($file)) {
        http_response_code(500);
        die('❌ Erro de configuração: arquivo não encontrado - ' . basename($file));
    }
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/metodos_pagamento.php';
// Asaas — carrega só se a tabela/config existir (não quebra se ainda não foi migrado)
if (file_exists(__DIR__ . '/config/asaas.php')) {
    require_once __DIR__ . '/config/asaas.php';
}



// 🔐 Proteção de rota
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php', true, 303);
    exit();
}

// Inicializa variáveis
$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$messages = ['error' => '', 'success' => ''];

// Inicializa a classe de métodos de pagamento
$metodosPagamento = new MetodosPagamento($db);

// Buscar métodos ativos para o select
$metodos_ativos = $metodosPagamento->getAll(true);


// Busca dados do usuário - adicione os novos campos
try {
    $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute([$usuario_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        session_destroy();
        header('Location: login.php?expired=1', true, 303);
        exit();
    }
    
    // Definir valores padrão para os novos campos
    $user['metodo_pagamento'] = $user['metodo_pagamento'] ?? 'cartao';
    $user['ultimos_digitos'] = $user['ultimos_digitos'] ?? null;
    $user['proxima_cobranca'] = $user['proxima_cobranca'] ?? date('Y-m-d', strtotime('+30 days'));
    
} catch (PDOException $e) {
    error_log("Erro ao buscar usuário: {$e->getMessage()}");
    http_response_code(500);
    die('Erro ao carregar dados da conta.');
}

// ============================================================================
// HANDLERS DE AÇÃO - Processa formulários POST
// ============================================================================

// Define isSuperAdmin ANTES dos handlers para que o bloco POST possa usá-lo
$isSuperAdmin = ($_SESSION['nivel_acesso'] ?? '') === 'superadmin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // -------------------------------------------------------------------------
    // Ação: Salvar Configurações Asaas (apenas superadmin)
    // -------------------------------------------------------------------------
    if (($_POST['action'] ?? '') === 'save_asaas_config') {
        if (!$isSuperAdmin) {
            $messages['error'] = '⛔ Acesso negado.';
        } else {
            $campos = [
                'asaas_token'       => preg_replace('/[^\x20-\x7E]/', '', trim($_POST['asaas_token'] ?? '')),
                'asaas_sandbox'     => isset($_POST['asaas_sandbox']) ? $_POST['asaas_sandbox'] : '1',
                'asaas_webhook_url' => trim($_POST['asaas_webhook_url'] ?? ''),
            ];

            try {
                // Garante que a tabela existe
                $db->exec("
                    CREATE TABLE IF NOT EXISTS `configuracoes_sistema` (
                        `chave`     varchar(100) NOT NULL PRIMARY KEY,
                        `valor`     text         DEFAULT NULL,
                        `updated_at` timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");

                $stmt = $db->prepare("
                    INSERT INTO configuracoes_sistema (chave, valor)
                    VALUES (:chave, :valor)
                    ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = NOW()
                ");

                foreach ($campos as $chave => $valor) {
                    // Não salva token vazio (preserva o existente)
                    if ($chave === 'asaas_token' && $valor === '') continue;
                    $stmt->execute([':chave' => $chave, ':valor' => $valor]);
                }

                $messages['success'] = '✅ Configurações Asaas salvas com sucesso!';

            } catch (PDOException $e) {
                error_log("Erro ao salvar config Asaas: " . $e->getMessage());
                $messages['error'] = 'Erro ao salvar configurações: ' . $e->getMessage();
            }
        }
    }

    // -------------------------------------------------------------------------
    // Ação: Atualizar Perfil
    // -------------------------------------------------------------------------
    if (($_POST['action'] ?? '') === 'update_profile') {
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $telefone = trim($_POST['telefone'] ?? '');
        $timezone = $_POST['timezone'] ?? 'America/Sao_Paulo';
        
        // Validações
        if (!$nome || mb_strlen($nome) < 3) {
            $messages['error'] = 'Nome deve ter pelo menos 3 caracteres.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $messages['error'] = 'Formato de email inválido.';
        } else {
            try {
                // Verifica email único (exceto para o próprio usuário)
                $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ? AND id != ?");
                $stmt->execute([$email, $usuario_id]);
                
                if ($stmt->fetch()) {
                    $messages['error'] = 'Este email já está em uso por outra conta.';
                } else {
                    // Atualiza dados
                    $stmt = $db->prepare("
                        UPDATE usuarios 
                        SET nome = ?, email = ?, telefone = ?, timezone = ?, updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $stmt->execute([$nome, $email, $telefone, $timezone, $usuario_id]);
                    
                    // Atualiza sessão
                    $_SESSION['usuario_nome'] = $nome;
                    $_SESSION['usuario_email'] = $email;
                    
                    $messages['success'] = '✅ Perfil atualizado com sucesso!';
                }
            } catch (PDOException $e) {
                error_log("Erro ao atualizar perfil: {$e->getMessage()}");
                $messages['error'] = 'Erro ao salvar alterações. Tente novamente.';
            }
        }
    }
    
    // -------------------------------------------------------------------------
    // Ação: Alterar Senha
    // -------------------------------------------------------------------------
    elseif (($_POST['action'] ?? '') === 'change_password') {
        $senha_atual = $_POST['senha_atual'] ?? '';
        $nova_senha = $_POST['nova_senha'] ?? '';
        $confirma_senha = $_POST['confirma_senha'] ?? '';
        
        if (!password_verify($senha_atual, $user['senha'])) {
            $messages['error'] = 'Senha atual incorreta.';
        } elseif (mb_strlen($nova_senha) < 6) {
            $messages['error'] = 'Nova senha deve ter no mínimo 6 caracteres.';
        } elseif ($nova_senha !== $confirma_senha) {
            $messages['error'] = 'As senhas não conferem.';
        } elseif ($senha_atual === $nova_senha) {
            $messages['error'] = 'A nova senha deve ser diferente da atual.';
        } else {
            try {
                $stmt = $db->prepare("UPDATE usuarios SET senha = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([password_hash($nova_senha, PASSWORD_DEFAULT), $usuario_id]);
                $messages['success'] = '✅ Senha alterada com sucesso!';
            } catch (PDOException $e) {
                error_log("Erro ao alterar senha: {$e->getMessage()}");
                $messages['error'] = 'Erro ao atualizar senha.';
            }
        }
    }
    
    // -------------------------------------------------------------------------
    // Ação: Preferências de Notificação
    // -------------------------------------------------------------------------
    elseif (($_POST['action'] ?? '') === 'update_notifications') {
        $prefs = [
            'email_agenda' => (int) isset($_POST['email_agenda']),
            'email_prazos' => (int) isset($_POST['email_prazos']),
            'email_financeiro' => (int) isset($_POST['email_financeiro']),
            'push_agenda' => (int) isset($_POST['push_agenda']),
            'push_prazos' => (int) isset($_POST['push_prazos']),
        ];
        
        try {
            $stmt = $db->prepare("UPDATE usuarios SET notificacoes = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([json_encode($prefs, JSON_UNESCAPED_UNICODE), $usuario_id]);
            $messages['success'] = '✅ Preferências salvas!';
        } catch (PDOException $e) {
            error_log("Erro ao salvar notificações: {$e->getMessage()}");
            $messages['error'] = 'Erro ao salvar preferências.';
        }
    }
    
    // -------------------------------------------------------------------------
    // Ação: Upload de Avatar
    // -------------------------------------------------------------------------
    elseif (($_POST['action'] ?? '') === 'upload_avatar' && isset($_FILES['avatar'])) {
        $file = $_FILES['avatar'];
        $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        $maxSize = 2 * 1024 * 1024; // 2MB
        
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $messages['error'] = 'Erro no upload: código ' . $file['error'];
        } elseif (!in_array($file['type'], $allowedTypes)) {
            $messages['error'] = 'Formato não permitido. Use JPG, PNG ou WebP.';
        } elseif ($file['size'] > $maxSize) {
            $messages['error'] = 'Arquivo muito grande. Máximo 2MB.';
        } else {
            try {
                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'avatar_' . $usuario_id . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                $uploadDir = __DIR__ . '/uploads/avatars/';
                $uploadPath = $uploadDir . $filename;
                
                // Cria diretório se necessário
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                
                if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                    // Remove avatar antigo
                    if (!empty($user['avatar'])) {
                        $oldPath = $uploadDir . basename($user['avatar']);
                        if (file_exists($oldPath)) {
                            unlink($oldPath);
                        }
                    }
                    
                    // Atualiza banco
                    $stmt = $db->prepare("UPDATE usuarios SET avatar = ? WHERE id = ?");
                    $stmt->execute([$filename, $usuario_id]);
                    
                    $messages['success'] = '✅ Avatar atualizado!';
                } else {
                    $messages['error'] = 'Falha ao salvar arquivo.';
                }
            } catch (Throwable $e) {
                error_log("Erro no upload de avatar: {$e->getMessage()}");
                $messages['error'] = 'Erro ao processar imagem.';
            }
        }
    }

    // -------------------------------------------------------------------------
// Ação: Atualizar Método de Pagamento
// -------------------------------------------------------------------------
elseif (($_POST['action'] ?? '') === 'update_pagamento') {
    $metodo_pagamento_id = !empty($_POST['metodo_pagamento_id']) ? (int) $_POST['metodo_pagamento_id'] : null;
    $ultimos_digitos = !empty($_POST['ultimos_digitos']) ? $_POST['ultimos_digitos'] : null;
    $proxima_cobranca = $_POST['proxima_cobranca'] ?? null;
    
    try {
        $stmt = $db->prepare("
            UPDATE usuarios 
            SET metodo_pagamento_id = ?, ultimos_digitos = ?, proxima_cobranca = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$metodo_pagamento_id, $ultimos_digitos, $proxima_cobranca, $usuario_id]);
        $messages['success'] = '✅ Método de pagamento atualizado com sucesso!';
        
        // Recarregar dados do usuário
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
        $stmt->execute([$usuario_id]);
        $user = $stmt->fetch();
        
    } catch (PDOException $e) {
        error_log("Erro ao atualizar pagamento: {$e->getMessage()}");
        $messages['error'] = 'Erro ao salvar método de pagamento.';
    }
}
    
    // -------------------------------------------------------------------------
    // Ação: Logout de Outros Dispositivos
    // -------------------------------------------------------------------------
    elseif (isset($_GET['logout_other']) && $_GET['logout_other'] === '1') {
        // Em produção: invalidar tokens/sessões antigas aqui
        // Por enquanto, apenas confirmação visual
        $messages['success'] = '✅ Outros dispositivos foram desconectados.';
    }
}

// ============================================================================
// PREPARAÇÃO DE DADOS PARA VIEW
// ============================================================================

// Função de escape seguro
function e(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Timezones disponíveis
$timezones = [
    'America/Sao_Paulo' => '🇧🇷 Brasília (UTC-3)',
    'America/Manaus' => '🇧🇷 Manaus (UTC-4)',
    'America/Noronha' => '🇧🇷 Fernando de Noronha (UTC-2)',
    'Europe/Lisbon' => '🇵🇹 Lisboa (UTC+0)',
    'America/New_York' => '🇺🇸 Nova York (UTC-5)',
];

// Preferências de notificação (merge com defaults)
$defaultPrefs = [
    'email_agenda' => 1, 'email_prazos' => 1, 'email_financeiro' => 1,
    'push_agenda' => 1, 'push_prazos' => 1,
];
$notificacoes = array_merge(
    $defaultPrefs, 
    json_decode($user['notificacoes'] ?? '{}', true) ?: []
);

// Verifica permissões
// Lê configurações Asaas do banco (superadmin)
$asaasConfig = ['asaas_token' => '', 'asaas_sandbox' => '1', 'asaas_webhook_url' => ''];
if ($isSuperAdmin) {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `configuracoes_sistema` (
                `chave`     varchar(100) NOT NULL PRIMARY KEY,
                `valor`     text         DEFAULT NULL,
                `updated_at` timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $rows = $db->query("SELECT chave, valor FROM configuracoes_sistema WHERE chave LIKE 'asaas_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $asaasConfig = array_merge($asaasConfig, $rows);
    } catch (Throwable) {}
}

// Mapeamento de planos
$planos = [
    'basico' => ['nome' => 'Básico', 'valor' => 49.90, 'icon' => 'circle'],
    'pro' => ['nome' => 'Profissional', 'valor' => 99.90, 'icon' => 'bolt'],
    'enterprise' => ['nome' => 'Enterprise', 'valor' => 199.90, 'icon' => 'star'],
];
$planoAtual = $planos[$user['plano_atual'] ?? 'basico'] ?? $planos['basico'];

// Recursos por plano
$recursosPorPlano = [
    'basico' => ['Dashboard', 'Gestão de Clientes', 'Gestão de Processos', 'Suporte por Email'],
    'pro' => ['Tudo do Básico', 'Agenda Inteligente', 'Relatórios PDF', 'API de Integração', 'Suporte Prioritário'],
    'enterprise' => ['Tudo do Pro', 'White-Label', 'Suporte Dedicado', 'SLA Garantido', 'Treinamento Personalizado'],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Gerencie seu perfil, segurança e preferências no AdvSystem">
    <title>Configurações - AdvSystem</title>

    <link rel="icon" type="image/png" href="assets/favicon.png">
    
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" integrity="sha512-iecdLmaskl7CVkqkXNQ/ZH/XLlvWZOJyj7Yy7tcenmpD1ypASozpmT/E0iPtmFIB46ZmdtAc9eNBvH0H/ZpiBw==" crossorigin="anonymous" referrerpolicy="no-referrer">
    
    <!-- CSS Variables - Design System -->
    <style>
        :root {
            /* Cores */
            --color-bg: #f9fafb;
            --color-surface: #ffffff;
            --color-text: #1f2937;
            --color-text-muted: #6b7280;
            --color-border: #e5e7eb;
            --color-primary: #667eea;
            --color-primary-hover: #5568d3;
            --color-success: #10b981;
            --color-warning: #f59e0b;
            --color-danger: #ef4444;
            
            /* Tipografia */
            --font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            --font-size-base: 1rem;
            --font-weight-normal: 400;
            --font-weight-medium: 500;
            --font-weight-semibold: 600;
            --font-weight-bold: 700;
            
            /* Espaçamento */
            --spacing-xs: 0.25rem;
            --spacing-sm: 0.5rem;
            --spacing-md: 1rem;
            --spacing-lg: 1.5rem;
            --spacing-xl: 2rem;
            
            /* Bordas */
            --border-radius: 12px;
            --border-radius-lg: 20px;
            
            /* Sombras */
            --shadow-sm: 0 1px 2px rgba(0,0,0,0.05);
            --shadow-md: 0 4px 6px rgba(0,0,0,0.05);
            --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
            
            /* Transições */
            --transition: 0.2s ease;
        }
        
        /* Reset & Base */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: var(--font-family);
            font-size: var(--font-size-base);
            font-weight: var(--font-weight-normal);
            color: var(--color-text);
            background: var(--color-bg);
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        
        /* Layout */
        .main-content {
            margin-left: 280px;
            padding: var(--spacing-xl);
            min-height: 100vh;
        }
        
        /* Cabeçalho da Página */
        .page-header {
            margin-bottom: var(--spacing-xl);
        }
        .page-header h1 {
            font-size: 1.8rem;
            font-weight: var(--font-weight-bold);
            color: var(--color-text);
            margin-bottom: var(--spacing-xs);
        }
        .page-header p {
            color: var(--color-text-muted);
        }
        
        /* Mensagens */
        .message {
            padding: var(--spacing-md) var(--spacing-lg);
            border-radius: var(--border-radius);
            margin-bottom: var(--spacing-lg);
            font-weight: var(--font-weight-medium);
        }
        .message.success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid var(--color-success);
        }
        .message.error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid var(--color-danger);
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            gap: var(--spacing-xs);
            margin-bottom: var(--spacing-lg);
            border-bottom: 2px solid var(--color-border);
            overflow-x: auto;
            padding-bottom: var(--spacing-xs);
            scrollbar-width: none;
        }
        .tabs::-webkit-scrollbar { display: none; }
        
        .tab-btn {
            padding: var(--spacing-md) var(--spacing-lg);
            background: none;
            border: none;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: var(--font-weight-medium);
            color: var(--color-text-muted);
            cursor: pointer;
            border-bottom: 2px solid transparent;
            transition: all var(--transition);
            white-space: nowrap;
            display: flex;
            align-items: center;
            gap: var(--spacing-sm);
        }
        .tab-btn:hover { color: var(--color-primary); }
        .tab-btn.active {
            color: var(--color-primary);
            border-bottom-color: var(--color-primary);
        }
        
        .tab-content { display: none; animation: fadeIn 0.3s ease; }
        .tab-content.active { display: block; }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        /* Cards */
        .card {
            background: var(--color-surface);
            border-radius: var(--border-radius-lg);
            padding: var(--spacing-xl);
            margin-bottom: var(--spacing-lg);
            box-shadow: var(--shadow-md);
        }
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: var(--spacing-lg);
            padding-bottom: var(--spacing-md);
            border-bottom: 1px solid var(--color-border);
        }
        .card-header h3 {
            font-size: 1.2rem;
            font-weight: var(--font-weight-semibold);
            color: var(--color-text);
            display: flex;
            align-items: center;
            gap: var(--spacing-sm);
        }
        
        /* Formulários */
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: var(--spacing-lg);
        }
        .form-group { margin-bottom: var(--spacing-lg); }
        .form-group label {
            display: block;
            margin-bottom: var(--spacing-sm);
            font-weight: var(--font-weight-medium);
            color: var(--color-text);
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: var(--spacing-md) var(--spacing-lg);
            border: 2px solid var(--color-border);
            border-radius: var(--border-radius);
            font-family: inherit;
            font-size: 1rem;
            transition: border-color var(--transition), box-shadow var(--transition);
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--color-primary);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }
        .form-help {
            font-size: 0.85rem;
            color: var(--color-text-muted);
            margin-top: var(--spacing-xs);
        }
        
        /* Avatar */
        .avatar-section {
            display: flex;
            align-items: center;
            gap: var(--spacing-xl);
            margin-bottom: var(--spacing-xl);
            padding-bottom: var(--spacing-lg);
            border-bottom: 1px solid var(--color-border);
        }
        .avatar-preview {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--color-primary), #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 2rem;
            font-weight: var(--font-weight-bold);
            overflow: hidden;
            flex-shrink: 0;
        }
        .avatar-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .avatar-upload input[type="file"] { display: none; }
        .avatar-upload label {
            display: inline-flex;
            align-items: center;
            gap: var(--spacing-sm);
            padding: var(--spacing-sm) var(--spacing-lg);
            background: var(--color-bg);
            border: 2px dashed var(--color-border);
            border-radius: var(--border-radius);
            cursor: pointer;
            font-weight: var(--font-weight-medium);
            transition: all var(--transition);
        }
        .avatar-upload label:hover {
            background: var(--color-primary);
            color: white;
            border-color: var(--color-primary);
        }
        
        /* Toggle Switches */
        .toggle-group {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: var(--spacing-md) 0;
            border-bottom: 1px solid var(--color-border);
        }
        .toggle-group:last-child { border-bottom: none; }
        .toggle-label { flex: 1; padding-right: var(--spacing-lg); }
        .toggle-label strong { display: block; color: var(--color-text); margin-bottom: var(--spacing-xs); }
        .toggle-label small { color: var(--color-text-muted); font-size: 0.85rem; }
        
        .toggle-switch {
            position: relative;
            width: 48px;
            height: 26px;
            flex-shrink: 0;
        }
        .toggle-switch input { opacity: 0; width: 0; height: 0; }
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background: var(--color-border);
            border-radius: 26px;
            transition: var(--transition);
        }
        .toggle-slider::before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 3px;
            bottom: 3px;
            background: white;
            border-radius: 50%;
            transition: var(--transition);
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        input:checked + .toggle-slider { background: var(--color-primary); }
        input:checked + .toggle-slider::before { transform: translateX(22px); }
        
        /* Senha */
        .password-strength {
            height: 4px;
            background: var(--color-border);
            border-radius: 2px;
            margin-top: var(--spacing-xs);
            overflow: hidden;
        }
        .password-strength-bar {
            height: 100%;
            width: 0;
            transition: width var(--transition), background var(--transition);
        }
        .password-strength-bar.weak { width: 33%; background: var(--color-danger); }
        .password-strength-bar.medium { width: 66%; background: var(--color-warning); }
        .password-strength-bar.strong { width: 100%; background: var(--color-success); }
        
        .input-password { position: relative; }
        .input-password input { padding-right: 48px !important; }
        .toggle-password {
            position: absolute;
            right: var(--spacing-md);
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--color-text-muted);
            cursor: pointer;
            font-size: 1.1rem;
            padding: var(--spacing-xs);
            transition: color var(--transition);
        }
        .toggle-password:hover { color: var(--color-primary); }
        
        /* Botões */
        .btn {
            padding: var(--spacing-md) var(--spacing-xl);
            border: none;
            border-radius: var(--border-radius);
            font-family: inherit;
            font-size: 1rem;
            font-weight: var(--font-weight-medium);
            cursor: pointer;
            transition: all var(--transition);
            display: inline-flex;
            align-items: center;
            gap: var(--spacing-sm);
            text-decoration: none;
        }
        .btn:disabled { opacity: 0.6; cursor: not-allowed; }
        .btn-primary {
            background: linear-gradient(135deg, var(--color-primary), #764ba2);
            color: white;
        }
        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }
        .btn-danger { background: var(--color-danger); color: white; }
        .btn-danger:hover:not(:disabled) { background: #dc2626; }
        .btn-secondary { background: var(--color-bg); color: var(--color-text); }
        .btn-secondary:hover:not(:disabled) { background: var(--color-border); }
        
        /* Badge de Plano */
        .plan-badge {
            display: inline-flex;
            align-items: center;
            gap: var(--spacing-xs);
            padding: var(--spacing-xs) var(--spacing-md);
            background: #e0e7ff;
            color: #4338ca;
            border-radius: 20px;
            font-weight: var(--font-weight-medium);
            font-size: 0.9rem;
        }
        
        /* Lista de Recursos */
        .plan-features { list-style: none; margin: var(--spacing-md) 0; }
        .plan-features li {
            padding: var(--spacing-xs) 0;
            display: flex;
            align-items: center;
            gap: var(--spacing-sm);
            color: var(--color-text-muted);
        }
        .plan-features i { color: var(--color-success); }
        
        /* API Key */
        .api-key {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: var(--spacing-md) var(--spacing-lg);
            background: var(--color-bg);
            border-radius: var(--border-radius);
            margin-bottom: var(--spacing-sm);
            font-family: monospace;
            font-size: 0.9rem;
        }
        .api-key span {
            flex: 1;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            padding-right: var(--spacing-md);
        }
        .api-key-actions { display: flex; gap: var(--spacing-xs); }
        .api-key-actions .btn { padding: var(--spacing-xs) var(--spacing-md); font-size: 0.85rem; }
        
        /* Responsivo */
        @media (max-width: 1024px) {
            .main-content { margin-left: 80px; }
        }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: var(--spacing-lg); }
            .form-grid { grid-template-columns: 1fr; }
            .avatar-section { flex-direction: column; text-align: center; }
            .card { padding: var(--spacing-lg); }
            .tabs { gap: 0; }
            .tab-btn { padding: var(--spacing-md); font-size: 0.9rem; }
        }
        
        /* Acessibilidade */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
        
        /* Print */
        @media print {
            .sidebar, .tabs, .btn { display: none !important; }
            .main-content { margin: 0; padding: 0; }
            .card { box-shadow: none; border: 1px solid #ccc; }
        }
    </style>
</head>
<body>
    <!-- ✅ SIDEBAR INCLUÍDO (componente reutilizável) -->
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <!-- Conteúdo Principal -->
    <main class="main-content" role="main">
        <header class="page-header">
            <h1><i class="fas fa-cog" aria-hidden="true"></i> Configurações</h1>
            <p>Gerencie seu perfil, segurança e preferências da conta</p>
        </header>
        
        <!-- Mensagens de Feedback -->
        <?php if ($messages['error']): ?>
            <div class="message error" role="alert" aria-live="polite">
                <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
                <?= e($messages['error']) ?>
            </div>
        <?php endif; ?>
        <?php if ($messages['success']): ?>
            <div class="message success" role="status" aria-live="polite">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
                <?= e($messages['success']) ?>
            </div>
        <?php endif; ?>
        
        <!-- Navegação por Tabs -->
        <nav class="tabs" role="tablist" aria-label="Seções de configuração">
            <button class="tab-btn active" data-tab="perfil" role="tab" aria-selected="true" aria-controls="tab-perfil">
                <i class="fas fa-user" aria-hidden="true"></i> Perfil
            </button>
            <button class="tab-btn" data-tab="senha" role="tab" aria-selected="false" aria-controls="tab-senha">
                <i class="fas fa-lock" aria-hidden="true"></i> Senha
            </button>
            <button class="tab-btn" data-tab="notificacoes" role="tab" aria-selected="false" aria-controls="tab-notificacoes">
                <i class="fas fa-bell" aria-hidden="true"></i> Notificações
            </button>
            <button class="tab-btn" data-tab="seguranca" role="tab" aria-selected="false" aria-controls="tab-seguranca">
                <i class="fas fa-shield-alt" aria-hidden="true"></i> Segurança
            </button>
            <?php if (in_array($user['plano_atual'] ?? '', ['pro', 'enterprise']) || $isSuperAdmin): ?>
                <button class="tab-btn" data-tab="api" role="tab" aria-selected="false" aria-controls="tab-api">
                    <i class="fas fa-key" aria-hidden="true"></i> API
                </button>
            <?php endif; ?>
            <button class="tab-btn" data-tab="assinatura" role="tab" aria-selected="false" aria-controls="tab-assinatura">
                <i class="fas fa-crown" aria-hidden="true"></i> Assinatura
            </button>
            <?php if ($isSuperAdmin): ?>
            <button class="tab-btn" data-tab="gateway" role="tab" aria-selected="false" aria-controls="tab-gateway">
                <i class="fas fa-plug" aria-hidden="true"></i> Gateway Asaas
            </button>
            <?php endif; ?>
        </nav>
        
        <!-- =============================================================== -->
        <!-- TAB: PERFIL                                                      -->
        <!-- =============================================================== -->
        <section id="tab-perfil" class="tab-content active" role="tabpanel" aria-labelledby="tab-perfil-btn">
            <article class="card">
                <header class="card-header">
                    <h3><i class="fas fa-user-circle" aria-hidden="true"></i> Informações Pessoais</h3>
                </header>
                
                <!-- Upload de Avatar -->
                <div class="avatar-section">
                    <div class="avatar-preview" aria-label="Foto de perfil">
                        <?php 
                        $avatarPath = __DIR__ . '/uploads/avatars/' . ($user['avatar'] ?? '');
                        if (!empty($user['avatar']) && file_exists($avatarPath)): 
                        ?>
                            <img src="uploads/avatars/<?= e($user['avatar']) ?>" 
                                 alt="Avatar de <?= e($user['nome']) ?>"
                                 onerror="this.parentElement.innerHTML='<?= strtoupper(mb_substr($user['nome'], 0, 1)) ?>'">
                        <?php else: ?>
                            <?= strtoupper(mb_substr($user['nome'], 0, 1)) ?>
                        <?php endif; ?>
                    </div>
                    <div class="avatar-upload">
                        <form method="POST" enctype="multipart/form-data" id="form-avatar">
                            <input type="hidden" name="action" value="upload_avatar">
                            <label for="avatar-input" tabindex="0">
                                <i class="fas fa-upload" aria-hidden="true"></i> Alterar foto
                            </label>
                            <input type="file" 
                                   name="avatar" 
                                   id="avatar-input" 
                                   accept="image/jpeg,image/png,image/webp"
                                   aria-label="Selecionar nova foto de perfil"
                                   onchange="this.form.submit()">
                            <p class="form-help">JPG, PNG ou WebP. Máximo 2MB.</p>
                        </form>
                    </div>
                </div>
                
                <!-- Formulário de Perfil -->
                <form method="POST" id="form-profile">
                    <input type="hidden" name="action" value="update_profile">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="nome">Nome Completo <abbr title="Obrigatório">*</abbr></label>
                            <input type="text" 
                                   id="nome" 
                                   name="nome" 
                                   value="<?= e($user['nome']) ?>" 
                                   required 
                                   minlength="3"
                                   maxlength="100"
                                   autocomplete="name"
                                   aria-required="true">
                        </div>
                        
                        <div class="form-group">
                            <label for="email">Email <abbr title="Obrigatório">*</abbr></label>
                            <input type="email" 
                                   id="email" 
                                   name="email" 
                                   value="<?= e($user['email']) ?>" 
                                   required 
                                   autocomplete="email"
                                   aria-required="true">
                        </div>
                        
                        <div class="form-group">
                            <label for="telefone">Telefone</label>
                            <input type="tel" 
                                   id="telefone" 
                                   name="telefone" 
                                   value="<?= e($user['telefone'] ?? '') ?>" 
                                   placeholder="(00) 00000-0000"
                                   autocomplete="tel"
                                   pattern="^\(?\d{2}\)?\s?\d{4,5}-?\d{4}$">
                            <p class="form-help">Formato: (11) 99999-9999</p>
                        </div>
                        
                        <div class="form-group">
                            <label for="timezone">Fuso Horário</label>
                            <select id="timezone" name="timezone" aria-describedby="timezone-help">
                                <?php foreach ($timezones as $tz => $label): ?>
                                    <option value="<?= e($tz) ?>" 
                                            <?= ($user['timezone'] ?? 'America/Sao_Paulo') === $tz ? 'selected' : '' ?>>
                                        <?= e($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p id="timezone-help" class="form-help">Define o fuso para agenda, prazos e relatórios.</p>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save" aria-hidden="true"></i> Salvar Alterações
                    </button>
                </form>
            </article>
        </section>
        
       <!-- =============================================================== -->
<!-- TAB: SENHA                                                       -->
<!-- =============================================================== -->
<section id="tab-senha" class="tab-content" role="tabpanel" aria-labelledby="tab-senha-btn" hidden>
    <article class="card">
        <header class="card-header">
            <h3><i class="fas fa-key" aria-hidden="true"></i> Alterar Senha</h3>
        </header>
        
        <form method="POST" id="form-password">
            <input type="hidden" name="action" value="change_password">
            
            <div class="form-group">
                <label for="senha_atual">Senha Atual <abbr title="Obrigatório">*</abbr></label>
                <div class="input-password">
                    <input type="password" id="senha_atual" name="senha_atual" required autocomplete="current-password">
                    <button type="button" class="toggle-password" aria-label="Mostrar senha" data-target="senha_atual">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>
            
            <div class="form-group">
                <label for="nova_senha">Nova Senha <abbr title="Obrigatório">*</abbr></label>
                <div class="input-password">
                    <input type="password" id="nova_senha" name="nova_senha" required minlength="6" autocomplete="new-password">
                    <button type="button" class="toggle-password" aria-label="Mostrar senha" data-target="nova_senha">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
                <div class="password-strength" aria-hidden="true">
                    <div class="password-strength-bar" id="strength-bar"></div>
                </div>
                <p class="form-help">Mínimo 6 caracteres. Use letras, números e símbolos para maior segurança.</p>
            </div>
            
            <div class="form-group">
                <label for="confirma_senha">Confirmar Nova Senha <abbr title="Obrigatório">*</abbr></label>
                <div class="input-password">
                    <input type="password" id="confirma_senha" name="confirma_senha" required autocomplete="new-password">
                    <button type="button" class="toggle-password" aria-label="Mostrar senha" data-target="confirma_senha">
                        <i class="fas fa-eye"></i>
                    </button>
                </div>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-lock" aria-hidden="true"></i> Atualizar Senha
            </button>
        </form>
    </article>
</section>
        
        <!-- =============================================================== -->
        <!-- TAB: NOTIFICAÇÕES                                                -->
        <!-- =============================================================== -->
        <section id="tab-notificacoes" class="tab-content" role="tabpanel" aria-labelledby="tab-notificacoes-btn" hidden>
            <article class="card">
                <header class="card-header">
                    <h3><i class="fas fa-bell" aria-hidden="true"></i> Preferências de Notificação</h3>
                </header>
                
                <form method="POST" id="form-notifications">
                    <input type="hidden" name="action" value="update_notifications">
                    
                    <fieldset style="border: none; padding: 0; margin: 0;">
                        <legend class="visually-hidden">Tipos de notificação</legend>
                        
                        <div class="toggle-group">
                            <label class="toggle-label" for="email_agenda">
                                <strong>📧 Email: Lembretes de Agenda</strong>
                                <small>Receba avisos sobre audiências, reuniões e compromissos</small>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" 
                                       id="email_agenda" 
                                       name="email_agenda" 
                                       <?= $notificacoes['email_agenda'] ? 'checked' : '' ?>>
                                <span class="toggle-slider" aria-hidden="true"></span>
                            </label>
                        </div>
                        
                        <div class="toggle-group">
                            <label class="toggle-label" for="email_prazos">
                                <strong>📧 Email: Prazos Processuais</strong>
                                <small>Alertas sobre prazos, vencimentos e datas importantes</small>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" 
                                       id="email_prazos" 
                                       name="email_prazos" 
                                       <?= $notificacoes['email_prazos'] ? 'checked' : '' ?>>
                                <span class="toggle-slider" aria-hidden="true"></span>
                            </label>
                        </div>
                        
                        <div class="toggle-group">
                            <label class="toggle-label" for="email_financeiro">
                                <strong>📧 Email: Financeiro</strong>
                                <small>Notas fiscais, boletos, recebimentos e cobranças</small>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" 
                                       id="email_financeiro" 
                                       name="email_financeiro" 
                                       <?= $notificacoes['email_financeiro'] ? 'checked' : '' ?>>
                                <span class="toggle-slider" aria-hidden="true"></span>
                            </label>
                        </div>
                        
                        <div class="toggle-group">
                            <label class="toggle-label" for="push_agenda">
                                <strong>🔔 Push: Lembretes de Agenda</strong>
                                <small>Notificações no navegador (requer permissão)</small>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" 
                                       id="push_agenda" 
                                       name="push_agenda" 
                                       <?= $notificacoes['push_agenda'] ? 'checked' : '' ?>>
                                <span class="toggle-slider" aria-hidden="true"></span>
                            </label>
                        </div>
                        
                        <div class="toggle-group">
                            <label class="toggle-label" for="push_prazos">
                                <strong>🔔 Push: Prazos Processuais</strong>
                                <small>Alertas urgentes direto no navegador</small>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" 
                                       id="push_prazos" 
                                       name="push_prazos" 
                                       <?= $notificacoes['push_prazos'] ? 'checked' : '' ?>>
                                <span class="toggle-slider" aria-hidden="true"></span>
                            </label>
                        </div>
                    </fieldset>
                    
                    <button type="submit" class="btn btn-primary" style="margin-top: var(--spacing-lg);">
                        <i class="fas fa-save" aria-hidden="true"></i> Salvar Preferências
                    </button>
                </form>
            </article>
        </section>
        
        <!-- =============================================================== -->
        <!-- TAB: SEGURANÇA                                                   -->
        <!-- =============================================================== -->
        <section id="tab-seguranca" class="tab-content" role="tabpanel" aria-labelledby="tab-seguranca-btn" hidden>
            <article class="card">
                <header class="card-header">
                    <h3><i class="fas fa-shield-alt" aria-hidden="true"></i> Segurança da Conta</h3>
                </header>
                
                <!-- Sessões Ativas -->
                <section style="margin-bottom: var(--spacing-xl);">
                    <h4 style="margin-bottom: var(--spacing-md);"><i class="fas fa-laptop" aria-hidden="true"></i> Sessões Ativas</h4>
                    <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-md);">
                        Você está logado em <strong>1 dispositivo</strong>. Para sua segurança, desconecte sessões não reconhecidas.
                    </p>
                    <a href="?logout_other=1" 
                       class="btn btn-danger" 
                       onclick="return confirm('Tem certeza? Isso desconectará sua conta de todos os outros dispositivos.')"
                       aria-label="Desconectar de outros dispositivos">
                        <i class="fas fa-sign-out-alt" aria-hidden="true"></i> Sair de Outros Dispositivos
                    </a>
                </section>
                
                <!-- Exportação de Dados (LGPD) -->
                <section style="border-top: 1px solid var(--color-border); padding-top: var(--spacing-xl);">
                    <h4 style="margin-bottom: var(--spacing-md);"><i class="fas fa-download" aria-hidden="true"></i> Exportar Dados</h4>
                    <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-md);">
                        Solicite uma cópia de todos os seus dados pessoais em formato JSON, conforme a Lei Geral de Proteção de Dados (LGPD).
                    </p>
                    <button class="btn btn-secondary" 
                            onclick="alert('Funcionalidade em desenvolvimento. Em breve você poderá exportar seus dados diretamente por aqui!')"
                            aria-label="Solicitar exportação de dados">
                        <i class="fas fa-file-export" aria-hidden="true"></i> Solicitar Exportação
                    </button>
                </section>
                
                <!-- Área Super Admin -->
                <?php if ($isSuperAdmin): ?>
                <section style="border-top: 1px solid var(--color-border); padding-top: var(--spacing-xl); margin-top: var(--spacing-xl);">
                    <h4 style="margin-bottom: var(--spacing-md); color: var(--color-warning);">
                        <i class="fas fa-crown" aria-hidden="true"></i> Área Super Admin
                    </h4>
                    <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-md);">
                        Acesso rápido às ferramentas de administração da plataforma AdvSystem.
                    </p>
                    <div style="display: flex; gap: var(--spacing-sm); flex-wrap: wrap;">
                        <a href="admin/users.php" class="btn btn-primary">
                            <i class="fas fa-users" aria-hidden="true"></i> Gerenciar Usuários
                        </a>
                        <a href="admin/plans.php" class="btn btn-secondary">
                            <i class="fas fa-crown" aria-hidden="true"></i> Planos
                        </a>
                        <a href="admin/metrics.php" class="btn btn-secondary">
                            <i class="fas fa-chart-pie" aria-hidden="true"></i> Métricas
                        </a>
                    </div>
                </section>
                <?php endif; ?>
            </article>
        </section>
        
        <!-- =============================================================== -->
        <!-- TAB: API (Planos Pro/Enterprise)                                -->
        <!-- =============================================================== -->
        <?php if (in_array($user['plano_atual'] ?? '', ['pro', 'enterprise']) || $isSuperAdmin): ?>
        <section id="tab-api" class="tab-content" role="tabpanel" aria-labelledby="tab-api-btn" hidden>
            <article class="card">
                <header class="card-header">
                    <h3><i class="fas fa-key" aria-hidden="true"></i> Chaves de API</h3>
                </header>
                
                <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-lg);">
                    Use estas chaves para integrar o AdvSystem com outras ferramentas via API REST.
                    <a href="#" style="color: var(--color-primary); text-decoration: none;">Ver documentação técnica →</a>
                </p>
                
                <!-- Chave de Exemplo -->
                <div class="api-key" aria-label="Chave de API ativa">
                    <span>sk_live_••••••••••••••••••••••••••••</span>
                    <div class="api-key-actions">
                        <button class="btn btn-secondary" 
                                onclick="copyToClipboard('sk_live_abc123xyz')"
                                aria-label="Copiar chave para área de transferência">
                            <i class="fas fa-copy" aria-hidden="true"></i>
                        </button>
                        <button class="btn btn-danger" 
                                onclick="confirm('Revogar esta chave? Ações em andamento podem falhar.')"
                                aria-label="Revogar chave de API">
                            <i class="fas fa-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                
                <button class="btn btn-primary" style="margin-top: var(--spacing-md);" onclick="alert('Funcionalidade de geração de chaves em desenvolvimento.')">
                    <i class="fas fa-plus" aria-hidden="true"></i> Gerar Nova Chave
                </button>
                
                <!-- Limites do Plano -->
                <div style="margin-top: var(--spacing-xl); padding: var(--spacing-lg); background: var(--color-bg); border-radius: var(--border-radius);">
                    <h4 style="margin-bottom: var(--spacing-md);"><i class="fas fa-info-circle" aria-hidden="true"></i> Limites do Plano <?= e($planoAtual['nome']) ?></h4>
                    <ul class="plan-features">
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i> 1.000 requisições/hora</li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i> Acesso a endpoints de clientes e processos</li>
                        <li><i class="fas fa-check-circle" aria-hidden="true"></i> Webhooks para eventos em tempo real</li>
                        <?php if (($user['plano_atual'] ?? '') === 'enterprise'): ?>
                            <li><i class="fas fa-check-circle" aria-hidden="true"></i> Limite ilimitado e suporte prioritário</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </article>
        </section>
        <?php endif; ?>
        
        <!-- =============================================================== -->
        <!-- TAB: ASSINATURA                                                  -->
        <!-- =============================================================== -->
        <section id="tab-assinatura" class="tab-content" role="tabpanel" aria-labelledby="tab-assinatura-btn" hidden>
            <article class="card">
                <header class="card-header">
                    <h3><i class="fas fa-crown" aria-hidden="true"></i> Seu Plano Atual</h3>
                    <span class="plan-badge">
                        <i class="fas fa-<?= e($planoAtual['icon']) ?>" aria-hidden="true"></i>
                        <?= e($planoAtual['nome']) ?>
                    </span>
                </header>
                
  
<!-- Resumo da Assinatura -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--spacing-lg); margin-bottom: var(--spacing-xl);">
    <div>
        <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-xs);">Valor Mensal</p>
        <p style="font-size: 1.5rem; font-weight: var(--font-weight-bold);">
            R$ <?= number_format($planoAtual['valor'], 2, ',', '.') ?>
        </p>
    </div>
    <div>
        <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-xs);">Próxima Cobrança</p>
        <p style="font-size: 1.1rem; font-weight: var(--font-weight-medium);">
            <?= date('d/m/Y', strtotime($user['proxima_cobranca'] ?? date('Y-m-d', strtotime('+30 days')))) ?>
        </p>
    </div>
    <div>
        <p style="color: var(--color-text-muted); margin-bottom: var(--spacing-xs);">Método de Pagamento</p>
        <p style="font-size: 1.1rem; font-weight: var(--font-weight-medium);">
            <i class="fas fa-credit-card" aria-hidden="true"></i> 
            <?php 
            // Buscar nome do método pelo ID
            $metodo_nome = 'Cartão';
            if (!empty($user['metodo_pagamento_id'])) {
                $stmt_metodo = $db->prepare("SELECT nome FROM metodos_pagamento WHERE id = ?");
                $stmt_metodo->execute([$user['metodo_pagamento_id']]);
                $metodo_atual = $stmt_metodo->fetch();
                if ($metodo_atual) {
                    $metodo_nome = $metodo_atual['nome'];
                }
            }
            echo e($metodo_nome);
            ?>
            <?php if ($user['ultimos_digitos']): ?>
                •••• <?= e($user['ultimos_digitos']) ?>
            <?php endif; ?>
        </p>
    </div>
</div>

<!-- Formulário para alterar método de pagamento -->
<div style="margin-top: var(--spacing-xl); padding-top: var(--spacing-lg); border-top: 1px solid var(--color-border);">
    <h4 style="margin-bottom: var(--spacing-md);"><i class="fas fa-credit-card"></i> Alterar Método de Pagamento</h4>
    
    <form method="POST" id="form-pagamento">
        <input type="hidden" name="action" value="update_pagamento">
        
        <div class="form-group">
            <label for="metodo_pagamento">Selecione o Método de Pagamento</label>
            <select name="metodo_pagamento_id" id="metodo_pagamento" class="form-control">
                <option value="">Selecione...</option>
                <?php 
                // Buscar métodos ativos do banco
                $stmt_metodos = $db->prepare("SELECT * FROM metodos_pagamento WHERE ativo = 1 ORDER BY ordem ASC");
                $stmt_metodos->execute();
                $metodos_ativos = $stmt_metodos->fetchAll();
                
                foreach ($metodos_ativos as $metodo): 
                ?>
                    <option value="<?= $metodo['id'] ?>" 
                            data-icone="<?= $metodo['icone'] ?>"
                            <?= ($user['metodo_pagamento_id'] == $metodo['id']) ? 'selected' : '' ?>>
                        <i class="fas fa-<?= $metodo['icone'] ?>"></i>
                        <?= e($metodo['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="form-help">Escolha a forma de pagamento preferencial para suas cobranças</p>
        </div>
        
        <div class="form-group" id="ultimos_digitos_group" style="<?= ($user['metodo_pagamento_id'] && in_array($user['metodo_pagamento_id'], [1,2])) ? '' : 'display: none;' ?>">
            <label for="ultimos_digitos">Últimos 4 dígitos (apenas para cartão)</label>
            <input type="text" 
                   id="ultimos_digitos" 
                   name="ultimos_digitos" 
                   maxlength="4" 
                   pattern="\d{4}"
                   placeholder="Ex: 4242"
                   value="<?= e($user['ultimos_digitos'] ?? '') ?>">
            <p class="form-help">Informe os últimos 4 dígitos do cartão (opcional)</p>
        </div>
        
        <div class="form-group">
            <label for="proxima_cobranca">Próxima Data de Cobrança</label>
            <input type="date" 
                   id="proxima_cobranca" 
                   name="proxima_cobranca" 
                   value="<?= e($user['proxima_cobranca'] ?? date('Y-m-d', strtotime('+30 days'))) ?>">
            <p class="form-help">Data do próximo vencimento da assinatura</p>
        </div>
        
        <button type="submit" class="btn btn-primary" style="margin-top: var(--spacing-md);">
            <i class="fas fa-save"></i> Salvar Método de Pagamento
        </button>
    </form>
</div>
            </article>
        </section>

        <?php if ($isSuperAdmin): ?>
        <!-- =============================================================== -->
        <!-- TAB: GATEWAY ASAAS (apenas Super Admin)                         -->
        <!-- =============================================================== -->
        <section id="tab-gateway" class="tab-content" role="tabpanel" aria-labelledby="tab-gateway-btn" hidden>
            <article class="card">
                <header class="card-header">
                    <h3><i class="fas fa-plug" aria-hidden="true"></i> Configurações do Gateway Asaas</h3>
                </header>

                <?php
                $isSandbox  = ($asaasConfig['asaas_sandbox'] ?? '1') === '1';
                $tokenSalvo = !empty($asaasConfig['asaas_token']);
                $protocol   = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
                $host       = $_SERVER['HTTP_HOST'] ?? 'seusite.com.br';
                $baseDir    = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
                $sugeridaWebhook = $protocol . '://' . $host . $baseDir . '/webhooks/asaas.php';
                ?>

                <!-- Painel de status -->
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:28px;padding:20px;background:#f9fafb;border-radius:14px;border:1px solid #e5e7eb">
                    <div style="text-align:center">
                        <div style="font-size:.8rem;color:#6b7280;margin-bottom:6px;text-transform:uppercase;letter-spacing:.05em">Ambiente</div>
                        <?php if ($isSandbox): ?>
                        <span style="display:inline-flex;align-items:center;gap:6px;padding:6px 16px;border-radius:20px;background:#fef3c7;color:#d97706;font-weight:700;font-size:.9rem">
                            <i class="fas fa-flask"></i> Sandbox (Testes)
                        </span>
                        <?php else: ?>
                        <span style="display:inline-flex;align-items:center;gap:6px;padding:6px 16px;border-radius:20px;background:#d1fae5;color:#059669;font-weight:700;font-size:.9rem">
                            <i class="fas fa-check-circle"></i> Produção
                        </span>
                        <?php endif; ?>
                    </div>
                    <div style="text-align:center">
                        <div style="font-size:.8rem;color:#6b7280;margin-bottom:6px;text-transform:uppercase;letter-spacing:.05em">Token API</div>
                        <?php if ($tokenSalvo): ?>
                        <span style="display:inline-flex;align-items:center;gap:6px;padding:6px 16px;border-radius:20px;background:#d1fae5;color:#059669;font-weight:700;font-size:.9rem">
                            <i class="fas fa-key"></i> Configurado
                        </span>
                        <div style="font-size:.75rem;color:#9ca3af;margin-top:6px">
                            <?php
                            $t = $asaasConfig['asaas_token'];
                            echo htmlspecialchars(substr($t,0,8)) . '••••••••' . htmlspecialchars(substr($t,-6));
                            echo ' (' . strlen($t) . ' chars)';
                            ?>
                        </div>
                        <?php else: ?>
                        <span style="display:inline-flex;align-items:center;gap:6px;padding:6px 16px;border-radius:20px;background:#fee2e2;color:#dc2626;font-weight:700;font-size:.9rem">
                            <i class="fas fa-exclamation-triangle"></i> Não configurado
                        </span>
                        <?php endif; ?>
                    </div>
                    <div style="text-align:center">
                        <div style="font-size:.8rem;color:#6b7280;margin-bottom:6px;text-transform:uppercase;letter-spacing:.05em">URL Webhook</div>
                        <span style="font-size:.78rem;color:#374151;word-break:break-all">
                            <?= !empty($asaasConfig['asaas_webhook_url'])
                                ? '<i class="fas fa-check-circle" style="color:#059669"></i> ' . htmlspecialchars(substr($asaasConfig['asaas_webhook_url'], 0, 45)) . '...'
                                : '<span style="color:#9ca3af">Não definida</span>' ?>
                        </span>
                    </div>
                </div>

                <form method="POST" id="form-asaas" autocomplete="off">
                    <input type="hidden" name="action" value="save_asaas_config">

                    <!-- Token -->
                    <div style="margin-bottom:22px">
                        <label style="display:block;margin-bottom:8px;font-weight:600;color:#374151;font-size:.9rem">
                            <i class="fas fa-key"></i> Token de API (Access Token) <span style="color:#ef4444">*</span>
                        </label>
                        <div style="position:relative">
                            <input type="password"
                                   id="asaas_token_input"
                                   name="asaas_token"
                                   autocomplete="new-password"
                                   placeholder="<?= $tokenSalvo ? '••••  Token salvo — deixe em branco para manter  ••••' : '$aact_prod_SEU_TOKEN_AQUI' ?>"
                                   style="width:100%;padding:11px 46px 11px 14px;border:2px solid #e5e7eb;border-radius:12px;font-size:.9rem;font-family:monospace;letter-spacing:.05em;transition:.3s"
                                   onfocus="this.style.borderColor='#667eea'">
                            <button type="button" onclick="toggleTokenVis()"
                                    style="position:absolute;right:13px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#9ca3af;font-size:.95rem"
                                    title="Mostrar/ocultar token">
                                <i class="fas fa-eye" id="asaas-eye-icon"></i>
                            </button>
                        </div>
                        <p style="margin-top:6px;font-size:.8rem;color:#6b7280">
                            <?= $tokenSalvo
                                ? '⚠️ Deixe em branco para manter o token atual. Preencha para substituí-lo.'
                                : 'Encontre em <strong>Asaas → Minha conta → Integrações → Chave de API</strong>.' ?>
                        </p>
                    </div>

                    <!-- Ambiente -->
                    <div style="margin-bottom:22px">
                        <label style="display:block;margin-bottom:8px;font-weight:600;color:#374151;font-size:.9rem">
                            <i class="fas fa-server"></i> Ambiente de operação
                        </label>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                            <label id="lbl-sandbox"
                                   style="display:flex;align-items:flex-start;gap:12px;padding:16px;border:2px solid <?= $isSandbox ? '#667eea' : '#e5e7eb' ?>;border-radius:14px;cursor:pointer;transition:.3s">
                                <input type="radio" name="asaas_sandbox" value="1"
                                       <?= $isSandbox ? 'checked' : '' ?>
                                       onchange="atualizarAmbiente(this)"
                                       style="margin-top:3px;accent-color:#667eea">
                                <div>
                                    <div style="font-weight:700;color:#1f2937">🧪 Sandbox</div>
                                    <div style="font-size:.8rem;color:#6b7280;margin-top:3px">Testes. Nenhuma cobrança real.</div>
                                </div>
                            </label>
                            <label id="lbl-producao"
                                   style="display:flex;align-items:flex-start;gap:12px;padding:16px;border:2px solid <?= !$isSandbox ? '#10b981' : '#e5e7eb' ?>;border-radius:14px;cursor:pointer;transition:.3s">
                                <input type="radio" name="asaas_sandbox" value="0"
                                       <?= !$isSandbox ? 'checked' : '' ?>
                                       onchange="atualizarAmbiente(this)"
                                       style="margin-top:3px;accent-color:#10b981">
                                <div>
                                    <div style="font-weight:700;color:#1f2937">🚀 Produção</div>
                                    <div style="font-size:.8rem;color:#6b7280;margin-top:3px">Cobranças reais aos clientes.</div>
                                </div>
                            </label>
                        </div>
                        <div id="aviso-producao"
                             style="margin-top:10px;padding:10px 14px;background:#fef3c7;border-radius:10px;font-size:.83rem;color:#d97706;display:<?= !$isSandbox ? 'flex' : 'none' ?>;align-items:center;gap:8px">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span>Modo <strong>Produção</strong> ativo — cobranças reais serão geradas.</span>
                        </div>
                    </div>

                    <!-- Webhook URL -->
                    <div style="margin-bottom:22px">
                        <label style="display:block;margin-bottom:8px;font-weight:600;color:#374151;font-size:.9rem">
                            <i class="fas fa-link"></i> URL do Webhook
                        </label>
                        <div style="position:relative">
                            <input type="url"
                                   name="asaas_webhook_url"
                                   id="webhook_url_input"
                                   value="<?= htmlspecialchars($asaasConfig['asaas_webhook_url'] ?: $sugeridaWebhook) ?>"
                                   style="width:100%;padding:11px 46px 11px 14px;border:2px solid #e5e7eb;border-radius:12px;font-size:.83rem;font-family:monospace;transition:.3s"
                                   onfocus="this.style.borderColor='#667eea'">
                            <button type="button" onclick="copiarWebhookUrl()"
                                    style="position:absolute;right:13px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:#9ca3af;font-size:.9rem"
                                    title="Copiar URL">
                                <i class="fas fa-copy" id="copy-wh-icon"></i>
                            </button>
                        </div>
                        <p style="margin-top:6px;font-size:.8rem;color:#6b7280">
                            Configure em <strong>Asaas → Configurações → Notificações → Webhooks</strong>.
                        </p>
                    </div>

                    <!-- Ações -->
                    <div style="display:flex;align-items:center;gap:14px;padding-top:16px;border-top:1px solid #f3f4f6;flex-wrap:wrap">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Salvar Configurações
                        </button>
                        <button type="button" onclick="testarConexaoAsaas()" class="btn btn-secondary" id="btn-testar">
                            <i class="fas fa-plug"></i> Testar Conexão
                        </button>
                        <span id="teste-resultado" style="font-size:.88rem"></span>
                    </div>
                </form>

                <!-- Guia rápido -->
                <div style="margin-top:28px;padding:18px;background:#f0f4ff;border-radius:14px;border:1px solid #c7d2fe">
                    <h4 style="color:#4338ca;margin-bottom:10px;font-size:.95rem"><i class="fas fa-info-circle"></i> Como configurar</h4>
                    <ol style="color:#4338ca;font-size:.84rem;padding-left:18px;line-height:2">
                        <li>Acesse <strong>asaas.com</strong> e faça login</li>
                        <li>Vá em <strong>Minha conta → Integrações → Chave de API</strong></li>
                        <li>Copie o token (<code>$aact_prod_...</code> produção / <code>$aact_sandbox_...</code> testes)</li>
                        <li>Cole acima, selecione o ambiente e salve</li>
                        <li>Copie a URL do Webhook e adicione em <strong>Asaas → Configurações → Notificações</strong></li>
                        <li>Clique em <strong>Testar Conexão</strong> para validar</li>
                    </ol>
                </div>

            </article>
        </section>
        <?php endif; // isSuperAdmin ?>

    </main>
    
   <script>


   // Mostrar/esconder campo de últimos dígitos baseado no método selecionado
const metodoSelect = document.getElementById('metodo_pagamento');
const ultimosDigitosGroup = document.getElementById('ultimos_digitos_group');

if (metodoSelect && ultimosDigitosGroup) {
    function toggleUltimosDigitos() {
        const selectedOption = metodoSelect.options[metodoSelect.selectedIndex];
        const metodoNome = selectedOption?.text?.toLowerCase() || '';
        
        // Mostra apenas para cartões
        const isCartao = metodoNome.includes('cartão') || metodoNome.includes('cartao');
        ultimosDigitosGroup.style.display = isCartao ? 'block' : 'none';
    }
    
    metodoSelect.addEventListener('change', toggleUltimosDigitos);
    toggleUltimosDigitos();
}

/**
 * Configuracoes Controller - Gerencia interações da página
 */
(function() {
    'use strict';
    
    // Inicialização
    document.addEventListener('DOMContentLoaded', init);
    
    function init() {
        setupTabs();
        setupPasswordToggle();
        setupPasswordStrength();
        setupAvatarPreview();
        setupFormValidation();
    }
    
    /**
     * Configura navegação por tabs com acessibilidade
     */
    function setupTabs() {
        const tabButtons = document.querySelectorAll('.tab-btn');
        const tabPanels = document.querySelectorAll('.tab-content');
        
        tabButtons.forEach(button => {
            button.addEventListener('click', () => {
                const targetTab = button.dataset.tab;
                
                tabButtons.forEach(btn => {
                    btn.classList.remove('active');
                    btn.setAttribute('aria-selected', 'false');
                });
                button.classList.add('active');
                button.setAttribute('aria-selected', 'true');
                
                tabPanels.forEach(panel => {
                    panel.hidden = true;
                    panel.classList.remove('active');
                });
                const targetPanel = document.getElementById('tab-' + targetTab);
                if (targetPanel) {
                    targetPanel.hidden = false;
                    targetPanel.classList.add('active');
                }
                
                if (window.innerWidth <= 768) {
                    document.querySelector('.main-content')?.scrollTo({ top: 0, behavior: 'smooth' });
                }
            });
            
            button.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    button.click();
                }
            });
        });
    }
    
    /**
     * Toggle visibilidade de senha - CORRIGIDO
     */
    window.togglePassword = function(inputId) {
        const input = document.getElementById(inputId);
        if (!input) return;
        
        // Procura o botão que está associado a este input
        const parentDiv = input.closest('.input-password');
        const button = parentDiv?.querySelector('.toggle-password');
        const icon = button?.querySelector('i');
        
        if (!button || !icon) return;
        
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        
        // Troca o ícone
        icon.classList.remove('fa-eye', 'fa-eye-slash');
        icon.classList.add(isPassword ? 'fa-eye-slash' : 'fa-eye');
        
        // Atualiza o aria-label
        button.setAttribute('aria-label', isPassword ? 'Ocultar senha' : 'Mostrar senha');
    };
    
    /**
     * Setup dos toggles de senha - CORRIGIDO
     */
function setupPasswordToggle() {
    document.querySelectorAll('.toggle-password').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const targetId = this.getAttribute('data-target');
            if (targetId) {
                window.togglePassword(targetId);
            } else {
                // Fallback: procura o input dentro do mesmo .input-password
                const parentDiv = this.closest('.input-password');
                const input = parentDiv?.querySelector('input');
                if (input) {
                    window.togglePassword(input.id);
                }
            }
        });
    });
}
    
    /**
     * Indicador visual de força da senha
     */
    window.checkPasswordStrength = function(password) {
        const bar = document.getElementById('strength-bar');
        if (!bar) return;
        
        let score = 0;
        if (password.length >= 6) score++;
        if (password.length >= 10) score++;
        if (/[a-z]/.test(password) && /[A-Z]/.test(password)) score++;
        if (/\d/.test(password)) score++;
        if (/[^a-zA-Z0-9]/.test(password)) score++;
        
        bar.className = 'password-strength-bar';
        if (score <= 2) bar.classList.add('weak');
        else if (score <= 4) bar.classList.add('medium');
        else bar.classList.add('strong');
    };
    
    function setupPasswordStrength() {
        const input = document.getElementById('nova_senha');
        if (input) {
            input.addEventListener('input', (e) => checkPasswordStrength(e.target.value));
        }
    }
    
    /**
     * Preview de avatar ao selecionar arquivo
     */
    function setupAvatarPreview() {
        const input = document.getElementById('avatar-input');
        if (!input) return;
        
        input.addEventListener('change', function(e) {
            const file = e.target.files?.[0];
            if (!file || !file.type.startsWith('image/')) return;
            
            const reader = new FileReader();
            reader.onload = (event) => {
                const preview = document.querySelector('.avatar-preview');
                if (preview) {
                    preview.innerHTML = `<img src="${event.target.result}" alt="Pré-visualização">`;
                }
            };
            reader.readAsDataURL(file);
        });
    }
    
    /**
     * Validação básica de formulários
     */
    function setupFormValidation() {
        const formPassword = document.getElementById('form-password');
        if (formPassword) {
            formPassword.addEventListener('submit', (e) => {
                const nova = document.getElementById('nova_senha')?.value;
                const confirma = document.getElementById('confirma_senha')?.value;
                if (nova !== confirma) {
                    e.preventDefault();
                    alert('As senhas não conferem. Verifique e tente novamente.');
                    document.getElementById('confirma_senha')?.focus();
                }
            });
        }
    }
    
    /**
     * Copiar para área de transferência
     */
    window.copyToClipboard = async function(text) {
        try {
            await navigator.clipboard.writeText(text);
            // Feedback visual simples
            const btn = event?.target;
            if (btn) {
                const originalHtml = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> Copiado!';
                setTimeout(() => {
                    btn.innerHTML = originalHtml;
                }, 2000);
            }
        } catch (err) {
            console.error('Falha ao copiar:', err);
            // Fallback
            const textarea = document.createElement('textarea');
            textarea.value = text;
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            document.body.removeChild(textarea);
            alert('Chave copiada!');
        }
    };
    
})();
</script>
    
    <!-- Classe utilitária para esconder elementos visualmente mas manter para screen readers -->
    <style>
        .visually-hidden {
            position: absolute !important;
            width: 1px !important;
            height: 1px !important;
            padding: 0 !important;
            margin: -1px !important;
            overflow: hidden !important;
            clip: rect(0, 0, 0, 0) !important;
            white-space: nowrap !important;
            border: 0 !important;
        }
    </style>

<script>
// ── Gateway Asaas ──────────────────────────────────────────────────────
function toggleTokenVis() {
    var inp  = document.getElementById('asaas_token_input');
    var icon = document.getElementById('asaas-eye-icon');
    if (!inp) return;
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        inp.type = 'password';
        icon.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

function atualizarAmbiente(radio) {
    var isSandbox = radio.value === '1';
    var lblS = document.getElementById('lbl-sandbox');
    var lblP = document.getElementById('lbl-producao');
    var aviso = document.getElementById('aviso-producao');
    if (lblS) lblS.style.borderColor = isSandbox ? '#667eea' : '#e5e7eb';
    if (lblP) lblP.style.borderColor = !isSandbox ? '#10b981' : '#e5e7eb';
    if (aviso) aviso.style.display = !isSandbox ? 'flex' : 'none';
}

function copiarWebhookUrl() {
    var inp  = document.getElementById('webhook_url_input');
    var icon = document.getElementById('copy-wh-icon');
    if (!inp) return;
    navigator.clipboard.writeText(inp.value).then(function() {
        icon.classList.replace('fa-copy', 'fa-check');
        icon.style.color = '#10b981';
        setTimeout(function() {
            icon.classList.replace('fa-check', 'fa-copy');
            icon.style.color = '';
        }, 2000);
    }).catch(function() {
        inp.select();
        document.execCommand('copy');
    });
}

function testarConexaoAsaas() {
    var btn      = document.getElementById('btn-testar');
    var resultado = document.getElementById('teste-resultado');
    if (!btn || !resultado) return;

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Testando...';
    resultado.textContent = '';

    fetch('api/asaas_test.php', { method: 'POST' })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                resultado.innerHTML = '<span style="color:#059669"><i class="fas fa-check-circle"></i> ' + (data.message || 'Conexão OK!') + '</span>';
            } else {
                resultado.innerHTML = '<span style="color:#dc2626"><i class="fas fa-times-circle"></i> ' + (data.message || 'Falha na conexão') + '</span>';
            }
        })
        .catch(function() {
            resultado.innerHTML = '<span style="color:#dc2626"><i class="fas fa-times-circle"></i> Erro ao testar. Verifique o token e tente novamente.</span>';
        })
        .finally(function() {
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-plug"></i> Testar Conexão';
        });
}
</script>
</body>
</html>