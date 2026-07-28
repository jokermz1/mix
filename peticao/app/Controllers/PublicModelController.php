<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;
use Throwable;

final class PublicModelController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    public static function handle(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        // Base URL (respeita APP_URL path, ex: /peticaosaas)
        $baseUrl = function_exists('app_base') ? app_base() : '';

        // ---------------- Query params
        $debug = ((string)($_GET['debug'] ?? '') === '1');
        $q     = trim((string)($_GET['q'] ?? ''));
        $cat   = trim((string)($_GET['cat'] ?? ''));
        $page  = max(1, (int)($_GET['page'] ?? 1));
        $id    = (int)($_GET['id'] ?? 0);

        // ---------------- Helpers (closures: não conflitam com h() global do projeto)
        $tableExists = static function(PDO $pdo, string $table): bool {
            try {
                $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
                return (bool)($st && $st->fetchColumn());
            } catch (Throwable $e) { return false; }
        };

        $hasColumn = static function(PDO $pdo, string $table, string $col): bool {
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
        };

        $firstExistingTable = static function(PDO $pdo, array $candidates) use ($tableExists): ?string {
            foreach ($candidates as $t) if ($tableExists($pdo, (string)$t)) return (string)$t;
            return null;
        };

        $guessModelTable = static function(PDO $pdo): ?string {
            try {
                $rows = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_NUM) ?: [];
                foreach ($rows as $r) {
                    $t = (string)($r[0] ?? '');
                    $lc = strtolower($t);
                    if (str_contains($lc, 'modelo') || str_contains($lc, 'template') || str_contains($lc, 'model')) {
                        return $t;
                    }
                }
            } catch (Throwable $e) { /* ignore */ }
            return null;
        };

        $sanitizeHtml = static function(string $html): string {
            // remove <script>/<style> e handlers on*
            $html = preg_replace('~<\s*(script|style)[^>]*>.*?<\s*/\s*\1\s*>~is', '', $html) ?? $html;
            $html = preg_replace('~\son\w+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)~is', '', $html) ?? $html;
            return $html;
        };

        // ---------------- Table/columns (tolerante) – agora com prefixo
        $modelTable = $firstExistingTable($pdo, [
                self::table('modelos'),
                self::table('templates'),
                self::table('models')
            ])
            ?? $guessModelTable($pdo)
            ?? self::table('modelos');

        $colId       = $hasColumn($pdo, $modelTable, 'id') ? 'id' : ($hasColumn($pdo, $modelTable, 'modelo_id') ? 'modelo_id' : 'id');
        $colTitle    = $hasColumn($pdo, $modelTable, 'titulo') ? 'titulo'
                    : ($hasColumn($pdo, $modelTable, 'title') ? 'title'
                    : ($hasColumn($pdo, $modelTable, 'nome') ? 'nome'
                    : ($hasColumn($pdo, $modelTable, 'name') ? 'name' : 'titulo')));

        $colDesc     = $hasColumn($pdo, $modelTable, 'descricao') ? 'descricao'
                    : ($hasColumn($pdo, $modelTable, 'description') ? 'description' : null);

        $colBody     = $hasColumn($pdo, $modelTable, 'conteudo') ? 'conteudo'
                    : ($hasColumn($pdo, $modelTable, 'content') ? 'content'
                    : ($hasColumn($pdo, $modelTable, 'texto') ? 'texto'
                    : ($hasColumn($pdo, $modelTable, 'body') ? 'body' : 'conteudo')));

        $colTags     = $hasColumn($pdo, $modelTable, 'tags') ? 'tags'
                    : ($hasColumn($pdo, $modelTable, 'tag') ? 'tag'
                    : ($hasColumn($pdo, $modelTable, 'keywords') ? 'keywords' : null));

        $colCat      = $hasColumn($pdo, $modelTable, 'categoria') ? 'categoria'
                    : ($hasColumn($pdo, $modelTable, 'category') ? 'category' : null);

        $colPublic   = $hasColumn($pdo, $modelTable, 'publico') ? 'publico'
                    : ($hasColumn($pdo, $modelTable, 'is_public') ? 'is_public'
                    : ($hasColumn($pdo, $modelTable, 'public') ? 'public' : null));

        $colStatus   = $hasColumn($pdo, $modelTable, 'status') ? 'status' : null;

        $colUses     = $hasColumn($pdo, $modelTable, 'usos') ? 'usos'
                    : ($hasColumn($pdo, $modelTable, 'uses') ? 'uses'
                    : ($hasColumn($pdo, $modelTable, 'views') ? 'views' : null));

        $colCreated  = $hasColumn($pdo, $modelTable, 'created_at') ? 'created_at'
                    : ($hasColumn($pdo, $modelTable, 'created') ? 'created' : null);

        $colUserFk   = $hasColumn($pdo, $modelTable, 'user_id') ? 'user_id'
                    : ($hasColumn($pdo, $modelTable, 'usuario_id') ? 'usuario_id'
                    : ($hasColumn($pdo, $modelTable, 'author_id') ? 'author_id' : null));

        $userTable = $firstExistingTable($pdo, [self::table('users'), self::table('usuarios')]);
        $userIdCol = $userTable && $hasColumn($pdo, $userTable, 'id') ? 'id' : null;
        $userNameCol = null;
        if ($userTable) {
            foreach (['display_name','name','nome','full_name'] as $c) {
                if ($hasColumn($pdo, $userTable, $c)) { $userNameCol = $c; break; }
            }
        }

        // ---------------- Public filter (mais tolerante)
        $publicExprs = [];
        if ($colPublic) {
            $publicExprs[] = "m.`$colPublic` IN (1,'1','true','TRUE','yes','YES','sim','SIM','public','PUBLIC','published','PUBLISHED')";
        }
        if (!$colPublic && $colStatus) {
            $publicExprs[] = "m.`$colStatus` IN ('public','published','PUBLIC','PUBLISHED','active','ACTIVE')";
        }
        $publicSql = $publicExprs ? ('(' . implode(' OR ', $publicExprs) . ')') : '1=1';

        // ---------------- Debug info (igual ao antigo)
        $debugInfo = [];
        if ($debug) {
            try { $debugInfo['database'] = (string)$pdo->query('SELECT DATABASE()')->fetchColumn(); }
            catch (Throwable $e) { $debugInfo['database'] = ''; }

            $debugInfo['table'] = $modelTable;
            $debugInfo['cols'] = [
                'id'=>$colId,'title'=>$colTitle,'desc'=>$colDesc,'body'=>$colBody,'tags'=>$colTags,'cat'=>$colCat,
                'public'=>$colPublic,'status'=>$colStatus,'uses'=>$colUses,'created'=>$colCreated,'user_fk'=>$colUserFk
            ];

            try { $debugInfo['total_rows_table'] = (int)$pdo->query("SELECT COUNT(*) FROM `$modelTable`")->fetchColumn(); }
            catch (Throwable $e) { $debugInfo['total_rows_table'] = 0; $debugInfo['error'] = $e->getMessage(); }

            try { $debugInfo['total_public_rows'] = (int)$pdo->query("SELECT COUNT(*) FROM `$modelTable` m WHERE $publicSql")->fetchColumn(); }
            catch (Throwable $e) { $debugInfo['total_public_rows'] = 0; }

            if ($colPublic) {
                try {
                    $debugInfo['public_dist'] = $pdo->query("SELECT `$colPublic` v, COUNT(*) c FROM `$modelTable` GROUP BY v ORDER BY c DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e) { /* ignore */ }
            }
            if ($colStatus) {
                try {
                    $debugInfo['status_dist'] = $pdo->query("SELECT `$colStatus` v, COUNT(*) c FROM `$modelTable` GROUP BY v ORDER BY c DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e) { /* ignore */ }
            }
        }

        // ---------------- Categories (filtra pelos públicos, igual ao antigo)
        $categorias = [];
        if ($colCat) {
            try {
                $stCat = $pdo->query("SELECT DISTINCT m.`$colCat` AS c FROM `$modelTable` m WHERE $publicSql AND m.`$colCat` IS NOT NULL AND m.`$colCat` <> '' ORDER BY c ASC");
                $categorias = array_values(array_filter(array_map(static fn($r) => trim((string)($r['c'] ?? '')), $stCat->fetchAll(PDO::FETCH_ASSOC) ?: [])));
            } catch (Throwable $e) { $categorias = []; }
        }

        // =========================
        //  DETAIL
        // =========================
        if ($id > 0) {
            $row = null;

            try {
                $select = "m.`$colId` AS id, m.`$colTitle` AS titulo, m.`$colBody` AS conteudo";
                if ($colDesc) $select .= ", m.`$colDesc` AS descricao";
                if ($colCat)  $select .= ", m.`$colCat` AS categoria";
                if ($colTags) $select .= ", m.`$colTags` AS tags";
                if ($colUses) $select .= ", m.`$colUses` AS usos";
                if ($colCreated) $select .= ", m.`$colCreated` AS created_at";

                $join = "";
                if ($userTable && $colUserFk && $userIdCol && $userNameCol) {
                    $select .= ", u.`$userNameCol` AS autor_nome";
                    $join = "LEFT JOIN `$userTable` u ON u.`$userIdCol` = m.`$colUserFk`";
                }

                $st = $pdo->prepare("SELECT $select FROM `$modelTable` m $join WHERE m.`$colId` = :id AND $publicSql LIMIT 1");
                $st->execute([':id'=>$id]);
                $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            } catch (Throwable $e) { $row = null; }

            if (!$row) {
                http_response_code(404);
                echo "Modelo não encontrado (ou não é público).";
                return;
            }

            // increment uses (best-effort)
            if ($colUses) {
                try {
                    $pdo->prepare("UPDATE `$modelTable` SET `$colUses` = `$colUses` + 1 WHERE `$colId` = :id")->execute([':id'=>$id]);
                    $row['usos'] = (int)($row['usos'] ?? 0) + 1;
                } catch (Throwable $e) { /* ignore */ }
            }

            $titulo    = (string)($row['titulo'] ?? '');
            $descricao = (string)($row['descricao'] ?? '');
            $conteudo  = (string)($row['conteudo'] ?? '');
            $conteudo  = $sanitizeHtml($conteudo);

            $categoria = (string)($row['categoria'] ?? '');
            $autor     = (string)($row['autor_nome'] ?? '');
            $usos      = array_key_exists('usos', $row) ? $row['usos'] : null;
            $created   = (string)($row['created_at'] ?? '');
            $tags      = (string)($row['tags'] ?? '');

            $backUrl = $baseUrl . '/modelo.php';
            $qs = [];
            if ($q !== '') $qs['q'] = $q;
            if ($cat !== '') $qs['cat'] = $cat;
            if ($page > 1) $qs['page'] = $page;
            if ($debug) $qs['debug'] = '1';
            if ($qs) $backUrl .= '?' . http_build_query($qs);

            $mode = 'detail';
            $title = 'Modelo';

            // View path: app/Views/public/modelo.php
            $view = dirname(__DIR__) . '/Views/public/modelo.php';
            require $view;
            return;
        }

        // =========================
        //  LIST
        // =========================
        $perPage = 12;
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];
        $where[] = $publicSql;

        if ($q !== '') {
            $where[] = "(m.`$colTitle` LIKE :q OR m.`$colBody` LIKE :q" . ($colDesc ? " OR m.`$colDesc` LIKE :q" : "") . ")";
            $params[':q'] = '%' . $q . '%';
        }
        if ($colCat && $cat !== '') {
            $where[] = "m.`$colCat` = :cat";
            $params[':cat'] = $cat;
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $orderBy  = ($colUses ? "m.`$colUses` DESC, " : "") . ($colCreated ? "m.`$colCreated` DESC" : "m.`$colId` DESC");

        // join (autor)
        $join = "";
        $autorSelect = "'' AS autor_nome";
        if ($userTable && $colUserFk && $userIdCol && $userNameCol) {
            $autorSelect = "u.`$userNameCol` AS autor_nome";
            $join = "LEFT JOIN `$userTable` u ON u.`$userIdCol` = m.`$colUserFk`";
        }

        $modelos = [];
        $listError = '';

        // count
        $total = 0;
        $totalPages = 1;
        try {
            $stCount = $pdo->prepare("SELECT COUNT(*) FROM `$modelTable` m $join $whereSql");
            $stCount->execute($params);
            $total = (int)$stCount->fetchColumn();
            $totalPages = max(1, (int)ceil($total / $perPage));
            if ($page > $totalPages) { $page = $totalPages; $offset = ($page - 1) * $perPage; }
        } catch (Throwable $e) {
            $total = 0;
            $totalPages = 1;
            $listError = $e->getMessage();
            if ($debug) $debugInfo['count_error'] = $e->getMessage();
        }

        // fetch
        try {
            $select = "m.`$colId` AS id, m.`$colTitle` AS titulo, m.`$colBody` AS conteudo, $autorSelect";
            if ($colDesc) $select .= ", m.`$colDesc` AS descricao";
            if ($colCat) $select .= ", m.`$colCat` AS categoria";
            if ($colTags) $select .= ", m.`$colTags` AS tags";
            if ($colUses) $select .= ", m.`$colUses` AS usos";
            if ($colCreated) $select .= ", m.`$colCreated` AS created_at";

            $sql = "SELECT $select FROM `$modelTable` m $join $whereSql ORDER BY $orderBy LIMIT :lim OFFSET :off";
            $st = $pdo->prepare($sql);
            foreach ($params as $k=>$v) $st->bindValue($k, $v, PDO::PARAM_STR);
            $st->bindValue(':lim', $perPage, PDO::PARAM_INT);
            $st->bindValue(':off', $offset, PDO::PARAM_INT);
            $st->execute();
            $modelos = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $modelos = [];
            $listError = $e->getMessage();
            if ($debug) $debugInfo['list_error'] = $e->getMessage();
        }

        $mode = 'list';
        $title = 'Modelos';

        $view = dirname(__DIR__) . '/Views/public/modelo.php';
        require $view;
    }
}