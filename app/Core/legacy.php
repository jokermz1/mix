<?php
declare(strict_types=1);

/**
 * Bridge de Compatibilidade Legada
 * Mantém compatibilidade com o código existente durante a migração
 */

// Carregar bootstrap do core
require_once __DIR__ . '/bootstrap.php';

// Configurar banco de dados usando constantes legadas se existirem
if (defined('DB_HOST') && defined('DB_NAME') && defined('DB_USER')) {
    Core\Config\Database::fromLegacyConstants();
} else {
    // Usar configurações do .env
    Core\Config\Database::config([
        'host' => getenv('DB_HOST') ?: 'localhost',
        'name' => getenv('DB_NAME') ?: '',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') ?: '',
    ]);
}

// Criar função Database::getConnection compatível com código legado
if (!class_exists('Database')) {
    class Database {
        public static function getConnection(): \PDO
        {
            return Core\Config\Database::getConnection();
        }
    }
}

// Carregar arquivo de autenticação legado se existir
$legacyAuth = ROOT_PATH . '/config/auth.php';
if (is_file($legacyAuth)) {
    require_once $legacyAuth;
}
