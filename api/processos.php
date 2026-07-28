<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    exit();
}

$db = Database::getConnection();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $query = "SELECT p.*, c.nome as cliente_nome, tp.nome as tipo_nome 
              FROM processos p
              JOIN clientes c ON p.cliente_id = c.id
              JOIN tipos_processo tp ON p.tipo_id = tp.id";
    
    if (isset($_GET['id'])) {
        $query .= " WHERE p.id = " . intval($_GET['id']);
        $stmt = $db->query($query);
        echo json_encode($stmt->fetch());
    } else {
        if (isset($_GET['fase'])) {
            $query .= " WHERE p.fase = '" . $_GET['fase'] . "'";
        }
        $stmt = $db->query($query);
        echo json_encode($stmt->fetchAll());
    }
} elseif ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true);
    
    if (isset($data['id'])) {
        // Update
        $stmt = $db->prepare("UPDATE processos SET 
            numero = ?, cliente_id = ?, tipo_id = ?, fase = ?, 
            valor_causa = ?, data_distribuicao = ?, vara = ?, comarca = ?
            WHERE id = ?");
        $stmt->execute([
            $data['numero'], $data['cliente_id'], $data['tipo_id'],
            $data['fase'], $data['valor_causa'], $data['data_distribuicao'],
            $data['vara'], $data['comarca'], $data['id']
        ]);
    } else {
        // Insert
        $stmt = $db->prepare("INSERT INTO processos 
            (numero, cliente_id, tipo_id, fase, valor_causa, data_distribuicao, vara, comarca)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $data['numero'], $data['cliente_id'], $data['tipo_id'],
            $data['fase'], $data['valor_causa'], $data['data_distribuicao'],
            $data['vara'], $data['comarca']
        ]);
    }
    
    echo json_encode(['success' => true]);
} elseif ($method === 'DELETE') {
    $id = $_GET['id'] ?? 0;
    $stmt = $db->prepare("DELETE FROM processos WHERE id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true]);
}
?>