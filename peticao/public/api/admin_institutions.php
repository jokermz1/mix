<?php
declare(strict_types=1);

require __DIR__ . '/../../app/init.php';

$pdo = $GLOBALS['pdo'] ?? null;
if (!$pdo instanceof PDO) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'PDO indisponível'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../../app/Middlewares/Auth.php';
require_role(['admin']);

header('Content-Type: application/json; charset=utf-8');

$q = trim((string)($_GET['q'] ?? ''));
$limit = (int)($_GET['limit'] ?? 50);
if ($limit <= 0 || $limit > 200) $limit = 50;

$prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';

$sql = "SELECT id, name FROM `{$prefix}tenants` WHERE status='active'";
$params = [];

if ($q !== '') {
    $sql .= " AND (name LIKE :q OR slug LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

$sql .= " ORDER BY name ASC LIMIT $limit";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

echo json_encode(['items' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);