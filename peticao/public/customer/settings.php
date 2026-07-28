<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/../../app/init.php';

require_once __DIR__ . '/../../app/Middlewares/Auth.php';
// require_role(['customer','admin']);

$title = 'Customer • Atividades';
$baseUrl = function_exists('app_base') ? app_base() : '';
$activeNav = 'settings';

require __DIR__ . '/../../app/Views/system/maintenance1.php';