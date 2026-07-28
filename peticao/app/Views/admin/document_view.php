<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $doc */
/** @var ?string $contentCol */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$id       = (int)($doc['id'] ?? 0);
$titleTxt = (string)($doc['title'] ?? ($doc['titulo'] ?? ''));
$publicId = (string)($doc['public_id'] ?? ($doc['uuid'] ?? ''));

// Extrair uploads do HTML salvo
$files = [];
if ($contentCol && isset($doc[$contentCol])) {
    $html = (string)$doc[$contentCol];
    if (preg_match_all('~(?:/uploads/|uploads/)(upload_[^"\']+)~i', $html, $m)) {
        $files = array_values(array_unique($m[1]));
    }
}
?>
<main class="nexus-editor-main">
  <div class="sidebar-title"><?= h($title) ?></div>

  <div class="holo-card" style="padding:12px; margin-bottom:12px;">
    <div style="display:flex; justify-content:space-between; gap:10px; align-items:center; flex-wrap:wrap;">
      <div>
        <div style="font-weight:700;">
          Documento #<?= $id ?><?= $titleTxt ? ' • ' . h($titleTxt) : '' ?>
        </div>
        <?php if ($publicId): ?>
          <div style="opacity:.8; font-size:13px;">public_id: <?= h($publicId) ?></div>
        <?php endif; ?>
      </div>

      <div style="display:flex; gap:8px; flex-wrap:wrap;">
        <a class="insert-btn" href="<?= h(app_path('admin/documents.php')) ?>" style="text-decoration:none;">← Voltar</a>

        <?php if ($publicId): ?>
          <a class="insert-btn"
             href="<?= h(app_path('public/view.php?id=' . urlencode($publicId))) ?>"
             target="_blank" rel="noopener"
             style="text-decoration:none;">
            Ver público
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="holo-card" style="padding:12px;">
    <div style="font-weight:700; margin-bottom:8px;">Upload(s)</div>

    <?php if (!empty($files)): ?>
      <div style="display:grid; gap:12px;">
        <?php foreach ($files as $f): ?>
          <?php
            $url = app_path('uploads/' . $f);
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
          ?>

          <?php if (in_array($ext, ['jpg','jpeg','png','gif','webp'], true)): ?>
            <img src="<?= h($url) ?>" style="max-width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);">

          <?php elseif (in_array($ext, ['mp4','webm','ogv'], true)): ?>
            <video controls style="width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);">
              <source src="<?= h($url) ?>">
            </video>

          <?php elseif (in_array($ext, ['mp3','wav','ogg'], true)): ?>
            <audio controls style="width:100%;">
              <source src="<?= h($url) ?>">
            </audio>

          <?php else: ?>
            <a href="<?= h($url) ?>" target="_blank" rel="noopener">
              Abrir ficheiro: <?= h($f) ?>
            </a>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <div style="opacity:.85;">Nenhum upload encontrado neste documento.</div>
    <?php endif; ?>
  </div>
</main>

<?php @include dirname(__DIR__, 3) . '/includes/admin_footer.php'; ?>