<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $doc */
/** @var ?string $contentCol */

require_once dirname(__DIR__, 3) . '/includes/header.php';
?>

<style>
    /* Alinhamento dos blocos (copiado do editor) */
.block.align-left { text-align: left; }
.block.align-center { text-align: center; }
.block.align-right { text-align: right; }

.block.align-left img,
.block.align-left video,
.block.align-left audio {
  display: block;
  margin-left: 0;
  margin-right: auto;
}
.block.align-center img,
.block.align-center video,
.block.align-center audio {
  display: block;
  margin-left: auto;
  margin-right: auto;
}
.block.align-right img,
.block.align-right video,
.block.align-right audio {
  display: block;
  margin-left: auto;
  margin-right: 0;
}

    /* === Título/descrição do elemento (imagem/vídeo/áudio) === */
    .conteudo-view .nx-el-title{
      position: relative;
      font-weight: 800;
      font-size: 13px;
      letter-spacing: .12px;
      line-height: 1.35;
      margin: 0 0 12px;
      padding: 18px 12px 10px;
      border-radius: 14px;
      border: 1px solid rgba(0,0,0,.10);
      background: rgba(0,0,0,.03);
      color: inherit;
    }
    .conteudo-view .nx-el-title::after{
      content: "TÍTULO";
      position: absolute;
      top: 6px;
      left: 12px;
      font-size: 10px;
      letter-spacing: .14em;
      text-transform: uppercase;
      color: rgba(2,132,199,.90);
      font-weight: 900;
      pointer-events: none;
    }
    .conteudo-view .nx-el-title[data-kind]::after{ content: "TÍTULO • " attr(data-kind); }
    .conteudo-view .nx-el-title a{ color: inherit; }
    .conteudo-view .nx-el-title:empty{ display:none; }

    @media (prefers-color-scheme: dark){
      .conteudo-view .nx-el-title{
        border-color: rgba(255,255,255,.12);
        background: rgba(255,255,255,.04);
      }
      .conteudo-view .nx-el-title::after{ color: rgba(110,231,255,.70); }
    }

</style>
<?php

/**
 * Escape helper (fallback). Idealmente fica só no header.php,
 * mas assim não rebenta se algum dia o header não definir.
 */
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Remove UI do editor (actions/up/down/del) e atributos de edição,
 * mantendo o conteúdo (vídeos, imagens, texto, etc.).
 */
if (!function_exists('render_document_html')) {
    function render_document_html(string $html): string
    {
        // Remove qualquer barra de ações inteira
        $html = preg_replace('~<div\s+class="actions"\b[^>]*>.*?</div>\s*~is', '', $html);

        // Remove botões de ação soltos (caso existam fora do wrapper)
        $html = preg_replace(
            '~<button\b[^>]*\bdata-act="(?:up|down|del)"[^>]*>.*?</button>\s*~is',
            '',
            $html
        );

        // Remove atributos de edição
        $html = preg_replace('~\sdraggable="true"~i', '', $html);
        $html = preg_replace('~\scontenteditable="true"~i', '', $html);

        return $html;
    }
}


/**
 * Corrige URLs antigas de uploads (ex: http://peticaosaas.local/uploads/...)
 * para o caminho atual do app (ex: /peticaosaas/uploads/...),
 * mas só quando o ficheiro existe em /public/uploads.
 */
if (!function_exists('normalize_upload_urls')) {
    function normalize_upload_urls(string $html): string
    {
        $base = function_exists('app_base') ? app_base() : '';
        $publicDir = dirname(__DIR__, 3) . '/public';

        $cb = function (array $m) use ($publicDir, $base): string {
            $attr = $m[1]; $q = $m[2]; $url = $m[3];

            if (stripos($url, 'data:') === 0) return $m[0];

            $isAbs = (bool)preg_match('#^(https?:)?//#i', $url);
            $path = parse_url($url, PHP_URL_PATH) ?: $url;

            if (stripos($path, '/uploads/') === false && stripos($path, '/public/uploads/') === false) {
                return $m[0];
            }

            $file = basename($path);
            if ($file === '' || $file === '.' || $file === '..') return $m[0];

            if (is_file($publicDir . '/uploads/' . $file) || is_file($publicDir . '/public/uploads/' . $file)) {
                $fixed = ($base !== '' ? $base : '') . '/uploads/' . $file;
                return $attr . '=' . $q . $fixed . $q;
            }

            // URL absoluta externa? mantém
            if ($isAbs) return $m[0];

            return $m[0];
        };

        $out = preg_replace_callback('/\b(src|href|poster)=([\'"])([^\'"]+)\2/i', $cb, $html);
        return is_string($out) ? $out : $html;
    }
}
$id = (int)($doc['id'] ?? 0);
$t  = (string)($doc['title'] ?? ($doc['titulo'] ?? ''));
?>
<main style="padding:18px; max-width:1100px; margin:0 auto;">
  <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
    <h2><?= h($title) ?> • #<?= $id ?> <?= $t !== '' ? '• ' . h($t) : '' ?></h2>
    <a href="<?= app_path('customer/index.php') ?>">← Voltar</a>
  </div>

  <div style="margin-top:12px; border:1px solid rgba(0,0,0,.08); border-radius:12px; padding:12px;">
    <div style="font-weight:800; margin-bottom:8px;">Conteúdo</div>

    <?php if ($contentCol && isset($doc[$contentCol]) && trim((string)$doc[$contentCol]) !== ''): ?>
      <div class="conteudo-view">
        <?= render_document_html(normalize_upload_urls((string)$doc[$contentCol])) ?>
      </div>
    <?php else: ?>
      <div style="opacity:.8;">Conteúdo indisponível (sem coluna content/body/html/text/conteudo...).</div>
    <?php endif; ?>
  </div>
</main>


<script>
(function(){
  function guessKind(block){
    if (!block) return "";
    if (block.querySelector("img")) return "IMAGEM";
    if (block.querySelector("video")) return "VÍDEO";
    if (block.querySelector("audio")) return "ÁUDIO";
    return "";
  }

  document.querySelectorAll(".nx-el-title").forEach(function(el){
    // nunca deixar editável em views
    el.removeAttribute("contenteditable");
    el.removeAttribute("draggable");

    // remove títulos vazios (inclusive com <br> / &nbsp;)
    var t = (el.textContent || "").replace(/\u00a0/g, " ").trim();
    if (!t){
      el.remove();
      return;
    }

    // se faltar data-kind, tenta inferir pelo conteúdo do bloco
    if (!el.getAttribute("data-kind")){
      var blk = el.closest(".block") || el.parentElement;
      var kind = guessKind(blk);
      if (kind) el.setAttribute("data-kind", kind);
    }
  });
})();
</script>

<?php require_once dirname(__DIR__, 3) . '/includes/footer.php'; ?>