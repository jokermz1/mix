<?php
declare(strict_types=1);

use App\Controllers\PublicModelController;

$pdo = require __DIR__ . '/../app/init.php';

// Página pública: normalmente NÃO exige login.
// Se quiser proteger depois, descomenta:
// require_once __DIR__ . '/../app/Middlewares/Auth.php';
// require_role(['customer','admin']);

PublicModelController::handle($pdo);