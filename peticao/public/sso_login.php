<?php
/**
 * SSO - Validador de Token
 * Sistema: Petição (fusionuba_peticao)
 * Arquivo: /advogado/peticao/public/sso_login.php
 *
 * Recebe o token gerado pelo sistema de advocacia,
 * valida, cria a sessão do sistema de petição e redireciona
 * para o dashboard do customer.
 */

declare(strict_types=1);

// Bootstrap do sistema de petição (ajuste o caminho se necessário)
require __DIR__ . '/../app/init.php';

// ---------------------------------------------------------------
// 0. Pega e valida o token da URL
// ---------------------------------------------------------------
$token = trim((string)($_GET['token'] ?? ''));

if ($token === '' || strlen($token) !== 64) {
    sso_fail('Token inválido.');
}

// ---------------------------------------------------------------
// 1. Busca o token no banco do ADVOCACIA (mesmo banco compartilhado
//    após a mesclagem, ou use uma segunda conexão PDO se separados)
// ---------------------------------------------------------------
try {
    // $conn já vem do init.php do sistema de petição.
    // Se os dois sistemas usam o MESMO banco (mesclagem opção 2),
    // $conn já funciona aqui.
    // Se ainda são bancos separados, instancie uma nova PDO apontando
    // para sistemadoadv_jonathan abaixo:
    //
    // $conn = new PDO('mysql:host=localhost;dbname=sistemadoadv_jonathan;charset=utf8mb4',
    //                 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $stmt = $conn->prepare("
        SELECT *
        FROM sso_tokens
        WHERE token     = :token
          AND used      = 0
          AND expires_at > NOW()
        LIMIT 1
    ");
    $stmt->bindValue(':token', $token);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('[SSO] Erro ao consultar token: ' . $e->getMessage());
    sso_fail('Erro interno. Tente novamente.');
}

if (!$row) {
    sso_fail('Token expirado ou já utilizado.');
}

// ---------------------------------------------------------------
// 2. Marca o token como usado (one-time use)
// ---------------------------------------------------------------
try {
    $upd = $conn->prepare("UPDATE sso_tokens SET used = 1 WHERE id = :id");
    $upd->execute([':id' => (int)$row['id']]);
} catch (Throwable $e) {
    error_log('[SSO] Erro ao marcar token: ' . $e->getMessage());
}

// ---------------------------------------------------------------
// 3. Busca (ou cria) o usuário no banco do sistema de petição
//    A tabela `users` da fusionuba usa: id, name, email, password_hash, role, tenant_id, status
// ---------------------------------------------------------------
try {
    $stUser = $conn->prepare("
        SELECT id, name, email, role, tenant_id, status
        FROM pet_users
        WHERE email = :email
        LIMIT 1
    ");
    $stUser->bindValue(':email', $row['email']);
    $stUser->execute();
    $user = $stUser->fetch(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('[SSO] Erro ao buscar usuário: ' . $e->getMessage());
    sso_fail('Erro ao autenticar usuário.');
}

// Se o usuário não existir ainda no sistema de petição,
// criamos automaticamente com role 'customer'
if (!$user) {
    try {
        $ins = $conn->prepare("
            INSERT INTO pet_users (name, email, password_hash, role, status, created_at)
            VALUES (:name, :email, :pass, 'customer', 'active', NOW())
        ");
        // Senha inacessível (o usuário nunca fará login direto aqui via senha)
        $ins->execute([
            ':name'  => explode('@', $row['email'])[0], // usa parte do email como nome provisório
            ':email' => $row['email'],
            ':pass'  => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
        ]);
        $newId = (int)$conn->lastInsertId();

        $user = [
            'id'        => $newId,
            'name'      => explode('@', $row['email'])[0],
            'email'     => $row['email'],
            'role'      => 'customer',
            'tenant_id' => null,
            'status'    => 'active',
        ];
    } catch (Throwable $e) {
        error_log('[SSO] Erro ao criar usuário: ' . $e->getMessage());
        sso_fail('Não foi possível criar sua conta no sistema de petição.');
    }
}

// Verifica se a conta está ativa
if (($user['status'] ?? 'active') !== 'active') {
    sso_fail('Sua conta no sistema de petição está bloqueada.');
}

// ---------------------------------------------------------------
// 4. Cria a sessão do sistema de petição
// ---------------------------------------------------------------
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
session_regenerate_id(true);

$_SESSION['user_id']    = (int)$user['id'];
$_SESSION['user_name']  = (string)$user['name'];
$_SESSION['user_email'] = (string)$user['email'];
$_SESSION['user_role']  = (string)$user['role'];
$_SESSION['tenant_id']  = isset($user['tenant_id']) ? (int)$user['tenant_id'] : null;
$_SESSION['sso']        = true; // flag para saber que veio via SSO

// Atualiza last_login_at se a coluna existir
try {
    $conn->prepare("UPDATE pet_users SET last_login_at = NOW() WHERE id = :id")
         ->execute([':id' => (int)$user['id']]);
} catch (Throwable) {}

// ---------------------------------------------------------------
// 5. Redireciona para o dashboard
// ---------------------------------------------------------------
$redirect = 'customer/index.php';

if ($_SESSION['user_role'] === 'admin') {
    $redirect = 'admin/index.php';
} elseif (in_array($_SESSION['user_role'], ['institution_admin', 'institution_manager'], true)) {
    $redirect = 'institution/index.php';
}

header('Location: ' . $redirect);
exit;

// ---------------------------------------------------------------
// Helper de erro
// ---------------------------------------------------------------
function sso_fail(string $msg): never
{
    error_log('[SSO] Falha: ' . $msg);
    // Redireciona para o login normal do sistema de petição com mensagem de erro
    header('Location: login.php?erro=' . urlencode($msg));
    exit;
}