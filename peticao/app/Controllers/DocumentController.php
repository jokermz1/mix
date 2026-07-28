<?php
// /app/Controllers/DocumentController.php
declare(strict_types=1);

require_once __DIR__ . '/../init.php';

class DocumentController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    public static function save(array $data): array
    {
        $pdo = $GLOBALS['pdo'];

        $userId = $_SESSION['user_id'] ?? null;
        if (!$sess) return ['ok'=>false,'status'=>401,'error'=>'NÃ£o autorizado'];

        $userId = (int)$sess['id'];
        $role = (string)$sess['role'];
        $tenantId = $sess['tenant_id'] !== null ? (int)$sess['tenant_id'] : null;

        $id = isset($data['documento_id']) ? (int)$data['documento_id'] : null;
        $title = trim((string)($data['titulo'] ?? 'Documento sem tÃ­tulo'));
        $content = (string)($data['conteudo'] ?? '');
        $configs = $data['configs'] ?? [];

        if (!is_string($configs)) $configs = json_encode($configs, JSON_UNESCAPED_UNICODE);
        json_decode($configs);
        if (json_last_error() !== JSON_ERROR_NONE) $configs = '{}';

        // fallback tenant (se vier null)
        if ($tenantId === null) {
            $st = $pdo->prepare("SELECT tenant_id FROM " . self::table('users') . " WHERE id=? LIMIT 1");
            $st->execute([$userId]);
            $t = $st->fetchColumn();
            $tenantId = ($t !== false && $t !== null) ? (int)$t : null;
        }

        if ($id) {
            // update com ACL
            if ($role === 'admin') {
                $st = $pdo->prepare("UPDATE " . self::table('documents') . " SET title=?, content=?, configs=?, updated_at=NOW()
                                     WHERE id=? AND status <> 'deleted'");
                $st->execute([$title, $content, $configs, $id]);
            } elseif (in_array($role, ['institution_admin','institution_manager'], true)) {
                $st = $pdo->prepare("UPDATE " . self::table('documents') . " SET title=?, content=?, configs=?, updated_at=NOW()
                                     WHERE id=? AND tenant_id=? AND status <> 'deleted'");
                $st->execute([$title, $content, $configs, $id, $tenantId]);
            } else {
                $st = $pdo->prepare("UPDATE " . self::table('documents') . " SET title=?, content=?, configs=?, updated_at=NOW()
                                     WHERE id=? AND owner_user_id=? AND status <> 'deleted'");
                $st->execute([$title, $content, $configs, $id, $userId]);
            }

            if ($st->rowCount() < 1) return ['ok'=>false,'status'=>404,'error'=>'Documento nÃ£o encontrado ou sem permissÃ£o'];

            audit_event($tenantId, $userId, 'doc.update', 'documents', $id, ['title'=>$title]);
            return ['ok'=>true,'data'=>['documento_id'=>$id]];
        }

        // create
        $publicId = bin2hex(random_bytes(16));
        $st = $pdo->prepare("INSERT INTO " . self::table('documents') . " (tenant_id, owner_user_id, title, content, configs, public_id, status)
                             VALUES (?,?,?,?,?,?, 'active')");
        $st->execute([$tenantId, $userId, $title, $content, $configs, $publicId]);
        $newId = (int)$pdo->lastInsertId();

        audit_event($tenantId, $userId, 'doc.create', 'documents', $newId, ['title'=>$title,'public_id'=>$publicId]);

        return ['ok'=>true,'data'=>['documento_id'=>$newId,'public_id'=>$publicId]];
    }

    public static function get(int $id): array
    {
        $pdo = $GLOBALS['pdo'];
        $userId = $_SESSION['user_id'] ?? null;
        if (!$sess) return ['ok'=>false,'status'=>401,'error'=>'NÃ£o autorizado'];

        $userId = (int)$sess['id'];
        $role = (string)$sess['role'];
        $tenantId = $sess['tenant_id'] !== null ? (int)$sess['tenant_id'] : null;

        if ($tenantId === null) {
            $st = $pdo->prepare("SELECT tenant_id FROM " . self::table('users') . " WHERE id=? LIMIT 1");
            $st->execute([$userId]);
            $t = $st->fetchColumn();
            $tenantId = ($t !== false && $t !== null) ? (int)$t : null;
        }

        if ($role === 'admin') {
            $st = $pdo->prepare("SELECT * FROM " . self::table('documents') . " WHERE id=? AND status <> 'deleted' LIMIT 1");
            $st->execute([$id]);
        } elseif (in_array($role, ['institution_admin','institution_manager'], true)) {
            $st = $pdo->prepare("SELECT * FROM " . self::table('documents') . " WHERE id=? AND tenant_id=? AND status <> 'deleted' LIMIT 1");
            $st->execute([$id, $tenantId]);
        } else {
            $st = $pdo->prepare("SELECT * FROM " . self::table('documents') . " WHERE id=? AND owner_user_id=? AND status <> 'deleted' LIMIT 1");
            $st->execute([$id, $userId]);
        }

        $doc = $st->fetch();
        if (!$doc) return ['ok'=>false,'status'=>404,'error'=>'Documento nÃ£o encontrado'];

        return ['ok'=>true,'data'=>$doc];
    }

    public static function delete(int $id): array
    {
        $pdo = $GLOBALS['pdo'];
        $userId = $_SESSION['user_id'] ?? null;
        if (!$sess) return ['ok'=>false,'status'=>401,'error'=>'NÃ£o autorizado'];

        $userId = (int)$sess['id'];
        $role = (string)$sess['role'];
        $tenantId = $sess['tenant_id'] !== null ? (int)$sess['tenant_id'] : null;

        if ($tenantId === null) {
            $st = $pdo->prepare("SELECT tenant_id FROM " . self::table('users') . " WHERE id=? LIMIT 1");
            $st->execute([$userId]);
            $t = $st->fetchColumn();
            $tenantId = ($t !== false && $t !== null) ? (int)$t : null;
        }

        if ($role === 'admin') {
            $st = $pdo->prepare("UPDATE " . self::table('documents') . " SET status='deleted', updated_at=NOW() WHERE id=? AND status <> 'deleted'");
            $st->execute([$id]);
        } elseif (in_array($role, ['institution_admin','institution_manager'], true)) {
            $st = $pdo->prepare("UPDATE " . self::table('documents') . " SET status='deleted', updated_at=NOW() WHERE id=? AND tenant_id=? AND status <> 'deleted'");
            $st->execute([$id, $tenantId]);
        } else {
            $st = $pdo->prepare("UPDATE " . self::table('documents') . " SET status='deleted', updated_at=NOW() WHERE id=? AND owner_user_id=? AND status <> 'deleted'");
            $st->execute([$id, $userId]);
        }

        if ($st->rowCount() < 1) return ['ok'=>false,'status'=>404,'error'=>'Documento nÃ£o encontrado ou sem permissÃ£o'];

        audit_event($tenantId, $userId, 'doc.delete', 'documents', $id, []);
        return ['ok'=>true];
    }
}