<?php
declare(strict_types=1);

$pdo = require dirname(__DIR__, 2) . '/app/init.php';

use App\Controllers\PublicResponseController;

PublicResponseController::apiDeleteResponse($pdo);
