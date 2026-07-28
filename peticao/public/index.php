<?php
declare(strict_types=1);

$initPath = is_file(__DIR__ . '/../app/init.php') ? (__DIR__ . '/../app/init.php') : (__DIR__ . '/app/init.php');
$pdo = require $initPath;
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// Base URL (respeita APP_URL path, ex: /peticaosaas)
$baseUrl = function_exists('app_base') ? app_base() : '';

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
  if ($q !== '') {
    $isHex32 = (bool)preg_match('/^[a-f0-9]{32}$/i', $q);

    $parts = [];

    // título (se existir)
    if ($titleCol) {
      $parts[] = "`$titleCol` LIKE :q";
    }

    // public_id
    if ($isHex32) {
      $parts[] = "public_id = :pid";
      $params[':pid'] = $q;
    } else {
      $parts[] = "public_id LIKE :q";
    }

    // só adiciona o bloco se tiver ao menos 1 condição
    if ($parts) {
      $where[] = "(" . implode(" OR ", $parts) . ")";
      $params[':q'] = '%' . $q . '%';
    }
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

// ---------------- View ----------------
$title = 'JurisFlow — Sistema de Peticionamento Online';
$activeNav = 'home';

require dirname(__DIR__) . '/app/Views/public/index.php';
