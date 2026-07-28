<?php
declare(strict_types=1);

$pdo = require dirname(__DIR__, 2) . '/app/init.php';

require_once dirname(__DIR__, 2) . '/app/Middlewares/Auth.php';
require_role(['customer','admin']);

use App\Controllers\UserController;

UserController::apiCarregarDocumento($pdo);