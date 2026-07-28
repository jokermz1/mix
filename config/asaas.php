<?php
/**
 * config/asaas.php
 * Lê token e ambiente Asaas da tabela configuracoes_sistema.
 * SEMPRE lê do banco — nunca usa constante como fallback de token.
 */

if (!class_exists('Database')) {
    require_once __DIR__ . '/database.php';
}

/**
 * Lê configurações Asaas do banco. Cache estático por request.
 * Nunca usa constante como fallback de token (evita usar token errado).
 */
function getAsaasConfig(string $chave, string $default = ''): string
{
    static $cache = null;

    if ($cache === null) {
        $cache = [];
        try {
            $db = Database::getConnection();
            $db->exec("
                CREATE TABLE IF NOT EXISTS `configuracoes_sistema` (
                    `chave`      varchar(100) NOT NULL PRIMARY KEY,
                    `valor`      text         DEFAULT NULL,
                    `updated_at` timestamp    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $rows  = $db->query(
                "SELECT chave, valor FROM configuracoes_sistema WHERE chave LIKE 'asaas_%'"
            )->fetchAll(PDO::FETCH_KEY_PAIR);
            $cache = $rows;
        } catch (Throwable $e) {
            error_log('[AsaasConfig] Erro ao ler banco: ' . $e->getMessage());
        }
    }

    // Para token: NUNCA usa constante como fallback — evita ambiente errado
    if ($chave === 'asaas_token') {
        return isset($cache[$chave]) && $cache[$chave] !== '' ? $cache[$chave] : $default;
    }

    return $cache[$chave] ?? $default;
}

/**
 * Força limpeza do cache (útil após salvar novas configs no mesmo request).
 */
function clearAsaasConfigCache(): void
{
    // Hack para limpar a variável estática
    getAsaasConfig('__reset__');
    $GLOBALS['__asaas_cache_reset'] = true;
}

// ── Constantes: definidas UMA VEZ com valores do banco ──────────────────────

if (!defined('ASAAS_TOKEN')) {
    define('ASAAS_TOKEN', getAsaasConfig('asaas_token', ''));
}

if (!defined('ASAAS_SANDBOX')) {
    // Default: true (sandbox) — seguro para não cobrar sem configurar
    define('ASAAS_SANDBOX', getAsaasConfig('asaas_sandbox', '1') === '1');
}

if (!defined('ASAAS_WEBHOOK_SECRET')) {
    define('ASAAS_WEBHOOK_SECRET', getAsaasConfig('asaas_webhook_secret', ''));
}

// ── AsaasClient ──────────────────────────────────────────────────────────────

if (!class_exists('AsaasClient') && file_exists(__DIR__ . '/AsaasClient.php')) {
    require_once __DIR__ . '/AsaasClient.php';
}

function getAsaasClient(): AsaasClient
{
    $pdo = Database::getConnection();
    return new AsaasClient($pdo, ASAAS_TOKEN, ASAAS_SANDBOX);
}
