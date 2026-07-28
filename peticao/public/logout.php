<?php
require __DIR__ . '/../app/init.php';

// Limpar sessÃ£o
$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();

header('Location: login.php?mensagem=' . urlencode('Logout realizado com sucesso!'));
exit;



