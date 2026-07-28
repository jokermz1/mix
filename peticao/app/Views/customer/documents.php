<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $documents */
/** @var bool $hasPublicId */
/** @var bool $hasStatus */

$baseUrl   = rtrim((string)($baseUrl ?? (function_exists('app_base') ? app_base() : '')), '/');
$activeNav = 'documents';
$pageActions = '
  <a class="btn primary" href="' . $baseUrl . '/customer/editor.php">➕ Criar Documento</a>
  <a class="btn" href="' . $baseUrl . '/customer/index.php">🏠 Dashboard</a>
';

@include dirname(__DIR__, 3) . '/includes/header.php';

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function fmt_date(string $dt): string {
  return $dt !== '' ? $dt : '—';
}
?>
<style>
/* ===== Customer Documents (Nexus UI) — scoped ===== */
.nx-docs{padding:18px; max-width:1200px; margin:0 auto;}
.nx-head{display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;}
.nx-title{display:flex; flex-direction:column; gap:4px;}
.nx-title h2{margin:0; font-weight:950; letter-spacing:.2px;}
.nx-sub{color:#9aa8c9; font-size:13px}
.nx-actions{display:flex; gap:10px; flex-wrap:wrap; align-items:center; justify-content:flex-end;}
.nx-search{margin-top:12px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;}
.nx-input{
  min-width:260px; width:360px; max-width:100%;
  padding:10px 12px;
  border-radius:14px;
  border:1px solid rgba(255,255,255,.12);
  background:rgba(255,255,255,.03);
  color:#eaf0ff;
  outline:none;
}
.nx-pill{display:inline-flex; align-items:center; gap:8px; padding:8px 10px; border-radius:999px;
  border:1px solid rgba(255,255,255,.10); background:rgba(255,255,255,.03); color:#9aa8c9; font-size:12px; font-weight:900;
}
.nx-grid{margin-top:14px; display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:12px;}
@media(max-width:1100px){.nx-grid{grid-template-columns:repeat(2, minmax(0, 1fr));}}
@media(max-width:720px){.nx-grid{grid-template-columns:1fr;} .nx-input{width:100%; min-width:0;}}
.nx-card{
  border:1px solid rgba(255,255,255,.10);
  background:rgba(255,255,255,.03);
  border-radius:18px;
  padding:14px;
  box-shadow: 0 18px 44px rgba(0,0,0,.40);
}
.nx-row{display:flex; justify-content:space-between; gap:10px; align-items:flex-start;}
.nx-name{font-weight:950; font-size:15px; margin:0; line-height:1.25; word-break:break-word;}
.nx-meta{margin-top:8px; display:grid; gap:6px; color:#9aa8c9; font-size:12px}
.nx-meta b{color:#eaf0ff}
.nx-actions-row{margin-top:12px; display:flex; gap:8px; flex-wrap:wrap; align-items:center;}
.nx-btn{
  display:inline-flex; align-items:center; gap:8px;
  padding:9px 10px;
  border-radius:14px;
  border:1px solid rgba(255,255,255,.12);
  background:rgba(255,255,255,.03);
  color:#eaf0ff;
  cursor:pointer;
  font-weight:900;
  text-decoration:none;
  user-select:none;
  transition:.14s ease;
}
.nx-btn:hover{transform:translateY(-1px); background:rgba(255,255,255,.05);}
.nx-btn.danger{border-color: rgba(251,113,133,.35); background: rgba(251,113,133,.12);}
.nx-btn.primary{border-color: rgba(110,231,255,.35); background: linear-gradient(90deg, rgba(110,231,255,.14), rgba(167,139,250,.10));}
.nx-btn.ghost{opacity:.62}
.nx-btn.ghost:hover{opacity:1}
.nx-badge{
  display:inline-flex; align-items:center; gap:6px;
  padding:6px 8px; border-radius:999px;
  border:1px solid rgba(255,255,255,.10);
  background:rgba(0,0,0,.10);
  color:#9aa8c9; font-size:12px; font-weight:900;
}
.nx-badge.ok{border-color: rgba(52,211,153,.25); color:#bbf7d0}
.nx-badge.warn{border-color: rgba(251,191,36,.25); color:#fde68a}
.nx-toast{
  position:fixed; right:16px; top:86px;
  background:rgba(0,0,0,.55);
  border:1px solid rgba(255,255,255,.12);
  color:#eaf0ff;
  padding:10px 12px;
  border-radius:14px;
  box-shadow: 0 18px 40px rgba(0,0,0,.35);
  opacity:0; transform: translateY(-6px);
  transition:.18s ease;
  z-index:120;
  pointer-events:none;
}
.nx-toast.show{opacity:1; transform:none}
</style>

<main class="nx-docs">
  <div class="nx-head">
    <div class="nx-title">
      <h2><?= e($title) ?></h2>
      <div class="nx-sub">Visualize, apague e <b>partilhe sempre por public_id</b>.</div>
    </div>

    <div class="nx-actions">
      <a class="nx-btn primary" href="<?= e($baseUrl) ?>/customer/editor.php" title="Criar novo">
        <i class="fa-solid fa-plus"></i> Novo documento
      </a>
      <a class="nx-btn" href="<?= e($baseUrl) ?>/customer/documents.php" title="Atualizar lista">
        <i class="fa-solid fa-rotate"></i> Atualizar
      </a>
    </div>
  </div>

  <div class="nx-search">
    <input class="nx-input" id="q" placeholder="Pesquisar por título, ID ou public_id…" autocomplete="off" />
    <div class="nx-pill"><i class="fa-solid fa-folder-open"></i> <span id="count"><?= (int)count($documents) ?></span> docs</div>
    <?php if (!empty($hasPublicId)): ?>
      <div class="nx-pill"><i class="fa-solid fa-link"></i> Link público: <b>/view.php?id=PUBLIC_ID</b></div>
    <?php else: ?>
      <div class="nx-pill"><i class="fa-solid fa-triangle-exclamation"></i> Coluna public_id não existe</div>
    <?php endif; ?>
  </div>

  <?php if (empty($documents)): ?>
    <div class="nx-card" style="margin-top:14px;">
      <div style="color:#9aa8c9;">Nenhum documento encontrado.</div>
    </div>
  <?php else: ?>
    <div class="nx-grid" id="grid">
      <?php foreach ($documents as $d): ?>
        <?php
          $id = (int)($d['id'] ?? 0);
          $t  = (string)($d['title'] ?? $d['titulo'] ?? ('Documento #' . $id));
          $dt = (string)($d['updated_at'] ?? $d['created_at'] ?? $d['data'] ?? $d['created'] ?? '');
          $publicId = (string)($d['public_id'] ?? '');
          $status = (string)($d['status'] ?? '');
          $badgeClass = '';
          if ($status !== '') {
            $s = mb_strtolower($status);
            if (str_contains($s, 'pub') || str_contains($s, 'ativo')) $badgeClass = 'ok';
            if (str_contains($s, 'rascun') || str_contains($s, 'pend')) $badgeClass = 'warn';
          }
        ?>
        <article class="nx-card doc"
                 data-id="<?= $id ?>"
                 data-title="<?= e(mb_strtolower($t)) ?>"
                 data-public="<?= e(mb_strtolower($publicId)) ?>">
          <div class="nx-row">
            <div style="min-width:0">
              <p class="nx-name" title="<?= e($t) ?>"><?= e($t) ?></p>
              <div class="nx-meta">
                <div><b>ID:</b> <?= $id ?></div>
                <div><b>Atualizado:</b> <?= e(fmt_date($dt)) ?></div>
                <?php if (!empty($hasStatus)): ?>
                  <div><b>Status:</b> <span class="nx-badge <?= e($badgeClass ?: '') ?>"><?= e($status ?: '—') ?></span></div>
                <?php endif; ?>
                <?php if (!empty($hasPublicId)): ?>
                  <div><b>Public ID:</b> <?= $publicId ? e($publicId) : '<span style="opacity:.65;">(ainda não gerado)</span>' ?></div>
                <?php endif; ?>
              </div>
            </div>

            <div class="nx-badge" title="Atalhos">
              <i class="fa-solid fa-bolt"></i>
            </div>
          </div>

          <div class="nx-actions-row">
            <a class="nx-btn" href="<?= e($baseUrl) ?>/customer/document_view.php?id=<?= $id ?>">
              <i class="fa-solid fa-eye"></i> Ver
            </a>

            <a class="nx-btn ghost" href="<?= e($baseUrl) ?>/customer/editor.php?id=<?= $id ?>" title="Abrir no editor (se suportado)">
              <i class="fa-solid fa-pen-to-square"></i> Editar
            </a>

            <?php if (!empty($hasPublicId)): ?>
              <button class="nx-btn" type="button"
                      data-share-id="<?= $id ?>"
                      data-public-id="<?= e($publicId) ?>">
                <i class="fa-solid fa-share-nodes"></i> Partilhar
              </button>

              <a class="nx-btn <?= $publicId ? '' : 'ghost' ?>"
                 <?= $publicId ? 'target="_blank"' : 'aria-disabled="true"' ?>
                 style="<?= $publicId ? '' : 'pointer-events:none;' ?>"
                 href="<?= e($baseUrl) ?>/view.php?id=<?= e($publicId) ?>">
                <i class="fa-solid fa-up-right-from-square"></i> Público
              </a>
            <?php endif; ?>

            <button class="nx-btn danger" type="button" data-del="<?= $id ?>">
              <i class="fa-solid fa-trash"></i> Apagar
            </button>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<div id="shareModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:9999; padding:16px;">
  <div style="max-width:640px; margin:8vh auto; border:1px solid rgba(255,255,255,.12); background:rgba(15,20,40,.92); backdrop-filter: blur(10px); border-radius:18px; box-shadow:0 18px 44px rgba(0,0,0,.55); overflow:hidden;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; padding:14px 16px; border-bottom:1px solid rgba(255,255,255,.10);">
      <div style="font-weight:950;"><i class="fa-solid fa-share-nodes"></i> Partilhar link público</div>
      <button id="shareClose" class="nx-btn" type="button" style="padding:8px 10px;"><i class="fa-solid fa-xmark"></i></button>
    </div>

    <div style="padding:16px; display:grid; gap:10px;">
      <div style="color:#9aa8c9; font-size:13px;">Este link usa sempre <b>public_id</b>:</div>

      <input id="shareUrl" readonly
        style="width:100%; padding:11px 12px; border-radius:14px; border:1px solid rgba(255,255,255,.12); background:rgba(255,255,255,.03); color:#eaf0ff; outline:none;" />

      <div style="display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end;">
        <button id="shareCopy" class="nx-btn primary" type="button">
          <i class="fa-solid fa-copy"></i> Copiar
        </button>
        <a id="shareOpen" class="nx-btn" target="_blank" rel="noopener">
          <i class="fa-solid fa-up-right-from-square"></i> Abrir
        </a>
      </div>
    </div>
  </div>
</div>

<div class="nx-toast" id="toast"></div>

<script>
(function(){
  const baseUrl = <?= json_encode($baseUrl) ?>;
  const apiDelete = baseUrl + "/api/excluir_documento.php";
  const apiEnsure = baseUrl + "/api/ensure_public_id.php";

  const toast = (msg) => {
    const el = document.getElementById("toast");
    el.textContent = msg;
    el.classList.add("show");
    clearTimeout(window.__t);
    window.__t = setTimeout(()=>el.classList.remove("show"), 2000);
  };

  // Filter
  const q = document.getElementById("q");
  const cards = Array.from(document.querySelectorAll(".doc"));
  const count = document.getElementById("count");

  function applyFilter(){
    const v = (q.value || "").trim().toLowerCase();
    let shown = 0;
    cards.forEach(c=>{
      const id = (c.getAttribute("data-id") || "").toLowerCase();
      const t  = c.getAttribute("data-title") || "";
      const p  = c.getAttribute("data-public") || "";
      const ok = !v || id.includes(v) || t.includes(v) || p.includes(v);
      c.style.display = ok ? "" : "none";
      if (ok) shown++;
    });
    if (count) count.textContent = String(shown);
  }
  if (q) q.addEventListener("input", applyFilter);

  // Delete
  document.querySelectorAll("[data-del]").forEach(btn => {
    btn.addEventListener("click", async () => {
      const id = btn.getAttribute("data-del");
      if (!confirm("Excluir este documento?")) return;

      try {
        const res = await fetch(apiDelete + "?id=" + encodeURIComponent(id), { method: "POST" });
        const txt = await res.text();
        let data = null; try { data = JSON.parse(txt); } catch(e) {}

        if (!res.ok || (data && data.success === false)) {
          console.error("delete", res.status, txt);
          alert("Erro ao excluir.");
          return;
        }
        toast("Excluído ✅");
        setTimeout(()=>location.reload(), 450);
      } catch (e) {
        console.error(e);
        alert("Falha de rede ao excluir.");
      }
    });
  });

  // Share (always public_id; generate if missing)
  document.querySelectorAll("[data-share-id]").forEach(btn => {
    btn.addEventListener("click", async () => {
      const docId = btn.getAttribute("data-share-id");
      let publicId = btn.getAttribute("data-public-id") || "";

      try {
        if (!publicId) {
          const res = await fetch(apiEnsure, {
            method: "POST",
            headers: {"Content-Type":"application/json"},
            body: JSON.stringify({ id: docId })
          });
          const txt = await res.text();
          let data=null; try{data=JSON.parse(txt)}catch(e){}
          if (!res.ok || !data || data.success === false || !data.public_id) {
            console.error("ensure_public_id", res.status, txt);
            alert("Não foi possível gerar link público.");
            return;
          }
          publicId = data.public_id;
          btn.setAttribute("data-public-id", publicId);

          // Atualiza UI do card
          const card = btn.closest(".doc");
          if (card) {
            card.setAttribute("data-public", String(publicId).toLowerCase());
            const publicLink = card.querySelector('a[href*="/view.php?id="]');
            if (publicLink) {
              publicLink.classList.remove("ghost");
              publicLink.style.pointerEvents = "auto";
              publicLink.setAttribute("target","_blank");
              publicLink.href = (baseUrl || "") + "/view.php?id=" + publicId;
            }
          }
        }

        const url = window.location.origin + (baseUrl || "") + "/view.php?id=" + publicId;

        await navigator.clipboard.writeText(url);
        toast("Link copiado ✅");
      } catch (e) {
        console.error(e);
        const url = window.location.origin + (baseUrl || "") + "/view.php?id=" + publicId;
        //prompt("Copia o link:", url);
        openShareModal(url);
      }
    });
  });

  const shareModal = document.getElementById("shareModal");
  const shareUrlEl = document.getElementById("shareUrl");
  const shareClose = document.getElementById("shareClose");
  const shareCopy  = document.getElementById("shareCopy");
  const shareOpen  = document.getElementById("shareOpen");

  function openShareModal(url){
    shareUrlEl.value = url;
    shareOpen.href = url;
    shareModal.style.display = "block";
    // seleciona para facilitar copiar
    shareUrlEl.focus();
    shareUrlEl.select();
  }

  function closeShareModal(){
    shareModal.style.display = "none";
  }

  async function copyShareUrl(){
    const url = shareUrlEl.value || "";
    if (!url) return;

    // tenta Clipboard API
    try{
      await navigator.clipboard.writeText(url);
      toast("Link copiado ✅");
      return;
    }catch(e){
      // fallback execCommand
      try{
        shareUrlEl.focus();
        shareUrlEl.select();
        const ok = document.execCommand("copy");
        if (ok) toast("Link copiado ✅");
        else toast("Não foi possível copiar");
      }catch(_){
        toast("Não foi possível copiar");
      }
    }
  }

  shareClose.addEventListener("click", closeShareModal);
  shareModal.addEventListener("click", (e)=>{ if (e.target === shareModal) closeShareModal(); });
  shareCopy.addEventListener("click", copyShareUrl);

})();
</script>

<?php @include dirname(__DIR__, 3) . '/includes/footer.php'; ?>
