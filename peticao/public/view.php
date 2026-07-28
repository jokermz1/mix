<?php
declare(strict_types=1);

$pdo = require __DIR__ . '/../app/init.php';

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function current_url(): string {
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
  $proto = $https ? 'https' : 'http';
  $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $uri   = $_SERVER['REQUEST_URI'] ?? '/';
  return $proto . '://' . $host . $uri;
}

function normalize_upload_urls(string $html, string $publicDir, string $webBase): string
{
  $cb = function (array $m) use ($publicDir, $webBase): string {
    $attr = $m[1]; $q = $m[2]; $url = $m[3];
    if (str_starts_with($url, 'data:')) return $m[0];
    $isAbs = (bool)preg_match('#^(https?:)?//#i', $url);
    $path = parse_url($url, PHP_URL_PATH) ?: $url;
    if (stripos($path, 'uploads/') === false) return $m[0];
    $file = basename($path);
    if ($file === '' || $file === '.' || $file === '..') return $m[0];

    $candidates = [
      ['fs' => $publicDir . '/uploads/' . $file,        'web' => $webBase . '/uploads/' . $file],
      ['fs' => $publicDir . '/public/uploads/' . $file, 'web' => $webBase . '/public/uploads/' . $file],
    ];
    foreach ($candidates as $c) {
      if (is_file($c['fs'])) return $attr . '=' . $q . $c['web'] . $q;
    }

    // URL absoluta externa e ficheiro não existe localmente -> não mexe
    if ($isAbs) return $m[0];

    $u = $url;
    if (!str_starts_with($u, '/')) $u = '/' . $u;
    if (preg_match('#^/uploads/#i', $u)) $u = $webBase . $u;
    elseif (preg_match('#^/public/uploads/#i', $u)) $u = $webBase . preg_replace('#^/public#i', '', $u);
    return $attr . '=' . $q . $u . $q;
  };

  $out = preg_replace_callback('/\b(src|href|poster)=([\'"])([^\'"]+)\2/i', $cb, $html);
  return is_string($out) ? $out : $html;
}

function remove_action_buttons(string $html): string {
    if (empty($html)) return $html;

    // Suprime warnings de HTML malformado
    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $xpath = new DOMXPath($doc);

    // Procura pela div com class "actions" que contém os botões com data-act
    $actionsDivs = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' actions ')]");

    foreach ($actionsDivs as $div) {
        // Verifica se a div possui os botões com os atributos esperados
        $buttons = $xpath->query(".//button[@data-act='up' or @data-act='down' or @data-act='del']", $div);
        if ($buttons->length > 0) {
            // Remove a div inteira
            $div->parentNode->removeChild($div);
        }
    }

    // Extrai o HTML do corpo (o DOMDocument adiciona tags html/body)
    $body = $doc->getElementsByTagName('body')->item(0);
    $innerHtml = '';
    if ($body) {
        foreach ($body->childNodes as $node) {
            $innerHtml .= $doc->saveHTML($node);
        }
    } else {
        // Fallback: salva o documento inteiro e remove tags html/body
        $innerHtml = $doc->saveHTML();
        $innerHtml = preg_replace('/^<!DOCTYPE.*?>/', '', $innerHtml);
        $innerHtml = preg_replace('/<\/?html>|<\/?body>/', '', $innerHtml);
    }

    return $innerHtml;
}

$publicDir = realpath(__DIR__) ?: __DIR__;
$baseUrl   = function_exists('app_base') ? app_base() : '';
$publicId = trim((string)($_GET['id'] ?? ''));
if ($publicId === '') { http_response_code(400); echo 'public_id não informado.'; exit; }

// ⬇️ Prefixo opcional
$prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';

// tabela de docs com public_id
$table = null;
foreach (['documents','documentos'] as $t) {
  $prefixed = $prefix . $t;
  try {
    $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($prefixed));
    if ($st && $st->fetchColumn()) {
      $st2 = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = 'public_id' LIMIT 1");
      $st2->execute([':t'=>$prefixed]);
      if ($st2->fetchColumn()) { $table = $prefixed; break; }
    }
  } catch (Throwable $e) {}
}
if (!$table) { http_response_code(500); echo 'Documentos sem public_id.'; exit; }

$st = $pdo->prepare("SELECT * FROM `$table` WHERE public_id = :pid LIMIT 1");
$st->execute([':pid'=>$publicId]);
$doc = $st->fetch(PDO::FETCH_ASSOC) ?: null;
if (!$doc) { http_response_code(404); echo 'Documento público não encontrado.'; exit; }

$title   = (string)($doc['title'] ?? $doc['titulo'] ?? 'Documento');
$content = (string)($doc['content'] ?? $doc['conteudo'] ?? '');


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

$nxTitleStyleAttr = ' style="' . e(implode(';', $nxTitleCss)) . '"';
$content = normalize_upload_urls($content, $publicDir, $baseUrl);
$content = remove_action_buttons($content);
$content = preg_replace('/\s(?:contenteditable|draggable)\s*=\s*(["\']?)true\1/i', '', $content) ?? $content;

$publicUserId   = (int)($_SESSION['public_user_id'] ?? 0);
$publicUserName = (string)($_SESSION['public_user_name'] ?? '');
$returnUrl = current_url();

// Nomes das tabelas com prefixo
$responsesTable = $prefix . 'petition_responses';
$publicUsersTable = $prefix . 'public_users';

// ensure tables incl updated_at
$pdo->exec("CREATE TABLE IF NOT EXISTS `$responsesTable` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  document_id INT NOT NULL,
  public_user_id INT NOT NULL,
  message TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,
  INDEX(document_id),
  INDEX(public_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

try {
  $stc = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME=:t AND COLUMN_NAME='updated_at' LIMIT 1");
  $stc->execute([':t'=>$responsesTable]);
  if (!$stc->fetchColumn()) {
    $pdo->exec("ALTER TABLE `$responsesTable` ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at");
  }
} catch (Throwable $e) {}

$pdo->exec("CREATE TABLE IF NOT EXISTS `$publicUsersTable` (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$docId = (int)($doc['id'] ?? 0);
$st = $pdo->prepare("SELECT r.id, r.public_user_id, r.message, r.created_at, r.updated_at, u.name
  FROM `$responsesTable` r
  JOIN `$publicUsersTable` u ON u.id = r.public_user_id
  WHERE r.document_id = :d
  ORDER BY r.id DESC
  LIMIT 50");
$st->execute([':d'=>$docId]);
$responses = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($title) ?></title>
  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;900&display=swap">
  <style>
    :root{--bg:#070b18;--border:rgba(255,255,255,.12);--text:#eaf0ff;--muted:#9aa8c9;--danger:#fb7185;--ok:#34d399;}
    body{margin:0; color:var(--text); font-family:Inter,system-ui;
      background:
        radial-gradient(1200px 700px at 10% 10%, rgba(110,231,255,.14), transparent 55%),
        radial-gradient(900px 600px at 90% 20%, rgba(167,139,250,.14), transparent 55%),
        var(--bg);
    }
    .wrap{max-width:980px; margin:0 auto; padding:16px;}
    .top{display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:12px 0;}
    .brand{display:flex; gap:10px; align-items:center;}
    .logo{width:40px; height:40px; border-radius:14px; border:1px solid var(--border);
      background: radial-gradient(circle at 30% 30%, rgba(110,231,255,.45), transparent 60%),
                  radial-gradient(circle at 70% 70%, rgba(167,139,250,.40), transparent 60%),
                  rgba(255,255,255,.03);
      display:grid; place-items:center; font-weight:950;
    }
    .btn{display:inline-flex; gap:8px; align-items:center; justify-content:center; padding:10px 12px; border-radius:14px;
      border:1px solid var(--border); background:rgba(255,255,255,.03); color:var(--text); font-weight:950; text-decoration:none; cursor:pointer;}
    .btn.primary{border-color:rgba(110,231,255,.35); background:linear-gradient(90deg, rgba(110,231,255,.16), rgba(167,139,250,.12));}
    .btn.danger{border-color:rgba(251,113,133,.35); background:rgba(251,113,133,.12);}
    .card{border:1px solid var(--border); background:rgba(255,255,255,.03); border-radius:18px; box-shadow:0 18px 44px rgba(0,0,0,.45); padding:14px;}
    h1{margin:0 0 10px 0; font-size:26px; font-weight:950; letter-spacing:.2px;}
    .pid{color:var(--muted); font-size:12px; font-weight:950; margin-bottom:12px;}
    .content{border:1px dashed rgba(255,255,255,.14); border-radius:16px; background:rgba(0,0,0,.10); padding:14px; overflow:auto;}
    .content img,.content video{max-width:100%}
    .sec{margin-top:14px}
    .sec-title{display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;}
    .sec-title h2{margin:0; font-size:16px; font-weight:950;}
    textarea{width:100%; min-height:110px; padding:10px 12px; border-radius:14px; border:1px solid var(--border); background:rgba(255,255,255,.03); color:var(--text); outline:none; resize:vertical;}
    .hint{color:var(--muted); font-size:13px}
    .list{display:grid; gap:10px}
    .resp{border:1px solid rgba(255,255,255,.10); background:rgba(255,255,255,.02); border-radius:16px; padding:12px}
    .resp .meta{color:var(--muted); font-size:12px; font-weight:950; display:flex; justify-content:space-between; gap:10px; flex-wrap:wrap;}
    .resp .actions{margin-top:10px; display:flex; gap:8px; flex-wrap:wrap; justify-content:flex-end;}
    .badge{display:inline-flex; gap:6px; align-items:center; padding:5px 8px; border-radius:999px; border:1px solid rgba(255,255,255,.12); background:rgba(0,0,0,.12); font-size:12px; font-weight:950;}
    .badge.edited{border-color:rgba(52,211,153,.25); color:#bbf7d0;}
    .toast{position:fixed; right:16px; top:16px; background:rgba(0,0,0,.55); border:1px solid var(--border); padding:10px 12px; border-radius:14px; opacity:0; transform:translateY(-6px); transition:.18s ease; z-index:9999;}
    .toast.show{opacity:1; transform:none;}
    .modal{display:none; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:9998; padding:16px;}
    .modal.open{display:block;}
    .modal-card{max-width:760px; margin:8vh auto; border:1px solid var(--border); background:rgba(15,20,40,.92); backdrop-filter:blur(10px); border-radius:18px; box-shadow:0 18px 44px rgba(0,0,0,.55); overflow:hidden;}
    .modal-head{display:flex; justify-content:space-between; align-items:center; gap:10px; padding:14px 16px; border-bottom:1px solid rgba(255,255,255,.10);}
    .modal-body{padding:16px; display:grid; gap:10px;}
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
    <div class="top">
      <div class="brand">
        <div class="logo">P</div>
        <div>
          <div style="font-weight:950;">Petição Pública</div>
          <div class="hint">Veja e responda online</div>
        </div>
      </div>
      <div style="display:flex; gap:10px; flex-wrap:wrap;">
        <?php if ($publicUserId > 0): ?>
          <span class="btn" style="cursor:default;"><i class="fa-solid fa-user"></i> <?= e($publicUserName ?: 'Respondente') ?></span>
          <a class="btn" href="<?= e($baseUrl) ?>/respond/logout.php?return=<?= urlencode($returnUrl) ?>"><i class="fa-solid fa-right-from-bracket"></i> Sair</a>
        <?php else: ?>
          <a class="btn" href="<?= e($baseUrl) ?>/respond/login.php?return=<?= urlencode($returnUrl) ?>"><i class="fa-solid fa-right-to-bracket"></i> Entrar</a>
          <a class="btn primary" href="<?= e($baseUrl) ?>/respond/register.php?return=<?= urlencode($returnUrl) ?>"><i class="fa-solid fa-user-plus"></i> Criar conta</a>
        <?php endif; ?>
      </div>
    </div>

    <div class="card">
      <h1<?= $nxTitleStyleAttr ?>><?= e($title) ?></h1>
      <div class="pid"><i class="fa-solid fa-link"></i> public_id: <b><?= e($publicId) ?></b></div>
      <div class="content"><?= $content ?></div>
    </div>

    <div class="sec">
      <div class="sec-title">
        <h2><i class="fa-solid fa-comments"></i> Respostas</h2>
        <div class="hint"><?= count($responses) ?> últimas respostas</div>
      </div>

      <div class="card">
        <?php if ($publicUserId <= 0): ?>
          <div class="hint">Para responder, crie conta ou entre.</div>
        <?php else: ?>
          <textarea id="msg" placeholder="Escreva sua resposta…"></textarea>
          <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top:10px;">
            <button class="btn primary" id="send"><i class="fa-solid fa-paper-plane"></i> Enviar resposta</button>
            <button class="btn" id="copy"><i class="fa-solid fa-link"></i> Copiar link</button>
          </div>
        <?php endif; ?>

        <div style="margin-top:14px;" class="list" id="respList">
          <?php if (empty($responses)): ?>
            <div class="hint">Ainda não há respostas.</div>
          <?php else: ?>
            <?php foreach ($responses as $r): ?>
              <?php
                $rid = (int)($r['id'] ?? 0);
                $ruid = (int)($r['public_user_id'] ?? 0);
                $own = ($publicUserId > 0 && $ruid === $publicUserId);

                $created = (string)($r['created_at'] ?? '');
                $updated = (string)($r['updated_at'] ?? '');
                $isEdited = ($updated !== '' && $updated !== $created);
              ?>
              <div class="resp" data-response-id="<?= $rid ?>">
                <div class="meta">
                  <span>
                    <i class="fa-solid fa-user"></i> <?= e((string)($r['name'] ?? '')) ?>
                    <?php if ($isEdited): ?>
                      <span class="badge edited" title="Esta resposta foi editada"><i class="fa-solid fa-pen"></i> Editado</span>
                    <?php endif; ?>
                  </span>
                  <span><i class="fa-regular fa-clock"></i> <?= e($created) ?></span>
                </div>

                <?php if ($isEdited): ?>
                  <div class="hint" style="margin-top:6px;">
                    <i class="fa-solid fa-pen-to-square"></i> Editado em: <b><?= e($updated) ?></b>
                  </div>
                <?php endif; ?>

                <div class="resp-text" style="margin-top:8px; white-space:pre-wrap;"><?= e((string)($r['message'] ?? '')) ?></div>

                <?php if ($own): ?>
                  <div class="actions">
                    <button class="btn" type="button" data-edit="<?= $rid ?>"><i class="fa-solid fa-pen"></i> Editar</button>
                    <button class="btn danger" type="button" data-del-resp="<?= $rid ?>"><i class="fa-solid fa-trash"></i> Eliminar</button>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div>

  <div class="toast" id="toast"></div>

  <div class="modal" id="editModal">
    <div class="modal-card">
      <div class="modal-head">
        <div style="font-weight:950;"><i class="fa-solid fa-pen"></i> Editar resposta</div>
        <button class="btn" type="button" id="editClose"><i class="fa-solid fa-xmark"></i></button>
      </div>
      <div class="modal-body">
        <textarea id="editText" placeholder="Atualize sua resposta…"></textarea>
        <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
          <button class="btn" type="button" id="editCancel">Cancelar</button>
          <button class="btn primary" type="button" id="editSave"><i class="fa-solid fa-check"></i> Guardar</button>
        </div>
      </div>
    </div>
  </div>

<script>
(function(){
  const baseUrl = <?= json_encode($baseUrl) ?>;

  const toast = (msg) => {
    const el = document.getElementById("toast");
    el.textContent = msg;
    el.classList.add("show");
    clearTimeout(window.__t);
    window.__t = setTimeout(()=>el.classList.remove("show"), 2000);
  };

  document.getElementById("copy")?.addEventListener("click", async ()=>{
    try{
      await navigator.clipboard.writeText(window.location.href);
      toast("Link copiado ✅");
    }catch(e){
      prompt("Copia o link:", window.location.href);
    }
  });

  document.getElementById("send")?.addEventListener("click", async ()=>{
    const msg = document.getElementById("msg");
    const text = (msg?.value || "").trim();
    if (!text) return toast("Escreva uma resposta.");

    try{
      const res = await fetch(baseUrl + "/api/public_response.php", {
        method:"POST",
        headers: {"Content-Type":"application/json"},
        body: JSON.stringify({ public_id: <?= json_encode($publicId) ?>, message: text })
      });
      const txt = await res.text();
      let data=null; try{data=JSON.parse(txt)}catch(e){}
      if (!res.ok || !data || data.success === false){
        console.error(res.status, txt);
        toast(data?.message || "Erro ao enviar.");
        return;
      }
      toast("Enviado ✅");
      setTimeout(()=>location.reload(), 450);
    }catch(e){
      console.error(e);
      toast("Falha de rede.");
    }
  });

  // Edit modal
  const modal = document.getElementById("editModal");
  const editText = document.getElementById("editText");
  let currentEditId = null;

  function openEdit(id, text){
    currentEditId = id;
    editText.value = text || "";
    modal.classList.add("open");
    setTimeout(()=>editText.focus(), 0);
  }
  function closeEdit(){
    modal.classList.remove("open");
    currentEditId = null;
  }
  document.getElementById("editClose")?.addEventListener("click", closeEdit);
  document.getElementById("editCancel")?.addEventListener("click", closeEdit);
  modal?.addEventListener("click", (e)=>{ if (e.target === modal) closeEdit(); });

  document.querySelectorAll("[data-edit]").forEach(btn=>{
    btn.addEventListener("click", ()=>{
      const id = btn.getAttribute("data-edit");
      const wrap = btn.closest(".resp");
      const text = wrap?.querySelector(".resp-text")?.textContent || "";
      openEdit(id, text);
    });
  });

  document.getElementById("editSave")?.addEventListener("click", async ()=>{
    const id = currentEditId;
    const text = (editText.value || "").trim();
    if (!id) return closeEdit();
    if (!text) return toast("A resposta não pode ficar vazia.");

    try{
      const res = await fetch(baseUrl + "/api/public_response_update.php", {
        method:"POST",
        headers: {"Content-Type":"application/json"},
        body: JSON.stringify({ public_id: <?= json_encode($publicId) ?>, response_id: Number(id), message: text })
      });
      const txt = await res.text();
      let data=null; try{data=JSON.parse(txt)}catch(e){}
      if (!res.ok || !data || data.success === false){
        console.error(res.status, txt);
        toast(data?.message || "Erro ao atualizar.");
        return;
      }
      toast("Atualizado ✅");
      closeEdit();
      setTimeout(()=>location.reload(), 450);
    }catch(e){
      console.error(e);
      toast("Falha de rede.");
    }
  });

  document.querySelectorAll("[data-del-resp]").forEach(btn=>{
    btn.addEventListener("click", async ()=>{
      const id = btn.getAttribute("data-del-resp");
      if (!confirm("Eliminar esta resposta?")) return;

      try{
        const res = await fetch(baseUrl + "/api/public_response_delete.php", {
          method:"POST",
          headers: {"Content-Type":"application/json"},
          body: JSON.stringify({ public_id: <?= json_encode($publicId) ?>, response_id: Number(id) })
        });
        const txt = await res.text();
        let data=null; try{data=JSON.parse(txt)}catch(e){}
        if (!res.ok || !data || data.success === false){
          console.error(res.status, txt);
          toast(data?.message || "Erro ao eliminar.");
          return;
        }
        toast("Eliminado ✅");
        setTimeout(()=>location.reload(), 450);
      }catch(e){
        console.error(e);
        toast("Falha de rede.");
      }
    });
  });

})();
</script>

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