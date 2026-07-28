<?php
// logout.php - versão com headers anti-cache
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Headers para evitar cache
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

// Limpar todas as variáveis da sessão
$_SESSION = array();

// Se usar cookies de sessão, destruir também o cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destruir a sessão
session_destroy();

// Redirecionar
header('Location: login.php?logout=success');
exit();
?>