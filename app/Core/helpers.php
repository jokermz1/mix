<?php
declare(strict_types=1);

/**
 * Helpers Globais do Sistema
 * Funções úteis para compatibilidade e uso geral
 */

if (!function_exists('e')) {
    /**
     * Escapa HTML para prevenir XSS
     */
    function e(?string $string): string
    {
        return htmlspecialchars($string ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}

if (!function_exists('h')) {
    /**
     * Alias para e() (html escape)
     */
    function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('config_path')) {
    /**
     * Retorna o caminho do diretório de configuração
     */
    function config_path(string $path = ''): string
    {
        return ROOT_PATH . '/config' . ($path ? '/' . $path : '');
    }
}

if (!function_exists('app_path')) {
    /**
     * Retorna o caminho do diretório app
     */
    function app_path(string $path = ''): string
    {
        return APP_PATH . ($path ? '/' . $path : '');
    }
}

if (!function_exists('public_path')) {
    /**
     * Retorna o caminho do diretório public
     */
    function public_path(string $path = ''): string
    {
        return PUBLIC_PATH . ($path ? '/' . $path : '');
    }
}

if (!function_exists('base_url')) {
    /**
     * Retorna a URL base da aplicação
     */
    function base_url(string $path = ''): string
    {
        $url = getenv('APP_URL') ?: 'http://localhost';
        return rtrim($url, '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /**
     * Retorna a URL de um asset
     */
    function asset(string $path): string
    {
        return base_url('assets/' . ltrim($path, '/'));
    }
}

if (!function_exists('redirect')) {
    /**
     * Redireciona para uma URL
     */
    function redirect(string $url, int $statusCode = 302): void
    {
        header('Location: ' . $url, true, $statusCode);
        exit;
    }
}

if (!function_exists('session_get')) {
    /**
     * Retorna um valor da sessão com opção de default
     */
    function session_get(string $key, $default = null)
    {
        return $_SESSION[$key] ?? $default;
    }
}

if (!function_exists('session_set')) {
    /**
     * Define um valor na sessão
     */
    function session_set(string $key, $value): void
    {
        $_SESSION[$key] = $value;
    }
}

if (!function_exists('session_has')) {
    /**
     * Verifica se uma chave existe na sessão
     */
    function session_has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }
}

if (!function_exists('session_flash')) {
    /**
     * Retorna e remove um valor flash da sessão
     */
    function session_flash(string $key, $default = null)
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $value;
    }
}

if (!function_exists('old')) {
    /**
     * Retorna o valor antigo de um input (para formulários)
     */
    function old(string $key, $default = '')
    {
        return session_get('_old_' . $key, $default);
    }
}

if (!function_exists('formatarData')) {
    /**
     * Formata uma data para exibição
     */
    function formatarData(?string $data, string $formato = 'd/m/Y H:i'): string
    {
        if (!$data) return '-';
        try {
            $timestamp = is_numeric($data) ? (int)$data : strtotime($data);
            return $timestamp ? date($formato, $timestamp) : '-';
        } catch (\Exception $e) {
            return '-';
        }
    }
}

if (!function_exists('formatarMoeda')) {
    /**
     * Formata um valor para moeda brasileira
     */
    function formatarMoeda(?float $valor): string
    {
        if ($valor === null) return 'R$ 0,00';
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }
}

if (!function_exists('formatarCPF')) {
    /**
     * Formata um CPF
     */
    function formatarCPF(?string $cpf): string
    {
        if (!$cpf) return '';
        $cpf = preg_replace('/[^0-9]/', '', $cpf);
        return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $cpf);
    }
}

if (!function_exists('formatarCNPJ')) {
    /**
     * Formata um CNPJ
     */
    function formatarCNPJ(?string $cnpj): string
    {
        if (!$cnpj) return '';
        $cnpj = preg_replace('/[^0-9]/', '', $cnpj);
        return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $cnpj);
    }
}

if (!function_exists('isSuperAdmin')) {
    /**
     * Verifica se o usuário é super admin
     */
    function isSuperAdmin(): bool
    {
        return session_get('is_superadmin', false) === true;
    }
}
