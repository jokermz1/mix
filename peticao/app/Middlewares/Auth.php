<?php
// /app/Middlewares/Auth.php
declare(strict_types=1);

function require_login(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if (empty($_SESSION['user_id'])) {
        header("Location: " . (function_exists('app_path') ? app_path('login.php') : "/login.php"));
        exit;
    }
}

function require_role(array $roles): void {
    require_login();
    $role = $_SESSION['user_role'] ?? null;
    if (!$role || !in_array($role, $roles, true)) {
        http_response_code(403);
        echo "Acesso negado.";
        exit;
    }
}




