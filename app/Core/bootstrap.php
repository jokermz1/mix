<?php
declare(strict_types=1);

/**
 * Bootstrap Principal do Sistema
 * Carrega autoloader, configurações e inicia a aplicação
 */

$root = dirname(__DIR__, 2); // C:\xampp\htdocs\mix

// 1) Composer autoload (se existir)
$autoload = $root . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} else {
    // fallback simples (caso vendor não exista)
    spl_autoload_register(function (string $class) use ($root): void {
        $prefixes = [
            'Core\\' => $root . '/app/Core/',
            'Modules\\Advogado\\' => $root . '/app/Modules/Advogado/',
            'Modules\\Peticao\\' => $root . '/peticao/app/',
            'Modules\\Contratos\\' => $root . '/gerador-contratos/app/',
        ];

        foreach ($prefixes as $prefix => $baseDir) {
            if (strncmp($prefix, $class, strlen($prefix)) === 0) {
                $rel = substr($class, strlen($prefix));
                $file = $baseDir . str_replace('\\', '/', $rel) . '.php';
                if (is_file($file)) {
                    require $file;
                    return;
                }
            }
        }
    });
}

// 2) Carregar .env
if (class_exists('Dotenv\\Dotenv')) {
    $dotenv = Dotenv\Dotenv::createImmutable($root);
    $dotenv->safeLoad();
}

// 3) Configurações básicas
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('PUBLIC_PATH', $root);

// 4) Iniciar sessão se não estiver ativa
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// 5) Carregar helpers globais
$helpersFile = $root . '/app/Core/helpers.php';
if (is_file($helpersFile)) {
    require_once $helpersFile;
}

// 6) Configurações de erro (desenvolvimento)
if (getenv('APP_ENV') === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', $root . '/logs/error.log');
}
