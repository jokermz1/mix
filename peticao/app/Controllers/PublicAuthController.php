<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class PublicAuthController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    private static function baseUrl(): string
    {
        return function_exists('app_base') ? app_base() : '';
    }

    private static function normalizeReturn(string $return, string $fallback): string
    {
        $r = trim($return);
        // evita open redirect
        if ($r === '' || $r[0] !== '/' || str_starts_with($r, '//')) {
            return $fallback;
        }
        return $r;
    }

    private static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_set_cookie_params([
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => false,
            ]);
            session_start();
        }
    }

    private static function ensureTables(PDO $pdo): void
    {
        $table = self::table('public_users');
        $pdo->exec("CREATE TABLE IF NOT EXISTS `$table` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public static function showRegister(PDO $pdo, string $error = ''): void
    {
        self::startSession();
        self::ensureTables($pdo);
        $baseUrl = self::baseUrl();
        $fallback = $baseUrl . '/respond/dashboard.php';
        $return = self::normalizeReturn((string)($_GET['return'] ?? $_GET['next'] ?? ''), $fallback);
        require dirname(__DIR__) . '/Views/public/register.php';
    }

    public static function submitRegister(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);

        $baseUrl = self::baseUrl();
        $fallback = $baseUrl . '/respond/dashboard.php';
        $return = self::normalizeReturn((string)($_POST['return'] ?? $_POST['next'] ?? ''), $fallback);
        $name  = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');

        if ($name === '' || $email === '' || $pass === '') {
            self::renderRegister($pdo, 'Preencha nome, email e senha.', $return);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::renderRegister($pdo, 'Email inválido.', $return);
            return;
        }

        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $table = self::table('public_users');

        try {
            $st = $pdo->prepare("INSERT INTO `$table` (name, email, password_hash) VALUES (:n,:e,:h)");
            $st->execute([':n'=>$name, ':e'=>$email, ':h'=>$hash]);

            $_SESSION['public_user_id'] = (int)$pdo->lastInsertId();
            $_SESSION['public_user_name'] = $name;

            header('Location: ' . $return);
            exit;
        } catch (\Throwable $e) {
            self::renderRegister($pdo, 'Não foi possível cadastrar. Email já existe?', $return);
        }
    }

    private static function renderRegister(PDO $pdo, string $error, string $return): void
    {
        $_GET['return'] = $return;
        self::showRegister($pdo, $error);
    }

    public static function showLogin(PDO $pdo, string $error = ''): void
    {
        self::startSession();
        self::ensureTables($pdo);
        $baseUrl = self::baseUrl();
        $fallback = $baseUrl . '/respond/dashboard.php';
        $return = self::normalizeReturn((string)($_GET['return'] ?? $_GET['next'] ?? ''), $fallback);
        require dirname(__DIR__) . '/Views/public/login.php';
    }

    public static function submitLogin(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);

        $baseUrl = self::baseUrl();
        $fallback = $baseUrl . '/respond/dashboard.php';
        $return = self::normalizeReturn((string)($_POST['return'] ?? $_POST['next'] ?? ''), $fallback);
        $email = trim((string)($_POST['email'] ?? ''));
        $pass  = (string)($_POST['password'] ?? '');

        if ($email === '' || $pass === '') {
            self::renderLogin($pdo, 'Preencha email e senha.', $return);
            return;
        }

        $table = self::table('public_users');
        try {
            $st = $pdo->prepare("SELECT id, name, password_hash FROM `$table` WHERE email = :e LIMIT 1");
            $st->execute([':e'=>$email]);
            $row = $st->fetch(PDO::FETCH_ASSOC);

            if (!$row || !password_verify($pass, (string)$row['password_hash'])) {
                self::renderLogin($pdo, 'Credenciais inválidas.', $return);
                return;
            }

            $_SESSION['public_user_id'] = (int)$row['id'];
            $_SESSION['public_user_name'] = (string)$row['name'];

            header('Location: ' . $return);
            exit;
        } catch (\Throwable $e) {
            self::renderLogin($pdo, 'Erro ao entrar.', $return);
        }
    }

    private static function renderLogin(PDO $pdo, string $error, string $return): void
    {
        $_GET['return'] = $return;
        self::showLogin($pdo, $error);
    }

    public static function logout(): void
    {
        self::startSession();
        unset($_SESSION['public_user_id'], $_SESSION['public_user_name']);

        $baseUrl = self::baseUrl();
        $fallback = $baseUrl . '/respond/dashboard.php';
        $return = self::normalizeReturn((string)($_GET['return'] ?? $_GET['next'] ?? ''), $fallback);
        header('Location: ' . $return);
        exit;
    }
}