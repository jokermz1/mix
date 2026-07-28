<?php
/**
 * SSO - Gerador de Token
 * Sistema: Advocacia (sistemadoadv_jonathan)
 * Arquivo: /advogado/includes/sso_generate.php
 *
 * Uso em qualquer página do sistema de advocacia:
 *   require_once __DIR__ . '/includes/sso_generate.php';
 *   $url = sso_peticao_url(); // retorna a URL com token
 */

/**
 * Detecta dinamicamente a URL base do servidor atual.
 * Funciona em localhost, subdomínio, pasta ou domínio próprio.
 */
function sso_base_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST']; // inclui porta se não for 80/443

    // Caminho do script atual, ex: /advogado/peticoes.php
    // Pega só o diretório raiz do projeto (até /advogado/)
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));

    // Sobe até a raiz do projeto de advocacia
    // Ex: /advogado/admin → /advogado
    // Depende de onde o arquivo está; ajuste os níveis se necessário.
    // Por padrão assume que o projeto fica em /advogado/
    $parts     = explode('/', trim($scriptDir, '/'));
    $root      = '/' . ($parts[0] ?? ''); // ex: /advogado

    return $scheme . '://' . $host . $root;
}

/**
 * Gera um token SSO único e retorna a URL de entrada do sistema de petição.
 *
 * @param  string|null $baseUrlPeticao  URL base do sistema de petição.
 *                                      Se omitido, detecta automaticamente.
 *                                      Ex: null  → detecta
 *                                          ''    → detecta
 *                                          'https://meusite.com.br/peticao/public' → usa fixo
 * @return string|null                  URL com token, ou null se sessão inválida
 */
function sso_peticao_url(?string $baseUrlPeticao = null): ?string
{
    // Sessão deve estar ativa (usuário logado no advocacia)
    if (empty($_SESSION['usuario_id']) || empty($_SESSION['usuario_email'])) {
        return null;
    }

    // Detecta automaticamente se não foi passado
    if ($baseUrlPeticao === null || $baseUrlPeticao === '') {
        $baseUrlPeticao = sso_base_url() . '/peticao/public';
    }

    try {
        $db = Database::getConnection(); // usa o mesmo helper do sistema de advocacia

        // Gera token criptograficamente seguro
        $token = bin2hex(random_bytes(32)); // 64 chars hex

        // TTL: 60 segundos (mais que suficiente para o redirect)
        $expires = date('Y-m-d H:i:s', time() + 60);

        $stmt = $db->prepare("
            INSERT INTO sso_tokens (token, usuario_id, email, expires_at)
            VALUES (:token, :uid, :email, :expires)
        ");
        $stmt->execute([
            ':token'   => $token,
            ':uid'     => (int)$_SESSION['usuario_id'],
            ':email'   => (string)$_SESSION['usuario_email'],
            ':expires' => $expires,
        ]);

        return rtrim($baseUrlPeticao, '/') . '/sso_login.php?token=' . urlencode($token);

    } catch (Throwable $e) {
        error_log('[SSO] Erro ao gerar token: ' . $e->getMessage());
        return null;
    }
}