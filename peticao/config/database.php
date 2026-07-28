<?php
declare(strict_types=1);

// Remove ou comenta esta linha fixa
// define('DB_TABLE_PREFIX', 'pet_');

class Database {
    private ?PDO $conn = null;
    
    /**
     * Retorna o prefixo das tabelas definido no .env
     */
    public static function getTablePrefix(): string {
        return $_ENV['DB_TABLE_PREFIX'] ?? '';
    }

    public function getConnection(): ?PDO {
        try {
            $host = $_ENV['DB_HOST'];
            $db   = $_ENV['DB_DATABASE'];
            $user = $_ENV['DB_USERNAME'];
            $pass = $_ENV['DB_PASSWORD'];
            $port = $_ENV['DB_PORT'] ?? '3306';
            $charset = $_ENV['DB_CHARSET'] ?? 'utf8mb4';

            $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";

            $this->conn = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            return $this->conn;
        } catch (PDOException $e) {
            error_log("Connection error: " . $e->getMessage());
            return null;
        }
    }
}