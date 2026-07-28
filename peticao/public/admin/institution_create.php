<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/../../app/init.php';

require_once __DIR__ . '/../../app/Middlewares/Auth.php';
require_role(['admin']);

use App\Controllers\AdminController;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    AdminController::institutionCreateSubmit($pdo);
} else {
    AdminController::institutionCreateForm($pdo);
}