<?php
declare(strict_types=1);

$pdo = require dirname(__DIR__, 2) . '/app/init.php';

use App\Controllers\PublicAuthController;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    PublicAuthController::submitRegister($pdo);
    exit;
}

PublicAuthController::showRegister($pdo);