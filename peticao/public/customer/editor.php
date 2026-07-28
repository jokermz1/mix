<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/../../app/init.php'; // igual ao users.php

require_once __DIR__ . '/../../app/Middlewares/Auth.php';
require_role(['customer','admin']); // ajusta conforme teu sistema

use App\Controllers\UserController;

UserController::createDocument($pdo);