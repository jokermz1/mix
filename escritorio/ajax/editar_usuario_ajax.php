<?php
session_start();
require_once '../../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'error' => 'Não autorizado']);
    exit;
}

$db = Database::getConnection();
$id = (int) ($_POST['user_id'] ?? 0);
$nome = trim($_POST['nome'] ?? '');
$email = trim($_POST['email'] ?? '');
$telefone = trim($_POST['telefone'] ?? '');
$cargo = $_POST['tipo'] ?? 'advogado'; // O formulário manda 'tipo', mas a coluna é 'cargo'
$ativo = isset($_POST['ativo']) ? 1 : 0;
$nova_senha = $_POST['senha'] ?? '';

if (!$nome || !$email) {
    echo json_encode(['success' => false, 'error' => 'Nome e email são obrigatórios']);
    exit;
}

try {
    if (!empty($nova_senha)) {
        if (strlen($nova_senha) < 6) {
            echo json_encode(['success' => false, 'error' => 'Senha deve ter no mínimo 6 caracteres']);
            exit;
        }
        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
        // CORREÇÃO: 'tipo' → 'cargo'
        $stmt = $db->prepare("UPDATE usuarios SET nome = ?, email = ?, telefone = ?, cargo = ?, ativo = ?, senha = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$nome, $email, $telefone, $cargo, $ativo, $senha_hash, $id]);
    } else {
        // CORREÇÃO: 'tipo' → 'cargo'
        $stmt = $db->prepare("UPDATE usuarios SET nome = ?, email = ?, telefone = ?, cargo = ?, ativo = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$nome, $email, $telefone, $cargo, $ativo, $id]);
    }
    
    echo json_encode(['success' => true, 'message' => 'Usuário atualizado com sucesso!']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>