<?php
/**
 * API Financeira - Gestão de receitas, despesas e fluxo de caixa
 */

// Iniciar sessão corretamente
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/database.php';
require_once '../config/auth.php'; // ← ADICIONADO

if (!isset($_SESSION['usuario_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Não autorizado']);
    exit;
}

$database = new Database();
$db = $database->getConnection();

$escritorio_id = getEscritorioId(); // ← FUNÇÃO DO AUTH.PHP

if (!$escritorio_id) {
    echo json_encode(['error' => 'Escritório não identificado']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

try {
    switch($method) {
        case 'GET':
            if ($action == 'resumo') {
                // ✅ CORRIGIDO: Resumo financeiro com filtro de escritório
                $mes = isset($_GET['mes']) ? $_GET['mes'] : date('m');
                $ano = isset($_GET['ano']) ? $_GET['ano'] : date('Y');
                
                // Receitas do mês
                $query = "SELECT SUM(valor) as total FROM financeiro 
                          WHERE tipo = 'receber' 
                          AND MONTH(data_vencimento) = :mes 
                          AND YEAR(data_vencimento) = :ano
                          AND status != 'cancelado'
                          AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':mes' => $mes, ':ano' => $ano, ':escritorio_id' => $escritorio_id]);
                $receitas = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Despesas do mês
                $query = "SELECT SUM(valor) as total FROM financeiro 
                          WHERE tipo = 'pagar' 
                          AND MONTH(data_vencimento) = :mes 
                          AND YEAR(data_vencimento) = :ano
                          AND status != 'cancelado'
                          AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':mes' => $mes, ':ano' => $ano, ':escritorio_id' => $escritorio_id]);
                $despesas = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Receitas pagas
                $query = "SELECT SUM(valor) as total FROM financeiro 
                          WHERE tipo = 'receber' AND status = 'pago'
                          AND MONTH(data_pagamento) = :mes 
                          AND YEAR(data_pagamento) = :ano
                          AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':mes' => $mes, ':ano' => $ano, ':escritorio_id' => $escritorio_id]);
                $receitas_pagas = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Despesas pagas
                $query = "SELECT SUM(valor) as total FROM financeiro 
                          WHERE tipo = 'pagar' AND status = 'pago'
                          AND MONTH(data_pagamento) = :mes 
                          AND YEAR(data_pagamento) = :ano
                          AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':mes' => $mes, ':ano' => $ano, ':escritorio_id' => $escritorio_id]);
                $despesas_pagas = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Contas a receber vencidas
                $query = "SELECT SUM(valor) as total FROM financeiro 
                          WHERE tipo = 'receber' AND status = 'pendente' 
                          AND data_vencimento < CURDATE()
                          AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':escritorio_id' => $escritorio_id]);
                $vencidas_receber = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                // Contas a pagar vencidas
                $query = "SELECT SUM(valor) as total FROM financeiro 
                          WHERE tipo = 'pagar' AND status = 'pendente' 
                          AND data_vencimento < CURDATE()
                          AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $stmt->execute([':escritorio_id' => $escritorio_id]);
                $vencidas_pagar = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
                
                echo json_encode([
                    'receitas_mes' => $receitas,
                    'despesas_mes' => $despesas,
                    'saldo_mes' => $receitas - $despesas,
                    'receitas_pagas' => $receitas_pagas,
                    'despesas_pagas' => $despesas_pagas,
                    'saldo_realizado' => $receitas_pagas - $despesas_pagas,
                    'vencidas_receber' => $vencidas_receber,
                    'vencidas_pagar' => $vencidas_pagar
                ]);
            }
            elseif ($action == 'listar') {
                // ✅ CORRIGIDO: Listar transações com filtro de escritório
                $tipo = isset($_GET['tipo']) ? $_GET['tipo'] : '';
                $status = isset($_GET['status']) ? $_GET['status'] : '';
                $data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : '';
                $data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : '';
                
                $conditions = ["f.escritorio_id = :escritorio_id"];
                $params = [':escritorio_id' => $escritorio_id];
                
                if ($tipo) {
                    $conditions[] = "f.tipo = :tipo";
                    $params[':tipo'] = $tipo;
                }
                
                if ($status) {
                    $conditions[] = "f.status = :status";
                    $params[':status'] = $status;
                }
                
                if ($data_inicio) {
                    $conditions[] = "f.data_vencimento >= :data_inicio";
                    $params[':data_inicio'] = $data_inicio;
                }
                
                if ($data_fim) {
                    $conditions[] = "f.data_vencimento <= :data_fim";
                    $params[':data_fim'] = $data_fim;
                }
                
                $where = "WHERE " . implode(" AND ", $conditions);
                
                $query = "SELECT f.*, 
                         p.titulo as processo_titulo, 
                         c.nome as cliente_nome 
                         FROM financeiro f
                         LEFT JOIN processos p ON f.processo_id = p.id
                         LEFT JOIN clientes c ON f.cliente_id = c.id
                         $where
                         ORDER BY f.data_vencimento ASC";
                
                $stmt = $db->prepare($query);
                $stmt->execute($params);
                $transacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo json_encode($transacoes);
            }
            break;
            
        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            
            if ($action == 'criar') {
                // ✅ CORRIGIDO: Inserir com escritorio_id
                $query = "INSERT INTO financeiro (tipo, descricao, valor, data_vencimento, 
                          processo_id, cliente_id, categoria, observacoes, escritorio_id) 
                          VALUES (:tipo, :descricao, :valor, :data_vencimento, 
                          :processo_id, :cliente_id, :categoria, :observacoes, :escritorio_id)";
                
                $stmt = $db->prepare($query);
                $result = $stmt->execute([
                    ':tipo' => $data['tipo'],
                    ':descricao' => $data['descricao'],
                    ':valor' => $data['valor'],
                    ':data_vencimento' => $data['data_vencimento'],
                    ':processo_id' => $data['processo_id'] ?? null,
                    ':cliente_id' => $data['cliente_id'] ?? null,
                    ':categoria' => $data['categoria'] ?? null,
                    ':observacoes' => $data['observacoes'] ?? null,
                    ':escritorio_id' => $escritorio_id
                ]);
                
                if ($result) {
                    $id = $db->lastInsertId();
                    echo json_encode(['success' => true, 'id' => $id]);
                } else {
                    echo json_encode(['success' => false]);
                }
            }
            elseif ($action == 'baixar') {
                // ✅ CORRIGIDO: Baixar conta com verificação de escritório
                $id = $data['id'] ?? 0;
                $data_pagamento = $data['data_pagamento'] ?? date('Y-m-d');
                
                $query = "UPDATE financeiro SET 
                          status = 'pago', 
                          data_pagamento = :data_pagamento 
                          WHERE id = :id AND escritorio_id = :escritorio_id";
                $stmt = $db->prepare($query);
                $result = $stmt->execute([
                    ':id' => $id,
                    ':data_pagamento' => $data_pagamento,
                    ':escritorio_id' => $escritorio_id
                ]);
                
                if ($result) {
                    echo json_encode(['success' => true]);
                } else {
                    echo json_encode(['success' => false]);
                }
            }
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>