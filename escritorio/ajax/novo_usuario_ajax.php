<?php
session_start();
require_once '../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'error' => 'Não autorizado']);
    exit;
}

$db = Database::getConnection();
$escritorio_id = $_SESSION['escritorio_id'] ?? null;

// Se não tem escritorio_id na sessão, buscar do banco
if (!$escritorio_id) {
    $stmt = $db->prepare("SELECT escritorio_id FROM usuarios WHERE id = ?");
    $stmt->execute([$_SESSION['usuario_id']]);
    $escritorio_id = $stmt->fetchColumn();
}

$nome = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');
$telefone = trim($_POST['telefone'] ?? '');
$cargo = $_POST['tipo'] ?? 'advogado'; // O formulário manda 'tipo', mas a coluna é 'cargo'
$senha = $_POST['senha'] ?? '';
$ativo = isset($_POST['ativo']) ? 1 : 0;

if (!$nome || !$email || strlen($senha) < 6) {
    echo json_encode(['success' => false, 'error' => 'Preencha todos os campos obrigatórios (senha mínimo 6 caracteres)']);
    exit;
}

try {
    // Verificar se email já existe
    $stmt = $db->prepare("SELECT id FROM usuarios WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Este email já está cadastrado']);
        exit;
    }
    
    $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
    
    // CORREÇÃO: usar 'cargo' em vez de 'tipo', e 'nivel_acesso' = 'usuario'
    $stmt = $db->prepare("INSERT INTO usuarios 
        (nome, email, telefone, cargo, senha, ativo, escritorio_id, nivel_acesso, plano_atual, created_at) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 'usuario', 'basico', NOW())");
    $stmt->execute([$nome, $email, $telefone, $cargo, $senha_hash, $ativo, $escritorio_id]);
    
    echo json_encode(['success' => true, 'message' => 'Usuário criado com sucesso!']);
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}