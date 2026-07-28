<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/../../app/init.php';

require_once __DIR__ . '/../../app/Middlewares/Auth.php';
require_role(['admin']);

use App\Controllers\AdminController;

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(400); exit('ID inválido'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    AdminController::userEditSubmit($pdo, $id);
} else {
    AdminController::userEditForm($pdo, $id);
}