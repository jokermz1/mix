<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/../../app/init.php';

require_once __DIR__ . '/../../app/Middlewares/Auth.php';
require_role(['admin']);

// Não precisa chamar controller — só página de manutenção
$title = 'Admin • Atividades';
$view  = dirname(__DIR__, 2) . '/app/Views/system/maintenance.php';
require $view;