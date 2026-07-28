<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class LoginController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    public static function show(string $erro = ''): void
    {
        require dirname(__DIR__) . '/Views/auth/login.php';
    }

    public static function submit(PDO $db): void
    {
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        $email = trim((string)($_POST['email'] ?? ''));
        $senha = (string)($_POST['senha'] ?? '');

        if ($email === '' || $senha === '') {
            self::fail('Por favor, preencha todos os campos.', $isAjax);
        }

        // ✅ NOVA TABELA/COLUNAS (com prefixo)
        $stmt = $db->prepare("
            SELECT id, name, email, password_hash, role, tenant_id, status
            FROM " . self::table('users') . "
            WHERE email = :email
            LIMIT 1
        ");
        $stmt->bindValue(':email', $email);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            self::fail('E-mail ou senha incorretos.', $isAjax);
        }

        if (($user['status'] ?? 'active') !== 'active') {
            self::fail('Conta bloqueada ou pendente.', $isAjax);
        }

        if (!password_verify($senha, (string)$user['password_hash'])) {
            self::fail('E-mail ou senha incorretos.', $isAjax);
        }

        // sessão segura
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        session_regenerate_id(true);

        // sessão padronizada (evita misturar "usuario_*" com "user_*")
        $_SESSION['user_id']    = (int)$user['id'];
        $_SESSION['user_name']  = (string)$user['name'];
        $_SESSION['user_email'] = (string)$user['email'];
        $_SESSION['user_role']  = (string)$user['role'];
        $_SESSION['tenant_id']  = isset($user['tenant_id']) ? (int)$user['tenant_id'] : null;

        // atualizar last_login_at (boa prática)
        $upd = $db->prepare("UPDATE " . self::table('users') . " SET last_login_at = NOW() WHERE id = :id");
        $upd->execute([':id' => (int)$user['id']]);

        // ✅ redirect por role
        //$redirect = 'editor.php';
        $redirect = 'customer/index.php';
        //$redirect = 'customer/editor.php';
        if ($_SESSION['user_role'] === 'admin') {
            $redirect = 'admin/index.php';
        } elseif (in_array($_SESSION['user_role'], ['institution_admin','institution_manager'], true)) {
            $redirect = 'institution/index.php';
        }

        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'redirect' => $redirect], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Location: ' . $redirect);
        exit;
    }

    private static function fail(string $msg, bool $isAjax): void
    {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => $msg], JSON_UNESCAPED_UNICODE);
            exit;
        }

        self::show($msg);
        exit;
    }
}