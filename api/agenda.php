<?php
// Iniciar sessão corretamente
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Verificar autenticação
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'message' => 'Não autorizado']);
    exit;
}

require_once '../config/database.php';
require_once '../config/auth.php'; // ← ADICIONAR

try {
    $db = Database::getConnection();
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Erro de conexão: ' . $e->getMessage()]);
    exit;
}

$escritorio_id = getEscritorioId(); // ← FUNÇÃO DO AUTH.PHP

if (!$escritorio_id) {
    echo json_encode(['success' => false, 'message' => 'Escritório não identificado']);
    exit;
}

$action = $_GET['action'] ?? '';

if ($action == 'eventos' || $action == 'listar') {
    try {
        // ✅ CORRIGIDO: Filtrar eventos por escritório
        $query = "SELECT a.*, 
                  c.nome as cliente_nome, 
                  p.titulo as processo_titulo,
                  p.numero as processo_numero
                  FROM agenda a 
                  LEFT JOIN clientes c ON a.cliente_id = c.id 
                  LEFT JOIN processos p ON a.processo_id = p.id 
                  WHERE a.escritorio_id = :escritorio_id
                  AND (a.status != 'cancelado' OR a.status IS NULL)
                  ORDER BY a.data_inicio";
        $stmt = $db->prepare($query);
        $stmt->execute([':escritorio_id' => $escritorio_id]);
        $eventos = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode(['success' => true, 'eventos' => $eventos]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Erro na consulta: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Ação inválida: ' . $action]);
?>