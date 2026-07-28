<?php
declare(strict_types=1);

$initPath = is_file(__DIR__ . '/../app/init.php') ? (__DIR__ . '/../app/init.php') : (__DIR__ . '/app/init.php');
$pdo = require $initPath;
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Base URL auto (caso seu DocumentRoot seja o diretório do projeto e não /public)
$scriptName = (string)($_SERVER['SCRIPT_NAME'] ?? '');
$baseUrl = (strpos($scriptName, '/public/') !== false) ? '/public' : '';

/* ---------------- DB helpers (tolerantes) ---------------- */
function nx_tableExists(PDO $pdo, string $table): bool {
  try { $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table)); return (bool)($st && $st->fetchColumn()); }
  catch (Throwable $e) { return false; }
}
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
function nx_docsTable(PDO $pdo): ?string {
  if (nx_tableExists($pdo, 'documents')) return 'documents';
  if (nx_tableExists($pdo, 'documentos')) return 'documentos';
  return null;
}
function nx_titleCol(PDO $pdo, string $table): ?string {
  foreach (['title','titulo','name'] as $c) if (nx_hasColumn($pdo,$table,$c)) return $c;
  return null;
}
function nx_contentCol(PDO $pdo, string $table): ?string {
  foreach (['content','conteudo','body','html'] as $c) if (nx_hasColumn($pdo,$table,$c)) return $c;
  return null;
}
function nx_dateCol(PDO $pdo, string $table): ?string {
  foreach (['updated_at','created_at','data','date'] as $c) if (nx_hasColumn($pdo,$table,$c)) return $c;
  return null;
}
function nx_sanitize_html(string $html): string {
  $html = preg_replace('~<\s*(script|style)[^>]*>.*?<\s*/\s*\1\s*>~is', '', $html) ?? $html;
  $html = preg_replace('~\son\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)~is', '', $html) ?? $html;
  return $html;
}
function nx_substr(string $s, int $start, int $len): string {
  if (function_exists('mb_substr')) return (string)mb_substr($s, $start, $len);
  return substr($s, $start, $len);
}

/* ---------------- Petições públicas ---------------- */
$q = trim((string)($_GET['q'] ?? ''));
$perPage = 8; // 4 colunas x 2 linhas
$page = max(1, (int)($_GET['page'] ?? 1));

$table = nx_docsTable($pdo);
$titleCol = $table ? nx_titleCol($pdo, $table) : null;
$contentCol = $table ? nx_contentCol($pdo, $table) : null;

$peticoes = [];
$publicError = '';


$totalRows = 0;
$totalPages = 1;
if (!$table) {
  $publicError = 'Não existe tabela `documents` nem `documentos` no banco.';
} elseif (!nx_hasColumn($pdo, $table, 'public_id')) {
  $publicError = "A tabela `$table` não tem a coluna `public_id`. Publique um documento gerando um public_id.";
} else {
  $where = ["(public_id IS NOT NULL AND public_id <> '')"];
  $params = [];
  if ($q !== '' && $titleCol) {
    $where[] = "`$titleCol` LIKE :q";
    $params[':q'] = '%' . $q . '%';
  }

  $dateCol = nx_dateCol($pdo, $table);
  $select = ["id", "public_id"];
  $select[] = $titleCol ? "`$titleCol` AS title" : "'' AS title";
  if ($contentCol) $select[] = "`$contentCol` AS content";
  if ($dateCol) $select[] = "`$dateCol` AS date_col";

  $order = $dateCol ? "`$dateCol` DESC" : "id DESC";

  // Total para paginação
  $countSql = "SELECT COUNT(*) FROM `$table` WHERE " . implode(" AND ", $where);
  $countSt = $pdo->prepare($countSql);
  $countSt->execute($params);
  $totalRows = (int)$countSt->fetchColumn();

  $totalPages = max(1, (int)ceil($totalRows / $perPage));
  if ($page > $totalPages) $page = $totalPages;
  $offset = ($page - 1) * $perPage;

  // Página atual
  $sql = "SELECT " . implode(", ", $select) . " FROM `$table` WHERE " . implode(" AND ", $where) . " ORDER BY $order LIMIT :limit OFFSET :offset";

  $st = $pdo->prepare($sql);
  foreach ($params as $k => $v) $st->bindValue($k, $v);
  $st->bindValue(':limit', $perPage, PDO::PARAM_INT);
  $st->bindValue(':offset', $offset, PDO::PARAM_INT);
  $st->execute();
  $peticoes = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

}

$debug = isset($_GET['debug']) && $_GET['debug'] === '1';
$debugInfo = [];
if ($debug) {
  try {
    $debugInfo['database'] = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $debugInfo['table'] = (string)($table ?? '');
    if ($table) {
      $debugInfo['rows_with_public_id'] = (int)$pdo->query("SELECT COUNT(*) FROM `$table` WHERE public_id IS NOT NULL AND public_id <> ''")->fetchColumn();
      if (nx_hasColumn($pdo, $table, 'status')) {
        $debugInfo['status_dist'] = $pdo->query("SELECT status, COUNT(*) c FROM `$table` GROUP BY status ORDER BY c DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
      }
    }
  } catch (Throwable $e) {
    $debugInfo['error'] = $e->getMessage();
  }
}

$loggedCustomer = isset($_SESSION['user_id']) && (int)$_SESSION['user_id'] > 0;

function nx_page_url(string $baseUrl, string $q, int $page, bool $debug): string {
  $qs = [];
  if ($q !== '') $qs['q'] = $q;
  if ($page > 1) $qs['page'] = $page;
  if ($debug) $qs['debug'] = '1';
  $query = http_build_query($qs);
  $u = rtrim($baseUrl, '/') . '/index.php' . ($query ? ('?' . $query) : '');
  return $u . '#peticoes';
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>JurisFlow — Sistema de Peticionamento Online</title>
  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css" />
  <style>

    :root {
      --roxo-claro: #8b5cf6;
      --roxo-escuro: #7c3aed;
      --azul: #3b82f6;
      --verde: #10b981;
      --gradiente-principal: linear-gradient(135deg, #6366f1 0%, #8b5cf6 100%);
      --gradiente-secundario: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
    }
    
    * {
      margin: 0; 
      padding: 0; 
      box-sizing: border-box;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    }
    
    body {
      background: #f8fafc;
      color: #1e293b;
      line-height: 1.6;
      overflow-x: hidden;
    }
    
    /* Menu de Navegação */
    .navbar {
      background: white;
      box-shadow: 0 2px 15px rgba(0,0,0,0.1);
      position: fixed;
      top: 0;
      width: 100%;
      z-index: 1000;
      padding: 15px 0;
    }
    
    .nav-container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    
    .logo {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--roxo-escuro);
      text-decoration: none;
    }
    
    .logo i {
      font-size: 1.8rem;
    }
    
    .nav-links {
      display: flex;
      gap: 30px;
      align-items: center;
    }
    
    .nav-links a {
      text-decoration: none;
      color: #475569;
      font-weight: 500;
      transition: color 0.3s;
      padding: 8px 15px;
      border-radius: 8px;
    }
    
    .nav-links a:hover {
      color: var(--roxo-escuro);
      background: #f1f5f9;
    }
    
    .nav-links .btn-login {
      background: var(--gradiente-principal);
      color: white;
      padding: 10px 25px;
      border-radius: 10px;
      transition: transform 0.3s;
    }
    
    .nav-links .btn-login:hover {
      transform: translateY(-2px);
      background: var(--roxo-escuro);
    }
    
    /* Carrossel */
    .hero-carousel {
      margin-top: 80px;
      height: 600px;
      position: relative;
    }
    
    .swiper {
      width: 100%;
      height: 100%;
    }
    
    .swiper-slide {
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
      overflow: hidden;
    }
    
    .slide-content {
      position: absolute;
      z-index: 2;
      color: white;
      text-align: center;
      max-width: 800px;
      padding: 0 20px;
    }
    
    .slide-content h1 {
      font-size: 3.5rem;
      margin-bottom: 20px;
      text-shadow: 2px 2px 10px rgba(0,0,0,0.5);
    }
    
    .slide-content p {
      font-size: 1.4rem;
      margin-bottom: 30px;
      opacity: 0.9;
    }
    
    .slide-image {
      width: 100%;
      height: 100%;
      object-fit: cover;
      filter: brightness(0.7);
    }
    
    .btn-slide {
      background: white;
      color: var(--roxo-escuro);
      border: none;
      padding: 15px 35px;
      font-size: 1.2rem;
      font-weight: 600;
      border-radius: 12px;
      cursor: pointer;
      transition: all 0.3s;
      display: inline-flex;
      align-items: center;
      gap: 10px;
    }
    
    .btn-slide:hover {
      transform: translateY(-3px);
      box-shadow: 0 10px 25px rgba(0,0,0,0.3);
    }
    
    .swiper-button-next,
    .swiper-button-prev {
      color: white !important;
      background: rgba(0,0,0,0.3);
      width: 60px !important;
      height: 60px !important;
      border-radius: 50%;
    }
    
    .swiper-button-next:after,
    .swiper-button-prev:after {
      font-size: 1.5rem !important;
    }
    
    .swiper-pagination-bullet {
      background: white !important;
      opacity: 0.7 !important;
    }
    
    .swiper-pagination-bullet-active {
      opacity: 1 !important;
      background: var(--roxo-claro) !important;
    }
    
    /* Features Section */
    .features {
      padding: 100px 20px;
      max-width: 1200px;
      margin: 0 auto;
    }
    
    .section-title {
      text-align: center;
      font-size: 2.2rem;
      margin-bottom: 60px;
      color: #4f46e5;
      position: relative;
      display: block;
      width: 100%;
    }
    
    .section-title::after {
      content: '';
      position: absolute;
      width: 80px;
      height: 4px;
      background: var(--gradiente-principal);
      bottom: -15px;
      left: 50%;
      transform: translateX(-50%);
      border-radius: 2px;
    }
    
    .cards {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 30px;
    }
    
    .card {
      background: white;
      padding: 40px 30px;
      border-radius: 16px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.08);
      text-align: center;
      transition: all 0.3s;
      flex: 1;
      min-width: 250px;
      max-width: 280px;
      display: flex;
      flex-direction: column;
      align-items: center;
    }
    
    .card:hover {
      transform: translateY(-10px);
      box-shadow: 0 12px 30px rgba(124, 58, 237, 0.15);
    }
    
    .card i {
      font-size: 3rem;
      margin-bottom: 25px;
      color: var(--roxo-claro);
      background: linear-gradient(135deg, var(--roxo-claro), var(--azul));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    
    .card h3 {
      margin-bottom: 15px;
      color: #1e293b;
      font-size: 1.5rem;
    }
    
    .card p {
      color: #64748b;
      line-height: 1.7;
    }
    
    /* Stats Section */
    .stats {
      background: var(--gradiente-principal);
      color: white;
      padding: 80px 20px;
      text-align: center;
    }
    
    .stats-container {
      max-width: 1200px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 30px;
    }
    
    .stat-item h3 {
      font-size: 3rem;
      margin-bottom: 10px;
    }
    
    .stat-item p {
      font-size: 1.1rem;
      opacity: 0.9;
    }
    
    /* Login Modal */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0,0,0,0.5);
      z-index: 2000;
      align-items: center;
      justify-content: center;
    }
    
    .modal-content {
      background: white;
      padding: 40px;
      border-radius: 20px;
      width: 90%;
      max-width: 400px;
      position: relative;
    }
    
    .modal-close {
      position: absolute;
      top: 15px;
      right: 15px;
      font-size: 1.5rem;
      background: none;
      border: none;
      cursor: pointer;
      color: #64748b;
    }
    
    .modal h2 {
      color: var(--roxo-escuro);
      margin-bottom: 30px;
      text-align: center;
    }
    
    .form-group {
      margin-bottom: 20px;
    }
    
    .form-group label {
      display: block;
      margin-bottom: 8px;
      color: #475569;
      font-weight: 500;
    }
    
    .form-group input {
      width: 100%;
      padding: 12px 15px;
      border: 2px solid #e2e8f0;
      border-radius: 10px;
      font-size: 1rem;
      transition: border-color 0.3s;
    }
    
    .form-group input:focus {
      outline: none;
      border-color: var(--roxo-claro);
    }
    
    .btn-submit {
      width: 100%;
      background: var(--gradiente-principal);
      color: white;
      border: none;
      padding: 15px;
      font-size: 1.1rem;
      font-weight: 600;
      border-radius: 10px;
      cursor: pointer;
      transition: transform 0.3s;
    }
    
    .btn-submit:hover {
      transform: translateY(-2px);
    }
    
    /* Footer */
    footer {
      background: #0f172a;
      color: white;
      padding: 60px 20px 30px;
    }
    
    .footer-container {
      max-width: 1200px;
      margin: 0 auto;
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 40px;
    }
    
    .footer-column h4 {
      margin-bottom: 20px;
      font-size: 1.2rem;
    }
    
    .footer-column ul {
      list-style: none;
    }
    
    .footer-column ul li {
      margin-bottom: 10px;
    }
    
    .footer-column ul li a {
      color: #94a3b8;
      text-decoration: none;
      transition: color 0.3s;
    }
    
    .footer-column ul li a:hover {
      color: white;
    }
    
    .copyright {
      text-align: center;
      margin-top: 50px;
      padding-top: 20px;
      border-top: 1px solid #334155;
      color: #94a3b8;
    }
    
    /* Responsividade */
    @media (max-width: 1024px) {
      .stats-container {
        grid-template-columns: repeat(2, 1fr);
      }
      .footer-container {
        grid-template-columns: repeat(2, 1fr);
      }
    }
    
    @media (max-width: 768px) {
      .nav-links {
        display: none;
      }
      .mobile-menu-btn {
        display: block !important;
      }
      .hero-carousel {
        height: 500px;
      }
      .slide-content h1 {
        font-size: 2.5rem;
      }
      .slide-content p {
        font-size: 1.1rem;
      }
      .stats-container {
        grid-template-columns: 1fr;
      }
      .footer-container {
        grid-template-columns: 1fr;
      }
    }
    
    .mobile-menu-btn {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: var(--roxo-escuro);
      cursor: pointer;
    }
    
    @media (max-width: 480px) {
      .hero-carousel {
        height: 400px;
      }
      .slide-content h1 {
        font-size: 2rem;
      }
      .card {
        min-width: 100%;
      }
    }
  
  

    /* === Petições publicadas (grid compacto) === */
    #peticoes .peticoes-wrap{
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 10px;
    }
    #peticoes .peticoes-grid{
      display: grid;
      grid-template-columns: repeat(4, minmax(210px, 1fr));
      gap: 16px;
      align-items: stretch;
    }
    #peticoes .petition-mini{
      background: #fff;
      border-radius: 16px;
      padding: 18px 18px 16px;
      box-shadow: 0 4px 16px rgba(0,0,0,0.06);
      border: 1px solid rgba(226, 232, 240, 0.9);
      display: flex;
      flex-direction: column;
      min-height: 200px;
      transition: transform .18s ease, box-shadow .18s ease;
    }
    #peticoes .petition-mini:hover{
      transform: translateY(-4px);
      box-shadow: 0 10px 26px rgba(124, 58, 237, 0.12);
    }
    #peticoes .petition-top{
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 10px;
    }
    #peticoes .petition-top i{
      font-size: 1.6rem;
      background: linear-gradient(135deg, var(--roxo-claro), var(--azul));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    #peticoes .petition-title{
      font-size: 1.05rem;
      line-height: 1.25;
      font-weight: 800;
      color: #0f172a;
      margin: 0;
    }
    #peticoes .petition-excerpt{
      color: #64748b;
      font-size: 0.95rem;
      line-height: 1.55;
      margin: 0 0 10px 0;
      display: -webkit-box;
      -webkit-line-clamp: 3;
      -webkit-box-orient: vertical;
      overflow: hidden;
      min-height: 3.8em;
    }
    #peticoes .petition-actions{
      margin-top: auto;
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
      align-items: center;
    }
    #peticoes .btn-mini{
      border-radius: 12px;
      padding: 10px 12px;
      font-weight: 800;
      font-size: 0.95rem;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 10px;
      transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
    }
    #peticoes .btn-mini-primary{
      background: var(--gradiente-principal);
      color: #fff;
      box-shadow: 0 6px 16px rgba(99, 102, 241, 0.22);
    }
    #peticoes .btn-mini-primary:hover{
      transform: translateY(-1px);
      box-shadow: 0 10px 20px rgba(99, 102, 241, 0.28);
    }
    #peticoes .btn-mini-outline{
      background: #fff;
      color: #475569;
      border: 2px solid #e2e8f0;
    }
    #peticoes .btn-mini-outline:hover{
      transform: translateY(-1px);
      background: #f8fafc;
    }
    #peticoes .petition-link{
      margin-top: 10px;
      color: #94a3b8;
      font-size: 0.9rem;
      word-break: break-all;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    @media (max-width: 1100px){
      #peticoes .peticoes-grid{ grid-template-columns: repeat(3, minmax(210px, 1fr)); }
    }
    @media (max-width: 860px){
      #peticoes .peticoes-grid{ grid-template-columns: repeat(2, minmax(210px, 1fr)); }
    }
    @media (max-width: 520px){
      #peticoes .peticoes-grid{ grid-template-columns: 1fr; }
      #peticoes .petition-mini{ min-height: 0; }
      #peticoes .petition-excerpt{ min-height: 0; -webkit-line-clamp: 4; }

      /* ajustes mobile da paginação */
      #peticoes .pager{ padding: 10px 10px; gap: 8px; }
      #peticoes .pager-page{ width: 36px; height: 36px; border-radius: 12px; }
      #peticoes .pager-btn{ padding: 10px 12px; }
      #peticoes .pager-btn .label{ display:none; }
    }

    /* Paginação (fora do @media) */
    #peticoes .pager{
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 12px;
      margin-top: 18px;
      flex-wrap: wrap;

      padding: 12px 14px;
      background: rgba(255,255,255,.85);
      border: 1px solid #e2e8f0;
      border-radius: 18px;
      box-shadow: 0 10px 25px rgba(2,6,23,.06);
      backdrop-filter: blur(8px);
    }
    #peticoes .pager-btn{
      background: #fff;
      border: 2px solid #e2e8f0;
      color: #475569;
      border-radius: 14px;
      padding: 10px 14px;
      font-weight: 900;
      font-size: 0.95rem;

      display: inline-flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
      user-select: none;

      transition: transform .15s ease, box-shadow .15s ease, background .15s ease, border-color .15s ease;
    }
    #peticoes .pager-btn:hover{
      background: #f8fafc;
      border-color: #cbd5e1;
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(2,6,23,.08);
    }
    #peticoes .pager-btn:focus-visible{
      outline: none;
      box-shadow: 0 0 0 4px rgba(99,102,241,.22);
    }
    #peticoes .pager-btn.is-disabled{
      opacity: 0.45;
      pointer-events: none;
      transform: none;
      box-shadow: none;
    }

    #peticoes .pager-pages{
      display: inline-flex;
      gap: 8px;
      align-items: center;
      flex-wrap: wrap;
      justify-content: center;
    }
    #peticoes .pager-page{
      width: 42px;
      height: 42px;
      border-radius: 14px;
      border: 2px solid #e2e8f0;
      background: #fff;
      color: #475569;

      display: inline-flex;
      align-items: center;
      justify-content: center;

      font-weight: 900;
      text-decoration: none;

      transition: transform .15s ease, box-shadow .15s ease, background .15s ease, border-color .15s ease;
    }
    #peticoes .pager-page:hover{
      background: #f8fafc;
      border-color: #cbd5e1;
      transform: translateY(-1px);
      box-shadow: 0 10px 18px rgba(2,6,23,.08);
    }
    #peticoes .pager-page:focus-visible{
      outline: none;
      box-shadow: 0 0 0 4px rgba(99,102,241,.22);
    }
    #peticoes .pager-page.is-active{
      border-color: transparent;
      background: var(--gradiente-principal);
      color: #fff;
      box-shadow: 0 10px 22px rgba(99, 102, 241, 0.22);
    }

    #peticoes .pager-ellipsis{
      color: #94a3b8;
      font-weight: 900;
      padding: 0 2px;
    }

    #peticoes .pager-hint{
      text-align: center;
      margin-top: 10px;
      color: #94a3b8;
      font-size: 0.95rem;
      font-weight: 700;
    }

  </style>
</head>
<body>

  <!-- Menu de Navegação -->
  
  <!-- Menu de Navegação -->
  <header class="navbar">
    <div class="nav-container">
      <a class="logo" href="<?= h($baseUrl) ?>/index.php">
        <i class="fa-solid fa-scale-balanced"></i> JurisFlow
      </a>

      <button class="mobile-menu-btn" aria-label="Menu">
        <i class="fa-solid fa-bars"></i>
      </button>

      <nav class="nav-links">
        <a href="<?= h($baseUrl) ?>/index.php"><i class="fa-solid fa-house"></i> Início</a>
        <a href="#features"><i class="fa-solid fa-wand-magic-sparkles"></i> Funcionalidades</a>
        <a href="#peticoes"><i class="fa-solid fa-file-signature"></i> Petições publicadas</a>
        
        <a href="<?= h($baseUrl) ?>/respond/login.php"><i class="fa-solid fa-pen-nib"></i> Responder petições</a>
        <!--<a href="#contato"><i class="fa-solid fa-envelope"></i> Contato</a>-->

        <?php if ($loggedCustomer): ?>
          <a href="<?= h($baseUrl) ?>/customer/index.php" class="btn-login">
            <i class="fa-solid fa-table-columns"></i> Dashboard
          </a>
          <a href="<?= h($baseUrl) ?>/logout.php" style="margin-left:-15px;">
            <i class="fa-solid fa-right-from-bracket"></i> Sair
          </a>
        <?php else: ?>
          <a href="javascript:void(0)" class="btn-login" onclick="abrirModalLogin()">
            <i class="fa-solid fa-right-to-bracket"></i> Entrar
          </a>
        <?php endif; ?>
      </nav>
    </div>
  </header>


  <!-- Carrossel -->
  <section class="hero-carousel">
    <div class="swiper">
      <div class="swiper-wrapper">
        <div class="swiper-slide">
          <img src="<?= h($baseUrl) ?>/assets/img/fundo01.jpg" class="slide-image" alt="Advocacia Digital">
          <div class="slide-content">
            <h1>Sistema de Peticionamento Online</h1>
            <p>Crie, edite e gerencie seus documentos jurídicos de forma eficiente e segura</p>
            <button class="btn-slide" onclick="abrirModalLogin()">
              <i class="fas fa-rocket"></i> Começar Agora
            </button>
          </div>
        </div>
        <div class="swiper-slide">
          <img src="<?= h($baseUrl) ?>/assets/img/fundo02.jpg" class="slide-image" alt="Editor Jurídico">
          <div class="slide-content">
            <h1>Editor Inteligente</h1>
            <p>Interface intuitiva com todas as ferramentas necessárias para documentos perfeitos</p>
            <button class="btn-slide" onclick="abrirModalLogin()">
              <i class="fas fa-edit"></i> Experimentar Editor
            </button>
          </div>
        </div>
        <div class="swiper-slide">
          <img src="<?= h($baseUrl) ?>/assets/img/fundo03.jpg" class="slide-image" alt="Modelos Prontos">
          <div class="slide-content">
            <h1>Modelos Prontos</h1>
            <p>Mais de 100 modelos de petições para diferentes áreas do direito</p>
            <a class="btn-slide" href="<?= h($baseUrl) ?>/modelo.php">
            <i class="fas fa-file-contract"></i> Ver Modelos
            </a>
          </div>
        </div>
      </div>
      <div class="swiper-button-next"></div>
      <div class="swiper-button-prev"></div>
      <div class="swiper-pagination"></div>
    </div>
  </section>

  <!-- Features -->
  <section class="features" id="features">
    <h2 class="section-title">Funcionalidades Principais</h2>
    <div class="cards">
      <div class="card">
        <i class="fas fa-file-alt"></i>
        <h3>CRUD Completo</h3>
        <p>Crie, leia, atualize e exclua documentos de forma intuitiva</p>
      </div>
      <div class="card">
        <i class="fas fa-clone"></i>
        <h3>Modelos Prontos</h3>
        <p>Use modelos pré-definidos ou crie os seus próprios</p>
      </div>
      <div class="card">
        <i class="fas fa-search"></i>
        <h3>Busca Avançada</h3>
        <p>Encontre rapidamente qualquer documento ou modelo</p>
      </div>
      <div class="card">
        <i class="fas fa-shield-alt"></i>
        <h3>Segurança</h3>
        <p>Seus documentos protegidos com criptografia de ponta</p>
      </div>
    </div>
  </section>

  <!-- Stats -->
  <section class="stats">
    <div class="stats-container">
      <div class="stat-item">
        <h3>1.5K+</h3>
        <p>Advogados Ativos</p>
      </div>
      <div class="stat-item">
        <h3>10K+</h3>
        <p>Documentos Criados</p>
      </div>
      <div class="stat-item">
        <h3>500+</h3>
        <p>Modelos Disponíveis</p>
      </div>
      <div class="stat-item">
        <h3>99.9%</h3>
        <p>Disponibilidade</p>
      </div>
    </div>
  </section>


  <!-- Petições publicadas -->
  <section class="features" id="peticoes">
    <h2 class="section-title">Petições publicadas</h2>

    <div style="max-width:1200px; margin:0 auto; padding: 0 10px;">
      <form method="get" action="<?= h($baseUrl) ?>/index.php#peticoes" style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap; margin-bottom: 26px;">
        <input
          type="text"
          name="q"
          value="<?= h($q) ?>"
          placeholder="Buscar por título…"
          style="width:min(520px, 92vw); padding: 12px 15px; border: 2px solid #e2e8f0; border-radius: 12px; font-size: 1rem;"
        />
        <button type="submit" class="btn-submit" style="width:auto; padding: 12px 18px; border-radius: 12px;">
          <i class="fas fa-search"></i> Buscar
        </button>
        <a href="<?= h($baseUrl) ?>/index.php#peticoes" class="btn-submit"
           style="width:auto; padding:12px 18px; border-radius:12px; text-decoration:none; display:inline-flex; align-items:center; gap:10px; background:#fff; color: var(--roxo-escuro); border: 2px solid #e2e8f0;">
          <i class="fas fa-rotate-left"></i> Limpar
        </a>
      </form>


      <?php if ($debug): ?>
        <div style="max-width: 1100px; margin: 0 auto 22px; border: 1px solid rgba(59, 130, 246, 0.25); background: rgba(59, 130, 246, 0.06); color: #1e3a8a; padding: 14px 16px; border-radius: 16px; font-size: 0.95rem;">
          <strong>DEBUG</strong>
          <div style="margin-top:8px; display:grid; gap:6px;">
            <div><strong>DB:</strong> <?= h((string)($debugInfo['database'] ?? '')) ?></div>
            <div><strong>Tabela:</strong> <?= h((string)($debugInfo['table'] ?? '')) ?></div>
            <div><strong>Linhas com public_id:</strong> <?= (int)($debugInfo['rows_with_public_id'] ?? 0) ?></div>
            <?php if (!empty($debugInfo['status_dist']) && is_array($debugInfo['status_dist'])): ?>
              <div><strong>Status (top):</strong>
                <ul style="margin:6px 0 0 18px;">
                  <?php foreach ($debugInfo['status_dist'] as $row): ?>
                    <li><?= h((string)($row['status'] ?? 'NULL')) ?> — <?= (int)($row['c'] ?? 0) ?></li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endif; ?>
            <?php if (!empty($debugInfo['error'])): ?>
              <div><strong>Erro:</strong> <?= h((string)$debugInfo['error']) ?></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>

      <?php if ($publicError !== ''): ?>
        <div style="max-width: 900px; margin: 0 auto 22px; border: 1px solid rgba(239, 68, 68, 0.25); background: rgba(239, 68, 68, 0.06); color: #991b1b; padding: 14px 16px; border-radius: 16px;">
          <i class="fa-solid fa-triangle-exclamation"></i> <?= h($publicError) ?>
        </div>
      <?php else: ?>
        <?php if (!$peticoes): ?>
          <div style="max-width: 900px; margin: 0 auto 22px; border: 2px dashed #e2e8f0; background: #fff; padding: 18px 16px; border-radius: 16px; color: #64748b;">
            Ainda não há petições públicas. No dashboard do customer, publique e gere um <code>public_id</code>.
          </div>
        <?php else: ?>
          
          <div class="peticoes-wrap">
            <div class="peticoes-grid">
              <?php foreach ($peticoes as $p): ?>
                <?php
                  $pid = (string)($p['public_id'] ?? '');
                  $title = (string)($p['title'] ?? '');
                  $raw = (string)($p['content'] ?? '');
                  $excerpt = trim(nx_substr(strip_tags(nx_sanitize_html($raw)), 0, 220));
                  if ($excerpt !== '') $excerpt .= '…';
                ?>
                <article class="petition-mini">
                  <div class="petition-top">
                    <i class="fas fa-file-signature" aria-hidden="true"></i>
                    <h3 class="petition-title">
                      <?= h($title !== '' ? $title : ('Petição #' . (int)($p['id'] ?? 0))) ?>
                    </h3>
                  </div>

                  <p class="petition-excerpt">
                    <?= h($excerpt !== '' ? $excerpt : 'Sem resumo disponível.') ?>
                  </p>

                  <div class="petition-actions">
                    <a href="<?= h($baseUrl) ?>/respond/peticao.php?pid=<?= urlencode($pid) ?>"
                       class="btn-mini btn-mini-primary">
                      <i class="fas fa-pen-nib" aria-hidden="true"></i> Responder
                    </a>
                    <a href="<?= h($baseUrl) ?>/respond/login.php"
                       class="btn-mini btn-mini-outline">
                      <i class="fas fa-right-to-bracket" aria-hidden="true"></i> Entrar
                    </a>
                  </div>

                  <div class="petition-link">
                    <i class="fas fa-link" aria-hidden="true"></i> <?= h($pid) ?>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          </div>

          <?php if (($totalPages ?? 1) > 1): ?>
            <div class="pager" aria-label="Paginação">
              <?php if ($page > 1): ?>
                <a class="pager-btn" href="<?= h(nx_page_url($baseUrl, $q, $page - 1, $debug)) ?>">
                  <i class="fas fa-chevron-left" aria-hidden="true"></i>
                  <span class="label">Anterior</span>
                </a>
              <?php else: ?>
                <span class="pager-btn is-disabled"><i class="fas fa-chevron-left" aria-hidden="true"></i><span class="label">Anterior</span></span>
              <?php endif; ?>

              <div class="pager-pages">
                <?php
                  $window = 2;
                  $startP = max(1, $page - $window);
                  $endP   = min($totalPages, $page + $window);

                  if ($startP > 1) {
                    echo '<a class="pager-page" href="' . h(nx_page_url($baseUrl, $q, 1, $debug)) . '">1</a>';
                    if ($startP > 2) echo '<span class="pager-ellipsis">…</span>';
                  }

                  for ($i = $startP; $i <= $endP; $i++) {
                    if ($i === $page) {
                      echo '<span class="pager-page is-active">' . $i . '</span>';
                    } else {
                      echo '<a class="pager-page" href="' . h(nx_page_url($baseUrl, $q, $i, $debug)) . '">' . $i . '</a>';
                    }
                  }

                  if ($endP < $totalPages) {
                    if ($endP < $totalPages - 1) echo '<span class="pager-ellipsis">…</span>';
                    echo '<a class="pager-page" href="' . h(nx_page_url($baseUrl, $q, $totalPages, $debug)) . '">' . $totalPages . '</a>';
                  }
                ?>
              </div>

              <?php if ($page < $totalPages): ?>
                <a class="pager-btn" href="<?= h(nx_page_url($baseUrl, $q, $page + 1, $debug)) ?>">
                  <span class="label">Próxima</span>
                  <i class="fas fa-chevron-right" aria-hidden="true"></i>
                </a>
              <?php else: ?>
                <span class="pager-btn is-disabled"><span class="label">Próxima</span><i class="fas fa-chevron-right" aria-hidden="true"></i></span>
              <?php endif; ?>
            </div>

            <div class="pager-hint">
              Página <?= (int)$page ?> de <?= (int)$totalPages ?> • <?= (int)$totalRows ?> petição(ões)
            </div>
          <?php endif; ?>

        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>




  <!-- Modal Login -->
  <div id="modalLogin" class="modal">
    <div class="modal-content">
      <button class="modal-close" onclick="fecharModalLogin()">×</button>
      <h2>Entrar no Sistema</h2>
      <form id="loginForm" action="<?= h($baseUrl) ?>/login.php" method="POST">
        <div class="form-group">
          <label for="email">E-mail</label>
          <input type="email" id="email" name="email" required>
        </div>
        <div class="form-group">
          <label for="senha">Senha</label>
          <input type="password" id="senha" name="senha" required>
        </div>
        <button type="submit" class="btn-submit">Entrar</button>
      </form>
      <p style="text-align: center; margin-top: 20px; color: #64748b;">
        Não tem conta?<a href="#" style="color: var(--roxo-claro);">Cadastre-se</a><br>
        teste@teste1.com.br<br>
        teste123
      </p>
    </div>
  </div>

  <footer id="contato">
    <div class="footer-container">
      <div class="footer-column">
        <h4>JurisFlow</h4>
        <p>Sistema de peticionamento online para advogados modernos.</p>
      </div>
      <div class="footer-column">
        <h4>Links Rápidos</h4>
        <ul>
          <li><a href="<?= h($baseUrl) ?>/documentos.php">Documentos</a></li>
          <li><a href="<?= h($baseUrl) ?>/modelos.php">Modelos</a></li>
          <li><a href="<?= h($baseUrl) ?>/editor.php">Editor</a></li>
        </ul>
      </div>
      <div class="footer-column">
        <h4>Recursos</h4>
        <ul>
          <li><a href="#">Tutoriais</a></li>
          <li><a href="#">FAQ</a></li>
          <li><a href="#">Suporte</a></li>
        </ul>
      </div>
      <div class="footer-column">
        <h4>Contato</h4>
        <ul>
          <li><i class="fas fa-envelope"></i> contato@jurisflow.com</li>
          <li><i class="fas fa-phone"></i> (11) 99999-9999</li>
        </ul>
      </div>
    </div>
    <div class="copyright">
      <p>© 2025 JurisFlow. Todos os direitos reservados.</p>
    </div>
  </footer>

  <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
  <script>
    // Inicializar carrossel
    const swiper = new Swiper('.swiper', {
      loop: true,
      autoplay: {
        delay: 5000,
        disableOnInteraction: false,
      },
      navigation: {
        nextEl: '.swiper-button-next',
        prevEl: '.swiper-button-prev',
      },
      pagination: {
        el: '.swiper-pagination',
        clickable: true,
      },
      effect: 'fade',
      fadeEffect: {
        crossFade: true
      },
    });

    // Modal functions
    function abrirModalLogin() {
      document.getElementById('modalLogin').style.display = 'flex';
    }

    function fecharModalLogin() {
      document.getElementById('modalLogin').style.display = 'none';
    }

    // Fechar modal ao clicar fora
    window.onclick = function(event) {
      const modal = document.getElementById('modalLogin');
      if (event.target === modal) {
        modal.style.display = 'none';
      }
    }

    // Animações ao rolar
    const observerOptions = {
      threshold: 0.1,
      rootMargin: '0px 0px -50px 0px'
    };

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.style.opacity = '1';
          entry.target.style.transform = 'translateY(0)';
        }
      });
    }, observerOptions);

    document.querySelectorAll('.card, .stat-item').forEach(el => {
      el.style.opacity = '0';
      el.style.transform = 'translateY(20px)';
      el.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
      observer.observe(el);
    });

    // Mobile menu
    document.querySelector('.mobile-menu-btn')?.addEventListener('click', () => {
      const navLinks = document.querySelector('.nav-links');
      navLinks.style.display = navLinks.style.display === 'flex' ? 'none' : 'flex';
    });
  </script>

</body>
</html>
