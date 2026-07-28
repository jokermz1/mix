<?php
define('DB_HOST', 'localhost');
#define('DB_NAME', 'sistemadoadv_jonathan');
#define('DB_USER', 'sistemadoadv_jonathan');
#define('DB_PASS', 'K9fFRyXQeubAZxgXjfx2);

define('DB_NAME', 'sistemadoadv_jonathan2');
define('DB_USER', 'sistemadoadv_jonathan2');
define('DB_PASS', 'K9fFRyXQeubAZxgXjfx2');

class Database {
    private static $instance = null;
    
    public static function getConnection() {
        if (self::$instance === null) {
            try {
                self::$instance = new PDO(
                    "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                    DB_USER,
                    DB_PASS,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]
                );
            } catch(PDOException $e) {
                die("Erro na conexão: " . $e->getMessage());
            }
        }
        return self::$instance;
    }
}
?>