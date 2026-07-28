<?php
// config/subscription.php
// Verifica se usuário pode acessar funcionalidade conforme seu plano

/**
 * Verifica se usuário tem acesso a recurso baseado no plano
 * @param string $recurso Nome do recurso (ex: 'api', 'relatorios')
 */
function hasAccessTo(string $recurso): bool {
    if (!isset($_SESSION['usuario_id'])) {
        return false;
    }
    
    // Superadmin e admin têm acesso total
    if (($_SESSION['nivel_acesso'] ?? '') !== 'usuario') {
        return true;
    }
    
    try {
        $db = Database::getConnection();
        
        // Busca plano do usuário
        $stmt = $db->prepare("SELECT u.plano_atual, p.recursos FROM usuarios u LEFT JOIN planos p ON u.plano_atual = p.slug WHERE u.id = ?");
        $stmt->execute([$_SESSION['usuario_id']]);
        $user = $stmt->fetch();
        
        if (!$user || !$user['recursos']) {
            return false;
        }
        
        $recursos = json_decode($user['recursos'], true);
        return in_array($recurso, $recursos) || in_array('tudo_pro', $recursos);
        
    } catch (Throwable $e) {
        error_log("Erro ao verificar acesso: " . $e->getMessage());
        return false;
    }
}

/**
 * Redireciona se não tiver acesso
 */
function requireAccess(string $recurso, string $redirect = '../dashboard.php'): void {
    if (!hasAccessTo($recurso)) {
        $_SESSION['error'] = 'Este recurso não está disponível no seu plano.';
        header('Location: ' . $redirect, true, 303);
        exit();
    }
}