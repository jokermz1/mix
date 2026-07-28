<?php
declare(strict_types=1);

$pdo = require dirname(__DIR__, 2) . '/init.php';

require_once dirname(__DIR__, 2) . '/Middlewares/Auth.php';
require_once dirname(__DIR__, 2) . '/Middlewares/Tenant.php';

// ✅ customer logado
require_role(['customer', 'admin']); // se quiser só customer, deixa só ['customer']

// Descobrir user/tenant com tolerância a chaves diferentes de sessão
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
$userId   = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? $_SESSION['usuario_id'] ?? 0);
$tenantId = (int)($_SESSION['tenant_id'] ?? 0);
$userName = (string)($_SESSION['display_name'] ?? $_SESSION['name'] ?? $_SESSION['usuario_nome'] ?? 'Usuário');

if ($userId <= 0) {
  http_response_code(401);
  echo 'Não autenticado';
  exit;
}

function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Base URL (se você roda em subpasta, ajuste)
$baseUrl = ''; // ex: '/peticaosaas'

// Buscar docs do usuário (ajuste tabela/colunas se necessário)
$docs = [];
try {
  // Se você usa multi-tenant por tenant_id, mantém o filtro.
  // Se não usa, pode remover AND tenant_id = :tenant_id
  $sql = "
    SELECT id, title, public_id, created_at, updated_at
    FROM documents
    WHERE user_id = :user_id
      AND (:tenant_id = 0 OR tenant_id = :tenant_id)
    ORDER BY updated_at DESC, id DESC
  ";
  $st = $pdo->prepare($sql);
  $st->execute([':user_id' => $userId, ':tenant_id' => $tenantId]);
  $docs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  // Se der erro por nomes diferentes, o editor ainda abre, só não lista docs.
  $docs = [];
}

$title = 'Nexus Editor • ' . $userName;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title><?= esc($title) ?></title>

  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&family=Inter:wght@300;400;600;700&display=swap">

  <style>
    :root{
      --bg:#070b18;
      --panel:rgba(255,255,255,.06);
      --panel2:rgba(255,255,255,.04);
      --border:rgba(255,255,255,.10);
      --text:#eaf0ff;
      --muted:#9aa8c9;
      --accent:#6ee7ff;
      --accent2:#a78bfa;
      --danger:#fb7185;
      --ok:#34d399;
      --shadow:0 24px 60px rgba(0,0,0,.45);
      --r:18px;
    }
    *{box-sizing:border-box}
    html,body{height:100%}
    body{
      margin:0;
      color:var(--text);
      font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Noto Sans,Arial;
      background:
        radial-gradient(1200px 700px at 10% 10%, rgba(110,231,255,.14), transparent 55%),
        radial-gradient(900px 600px at 90% 20%, rgba(167,139,250,.14), transparent 55%),
        radial-gradient(900px 700px at 60% 90%, rgba(52,211,153,.10), transparent 55%),
        var(--bg);
      overflow:hidden;
    }

    .nexus-top-bar{
      height:74px;
      display:flex; align-items:center; justify-content:space-between;
      padding:12px 16px;
      border-bottom:1px solid var(--border);
      background:linear-gradient(180deg, rgba(255,255,255,.06), rgba(255,255,255,.02));
      backdrop-filter: blur(10px);
    }
    .user-holo-card{
      display:flex; gap:12px; align-items:center;
      padding:10px 12px;
      border:1px solid var(--border);
      border-radius:var(--r);
      background:rgba(255,255,255,.03);
      box-shadow: var(--shadow);
    }
    .hologram-avatar{
      width:44px; height:44px; border-radius:16px;
      display:grid; place-items:center;
      font-weight:800;
      background:
        radial-gradient(circle at 30% 30%, var(--accent), rgba(110,231,255,.20) 45%, transparent 70%),
        radial-gradient(circle at 70% 70%, var(--accent2), rgba(167,139,250,.18) 50%, transparent 72%),
        rgba(255,255,255,.04);
      border:1px solid var(--border);
    }
    .user-greeting h3{margin:0; font-size:14px}
    .user-greeting p{margin:2px 0 0; font-size:12px; color:var(--muted)}
    .nexus-actions{display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end}
    .nexus-btn{
      display:inline-flex; align-items:center; gap:8px;
      padding:10px 12px;
      border-radius:14px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      color:var(--text);
      cursor:pointer;
      font-weight:650;
      transition:.15s ease;
      user-select:none;
    }
    .nexus-btn:hover{transform:translateY(-1px); background:rgba(255,255,255,.05)}
    .nexus-btn.primary{
      border-color: rgba(110,231,255,.35);
      background: linear-gradient(90deg, rgba(110,231,255,.16), rgba(167,139,250,.12));
    }
    .nexus-btn.danger{border-color: rgba(251,113,133,.35); background: rgba(251,113,133,.12)}
    .nexus-btn.small{padding:9px 10px; border-radius:12px; font-size:13px}

    .nexus-editor-container{
      height: calc(100vh - 74px);
      display:grid;
      grid-template-columns: 280px 1fr 300px;
      gap:12px;
      padding:12px;
    }
    .nexus-sidebar{
      border:1px solid var(--border);
      border-radius:var(--r);
      background:rgba(255,255,255,.03);
      box-shadow: var(--shadow);
      overflow:auto;
    }
    .sidebar-title{
      padding:14px 14px;
      border-bottom:1px solid var(--border);
      font-weight:800;
      letter-spacing:.2px;
      display:flex; gap:10px; align-items:center;
      background:rgba(255,255,255,.02);
      position:sticky; top:0;
      backdrop-filter: blur(10px);
      z-index:2;
    }
    .insert-buttons-grid{display:grid; grid-template-columns: 1fr 1fr; gap:10px; padding:12px}
    .insert-btn{
      display:flex; flex-direction:column; gap:8px; align-items:center; justify-content:center;
      padding:14px 10px;
      border-radius:16px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.02);
      color:var(--text);
      cursor:pointer;
      transition:.15s ease;
      font-weight:700;
    }
    .insert-btn:hover{transform:translateY(-1px); background:rgba(255,255,255,.05)}
    .insert-btn i{font-size:18px; opacity:.95}
    .insert-btn span{font-size:12px; color:var(--muted); font-weight:650}

    .nexus-editor-main{
      border:1px solid var(--border);
      border-radius:var(--r);
      background:rgba(255,255,255,.03);
      box-shadow: var(--shadow);
      overflow:auto;
      padding:14px;
    }
    .title-holo{
      font-family:Poppins,Inter,system-ui;
      font-size:34px;
      font-weight:800;
      outline:none;
      padding:10px 12px;
      border-radius:16px;
      border:1px dashed rgba(255,255,255,.14);
      background:rgba(255,255,255,.02);
      margin-bottom:12px;
    }
    .content-holo-area{
      min-height: calc(100% - 80px);
      padding:12px;
      border-radius:16px;
      border:1px dashed rgba(255,255,255,.12);
      background:rgba(0,0,0,.12);
    }
    .empty-holo-state{
      display:flex; flex-direction:column; align-items:center; justify-content:center;
      gap:10px;
      padding:34px 10px;
      color:var(--muted);
      text-align:center;
    }
    .empty-icon{font-size:22px; opacity:.9}
    .empty-title{font-weight:800; color:var(--text)}
    .block{
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      border-radius:16px;
      padding:12px;
      margin-bottom:10px;
      position:relative;
    }
    .block .actions{
      position:absolute; top:8px; right:8px;
      display:flex; gap:8px;
      opacity:.85;
    }
    .icon-btn{
      width:34px; height:34px; border-radius:12px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      color:var(--text);
      cursor:pointer;
    }
    .icon-btn:hover{background:rgba(255,255,255,.06)}
    .block[draggable="true"]{cursor:grab}
    .block.dragging{opacity:.6}

    .prop-wrap{padding:12px}
    .property-item{margin-bottom:12px}
    .property-label{display:block; font-size:12px; color:var(--muted); margin-bottom:6px; font-weight:700}
    .property-input,.property-number{
      width:100%;
      padding:10px 12px;
      border-radius:14px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      color:var(--text);
      outline:none;
    }
    .style-buttons{display:flex; gap:8px}
    .style-btn{
      flex:1;
      padding:10px 10px;
      border-radius:14px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      color:var(--text);
      cursor:pointer;
      font-weight:750;
      font-size:12px;
    }
    .style-btn.active{border-color: rgba(110,231,255,.35); background: rgba(110,231,255,.10)}

    .tool-controls{padding:12px; display:grid; gap:10px}
    .tool-btn{
      display:flex; align-items:center; gap:10px;
      padding:12px 12px;
      border-radius:16px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.02);
      cursor:pointer;
      font-weight:800;
    }
    .tool-btn:hover{background:rgba(255,255,255,.05)}
    .tool-btn span{color:var(--muted); font-weight:700}

    .nexus-floating-bar{
      position:fixed;
      left:50%;
      transform:translateX(-50%);
      bottom:16px;
      display:flex; gap:10px;
      padding:10px;
      border-radius:18px;
      border:1px solid var(--border);
      background:rgba(10,14,30,.55);
      backdrop-filter: blur(10px);
      box-shadow: var(--shadow);
    }

    .nexus-modal{
      position:fixed; inset:0;
      display:none;
      place-items:center;
      background: rgba(0,0,0,.55);
      z-index:90;
      padding:14px;
    }
    .nexus-modal.open{display:grid}
    .nexus-modal-content{
      width:min(860px, 100%);
      border-radius:18px;
      border:1px solid var(--border);
      background:rgba(15,20,40,.85);
      backdrop-filter: blur(12px);
      box-shadow: var(--shadow);
      overflow:hidden;
    }
    .nexus-modal-header{
      display:flex; align-items:center; justify-content:space-between;
      padding:14px 16px;
      border-bottom:1px solid var(--border);
    }
    .nexus-modal-title{font-weight:900; display:flex; gap:10px; align-items:center}
    .modal-close{
      width:40px; height:40px;
      border-radius:14px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      color:var(--text);
      cursor:pointer;
      font-size:20px;
    }
    .doc-list{padding:14px; display:grid; gap:10px}
    .doc-item{
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      border-radius:16px;
      padding:12px;
      display:flex; justify-content:space-between; gap:12px; align-items:center;
    }
    .doc-item .meta{color:var(--muted); font-size:12px; margin-top:4px}
    .toast{
      position:fixed; right:16px; top:86px;
      background:rgba(0,0,0,.55);
      border:1px solid var(--border);
      color:var(--text);
      padding:10px 12px;
      border-radius:14px;
      box-shadow: var(--shadow);
      opacity:0; transform: translateY(-6px);
      transition:.18s ease;
      z-index:120;
      pointer-events:none;
    }
    .toast.show{opacity:1; transform:none}
    @media (max-width: 1080px){
      body{overflow:auto}
      .nexus-editor-container{grid-template-columns:1fr; height:auto}
      .nexus-floating-bar{left:14px; right:14px; transform:none; justify-content:space-between}
    }
  </style>
</head>

<body>
  <div class="nexus-top-bar">
    <div class="user-holo-card">
      <div class="hologram-avatar"><?= esc(mb_strtoupper(mb_substr($userName, 0, 1))) ?></div>
      <div class="user-greeting">
        <h3><?= esc($userName) ?></h3>
        <p>Editor Nexus • customer</p>
      </div>
    </div>

    <div class="nexus-actions">
      <button class="nexus-btn" id="btn-documents"><i class="fas fa-cube"></i><span>Meus Projetos</span></button>
      <button class="nexus-btn primary" id="btn-save"><i class="fas fa-cloud-upload-alt"></i><span>Sincronizar</span></button>
      <a class="nexus-btn danger" href="<?= esc($baseUrl) ?>/logout.php"><i class="fas fa-power-off"></i><span>Logout</span></a>
    </div>
  </div>

  <div class="nexus-editor-container">
    <!-- Left -->
    <aside class="nexus-sidebar">
      <div class="sidebar-title"><i class="fas fa-plus-circle"></i> Inserir Elementos</div>
      <div class="insert-buttons-grid">
        <button class="insert-btn" data-type="texto"><i class="fas fa-font"></i><span>Texto</span></button>
        <button class="insert-btn" data-type="imagem"><i class="fas fa-image"></i><span>Imagem</span></button>
        <button class="insert-btn" data-type="video"><i class="fas fa-video"></i><span>Vídeo</span></button>
        <button class="insert-btn" data-type="audio"><i class="fas fa-music"></i><span>Áudio</span></button>
        <button class="insert-btn" data-type="divisor"><i class="fas fa-grip-lines"></i><span>Divisor</span></button>
        <button class="insert-btn" data-type="limpar"><i class="fas fa-broom"></i><span>Limpar</span></button>
      </div>
    </aside>

    <!-- Center -->
    <main class="nexus-editor-main">
      <div class="title-holo" contenteditable="true" id="titulo">Novo Documento</div>
      <div class="content-holo-area" id="conteudo">
        <div class="empty-holo-state" id="emptyState">
          <div class="empty-icon"><i class="fas fa-sparkles"></i></div>
          <div class="empty-title">Comece a criar</div>
          <div class="empty-subtitle">Clique num elemento na barra lateral ou arraste arquivos aqui</div>
        </div>
      </div>
    </main>

    <!-- Right -->
    <aside class="nexus-sidebar">
      <div class="sidebar-title"><i class="fas fa-sliders-h"></i> Propriedades</div>
      <div class="prop-wrap">
        <div class="property-item">
          <label class="property-label">Cor do Título</label>
          <input type="color" id="cor-titulo" value="#6ee7ff" class="property-input">
        </div>
        <div class="property-item">
          <label class="property-label">Tamanho do Título (px)</label>
          <input type="number" id="tamanho-titulo" min="16" max="72" value="34" class="property-number">
        </div>
        <div class="property-item">
          <label class="property-label">Estilo do Título</label>
          <div class="style-buttons">
            <button class="style-btn active" data-style="normal">Normal</button>
            <button class="style-btn" data-style="bold">Negrito</button>
            <button class="style-btn" data-style="italic">Itálico</button>
          </div>
        </div>
      </div>

      <div class="sidebar-title"><i class="fas fa-tools"></i> Ferramentas</div>
      <div class="tool-controls">
        <button class="tool-btn" id="btn-visualizar"><i class="fas fa-eye"></i> <span>Visualizar</span></button>
        <button class="tool-btn" id="btn-export"><i class="fas fa-download"></i> <span>Exportar HTML</span></button>
        <button class="tool-btn" id="btn-ai"><i class="fas fa-robot"></i> <span>IA Assistente</span></button>
      </div>
    </aside>
  </div>

  <div class="nexus-floating-bar">
    <button class="nexus-btn small" id="btn-add-text"><i class="fas fa-font"></i><span>Texto</span></button>
    <button class="nexus-btn small" id="btn-add-image"><i class="fas fa-image"></i><span>Imagem</span></button>
    <button class="nexus-btn small" id="btn-add-video"><i class="fas fa-video"></i><span>Vídeo</span></button>
    <button class="nexus-btn small primary" id="btn-save-floating"><i class="fas fa-save"></i><span>Salvar</span></button>
  </div>

  <!-- Modal docs -->
  <div class="nexus-modal" id="modal-documentos" aria-hidden="true">
    <div class="nexus-modal-content">
      <div class="nexus-modal-header">
        <div class="nexus-modal-title"><i class="fas fa-cube"></i> Meus Documentos</div>
        <button class="modal-close" id="fechar-documentos">×</button>
      </div>
      <div class="doc-list" id="lista-documentos"></div>
    </div>
  </div>

  <div class="toast" id="toast"></div>

<script>
(function(){
  const baseUrl = <?= json_encode($baseUrl) ?>;

  // Endpoints (peticaosaas)
  const API = {
    save:   baseUrl + "/api/salvar_documento.php",
    load:   baseUrl + "/api/carregar_documento.php",
    del:    baseUrl + "/api/excluir_documento.php",
    upload: baseUrl + "/upload.php",
  };

  const docs = <?= json_encode($docs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

  const $ = (id) => document.getElementById(id);

  const tituloEl  = $("titulo");
  const conteudoEl= $("conteudo");
  const emptyState= $("emptyState");

  const modal = $("modal-documentos");
  const listaDocs = $("lista-documentos");

  let currentDocId = null;
  let currentPublicId = null;

  // Toast
  window.__toast = function(msg){
    const el = $("toast");
    el.textContent = msg;
    el.classList.add("show");
    clearTimeout(window.__toastTimer);
    window.__toastTimer = setTimeout(()=>el.classList.remove("show"), 2400);
  };

  function ensureEmptyState(){
    const blocks = conteudoEl.querySelectorAll(".block");
    if (blocks.length === 0) {
      if (!emptyState) return;
      emptyState.style.display = "flex";
    } else if (emptyState) {
      emptyState.style.display = "none";
    }
  }

  function escapeHTML(s){
    return (s||"").replace(/[&<>"']/g, c => ({
      "&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"
    }[c]));
  }

  // Drag & drop reorder
  function enableDnD(block){
    block.setAttribute("draggable","true");
    block.addEventListener("dragstart", ()=> block.classList.add("dragging"));
    block.addEventListener("dragend", ()=> block.classList.remove("dragging"));
  }
  conteudoEl.addEventListener("dragover", (e)=>{
    e.preventDefault();
    const dragging = conteudoEl.querySelector(".dragging");
    if (!dragging) return;
    const after = getDragAfterElement(conteudoEl, e.clientY);
    if (after == null) conteudoEl.appendChild(dragging);
    else conteudoEl.insertBefore(dragging, after);
  });
  function getDragAfterElement(container, y){
    const els = [...container.querySelectorAll(".block:not(.dragging)")];
    return els.reduce((closest, child)=>{
      const box = child.getBoundingClientRect();
      const offset = y - box.top - box.height / 2;
      if (offset < 0 && offset > closest.offset) return { offset, element: child };
      return closest;
    }, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
  }

  // Block builder
  function makeBlock(innerHTML){
    const block = document.createElement("div");
    block.className = "block";
    block.innerHTML = `
      <div class="actions">
        <button class="icon-btn" data-act="up" title="Subir"><i class="fa-solid fa-arrow-up"></i></button>
        <button class="icon-btn" data-act="down" title="Descer"><i class="fa-solid fa-arrow-down"></i></button>
        <button class="icon-btn" data-act="del" title="Remover"><i class="fa-solid fa-trash"></i></button>
      </div>
      ${innerHTML}
    `;
    enableDnD(block);

    block.addEventListener("click",(e)=>{
      const b = e.target.closest("button[data-act]");
      if (!b) return;
      const act = b.getAttribute("data-act");
      if (act === "del") {
        block.remove();
        ensureEmptyState();
      } else if (act === "up") {
        const prev = block.previousElementSibling;
        if (prev) conteudoEl.insertBefore(block, prev);
      } else if (act === "down") {
        const next = block.nextElementSibling;
        if (next) conteudoEl.insertBefore(next, block);
      }
    });

    return block;
  }

  // Inserts
  async function pickAndUpload(accept){
    return new Promise((resolve)=>{
      const input = document.createElement("input");
      input.type = "file";
      input.accept = accept;
      input.onchange = async () => {
        const f = input.files && input.files[0];
        if (!f) return resolve(null);

        const fd = new FormData();
        fd.append("file", f);

        try{
          const res = await fetch(API.upload, { method:"POST", body: fd });
          const txt = await res.text();
          // Você pode devolver JSON do upload.php (recomendado). Aqui tolera texto.
          try{
            const data = JSON.parse(txt);
            if (data && (data.url || data.path)) return resolve(data.url || data.path);
          }catch(e){}
          // fallback: se upload.php devolver a URL diretamente
          if (res.ok) return resolve(txt.trim());
          return resolve(null);
        }catch(e){
          console.error(e);
          resolve(null);
        }
      };
      input.click();
    });
  }

  function addText(){
    const block = makeBlock(`
      <div contenteditable="true" style="outline:none; min-height:40px; line-height:1.55;">
        <b>Texto:</b> escreva aqui…
      </div>
    `);
    conteudoEl.appendChild(block);
    ensureEmptyState();
  }

  async function addImage(){
    const url = await pickAndUpload("image/*");
    if (!url) return __toast("Upload de imagem falhou");
    const block = makeBlock(`
      <div>
        <img src="${escapeHTML(url)}" style="max-width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);" />
      </div>
    `);
    conteudoEl.appendChild(block);
    ensureEmptyState();
  }

  async function addVideo(){
    const url = await pickAndUpload("video/*");
    if (!url) return __toast("Upload de vídeo falhou");
    const block = makeBlock(`
      <video controls style="width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);">
        <source src="${escapeHTML(url)}">
      </video>
    `);
    conteudoEl.appendChild(block);
    ensureEmptyState();
  }

  async function addAudio(){
    const url = await pickAndUpload("audio/*");
    if (!url) return __toast("Upload de áudio falhou");
    const block = makeBlock(`
      <audio controls style="width:100%;">
        <source src="${escapeHTML(url)}">
      </audio>
    `);
    conteudoEl.appendChild(block);
    ensureEmptyState();
  }

  function addDivider(){
    const block = makeBlock(`
      <hr style="border:none; border-top:1px solid rgba(255,255,255,.18); margin:8px 0;">
    `);
    conteudoEl.appendChild(block);
    ensureEmptyState();
  }

  function clearAll(){
    if (!confirm("Limpar o conteúdo do documento?")) return;
    conteudoEl.querySelectorAll(".block").forEach(b=>b.remove());
    ensureEmptyState();
  }

  // Serialize / hydrate
  function getContentHTML(){
    // salva só os blocos (sem emptyState)
    const clone = conteudoEl.cloneNode(true);
    clone.querySelectorAll("#emptyState").forEach(n=>n.remove());
    return [...clone.querySelectorAll(".block")].map(b=>b.outerHTML).join("\n");
  }

  function setContentHTML(html){
    conteudoEl.innerHTML = "";
    if (!html || !html.trim()){
      conteudoEl.appendChild(emptyState);
      ensureEmptyState();
      return;
    }
    // injeta html como blocos
    const wrap = document.createElement("div");
    wrap.innerHTML = html;
    wrap.querySelectorAll(".block").forEach(b=>{
      // re-enable DnD + actions
      enableDnD(b);
      conteudoEl.appendChild(b);
    });
    ensureEmptyState();
  }

  function getConfigs(){
    return JSON.stringify({
      titleColor: $("cor-titulo").value,
      titleSize: Number($("tamanho-titulo").value || 34),
      titleStyle: document.querySelector(".style-btn.active")?.dataset?.style || "normal",
    });
  }

  function applyConfigs(cfg){
    try{
      const c = JSON.parse(cfg||"{}");
      if (c.titleColor) $("cor-titulo").value = c.titleColor;
      if (c.titleSize)  $("tamanho-titulo").value = c.titleSize;
      if (c.titleStyle){
        document.querySelectorAll(".style-btn").forEach(b=>{
          b.classList.toggle("active", b.dataset.style === c.titleStyle);
        });
      }
      syncTitleStyle();
    }catch(e){}
  }

  function syncTitleStyle(){
    const color = $("cor-titulo").value;
    const size  = Number($("tamanho-titulo").value || 34);
    const style = document.querySelector(".style-btn.active")?.dataset?.style || "normal";
    tituloEl.style.color = color;
    tituloEl.style.fontSize = size + "px";
    tituloEl.style.fontWeight = (style === "bold") ? "900" : "800";
    tituloEl.style.fontStyle = (style === "italic") ? "italic" : "normal";
  }

  // Save / Load / Delete
  async function saveDoc(){
    const payload = {
      documento_id: currentDocId, // tolerância (se seu endpoint usa document_id, ajuste lá)
      document_id: currentDocId,
      titulo: (tituloEl.textContent || "").trim() || "Sem título",
      title:  (tituloEl.textContent || "").trim() || "Sem título",
      conteudo: getContentHTML(),
      content:  getContentHTML(),
      configs:  getConfigs(),
    };

    try{
      const res = await fetch(API.save, {
        method:"POST",
        headers: {"Content-Type":"application/json"},
        body: JSON.stringify(payload)
      });
      const txt = await res.text();
      let data = null;
      try{ data = JSON.parse(txt); }catch(e){}

      if (!res.ok){
        console.error("save", res.status, txt);
        return __toast("Erro ao guardar ("+res.status+")");
      }

      // aceita tanto {success:true, documento_id} (petição)
      // quanto {ok:true, id} (saas)
      if (data){
        currentDocId = data.documento_id || data.id || currentDocId;
        currentPublicId = data.public_id || currentPublicId;
      }

      __toast("Guardado ✅");
      refreshDocsAfterSave(payload.titulo || payload.title, currentDocId, currentPublicId);
    }catch(e){
      console.error(e);
      __toast("Falha de rede ao guardar");
    }
  }

  async function loadDoc(id){
    try{
      const res = await fetch(API.load + "?id=" + encodeURIComponent(id));
      const txt = await res.text();
      let data = null;
      try{ data = JSON.parse(txt); }catch(e){}
      if (!res.ok || !data){
        console.error("load", res.status, txt);
        return __toast("Erro ao carregar");
      }

      // petição: {success:true, documento:{...}}
      // saas:    {ok:true, doc:{...}}
      const doc = data.documento || data.doc || data.document || null;
      if (!doc) return __toast("Documento inválido");

      currentDocId = doc.id || id;
      currentPublicId = doc.public_id || null;

      tituloEl.textContent = doc.titulo || doc.title || "Sem título";
      setContentHTML(doc.conteudo || doc.content || "");
      applyConfigs(doc.configs || "{}");

      closeModal();
      __toast("Carregado ✅");
    }catch(e){
      console.error(e);
      __toast("Falha ao carregar");
    }
  }

  async function deleteDoc(id){
    if (!confirm("Excluir este documento?")) return;
    try{
      const res = await fetch(API.del + "?id=" + encodeURIComponent(id), { method:"POST" });
      const txt = await res.text();
      let data=null; try{data=JSON.parse(txt);}catch(e){}
      if (!res.ok){
        console.error("del", res.status, txt);
        return __toast("Erro ao excluir");
      }
      __toast("Excluído ✅");
      renderDocs(docs.filter(d => String(d.id) !== String(id)));
    }catch(e){
      console.error(e);
      __toast("Falha ao excluir");
    }
  }

  function refreshDocsAfterSave(title, id, publicId){
    if (!id) return;
    const idx = docs.findIndex(d => String(d.id) === String(id));
    const row = {
      id,
      title: title || "Sem título",
      public_id: publicId || null,
      updated_at: new Date().toISOString().slice(0,19).replace("T"," ")
    };
    if (idx >= 0) docs[idx] = {...docs[idx], ...row};
    else docs.unshift(row);
    // se modal estiver aberto, atualiza
    if (modal.classList.contains("open")) renderDocs(docs);
  }

  // Modal render
  function renderDocs(list){
    listaDocs.innerHTML = "";
    if (!list || list.length === 0){
      listaDocs.innerHTML = `
        <div class="empty-holo-state">
          <div class="empty-icon"><i class="fas fa-cube"></i></div>
          <div class="empty-title">Nenhum documento encontrado</div>
          <div class="empty-subtitle">Crie e salve seu primeiro documento.</div>
        </div>
      `;
      return;
    }

    list.forEach(d=>{
      const item = document.createElement("div");
      item.className = "doc-item";
      item.innerHTML = `
        <div>
          <div style="font-weight:900">${escapeHTML(d.title || d.titulo || ("Documento #" + d.id))}</div>
          <div class="meta">ID: ${escapeHTML(String(d.id))}${d.public_id ? " • Public: "+escapeHTML(String(d.public_id)) : ""}</div>
        </div>
        <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end">
          <button class="nexus-btn" data-act="open"><i class="fa-solid fa-folder-open"></i><span>Abrir</span></button>
          <button class="nexus-btn danger" data-act="del"><i class="fa-solid fa-trash"></i><span>Excluir</span></button>
        </div>
      `;
      item.querySelector('[data-act="open"]').addEventListener("click", ()=> loadDoc(d.id));
      item.querySelector('[data-act="del"]').addEventListener("click", ()=> deleteDoc(d.id));
      listaDocs.appendChild(item);
    });
  }

  function openModal(){
    renderDocs(docs);
    modal.classList.add("open");
    modal.setAttribute("aria-hidden","false");
  }
  function closeModal(){
    modal.classList.remove("open");
    modal.setAttribute("aria-hidden","true");
  }

  // Visualize / Export / AI
  function visualizar(){
    if (!currentDocId){
      __toast("Guarde primeiro para visualizar");
      return;
    }
    // ajuste se seu route de view for outro:
    window.open(baseUrl + "/customer/document_view.php?id=" + encodeURIComponent(currentDocId), "_blank");
  }

  function exportHTML(){
    const html = `
<!doctype html><html lang="pt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>${escapeHTML((tituloEl.textContent||"Documento").trim())}</title>
<style>body{font-family:Inter,system-ui;margin:40px;line-height:1.6} img,video{max-width:100%}</style>
</head><body>
<h1>${escapeHTML((tituloEl.textContent||"Documento").trim())}</h1>
${getContentHTML()}
</body></html>`;
    const blob = new Blob([html], {type:"text/html;charset=utf-8"});
    const a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = ((tituloEl.textContent||"documento").trim().replace(/\s+/g,"_").slice(0,50) || "documento") + ".html";
    a.click();
    URL.revokeObjectURL(a.href);
  }

  function aiAssist(){
    __toast("IA: liga isto ao teu endpoint quando quiseres 🙂");
  }

  // Title props listeners
  $("cor-titulo").addEventListener("input", syncTitleStyle);
  $("tamanho-titulo").addEventListener("input", syncTitleStyle);
  document.querySelectorAll(".style-btn").forEach(b=>{
    b.addEventListener("click", ()=>{
      document.querySelectorAll(".style-btn").forEach(x=>x.classList.remove("active"));
      b.classList.add("active");
      syncTitleStyle();
    });
  });
  syncTitleStyle();

  // Sidebar insert listeners
  document.querySelectorAll(".insert-btn").forEach(btn=>{
    btn.addEventListener("click", async ()=>{
      const t = btn.dataset.type;
      if (t === "texto") return addText();
      if (t === "imagem") return addImage();
      if (t === "video") return addVideo();
      if (t === "audio") return addAudio();
      if (t === "divisor") return addDivider();
      if (t === "limpar") return clearAll();
    });
  });

  // Floating bar
  $("btn-add-text").addEventListener("click", addText);
  $("btn-add-image").addEventListener("click", addImage);
  $("btn-add-video").addEventListener("click", addVideo);
  $("btn-save-floating").addEventListener("click", saveDoc);

  // Top actions
  $("btn-save").addEventListener("click", saveDoc);
  $("btn-documents").addEventListener("click", openModal);
  $("fechar-documentos").addEventListener("click", closeModal);
  modal.addEventListener("click", (e)=>{ if (e.target === modal) closeModal(); });

  $("btn-visualizar").addEventListener("click", visualizar);
  $("btn-export").addEventListener("click", exportHTML);
  $("btn-ai").addEventListener("click", aiAssist);

  // Drag-drop files into editor area
  conteudoEl.addEventListener("dragover", (e)=>{ e.preventDefault(); });
  conteudoEl.addEventListener("drop", async (e)=>{
    e.preventDefault();
    const files = e.dataTransfer && e.dataTransfer.files ? [...e.dataTransfer.files] : [];
    if (!files.length) return;
    for (const f of files){
      if (f.type.startsWith("image/")) {
        const url = await uploadFileDirect(f);
        if (url) {
          const b = makeBlock(`<img src="${escapeHTML(url)}" style="max-width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);" />`);
          conteudoEl.appendChild(b);
        }
      } else if (f.type.startsWith("video/")) {
        const url = await uploadFileDirect(f);
        if (url) {
          const b = makeBlock(`<video controls style="width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);"><source src="${escapeHTML(url)}"></video>`);
          conteudoEl.appendChild(b);
        }
      } else if (f.type.startsWith("audio/")) {
        const url = await uploadFileDirect(f);
        if (url) {
          const b = makeBlock(`<audio controls style="width:100%"><source src="${escapeHTML(url)}"></audio>`);
          conteudoEl.appendChild(b);
        }
      } else {
        // fallback: texto
        const b = makeBlock(`<div contenteditable="true" style="outline:none; min-height:40px;"><b>Arquivo:</b> ${escapeHTML(f.name)}</div>`);
        conteudoEl.appendChild(b);
      }
    }
    ensureEmptyState();
  });

  async function uploadFileDirect(file){
    const fd = new FormData();
    fd.append("file", file);
    try{
      const res = await fetch(API.upload, {method:"POST", body: fd});
      const txt = await res.text();
      try{
        const data = JSON.parse(txt);
        return data.url || data.path || null;
      }catch(e){}
      return res.ok ? txt.trim() : null;
    }catch(e){
      console.error(e);
      return null;
    }
  }

  ensureEmptyState();
})();
</script>

</body>
</html>