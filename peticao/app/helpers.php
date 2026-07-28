<?php
declare(strict_types=1);

if (!function_exists('app_base')) {
    function app_base(): string
    {
        static $cached = null;
        if ($cached !== null) return $cached;

        // 1) Preferência: APP_URL do .env (phpdotenv createImmutable => $_ENV/$_SERVER)
        $appUrl = (string)($_ENV['APP_URL'] ?? $_SERVER['APP_URL'] ?? getenv('APP_URL') ?? '');
        if ($appUrl !== '') {
            $p = parse_url($appUrl, PHP_URL_PATH);
            $path = is_string($p) ? $p : '';
            $path = '/' . trim($path, '/');
            $cached = ($path === '/') ? '' : $path;
            return $cached;
        }

        // 2) Fallback robusto: inferir base por caminhos reais (DOCUMENT_ROOT + SCRIPT_FILENAME)
        $docRoot = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
        $scriptFile = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');

        $docRootReal = $docRoot !== '' ? str_replace('\\', '/', realpath($docRoot) ?: $docRoot) : '';
        $scriptReal  = $scriptFile !== '' ? str_replace('\\', '/', realpath($scriptFile) ?: $scriptFile) : '';

        if ($docRootReal !== '' && $scriptReal !== '' && str_starts_with($scriptReal, $docRootReal)) {
            $rel = '/' . ltrim(substr($scriptReal, strlen($docRootReal)), '/'); // ex: /peticaosaas/public/admin/...
            $pos = strpos($rel, '/public/');
            if ($pos !== false) {
                $base = rtrim(substr($rel, 0, $pos), '/'); // ex: /peticaosaas
                $cached = $base === '' ? '' : $base;
                return $cached;
            }

            // se não tiver /public/, usa o 1º segmento como base (ex: /peticaosaas)
            $parts = explode('/', trim($rel, '/'));
            $cached = (!empty($parts[0])) ? '/' . $parts[0] : '';
            return $cached;
        }

        // 3) Fallback antigo (se SCRIPT_NAME tiver /public/)
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        if ($script !== '') {
            $pos = strpos($script, '/public/');
            if ($pos !== false) {
                $base = rtrim(substr($script, 0, $pos), '/');
                $cached = $base === '' ? '' : $base;
                return $cached;
            }
        }

        $cached = '';
        return $cached;
    }
}

if (!function_exists('app_path')) {
    function app_path(string $path = ''): string
    {
        $base = app_base();
        $path = ltrim($path, '/');

        if ($path === '') return $base === '' ? '/' : $base . '/';
        return ($base === '' ? '' : $base) . '/' . $path;
    }
}