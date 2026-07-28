<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/init.php';

$baseUrl = function_exists('app_base') ? app_base() : '';

header("Location: {$baseUrl}/respond/dashboard.php");
exit;
