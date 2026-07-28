<?php
declare(strict_types=1);

// Usar o novo core do sistema principal
require __DIR__ . '/../../app/Core/bootstrap.php';

// Configurar database usando o novo core
Core\Config\Database::config([
    'host' => getenv('DB_HOST') ?: 'localhost',
    'name' => getenv('DB_NAME') ?: '',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') ?: '',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => false,
    ]);
    session_start();
}

// Criar classe Database compatível para o módulo petição
if (!class_exists('Database')) {
    class Database {
        public static function getConnection(): \PDO
        {
            return Core\Config\Database::getConnection();
        }
    }
}

$conn = Core\Config\Database::getConnection();

if (!$conn) {
    http_response_code(500);
    die('Falha ao conectar ao banco.');
}

// ✅ EXPÕE A CONEXÃO PARA O RESTO DO APP
$GLOBALS['pdo'] = $conn;

// ✅ opcional (mas ótimo): também retorna
return $conn;