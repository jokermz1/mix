<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/init.php';

use App\Controllers\AdminController;

$pdo = $GLOBALS['pdo'] ?? null;
if (!$pdo instanceof PDO) { http_response_code(500); exit("PDO indisponível"); }

$userId = (int)($_GET['user_id'] ?? 0);
if ($userId <= 0) { http_response_code(400); exit("user_id inválido"); }

AdminController::userDocuments($pdo, $userId);