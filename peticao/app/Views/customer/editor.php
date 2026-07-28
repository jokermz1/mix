<?php
declare(strict_types=1);

$pdo = require dirname(__DIR__, 2) . '/init.php';

require_once dirname(__DIR__, 2) . '/Middlewares/Auth.php';
require_once dirname(__DIR__, 2) . '/Middlewares/Tenant.php';

// ✅ customer logado
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

require_role(['customer', 'admin']); // se quiser só customer, deixa só ['customer']

// Descobrir user/tenant com tolerância a chaves diferentes de sessão
$userId   = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? $_SESSION['usuario_id'] ?? 0);
$tenantId = (int)($_SESSION['tenant_id'] ?? 0);
$userName = (string)($_SESSION['display_name'] ?? $_SESSION['name'] ?? $_SESSION['usuario_nome'] ?? 'Usuário');

if ($userId <= 0) {
  http_response_code(401);
  echo 'Não autenticado';
  exit;
}

function esc(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Base URL (respeita APP_URL path, ex: /peticaosaas)
$baseUrl = function_exists('app_base') ? app_base() : '';


// Buscar docs do usuário (tolerante a nomes de tabela/coluna)
$docs = [];
try {
  // Helpers (DB) — prefixo nx_ para evitar colisões
  if (!function_exists('nx_tableExists')) {
    function nx_tableExists(PDO $pdo, string $table): bool {
      try {
        $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
        return (bool)($st && $st->fetchColumn());
      } catch (Throwable $e) { return false; }
    }
  }

  if (!function_exists('nx_hasColumn')) {
    function nx_hasColumn(PDO $pdo, string $table, string $col): bool {
      try {
        $st = $pdo->prepare("
          SELECT 1
          FROM INFORMATION_SCHEMA.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = :t
            AND COLUMN_NAME = :c
          LIMIT 1
        ");
        $st->execute([':t'=>$table, ':c'=>$col]);
        return (bool)$st->fetchColumn();
      } catch (Throwable $e) { return false; }
    }
  }

  if (!function_exists('nx_detectDocTable')) {
    function nx_detectDocTable(PDO $pdo): ?string {
      if (nx_tableExists($pdo, 'documents'))  return 'documents';
      if (nx_tableExists($pdo, 'documentos')) return 'documentos';
      return null;
    }
  }

  if (!function_exists('nx_detectLinkCol')) {
    function nx_detectLinkCol(PDO $pdo, string $table): ?string {
      foreach (['owner_user_id','user_id','usuario_id','owner_id','created_by','author_id'] as $c) {
        if (nx_hasColumn($pdo, $table, $c)) return $c;
      }
      return null;
    }
  }

  if (!function_exists('nx_detectTitleCol')) {
    function nx_detectTitleCol(PDO $pdo, string $table): ?string {
      foreach (['title','titulo','name'] as $c) {
        if (nx_hasColumn($pdo, $table, $c)) return $c;
      }
      return null;
    }
  }

  $table = nx_detectDocTable($pdo);
  if ($table) {
    $linkCol  = nx_detectLinkCol($pdo, $table);
    $titleCol = nx_detectTitleCol($pdo, $table);

    if ($linkCol && $userId > 0) {
      $where  = ["`$linkCol` = :uid"];
      $params = [':uid' => $userId];

      // tenant opcional
      if ($tenantId > 0 && nx_hasColumn($pdo, $table, 'tenant_id')) {
        $where[] = "`tenant_id` = :tid";
        $params[':tid'] = $tenantId;
      }

      $select = ["`id`"];
      $select[] = $titleCol ? "`$titleCol` AS `title`" : "'' AS `title`";
      if (nx_hasColumn($pdo, $table, 'public_id'))  $select[] = "`public_id`";
      if (nx_hasColumn($pdo, $table, 'updated_at')) $select[] = "`updated_at`";
      if (nx_hasColumn($pdo, $table, 'created_at')) $select[] = "`created_at`";

      $order = nx_hasColumn($pdo, $table, 'updated_at') ? "`updated_at` DESC" : "`id` DESC";

      $sql = "SELECT " . implode(", ", $select) . "
              FROM `$table`
              WHERE " . implode(" AND ", $where) . "
              ORDER BY $order
              LIMIT 300";

      $st = $pdo->prepare($sql);
      $st->execute($params);
      $docs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
  }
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

    /* Placeholder para contenteditable (não entra no HTML salvo) */
    [contenteditable][data-placeholder]:empty::before{
      content: attr(data-placeholder);
      color: rgba(234,240,255,.45);
      pointer-events:none;
      display:block;
      white-space:pre-wrap;
    }
    [contenteditable][data-placeholder]:focus::before{
      content:"";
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
    /* ===== Toolbar de ações sempre na frente e clicável ===== */
    .block{ position: relative; }

    /* barra dos botões */
    .block .actions{
      position: absolute;
      top: 10px;
      right: 10px;
      display: flex;
      gap: 8px;

      
      pointer-events: auto;

      background: rgba(15,18,25,.88);
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);

      border: 1px solid rgba(255,255,255,.14);
      border-radius: 999px;
      padding: 6px;
      box-shadow: 0 10px 28px rgba(0,0,0,.40);
    }

    /* conteúdo fica “atrás” */
    .block > :not(.actions){
      position: relative;
      z-index: 1;
    }

    .block .actions .icon-btn{
      width: 40px;
      height: 40px;
      display: inline-flex;
      align-items: center;
      justify-content: center;

      border-radius: 999px;
      border: 1px solid rgba(255,255,255,.18);
      background: rgba(255,255,255,.08);
      cursor: pointer;

      user-select: none;
      -webkit-user-select: none;
      -webkit-user-drag: none;

      transition: transform .08s ease, background .12s ease, border-color .12s ease;
    }

    .block .actions .icon-btn i{
      font-size: 16px;
      pointer-events: none;
    }

    .block .actions .icon-btn:hover{
      background: rgba(255,255,255,.14);
      border-color: rgba(255,255,255,.28);
      transform: translateY(-1px);
    }

    .block .actions .icon-btn:active{
      transform: translateY(0px) scale(0.98);
    }

    .block{ padding-top: 52px; }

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

    /* === Título/descrição de cada elemento (imagem/vídeo/áudio) === */
    .nx-el-title{
      position: relative;
      font-family: Inter,system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Noto Sans,Arial;
      font-weight: 650;
      font-size: 13px;
      letter-spacing: .15px;
      line-height: 1.35;
      margin: 0 0 12px;
      padding: 18px 12px 10px;
      border-radius: 16px;
      border: 1px solid rgba(255,255,255,.12);
      background: linear-gradient(180deg, rgba(255,255,255,.035), rgba(255,255,255,.015));
      box-shadow: inset 0 1px 0 rgba(255,255,255,.08);
      outline: none;
      transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
    }
    .nx-el-title::after{
      content: "TÍTULO";
      position: absolute;
      top: 6px;
      left: 12px;
      font-size: 10px;
      letter-spacing: .14em;
      text-transform: uppercase;
      color: rgba(110,231,255,.70);
      font-weight: 850;
      pointer-events: none;
    }
    .nx-el-title[data-kind]::after{
      content: "TÍTULO • " attr(data-kind);
    }
    .nx-el-title:focus{
      border-color: rgba(110,231,255,.35);
      box-shadow: 0 0 0 3px rgba(110,231,255,.12), inset 0 1px 0 rgba(255,255,255,.10);
      background: linear-gradient(180deg, rgba(110,231,255,.06), rgba(255,255,255,.015));
    }
    .nx-el-title:empty::before{
      color: rgba(234,240,255,.34);
      font-weight: 600;
    }

/* === Bloco selecionado (para saber qual está ativo) === */
.block.is-selected{
  outline: 2px solid rgba(110,231,255,.55);
  background: rgba(110,231,255,.06);
}
.block.is-selected .actions{
  border-color: rgba(110,231,255,.35);
  box-shadow: 0 10px 28px rgba(110,231,255,.14);
}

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
    /* Botões de estilo/alinhamento do título */
.title-style-btn,
.title-align-btn{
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
.title-style-btn.active,
.title-align-btn.active{border-color: rgba(110,231,255,.35); background: rgba(110,231,255,.10)}
.title-align-btn{display:inline-flex; align-items:center; justify-content:center;}
.title-align-btn i{font-size:14px; pointer-events:none;}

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

    /* === Floating bar: sempre visível acima do conteúdo do editor === */
    .nexus-floating-bar{
      position: fixed;
      left: 50%;
      bottom: 16px;
      transform: translateX(-50%);
      z-index: 3000;              /* acima do conteúdo do editor */
      pointer-events: auto;

      display: flex;
      gap: 10px;
      flex-wrap: wrap;

      background: rgba(15,18,25,.90);
      border: 1px solid rgba(255,255,255,.14);
      border-radius: 16px;
      padding: 10px 12px;
      box-shadow: 0 12px 30px rgba(0,0,0,.45);
      backdrop-filter: blur(10px);
      -webkit-backdrop-filter: blur(10px);
    }

    /* Reserve espaço no editor pra barra não "ficar em cima" do texto */
    #editor,
    #conteudo,
    .nexus-editor,
    .nexus-editor-area,
    .editor-area{
      padding-bottom: 110px !important; /* ajusta conforme altura real da barra */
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
      max-height: min(82vh, 680px);
      display:flex;
      flex-direction:column;
    }
    .nexus-modal-header{
      display:flex; align-items:center; justify-content:space-between;
      padding:14px 16px;
      flex:0 0 auto;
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
    .doc-list{padding:14px; display:grid; gap:10px; max-height:min(70vh,520px); overflow:auto; flex:1 1 auto}
    /* barra */
    .doc-list::-webkit-scrollbar{width:10px}
    .doc-list::-webkit-scrollbar-thumb{background:rgba(255,255,255,.18); border-radius:10px}
    .doc-list::-webkit-scrollbar-track{background:rgba(255,255,255,.05)}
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

    /* Alinhamento do bloco */
    .block.align-left { text-align: left; }
    .block.align-center { text-align: center; }
    .block.align-right { text-align: right; }

    /* Para mídias (img, video, audio) dentro do bloco */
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
    .icon-btn.is-active{background:rgba(122,162,255,.22); border-color:rgba(122,162,255,.55);}
    
    @media (max-width: 1080px){
      body{overflow:auto}
      .nexus-editor-container{grid-template-columns:1fr; height:auto}
      .nexus-floating-bar{left:14px; right:14px; transform:none; justify-content:space-between}
    }

    /* === Ações dos blocos: acima do conteúdo, mas abaixo do modal === */
    .block .actions{
      z-index: 1200 !important;   /* era 9999 -> isso fazia ficar acima do modal */
    }

    /* === Modal acima de tudo === */
    .nexus-modal,
    .nexus-modal-overlay{
      position: fixed;
      inset: 0;
      z-index: 6000 !important;
    }

    /* Conteúdo do modal acima do overlay */
    .nexus-modal-content{
      position: relative;
      z-index: 6001 !important;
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
      <button class="nexus-btn" id="btn-dashboard" type="button"><i class="fa-solid fa-gauge"></i> Dashboard</button>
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
            <button class="title-style-btn active" data-style="normal">Normal</button>
            <button class="title-style-btn" data-style="bold">Negrito</button>
            <button class="title-style-btn" data-style="italic">Itálico</button>
          </div>
        </div>
        <div class="property-item">
          <label class="property-label">Alinhamento do Título</label>
          <div class="style-buttons">
            <button class="title-align-btn active" data-align="left" title="Esquerda"><i class="fa-solid fa-align-left"></i></button>
            <button class="title-align-btn" data-align="center" title="Centro"><i class="fa-solid fa-align-center"></i></button>
            <button class="title-align-btn" data-align="right" title="Direita"><i class="fa-solid fa-align-right"></i></button>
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
    <button class="nexus-btn small" id="btn-add-audio"><i class="fas fa-music"></i><span>Áudio</span></button>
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


// ====== Seleção visual do bloco (destacar ao clicar) ======
let selectedBlock = null;

function clearSelectedBlock(){
  if (selectedBlock && selectedBlock.isConnected) {
    selectedBlock.classList.remove("is-selected");
  }
  selectedBlock = null;
}

function selectBlock(block){
  if (!block || !block.classList || !block.classList.contains("block")) return;
  if (selectedBlock && selectedBlock !== block) selectedBlock.classList.remove("is-selected");
  selectedBlock = block;
  selectedBlock.classList.add("is-selected");
}

// Clique em qualquer lugar do bloco => marca como selecionado
conteudoEl.addEventListener("click", (e)=>{
  if (e.target && e.target.closest && e.target.closest(".actions")) return; // não muda seleção ao clicar nos botões
  const block = e.target && e.target.closest ? e.target.closest(".block") : null;
  if (block) selectBlock(block);
  else clearSelectedBlock(); // clicou no fundo
});

  // Auto-carregar quando vier de /customer/documents.php?id=...
  try{
    const url = new URL(window.location.href);
    const qid = url.searchParams.get('id') || url.searchParams.get('doc_id');
    if (qid) {
      // pequena espera para garantir que o editor já montou
      setTimeout(() => loadDoc(qid), 50);
    }
  }catch(e){}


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

  // Delegação de eventos para os botões de ação dos blocos
  function setupDelegatedActions() {
    conteudoEl.addEventListener('click', (e) => {
      const btn = e.target.closest('button[data-act]');
      if (!btn) return;

      const act = btn.dataset.act;
      const block = btn.closest('.block');
      if (!block) return;

      e.preventDefault();
      e.stopPropagation();

      if (act === 'del') {
        if (selectedBlock === block) clearSelectedBlock();
        block.remove();
        ensureEmptyState();
      } else if (act === 'up') {
        const prev = block.previousElementSibling;
        if (prev) block.parentNode.insertBefore(block, prev);
      } else if (act === 'down') {
        const next = block.nextElementSibling;
        if (next) block.parentNode.insertBefore(next, block);
      } else if (act === 'align-left') {
        block.classList.remove('align-center', 'align-right');
        block.classList.add('align-left');
      } else if (act === 'align-center') {
        block.classList.remove('align-left', 'align-right');
        block.classList.add('align-center');
      } else if (act === 'align-right') {
        block.classList.remove('align-left', 'align-center');
        block.classList.add('align-right');
      }
    });
  }

  function escapeHTML(s){
    return (s||"").replace(/[&<>"']/g, c => ({
      "&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"
    }[c]));
  }

  function elementTitleHTML(placeholder, kind){
    const ph = (placeholder || 'Título do elemento (opcional)');
    const k  = (kind ? ` data-kind="${escapeHTML(kind)}"` : '');
    return `<div class="nx-el-title" contenteditable="true" data-placeholder="${escapeHTML(ph)}"${k}></div>`;
  }

  function ensureElementTitleForBlock(block){
    if (!block || !block.querySelector) return;

    const hasImg   = !!block.querySelector('img');
    const hasVideo = !!block.querySelector('video');
    const hasAudio = !!block.querySelector('audio');
    if (!hasImg && !hasVideo && !hasAudio) return;

    let ph = 'Título do elemento (opcional)';
    let kind = '';
    if (hasImg) { ph = 'Título da imagem (opcional)'; kind = 'Imagem'; }
    else if (hasVideo) { ph = 'Título do vídeo (opcional)'; kind = 'Vídeo'; }
    else if (hasAudio) { ph = 'Título do áudio (opcional)'; kind = 'Áudio'; }

    const existing = block.querySelector('.nx-el-title');
    if (existing){
      // upgrade suave (para docs antigos)
      if (!existing.getAttribute('data-placeholder')) existing.setAttribute('data-placeholder', ph);
      if (!existing.getAttribute('data-kind')) existing.setAttribute('data-kind', kind);
      return;
    }

    const title = document.createElement('div');
    title.className = 'nx-el-title';
    title.setAttribute('contenteditable','true');
    title.setAttribute('data-placeholder', ph);
    if (kind) title.setAttribute('data-kind', kind);

    const actions = block.querySelector('.actions');
    if (actions && actions.parentNode === block) actions.insertAdjacentElement('afterend', title);
    else block.insertAdjacentElement('afterbegin', title);
  }


  // Drag & drop reorder
  function enableDnD(block){
    block.setAttribute("draggable","true");
    block.addEventListener("dragstart", (e)=> {
      // não começar drag quando o utilizador está a editar texto/título
      if (e.target && e.target.closest && e.target.closest('[contenteditable="true"], input, textarea, select')) {
        e.preventDefault();
        return;
      }
      selectBlock(block);
      block.classList.add("dragging");
    });
    block.addEventListener("dragend", ()=> block.classList.remove("dragging"));

    // enquanto estiver a editar dentro do bloco, desliga o draggable
    block.addEventListener('focusin', (e)=>{
      if (e.target && e.target.closest && e.target.closest('[contenteditable="true"], input, textarea, select')) {
        block.setAttribute('draggable','false');
      }
    });
    block.addEventListener('focusout', ()=>{
      // devolve draggable depois que sair de qualquer campo editável
      setTimeout(()=>{
        if (!block.contains(document.activeElement)) block.setAttribute('draggable','true');
      }, 0);
    });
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

  // ====== ACTION BUTTONS (funciona no criar e no editar) ======
  function bindBlockActions(block){
    // evita bind duplicado
    if (block.dataset.boundActions === "1") return;
    block.dataset.boundActions = "1";

    block.addEventListener("click",(e)=>{
      const b = e.target.closest("button[data-act]");
      if (!b) return;

      const act = b.getAttribute("data-act");

      if (act === "del") {
        block.remove();
        ensureEmptyState();
        return;
      }

      if (act === "up") {
        const prev = block.previousElementSibling;
        if (prev) conteudoEl.insertBefore(block, prev);
        return;
      }

      if (act === "down") {
        const next = block.nextElementSibling;
        if (next) conteudoEl.insertBefore(next, block);
        return;
      }
    });
  }



  // Block builder
  function makeBlock(innerHTML){
    const block = document.createElement("div");
    block.className = "block";
    block.innerHTML = `
      <div class="actions">
        <button class="icon-btn" data-act="align-left" title="Alinhar à esquerda"><i class="fa-solid fa-align-left"></i></button>
        <button class="icon-btn" data-act="align-center" title="Centrar"><i class="fa-solid fa-align-center"></i></button>
        <button class="icon-btn" data-act="align-right" title="Alinhar à direita"><i class="fa-solid fa-align-right"></i></button>
        <button class="icon-btn" data-act="up" title="Subir"><i class="fa-solid fa-arrow-up"></i></button>
        <button class="icon-btn" data-act="down" title="Descer"><i class="fa-solid fa-arrow-down"></i></button>
        <button class="icon-btn" data-act="del" title="Remover"><i class="fa-solid fa-trash"></i></button>
      </div>
      ${innerHTML}
    `;
    block.querySelector('.actions')?.setAttribute('contenteditable', 'false');
    enableDnD(block);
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
      <div class="ce-text" contenteditable="true" data-placeholder="Texto: escreva aqui…" style="outline:none; min-height:40px; line-height:1.55;"></div>
    `);
    conteudoEl.appendChild(block);
    selectBlock(block);
    ensureEmptyState();
  }

  async function addImage(){
    const url = await pickAndUpload("image/*");
    if (!url) return __toast("Upload de imagem falhou");
    const block = makeBlock(`
      ${elementTitleHTML('Título da imagem (opcional)', 'Imagem')}
      <div>
        <img src="${escapeHTML(url)}" style="max-width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);" />
      </div>
    `);
    conteudoEl.appendChild(block);
    selectBlock(block);
    ensureEmptyState();
  }

  async function addVideo(){
    const url = await pickAndUpload("video/*");
    if (!url) return __toast("Upload de vídeo falhou");
    const block = makeBlock(`
      ${elementTitleHTML('Título do vídeo (opcional)', 'Vídeo')}
      <video controls style="width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);">
        <source src="${escapeHTML(url)}">
      </video>
    `);
    conteudoEl.appendChild(block);
    selectBlock(block);
    ensureEmptyState();
  }

  async function addAudio(){
    const url = await pickAndUpload("audio/*");
    if (!url) return __toast("Upload de áudio falhou");
    const block = makeBlock(`
      ${elementTitleHTML('Título do áudio (opcional)', 'Áudio')}
      <audio controls style="width:100%;">
        <source src="${escapeHTML(url)}">
      </audio>
    `);
    conteudoEl.appendChild(block);
    selectBlock(block);
    ensureEmptyState();
  }

  function addDivider(){
    const block = makeBlock(`
      <hr style="border:none; border-top:1px solid rgba(255,255,255,.18); margin:8px 0;">
    `);
    conteudoEl.appendChild(block);
    selectBlock(block);
    ensureEmptyState();
  }

  function clearAll(){
    if (!confirm("Limpar o conteúdo do documento?")) return;
    conteudoEl.querySelectorAll(".block").forEach(b=>b.remove());
    clearSelectedBlock();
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
    clearSelectedBlock();
    if (!html || !html.trim()){
      conteudoEl.appendChild(emptyState);
      ensureEmptyState();
      return;
    }
    // injeta html como blocos
    const wrap = document.createElement("div");
    wrap.innerHTML = html;
    wrap.querySelectorAll(".block").forEach(b=>{
      enableDnD(b);
      b.querySelector('.actions')?.setAttribute('contenteditable', 'false');
      ensureElementTitleForBlock(b); // compatibilidade com docs antigos
      //bindBlockActions(b); // ✅ FIX: agora funciona no editar também
      conteudoEl.appendChild(b);
    });
    ensureEmptyState();
  }

  function getConfigs(){
    return JSON.stringify({
      titleColor: $("cor-titulo").value,
      titleSize: Number($("tamanho-titulo").value || 34),
      titleStyle: document.querySelector(".title-style-btn.active")?.dataset?.style || "normal",
      titleAlign: document.querySelector(".title-align-btn.active")?.dataset?.align || "left",
    });
  }

  function applyConfigs(cfg){
    try{
      const c = JSON.parse(cfg||"{}");
      if (c.titleColor) $("cor-titulo").value = c.titleColor;
      if (c.titleSize)  $("tamanho-titulo").value = c.titleSize;
      if (c.titleStyle){
        document.querySelectorAll(".title-style-btn").forEach(b=>{
          b.classList.toggle("active", b.dataset.style === c.titleStyle);
        });
      }
      if (c.titleAlign){
        document.querySelectorAll(".title-align-btn").forEach(b=>{
          b.classList.toggle("active", b.dataset.align === c.titleAlign);
        });
      }
      syncTitleStyle();
    }catch(e){}
  }

  function syncTitleStyle(){
    const color = $("cor-titulo").value;
    const size  = Number($("tamanho-titulo").value || 34);
    const style = document.querySelector(".title-style-btn.active")?.dataset?.style || "normal";
    const align = document.querySelector(".title-align-btn.active")?.dataset?.align || "left";
    tituloEl.style.color = color;
    tituloEl.style.fontSize = size + "px";
    tituloEl.style.fontWeight = (style === "bold") ? "900" : "800";
    tituloEl.style.fontStyle = (style === "italic") ? "italic" : "normal";
    tituloEl.style.textAlign = align;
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
      const idx = docs.findIndex(d => String(d.id) === String(id));
      if (idx >= 0) docs.splice(idx, 1);
      if (String(currentDocId) === String(id)) { currentDocId = null; currentPublicId = null; }
      renderDocs(docs);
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

  function initDelegatedActions(editor) {
    // Garantir que a toolbar não vire parte do conteúdo editável
    editor.querySelectorAll('.actions').forEach(a => a.setAttribute('contenteditable', 'false'));

    editor.addEventListener('click', (e) => {
      const btn = e.target.closest('button.icon-btn');
      if (!btn) return;

      const act = btn.dataset.act;              // up | down | del
      const block = btn.closest('.block');
      if (!block) return;

      e.preventDefault();
      e.stopPropagation();

      if (act === 'del') {
        block.remove();
        return;
      }

      if (act === 'up') {
        const prev = block.previousElementSibling;
        if (prev) block.parentNode.insertBefore(block, prev);
        return;
      }

      if (act === 'down') {
        const next = block.nextElementSibling;
        if (next) block.parentNode.insertBefore(next, block);
        return;
      }
    });
  }

  // Sempre que carregar conteúdo do banco:
  function hydrateLoadedBlocks(editor) {
    editor.innerHTML = doc.content || '';
    editor.querySelectorAll('.block').forEach(wireBlock); // re-liga os listeners
    editor.querySelectorAll('.actions').forEach(a => a.setAttribute('contenteditable', 'false'));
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
  document.querySelectorAll(".title-style-btn").forEach(b=>{
    b.addEventListener("click", ()=>{
      document.querySelectorAll(".title-style-btn").forEach(x=>x.classList.remove("active"));
      b.classList.add("active");
      syncTitleStyle();
    });
  });

  document.querySelectorAll(".title-align-btn").forEach(b=>{
    b.addEventListener("click", ()=>{
      document.querySelectorAll(".title-align-btn").forEach(x=>x.classList.remove("active"));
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

  document.getElementById('btn-dashboard')?.addEventListener('click', () => {
    window.location.href = "<?= $baseUrl ?>/customer/index.php";
  });

  // Floating bar
  $("btn-add-text").addEventListener("click", addText);
  $("btn-add-audio").addEventListener("click", addAudio);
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

  // Placeholder (delegação): some ao focar e volta ao sair se estiver vazio
  conteudoEl.addEventListener("focusin", (e)=>{
    const el = e.target && e.target.closest ? e.target.closest('[contenteditable][data-placeholder]') : null;
    if (!el) return;

    // Se algum conteúdo antigo tiver gravado o placeholder no HTML, limpa ao focar.
    const ph = (el.getAttribute('data-placeholder') || '').trim();
    if (ph && el.textContent.trim() === ph) el.innerHTML = '';

    // Garante "empty" real (pra :empty funcionar no CSS)
    if (el.textContent.trim() === '') el.innerHTML = '';
  });
  conteudoEl.addEventListener("input", (e)=>{
    const el = e.target && e.target.closest ? e.target.closest('[contenteditable][data-placeholder]') : null;
    if (!el) return;
    if (el.textContent.trim() === '') el.innerHTML = '';
  });
  conteudoEl.addEventListener("focusout", (e)=>{
    const el = e.target && e.target.closest ? e.target.closest('[contenteditable][data-placeholder]') : null;
    if (!el) return;
    if (el.textContent.trim() === '') el.innerHTML = '';
  });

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
          const b = makeBlock(`
            ${elementTitleHTML('Título da imagem (opcional)', 'Imagem')}
            <img src="${escapeHTML(url)}" style="max-width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);" />
          `);
          conteudoEl.appendChild(b);
        }
      } else if (f.type.startsWith("video/")) {
        const url = await uploadFileDirect(f);
        if (url) {
          const b = makeBlock(`
            ${elementTitleHTML('Título do vídeo (opcional)', 'Vídeo')}
            <video controls style="width:100%; border-radius:14px; border:1px solid rgba(255,255,255,.10);"><source src="${escapeHTML(url)}"></video>
          `);
          conteudoEl.appendChild(b);
        }
      } else if (f.type.startsWith("audio/")) {
        const url = await uploadFileDirect(f);
        if (url) {
          const b = makeBlock(`
            ${elementTitleHTML('Título do áudio (opcional)', 'Áudio')}
            <audio controls style="width:100%"><source src="${escapeHTML(url)}"></audio>
          `);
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

  // impede que clique na toolbar vire drag / selecao (funciona com conteudoEl OU editor)
  (() => {
    const root =
      (typeof conteudoEl !== 'undefined' && conteudoEl) ? conteudoEl :
      (typeof editor !== 'undefined' && editor) ? editor :
      document.getElementById('editor') || document.getElementById('conteudo');

    if (!root) return;

    root.addEventListener('pointerdown', (e) => {
      if (e.target.closest('.actions')) {
        e.stopPropagation();
        e.preventDefault();
      }
    }, true);

    root.addEventListener('dragstart', (e) => {
      if (e.target.closest('.actions')) e.preventDefault();
    }, true);
  })();

  ensureEmptyState();
  setupDelegatedActions();
})();
</script>

</body>
</html>