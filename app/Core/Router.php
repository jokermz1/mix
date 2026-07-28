<?php
declare(strict_types=1);

namespace Core;

/**
 * Router Simples
 * Direciona requisições para os controllers apropriados
 */
class Router
{
    private static array $routes = [];

    /**
     * Registra uma rota GET
     */
    public static function get(string $pattern, $handler): void
    {
        self::$routes['GET'][$pattern] = $handler;
    }

    /**
     * Registra uma rota POST
     */
    public static function post(string $pattern, $handler): void
    {
        self::$routes['POST'][$pattern] = $handler;
    }

    /**
     * Registra uma rota para qualquer método
     */
    public static function any(string $pattern, $handler): void
    {
        self::$routes['GET'][$pattern] = $handler;
        self::$routes['POST'][$pattern] = $handler;
    }

    /**
     * Processa a requisição atual
     */
    public static function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        // Remove o path base se existir
        $basePath = dirname($_SERVER['SCRIPT_NAME']);
        if ($basePath !== '/' && strpos($uri, $basePath) === 0) {
            $uri = substr($uri, strlen($basePath));
        }

        // Remove query string
        $uri = strtok($uri, '?');

        // Tenta encontrar rota exata
        if (isset(self::$routes[$method][$uri])) {
            self::callHandler(self::$routes[$method][$uri]);
            return;
        }

        // Tenta encontrar rota com parâmetros
        foreach (self::$routes[$method] as $pattern => $handler) {
            $regex = self::patternToRegex($pattern);
            if (preg_match($regex, $uri, $matches)) {
                array_shift($matches); // Remove o match completo
                self::callHandler($handler, $matches);
                return;
            }
        }

        // Rota não encontrada - carrega arquivo PHP tradicional se existir
        self::loadLegacyFile($uri);
    }

    /**
     * Converte pattern de rota para regex
     */
    private static function patternToRegex(string $pattern): string
    {
        $pattern = str_replace('/', '\/', $pattern);
        $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '([^\/]+)', $pattern);
        return '/^' . $pattern . '$/';
    }

    /**
     * Executa o handler da rota
     */
    private static function callHandler($handler, array $params = []): void
    {
        if (is_callable($handler)) {
            call_user_func_array($handler, $params);
            return;
        }

        if (is_string($handler)) {
            // Formato: Controller@method
            $parts = explode('@', $handler);
            if (count($parts) === 2) {
                $controllerClass = $parts[0];
                $method = $parts[1];

                if (class_exists($controllerClass)) {
                    $controller = new $controllerClass();
                    if (method_exists($controller, $method)) {
                        call_user_func_array([$controller, $method], $params);
                        return;
                    }
                }
            }
        }

        http_response_code(404);
        echo "Handler não encontrado: " . (is_string($handler) ? $handler : 'callable');
    }

    /**
     * Carrega arquivo PHP legado se existir
     */
    private static function loadLegacyFile(string $uri): void
    {
        // Remove a barra inicial
        $uri = ltrim($uri, '/');

        // Se estiver vazio, carrega index.php
        if (empty($uri)) {
            if (is_file(ROOT_PATH . '/index.php')) {
                require ROOT_PATH . '/index.php';
                return;
            }
        }

        // Tenta carregar o arquivo correspondente
        $file = ROOT_PATH . '/' . $uri;
        if (is_file($file)) {
            require $file;
            return;
        }

        // Tenta adicionar .php
        $filePhp = ROOT_PATH . '/' . $uri . '.php';
        if (is_file($filePhp)) {
            require $filePhp;
            return;
        }

        // 404
        http_response_code(404);
        echo "Página não encontrada: {$uri}";
    }
}
