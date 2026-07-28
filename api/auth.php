<?php
/**
 * API de Autenticação - Login, Logout, Recuperação de senha
 */

session_start();
require_once '../config/database.php';

$database = new Database();
$db = $database->getConnection();

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

try {
    switch($method) {
        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            
            if ($action == 'login') {
                // Login
                $email = $data['email'] ?? '';
                $senha = $data['senha'] ?? '';
                
                $query = "SELECT * FROM usuarios WHERE email = :email AND ativo = 1";
                $stmt = $db->prepare($query);
                $stmt->execute([':email' => $email]);
                $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($usuario && password_verify($senha, $usuario['senha'])) {
                    $_SESSION['usuario_id'] = $usuario['id'];
                    $_SESSION['usuario_nome'] = $usuario['nome'];
                    $_SESSION['usuario_tipo'] = $usuario['tipo'];
                    $_SESSION['usuario_nivel'] = $usuario['nivel_acesso'];
                    
                    // Atualizar último acesso
                    $update = "UPDATE usuarios SET ultimo_acesso = NOW(), ip_ultimo_acesso = :ip WHERE id = :id";
                    $stmt = $db->prepare($update);
                    $stmt->execute([
                        ':ip' => $_SERVER['REMOTE_ADDR'],
                        ':id' => $usuario['id']
                    ]);
                    
                    echo json_encode([
                        'success' => true,
                        'usuario' => [
                            'id' => $usuario['id'],
                            'nome' => $usuario['nome'],
                            'email' => $usuario['email'],
                            'tipo' => $usuario['tipo'],
                            'nivel' => $usuario['nivel_acesso']
                        ]
                    ]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Email ou senha inválidos']);
                }
            } 
            elseif ($action == 'recuperar_senha') {
                $email = $data['email'] ?? '';
                
                // Verificar se email existe
                $query = "SELECT id, nome FROM usuarios WHERE email = :email";
                $stmt = $db->prepare($query);
                $stmt->execute([':email' => $email]);
                $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($usuario) {
                    // Gerar token
                    $token = bin2hex(random_bytes(32));
                    $expira = date('Y-m-d H:i:s', strtotime('+1 hour'));
                    
                    $update = "UPDATE usuarios SET reset_token = :token, reset_expira = :expira WHERE id = :id";
                    $stmt = $db->prepare($update);
                    $stmt->execute([
                        ':token' => $token,
                        ':expira' => $expira,
                        ':id' => $usuario['id']
                    ]);
                    
                    // Aqui você enviaria o email com o link de recuperação
                    $link = "https://{$_SERVER['HTTP_HOST']}/resetar_senha.php?token=" . $token;
                    
                    echo json_encode([
                        'success' => true,
                        'message' => 'Email de recuperação enviado',
                        'link' => $link // Apenas para desenvolvimento
                    ]);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Email não encontrado']);
                }
            }
            elseif ($action == 'resetar_senha') {
                $token = $data['token'] ?? '';
                $nova_senha = $data['nova_senha'] ?? '';
                
                $query = "SELECT id FROM usuarios WHERE reset_token = :token AND reset_expira > NOW()";
                $stmt = $db->prepare($query);
                $stmt->execute([':token' => $token]);
                $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($usuario) {
                    $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
                    $update = "UPDATE usuarios SET senha = :senha, reset_token = NULL, reset_expira = NULL WHERE id = :id";
                    $stmt = $db->prepare($update);
                    $stmt->execute([
                        ':senha' => $senha_hash,
                        ':id' => $usuario['id']
                    ]);
                    
                    echo json_encode(['success' => true, 'message' => 'Senha alterada com sucesso']);
                } else {
                    echo json_encode(['success' => false, 'error' => 'Token inválido ou expirado']);
                }
            }
            elseif ($action == 'logout') {
                session_destroy();
                echo json_encode(['success' => true]);
            }
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
?>