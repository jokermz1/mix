<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class PublicResponseController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    private static function normalizeReturn(string $return, string $fallback): string
    {
        $r = trim($return);
        if ($r === '' || $r[0] !== '/' || str_starts_with($r, '//')) {
            return $fallback;
        }
        return $r;
    }

    private static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_set_cookie_params([
                'path' => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure' => false,
            ]);
            session_start();
        }
    }

    private static function ensureTables(PDO $pdo): void
    {
        $publicUsersTable = self::table('public_users');
        $responsesTable = self::table('petition_responses');

        // public users
        $pdo->exec("CREATE TABLE IF NOT EXISTS `$publicUsersTable` (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // responses (inclui updated_at para marcar edições)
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

        // Se a tabela já existia sem updated_at, adiciona
        try {
            $st = $pdo->prepare("
                SELECT 1
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = :t
                  AND COLUMN_NAME = 'updated_at'
                LIMIT 1
            ");
            $st->execute([':t' => $responsesTable]);
            $has = (bool)$st->fetchColumn();

            if (!$has) {
                // MySQL 5.7 não tem ADD COLUMN IF NOT EXISTS, então tentamos e ignoramos erro de coluna existente
                $pdo->exec("ALTER TABLE `$responsesTable` ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at");
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }

    public static function apiCreateResponse(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);
        header('Content-Type: application/json; charset=utf-8');

        $publicUserId = (int)($_SESSION['public_user_id'] ?? 0);
        if ($publicUserId <= 0) {
            http_response_code(401);
            echo json_encode(['success'=>false,'message'=>'Entre para responder.']);
            return;
        }

        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $publicId = trim((string)($data['public_id'] ?? ''));
        $message  = trim((string)($data['message'] ?? ''));

        if ($publicId === '' || $message === '') {
            http_response_code(400);
            echo json_encode(['success'=>false,'message'=>'public_id e mensagem são obrigatórios.']);
            return;
        }

        $table = self::documentsTableWithPublicId($pdo);
        if (!$table) {
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Documentos sem public_id.']);
            return;
        }

        $docId = self::resolveDocumentIdByPublicId($pdo, $table, $publicId);
        if ($docId <= 0) {
            http_response_code(404);
            echo json_encode(['success'=>false,'message'=>'Documento público não encontrado.']);
            return;
        }

        $responsesTable = self::table('petition_responses');
        try {
            $ins = $pdo->prepare("INSERT INTO `$responsesTable` (document_id, public_user_id, message) VALUES (:d,:u,:m)");
            $ins->execute([':d'=>$docId, ':u'=>$publicUserId, ':m'=>$message]);
            echo json_encode(['success'=>true]);
        } catch (\Throwable $e) {
            error_log('apiCreateResponse: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Erro ao guardar resposta.']);
        }
    }

    public static function apiUpdateResponse(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);
        header('Content-Type: application/json; charset=utf-8');

        $publicUserId = (int)($_SESSION['public_user_id'] ?? 0);
        if ($publicUserId <= 0) {
            http_response_code(401);
            echo json_encode(['success'=>false,'message'=>'Entre para editar sua resposta.']);
            return;
        }

        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $publicId   = trim((string)($data['public_id'] ?? ''));
        $responseId = (int)($data['response_id'] ?? 0);
        $message    = trim((string)($data['message'] ?? ''));

        if ($publicId === '' || $responseId <= 0 || $message === '') {
            http_response_code(400);
            echo json_encode(['success'=>false,'message'=>'public_id, response_id e message são obrigatórios.']);
            return;
        }

        $table = self::documentsTableWithPublicId($pdo);
        if (!$table) {
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Documentos sem public_id.']);
            return;
        }

        $docId = self::resolveDocumentIdByPublicId($pdo, $table, $publicId);
        if ($docId <= 0) {
            http_response_code(404);
            echo json_encode(['success'=>false,'message'=>'Documento público não encontrado.']);
            return;
        }

        $responsesTable = self::table('petition_responses');
        // garante que a resposta pertence a esse documento e ao usuário logado
        $st = $pdo->prepare("SELECT public_user_id FROM `$responsesTable` WHERE id = :rid AND document_id = :doc LIMIT 1");
        $st->execute([':rid'=>$responseId, ':doc'=>$docId]);
        $ownerId = (int)($st->fetchColumn() ?: 0);

        if ($ownerId <= 0) {
            http_response_code(404);
            echo json_encode(['success'=>false,'message'=>'Resposta não encontrada.']);
            return;
        }
        if ($ownerId !== $publicUserId) {
            http_response_code(403);
            echo json_encode(['success'=>false,'message'=>'Você só pode editar suas próprias respostas.']);
            return;
        }

        try {
            $up = $pdo->prepare("UPDATE `$responsesTable` SET message = :m, updated_at = NOW()
                                 WHERE id = :rid AND document_id = :doc AND public_user_id = :uid");
            $up->execute([':m'=>$message, ':rid'=>$responseId, ':doc'=>$docId, ':uid'=>$publicUserId]);
            echo json_encode(['success'=>true]);
        } catch (\Throwable $e) {
            error_log('apiUpdateResponse: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Erro ao atualizar resposta.']);
        }
    }

    public static function apiDeleteResponse(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);
        header('Content-Type: application/json; charset=utf-8');

        $publicUserId = (int)($_SESSION['public_user_id'] ?? 0);
        if ($publicUserId <= 0) {
            http_response_code(401);
            echo json_encode(['success'=>false,'message'=>'Entre para eliminar sua resposta.']);
            return;
        }

        $data = json_decode((string)file_get_contents('php://input'), true) ?: [];
        $publicId   = trim((string)($data['public_id'] ?? ''));
        $responseId = (int)($data['response_id'] ?? 0);

        if ($publicId === '' || $responseId <= 0) {
            http_response_code(400);
            echo json_encode(['success'=>false,'message'=>'public_id e response_id são obrigatórios.']);
            return;
        }

        $table = self::documentsTableWithPublicId($pdo);
        if (!$table) {
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Documentos sem public_id.']);
            return;
        }

        $docId = self::resolveDocumentIdByPublicId($pdo, $table, $publicId);
        if ($docId <= 0) {
            http_response_code(404);
            echo json_encode(['success'=>false,'message'=>'Documento público não encontrado.']);
            return;
        }

        $responsesTable = self::table('petition_responses');
        $st = $pdo->prepare("SELECT public_user_id FROM `$responsesTable` WHERE id = :rid AND document_id = :doc LIMIT 1");
        $st->execute([':rid'=>$responseId, ':doc'=>$docId]);
        $ownerId = (int)($st->fetchColumn() ?: 0);

        if ($ownerId <= 0) {
            http_response_code(404);
            echo json_encode(['success'=>false,'message'=>'Resposta não encontrada.']);
            return;
        }
        if ($ownerId !== $publicUserId) {
            http_response_code(403);
            echo json_encode(['success'=>false,'message'=>'Você só pode eliminar suas próprias respostas.']);
            return;
        }

        try {
            $del = $pdo->prepare("DELETE FROM `$responsesTable` WHERE id = :rid AND document_id = :doc AND public_user_id = :uid");
            $del->execute([':rid'=>$responseId, ':doc'=>$docId, ':uid'=>$publicUserId]);
            echo json_encode(['success'=>true]);
        } catch (\Throwable $e) {
            error_log('apiDeleteResponse: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success'=>false,'message'=>'Erro ao eliminar resposta.']);
        }
    }

    private static function resolveDocumentIdByPublicId(PDO $pdo, string $table, string $publicId): int
    {
        $st = $pdo->prepare("SELECT id FROM `$table` WHERE public_id = :pid LIMIT 1");
        $st->execute([':pid'=>$publicId]);
        return (int)($st->fetchColumn() ?: 0);
    }

    private static function documentsTableWithPublicId(PDO $pdo): ?string
    {
        foreach (['documents', 'documentos'] as $t) {
            $prefixedTable = self::table($t);
            if (!self::tableExists($pdo, $prefixedTable)) continue;
            if (self::hasColumn($pdo, $prefixedTable, 'public_id')) return $prefixedTable;
        }
        return null;
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
            return (bool)($st && $st->fetchColumn());
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function hasColumn(PDO $pdo, string $table, string $col): bool
    {
        try {
            $st = $pdo->prepare("
                SELECT 1
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = :t
                  AND COLUMN_NAME = :c
                LIMIT 1
            ");
            $st->execute([':t' => $table, ':c' => $col]);
            return (bool)$st->fetchColumn();
        } catch (\Throwable $e) {
            try {
                $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE :c");
                $st->execute([':c'=>$col]);
                return (bool)$st->fetch(PDO::FETCH_ASSOC);
            } catch (\Throwable $e2) {
                return false;
            }
        }
    }

    /* =======================
       Pages (respond portal)
       ======================= */

    private static function baseUrl(): string
    {
        return function_exists('app_base') ? app_base() : '';
    }

    /** @return array{0:int,1:string} */
    private static function requirePublicUser(): array
    {
        self::startSession();
        $uid = (int)($_SESSION['public_user_id'] ?? 0);
        $name = (string)($_SESSION['public_user_name'] ?? $_SESSION['name'] ?? 'Respondente');

        if ($uid <= 0) {
            $baseUrl = self::baseUrl();
            $next = urlencode((string)($_SERVER['REQUEST_URI'] ?? ($baseUrl . '/respond/')));
            header("Location: {$baseUrl}/respond/login.php?return={$next}");
            exit;
        }
        return [$uid, $name];
    }

    private static function firstDocCol(PDO $pdo, string $table, array $candidates): ?string
    {
        foreach ($candidates as $c) {
            if (self::hasColumn($pdo, $table, (string)$c)) return (string)$c;
        }
        return null;
    }

    public static function dashboard(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);
        [$uid, $name] = self::requirePublicUser();

        $baseUrl = self::baseUrl();
        $docsTable = self::documentsTableWithPublicId($pdo);
        $responsesTable = self::table('petition_responses');

        $rows = [];
        $stats = ['responses' => 0, 'petitions' => 0];

        if ($docsTable) {
            $titleCol = self::firstDocCol($pdo, $docsTable, ['title','titulo','name']) ?? 'id';

            $sql = "
                SELECT
                    r.id AS response_id,
                    r.message,
                    r.created_at,
                    r.updated_at,
                    d.id AS document_id,
                    d.public_id,
                    d.`$titleCol` AS doc_title
                FROM `$responsesTable` r
                JOIN `$docsTable` d ON d.id = r.document_id
                WHERE r.public_user_id = :uid
                ORDER BY COALESCE(r.updated_at, r.created_at) DESC, r.id DESC
                LIMIT 500
            ";
            $st = $pdo->prepare($sql);
            $st->execute([':uid' => $uid]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $stats['responses'] = count($rows);
            $uniq = [];
            foreach ($rows as $r) {
                if (!empty($r['public_id'])) $uniq[(string)$r['public_id']] = true;
            }
            $stats['petitions'] = count($uniq);
        }

        $title = 'Responder • Dashboard';
        $view = dirname(__DIR__) . '/Views/respond/dashboard.php';
        require $view;
    }

    public static function peticao(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);
        [$uid, $name] = self::requirePublicUser();

        $baseUrl = self::baseUrl();
        $pid = trim((string)($_GET['pid'] ?? ''));
        if ($pid === '') {
            header("Location: {$baseUrl}/respond/dashboard.php");
            exit;
        }

        $docsTable = self::documentsTableWithPublicId($pdo);
        if (!$docsTable) {
            http_response_code(500);
            echo 'Tabela de documentos não possui public_id.';
            return;
        }

        $docId = self::resolveDocumentIdByPublicId($pdo, $docsTable, $pid);
        if ($docId <= 0) {
            http_response_code(404);
            echo 'Petição não encontrada.';
            return;
        }

        $titleCol   = self::firstDocCol($pdo, $docsTable, ['title','titulo','name']);
        $contentCol = self::firstDocCol($pdo, $docsTable, ['content','conteudo','body','html','texto']);

        $cols = ["id", "public_id"];
        if ($titleCol)   $cols[] = "`$titleCol` AS title";
        if ($contentCol) $cols[] = "`$contentCol` AS content";

        $st = $pdo->prepare("SELECT " . implode(", ", $cols) . " FROM `$docsTable` WHERE id = :id LIMIT 1");
        $st->execute([':id' => $docId]);
        $doc = $st->fetch(PDO::FETCH_ASSOC) ?: [];

        $responsesTable = self::table('petition_responses');
        // resposta existente (assumimos 1 por documento por usuário)
        $rs = $pdo->prepare("
            SELECT id, message, created_at, updated_at
            FROM `$responsesTable`
            WHERE document_id = :doc AND public_user_id = :uid
            ORDER BY COALESCE(updated_at, created_at) DESC, id DESC
            LIMIT 1
        ");
        $rs->execute([':doc' => $docId, ':uid' => $uid]);
        $myResponse = $rs->fetch(PDO::FETCH_ASSOC) ?: null;

        $ok  = (string)($_GET['ok'] ?? '');
        $err = (string)($_GET['err'] ?? '');

        $title = 'Responder • Petição';
        $view = dirname(__DIR__) . '/Views/respond/peticao.php';
        require $view;
    }

    public static function submitPeticao(PDO $pdo): void
    {
        self::startSession();
        self::ensureTables($pdo);
        [$uid, $name] = self::requirePublicUser();

        $baseUrl = self::baseUrl();
        $pid = trim((string)($_POST['pid'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));
        $fallbackReturn = $baseUrl . '/respond/dashboard.php';
        $return = self::normalizeReturn((string)($_POST['return'] ?? $_POST['next'] ?? ''), $fallbackReturn);

        if ($pid === '' || $message === '') {
            $q = http_build_query(['pid' => $pid, 'err' => 'Preencha a resposta.', 'return' => $return]);
            header("Location: {$baseUrl}/respond/peticao.php?$q");
            exit;
        }

        $docsTable = self::documentsTableWithPublicId($pdo);
        if (!$docsTable) {
            $q = http_build_query(['pid' => $pid, 'err' => 'Documentos sem public_id.', 'return' => $return]);
            header("Location: {$baseUrl}/respond/peticao.php?$q");
            exit;
        }

        $docId = self::resolveDocumentIdByPublicId($pdo, $docsTable, $pid);
        if ($docId <= 0) {
            $q = http_build_query(['pid' => $pid, 'err' => 'Petição não encontrada.', 'return' => $return]);
            header("Location: {$baseUrl}/respond/peticao.php?$q");
            exit;
        }

        $responsesTable = self::table('petition_responses');
        try {
            // 1 resposta por documento por usuário (upsert)
            $q = $pdo->prepare("SELECT id FROM `$responsesTable` WHERE document_id = :d AND public_user_id = :u LIMIT 1");
            $q->execute([':d' => $docId, ':u' => $uid]);
            $rid = (int)($q->fetchColumn() ?: 0);

            if ($rid > 0) {
                $st = $pdo->prepare("
                    UPDATE `$responsesTable`
                    SET message = :m, updated_at = NOW()
                    WHERE id = :id AND document_id = :d AND public_user_id = :u
                    LIMIT 1
                ");
                $st->execute([':m' => $message, ':id' => $rid, ':d' => $docId, ':u' => $uid]);
            } else {
                $st = $pdo->prepare("
                    INSERT INTO `$responsesTable` (document_id, public_user_id, message, created_at, updated_at)
                    VALUES (:d, :u, :m, NOW(), NOW())
                ");
                $st->execute([':d' => $docId, ':u' => $uid, ':m' => $message]);
            }

            header("Location: {$return}");
            exit;
        } catch (\Throwable $e) {
            error_log('submitPeticao: ' . $e->getMessage());
            $qq = http_build_query(['pid' => $pid, 'err' => 'Falha ao salvar resposta.']);
            header("Location: {$baseUrl}/respond/peticao.php?$qq");
            exit;
        }
    }
}