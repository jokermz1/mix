<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
require_once '../../config/database.php';

header('Content-Type: application/json');

// Verificar autenticação
if (!isset($_SESSION['usuario_id'])) {
    echo json_encode(['success' => false, 'error' => 'Não autorizado']);
    exit;
}

// Verificar permissão para redefinir senha
// CORREÇÃO: usar 'cargo' em vez de 'tipo'
$nivel_acesso = $_SESSION['nivel_acesso'] ?? 'usuario';
$cargo = $_SESSION['cargo'] ?? '';

if ($nivel_acesso !== 'admin' && $cargo !== 'admin' && $nivel_acesso !== 'superadmin') {
    echo json_encode(['success' => false, 'error' => 'Sem permissão para redefinir senhas']);
    exit;
}

$db = Database::getConnection();
$user_id = (int) ($_POST['user_id'] ?? 0);
$action = $_POST['action'] ?? '';

if ($user_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'ID de usuário inválido']);
    exit;
}

function gerarSenhaAleatoria($tamanho = 8) {
    $caracteres = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$';
    $senha = '';
    for ($i = 0; $i < $tamanho; $i++) {
        $senha .= $caracteres[random_int(0, strlen($caracteres) - 1)];
    }
    return $senha;
}

try {
    if ($action === 'gerar_senha') {
        $nova_senha = gerarSenhaAleatoria();
        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE usuarios SET senha = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$senha_hash, $user_id]);
        echo json_encode(['success' => true, 'nova_senha' => $nova_senha]);
        
    } elseif ($action === 'definir_senha') {
        $nova_senha = $_POST['nova_senha'] ?? '';
        $confirmar_senha = $_POST['confirmar_senha'] ?? '';
        
        if (strlen($nova_senha) < 6) {
            echo json_encode(['success' => false, 'error' => 'A senha deve ter no mínimo 6 caracteres']);
            exit;
        }
        
        if ($nova_senha !== $confirmar_senha) {
            echo json_encode(['success' => false, 'error' => 'As senhas não coincidem']);
            exit;
        }
        
        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE usuarios SET senha = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$senha_hash, $user_id]);
        echo json_encode(['success' => true, 'message' => 'Senha alterada com sucesso!']);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Ação inválida']);
    }
    
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Erro no banco de dados: ' . $e->getMessage()]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Erro: ' . $e->getMessage()]);
}
?>