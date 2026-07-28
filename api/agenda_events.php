<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    exit();
}

$db = Database::getConnection();
$query = "SELECT id, titulo as title, data_inicio as start, data_fim as end, 
          tipo, descricao, processo_id, cliente_id 
          FROM agenda";
$stmt = $db->query($query);
$events = $stmt->fetchAll();

foreach ($events as &$event) {
    $event['start'] = $event['start'];
    $event['end'] = $event['end'] ?? $event['start'];
}

echo json_encode($events);
?>