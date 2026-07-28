<?php
require_once '../config/database.php';
session_start();

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    exit();
}

$db = Database::getConnection();
$action = $_GET['action'] ?? '';

switch($action) {
    case 'processos_fases':
        $query = "SELECT 
            tp.nome as tipo,
            SUM(CASE WHEN p.fase = 'tratativa' THEN 1 ELSE 0 END) as tratativa,
            SUM(CASE WHEN p.fase = 'analise' THEN 1 ELSE 0 END) as analise,
            SUM(CASE WHEN p.fase = 'administrativo' THEN 1 ELSE 0 END) as administrativo,
            SUM(CASE WHEN p.fase = 'judicial' THEN 1 ELSE 0 END) as judicial,
            SUM(CASE WHEN p.fase = 'concluido' THEN 1 ELSE 0 END) as concluido,
            SUM(CASE WHEN p.fase = 'desistente' THEN 1 ELSE 0 END) as desistente
        FROM tipos_processo tp
        LEFT JOIN processos p ON tp.id = p.tipo_id
        GROUP BY tp.id";
        
        $stmt = $db->query($query);
        echo json_encode($stmt->fetchAll());
        break;
        
    case 'ultimos_andamentos':
        $query = "SELECT 
            a.data,
            p.numero as processo,
            c.nome as cliente,
            a.descricao
        FROM andamentos a
        JOIN processos p ON a.processo_id = p.id
        JOIN clientes c ON p.cliente_id = c.id
        ORDER BY a.created_at DESC
        LIMIT 10";
        
        $stmt = $db->query($query);
        echo json_encode($stmt->fetchAll());
        break;
}
?>