<?php
declare(strict_types=1);

namespace Core\Config;

use PDO;
use PDOException;

/**
 * Classe de conexão com banco de dados unificada
 * Substitui o config/database.php antigo
 */
class Database
{
    private static ?PDO $instance = null;
    private static array $config = [];

    /**
     * Configura a conexão com o banco de dados
     */
    public static function config(array $config): void
    {
        self::$config = [
            'host' => $config['host'] ?? getenv('DB_HOST') ?: 'localhost',
            'name' => $config['name'] ?? getenv('DB_NAME') ?: '',
            'user' => $config['user'] ?? getenv('DB_USER') ?: '',
            'pass' => $config['pass'] ?? getenv('DB_PASS') ?: '',
            'charset' => $config['charset'] ?? 'utf8mb4',
        ];
    }

    /**
     * Retorna a instância da conexão PDO (Singleton)
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            self::connect();
        }
        return self::$instance;
    }

    /**
     * Cria a conexão com o banco de dados
     */
    private static function connect(): void
    {
        try {
            $dsn = sprintf(
                "mysql:host=%s;dbname=%s;charset=%s",
                self::$config['host'],
                self::$config['name'],
                self::$config['charset']
            );

            self::$instance = new PDO(
                $dsn,
                self::$config['user'],
                self::$config['pass'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . self::$config['charset']
                ]
            );
        } catch (PDOException $e) {
            die("Erro na conexão com banco de dados: " . $e->getMessage());
        }
    }

    /**
     * Fecha a conexão
     */
    public static function close(): void
    {
        self::$instance = null;
    }

    /**
     * Configura usando constantes legadas (compatibilidade)
     */
    public static function fromLegacyConstants(): void
    {
        self::config([
            'host' => defined('DB_HOST') ? DB_HOST : 'localhost',
            'name' => defined('DB_NAME') ? DB_NAME : '',
            'user' => defined('DB_USER') ? DB_USER : '',
            'pass' => defined('DB_PASS') ? DB_PASS : '',
        ]);
    }
}
