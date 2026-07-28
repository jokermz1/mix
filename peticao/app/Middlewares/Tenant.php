<?php
// /app/Middlewares/Tenant.php
declare(strict_types=1);

function current_tenant_id(): ?int {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    return isset($_SESSION['tenant_id']) ? (int)$_SESSION['tenant_id'] : null;
}

function require_tenant(): void {
    $tid = current_tenant_id();
    if (!$tid) {
        http_response_code(403);
        echo "Tenant nÃ£o definido para este usuÃ¡rio.";
        exit;
    }
}




