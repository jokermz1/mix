<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/init.php';

use App\Controllers\PublicAuthController;

PublicAuthController::logout();
