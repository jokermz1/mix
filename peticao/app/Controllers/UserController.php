<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class UserController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    /* ---------------- CUSTOMER: DASHBOARD ---------------- */

    public static function dashboard(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            http_response_code(401);
            exit('Sessão inválida.');
        }

        $table   = self::documentsTable($pdo);
        $linkCol = $table ? self::documentsLinkCol($pdo, $table) : null;

        $myDocs = 0;
        if ($table && $linkCol) {
            $where = ["`$linkCol` = :uid"];
            $params = [':uid' => $userId];

            $tenantId = (int)($_SESSION['tenant_id'] ?? 0);
            if ($tenantId > 0 && self::hasColumn($pdo, $table, 'tenant_id')) {
                $where[] = "`tenant_id` = :tid";
                $params[':tid'] = $tenantId;
            }

            $st = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE " . implode(' AND ', $where));
            $st->execute($params);
            $myDocs = (int)$st->fetchColumn();
        }

        $title = 'Customer • Dashboard';
        $view  = dirname(__DIR__) . '/Views/customer/dashboard.php';
        require $view;
    }

    public static function createDocument(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            http_response_code(401);
            exit('Sessão inválida.');
        }

        // Para "create", começamos vazio (o save é via /api/salvar_documento.php)
        $title = 'Customer • Criar Documento';
        $baseUrl = function_exists('app_base') ? app_base() : '';
        // se seu projeto estiver em subpasta, ex: '/peticaosaas'
        $draftTitle = '';
        $draftContent = '';

        $view = dirname(__DIR__) . '/Views/customer/editor.php';
        require $view;
    }

    /* ---------------- CUSTOMER: DOCUMENTS (list + filters) ---------------- */

    public static function documents(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            http_response_code(401);
            exit('Sessão inválida.');
        }

        $table = self::documentsTable($pdo);
        if (!$table) {
            http_response_code(500);
            exit('Não existe tabela `documents` nem `documentos` no DB.');
        }

        $linkCol  = self::documentsLinkCol($pdo, $table);
        $titleCol = self::documentsTitleCol($pdo, $table);

        if (!$linkCol) {
            http_response_code(500);
            exit("Tabela `$table` não tem coluna de ligação ao user (owner_user_id/user_id/usuario_id)." );
        }

        $hasPublicId = self::hasColumn($pdo, $table, 'public_id');
        $hasStatus   = self::hasColumn($pdo, $table, 'status');
        $hasTenantId = self::hasColumn($pdo, $table, 'tenant_id');

        // filtros
        $q        = trim((string)($_GET['q'] ?? ''));
        $dateFrom = trim((string)($_GET['from'] ?? '')); // YYYY-MM-DD
        $dateTo   = trim((string)($_GET['to'] ?? ''));   // YYYY-MM-DD

        // data: preferimos updated_at > created_at > (qualquer outra)
        $dateCol = null;
        if (self::hasColumn($pdo, $table, 'updated_at')) $dateCol = 'updated_at';
        elseif (self::hasColumn($pdo, $table, 'created_at')) $dateCol = 'created_at';
        else $dateCol = self::documentsDateCol($pdo, $table);

        $where  = ["`$linkCol` = :uid"];
        $params = [':uid' => $userId];

        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);
        if ($tenantId > 0 && $hasTenantId) {
            $where[] = "`tenant_id` = :tid";
            $params[':tid'] = $tenantId;
        }

        if ($dateCol && $dateFrom !== '') {
            $where[] = "DATE(`$dateCol`) >= :df";
            $params[':df'] = $dateFrom;
        }
        if ($dateCol && $dateTo !== '') {
            $where[] = "DATE(`$dateCol`) <= :dt";
            $params[':dt'] = $dateTo;
        }

        if ($q !== '') {
            $parts = [];
            if (ctype_digit($q)) {
                $parts[] = "`id` = :qid";
                $params[':qid'] = (int)$q;
            }
            if ($titleCol) {
                $parts[] = "`$titleCol` LIKE :q";
                $params[':q'] = '%' . $q . '%';
            }
            if ($parts) $where[] = '(' . implode(' OR ', $parts) . ')';
        }

        $cols = ['id'];
        if ($titleCol) $cols[] = $titleCol;
        if ($dateCol)  $cols[] = $dateCol;
        if ($hasStatus) $cols[] = 'status';
        if ($hasPublicId) $cols[] = 'public_id';

        $select = implode(', ', array_map(fn($c) => "`$c`", array_unique($cols)));

        $sql = "SELECT $select FROM `$table` WHERE " . implode(' AND ', $where) . " ORDER BY `id` DESC LIMIT 300";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $documents = $st->fetchAll(PDO::FETCH_ASSOC);

        $title = 'Customer • Documentos';
        $view  = dirname(__DIR__) . '/Views/customer/documents.php';
        require $view;
    }

    /* ---------------- CUSTOMER: VIEW DOCUMENT ---------------- */

    public static function documentView(PDO $pdo, int $id): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) {
            http_response_code(401);
            exit('Sessão inválida.');
        }

        $table = self::documentsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de documentos.'); }

        $linkCol = self::documentsLinkCol($pdo, $table);
        if (!$linkCol) { http_response_code(500); exit("Tabela `$table` sem coluna de ligação ao user."); }

        $where = ["id = :id", "`$linkCol` = :uid"];
        $params = [':id' => $id, ':uid' => $userId];

        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);
        if ($tenantId > 0 && self::hasColumn($pdo, $table, 'tenant_id')) {
            $where[] = "tenant_id = :tid";
            $params[':tid'] = $tenantId;
        }

        $st = $pdo->prepare("SELECT * FROM `$table` WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $st->execute($params);
        $doc = $st->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { http_response_code(404); exit('Documento não encontrado.'); }


        $contentCol = self::documentsContentCol($pdo, $table);

        $title = 'Customer • Ver Documento';
        $view  = dirname(__DIR__) . '/Views/customer/document_view.php';
        require $view;
    }

    /* ---------------- API: SAVE / LOAD / DELETE / ENSURE PUBLIC ID ---------------- */

    public static function apiSalvarDocumento(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        header('Content-Type: application/json; charset=utf-8');

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Não autorizado']); return; }

        $table = self::documentsTable($pdo);
        if (!$table) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Sem tabela documents/documentos']); return; }

        $linkCol = self::documentsLinkCol($pdo, $table);
        if (!$linkCol) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Tabela sem coluna de dono']); return; }

        $hasTenantId = self::hasColumn($pdo, $table, 'tenant_id');
        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);

        $titleCol   = self::documentsTitleCol($pdo, $table) ?? 'title';
        $contentCol = self::documentsContentCol($pdo, $table);
        $configsCol = self::documentsConfigsCol($pdo, $table);
        $hasPublicId = self::hasColumn($pdo, $table, 'public_id');

        if (!$contentCol) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Tabela sem content/conteudo']); return; }

        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];

        $titulo  = trim((string)($data['title'] ?? $data['titulo'] ?? 'Documento sem título'));
        $conteudo = (string)($data['content'] ?? $data['conteudo'] ?? '');
        $configs  = (string)($data['configs'] ?? '{}');

        $docId = $data['document_id'] ?? $data['documento_id'] ?? null;
        $docId = ($docId !== null && $docId !== '') ? (int)$docId : null;

        try {
            if ($docId) {
                // UPDATE (garante dono)
                $sets = ["`$titleCol` = :t", "`$contentCol` = :c"]; 
                $params = [':t' => $titulo, ':c' => $conteudo, ':id' => $docId, ':uid' => $userId];

                if ($configsCol) { $sets[] = "`$configsCol` = :cfg"; $params[':cfg'] = $configs; }
                if (self::hasColumn($pdo, $table, 'updated_at')) $sets[] = "`updated_at` = NOW()";

                // se public_id existir e estiver vazio, gera agora
                $generatedPublicId = null;
                if ($hasPublicId) {
                    $generatedPublicId = self::generatePublicIdIfMissing($pdo, $table, $linkCol, $docId, $userId, $tenantId, $hasTenantId);
                }

                $where = ["id = :id", "`$linkCol` = :uid"]; 
                if ($tenantId > 0 && $hasTenantId) { $where[] = "tenant_id = :tid"; $params[':tid'] = $tenantId; }

                $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE " . implode(' AND ', $where);
                $st = $pdo->prepare($sql);
                $st->execute($params);

                echo json_encode([
                    'success' => true,
                    'ok' => true,
                    'documento_id' => $docId,
                    'id' => $docId,
                    'public_id' => $generatedPublicId,
                ]);
                return;
            }

            // INSERT (sempre gera public_id se coluna existir)
            $publicId = $hasPublicId ? self::generateUniquePublicId($pdo, $table) : null;

            $cols = ["`$linkCol`", "`$titleCol`", "`$contentCol`"];
            $vals = [":uid", ":t", ":c"]; 
            $params = [':uid' => $userId, ':t' => $titulo, ':c' => $conteudo];

            if ($tenantId > 0 && $hasTenantId) { $cols[] = "`tenant_id`"; $vals[] = ":tid"; $params[':tid'] = $tenantId; }
            if ($configsCol) { $cols[] = "`$configsCol`"; $vals[] = ":cfg"; $params[':cfg'] = $configs; }
            if ($publicId !== null) { $cols[] = "`public_id`"; $vals[] = ":pid"; $params[':pid'] = $publicId; }
            if (self::hasColumn($pdo, $table, 'created_at')) { $cols[] = "`created_at`"; $vals[] = "NOW()"; }
            if (self::hasColumn($pdo, $table, 'updated_at')) { $cols[] = "`updated_at`"; $vals[] = "NOW()"; }

            $sql = "INSERT INTO `$table` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ")";
            $st = $pdo->prepare($sql);
            $st->execute($params);

            $newId = (int)$pdo->lastInsertId();

            echo json_encode([
                'success' => true,
                'ok' => true,
                'documento_id' => $newId,
                'id' => $newId,
                'public_id' => $publicId,
            ]);
        } catch (\Throwable $e) {
            error_log('apiSalvarDocumento: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success'=>false,'ok'=>false,'message'=>'Erro no banco de dados']);
        }
    }

    public static function apiCarregarDocumento(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        header('Content-Type: application/json; charset=utf-8');

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Não autorizado']); return; }

        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['success'=>false,'message'=>'ID inválido']); return; }

        $table = self::documentsTable($pdo);
        if (!$table) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Sem tabela documents/documentos']); return; }

        $linkCol = self::documentsLinkCol($pdo, $table);
        if (!$linkCol) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Tabela sem coluna de dono']); return; }

        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);
        $hasTenantId = self::hasColumn($pdo, $table, 'tenant_id');

        $where = ["id = :id", "`$linkCol` = :uid"]; 
        $params = [':id'=>$id, ':uid'=>$userId];
        if ($tenantId > 0 && $hasTenantId) { $where[] = "tenant_id = :tid"; $params[':tid'] = $tenantId; }

        $st = $pdo->prepare("SELECT * FROM `$table` WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $st->execute($params);
        $doc = $st->fetch(PDO::FETCH_ASSOC);

        if (!$doc) { http_response_code(404); echo json_encode(['success'=>false,'message'=>'Documento não encontrado']); return; }


        $contentCol = self::documentsContentCol($pdo, $table);
        if ($contentCol && isset($doc[$contentCol])) {
            $doc[$contentCol] = self::normalizeUploadUrlsHtml((string)$doc[$contentCol]);
            // Normaliza chaves comuns para o frontend (doc.conteudo / doc.content)
            $doc['conteudo'] = $doc[$contentCol];
            $doc['content']  = $doc[$contentCol];
        }

        echo json_encode(['success'=>true, 'ok'=>true, 'documento'=>$doc, 'doc'=>$doc, 'document'=>$doc]);
    }

    public static function apiExcluirDocumento(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        header('Content-Type: application/json; charset=utf-8');

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Não autorizado']); return; }

        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($data['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['success'=>false,'message'=>'ID inválido']); return; }

        $table = self::documentsTable($pdo);
        if (!$table) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Sem tabela documents/documentos']); return; }

        $linkCol = self::documentsLinkCol($pdo, $table);
        if (!$linkCol) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Tabela sem coluna de dono']); return; }

        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);
        $hasTenantId = self::hasColumn($pdo, $table, 'tenant_id');

        $where = ["id = :id", "`$linkCol` = :uid"]; 
        $params = [':id'=>$id, ':uid'=>$userId];
        if ($tenantId > 0 && $hasTenantId) { $where[] = "tenant_id = :tid"; $params[':tid'] = $tenantId; }

        try {
            $st = $pdo->prepare("DELETE FROM `$table` WHERE " . implode(' AND ', $where));
            $st->execute($params);
            echo json_encode(['success'=>true,'ok'=>true]);
        } catch (\Throwable $e) {
            error_log('apiExcluirDocumento: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success'=>false,'ok'=>false,'message'=>'Erro no banco de dados']);
        }
    }

    public static function apiEnsurePublicId(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        header('Content-Type: application/json; charset=utf-8');

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId <= 0) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Não autorizado']); return; }

        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $id = (int)($data['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) { http_response_code(400); echo json_encode(['success'=>false,'message'=>'ID inválido']); return; }

        $table = self::documentsTable($pdo);
        if (!$table || !self::hasColumn($pdo, $table, 'public_id')) {
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Tabela sem public_id']);
            return;
        }

        $linkCol = self::documentsLinkCol($pdo, $table);
        if (!$linkCol) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Tabela sem coluna de dono']); return; }

        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);
        $hasTenantId = self::hasColumn($pdo, $table, 'tenant_id');

        $where = ["id = :id", "`$linkCol` = :uid"]; 
        $params = [':id'=>$id, ':uid'=>$userId];
        if ($tenantId > 0 && $hasTenantId) { $where[] = "tenant_id = :tid"; $params[':tid'] = $tenantId; }

        $st = $pdo->prepare("SELECT public_id FROM `$table` WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $st->execute($params);
        $publicId = (string)($st->fetchColumn() ?: '');

        if ($publicId !== '') {
            echo json_encode(['success'=>true,'ok'=>true,'public_id'=>$publicId]);
            return;
        }

        $publicId = self::generateUniquePublicId($pdo, $table);

        // update somente se ainda estiver vazio
        $where2 = $where;
        $sql = "UPDATE `$table` SET public_id = :pid WHERE " . implode(' AND ', $where2) . " AND (public_id IS NULL OR public_id = '')";
        $params2 = $params;
        $params2[':pid'] = $publicId;

        $up = $pdo->prepare($sql);
        $up->execute($params2);

        echo json_encode(['success'=>true,'ok'=>true,'public_id'=>$publicId]);
    }


    public static function apiListMyDocuments(PDO $pdo): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        header('Content-Type: application/json; charset=utf-8');

        $userId = (int)($_SESSION['user_id'] ?? 0);
        $tenantId = (int)($_SESSION['tenant_id'] ?? 0);

        if ($userId <= 0) {
            http_response_code(401);
            echo json_encode(['success'=>false,'message'=>'Sessão inválida']);
            return;
        }

        $table = self::documentsTable($pdo);
        if (!$table) {
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Tabela de documentos não encontrada']);
            return;
        }

        $linkCol  = self::documentsLinkCol($pdo, $table);
        $titleCol = self::documentsTitleCol($pdo, $table);

        if (!$linkCol) {
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Tabela sem coluna de ligação ao user']);
            return;
        }

        $where = ["`$linkCol` = :uid"];
        $params = [':uid' => $userId];

        // tenant opcional
        if ($tenantId > 0 && self::hasColumn($pdo, $table, 'tenant_id')) {
            $where[] = "`tenant_id` = :tid";
            $params[':tid'] = $tenantId;
        }

        $cols = ["id"];
        // normaliza: sempre devolve title
        $selectParts = ["`id`"];
        if ($titleCol) {
            $selectParts[] = "`$titleCol` AS `title`";
        } else {
            $selectParts[] = "'' AS `title`";
        }

        if (self::hasColumn($pdo, $table, 'public_id')) {
            $selectParts[] = "`public_id`";
        }

        // datas
        if (self::hasColumn($pdo, $table, 'updated_at')) $selectParts[] = "`updated_at`";
        if (self::hasColumn($pdo, $table, 'created_at')) $selectParts[] = "`created_at`";

        $order = self::hasColumn($pdo, $table, 'updated_at') ? "`updated_at` DESC" : "`id` DESC";

        $sql = "SELECT " . implode(", ", $selectParts) . " FROM `$table`
                WHERE " . implode(" AND ", $where) . "
                ORDER BY $order
                LIMIT 300";

        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $docs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
            echo json_encode(['success'=>true,'documents'=>$docs]);
        } catch (\Throwable $e) {
            error_log('apiListMyDocuments: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Erro ao listar']);
        }
    }

    /* ---------------- PUBLIC VIEW (by public_id) ---------------- */

    public static function publicView(PDO $pdo, string $publicId): void
    {
        $publicId = trim($publicId);
        if ($publicId === '') { http_response_code(404); exit('Documento não encontrado.'); }

        $table = self::documentsTable($pdo);
        if (!$table || !self::hasColumn($pdo, $table, 'public_id')) {
            http_response_code(404);
            exit('Documento não encontrado.');
        }

        // Busca por public_id (não exige sessão)
        $st = $pdo->prepare("SELECT * FROM `$table` WHERE public_id = :pid LIMIT 1");
        $st->execute([':pid' => $publicId]);
        $doc = $st->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { http_response_code(404); exit('Documento não encontrado.'); }

        // Render público simples (sem editor)
        $titleCol   = self::documentsTitleCol($pdo, $table) ?? 'title';
        $contentCol = self::documentsContentCol($pdo, $table) ?? 'content';
        $configsCol = self::documentsConfigsCol($pdo, $table);

        $titulo = (string)($doc[$titleCol] ?? 'Documento');
        $conteudo = (string)($doc[$contentCol] ?? '');
        $configs = $configsCol ? (string)($doc[$configsCol] ?? '{}') : '{}';
        $cfg = json_decode($configs, true);
        if (!is_array($cfg)) $cfg = [];

        $corTitulo = (string)($cfg['corTitulo'] ?? $cfg['titleColor'] ?? '#6366f1');
        $tamTitulo = (int)($cfg['tamanhoTitulo'] ?? $cfg['titleSize'] ?? 36);

        $safeTitle = htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8');

        echo "<!doctype html>\n";
        echo "<html lang=\"pt\">\n<head>\n<meta charset=\"utf-8\">\n";
        echo "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">\n";
        echo "<title>{$safeTitle}</title>\n";
        echo "<style>\n";
        echo ":root{--bg:#f8fafc;--text:#1e293b;--shadow:0 4px 12px rgba(0,0,0,.08);--r:16px;}\n";
        echo "body{font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial; background:var(--bg); color:var(--text); margin:0; padding:18px;}\n";
        echo ".wrap{max-width:900px; margin:0 auto;}\n";
        echo ".card{background:#fff; border-radius:var(--r); box-shadow:var(--shadow); padding:18px;}\n";
        echo ".title{margin:0 0 12px 0; color:" . htmlspecialchars($corTitulo, ENT_QUOTES, 'UTF-8') . "; font-size:" . max(16, $tamTitulo) . "px;}\n";
        echo ".content{display:flex; flex-direction:column; gap:18px;}\n";
        echo "img,video{max-width:100%; border-radius:12px;}\n";
        echo "audio{width:100%;}\n";
        echo "</style>\n</head><body>\n<div class=\"wrap\">\n";
        echo "<div class=\"card\">\n<h1 class=\"title\">{$safeTitle}</h1>\n";
        echo "<div class=\"content\">{$conteudo}</div>\n</div>\n</div>\n";
        echo "<script>document.querySelectorAll('[contenteditable]').forEach(el=>el.removeAttribute('contenteditable'));</script>\n";
        echo "</body></html>";
    }

    /* ---------------- internal helpers ---------------- */

    private static function documentsTable(PDO $pdo): ?string
    {
        $prefixedDocs = self::table('documents');
        $prefixedDocumentos = self::table('documentos');

        if (self::tableExists($pdo, $prefixedDocs)) return $prefixedDocs;
        if (self::tableExists($pdo, $prefixedDocumentos)) return $prefixedDocumentos;
        return null;
    }

    private static function documentsLinkCol(PDO $pdo, string $table): ?string
    {
        // $table já vem com prefixo, então as mesmas candidatas funcionam
        $cands = (strpos($table, 'documents') !== false)
            ? ['owner_user_id','user_id','owner_id']
            : ['usuario_id','user_id','owner_user_id'];

        foreach ($cands as $c) if (self::hasColumn($pdo, $table, $c)) return $c;
        return null;
    }

    private static function documentsTitleCol(PDO $pdo, string $table): ?string
    {
        $cands = (strpos($table, 'documents') !== false)
            ? ['title','titulo','name']
            : ['titulo','title','name'];

        foreach ($cands as $c) if (self::hasColumn($pdo, $table, $c)) return $c;
        return null;
    }

    private static function documentsContentCol(PDO $pdo, string $table): ?string
    {
        // adiciona 'descricao' para compatibilidade com esquemas que usam esse nome
        foreach (['content','conteudo','descricao','body','html','text'] as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function documentsConfigsCol(PDO $pdo, string $table): ?string
    {
        foreach (['configs','config','settings','options'] as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function documentsDateCol(PDO $pdo, string $table): ?string
    {
        foreach (['created_at','data_criacao','created','data','created_on','createdOn','updated_at'] as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        $sql = "SELECT 1 FROM information_schema.tables
                WHERE table_schema = DATABASE() AND table_name = :t LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute([':t' => $table]);
        return (bool)$st->fetchColumn();
    }

    private static function hasColumn(PDO $pdo, string $table, string $col): bool
    {
        $sql = "SELECT 1 FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute([':t' => $table, ':c' => $col]);
        return (bool)$st->fetchColumn();
    }

    private static function generateUniquePublicId(PDO $pdo, string $table): string
    {
        // tenta algumas vezes em caso raro de colisão
        for ($i = 0; $i < 6; $i++) {
            $pid = bin2hex(random_bytes(16));
            try {
                // se existir índice unique, este SELECT evita colisão na maioria dos casos
                $st = $pdo->prepare("SELECT 1 FROM `$table` WHERE public_id = :pid LIMIT 1");
                $st->execute([':pid' => $pid]);
                if (!$st->fetchColumn()) return $pid;
            } catch (\Throwable $e) {
                // se der qualquer erro, ainda assim devolve um pid
                return $pid;
            }
        }
        return bin2hex(random_bytes(16));
    }

    private static function generatePublicIdIfMissing(PDO $pdo, string $table, string $linkCol, int $docId, int $userId, int $tenantId, bool $hasTenantId): ?string
    {
        if (!self::hasColumn($pdo, $table, 'public_id')) return null;

        $where = ["id = :id", "`$linkCol` = :uid"]; 
        $params = [':id' => $docId, ':uid' => $userId];
        if ($tenantId > 0 && $hasTenantId) { $where[] = "tenant_id = :tid"; $params[':tid'] = $tenantId; }

        $st = $pdo->prepare("SELECT public_id FROM `$table` WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $st->execute($params);
        $pid = (string)($st->fetchColumn() ?: '');
        if ($pid !== '') return $pid;

        $pid = self::generateUniquePublicId($pdo, $table);
        $params[':pid'] = $pid;

        $up = $pdo->prepare("UPDATE `$table` SET public_id = :pid WHERE " . implode(' AND ', $where) . " AND (public_id IS NULL OR public_id = '')");
        $up->execute($params);

        return $pid;
    }

    private static function normalizeUploadUrlsHtml(string $html): string
    {
        $base = function_exists('app_base') ? app_base() : '';
        $root = dirname(__DIR__, 2);
        $publicDir = $root . '/public';

        $cb = function (array $m) use ($publicDir, $base): string {
            $attr = $m[1]; $q = $m[2]; $url = $m[3];

            if (stripos($url, 'data:') === 0) return $m[0];

            $isAbs = (bool)preg_match('#^(https?:)?//#i', $url);
            $path = parse_url($url, PHP_URL_PATH) ?: $url;

            if (stripos($path, '/uploads/') === false && stripos($path, '/public/uploads/') === false) {
                return $m[0];
            }

            $file = basename($path);
            if ($file === '' || $file === '.' || $file === '..') return $m[0];

            // Só reescreve se o ficheiro existir localmente
            $fs1 = $publicDir . '/uploads/' . $file;
            $fs2 = $publicDir . '/public/uploads/' . $file;

            if (is_file($fs1) || is_file($fs2)) {
                $web = ($base !== '' ? $base : '') . '/uploads/' . $file;
                return $attr . '=' . $q . $web . $q;
            }

            // Se era URL absoluta externa e não existe localmente, não mexe
            if ($isAbs) return $m[0];

            return $m[0];
        };

        $out = preg_replace_callback('/\b(src|href|poster)=([\'"])([^\'"]+)\2/i', $cb, $html);
        return is_string($out) ? $out : $html;
    }
}