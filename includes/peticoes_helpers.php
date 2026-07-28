<?php
declare(strict_types=1);

function peticoesTabelaTemColuna(PDO $db, string $tabela, string $coluna): bool
{
    $stmt = $db->prepare(
        "SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?"
    );
    $stmt->execute([$tabela, $coluna]);

    return (int) $stmt->fetchColumn() > 0;
}

function peticoesTabelaTemIndiceUnico(PDO $db, string $tabela, string $coluna): bool
{
    $stmt = $db->prepare(
        "SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
           AND NON_UNIQUE = 0"
    );
    $stmt->execute([$tabela, $coluna]);

    return (int) $stmt->fetchColumn() > 0;
}

function gerarPublicIdPeticao(PDO $db): string
{
    do {
        $public_id = bin2hex(random_bytes(8));
        $stmt = $db->prepare("SELECT COUNT(*) FROM modelos_peticao WHERE public_id = ?");
        $stmt->execute([$public_id]);
    } while ((int) $stmt->fetchColumn() > 0);

    return $public_id;
}

function garantirEstruturaModelosPeticao(PDO $db): void
{
    if (!peticoesTabelaTemColuna($db, 'modelos_peticao', 'public_id')) {
        $db->exec("ALTER TABLE modelos_peticao ADD COLUMN public_id varchar(32) NULL AFTER id");
    }

    $stmt = $db->query("SELECT id FROM modelos_peticao WHERE public_id IS NULL OR public_id = ''");
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $update = $db->prepare("UPDATE modelos_peticao SET public_id = ? WHERE id = ?");
        $update->execute([gerarPublicIdPeticao($db), (int) $id]);
    }

    if (!peticoesTabelaTemIndiceUnico($db, 'modelos_peticao', 'public_id')) {
        try {
            $db->exec("ALTER TABLE modelos_peticao ADD UNIQUE KEY public_id (public_id)");
        } catch (PDOException $e) {
            // Se o banco ja tiver um indice equivalente com outro nome, a pagina continua funcionando.
        }
    }

    $colunas = [
        'arquivo_nome_original' => "ALTER TABLE modelos_peticao ADD COLUMN arquivo_nome_original varchar(255) NULL AFTER conteudo",
        'arquivo_caminho' => "ALTER TABLE modelos_peticao ADD COLUMN arquivo_caminho varchar(255) NULL AFTER arquivo_nome_original",
        'arquivo_mime' => "ALTER TABLE modelos_peticao ADD COLUMN arquivo_mime varchar(120) NULL AFTER arquivo_caminho",
        'arquivo_tamanho' => "ALTER TABLE modelos_peticao ADD COLUMN arquivo_tamanho int(11) NULL AFTER arquivo_mime",
        'updated_at' => "ALTER TABLE modelos_peticao ADD COLUMN updated_at timestamp NULL DEFAULT NULL AFTER created_at",
    ];

    foreach ($colunas as $coluna => $sql) {
        if (!peticoesTabelaTemColuna($db, 'modelos_peticao', $coluna)) {
            $db->exec($sql);
        }
    }
}

function pastaUploadsPeticoes(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'peticoes';
}

function garantirPastaUploadsPeticoes(): void
{
    $pasta = pastaUploadsPeticoes();

    if (!is_dir($pasta) && !mkdir($pasta, 0775, true) && !is_dir($pasta)) {
        throw new RuntimeException('Nao foi possivel criar a pasta de uploads.');
    }

    if (!is_writable($pasta)) {
        throw new RuntimeException('A pasta de uploads de peticoes nao tem permissao de escrita.');
    }
}

function sanitizarNomeArquivo(string $nome): string
{
    $nome = basename($nome);
    return preg_replace('/[^\w.\- ()]/u', '_', $nome) ?: 'arquivo';
}

function processarUploadPeticao(string $campo = 'arquivo'): ?array
{
    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo])) {
        return null;
    }

    if ((int) $_FILES[$campo]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ((int) $_FILES[$campo]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Erro ao receber o arquivo enviado.');
    }

    $nome_original = sanitizarNomeArquivo((string) $_FILES[$campo]['name']);
    $extensao = strtolower(pathinfo($nome_original, PATHINFO_EXTENSION));
    $permitidas = ['pdf', 'doc', 'docx', 'txt', 'rtf', 'jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extensao, $permitidas, true)) {
        throw new RuntimeException('Tipo de arquivo nao permitido.');
    }

    $tamanho = (int) $_FILES[$campo]['size'];
    if ($tamanho > 20 * 1024 * 1024) {
        throw new RuntimeException('Arquivo muito grande. O limite e 20MB.');
    }

    garantirPastaUploadsPeticoes();

    $nome_salvo = 'peticao_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $extensao;
    $destino = pastaUploadsPeticoes() . DIRECTORY_SEPARATOR . $nome_salvo;

    if (!move_uploaded_file((string) $_FILES[$campo]['tmp_name'], $destino)) {
        throw new RuntimeException('Nao foi possivel salvar o arquivo enviado.');
    }

    $mime = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime_detectado = finfo_file($finfo, $destino);
            if (is_string($mime_detectado) && $mime_detectado !== '') {
                $mime = $mime_detectado;
            }
            finfo_close($finfo);
        }
    }

    return [
        'arquivo_nome_original' => $nome_original,
        'arquivo_caminho' => 'uploads/peticoes/' . $nome_salvo,
        'arquivo_mime' => $mime,
        'arquivo_tamanho' => $tamanho,
    ];
}

function removerArquivoPeticao(?string $caminho): void
{
    if (!$caminho) {
        return;
    }

    $base = realpath(pastaUploadsPeticoes());
    $arquivo = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $caminho));

    if ($base && $arquivo && str_starts_with($arquivo, $base) && is_file($arquivo)) {
        @unlink($arquivo);
    }
}

function copiarArquivoPeticao(array $modelo): ?array
{
    if (empty($modelo['arquivo_caminho'])) {
        return null;
    }

    $origem = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $modelo['arquivo_caminho']));
    $base = realpath(pastaUploadsPeticoes());

    if (!$base || !$origem || !str_starts_with($origem, $base) || !is_file($origem)) {
        return null;
    }

    garantirPastaUploadsPeticoes();

    $extensao = strtolower(pathinfo($origem, PATHINFO_EXTENSION));
    $nome_salvo = 'peticao_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . ($extensao ? '.' . $extensao : '');
    $destino = pastaUploadsPeticoes() . DIRECTORY_SEPARATOR . $nome_salvo;

    if (!copy($origem, $destino)) {
        return null;
    }

    return [
        'arquivo_nome_original' => $modelo['arquivo_nome_original'] ?? basename($origem),
        'arquivo_caminho' => 'uploads/peticoes/' . $nome_salvo,
        'arquivo_mime' => $modelo['arquivo_mime'] ?? 'application/octet-stream',
        'arquivo_tamanho' => (int) ($modelo['arquivo_tamanho'] ?? filesize($destino)),
    ];
}

function formatarTamanhoArquivo(?int $bytes): string
{
    $bytes = max(0, (int) $bytes);

    if ($bytes >= 1024 * 1024) {
        return number_format($bytes / (1024 * 1024), 2, ',', '.') . ' MB';
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }

    return $bytes . ' B';
}

function sanitizarConteudoPeticao(string $html): string
{
    $html = preg_replace('#<(script|style|iframe|object|embed|link|meta)[^>]*>.*?</\1>#is', '', $html) ?? '';
    $html = preg_replace('/<!--.*?-->/s', '', $html) ?? '';

    $permitidas = '<p><br><strong><b><em><i><u><ol><ul><li><div><span><h1><h2><h3><blockquote><a>';
    $html = strip_tags($html, $permitidas);

    return preg_replace_callback('/<([a-z0-9]+)([^>]*)>/i', static function (array $match): string {
        $tag = strtolower($match[1]);
        $attrs = $match[2] ?? '';
        $seguros = '';

        if (preg_match('/style\s*=\s*([\'"])(.*?)\1/i', $attrs, $styleMatch)
            && preg_match('/text-align\s*:\s*(left|center|right|justify)/i', $styleMatch[2], $alignMatch)) {
            $seguros .= ' style="text-align: ' . strtolower($alignMatch[1]) . ';"';
        } elseif (preg_match('/\salign\s*=\s*[\'"]?(left|center|right|justify)[\'"]?/i', $attrs, $alignMatch)) {
            $seguros .= ' style="text-align: ' . strtolower($alignMatch[1]) . ';"';
        }

        if ($tag === 'a' && preg_match('/href\s*=\s*([\'"])(.*?)\1/i', $attrs, $hrefMatch)) {
            $href = trim($hrefMatch[2]);
            if (preg_match('#^(https?://|mailto:|tel:|/|#)#i', $href)) {
                $seguros .= ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer"';
            }
        }

        return '<' . $tag . $seguros . '>';
    }, $html) ?? '';
}

function textoVisivelPeticao(string $html): string
{
    return trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
}

function renderizarConteudoPeticao(string $html): string
{
    $html = sanitizarConteudoPeticao($html);

    if (!preg_match('/<[a-z][\s\S]*>/i', $html)) {
        return nl2br($html);
    }

    return $html;
}

function urlPublicaPeticao(?string $public_id): string
{
    return 'peticao_publica.php?id=' . rawurlencode((string) $public_id);
}
