<?php
declare(strict_types=1);

$root = dirname(__DIR__); // C:\xampp\htdocs\peticaosaas

// 1) Composer autoload (se existir)
$autoload = $root . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
} else {
    // fallback simples (caso vendor não exista)
    spl_autoload_register(function (string $class) use ($root): void {
        $prefix = 'App\\';
        $baseDir = $root . '/app/';
        if (strncmp($prefix, $class, strlen($prefix)) !== 0) return;

        $rel = substr($class, strlen($prefix));
        $file = $baseDir . str_replace('\\', '/', $rel) . '.php';
        if (is_file($file)) require $file;
    });
}

// 2) Carregar .env
if (class_exists('Dotenv\\Dotenv')) {
    Dotenv\Dotenv::createImmutable($root)->safeLoad();
}

// 3) Helpers (uma vez)
require_once $root . '/app/helpers.php';