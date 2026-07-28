<?php
declare(strict_types=1);
/**
 * kanban.php - Quadro Kanban profissional para processos
 * @package AdvSystem
 * @version 2.3 (Corrigido isolamento por escritório)
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);
session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

// Redireciona se não estiver autenticado
if (!isset($_SESSION['usuario_id'])) { 
    header('Location: login.php', true, 303); 
    exit(); 
}

// ============================================================================
// SEGURANÇA: CSRF Token
// ============================================================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$escritorio_id = getEscritorioId(); // ← FUNÇÃO DO AUTH.PHP

if (!$escritorio_id) {
    die("Erro: Escritório não identificado");
}

$fasesValidas = ['tratativa', 'analise', 'administrativo', 'judicial', 'concluido', 'desistente'];

function parseMoneyValue($value): float {
    $value = trim((string) $value);
    if ($value === '') {
        return 0.0;
    }

    $value = str_replace(['R$', ' '], '', $value);
    if (strpos($value, ',') !== false) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    }

    return (float) preg_replace('/[^\d.\-]/', '', $value);
}

function nullableDate($value): ?string {
    $value = trim((string) $value);
    return $value === '' ? null : $value;
}

function nullableInt($value): ?int {
    $id = (int) $value;
    return $id > 0 ? $id : null;
}

function fetchCliente(PDO $db, ?int $clienteId, int $escritorio_id): ?array {
    if (!$clienteId) {
        return null;
    }

    $stmt = $db->prepare("SELECT id, nome, foto FROM clientes WHERE id = ? AND escritorio_id = ?");
    $stmt->execute([$clienteId, $escritorio_id]);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);

    return $cliente ?: null;
}

// ============================================================================
// API INTERNA (Drag & Drop + Ações via AJAX)
// ============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    // Validação CSRF para todas as ações
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf'] ?? '')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Token de segurança inválido']);
        exit();
    }
    
    try {
        // ✅ CORRIGIDO: Ação criar (única)
        if ($_POST['action'] === 'create' && isset($_POST['fase'])) {
            $fase = trim($_POST['fase'] ?? '');
            if (!in_array($fase, $fasesValidas, true)) {
                throw new Exception('Fase inválida');
            }

            $numero = trim($_POST['numero_processo'] ?? $_POST['numero'] ?? '');
            
            $stmt = $db->prepare("INSERT INTO processos 
                (usuario_id, escritorio_id, titulo, numero_processo, numero, cliente_id, fase, valor_causa, data_distribuicao, vara, comarca, uf, observacoes, created_at, updated_at) 
                VALUES (:usuario_id, :escritorio_id, :titulo, :numero_processo, :numero, :cliente_id, :fase, :valor_causa, :data_distribuicao, :vara, :comarca, :uf, :observacoes, NOW(), NOW())");
            
            $result = $stmt->execute([
                ':usuario_id' => $usuario_id,
                ':escritorio_id' => $escritorio_id,
                ':titulo' => trim($_POST['titulo'] ?? ''),
                ':numero_processo' => $numero,
                ':numero' => $numero,
                ':cliente_id' => nullableInt($_POST['cliente_id'] ?? null),
                ':fase' => $fase,
                ':valor_causa' => parseMoneyValue($_POST['valor_causa'] ?? '0'),
                ':data_distribuicao' => nullableDate($_POST['data_distribuicao'] ?? ''),
                ':vara' => trim($_POST['vara'] ?? ''),
                ':comarca' => trim($_POST['comarca'] ?? ''),
                ':uf' => trim($_POST['uf'] ?? ''),
                ':observacoes' => trim($_POST['observacoes'] ?? '')
            ]);

            if (!$result) {
                throw new Exception('Erro ao inserir processo');
            }

            $newId = (int) $db->lastInsertId();
            $cliente = fetchCliente($db, nullableInt($_POST['cliente_id'] ?? null), $escritorio_id);
            $initial = $cliente ? strtoupper(mb_substr($cliente['nome'], 0, 1, 'UTF-8')) : '?';

            echo json_encode([
                'success' => true,
                'id'      => $newId,
                'card'    => [
                    'id'          => $newId,
                    'titulo'      => trim($_POST['titulo'] ?? ''),
                    'numero'      => $numero,
                    'cliente_id'  => nullableInt($_POST['cliente_id'] ?? null),
                    'cliente'     => $cliente,
                    'initial'     => $initial,
                    'valor_causa' => parseMoneyValue($_POST['valor_causa'] ?? '0'),
                    'fase'        => $fase
                ]
            ]);
            exit();
        }
        
        // ✅ CORRIGIDO: Mover card (drag & drop)
        if ($_POST['action'] === 'move' && isset($_POST['id'], $_POST['fase'])) {
            if (!in_array($_POST['fase'], $fasesValidas)) {
                throw new Exception('Fase de destino inválida');
            }
            
            // Verificar se o processo pertence ao escritório
            $stmt = $db->prepare("
                UPDATE processos p
                INNER JOIN clientes c ON p.cliente_id = c.id
                SET p.fase = ?, p.updated_at = NOW()
                WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
            ");
            $stmt->execute([$_POST['fase'], (int) $_POST['id'], $usuario_id, $escritorio_id]);
            
            echo json_encode(['success' => true]);
            exit();
        }
        
        // ✅ CORRIGIDO: Buscar processo para edição
        if ($_POST['action'] === 'get' && isset($_POST['id'])) {
            $stmt = $db->prepare("
                SELECT 
                    p.id, p.titulo,
                    COALESCE(NULLIF(p.numero_processo, ''), p.numero) AS numero,
                    p.cliente_id, p.valor_causa, p.data_distribuicao,
                    p.vara, p.comarca, p.uf, p.observacoes, p.fase,
                    c.id AS cliente_id_real, c.nome AS cliente_nome, c.foto AS cliente_foto
                FROM processos p
                INNER JOIN clientes c ON p.cliente_id = c.id
                WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
                LIMIT 1");
            $stmt->execute([(int) $_POST['id'], $usuario_id, $escritorio_id]);
            $processo = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$processo) {
                throw new Exception('Processo nao encontrado');
            }

            $cliente = null;
            if (!empty($processo['cliente_id_real'])) {
                $cliente = [
                    'id'   => (int) $processo['cliente_id_real'],
                    'nome' => $processo['cliente_nome'],
                    'foto' => $processo['cliente_foto']
                ];
            }

            unset($processo['cliente_id_real'], $processo['cliente_nome'], $processo['cliente_foto']);

            echo json_encode([
                'success'  => true,
                'processo' => $processo,
                'cliente'  => $cliente,
                'initial'  => $cliente ? strtoupper(mb_substr($cliente['nome'], 0, 1, 'UTF-8')) : '?'
            ]);
            exit();
        }

        // ✅ CORRIGIDO: Editar processo
        if ($_POST['action'] === 'edit' && isset($_POST['id'])) {
            $numero = trim($_POST['numero_processo'] ?? $_POST['numero'] ?? '');
            
            $stmt = $db->prepare("
                UPDATE processos p
                INNER JOIN clientes c ON p.cliente_id = c.id
                SET 
                    p.titulo = :titulo,
                    p.numero_processo = :numero_processo,
                    p.numero = :numero,
                    p.cliente_id = :cliente_id,
                    p.valor_causa = :valor_causa,
                    p.data_distribuicao = :data_distribuicao,
                    p.vara = :vara,
                    p.comarca = :comarca,
                    p.uf = :uf,
                    p.observacoes = :observacoes,
                    p.updated_at = NOW()
                WHERE p.id = :id AND p.usuario_id = :usuario_id AND c.escritorio_id = :escritorio_id
            ");
            
            $result = $stmt->execute([
                ':id' => (int) $_POST['id'],
                ':usuario_id' => $usuario_id,
                ':escritorio_id' => $escritorio_id,
                ':titulo' => trim($_POST['titulo'] ?? ''),
                ':numero_processo' => $numero,
                ':numero' => $numero,
                ':cliente_id' => nullableInt($_POST['cliente_id'] ?? null),
                ':valor_causa' => parseMoneyValue($_POST['valor_causa'] ?? '0'),
                ':data_distribuicao' => nullableDate($_POST['data_distribuicao'] ?? ''),
                ':vara' => trim($_POST['vara'] ?? ''),
                ':comarca' => trim($_POST['comarca'] ?? ''),
                ':uf' => trim($_POST['uf'] ?? ''),
                ':observacoes' => trim($_POST['observacoes'] ?? '')
            ]);

            if ($stmt->rowCount() === 0) {
                $exists = $db->prepare("
                    SELECT p.id FROM processos p
                    INNER JOIN clientes c ON p.cliente_id = c.id
                    WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
                ");
                $exists->execute([(int) $_POST['id'], $usuario_id, $escritorio_id]);
                if (!$exists->fetchColumn()) {
                    throw new Exception('Processo nao encontrado');
                }
            }

            $cliente = fetchCliente($db, nullableInt($_POST['cliente_id'] ?? null), $escritorio_id);
            $initial = $cliente ? strtoupper(mb_substr($cliente['nome'], 0, 1, 'UTF-8')) : '?';

            echo json_encode([
                'success'     => true,
                'id'          => (int) $_POST['id'],
                'titulo'      => trim($_POST['titulo'] ?? ''),
                'numero'      => $numero,
                'valor_causa' => parseMoneyValue($_POST['valor_causa'] ?? '0'),
                'cliente_id'  => nullableInt($_POST['cliente_id'] ?? null),
                'cliente'     => $cliente,
                'initial'     => $initial
            ]);
            exit();
        }
        
        // ✅ CORRIGIDO: Excluir card
        if ($_POST['action'] === 'delete' && isset($_POST['id'])) {
            $stmt = $db->prepare("
                DELETE p FROM processos p
                INNER JOIN clientes c ON p.cliente_id = c.id
                WHERE p.id = ? AND p.usuario_id = ? AND c.escritorio_id = ?
            ");
            $stmt->execute([(int) $_POST['id'], $usuario_id, $escritorio_id]);

            if ($stmt->rowCount() === 0) {
                throw new Exception('Processo nao encontrado');
            }
            
            echo json_encode(['success' => true]);
            exit();
        }
        
        // Ação não reconhecida
        echo json_encode(['success' => false, 'error' => 'Ação não reconhecida']);
        exit();
        
    } catch (Exception $e) {
        http_response_code(500);
        error_log("Kanban API Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit();
    }
}

// ============================================================================
// CARREGAMENTO DE DADOS PARA EXIBIÇÃO
// ============================================================================

// Definição das colunas do Kanban
$columns = [
    'tratativa'     => ['label' => '💬 1ª Tratativa',    'color' => '#3b82f6'],
    'analise'       => ['label' => '🔍 2ª Análise',      'color' => '#8b5cf6'],
    'administrativo'=> ['label' => '📁 3ª Administrativo','color' => '#f59e0b'],
    'judicial'      => ['label' => '⚖️ 4ª Judicial',      'color' => '#ef4444'],
    'concluido'     => ['label' => '✅ 5ª Concluído',    'color' => '#10b981'],
    'desistente'    => ['label' => '❌ 6ª Desistente',   'color' => '#6b7280']
];

// ✅ CORRIGIDO: Busca os processos agrupados por fase (com JOIN e filtrando por escritório)
$cards = [];
foreach (array_keys($columns) as $fase) {
    $stmt = $db->prepare("
        SELECT p.id, p.titulo, COALESCE(NULLIF(p.numero_processo, ''), p.numero) AS numero, 
               p.cliente_id, p.valor_causa, p.data_distribuicao, p.vara, p.comarca, p.uf, p.observacoes 
        FROM processos p
        INNER JOIN clientes c ON p.cliente_id = c.id
        WHERE p.usuario_id = ? AND p.fase = ? AND c.escritorio_id = ?
        ORDER BY p.created_at DESC
    ");
    $stmt->execute([$usuario_id, $fase, $escritorio_id]);
    $cards[$fase] = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ✅ CORRIGIDO: Buscar clientes APENAS do escritório
$clientes = [];
$stmt = $db->prepare("SELECT id, nome, foto FROM clientes WHERE escritorio_id = ? ORDER BY nome ASC");
$stmt->execute([$escritorio_id]);
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $clientes[(int) $c['id']] = $c;
}

// Função helper para escape seguro de output HTML
function e($s): string {
    return htmlspecialchars((string) ($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <meta name="csrf-token" content="<?= $_SESSION['csrf_token'] ?>">
    <title>Kanban - AdvSystem</title>
    
    <!-- Preload de fonts para performance -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet"></noscript>
    
    <!-- Ícones e favicon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    
    <style>
        /* =====================================================================
           VARIÁVEIS CSS E RESET
           ===================================================================== */
        :root {
            --bg: #f3f4f6;
            --col: #ffffff;
            --text: #1f2937;
            --muted: #6b7280;
            --border: #e5e7eb;
            --p: #667eea;
            --p-dark: #4f46e5;
            --ok: #10b981;
            --w: #f59e0b;
            --err: #ef4444;
            --r: 12px;
            --rl: 16px;
            --sh: 0 2px 8px rgba(0,0,0,.05);
            --sh-hover: 0 8px 25px rgba(102,126,234,.15);
            --transition: cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: var(--bg);
            color: var(--text);
            margin-left: 280px;
            padding: 1rem;
            overflow-x: hidden;
            line-height: 1.5;
        }
        
        /* Sidebar responsiva */
        @media (max-width: 1024px) { body { margin-left: 80px; } }
        @media (max-width: 768px) {
            body { margin-left: 0; padding: 0.5rem; }
            .top { padding: 0.5rem; }
        }
        
        /* =====================================================================
           HEADER E FILTROS
           ===================================================================== */
        .top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 0.5rem;
            padding: 0.5rem 0;
        }
        .top h1 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--text);
        }
        
        .filters {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
            padding: 0.75rem;
            background: #fff;
            border-radius: var(--rl);
            box-shadow: var(--sh);
            border: 1px solid var(--border);
        }
        .filters input,
        .filters select {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--border);
            border-radius: var(--r);
            font-size: 0.9rem;
            background: #fff;
            transition: border-color 0.2s;
        }
        .filters input:focus,
        .filters select:focus {
            outline: none;
            border-color: var(--p);
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        .filters button {
            padding: 0.5rem 0.8rem;
            background: #f3f4f6;
            border: none;
            border-radius: var(--r);
            cursor: pointer;
            color: var(--muted);
            transition: all 0.2s;
        }
        .filters button:hover {
            background: var(--p);
            color: #fff;
        }
        
        /* =====================================================================
           BOARD - CONTAINER PRINCIPAL
           ===================================================================== */
        .board {
            display: flex;
            gap: 1rem;
            overflow-x: auto;
            padding: 0.5rem 0 2rem;
            min-height: calc(100vh - 180px);
            scroll-snap-type: x mandatory;
            -webkit-overflow-scrolling: touch;
            scrollbar-width: thin;
            scrollbar-color: rgba(0,0,0,.2) transparent;
        }
        .board::-webkit-scrollbar { height: 8px; }
        .board::-webkit-scrollbar-thumb {
            background: rgba(0,0,0,.2);
            border-radius: 4px;
        }
        .board::-webkit-scrollbar-thumb:hover {
            background: rgba(0,0,0,.3);
        }
        
        /* =====================================================================
           COLUNAS
           ===================================================================== */
        .col {
            flex: 0 0 280px;
            min-width: 200px;
            max-width: 250px;
            background: linear-gradient(180deg, #ffffff 0%, #fafafa 100%);
            border-radius: var(--rl);
            box-shadow: var(--sh);
            border: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            scroll-snap-align: start;
            transition: box-shadow 0.2s;
        }
        .col:hover { box-shadow: 0 4px 20px rgba(0,0,0,.08); }
        
        .col-h {
            padding: 0.85rem 1rem;
            border-bottom: 3px solid;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            font-size: 0.95rem;
            background: linear-gradient(90deg, rgba(102,126,234,0.08) 0%, transparent 100%);
            border-top-left-radius: var(--rl);
            border-top-right-radius: var(--rl);
        }
        
        .col-c {
            flex: 1;
            padding: 0.5rem;
            min-height: 150px;
            max-height: 65vh;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
            scrollbar-width: thin;
        }
        .col-c::-webkit-scrollbar { width: 4px; }
        .col-c::-webkit-scrollbar-thumb {
            background: rgba(0,0,0,.15);
            border-radius: 2px;
        }
        .col-c.over {
            background: rgba(102,126,234,.08);
            outline: 2px dashed var(--p);
            outline-offset: -4px;
            transition: background 0.2s;
        }
        
        /* =====================================================================
           CARDS
           ===================================================================== */
        .card {
            background: #fff;
            padding: 0.75rem;
            border-radius: var(--r);
            cursor: grab;
            border-left: 4px solid var(--p);
            transition: all 0.2s var(--transition);
            position: relative;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            border: 1px solid var(--border);
        }
        .card:hover {
            transform: translateY(-2px);
            box-shadow: var(--sh-hover);
            border-left-color: var(--p-dark);
            z-index: 2;
        }
        .card:active { cursor: grabbing; }
        .card.drag {
            opacity: 0.85;
            transform: scale(1.02) rotate(1deg);
            box-shadow: 0 15px 40px rgba(0,0,0,.2);
            z-index: 100;
            cursor: grabbing;
        }
        
        /* Conteúdo do card */
        .c-t {
            font-weight: 500;
            font-size: 0.95rem;
            margin-bottom: 0.35rem;
            line-height: 1.4;
            color: var(--text);
            word-break: break-word;
        }
        .c-n {
            font-family: ui-monospace, SFMono-Regular, monospace;
            font-size: 0.8rem;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 0.3rem;
        }
        .c-cli {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            margin-top: 0.5rem;
            font-size: 0.85rem;
            color: var(--muted);
        }
        .c-av {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--p), var(--p-dark));
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            font-weight: 600;
            flex-shrink: 0;
            overflow: hidden;
            border: 2px solid #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .c-av img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        
        /* Ações do card (hover desktop) */
        .c-act {
            position: absolute;
            top: 0.5rem;
            right: 0.5rem;
            display: none;
            gap: 0.25rem;
            background: rgba(255,255,255,0.95);
            padding: 2px;
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            backdrop-filter: blur(4px);
        }
        .card:hover .c-act { display: flex; }
        .c-act button {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 5px;
            padding: 4px 6px;
            cursor: pointer;
            font-size: 0.75rem;
            color: var(--muted);
            transition: all 0.15s;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 26px;
        }
        .c-act button:hover {
            background: var(--p);
            color: #fff;
            border-color: var(--p);
            transform: scale(1.05);
        }
        .c-act button.danger:hover {
            background: var(--err);
            border-color: var(--err);
        }
        
        /* Badge de contador com animação */
        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 20px;
            padding: 0 6px;
            background: rgba(102,126,234,0.15);
            color: var(--p-dark);
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.75rem;
            transition: transform 0.2s, background 0.2s;
        }
        .badge.updated { animation: pulse 0.3s ease; }
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.25); background: rgba(102,126,234,0.3); }
            100% { transform: scale(1); }
        }
        
        /* Toast notifications */
        .toast {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 0.75rem 1.25rem;
            border-radius: var(--r);
            background: #fff;
            box-shadow: 0 10px 40px rgba(0,0,0,0.15);
            z-index: 9999;
            animation: toastSlideIn 0.3s ease, fadeOut 0.3s ease 2.7s;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
            border-left: 4px solid var(--ok);
            max-width: 320px;
        }
        .toast.error { border-left-color: var(--err); color: var(--err); }
        .toast i { font-size: 1rem; }
        @keyframes toastSlideIn { from { opacity: 0; transform: translateX(100px); } to { opacity: 1; transform: translateX(0); } }
        @keyframes fadeOut { from { opacity: 1; } to { opacity: 0; } }
        
        /* Ações mobile (toque) */
        .c-actions-mobile {
            display: none;
            gap: 0.5rem;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px dashed var(--border);
        }
        .c-actions-mobile button {
            flex: 1;
            padding: 0.5rem;
            border: none;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 500;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.3rem;
            transition: transform 0.15s, box-shadow 0.15s;
        }
        .c-actions-mobile button:active { transform: scale(0.98); }
        .c-actions-mobile .btn-next {
            background: linear-gradient(135deg, var(--p), var(--p-dark));
            color: #fff;
        }
        .c-actions-mobile .btn-prev {
            background: #f3f4f6;
            color: var(--text);
        }
        
        /* Estados de toque/dispositivos móveis */
        @media (hover: none) and (pointer: coarse) {
            .card { cursor: default; }
            .card:active { transform: scale(0.99); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
            .c-act {
                display: flex !important;
                position: static;
                background: transparent;
                box-shadow: none;
                padding: 0;
            }
            .c-act button {
                background: #f3f4f6;
                width: auto;
                padding: 4px 8px;
            }
        }
        
        /* =====================================================================
           RESPONSIVIDADE MOBILE - OTIMIZADA
           ===================================================================== */
        @media (max-width: 768px) {
            body { margin-left: 0; padding: 0.5rem; font-size: 0.95rem; }
            
            .board {
                gap: 0.5rem;
                padding: 0.5rem 0 100px;
                scroll-snap-type: x mandatory;
                scroll-padding: 0.5rem;
            }
            
            .col {
                flex: 0 0 260px;
                min-width: 240px;
                max-width: 90vw;
                margin: 0 0.25rem 0.75rem;
                scroll-snap-align: start;
            }
            
            .col-h { padding: 0.6rem 0.75rem; font-size: 0.9rem; }
            .col-h .badge { min-width: 20px; height: 18px; padding: 0 5px; font-size: 0.7rem; }
            
            .col-c {
                min-height: 160px;
                max-height: 45vh;
                padding: 0.4rem;
                gap: 0.4rem;
            }
            
            .card {
                padding: 0.6rem;
                font-size: 0.9rem;
                min-height: auto;
                touch-action: manipulation;
            }
            .c-t { font-size: 0.9rem; margin-bottom: 0.25rem; overflow-wrap: break-word; }
            .c-n { font-size: 0.75rem; }
            .c-cli { margin-top: 0.35rem; font-size: 0.8rem; }
            .c-av { width: 22px; height: 22px; font-size: 0.65rem; }
            
            .c-act {
                display: flex !important;
                position: static;
                background: transparent;
                box-shadow: none;
                padding: 0;
                margin-bottom: 0.5rem;
            }
            .c-act button { width: 32px; height: 32px; padding: 0; font-size: 0.8rem; }
            
            .c-actions-mobile {
                display: flex !important;
                gap: 0.4rem;
                margin-top: 0.5rem;
                padding-top: 0.5rem;
                border-top: 1px dashed var(--border);
            }
            .c-actions-mobile button {
                padding: 0.6rem 0.4rem;
                font-size: 0.85rem;
                min-height: 44px;
            }
            
            .filters {
                flex-direction: column;
                align-items: stretch;
                padding: 0.6rem;
                gap: 0.4rem;
            }
            .filters input,
            .filters select {
                width: 100%;
                padding: 0.6rem 0.75rem;
                font-size: 1rem; /* evita zoom automático no iOS */
            }
            .filters button { width: 100%; padding: 0.6rem; }
            
            .top { padding: 0.25rem 0 0.5rem; margin-bottom: 0.5rem; }
            .top h1 { font-size: 1.25rem; }
            
            .toast {
                top: auto;
                bottom: 20px;
                right: 10px;
                left: 10px;
                max-width: none;
                font-size: 0.9rem;
            }
            
            /* Indicador de scroll horizontal */
            .board::after {
                content: '← deslize para ver mais →';
                position: sticky;
                bottom: 10px;
                left: 50%;
                transform: translateX(-50%);
                background: rgba(102,126,234,0.9);
                color: #fff;
                padding: 4px 12px;
                border-radius: 20px;
                font-size: 0.75rem;
                font-weight: 500;
                z-index: 50;
                pointer-events: none;
                animation: fadeHint 4s ease-in-out 2s forwards;
                white-space: nowrap;
            }
            @keyframes fadeHint {
                0%, 100% { opacity: 0; transform: translateX(-50%) translateY(10px); }
                20%, 80% { opacity: 0.9; transform: translateX(-50%) translateY(0); }
            }
            .board.scrolled::after { display: none; }
        }
        
        @media (max-width: 360px) {
            .col { flex: 0 0 230px; min-width: 220px; }
            .card { padding: 0.5rem; }
            .c-t { font-size: 0.85rem; }
            .c-actions-mobile button { font-size: 0.8rem; padding: 0.5rem 0.3rem; }
        }
        
        /* Acessibilidade: foco visível */
        :focus-visible {
            outline: 2px solid var(--p);
            outline-offset: 2px;
        }
        
        /* Utilitários */
        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0,0,0,0);
            white-space: nowrap;
            border: 0;
        }
        .hidden { display: none !important; }
        
        /* =====================================================================
           MODAL - ESTILOS
           ===================================================================== */
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            padding: 1rem;
            animation: fadeIn 0.2s ease;
        }
        .modal-overlay[hidden] { display: none; }
        
        .modal-container {
            background: #fff;
            border-radius: var(--rl);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 100%;
            max-width: 520px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            animation: slideUp 0.3s ease;
        }
        
        .modal-header {
            padding: 1rem 1.25rem;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(90deg, rgba(102,126,234,0.08), transparent);
        }
        .modal-header h2 {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .modal-close {
            background: none;
            border: none;
            font-size: 1.2rem;
            color: var(--muted);
            cursor: pointer;
            padding: 0.25rem;
            border-radius: 6px;
            transition: all 0.2s;
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .modal-close:hover {
            background: var(--err);
            color: #fff;
        }
        
        .modal-body {
            padding: 1rem 1.25rem;
            overflow-y: auto;
            flex: 1;
        }
        
        .modal-footer {
            padding: 1rem 1.25rem;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
            background: #fafafa;
        }
        
        /* Formulário */
        .form-group { margin-bottom: 0.85rem; }
        .form-group.required label::after { content: ' *'; color: var(--err); }
        .form-group label {
            display: block;
            font-size: 0.85rem;
            font-weight: 500;
            margin-bottom: 0.35rem;
            color: var(--text);
        }
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.55rem 0.75rem;
            border: 1px solid var(--border);
            border-radius: var(--r);
            font-size: 0.95rem;
            font-family: inherit;
            background: #fff;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .form-group textarea {
            min-height: 84px;
            resize: vertical;
        }
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--p);
            box-shadow: 0 0 0 3px rgba(102,126,234,0.15);
        }
        .form-group input::placeholder { color: #9ca3af; }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
        }
        
        /* Botões do modal */
        .btn-primary,
        .btn-secondary {
            padding: 0.6rem 1.25rem;
            border-radius: var(--r);
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            transition: all 0.2s;
            border: none;
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--p), var(--p-dark));
            color: #fff;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
        .btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }
        .btn-secondary {
            background: #f3f4f6;
            color: var(--text);
        }
        .btn-secondary:hover { background: #e5e7eb; }
        
        /* Preview do card */
        .card-preview {
            margin-top: 1rem;
            padding-top: 1rem;
            border-top: 1px dashed var(--border);
        }
        
        /* Animações */
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slideUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
        
        /* Loading state */
        .btn-loading { position: relative; pointer-events: none; }
        .btn-loading::after {
            content: '';
            position: absolute;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top-color: #fff;
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
            margin-left: 0.5rem;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        
        /* Responsividade do modal */
        @media (max-width: 768px) {
            .modal-container { max-height: 95vh; margin: 0.5rem; }
            .modal-body { padding: 0.85rem 1rem; }
            .form-row { grid-template-columns: 1fr; gap: 0.5rem; }
            .modal-footer { flex-direction: column-reverse; }
            .btn-primary, .btn-secondary {
                width: 100%;
                justify-content: center;
                padding: 0.75rem;
            }
        }
        
        /* Acessibilidade */
        .modal-overlay:focus,
        .modal-container:focus { outline: none; }
        
        /* Animação para cards novos */
        @keyframes cardSlideIn {
            from { opacity: 0; transform: translateY(-10px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .card.card-new { animation: cardSlideIn 0.3s ease forwards; }
        
        /* Preview título com ellipsis */
        #preview-titulo {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 100%;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>
    
    <main class="container">
        <div class="top">
            <h1><i class="fas fa-columns" aria-hidden="true"></i> Kanban</h1>
        </div>
        
        <div class="filters" role="search">
            <label for="f-q" class="sr-only">Buscar processos</label>
            <input type="search" id="f-q" placeholder="🔍 Buscar por título, número ou cliente..." 
                   style="flex:1;min-width:150px" aria-label="Buscar processos">
            
            <label for="f-cli" class="sr-only">Filtrar por cliente</label>
            <select id="f-cli" aria-label="Filtrar por cliente">
                <option value="">Todos os clientes</option>
                <?php foreach($clientes as $c): ?>
                    <option value="<?= e($c['id']) ?>"><?= e($c['nome']) ?></option>
                <?php endforeach; ?>
            </select>
            
            <button type="button" onclick="clearF()" 
                    aria-label="Limpar filtros"
                    style="padding:0.5rem 0.8rem;background:#f3f4f6;border:none;border-radius:var(--r);cursor:pointer">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div class="board" id="board" role="list" aria-label="Quadro kanban de processos">
            <?php foreach($columns as $f => $c): ?>
            <div class="col" role="region" aria-labelledby="col-<?= $f ?>">
                <div class="col-h" id="col-<?= $f ?>" style="border-color:<?= e($c['color']) ?>">
                    <span>
                        <?= e($c['label']) ?> 
                        <span id="cnt-<?= $f ?>" class="badge" aria-label="Quantidade de processos" role="status">
                            <?= count($cards[$f]) ?>
                        </span>
                    </span>
                    <button type="button" onclick="addCard('<?= $f ?>')" 
                            aria-label="Adicionar processo em <?= e($c['label']) ?>"
                            style="background:none;border:none;cursor:pointer;color:var(--muted);padding:4px"
                            title="Novo processo">
                        <i class="fas fa-plus" aria-hidden="true"></i>
                    </button>
                </div>
                
                <div class="col-c" data-fase="<?= $f ?>" 
                     ondragover="allowDrop(event)" 
                     ondrop="drop(event)"
                     ondragleave="dragLeave(event)"
                     role="list"
                     aria-label="Processos em <?= e($c['label']) ?>">
                    
                    <?php foreach($cards[$f] as $k): 
                        $cli = $clientes[$k['cliente_id']] ?? null;
                        $initial = $cli ? strtoupper(mb_substr($cli['nome'], 0, 1, 'UTF-8')) : '?';
                    ?>
                    <article class="card" 
                             draggable="true" 
                             data-id="<?= (int)$k['id'] ?>" 
                             ondragstart="drag(event)" 
                             ondragend="endDrag(event)"
                             role="listitem"
                             tabindex="0"
                             aria-label="Processo: <?= e($k['titulo'] ?? 'Sem título') ?>, número <?= e($k['numero'] ?? '-') ?>">
                        
                        <!-- Ações desktop -->
                        <div class="c-act" role="group" aria-label="Ações do processo">
                            <button type="button" onclick="edit(<?= (int)$k['id'] ?>)" 
                                    aria-label="Editar processo" title="Editar">
                                <i class="fas fa-pen" aria-hidden="true"></i>
                            </button>
                            <button type="button" onclick="del(<?= (int)$k['id'] ?>)" 
                                    class="danger" 
                                    aria-label="Excluir processo" title="Excluir">
                                <i class="fas fa-trash" aria-hidden="true"></i>
                            </button>
                        </div>
                        
                        <!-- Conteúdo -->
                        <div class="c-t"><?= e($k['titulo'] ?? 'Sem título') ?></div>
                        <div class="c-n"><i class="fas fa-hashtag" aria-hidden="true"></i> <?= e($k['numero'] ?? '-') ?></div>
                        
                        <?php if($cli): ?>
                        <div class="c-cli">
                            <div class="c-av" aria-hidden="true">
                                <?php if(!empty($cli['foto'])): ?>
                                    <img src="<?= e(strpos((string) $cli['foto'], '/') !== false ? $cli['foto'] : 'uploads/avatars/' . $cli['foto']) ?>" 
                                         alt="<?= e($cli['nome']) ?>"
                                         loading="lazy"
                                         onerror="this.parentElement.innerHTML='<?= e($initial) ?>'">
                                <?php else: ?>
                                    <?= e($initial) ?>
                                <?php endif; ?>
                            </div>
                            <span><?= e($cli['nome']) ?></span>
                        </div>
                        <?php endif; ?>
                        
                        <?php if(!empty($k['valor_causa']) && $k['valor_causa'] > 0): ?>
                            <div style="margin-top:4px;font-size:0.8rem;color:var(--ok);font-weight:500">
                                <i class="fas fa-coins" aria-hidden="true"></i> 
                                R$ <?= number_format($k['valor_causa'], 2, ',', '.') ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Ações mobile (toque) -->
                        <div class="c-actions-mobile" role="group" aria-label="Mover processo">
                            <button type="button" class="btn-prev" 
                                    onclick="moveCard(<?= (int)$k['id'] ?>, 'prev')"
                                    aria-label="Mover para fase anterior">
                                <i class="fas fa-arrow-left" aria-hidden="true"></i> Anterior
                            </button>
                            <button type="button" class="btn-next" 
                                    onclick="moveCard(<?= (int)$k['id'] ?>, 'next')"
                                    aria-label="Mover para próxima fase">
                                Próxima <i class="fas fa-arrow-right" aria-hidden="true"></i>
                            </button>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </main>

    <!-- =====================================================
         MODAL: Novo Processo
         ===================================================== -->
    <div id="modal-novo-processo" class="modal-overlay" role="dialog" aria-modal="true" 
         aria-labelledby="modal-title" hidden>
        <div class="modal-container">
            <div class="modal-header">
                <h2 id="modal-title"><i class="fas fa-plus-circle"></i> Novo Processo</h2>
                <button type="button" class="modal-close" onclick="closeModal()" aria-label="Fechar modal">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            
            <form id="form-novo-processo" onsubmit="saveProcess(event)">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" id="fase-input" name="fase" value="">
                
                <div class="modal-body">
                    <!-- Campo obrigatório -->
                    <div class="form-group required">
                        <label for="titulo">Título do Processo *</label>
                        <input type="text" id="titulo" name="titulo" 
                               placeholder="Ex: Ação de Cobrança - João Silva" 
                               required maxlength="200">
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="numero">Número do Processo</label>
                            <input type="text" id="numero" name="numero_processo" 
                                   placeholder="0000000-00.0000.0.00.0000" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="valor_causa">Valor da Causa</label>
                            <input type="text" id="valor_causa" name="valor_causa" 
                                   placeholder="R$ 0,00" oninput="formatCurrency(this)">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="cliente_id">Cliente</label>
                            <select id="cliente_id" name="cliente_id">
                                <option value="">Selecione...</option>
                                <?php foreach($clientes as $c): ?>
                                    <option value="<?= e($c['id']) ?>"><?= e($c['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="data_distribuicao">Data de Distribuição</label>
                            <input type="date" id="data_distribuicao" name="data_distribuicao" 
                                   max="<?= date('Y-m-d') ?>">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="vara">Vara</label>
                            <input type="text" id="vara" name="vara" 
                                   placeholder="Ex: 3ª Vara Cível" maxlength="100">
                        </div>
                        <div class="form-group">
                            <label for="comarca">Comarca</label>
                            <input type="text" id="comarca" name="comarca" 
                                   placeholder="Ex: São Paulo/SP" maxlength="100">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="uf">UF</label>
                            <select id="uf" name="uf">
                                <option value="">Selecione</option>
                                <?php foreach(['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
                                    <option value="<?= e($uf) ?>"><?= e($uf) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="observacoes">Observacoes</label>
                            <textarea id="observacoes" name="observacoes" rows="3" placeholder="Detalhes, prazos ou partes envolvidas"></textarea>
                        </div>
                    </div>

                    <!-- Preview do card -->
                    <div class="card-preview">
                        <small style="color:var(--muted);display:block;margin-bottom:0.5rem">
                            Pré-visualização:
                        </small>
                        <div class="card" style="margin:0;cursor:default;box-shadow:none;border:1px dashed var(--border)">
                            <div class="c-t" id="preview-titulo">Título do processo aparecerá aqui</div>
                            <div class="c-n"><i class="fas fa-hashtag"></i> <span id="preview-numero">-</span></div>
                            <div class="c-cli">
                                <div class="c-av" id="preview-avatar">?</div>
                                <span id="preview-cliente">Selecione um cliente</span>
                            </div>
                            <div id="preview-valor" style="margin-top:4px;font-size:0.8rem;color:var(--ok);display:none">
                                <i class="fas fa-coins"></i> <span></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal()">Cancelar</button>
                    <button type="submit" class="btn-primary" id="btn-salvar">
                        <i class="fas fa-save"></i> Salvar Processo
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // =====================================================================
        // CONFIGURAÇÕES GLOBAIS
        // =====================================================================
        const CONFIG = {
            csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
            fases: ['tratativa','analise','administrativo','judicial','concluido','desistente'],
            isMobile: () => window.innerWidth <= 768,
            isTouch: 'ontouchstart' in window || navigator.maxTouchPoints > 0
        };
        
        let dragId = null;
        let searchTimeout = null;
        let modalFocusHandler = null;
        let modalFase = null;
        
        // =====================================================================
        // DRAG & DROP (Desktop)
        // =====================================================================
        function drag(e) {
            if (CONFIG.isTouch && CONFIG.isMobile()) return;
            dragId = e.currentTarget.dataset.id;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', dragId);
            e.currentTarget.classList.add('drag');
        }
        
        function endDrag(e) {
            e.currentTarget.classList.remove('drag');
            document.querySelectorAll('.col-c').forEach(c => c.classList.remove('over'));
            dragId = null;
        }
        
        function allowDrop(e) {
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            const col = e.target.closest('.col-c');
            if (col) {
                document.querySelectorAll('.col-c').forEach(x => x.classList.remove('over'));
                col.classList.add('over');
            }
        }
        
        function dragLeave(e) {
            const col = e.target.closest('.col-c');
            if (col && !col.contains(e.relatedTarget)) {
                col.classList.remove('over');
            }
        }
        
        function drop(e) {
            e.preventDefault();
            const col = e.target.closest('.col-c');
            if (!col || !dragId) return;
            
            const fase = col.dataset.fase;
            const card = document.querySelector(`.card[data-id="${dragId}"]`);
            if (!card) return;
            
            const oldFase = card.closest('.col-c')?.dataset.fase;
            if (oldFase === fase) {
                col.classList.remove('over');
                return;
            }
            
            col.appendChild(card);
            col.classList.remove('over');
            
            updateCounter(oldFase, -1);
            updateCounter(fase, +1);
            saveMove(dragId, fase);
            dragId = null;
        }
        
        function updateCounter(fase, delta) {
            if (!fase) return;
            const el = document.getElementById('cnt-' + fase);
            if (el) {
                const current = parseInt(el.textContent) || 0;
                const newValue = Math.max(0, current + delta);
                el.textContent = newValue;
                el.classList.add('updated');
                setTimeout(() => el.classList.remove('updated'), 300);
            }
        }
        
        function saveMove(id, fase) {
            fetch('', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `action=move&id=${id}&fase=${fase}&csrf=${CONFIG.csrf}`
            })
            .then(r => r.json())
            .then(d => {
                if (!d.success) toast('Erro ao mover processo', 'error');
            })
            .catch(err => {
                console.error('Erro de rede:', err);
                toast('Erro de conexão', 'error');
            });
        }
        
        // =====================================================================
        // AÇÕES MOBILE (toque)
        // =====================================================================
        function moveCard(id, direction) {
            const card = document.querySelector(`.card[data-id="${id}"]`);
            if (!card) return;
            
            const currentCol = card.closest('.col-c');
            const currentFase = currentCol?.dataset.fase;
            if (!currentFase) return;
            
            const idx = CONFIG.fases.indexOf(currentFase);
            if (idx === -1) return;
            
            const newIdx = direction === 'next' ? idx + 1 : idx - 1;
            if (newIdx < 0 || newIdx >= CONFIG.fases.length) {
                toast(direction === 'next' ? 'Última fase atingida' : 'Primeira fase', 'error');
                return;
            }
            
            const newFase = CONFIG.fases[newIdx];
            const newCol = document.querySelector(`.col-c[data-fase="${newFase}"]`);
            
            if (newCol) {
                newCol.appendChild(card);
                updateCounter(currentFase, -1);
                updateCounter(newFase, +1);
                saveMove(id, newFase);
                
                const colLabel = newCol.closest('.col')?.querySelector('.col-h span')?.textContent?.trim() || newFase;
                toast(`Movido para ${colLabel}`);
            }
        }
        
        // =====================================================================
        // UTILITÁRIOS
        // =====================================================================
        function toast(message, type = 'success') {
            document.querySelectorAll('.toast').forEach(t => t.remove());
            
            const el = document.createElement('div');
            el.className = `toast ${type === 'error' ? 'error' : ''}`;
            el.setAttribute('role', 'alert');
            el.innerHTML = `
                <i class="fas fa-${type === 'error' ? 'circle-exclamation' : 'circle-check'}" aria-hidden="true"></i>
                <span>${message}</span>
            `;
            document.body.appendChild(el);
            setTimeout(() => el.remove(), 3000);
        }
        
        function clearF() {
            document.getElementById('f-q').value = '';
            document.getElementById('f-cli').value = '';
            applyFilters();
        }
        
        function applyFilters() {
            const q = document.getElementById('f-q').value.toLowerCase().trim();
            const cli = document.getElementById('f-cli').value;
            const cliText = document.getElementById('f-cli').options[document.getElementById('f-cli').selectedIndex]?.text.toLowerCase() || '';
            
            document.querySelectorAll('.card').forEach(card => {
                const titulo = card.querySelector('.c-t')?.textContent.toLowerCase() || '';
                const numero = card.querySelector('.c-n')?.textContent.toLowerCase() || '';
                const cliente = card.querySelector('.c-cli span')?.textContent.toLowerCase() || '';
                
                const matchSearch = !q || titulo.includes(q) || numero.includes(q) || cliente.includes(q);
                const matchClient = !cli || cliente.includes(cliText);
                
                const show = matchSearch && matchClient;
                card.style.display = show ? '' : 'none';
                card.setAttribute('aria-hidden', show ? 'false' : 'true');
            });
        }
        
        // Debounce na busca
        document.getElementById('f-q').addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(applyFilters, 300);
        });
        document.getElementById('f-cli').addEventListener('change', applyFilters);
        
        // Keyboard navigation nos cards
        document.querySelectorAll('.card').forEach(card => {
            card.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    if (!CONFIG.isMobile()) {
                        card.querySelector('.c-act button:first-child')?.click();
                    }
                }
            });
        });
        
        // Fecha ações mobile ao clicar fora
        document.addEventListener('click', (e) => {
            if (!e.target.closest('.card')) {
                document.querySelectorAll('.c-actions-mobile').forEach(el => {
                    if (el.style.display === 'flex') el.style.display = 'none';
                });
            }
        });
        
        // =====================================================================
        // FUNÇÕES DO MODAL
        // =====================================================================
        function openModal(fase) {
            modalFase = fase;
            document.getElementById('form-novo-processo').reset();
            document.getElementById('fase-input').value = fase;
            resetPreview();
            
            setTimeout(() => {
                document.getElementById('titulo')?.focus();
            }, 100);
            
            const modal = document.getElementById('modal-novo-processo');
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            
            modalFocusHandler = trapFocus(modal);
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal() {
            const modal = document.getElementById('modal-novo-processo');
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            
            if (modalFocusHandler) {
                document.removeEventListener('keydown', modalFocusHandler);
                modalFocusHandler = null;
            }
        }
        
        // Fecha modal ao clicar fora ou pressionar ESC
        document.getElementById('modal-novo-processo')?.addEventListener('click', (e) => {
            if (e.target.id === 'modal-novo-processo') {
                closeModal();
            }
        });
        
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !document.getElementById('modal-novo-processo')?.hidden) {
                closeModal();
            }
            if (e.key === 'Escape' && !document.getElementById('modal-editar-processo')?.hidden) {
                closeEditModal();
            }
        });
        
        // Trap de foco para acessibilidade
        function trapFocus(modal) {
            const focusable = modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
            if (focusable.length === 0) return null;
            
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            
            const handler = function(e) {
                if (e.key !== 'Tab') return;
                
                if (e.shiftKey) {
                    if (document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    }
                } else {
                    if (document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            };
            
            document.addEventListener('keydown', handler);
            return handler;
        }
        
        // =====================================================================
        // PREVIEW EM TEMPO REAL
        // =====================================================================
        function resetPreview() {
            document.getElementById('preview-titulo').textContent = 'Título do processo aparecerá aqui';
            document.getElementById('preview-numero').textContent = '-';
            document.getElementById('preview-cliente').textContent = 'Selecione um cliente';
            document.getElementById('preview-avatar').textContent = '?';
            document.getElementById('preview-valor').style.display = 'none';
        }
        
        document.getElementById('titulo')?.addEventListener('input', (e) => {
            document.getElementById('preview-titulo').textContent = e.target.value || 'Título do processo aparecerá aqui';
        });
        
        document.getElementById('numero')?.addEventListener('input', (e) => {
            document.getElementById('preview-numero').textContent = e.target.value || '-';
        });
        
        document.getElementById('cliente_id')?.addEventListener('change', (e) => {
            const select = e.target;
            const option = select.options[select.selectedIndex];
            const nome = option.text || 'Selecione um cliente';
            const initial = nome.charAt(0).toUpperCase();
            
            document.getElementById('preview-cliente').textContent = nome;
            document.getElementById('preview-avatar').textContent = initial;
        });
        
        document.getElementById('valor_causa')?.addEventListener('input', (e) => {
            const valor = e.target.value.replace(/[^\d,]/g, '');
            const preview = document.getElementById('preview-valor');
            
            if (valor && parseFloat(valor.replace(',', '.')) > 0) {
                preview.querySelector('span').textContent = `R$ ${valor}`;
                preview.style.display = 'block';
            } else {
                preview.style.display = 'none';
            }
        });
        
        // Formata moeda enquanto digita
        function formatCurrency(input) {
            let value = input.value.replace(/\D/g, '');
            value = (value / 100).toFixed(2) + '';
            value = value.replace('.', ',');
            value = value.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1.');
            input.value = value;
        }
        
        // =====================================================================
        // SALVAR PROCESSO (AJAX)
        // =====================================================================
        async function saveProcess(e) {
            e.preventDefault();
            
            const form = document.getElementById('form-novo-processo');
            const btn = document.getElementById('btn-salvar');
            const originalBtnText = btn.innerHTML;
            
            const titulo = document.getElementById('titulo').value.trim();
            
            if (!titulo) {
                toast('⚠️ Preencha o título do processo', 'error');
                document.getElementById('titulo').focus();
                return;
            }
            
            btn.classList.add('btn-loading');
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
            
            try {
                const formData = new FormData(form);
                
                const response = await fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams(formData).toString()
                });
                
                const result = await response.json();
                
                if (result.success && result.card) {
                    addCardToColumn(result.card);
                    updateCounter(result.card.fase, +1);
                    closeModal();
                    toast('✅ Processo criado com sucesso!');
                    form.reset();
                    resetPreview();
                } else {
                    toast('❌ ' + (result.error || 'Erro ao salvar'), 'error');
                }
            } catch (err) {
                console.error('Erro:', err);
                toast('❌ Erro de conexão ao salvar', 'error');
            } finally {
                btn.classList.remove('btn-loading');
                btn.disabled = false;
                btn.innerHTML = originalBtnText;
            }
        }
        
        // =====================================================================
        // INSERIR CARD NA COLUNA (sem reload)
        // =====================================================================
        function addCardToColumn(card) {
            const column = document.querySelector(`.col-c[data-fase="${card.fase}"]`);
            if (!column) return;
            
            // Monta o HTML do avatar (CAMPO CORRETO: 'foto')
            let avatarHtml = card.initial;
            if (card.cliente?.foto) {
                avatarHtml = `<img src="${escapeHtml(clienteFotoSrc(card.cliente.foto))}" alt="" loading="lazy" onerror="this.parentElement.innerHTML='${card.initial}'">`;
            }
            
            // Formata valor da causa
            const valorHtml = card.valor_causa > 0 
                ? `<div style="margin-top:4px;font-size:0.8rem;color:var(--ok);font-weight:500">
                    <i class="fas fa-coins" aria-hidden="true"></i> 
                    R$ ${Number(card.valor_causa).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2})}
                </div>`
                : '';
            
            // Monta HTML do cliente
            const clienteHtml = card.cliente 
                ? `<div class="c-cli">
                    <div class="c-av" aria-hidden="true">${avatarHtml}</div>
                    <span>${escapeHtml(card.cliente.nome)}</span>
                </div>`
                : '';
            
            const cardHtml = `
            <article class="card card-new" 
                     draggable="true" 
                     data-id="${card.id}" 
                     ondragstart="drag(event)" 
                     ondragend="endDrag(event)"
                     role="listitem"
                     tabindex="0"
                     aria-label="Processo: ${escapeHtml(card.titulo)}, número ${escapeHtml(card.numero || '-')}">
                
                <div class="c-act" role="group" aria-label="Ações do processo">
                    <button type="button" onclick="edit(${card.id})" aria-label="Editar processo" title="Editar">
                        <i class="fas fa-pen" aria-hidden="true"></i>
                    </button>
                    <button type="button" onclick="del(${card.id})" class="danger" aria-label="Excluir processo" title="Excluir">
                        <i class="fas fa-trash" aria-hidden="true"></i>
                    </button>
                </div>
                
                <div class="c-t">${escapeHtml(card.titulo)}</div>
                <div class="c-n"><i class="fas fa-hashtag" aria-hidden="true"></i> ${escapeHtml(card.numero || '-')}</div>
                
                ${clienteHtml}
                ${valorHtml}
                
                <div class="c-actions-mobile" role="group" aria-label="Mover processo">
                    <button type="button" class="btn-prev" onclick="moveCard(${card.id}, 'prev')" aria-label="Mover para fase anterior">
                        <i class="fas fa-arrow-left" aria-hidden="true"></i> Anterior
                    </button>
                    <button type="button" class="btn-next" onclick="moveCard(${card.id}, 'next')" aria-label="Mover para próxima fase">
                        Próxima <i class="fas fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            </article>`;
            
            column.insertAdjacentHTML('afterbegin', cardHtml);
            
            // Destaque temporário no novo card
            setTimeout(() => {
                const newCard = column.querySelector(`.card[data-id="${card.id}"]`);
                if (newCard) {
                    newCard.style.borderLeftColor = 'var(--ok)';
                    setTimeout(() => {
                        newCard.style.borderLeftColor = '';
                    }, 2000);
                }
            }, 100);
        }
        
        // Escape HTML para XSS prevention
        function escapeHtml(text) {
            if (typeof text !== 'string') return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function clienteFotoSrc(foto) {
            if (!foto) return '';
            if (/^(https?:)?\/\//.test(foto) || foto.startsWith('/') || foto.includes('/')) {
                return foto;
            }
            return `uploads/avatars/${foto}`;
        }
        
        // =====================================================================
        // FUNÇÕES PRINCIPAIS
        // =====================================================================
        function addCard(fase) {
            openModal(fase);
        }
        
        function edit(id) {
            // Busca os dados do card na DOM
            const card = document.querySelector(`.card[data-id="${id}"]`);
            if (!card) return;
            
            document.getElementById('edit-id').value    = id;
            document.getElementById('edit-titulo').value = card.querySelector('.c-t')?.textContent?.trim() || '';
            document.getElementById('edit-numero').value = (card.querySelector('.c-n')?.textContent?.replace('#','').trim()) || '';
            
            // Valor
            const valorEl = card.querySelector('[style*="color:var(--ok)"]');
            if (valorEl) {
                const rawVal = valorEl.textContent.replace('R$','').replace(/\./g,'').replace(',','.').trim();
                const num = parseFloat(rawVal);
                if (!isNaN(num)) {
                    document.getElementById('edit-valor').value = num.toLocaleString('pt-BR', {minimumFractionDigits:2,maximumFractionDigits:2});
                }
            } else {
                document.getElementById('edit-valor').value = '';
            }
            
            // Cliente - tenta achar pelo nome exibido no card
            const clienteNome = card.querySelector('.c-cli span')?.textContent?.trim() || '';
            const clienteSel  = document.getElementById('edit-cliente');
            clienteSel.value  = '';
            for (let opt of clienteSel.options) {
                if (opt.text.trim() === clienteNome) { clienteSel.value = opt.value; break; }
            }
            
            document.getElementById('edit-vara').value    = '';
            document.getElementById('edit-comarca').value = '';
            
            const modal = document.getElementById('modal-editar-processo');
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            setTimeout(() => document.getElementById('edit-titulo')?.focus(), 100);
        }

        edit = async function(id) {
            const modal = document.getElementById('modal-editar-processo');
            const form = document.getElementById('form-editar-processo');
            if (!modal || !form) return;

            form.reset();
            document.getElementById('edit-id').value = id;
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';

            try {
                const body = new URLSearchParams({
                    action: 'get',
                    id: String(id),
                    csrf: CONFIG.csrf
                });

                const response = await fetch('', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: body.toString()
                });
                const data = await response.json();

                if (!data.success || !data.processo) {
                    throw new Error(data.error || 'Processo nao encontrado');
                }

                const p = data.processo;
                document.getElementById('edit-id').value = p.id || id;
                document.getElementById('edit-titulo').value = p.titulo || '';
                document.getElementById('edit-numero').value = p.numero || '';
                document.getElementById('edit-cliente').value = p.cliente_id || '';
                document.getElementById('edit-vara').value = p.vara || '';
                document.getElementById('edit-comarca').value = p.comarca || '';
                document.getElementById('edit-uf').value = p.uf || '';
                document.getElementById('edit-observacoes').value = p.observacoes || '';

                const dataDistribuicao = p.data_distribuicao && p.data_distribuicao !== '0000-00-00'
                    ? p.data_distribuicao
                    : '';
                document.getElementById('edit-data-distribuicao').value = dataDistribuicao;

                const valor = Number(p.valor_causa || 0);
                document.getElementById('edit-valor').value = valor > 0
                    ? valor.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2})
                    : '';

                setTimeout(() => document.getElementById('edit-titulo')?.focus(), 100);
            } catch (err) {
                closeEditModal();
                toast('Erro: ' + err.message, 'error');
            }
        };
        
        function closeEditModal() {
            const modal = document.getElementById('modal-editar-processo');
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
        }
        
        document.getElementById('modal-editar-processo')?.addEventListener('click', e => {
            if (e.target.id === 'modal-editar-processo') closeEditModal();
        });
        
        async function saveEdit(e) {
            e.preventDefault();
            const form = document.getElementById('form-editar-processo');
            const btn  = document.getElementById('btn-salvar-edit');
            const orig = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Salvando...';
            
            try {
                const formData = new FormData(form);
                const res  = await fetch('', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: new URLSearchParams(formData).toString()
                });
                const data = await res.json();
                
                if (data.success) {
                    // Atualiza card na DOM
                    const id   = data.id;
                    const card = document.querySelector(`.card[data-id="${id}"]`);
                    if (card) {
                        card.querySelector('.c-t').textContent = data.titulo;
                        card.querySelector('.c-n').innerHTML = `<i class="fas fa-hashtag"></i> ${escapeHtml(String(data.numero || '-'))}`;
                        
                        // Valor
                        let valorEl = card.querySelector('[style*="color:var(--ok)"]');
                        if (data.valor_causa > 0) {
                            const valFmt = Number(data.valor_causa).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
                            if (valorEl) {
                                valorEl.innerHTML = `<i class="fas fa-coins"></i> R$ ${valFmt}`;
                            } else {
                                const div = document.createElement('div');
                                div.style.cssText = 'margin-top:4px;font-size:0.8rem;color:var(--ok);font-weight:500';
                                div.innerHTML = `<i class="fas fa-coins"></i> R$ ${valFmt}`;
                                const valorAnchor = card.querySelector('.c-cli') || card.querySelector('.c-n');
                                valorAnchor?.after(div) || card.appendChild(div);
                            }
                        } else if (valorEl) {
                            valorEl.remove();
                        }
                        
                        // Cliente
                        let cliEl = card.querySelector('.c-cli');
                        if (data.cliente) {
                            const initial = data.initial;
                            const avatarHtml = data.cliente.foto
                                ? `<img src="${escapeHtml(clienteFotoSrc(data.cliente.foto))}" alt="" loading="lazy" onerror="this.parentElement.innerHTML='${initial}'">`
                                : initial;
                            if (!cliEl) {
                                cliEl = document.createElement('div');
                                cliEl.className = 'c-cli';
                                card.querySelector('.c-n')?.after(cliEl);
                            }
                            cliEl.innerHTML = `<div class="c-av" aria-hidden="true">${avatarHtml}</div><span>${escapeHtml(data.cliente.nome)}</span>`;
                        } else if (cliEl) {
                            cliEl.remove();
                        }
                    }
                    closeEditModal();
                    toast('✅ Processo atualizado!');
                } else {
                    toast('❌ ' + (data.error || 'Erro ao salvar'), 'error');
                }
            } catch(err) {
                toast('❌ Erro de conexão', 'error');
            } finally {
                btn.disabled  = false;
                btn.innerHTML = orig;
            }
        }
        
function del(id) {
    console.log('🗑️ Tentando excluir processo ID:', id);
    
    if (!confirm('⚠️ Tem certeza que deseja excluir este processo?\n\nEsta ação não pode ser desfeita.')) {
        console.log('❌ Exclusão cancelada pelo usuário');
        return;
    }
    
    console.log('📡 Enviando requisição AJAX...', {
        action: 'delete',
        id: id,
        csrf: CONFIG.csrf?.substring(0, 8) + '...'
    });
    
    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `action=delete&id=${id}&csrf=${CONFIG.csrf}`
    })
    .then(async r => {
        console.log('📥 Resposta HTTP:', r.status, r.ok);
        const text = await r.text();
        console.log('📄 Resposta raw:', text);
        try {
            return JSON.parse(text);
        } catch(e) {
            console.error('❌ Falha ao parsear JSON:', e);
            throw new Error('Resposta inválida do servidor');
        }
    })
    .then(d => {
        console.log('✅ Dados JSON:', d);
        if (d.success) {
            const card = document.querySelector(`.card[data-id="${id}"]`);
            if (card) {
                const fase = card.closest('.col-c')?.dataset.fase;
                card.style.transition = 'all 0.3s ease';
                card.style.opacity = '0';
                card.style.transform = 'scale(0.9)';
                setTimeout(() => {
                    card.remove();
                    updateCounter(fase, -1);
                    toast('✅ Processo excluído com sucesso');
                    console.log('🗑️ Card removido da DOM');
                }, 300);
            } else {
                console.warn('⚠️ Card não encontrado na DOM para ID:', id);
                toast('Processo excluído, mas não encontrado na tela. Recarregue se necessário.');
            }
        } else {
            console.error('❌ Erro na exclusão:', d.error);
            toast('❌ Erro: ' + (d.error || 'Desconhecido'), 'error');
        }
    })
    .catch(err => {
        console.error('💥 Erro crítico no fetch:', err);
        toast('❌ Erro de conexão: ' + err.message, 'error');
    });
}
        
        // =====================================================================
        // INICIALIZAÇÃO
        // =====================================================================
        document.addEventListener('DOMContentLoaded', () => {
            if (CONFIG.isTouch) {
                document.body.classList.add('touch-device');
            }
            document.getElementById('modal-editar-processo')?.addEventListener('click', e => {
                if (e.target.id === 'modal-editar-processo') closeEditModal();
            });
            
            console.log('🚀 Kanban v2.2 carregado | Usuário ID: <?= $usuario_id ?>');
            
            // Mobile scroll hint
            if (CONFIG.isMobile()) {
                const board = document.getElementById('board');
                if (board) {
                    board.addEventListener('scroll', function hintScroll() {
                        board.classList.add('scrolled');
                        board.removeEventListener('scroll', hintScroll);
                    }, { passive: true });
                    
                    let startX = 0;
                    board.addEventListener('touchstart', (e) => {
                        startX = e.touches[0].clientX;
                    }, { passive: true });
                    
                    board.addEventListener('touchend', (e) => {
                        const endX = e.changedTouches[0].clientX;
                        const diff = startX - endX;
                        if (Math.abs(diff) > 50) {
                            const snapTo = diff > 0 
                                ? board.scrollLeft + 280
                                : board.scrollLeft - 280;
                            board.scrollTo({
                                left: Math.max(0, snapTo),
                                behavior: 'smooth'
                            });
                        }
                    }, { passive: true });
                }
            }
        });
        
        // Previne scroll do body durante drag em mobile
        document.body.addEventListener('touchmove', (e) => {
            if (dragId) e.preventDefault();
        }, { passive: false });
    </script>
    <!-- ===================== MODAL EDITAR PROCESSO ===================== -->
    <div id="modal-editar-processo" class="modal-overlay" role="dialog" aria-modal="true"
         aria-labelledby="edit-modal-title" hidden>
        <div class="modal-container">
            <div class="modal-header">
                <h2 id="edit-modal-title"><i class="fas fa-pen-to-square"></i> Editar Processo</h2>
                <button type="button" class="modal-close" onclick="closeEditModal()" aria-label="Fechar">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <form id="form-editar-processo" onsubmit="saveEdit(event)">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf_token'] ?>">
                <input type="hidden" id="edit-id" name="id" value="">
                <div class="modal-body">
                    <div class="form-group required">
                        <label for="edit-titulo">Título do Processo *</label>
                        <input type="text" id="edit-titulo" name="titulo" required maxlength="200">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit-numero">Número do Processo</label>
                            <input type="text" id="edit-numero" name="numero_processo" maxlength="50">
                        </div>
                        <div class="form-group">
                            <label for="edit-valor">Valor da Causa</label>
                            <input type="text" id="edit-valor" name="valor_causa" placeholder="R$ 0,00" oninput="formatCurrency(this)">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit-cliente">Cliente</label>
                            <select id="edit-cliente" name="cliente_id">
                                <option value="">Selecione...</option>
                                <?php foreach($clientes as $c): ?>
                                    <option value="<?= e($c['id']) ?>"><?= e($c['nome']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="edit-vara">Vara</label>
                            <input type="text" id="edit-vara" name="vara" maxlength="100">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="edit-comarca">Comarca</label>
                        <input type="text" id="edit-comarca" name="comarca" maxlength="100">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="edit-data-distribuicao">Data de Distribuicao</label>
                            <input type="date" id="edit-data-distribuicao" name="data_distribuicao" max="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="form-group">
                            <label for="edit-uf">UF</label>
                            <select id="edit-uf" name="uf">
                                <option value="">Selecione</option>
                                <?php foreach(['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'] as $uf): ?>
                                    <option value="<?= e($uf) ?>"><?= e($uf) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="edit-observacoes">Observacoes</label>
                        <textarea id="edit-observacoes" name="observacoes" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeEditModal()">Cancelar</button>
                    <button type="submit" class="btn-primary" id="btn-salvar-edit">
                        <i class="fas fa-save"></i> Salvar Alterações
                    </button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
