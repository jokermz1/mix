<?php
declare(strict_types=1);

/**
 * Variables provided by controller:
 * @var string $baseUrl
 * @var array  $doc
 * @var array|null $myResponse
 * @var string $ok
 * @var string $err
 * @var string $title
 */

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function strip_editor_ui(string $html): string
{
  // remove toolbars dos blocos do editor
  $html = preg_replace('~<div\s+class="actions">\s*(?:<button\b[^>]*>.*?</button>\s*)+</div>~si', '', $html) ?? $html;

  // remove atributos de edição/drag
  $html = preg_replace('/\sdraggable\s*=\s*(["\']?)true\1/i', '', $html) ?? $html;
  $html = preg_replace('/\scontenteditable\s*=\s*(["\']?)true\1/i', '', $html) ?? $html;

  // remove scripts (segurança)
  $html = preg_replace('~<script\b[^>]*>.*?</script>~si', '', $html) ?? $html;

  return $html;
}

function normalize_upload_urls(string $html, string $publicDir, string $webBase): string
{
  $cb = function (array $m) use ($publicDir, $webBase): string {
    $attr = $m[1]; $q = $m[2]; $url = $m[3];

    // já absoluto
    if (preg_match('#^(https?:)?//#i', $url)) return $m[0];

    // /uploads/...  -> {webBase}/uploads/...
    if (str_starts_with($url, '/uploads/')) {
      return $attr . '=' . $q . $webBase . $url . $q;
    }

    // uploads/... -> /uploads/... se existir no public/
    if (preg_match('#^uploads/#i', $url)) {
      $candidate = $publicDir . '/' . $url;
      if (is_file($candidate)) {
        return $attr . '=' . $q . $webBase . '/' . $url . $q;
      }
    }

    return $m[0];
  };

  // src="" e href=""
  $html = preg_replace_callback('~\b(src|href)\s*=\s*(["\'])([^"\']+)\2~i', $cb, $html) ?? $html;
  return $html;
}

$pid     = (string)($doc['public_id'] ?? '');
$docTtl  = (string)($doc['title'] ?? 'Petição');
$content = (string)($doc['content'] ?? '');



// ===== Título (configs do editor) =====
$nxCfgRaw = (string)($doc['configs'] ?? $doc['config'] ?? $doc['settings'] ?? '');
$nxCfg = [];
if ($nxCfgRaw !== '') {
  $tmp = json_decode($nxCfgRaw, true);
  if (is_array($tmp)) $nxCfg = $tmp;
}

$nxAlign = (string)($nxCfg['titleAlign'] ?? 'left');
if (!in_array($nxAlign, ['left','center','right'], true)) $nxAlign = 'left';

$nxColor = (string)($nxCfg['titleColor'] ?? '');
if (!preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $nxColor)) $nxColor = '';

$nxSize = $nxCfg['titleSize'] ?? null;
$nxSize = is_numeric($nxSize) ? (int)$nxSize : 0;
if ($nxSize < 12 || $nxSize > 96) $nxSize = 0;

$nxStyle = (string)($nxCfg['titleStyle'] ?? 'normal');
if (!in_array($nxStyle, ['normal','bold','italic'], true)) $nxStyle = 'normal';

$nxTitleCss = [];
$nxTitleCss[] = 'text-align:' . $nxAlign;
if ($nxColor !== '') $nxTitleCss[] = 'color:' . $nxColor;
if ($nxSize > 0) $nxTitleCss[] = 'font-size:' . $nxSize . 'px';
$nxTitleCss[] = 'font-weight:' . (($nxStyle === 'bold') ? '900' : '800');
$nxTitleCss[] = 'font-style:' . (($nxStyle === 'italic') ? 'italic' : 'normal');
$nxTitleCss[] = 'margin:0 0 10px 0';

$nxTitleStyleAttr = ' style="' . e(implode(';', $nxTitleCss)) . '"';
$publicDir = dirname(__DIR__, 3) . '/public';
$content = normalize_upload_urls(strip_editor_ui($content), $publicDir, $baseUrl);

$prev = (string)($myResponse['message'] ?? '');

$return = (string)($_GET['return'] ?? $_GET['next'] ?? '');
if ($return === '' || $return[0] !== '/' || str_starts_with($return, '//')) {
  $return = $baseUrl . '/respond/dashboard.php';
}
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($docTtl) ?> • Responder</title>
  <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/style.css">
  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    .wrap{max-width:1100px;margin:0 auto;padding:18px;}
    .topbar{display:flex;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;}
    .btn{display:inline-flex;align-items:center;gap:8px;padding:8px 10px;border-radius:12px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.06);color:#eaf0ff;text-decoration:none;cursor:pointer;}
    .btn:hover{background:rgba(255,255,255,.10)}
    .btn.primary{border-color:rgba(110,231,255,.25)}
    .btn.danger{border-color:rgba(248,113,113,.25)}
    .grid{display:grid;grid-template-columns:1.4fr .9fr;gap:14px;align-items:start;}
    @media (max-width: 980px){ .grid{grid-template-columns:1fr} }
    .card{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:14px;}
    .muted{opacity:.85}
    .content{line-height:1.6}
    /* fallback: se algo escapar, esconda toolbar do editor */
    .content .block .actions{display:none !important;}
    .content .block [data-act]{display:none !important;}
    textarea{width:100%;min-height:240px;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:rgba(0,0,0,.22);color:#eaf0ff;padding:12px;font-family:inherit;}
    .alert{border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:10px 12px;margin:10px 0;}
    .alert.ok{border-color:rgba(52,211,153,.25)}
    .alert.err{border-color:rgba(248,113,113,.25)}
  
    /* === Título/descrição do elemento (imagem/vídeo/áudio) === */
    .content .nx-el-title{
      position: relative;
      font-weight: 750;
      font-size: 13px;
      letter-spacing: .15px;
      line-height: 1.35;
      margin: 0 0 12px;
      padding: 18px 12px 10px;
      border-radius: 16px;
      border: 1px solid rgba(255,255,255,.12);
      background: linear-gradient(180deg, rgba(255,255,255,.035), rgba(255,255,255,.015));
      box-shadow: inset 0 1px 0 rgba(255,255,255,.08);
      color: var(--text, #eaf0ff);
    }
    .content .nx-el-title::after{
      content: "TÍTULO";
      position: absolute;
      top: 6px;
      left: 12px;
      font-size: 10px;
      letter-spacing: .14em;
      text-transform: uppercase;
      color: rgba(110,231,255,.70);
      font-weight: 900;
      pointer-events: none;
    }
    .content .nx-el-title[data-kind]::after{ content: "TÍTULO • " attr(data-kind); }
    .content .nx-el-title a{ color: inherit; }
    .content .nx-el-title:empty{ display:none; }

  </style>
</head>
<body>
  <div class="wrap">
    <div class="topbar">
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <a class="btn" href="<?= e($return) ?>"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
        <a class="btn" target="_blank" rel="noopener" href="<?= e($baseUrl) ?>/view.php?id=<?= urlencode($pid) ?>">
          <i class="fa-solid fa-eye"></i> Ver publicação
        </a>
      </div>
      <div class="muted" style="font-weight:800">
        <i class="fa-solid fa-link"></i> <?= e($pid) ?>
      </div>
    </div>

    <?php if ($ok === 'ok'): ?>
      <div class="alert ok"><i class="fa-solid fa-circle-check"></i> Resposta guardada.</div>
    <?php endif; ?>
    <?php if ($err !== ''): ?>
      <div class="alert err"><i class="fa-solid fa-triangle-exclamation"></i> <?= e($err) ?></div>
    <?php endif; ?>

    <div class="grid">
      <div class="card">
        <h2<?= $nxTitleStyleAttr ?>><?= e($docTtl) ?></h2>
        <div class="content"><?= $content ?></div>
      </div>

      <div class="card">
        <h3 style="margin:0 0 10px 0;">Sua resposta</h3>
        <form method="post" action="<?= e($baseUrl) ?>/respond/peticao.php">
          <input type="hidden" name="pid" value="<?= e($pid) ?>">
          <input type="hidden" name="return" value="<?= e($return) ?>">
          <textarea name="message" placeholder="Escreva sua resposta..."><?= e($prev) ?></textarea>
          <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px;flex-wrap:wrap;">
            <a class="btn" href="<?= e($return) ?>"><i class="fa-solid fa-xmark"></i> Cancelar</a>
            <button class="btn primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Guardar e voltar</button>
          </div>
        </form>
      </div>
    </div>
  </div>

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

</body>
</html>
