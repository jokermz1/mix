<?php
// config/auth.php
// Funções de controle de acesso e permissões

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================================
// VERIFICAR SE AS FUNÇÕES JÁ EXISTEM ANTES DE DECLARAR
// ============================================================

if (!function_exists('requireLevel')) {
    function requireLevel(string $required_level): bool {
        if (!isset($_SESSION['usuario_id'])) {
            return false;
        }
        
        $levels = [
            'usuario' => 1,
            'admin' => 2,
            'superadmin' => 3
        ];
        
        $user_level = $_SESSION['nivel_acesso'] ?? 'usuario';
        return ($levels[$user_level] ?? 0) >= ($levels[$required_level] ?? 0);
    }
}

if (!function_exists('isSuperAdmin')) {
    function isSuperAdmin(): bool {
        // Verifica primeiro pelo nível de acesso (mais seguro)
        if (isset($_SESSION['nivel_acesso']) && $_SESSION['nivel_acesso'] === 'superadmin') {
            return true;
        }
        
        // Fallback para verificação por email (apenas para compatibilidade)
        $superAdminEmails = ['contato@dmacher.com.br', 'admin@sistema.com.br'];
        $userEmail = $_SESSION['usuario_email'] ?? '';
        
        return in_array($userEmail, $superAdminEmails) && ($_SESSION['nivel_acesso'] ?? '') === 'superadmin';
    }
}

if (!function_exists('getEscritorioId')) {
    function getEscritorioId(): int {
        // Se já está na sessão, retorna
        if (isset($_SESSION['escritorio_id']) && $_SESSION['escritorio_id'] > 0) {
            return (int) $_SESSION['escritorio_id'];
        }
        
        // Se não está na sessão, busca no banco
        if (isset($_SESSION['usuario_id'])) {
            require_once __DIR__ . '/database.php';
            $db = Database::getConnection();
            $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
            $stmt->execute([$_SESSION['usuario_id']]);
            $user = $stmt->fetch();
            
            if ($user && $user['escritorio_id']) {
                $_SESSION['escritorio_id'] = (int) $user['escritorio_id'];
                return (int) $user['escritorio_id'];
            }
        }
        
        return 0;
    }
}

if (!function_exists('verificarAcessoRegistro')) {
    function verificarAcessoRegistro(string $tabela, int $registro_id): bool {
        // Superadmin tem acesso a tudo
        if (isSuperAdmin()) {
            return true;
        }
        
        $escritorio_id = getEscritorioId();
        if ($escritorio_id === 0) {
            return false;
        }
        
        require_once __DIR__ . '/database.php';
        $db = Database::getConnection();
        
        // Mapeamento de tabelas para a coluna de escritório
        $tabelas = [
            'clientes' => 'escritorio_id',
            'processos' => 'escritorio_id',
            'financeiro' => 'escritorio_id',
            'agenda' => 'escritorio_id',
            'documentos' => 'escritorio_id',
            'contratos' => 'escritorio_id'
        ];
        
        if (!isset($tabelas[$tabela])) {
            return verificarAcessoRelacionado($tabela, $registro_id);
        }
        
        $stmt = $db->prepare("SELECT COUNT(*) FROM {$tabela} WHERE id = ? AND {$tabelas[$tabela]} = ?");
        $stmt->execute([$registro_id, $escritorio_id]);
        
        return $stmt->fetchColumn() > 0;
    }
}

if (!function_exists('verificarAcessoRelacionado')) {
    function verificarAcessoRelacionado(string $tabela, int $registro_id): bool {
        $escritorio_id = getEscritorioId();
        if ($escritorio_id === 0) {
            return false;
        }
        
        require_once __DIR__ . '/database.php';
        $db = Database::getConnection();
        
        switch ($tabela) {
            case 'processos':
                $stmt = $db->prepare("
                    SELECT COUNT(*) FROM processos p
                    INNER JOIN clientes c ON p.cliente_id = c.id
                    WHERE p.id = ? AND c.escritorio_id = ?
                ");
                $stmt->execute([$registro_id, $escritorio_id]);
                return $stmt->fetchColumn() > 0;
                
            case 'financeiro':
            case 'agenda':
                $stmt = $db->prepare("
                    SELECT COUNT(*) FROM {$tabela} f
                    INNER JOIN clientes c ON f.cliente_id = c.id
                    WHERE f.id = ? AND c.escritorio_id = ?
                ");
                $stmt->execute([$registro_id, $escritorio_id]);
                return $stmt->fetchColumn() > 0;
                
            default:
                return false;
        }
    }
}

if (!function_exists('e')) {
    function e(?string $string): string {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}