<?php
declare(strict_types=1);

/**
 * app/Views/public/modelo.php
 * - Sem ?id => lista de modelos públicos
 * - Com ?id=123 => visualização do modelo + copiar
 *
 * Variáveis esperadas (definidas no Controller):
 * @var string $mode
 * @var string $baseUrl
 * @var bool   $debug
 * @var string $q
 * @var string $cat
 * @var int    $page
 * @var int    $total
 * @var int    $totalPages
 * @var array  $modelos
 * @var array  $categorias
 * @var string $listError
 * @var array  $debugInfo
 *
 * Detail:
 * @var int    $id
 * @var string $titulo
 * @var string $descricao
 * @var string $conteudo
 * @var string $categoria
 * @var string $autor
 * @var mixed  $usos
 * @var string $created
 * @var string $tags
 * @var string $backUrl
 *
 * Colunas (para debug/avisos):
 * @var string $modelTable
 * @var string $colId
 * @var string $colTitle
 * @var string $colBody
 * @var ?string $colPublic
 * @var ?string $colStatus
 * @var ?string $colCat
 */

if (!function_exists('h')) {
    function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('nx_mb_substr')) {
    function nx_mb_substr(string $s, int $start, int $len): string {
        return function_exists('mb_substr') ? (string)mb_substr($s, $start, $len) : substr($s, $start, $len);
    }
}
if (!function_exists('nx_mb_strlen')) {
    function nx_mb_strlen(string $s): int {
        return function_exists('mb_strlen') ? (int)mb_strlen($s) : strlen($s);
    }
}
if (!function_exists('nx_excerpt')) {
    function nx_excerpt(string $html, int $max = 160): string {
        $txt = trim(preg_replace('/\s+/', ' ', strip_tags($html)));
        if (nx_mb_strlen($txt) <= $max) return $txt;
        return nx_mb_substr($txt, 0, $max - 1) . '…';
    }
}
if (!function_exists('nx_sanitize_html')) {
    function nx_sanitize_html(string $html): string {
        $html = preg_replace('~<\s*(script|style)[^>]*>.*?<\s*/\s*\1\s*>~is', '', $html) ?? $html;
        $html = preg_replace('~\son\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)~is', '', $html) ?? $html;
        return $html;
    }
}
if (!function_exists('nx_url')) {
    function nx_url(string $baseUrl, string $path, array $qs = []): string {
        $qs = array_filter($qs, static fn($v) => $v !== null && $v !== '' && $v !== false);
        return $baseUrl . $path . ($qs ? ('?' . http_build_query($qs)) : '');
    }
}
if (!function_exists('nx_page_url_models')) {
    function nx_page_url_models(string $baseUrl, string $q, string $cat, int $page, bool $debug): string {
        $qs = [];
        if ($q !== '') $qs['q'] = $q;
        if ($cat !== '') $qs['cat'] = $cat;
        if ($page > 1) $qs['page'] = $page;
        if ($debug) $qs['debug'] = '1';
        return nx_url($baseUrl, '/modelo.php', $qs);
    }
}

$mode = (string)($mode ?? 'list');

if ($mode === 'detail') {
    $conteudo = nx_sanitize_html((string)($conteudo ?? ''));
    ?><!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= h(($titulo ?? '') !== '' ? (string)$titulo : 'Modelo') ?> • PeticaoSaaS</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="<?= h($baseUrl) ?>/assets/css/style.css">

  <style>
    body { background:#f8fafc; font-family: Inter, system-ui, -apple-system, sans-serif; }
    .wrap { width:min(980px, calc(100% - 32px)); margin:0 auto; }
    header{
      position: sticky; top:0; z-index: 20;
      background: rgba(248,250,252,.9);
      border-bottom: 1px solid rgba(226,232,240,.9);
      backdrop-filter: blur(10px);
    }
    .topbar{
      display:flex; align-items:center; justify-content:space-between;
      padding: 14px 0; gap: 12px;
    }
    .btn{
      display:inline-flex; align-items:center; gap:8px;
      padding: 10px 12px;
      border-radius: 14px;
      color:#fff;
      font-weight: 900;
      text-decoration:none;
      background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      box-shadow: 0 12px 24px rgba(99,102,241,.18);
      transition: transform .15s ease, box-shadow .15s ease, background .15s ease, border-color .15s ease;
      white-space: nowrap;
      border:none;
      cursor:pointer;
    }
    .btn.secondary{
      background:#fff;
      color:#475569;
      border: 2px solid #e2e8f0;
      box-shadow:none;
    }
    .btn:hover{ transform: translateY(-1px); box-shadow: 0 14px 28px rgba(99,102,241,.22); }
    .btn.secondary:hover{ background:#f8fafc; border-color:#cbd5e1; box-shadow: 0 10px 18px rgba(2,6,23,.08); }

    main{ padding: 26px 0 60px; }
    .card{
      background:#fff;
      border:1px solid #e2e8f0;
      border-radius: 22px;
      padding: 18px;
      box-shadow: 0 18px 40px rgba(2,6,23,.06);
    }
    h1{
      font-size: 1.7rem;
      font-weight: 900;
      letter-spacing:-0.03em;
      margin: 0 0 10px;
    }
    .desc{
      color:#475569;
      font-weight: 700;
      margin: 0 0 12px;
    }
    .meta{
      display:flex; gap:10px; flex-wrap:wrap; align-items:center;
      margin-bottom: 14px;
    }
    .tag{
      display:inline-flex; align-items:center; gap:8px;
      padding: 10px 12px;
      border-radius:999px;
      background: rgba(15,23,42,0.04);
      border: 1px solid rgba(15,23,42,0.06);
      color:#0f172a;
      font-weight: 800;
      font-size: .9rem;
      white-space: nowrap;
    }
    .content{
      color:#0f172a;
      line-height:1.65;
      font-weight: 600;
    }
    .content img{ max-width: 100%; height:auto; }
    .actions{ display:flex; gap:10px; flex-wrap:wrap; margin-top: 16px; }
    .debug{
      margin-top: 14px;
      border:1px solid rgba(59,130,246,.25);
      background: rgba(59,130,246,.06);
      color:#1e3a8a;
      padding: 12px 14px;
      border-radius: 16px;
      font-size:.95rem;
      overflow:auto;
    }
  </style>
</head>
<body>

<header>
  <div class="wrap">
    <div class="topbar">
      <a class="btn secondary" href="<?= h((string)($backUrl ?? (nx_url($baseUrl, '/modelo.php')))) ?>"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
      <button class="btn" type="button" onclick="copiarModelo()"><i class="fa-solid fa-copy"></i> Copiar texto</button>
    </div>
  </div>
</header>

<main>
  <div class="wrap">
    <section class="card">
      <h1><?= h(($titulo ?? '') !== '' ? (string)$titulo : 'Modelo') ?></h1>
      <?php if (($descricao ?? '') !== ''): ?><p class="desc"><?= h((string)$descricao) ?></p><?php endif; ?>

      <div class="meta">
        <?php if (($categoria ?? '') !== ''): ?><span class="tag"><i class="fa-solid fa-folder"></i> <?= h((string)$categoria) ?></span><?php endif; ?>
        <?php if (($autor ?? '') !== ''): ?><span class="tag"><i class="fa-solid fa-user"></i> <?= h((string)$autor) ?></span><?php endif; ?>
        <?php if (($usos ?? null) !== null): ?><span class="tag"><i class="fa-solid fa-chart-line"></i> <?= (int)$usos ?> uso(s)</span><?php endif; ?>
        <?php if (($created ?? '') !== ''): ?><span class="tag"><i class="fa-regular fa-calendar"></i> <?= h(substr((string)$created, 0, 10)) ?></span><?php endif; ?>
        <span class="tag"><i class="fa-solid fa-hashtag"></i> #<?= (int)($id ?? 0) ?></span>
      </div>

      <?php if (($tags ?? '') !== ''): ?>
        <div class="meta">
          <span class="tag"><i class="fa-solid fa-tags"></i> <?= h((string)$tags) ?></span>
        </div>
      <?php endif; ?>

      <div id="modeloConteudo" class="content"><?= $conteudo ?></div>

      <div class="actions">
        <a class="btn secondary" href="<?= h($baseUrl) ?>/index.php"><i class="fa-solid fa-house"></i> Home</a>
        <a class="btn secondary" href="<?= h((string)($backUrl ?? (nx_url($baseUrl, '/modelo.php')))) ?>"><i class="fa-solid fa-layer-group"></i> Mais modelos</a>
      </div>

      <?php if ($debug): ?>
        <pre class="debug"><?= h(json_encode([
          'table' => $modelTable ?? '',
          'id_col' => $colId ?? '',
          'title_col' => $colTitle ?? '',
          'body_col' => $colBody ?? '',
          'public_col' => $colPublic ?? null,
          'status_col' => $colStatus ?? null,
        ], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre>
      <?php endif; ?>
    </section>
  </div>
</main>

<script>
function copiarModelo(){
  const el = document.getElementById('modeloConteudo');
  const text = (el && (el.innerText || el.textContent)) ? (el.innerText || el.textContent) : '';
  if (!text.trim()) { alert('Sem texto para copiar.'); return; }
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(() => alert('Copiado!')).catch(() => fallbackCopy(text));
  } else {
    fallbackCopy(text);
  }
}
function fallbackCopy(text){
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.style.position = 'fixed';
  ta.style.left = '-9999px';
  ta.style.top = '0';
  document.body.appendChild(ta);
  ta.focus();
  ta.select();
  try { document.execCommand('copy'); alert('Copiado!'); }
  catch (e) { alert('Não foi possível copiar automaticamente.'); }
  document.body.removeChild(ta);
}
</script>

</body>
</html>
<?php
    return;
}

// =========================
//  LIST
// =========================
?><!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Modelos • PeticaoSaaS</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

  <link rel="stylesheet" href="<?= h($baseUrl) ?>/assets/css/style.css">

  <style>
    body { background:#f8fafc; }
    .wrap { width:min(1200px, calc(100% - 32px)); margin:0 auto; }
    .top {
      position: sticky; top:0; z-index: 20;
      background: rgba(248,250,252,.9);
      border-bottom: 1px solid rgba(226,232,240,.9);
      backdrop-filter: blur(10px);
    }
    .topbar {
      display:flex; align-items:center; justify-content:space-between;
      padding: 14px 0; gap: 12px;
    }
    .brand{
      display:flex; align-items:center; gap:10px;
      font-weight: 900; letter-spacing:-0.02em;
      text-decoration:none; color:#0f172a;
    }
    .badge{
      width: 38px; height: 38px; border-radius: 14px;
      display:grid; place-items:center;
      background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      color:#fff;
      box-shadow: 0 12px 25px rgba(99,102,241,.18);
    }
    .search form{ display:flex; gap:10px; align-items:center; width:min(640px, 100%); }
    .search input{
      flex:1;
      border:2px solid #e2e8f0;
      background:#fff;
      border-radius:16px;
      padding:12px 14px;
      font-size:.95rem;
      outline:none;
    }
    .search button{
      border:none;
      cursor:pointer;
      border-radius:16px;
      padding:12px 14px;
      color:#fff;
      font-weight:900;
      background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
      box-shadow:0 12px 24px rgba(59,130,246,.18);
      display:inline-flex; align-items:center; gap:8px;
      white-space:nowrap;
    }
    main { padding: 26px 0 60px; }

    .hero{
      background:#fff;
      border:1px solid #e2e8f0;
      border-radius:22px;
      padding: 18px;
      box-shadow: 0 18px 40px rgba(2,6,23,.06);
      display:flex;
      align-items:flex-start;
      justify-content:space-between;
      gap: 14px;
      flex-wrap: wrap;
    }
    .hero h1{ margin:0; font-size: 1.6rem; font-weight: 900; letter-spacing:-0.03em; }
    .hero p{ margin:6px 0 0; color:#475569; font-weight: 600; }
    .hero .meta{
      display:flex; gap:10px; flex-wrap:wrap; align-items:center;
      color:#94a3b8; font-weight: 800;
    }
    .meta .chip{
      display:inline-flex; align-items:center; gap:8px;
      padding: 10px 12px;
      border-radius: 999px;
      background: rgba(15,23,42,0.04);
      border: 1px solid rgba(15,23,42,0.06);
      color:#0f172a;
      font-weight: 800;
      font-size: .9rem;
      white-space: nowrap;
    }
    .cats{
      display:flex; gap:10px; flex-wrap:wrap;
      margin-top: 14px;
    }
    .cat{
      display:inline-flex; align-items:center; gap:8px;
      padding: 10px 12px;
      border-radius: 999px;
      border: 2px solid #e2e8f0;
      background: #fff;
      color:#475569;
      font-weight: 900;
      text-decoration:none;
      transition: transform .15s ease, box-shadow .15s ease, background .15s ease, border-color .15s ease;
    }
    .cat:hover{
      background:#f8fafc;
      border-color:#cbd5e1;
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(2,6,23,.08);
    }
    .cat.active{
      border-color: transparent;
      background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      color:#fff;
      box-shadow: 0 10px 22px rgba(99, 102, 241, 0.22);
    }

    .grid{
      margin-top: 18px;
      display:grid;
      grid-template-columns: repeat(3, minmax(260px, 1fr));
      gap: 14px;
    }
    @media (max-width: 980px){ .grid{ grid-template-columns: repeat(2, minmax(240px, 1fr)); } }
    @media (max-width: 560px){ .grid{ grid-template-columns: 1fr; } }

    .card{
      background:#fff;
      border:1px solid #e2e8f0;
      border-radius: 22px;
      padding: 16px;
      box-shadow: 0 18px 40px rgba(2,6,23,.06);
      transition: transform .15s ease, box-shadow .15s ease;
      display:flex; flex-direction:column; gap:10px;
      overflow:hidden;
      position:relative;
      min-height: 190px;
    }
    .card:hover{ transform: translateY(-2px); box-shadow: 0 24px 55px rgba(2,6,23,.09); }
    .title{
      font-weight: 900; letter-spacing:-0.02em;
      color:#0f172a;
      display:-webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow:hidden;
      min-height: 2.4em;
    }
    .desc{
      color:#475569; font-weight: 600; line-height:1.45;
      display:-webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow:hidden;
      min-height: 4.4em;
    }
    .info{
      display:flex; gap:10px; flex-wrap:wrap; align-items:center;
      margin-top:auto;
      color:#94a3b8; font-weight: 800; font-size:.92rem;
    }
    .pill{
      display:inline-flex; align-items:center; gap:8px;
      padding: 9px 10px;
      border-radius: 999px;
      background: rgba(15,23,42,0.04);
      border: 1px solid rgba(15,23,42,0.06);
      color:#0f172a;
      font-weight: 800;
      font-size: .9rem;
      white-space: nowrap;
    }
    .btn{
      display:inline-flex; align-items:center; gap:8px;
      padding: 10px 12px;
      border-radius: 14px;
      color:#fff;
      font-weight: 900;
      text-decoration:none;
      background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      box-shadow: 0 12px 24px rgba(99,102,241,.18);
      transition: transform .15s ease, box-shadow .15s ease;
      white-space: nowrap;
      align-self:flex-start;
    }
    .btn:hover{ transform: translateY(-1px); box-shadow: 0 14px 28px rgba(99,102,241,.22); }

    /* pager */
    .pager{
      display:flex; justify-content:center; align-items:center;
      gap:12px; margin-top: 18px; flex-wrap: wrap;
      padding: 12px 14px;
      background: rgba(255,255,255,.85);
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      box-shadow: 0 10px 25px rgba(2,6,23,.06);
      backdrop-filter: blur(8px);
    }
    .pager-btn{
      background:#fff;
      border:2px solid #e2e8f0;
      color:#475569;
      border-radius:14px;
      padding: 10px 14px;
      font-weight: 900;
      font-size: .95rem;
      display:inline-flex; align-items:center; gap:10px;
      text-decoration:none;
      transition: transform .15s ease, box-shadow .15s ease, background .15s ease, border-color .15s ease;
      user-select:none;
    }
    .pager-btn:hover{ background:#f8fafc; border-color:#cbd5e1; transform: translateY(-1px); box-shadow: 0 10px 18px rgba(2,6,23,.08); }
    .pager-btn.is-disabled{ opacity:.45; pointer-events:none; transform:none; box-shadow:none; }

    .pager-pages{ display:inline-flex; gap:8px; align-items:center; flex-wrap:wrap; justify-content:center; }
    .pager-page{
      width:42px; height:42px;
      border-radius:14px;
      border:2px solid #e2e8f0;
      background:#fff;
      color:#475569;
      display:inline-flex; align-items:center; justify-content:center;
      font-weight: 900;
      text-decoration:none;
      transition: transform .15s ease, box-shadow .15s ease, background .15s ease, border-color .15s ease;
    }
    .pager-page:hover{ background:#f8fafc; border-color:#cbd5e1; transform: translateY(-1px); box-shadow: 0 10px 18px rgba(2,6,23,.08); }
    .pager-page.is-active{ border-color: transparent; background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%); color:#fff; box-shadow: 0 10px 22px rgba(99,102,241,.22); }
    .pager-ellipsis{ color:#94a3b8; font-weight: 900; padding: 0 2px; }
    .pager-hint{ text-align:center; margin-top: 10px; color:#94a3b8; font-size: .95rem; font-weight: 700; }

    .empty{
      margin-top: 18px;
      background:#fff;
      border:1px solid #e2e8f0;
      border-radius:22px;
      padding: 18px;
      box-shadow: 0 18px 40px rgba(2,6,23,.06);
      color:#475569;
      font-weight: 700;
    }
    .debug{
      margin-top: 14px;
      border:1px solid rgba(59,130,246,.25);
      background: rgba(59,130,246,.06);
      color:#1e3a8a;
      padding: 12px 14px;
      border-radius: 16px;
      font-size:.95rem;
      overflow:auto;
    }
  </style>
</head>
<body>

<div class="top">
  <div class="wrap">
    <div class="topbar">
      <a class="brand" href="<?= h($baseUrl) ?>/index.php">
        <span class="badge"><i class="fa-solid fa-layer-group"></i></span>
        Modelos
      </a>

      <div class="search">
        <form method="get" action="<?= h($baseUrl) ?>/modelo.php">
          <input type="text" name="q" placeholder="Buscar modelos..." value="<?= h($q) ?>">
          <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?= h($cat) ?>"><?php endif; ?>
          <?php if ($debug): ?><input type="hidden" name="debug" value="1"><?php endif; ?>
          <button type="submit"><i class="fa-solid fa-magnifying-glass"></i> Buscar</button>
        </form>
      </div>
    </div>
  </div>
</div>

<main>
  <div class="wrap">

    <section class="hero">
      <div>
        <h1>Modelos prontos</h1>
        <p>Biblioteca pública de modelos para acelerar a criação de documentos.</p>
        <?php if ($colCat): ?>
          <div class="cats" aria-label="Categorias">
            <?php
              $allUrl = nx_url($baseUrl, '/modelo.php', ['q'=>$q, 'debug'=>$debug ? '1' : null]);
              $activeAll = ($cat === '');
            ?>
            <a class="cat <?= $activeAll ? 'active' : '' ?>" href="<?= h($allUrl) ?>"><i class="fa-solid fa-border-all"></i> Todos</a>
            <?php foreach (($categorias ?? []) as $c): ?>
              <?php
                $u = nx_url($baseUrl, '/modelo.php', ['cat'=>$c, 'q'=>$q, 'debug'=>$debug ? '1' : null]);
                $isActive = ($cat === $c);
              ?>
              <a class="cat <?= $isActive ? 'active' : '' ?>" href="<?= h($u) ?>"><i class="fa-solid fa-folder"></i> <?= h((string)$c) ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="meta">
        <span class="chip"><i class="fa-solid fa-database"></i> <?= (int)($total ?? 0) ?> modelo(s)</span>
        <span class="chip"><i class="fa-regular fa-file-lines"></i> Página <?= (int)($page ?? 1) ?> / <?= (int)($totalPages ?? 1) ?></span>
        <?php if (!$colPublic && !$colStatus): ?>
          <span class="chip"><i class="fa-solid fa-triangle-exclamation"></i> sem flag “público”</span>
        <?php endif; ?>
      </div>
    </section>

    <?php if (($listError ?? '') !== '' && $debug): ?>
      <pre class="debug"><?= h((string)$listError) ?></pre>
    <?php endif; ?>

    <?php if (empty($modelos)): ?>
      <div class="empty">
        <div style="font-weight:900; font-size:1.15rem; margin-bottom:6px; color:#0f172a;">Nenhum modelo público encontrado</div>
        <div>
          <?php if (($q ?? '') !== '' || ($cat ?? '') !== ''): ?>
            Tenta remover filtros ou buscar por outro termo.
          <?php else: ?>
            Se tu já tens modelos no banco, provavelmente o campo de “público” não está marcado.
          <?php endif; ?>
        </div>
        <div style="margin-top:12px;">
          <a class="btn" href="<?= h(nx_url($baseUrl, '/modelo.php', ['debug'=>'1'])) ?>"><i class="fa-solid fa-bug"></i> Abrir com debug</a>
        </div>
      </div>

      <?php if ($debug): ?>
        <pre class="debug"><?= h(json_encode($debugInfo ?? [], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre>
      <?php endif; ?>

    <?php else: ?>

      <div class="grid">
        <?php foreach ($modelos as $m): ?>
          <?php
            $mid = (int)($m['id'] ?? 0);
            $title = (string)($m['titulo'] ?? '');
            $desc = (string)($m['descricao'] ?? '');
            $body = (string)($m['conteudo'] ?? '');
            $excerpt = $desc !== '' ? $desc : nx_excerpt($body, 170);

            $mcat = (string)($m['categoria'] ?? '');
            $autor = (string)($m['autor_nome'] ?? '');
            $usos = $m['usos'] ?? null;
            $created = (string)($m['created_at'] ?? '');

            $detailUrl = nx_url($baseUrl, '/modelo.php', [
              'id'=>$mid,
              'q'=>$q,
              'cat'=>$cat,
              'page'=>$page,
              'debug'=>$debug ? '1' : null
            ]);
          ?>
          <article class="card">
            <div class="title"><?= h($title !== '' ? $title : 'Sem título') ?></div>
            <div class="desc"><?= h($excerpt) ?></div>

            <div class="info">
              <?php if ($mcat !== ''): ?><span class="pill"><i class="fa-solid fa-folder"></i> <?= h($mcat) ?></span><?php endif; ?>
              <?php if ($autor !== ''): ?><span class="pill"><i class="fa-solid fa-user"></i> <?= h($autor) ?></span><?php endif; ?>
              <?php if ($usos !== null): ?><span class="pill"><i class="fa-solid fa-chart-line"></i> <?= (int)$usos ?></span><?php endif; ?>
              <?php if ($created !== ''): ?><span class="pill"><i class="fa-regular fa-calendar"></i> <?= h(substr($created, 0, 10)) ?></span><?php endif; ?>
            </div>

            <a class="btn" href="<?= h($detailUrl) ?>"><i class="fa-solid fa-eye"></i> Ver modelo</a>
          </article>
        <?php endforeach; ?>
      </div>

      <?php if (($totalPages ?? 1) > 1): ?>
        <div class="pager" aria-label="Paginação">
          <?php if (($page ?? 1) > 1): ?>
            <a class="pager-btn" href="<?= h(nx_page_url_models($baseUrl, (string)$q, (string)$cat, (int)$page - 1, (bool)$debug)) ?>">
              <i class="fa-solid fa-chevron-left" aria-hidden="true"></i> <span class="label">Anterior</span>
            </a>
          <?php else: ?>
            <span class="pager-btn is-disabled"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> <span class="label">Anterior</span></span>
          <?php endif; ?>

          <div class="pager-pages">
            <?php
              $window = 2;
              $startP = max(1, (int)$page - $window);
              $endP   = min((int)$totalPages, (int)$page + $window);

              if ($startP > 1) {
                echo '<a class="pager-page" href="' . h(nx_page_url_models($baseUrl, (string)$q, (string)$cat, 1, (bool)$debug)) . '">1</a>';
                if ($startP > 2) echo '<span class="pager-ellipsis">…</span>';
              }

              for ($i = $startP; $i <= $endP; $i++) {
                if ($i === (int)$page) echo '<span class="pager-page is-active">' . $i . '</span>';
                else echo '<a class="pager-page" href="' . h(nx_page_url_models($baseUrl, (string)$q, (string)$cat, $i, (bool)$debug)) . '">' . $i . '</a>';
              }

              if ($endP < (int)$totalPages) {
                if ($endP < (int)$totalPages - 1) echo '<span class="pager-ellipsis">…</span>';
                echo '<a class="pager-page" href="' . h(nx_page_url_models($baseUrl, (string)$q, (string)$cat, (int)$totalPages, (bool)$debug)) . '">' . (int)$totalPages . '</a>';
              }
            ?>
          </div>

          <?php if (($page ?? 1) < ($totalPages ?? 1)): ?>
            <a class="pager-btn" href="<?= h(nx_page_url_models($baseUrl, (string)$q, (string)$cat, (int)$page + 1, (bool)$debug)) ?>">
              <span class="label">Próxima</span> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            </a>
          <?php else: ?>
            <span class="pager-btn is-disabled"><span class="label">Próxima</span> <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></span>
          <?php endif; ?>
        </div>

        <div class="pager-hint">
          Página <?= (int)$page ?> de <?= (int)$totalPages ?> • <?= (int)$total ?> modelo(s)
        </div>
      <?php endif; ?>

      <?php if ($debug): ?>
        <pre class="debug"><?= h(json_encode($debugInfo ?? [], JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre>
      <?php endif; ?>

    <?php endif; ?>

  </div>
</main>

</body>
</html>
