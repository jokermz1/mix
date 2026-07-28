<?php
declare(strict_types=1);

/**
 * Customer layout header (painel)
 *
 * Variáveis esperadas (todas opcionais):
 * - $title (string)
 * - $baseUrl (string)   ex: '' ou '/peticaosaas'
 * - $activeNav (string) valores: 'dashboard'|'documents'|'create'|'settings'
 * - $pageActions (string) HTML para botões no topo (ex: '<a class="btn"...>...</a>')
 */

if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

$title      = (string)($title ?? 'Painel');
if (!isset($baseUrl) || $baseUrl === '') {
  $baseUrl = function_exists('app_base') ? app_base() : '';
}
$baseUrl    = rtrim((string)$baseUrl, '/');
$activeNav  = (string)($activeNav ?? 'dashboard');
$pageActions = (string)($pageActions ?? '');

$userName  = (string)($_SESSION['display_name'] ?? $_SESSION['name'] ?? 'Usuário');
$userEmail = (string)($_SESSION['email'] ?? '');
$userRole  = (string)($_SESSION['role'] ?? 'customer');

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$nav = [
  'dashboard' => ['label' => 'Dashboard',        'href' => $baseUrl . '/customer/index.php',     'icon' => '🏠'],
  'documents' => ['label' => 'Meus Documentos',   'href' => $baseUrl . '/customer/documents.php','icon' => '📄'],
  'create'    => ['label' => 'Criar Documento',   'href' => $baseUrl . '/customer/editor.php',   'icon' => '➕'],
  'settings'  => ['label' => 'Definições',        'href' => $baseUrl . '/customer/settings.php', 'icon' => '⚙️'],
];
$logoutHref = $baseUrl . '/logout.php';
?><!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?></title>
  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />

  <!-- Painel CSS (self-contained) -->
  <style>
    :root{
      --bg:#0b1220;
      --panel:#0f1a2e;
      --panel2:#0b162a;
      --text:#e9f0ff;
      --muted:#98a8c7;
      --border:rgba(255,255,255,.08);
      --shadow:0 16px 40px rgba(0,0,0,.35);
      --accent:#6ee7ff;
      --accent2:#a78bfa;
      --ok:#34d399;
      --warn:#fbbf24;
      --danger:#fb7185;
      --radius:18px;
    }
    *{box-sizing:border-box}
    html,body{height:100%}
    body{
      margin:0;
      background:radial-gradient(1200px 700px at 10% 10%, rgba(110,231,255,.12), transparent 55%),
                 radial-gradient(900px 600px at 90% 20%, rgba(167,139,250,.12), transparent 55%),
                 radial-gradient(900px 700px at 60% 90%, rgba(52,211,153,.10), transparent 55%),
                 var(--bg);
      color:var(--text);
      font-family:ui-sans-serif,system-ui,-apple-system,Segoe UI,Roboto,Ubuntu,Cantarell,Noto Sans,Arial;
      line-height:1.35;
    }
    a{color:inherit}
    .app{
      min-height:100%;
      display:grid;
      grid-template-columns: 280px 1fr;
    }
    /* Sidebar */
    .sidebar{
      position:sticky; top:0;
      height:100vh;
      padding:18px;
      border-right:1px solid var(--border);
      background:linear-gradient(180deg, rgba(255,255,255,.04), transparent 30%),
                 rgba(15,26,46,.50);
      backdrop-filter: blur(10px);
    }
    .brand{
      display:flex; align-items:center; gap:10px;
      padding:14px 14px;
      border:1px solid var(--border);
      border-radius: var(--radius);
      background:linear-gradient(180deg, rgba(255,255,255,.06), rgba(255,255,255,.02));
      box-shadow: var(--shadow);
    }
    .logo{
      width:42px; height:42px; border-radius:14px;
      background: radial-gradient(circle at 30% 30%, var(--accent), rgba(110,231,255,.25) 45%, transparent 70%),
                  radial-gradient(circle at 70% 70%, var(--accent2), rgba(167,139,250,.22) 50%, transparent 72%),
                  rgba(255,255,255,.04);
      border:1px solid var(--border);
    }
    .brand h1{font-size:14px; margin:0; letter-spacing:.4px}
    .brand .sub{font-size:12px; color:var(--muted)}
    .user{
      margin-top:14px;
      padding:12px 14px;
      border:1px solid var(--border);
      border-radius: var(--radius);
      background:rgba(255,255,255,.03);
    }
    .user .name{font-weight:650}
    .user .meta{color:var(--muted); font-size:12px; margin-top:2px}
    .nav{
      margin-top:14px;
      display:flex; flex-direction:column; gap:8px;
    }
    .nav a{
      text-decoration:none;
      display:flex; align-items:center; gap:10px;
      padding:12px 12px;
      border:1px solid transparent;
      border-radius: 14px;
      color:var(--muted);
      background:rgba(255,255,255,.02);
      transition:.15s ease;
    }
    .nav a:hover{color:var(--text); border-color:var(--border); background:rgba(255,255,255,.04)}
    .nav a.active{
      color:var(--text);
      border-color:rgba(110,231,255,.30);
      background:linear-gradient(90deg, rgba(110,231,255,.12), rgba(167,139,250,.08));
    }
    .nav .icon{width:22px; text-align:center}
    .sidebar .bottom{
      position:absolute; left:18px; right:18px; bottom:18px;
      display:flex; gap:10px;
    }
    .btn{
      display:inline-flex; align-items:center; justify-content:center; gap:8px;
      padding:10px 12px;
      border-radius: 14px;
      border:1px solid var(--border);
      background:rgba(255,255,255,.03);
      color:var(--text);
      text-decoration:none;
      cursor:pointer;
      user-select:none;
      transition:.15s ease;
      font-weight:600;
      font-size:13px;
    }
    .btn:hover{transform: translateY(-1px); border-color:rgba(255,255,255,.18); background:rgba(255,255,255,.05)}
    .btn.primary{
      border-color:rgba(110,231,255,.35);
      background:linear-gradient(90deg, rgba(110,231,255,.16), rgba(167,139,250,.12));
    }
    .btn.danger{border-color:rgba(251,113,133,.35); background:rgba(251,113,133,.10)}
    /* Content */
    .content{
      padding:18px;
    }
    .topbar{
      display:flex; align-items:center; justify-content:space-between;
      gap:12px;
      padding:14px 16px;
      border:1px solid var(--border);
      border-radius: var(--radius);
      background:linear-gradient(180deg, rgba(255,255,255,.05), rgba(255,255,255,.02));
      box-shadow: var(--shadow);
      position:sticky; top:18px;
      z-index:10;
      backdrop-filter: blur(10px);
    }
    .topbar .left{display:flex; flex-direction:column}
    .topbar .title{font-size:14px; font-weight:750; letter-spacing:.2px}
    .topbar .crumb{font-size:12px; color:var(--muted)}
    .topbar .actions{display:flex; gap:10px; flex-wrap:wrap; justify-content:flex-end}
    .card{
      margin-top:14px;
      border:1px solid var(--border);
      border-radius: var(--radius);
      background:rgba(255,255,255,.03);
      box-shadow: var(--shadow);
      overflow:hidden;
    }
    .card .card-h{
      padding:14px 16px;
      border-bottom:1px solid var(--border);
      display:flex; align-items:center; justify-content:space-between; gap:12px;
    }
    .card .card-b{padding:16px}
    .muted{color:var(--muted)}
    /* Mobile */
    .mobile-toggle{display:none}
    @media (max-width: 980px){
      .app{grid-template-columns: 1fr}
      .sidebar{
        position:fixed; left:0; top:0;
        width:280px;
        transform: translateX(-102%);
        transition:.2s ease;
        z-index:50;
      }
      .sidebar.open{transform: translateX(0)}
      .content{padding:14px}
      .topbar{top:14px}
      .mobile-toggle{
        display:inline-flex;
      }
      body.has-dim:before{
        content:"";
        position:fixed; inset:0;
        background:rgba(0,0,0,.45);
        z-index:40;
      }
    }
    /* Editor */
    .editor-shell{display:grid; grid-template-columns: 320px 1fr; gap:14px}
    @media (max-width: 1100px){ .editor-shell{grid-template-columns:1fr} }
    .list{
      display:flex; flex-direction:column; gap:10px;
    }
    .list-item{
      padding:12px 12px;
      border:1px solid var(--border);
      border-radius: 16px;
      background:rgba(255,255,255,.02);
    }
    .list-item .t{font-weight:700}
    .list-item .d{font-size:12px; color:var(--muted); margin-top:4px}
    .field{
      width:100%;
      padding:12px 12px;
      border-radius: 14px;
      border:1px solid var(--border);
      background:rgba(0,0,0,.22);
      color:var(--text);
      outline:none;
    }
    .field:focus{border-color:rgba(110,231,255,.30)}
    .editor-area{
      min-height:55vh;
      border-radius: 18px;
      border:1px solid var(--border);
      background:rgba(0,0,0,.22);
      padding:14px;
      outline:none;
    }
    .toast{
      position:fixed; right:18px; bottom:18px;
      padding:12px 14px;
      border-radius: 14px;
      border:1px solid var(--border);
      background:rgba(15,26,46,.85);
      box-shadow: var(--shadow);
      display:none;
      z-index:999;
    }
    .toast.show{display:block}
  </style>
</head>
<body>
  <div class="app" id="app">
    <aside class="sidebar" id="sidebar">
      <div class="brand">
        <div class="logo" aria-hidden="true"></div>
        <div>
          <h1>Sistema do Advogado • Painel</h1>
          <div class="sub">petição • documentos • gestão</div>
        </div>
      </div>

      <div class="user">
        <div class="name"><?= h($userName) ?></div>
        <div class="meta"><?= $userEmail ? h($userEmail) . ' • ' : '' ?><?= h($userRole) ?></div>
      </div>

      <nav class="nav" aria-label="Navegação">
        <?php foreach ($nav as $key => $item): ?>
          <a class="<?= $activeNav === $key ? 'active' : '' ?>" href="<?= h($item['href']) ?>">
            <span class="icon"><?= h($item['icon']) ?></span>
            <span><?= h($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>

      <div class="bottom">
        <a class="btn danger" href="<?= h($logoutHref) ?>">Sair</a>
        <button class="btn mobile-toggle" type="button" id="btnSidebar">Menu</button>
      </div>
    </aside>

    <main class="content">
      <div class="topbar">
        <div class="left">
          <div class="title"><?= h($title) ?></div>
          <div class="crumb muted">Área do usuário</div>
        </div>
        <div class="actions">
          <button class="btn mobile-toggle" type="button" id="btnSidebarTop">☰</button>
          <?= $pageActions ?>
        </div>
      </div>

      <div class="toast" id="toast"></div>
