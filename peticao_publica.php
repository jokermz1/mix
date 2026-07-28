<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/peticoes_helpers.php';

if (!function_exists('e')) {
    function e(?string $string): string
    {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

$db = Database::getConnection();
garantirEstruturaModelosPeticao($db);

$public_id = trim((string) ($_GET['id'] ?? $_GET['public_id'] ?? ''));

if (!preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $public_id)) {
    http_response_code(404);
    $peticao = null;
} else {
    $stmt = $db->prepare(
        "SELECT m.*, u.nome AS usuario_nome
         FROM modelos_peticao m
         LEFT JOIN usuarios u ON m.usuario_id = u.id
         WHERE m.public_id = ?
         LIMIT 1"
    );
    $stmt->execute([$public_id]);
    $peticao = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$peticao) {
        http_response_code(404);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $peticao ? e($peticao['titulo'] ?? 'Peticao') : 'Peticao nao encontrada' ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; color: #1f2937; }
        .public-shell { width: min(960px, calc(100% - 32px)); margin: 34px auto; }
        .top-actions { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 18px; flex-wrap: wrap; }
        .btn { padding: 10px 16px; border: none; border-radius: 10px; cursor: pointer; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none; font-size: 0.9rem; font-family: inherit; }
        .btn-primary { background: #4f46e5; color: white; }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .document { background: #fff; border-radius: 16px; box-shadow: 0 8px 30px rgba(15,23,42,0.08); overflow: hidden; }
        .document-header { padding: 28px 32px; border-bottom: 1px solid #e5e7eb; background: #f8fafc; }
        .document-header h1 { font-size: 1.65rem; margin-bottom: 10px; }
        .meta { display: flex; flex-wrap: wrap; gap: 12px; color: #6b7280; font-size: 0.88rem; }
        .meta span { display: inline-flex; align-items: center; gap: 6px; }
        .document-body { padding: 34px 40px; }
        .petition-content { line-height: 1.75; font-size: 1rem; color: #1f2937; word-break: break-word; }
        .petition-content p, .petition-content div { margin-bottom: 0.85rem; }
        .petition-content h1, .petition-content h2, .petition-content h3 { margin: 1rem 0 0.75rem; }
        .petition-content ul, .petition-content ol { padding-left: 1.5rem; margin-bottom: 1rem; }
        .attachment { margin-top: 28px; padding: 16px; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 12px; display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap; }
        .attachment strong { display: inline-flex; align-items: center; gap: 8px; }
        .not-found { background: #fff; border-radius: 16px; padding: 48px 24px; text-align: center; box-shadow: 0 8px 30px rgba(15,23,42,0.08); }
        .not-found i { font-size: 3rem; color: #d1d5db; margin-bottom: 16px; }
        @media print {
            body { background: #fff; }
            .public-shell { width: 100%; margin: 0; }
            .top-actions { display: none; }
            .document { box-shadow: none; border-radius: 0; }
        }
        @media (max-width: 640px) {
            .document-header, .document-body { padding: 22px; }
            .document-header h1 { font-size: 1.35rem; }
        }
    </style>
</head>
<body>
    <main class="public-shell">
        <?php if (!$peticao): ?>
            <section class="not-found">
                <i class="fas fa-file-circle-question"></i>
                <h1>Peticao nao encontrada</h1>
            </section>
        <?php else: ?>
            <div class="top-actions">
                <button class="btn btn-secondary" type="button" onclick="window.print()">
                    <i class="fas fa-print"></i> Imprimir
                </button>
                <?php if (!empty($peticao['arquivo_caminho'])): ?>
                    <a class="btn btn-primary" href="<?= e($peticao['arquivo_caminho']) ?>" target="_blank" rel="noopener noreferrer">
                        <i class="fas fa-paperclip"></i> Arquivo
                    </a>
                <?php endif; ?>
            </div>

            <article class="document">
                <header class="document-header">
                    <h1><?= e($peticao['titulo'] ?? 'Peticao') ?></h1>
                    <div class="meta">
                        <?php if (!empty($peticao['categoria'])): ?>
                            <span><i class="fas fa-tag"></i> <?= e($peticao['categoria']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($peticao['created_at'])): ?>
                            <span><i class="fas fa-calendar"></i> <?= date('d/m/Y', strtotime((string) $peticao['created_at'])) ?></span>
                        <?php endif; ?>
                        <span><i class="fas fa-fingerprint"></i> <?= e($peticao['public_id'] ?? '') ?></span>
                    </div>
                </header>
                <div class="document-body">
                    <div class="petition-content">
                        <?= renderizarConteudoPeticao((string) $peticao['conteudo']) ?>
                    </div>

                    <?php if (!empty($peticao['arquivo_caminho'])): ?>
                        <div class="attachment">
                            <div>
                                <strong><i class="fas fa-paperclip"></i> <?= e($peticao['arquivo_nome_original'] ?? 'Arquivo') ?></strong>
                                <div><?= e(formatarTamanhoArquivo(isset($peticao['arquivo_tamanho']) ? (int) $peticao['arquivo_tamanho'] : null)) ?></div>
                            </div>
                            <a class="btn btn-primary" href="<?= e($peticao['arquivo_caminho']) ?>" target="_blank" rel="noopener noreferrer">
                                <i class="fas fa-download"></i> Abrir
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endif; ?>
    </main>
</body>
</html>
