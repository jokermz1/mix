<?php
declare(strict_types=1);

namespace App\Controllers;

use PDO;

final class AdminController
{
    /**
     * Retorna o nome da tabela com o prefixo definido em DB_TABLE_PREFIX, se existir.
     */
    private static function table(string $name): string
    {
        $prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';
        return $prefix . $name;
    }

    /* ---------------- DASHBOARD (o teu) ---------------- */

    public static function dashboard(PDO $pdo): void
    {
        $counts = [
            'users'        => self::countTable($pdo, self::table('users')),
            'institutions' => self::countTableAny($pdo, array_map([self::class, 'table'], ['institutions', 'tenants'])),
            'documents'    => self::countTableAny($pdo, array_map([self::class, 'table'], ['documents', 'documentos'])),
            'activities'   => self::countTableAny($pdo, array_map([self::class, 'table'], ['audit_events', 'activities', 'admin_activities'])),
        ];

        $title = 'Admin • Dashboard';
        $view = dirname(__DIR__) . '/Views/admin/dashboard.php';
        if (!is_file($view)) {
            http_response_code(500);
            echo "View não encontrada: " . htmlspecialchars($view, ENT_QUOTES, 'UTF-8');
            return;
        }
        require $view;
    }

    private static function countTableAny(PDO $pdo, array $candidates): int
    {
        foreach ($candidates as $t) {
            if (self::tableExists($pdo, $t)) {
                return self::countTable($pdo, $t);
            }
        }
        return 0;
    }

    private static function tableExists(PDO $pdo, string $table): bool
    {
        $sql = "
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = :t
            LIMIT 1
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':t' => $table]);
        return (bool)$stmt->fetchColumn();
    }

    private static function countTable(PDO $pdo, string $table): int
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) return 0;
        return (int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }

    private static function existingColumns(PDO $pdo, string $table, array $wanted): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) return [];
        $sql = "
            SELECT column_name
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = :t
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':t' => $table]);
        $existing = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $existingLower = array_flip(array_map('strtolower', $existing));

        $out = [];
        foreach ($wanted as $c) {
            if (isset($existingLower[strtolower($c)])) $out[] = $c;
        }
        return $out;
    }

    /* ---------------- CSRF / Redirect helpers ---------------- */

    private static function csrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(16));
        }
        return (string)$_SESSION['_csrf'];
    }

    private static function csrfCheck(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        $tok = (string)($_POST['_csrf'] ?? '');
        if ($tok === '' || empty($_SESSION['_csrf']) || !hash_equals((string)$_SESSION['_csrf'], $tok)) {
            http_response_code(403);
            exit('CSRF inválido.');
        }
    }

    private static function redirect(string $path): void
    {
        $loc = $path;
        if (function_exists('app_path') && $path !== '') {
            if ($path[0] === '/') {
                $loc = app_path(ltrim($path, '/'));
            } elseif (!preg_match('#^https?://#i', $path)) {
                $loc = app_path($path);
            }
        }
        header('Location: ' . $loc);
        exit;
    }

    /* ---------------- USERS: LIST ---------------- */

    public static function users(PDO $pdo): void
    {
        $cols = self::existingColumns($pdo, self::table('users'), [
            'id', 'name', 'nome', 'email', 'role', 'tenant_id', 'status', 'created_at'
        ]);
        if (empty($cols)) {
            http_response_code(500);
            echo "Tabela users não existe ou sem colunas detectáveis.";
            return;
        }

        $select = implode(', ', array_map(fn($c) => "`$c`", $cols));
        $users = $pdo->query("SELECT $select FROM `" . self::table('users') . "` ORDER BY `id` DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);

        $title = 'Admin • Utilizadores';
        $csrf = self::csrfToken();
        $view = dirname(__DIR__) . '/Views/admin/users.php';
        require $view;
    }

    /* ---------------- USERS: CREATE (form + submit) ---------------- */

    public static function userCreateForm(PDO $pdo): void
    {
        $title = 'Admin • Criar Utilizador';
        $csrf = self::csrfToken();

        // defaults
        $user = [
            'id' => null,
            'name' => '',
            'email' => '',
            'role' => 'customer',
            'tenant_id' => '',
            'status' => 'active',
        ];
        $errors = [];

        $view = dirname(__DIR__) . '/Views/admin/user_form.php';
        require $view;
    }

    public static function userCreateSubmit(PDO $pdo): void
    {
        self::csrfCheck();

        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = trim((string)($_POST['role'] ?? 'customer'));
        $tenantId = trim((string)($_POST['tenant_id'] ?? ''));
        $status = trim((string)($_POST['status'] ?? 'active'));

        $errors = [];
        if ($name === '') $errors[] = 'Nome é obrigatório.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';
        if (strlen($password) < 6) $errors[] = 'Senha deve ter pelo menos 6 caracteres.';

        // evita email duplicado
        $st = $pdo->prepare("SELECT 1 FROM `" . self::table('users') . "` WHERE email = :e LIMIT 1");
        $st->execute([':e' => $email]);
        if ($st->fetchColumn()) $errors[] = 'Este email já existe.';

        if ($errors) {
            $title = 'Admin • Criar Utilizador';
            $csrf = self::csrfToken();
            $user = compact('name','email','role') + ['tenant_id'=>$tenantId,'status'=>$status,'id'=>null];
            $view = dirname(__DIR__) . '/Views/admin/user_form.php';
            require $view;
            return;
        }

        // detecta colunas reais
        $hasName = self::hasColumn($pdo, self::table('users'), 'name') || self::hasColumn($pdo, self::table('users'), 'nome');
        $nameCol = self::hasColumn($pdo, self::table('users'), 'name') ? 'name' : (self::hasColumn($pdo, self::table('users'), 'nome') ? 'nome' : null);

        $cols = ['email', 'password_hash'];
        $params = [':email'=>$email, ':ph'=>password_hash($password, PASSWORD_DEFAULT)];

        if ($nameCol) { $cols[] = $nameCol; $params[':name'] = $name; }
        if (self::hasColumn($pdo, self::table('users'), 'role')) { $cols[] = 'role'; $params[':role'] = $role; }
        if (self::hasColumn($pdo, self::table('users'), 'tenant_id')) { $cols[] = 'tenant_id'; $params[':tenant_id'] = ($tenantId === '' ? null : (int)$tenantId); }
        if (self::hasColumn($pdo, self::table('users'), 'status')) { $cols[] = 'status'; $params[':status'] = $status; }

        $placeholders = [];
        foreach ($cols as $c) {
            $placeholders[] = match($c) {
                'email' => ':email',
                'password_hash' => ':ph',
                $nameCol => ':name',
                'role' => ':role',
                'tenant_id' => ':tenant_id',
                'status' => ':status',
                default => ':' . $c
            };
        }

        $sql = "INSERT INTO `" . self::table('users') . "` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $placeholders) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        self::redirect('/admin/users.php');
    }

    /* ---------------- USERS: UPDATE (form + submit) ---------------- */

    public static function userEditForm(PDO $pdo, int $id): void
    {
        $stmt = $pdo->prepare("SELECT * FROM `" . self::table('users') . "` WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { http_response_code(404); exit('User não encontrado.'); }

        $title = 'Admin • Editar Utilizador';
        $csrf = self::csrfToken();
        $errors = [];

        // normaliza name/nome
        $user = [
            'id' => $row['id'] ?? $id,
            'name' => (string)($row['name'] ?? ($row['nome'] ?? '')),
            'email' => (string)($row['email'] ?? ''),
            'role' => (string)($row['role'] ?? 'customer'),
            'tenant_id' => (string)($row['tenant_id'] ?? ''),
            'status' => (string)($row['status'] ?? 'active'),
        ];

        $view = dirname(__DIR__) . '/Views/admin/user_form.php';
        require $view;
    }

    public static function userEditSubmit(PDO $pdo, int $id): void
    {
        self::csrfCheck();

        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? ''); // opcional
        $role = trim((string)($_POST['role'] ?? 'customer'));
        $tenantId = trim((string)($_POST['tenant_id'] ?? ''));
        $status = trim((string)($_POST['status'] ?? 'active'));

        $errors = [];
        if ($name === '') $errors[] = 'Nome é obrigatório.';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';

        // email duplicado (exceto o próprio)
        $st = $pdo->prepare("SELECT 1 FROM `" . self::table('users') . "` WHERE email = :e AND id <> :id LIMIT 1");
        $st->execute([':e' => $email, ':id' => $id]);
        if ($st->fetchColumn()) $errors[] = 'Este email já existe.';

        if ($errors) {
            $title = 'Admin • Editar Utilizador';
            $csrf = self::csrfToken();
            $user = ['id'=>$id,'name'=>$name,'email'=>$email,'role'=>$role,'tenant_id'=>$tenantId,'status'=>$status];
            $view = dirname(__DIR__) . '/Views/admin/user_form.php';
            require $view;
            return;
        }

        $sets = [];
        $params = [':id' => $id, ':email' => $email];

        $sets[] = "email = :email";

        $nameCol = self::hasColumn($pdo, self::table('users'), 'name') ? 'name' : (self::hasColumn($pdo, self::table('users'), 'nome') ? 'nome' : null);
        if ($nameCol) { $sets[] = "`$nameCol` = :name"; $params[':name'] = $name; }

        if (self::hasColumn($pdo, self::table('users'), 'role')) { $sets[] = "role = :role"; $params[':role'] = $role; }
        if (self::hasColumn($pdo, self::table('users'), 'tenant_id')) { $sets[] = "tenant_id = :tenant_id"; $params[':tenant_id'] = ($tenantId === '' ? null : (int)$tenantId); }
        if (self::hasColumn($pdo, self::table('users'), 'status')) { $sets[] = "status = :status"; $params[':status'] = $status; }

        if ($password !== '') {
            if (strlen($password) < 6) {
                $title = 'Admin • Editar Utilizador';
                $csrf = self::csrfToken();
                $user = ['id'=>$id,'name'=>$name,'email'=>$email,'role'=>$role,'tenant_id'=>$tenantId,'status'=>$status];
                $errors = ['Senha deve ter pelo menos 6 caracteres.'];
                $view = dirname(__DIR__) . '/Views/admin/user_form.php';
                require $view;
                return;
            }
            if (self::hasColumn($pdo, self::table('users'), 'password_hash')) {
                $sets[] = "password_hash = :ph";
                $params[':ph'] = password_hash($password, PASSWORD_DEFAULT);
            }
        }

        $sql = "UPDATE `" . self::table('users') . "` SET " . implode(', ', $sets) . " WHERE id = :id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        self::redirect('/admin/users.php');
    }

    /* ---------------- USERS: DELETE ---------------- */

    public static function userDelete(PDO $pdo, int $id): void
    {
        self::csrfCheck();

        // opcional: impedir apagar o próprio user logado
        $me = (int)($_SESSION['user_id'] ?? 0);
        if ($me === $id) {
            http_response_code(400);
            exit('Não pode apagar o utilizador logado.');
        }

        $stmt = $pdo->prepare("DELETE FROM `" . self::table('users') . "` WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);

        self::redirect('/admin/users.php');
    }

    /* ---------------- USER -> DOCUMENTS (página) ---------------- */

    public static function userDocuments(PDO $pdo, int $userId): void
    {
        // 1) Tenta tabela nova: documents.owner_user_id
        if (self::tableExists($pdo, self::table('documents'))) {
            $cols = self::existingColumns($pdo, self::table('documents'), [
                'id','tenant_id','owner_user_id','title','status','created_at','updated_at','public_id'
            ]);

            $linkCol = null;
            foreach (['owner_user_id','user_id','owner_id'] as $cand) {
                if (in_array($cand, $cols, true)) { $linkCol = $cand; break; }
            }

            if ($linkCol) {
                $select = implode(', ', array_map(fn($c) => "`$c`", $cols));
                $stmt = $pdo->prepare("SELECT $select FROM `" . self::table('documents') . "` WHERE `$linkCol` = :uid ORDER BY `id` DESC LIMIT 300");
                $stmt->execute([':uid' => $userId]);
                $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $title = 'Documentos do utilizador';
                $view = dirname(__DIR__) . '/Views/admin/user_documents.php';
                if (is_file($view)) { require $view; return; }

                // fallback simples
                header('Content-Type: text/html; charset=utf-8');
                echo "<h1>Documentos (documents)</h1>";
                echo "<pre>" . htmlspecialchars(print_r($documents, true), ENT_QUOTES, 'UTF-8') . "</pre>";
                return;
            }
        }

        // 2) Se não achou, tenta tabela legada: documentos.usuario_id
        if (self::tableExists($pdo, self::table('documentos'))) {
            $cols = self::existingColumns($pdo, self::table('documentos'), [
                'id','usuario_id','titulo','public_id','created_at','updated_at'
            ]);

            $linkCol = null;
            foreach (['usuario_id','user_id'] as $cand) {
                if (in_array($cand, $cols, true)) { $linkCol = $cand; break; }
            }

            if ($linkCol) {
                $select = implode(', ', array_map(fn($c) => "`$c`", $cols));
                $stmt = $pdo->prepare("SELECT $select FROM `" . self::table('documentos') . "` WHERE `$linkCol` = :uid ORDER BY `id` DESC LIMIT 300");
                $stmt->execute([':uid' => $userId]);
                $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

                $title = 'Documentos do utilizador (legado)';
                $view = dirname(__DIR__) . '/Views/admin/user_documents.php';
                if (is_file($view)) { require $view; return; }

                header('Content-Type: text/html; charset=utf-8');
                echo "<h1>Documentos (documentos - legado)</h1>";
                echo "<pre>" . htmlspecialchars(print_r($documents, true), ENT_QUOTES, 'UTF-8') . "</pre>";
                return;
            }
        }

        http_response_code(500);
        echo "Não encontrei coluna de vínculo ao user (owner_user_id/usuario_id) nas tabelas `documents`/`documentos`.";
    }

    private static function hasColumn(PDO $pdo, string $table, string $col): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) return false;
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $col)) return false;

        $sql = "
            SELECT 1
            FROM information_schema.columns
            WHERE table_schema = DATABASE()
              AND table_name = :t
              AND column_name = :c
            LIMIT 1
        ";
        $st = $pdo->prepare($sql);
        $st->execute([':t'=>$table, ':c'=>$col]);
        return (bool)$st->fetchColumn();
    }

    /* ---------------- INSTITUTIONS: resolve table + column helpers ---------------- */

    private static function institutionsTable(PDO $pdo): ?string
    {
        $prefixedInstitutions = self::table('institutions');
        $prefixedTenants = self::table('tenants');
        if (self::tableExists($pdo, $prefixedInstitutions)) return $prefixedInstitutions;
        if (self::tableExists($pdo, $prefixedTenants)) return $prefixedTenants;
        return null;
    }

    /**
     * Retorna o primeiro nome de coluna existente dentro de candidatos.
     * Ex: pickColumn($pdo,'institutions',['name','nome','title'])
     */
    private static function pickColumn(PDO $pdo, string $table, array $candidates): ?string
    {
        foreach ($candidates as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function slugify(string $s): string
    {
        $s = trim(mb_strtolower($s, 'UTF-8'));
        $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s) ?? $s;
        $s = trim($s, '-');
        $s = preg_replace('/-+/', '-', $s) ?? $s;
        return $s === '' ? 'instituicao' : $s;
    }

    /* ---------------- INSTITUTIONS: LIST ---------------- */

    public static function institutions(PDO $pdo): void
    {
        $table = self::institutionsTable($pdo);
        if (!$table) {
            http_response_code(500);
            exit('Não existe tabela `institutions` nem `tenants` no DB.');
        }

        // escolhe um conjunto "provável" de colunas e filtra pelas existentes
        $cols = self::existingColumns($pdo, $table, [
            'id', 'name', 'nome', 'title', 'display_name', 'slug',
            'email', 'phone', 'telefone', 'status', 'active',
            'created_at', 'updated_at'
        ]);

        if (empty($cols)) {
            http_response_code(500);
            exit("Tabela `$table` existe, mas não consegui detectar colunas.");
        }

        $select = implode(', ', array_map(fn($c) => "`$c`", $cols));
        $rows = $pdo->query("SELECT $select FROM `$table` ORDER BY `id` DESC LIMIT 500")
                    ->fetchAll(PDO::FETCH_ASSOC);

        $title = 'Admin • Instituições';
        $csrf  = self::csrfToken();
        $view  = dirname(__DIR__) . '/Views/admin/institutions.php';
        require $view;
    }

    /* ---------------- INSTITUTIONS: CREATE (form + submit) ---------------- */

    public static function institutionCreateForm(PDO $pdo): void
    {
        $table = self::institutionsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de instituições.'); }

        $title = 'Admin • Criar Instituição';
        $csrf  = self::csrfToken();
        $errors = [];

        $inst = [
            'id' => null,
            'name' => '',
            'slug' => '',
            'email' => '',
            'phone' => '',
            'status' => 'active',
        ];

        $view = dirname(__DIR__) . '/Views/admin/institution_form.php';
        require $view;
    }

    public static function institutionCreateSubmit(PDO $pdo): void
    {
        self::csrfCheck();

        $table = self::institutionsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de instituições.'); }

        $name   = trim((string)($_POST['name'] ?? ''));
        $slug   = trim((string)($_POST['slug'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $phone  = trim((string)($_POST['phone'] ?? ''));
        $status = trim((string)($_POST['status'] ?? 'active'));

        $errors = [];
        if ($name === '') $errors[] = 'Nome é obrigatório.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';

        // define colunas reais de destino
        $nameCol  = self::pickColumn($pdo, $table, ['name','nome','title','display_name']);
        $slugCol  = self::pickColumn($pdo, $table, ['slug']);
        $emailCol = self::pickColumn($pdo, $table, ['email']);
        $phoneCol = self::pickColumn($pdo, $table, ['phone','telefone']);
        $statusCol= self::pickColumn($pdo, $table, ['status','active']);

        if (!$nameCol) $errors[] = "Tabela `$table` não tem coluna de nome (name/nome/title/display_name).";

        // slug automático se houver coluna slug
        if ($slugCol) {
            if ($slug === '') $slug = self::slugify($name);
        } else {
            $slug = ''; // não existe no DB
        }

        // evita slug duplicado (se a coluna existir)
        if ($slugCol && $slug !== '') {
            $st = $pdo->prepare("SELECT 1 FROM `$table` WHERE `$slugCol` = :s LIMIT 1");
            $st->execute([':s' => $slug]);
            if ($st->fetchColumn()) $errors[] = 'Este slug já existe.';
        }

        if ($errors) {
            $title = 'Admin • Criar Instituição';
            $csrf  = self::csrfToken();
            $inst  = compact('name','slug','email','phone','status') + ['id'=>null];
            $view  = dirname(__DIR__) . '/Views/admin/institution_form.php';
            require $view;
            return;
        }

        $cols = [];
        $params = [];

        // nome
        $cols[] = $nameCol;
        $params[':name'] = $name;

        // slug
        if ($slugCol) {
            $cols[] = $slugCol;
            $params[':slug'] = $slug;
        }

        // email
        if ($emailCol) {
            $cols[] = $emailCol;
            $params[':email'] = ($email === '' ? null : $email);
        }

        // phone
        if ($phoneCol) {
            $cols[] = $phoneCol;
            $params[':phone'] = ($phone === '' ? null : $phone);
        }

        // status/active
        if ($statusCol) {
            $cols[] = $statusCol;
            // se for boolean "active", normaliza
            if ($statusCol === 'active') {
                $params[':status'] = ($status === 'active' || $status === '1' || $status === 'true') ? 1 : 0;
            } else {
                $params[':status'] = $status;
            }
        }

        $ph = [];
        foreach ($cols as $c) {
            $ph[] = match($c) {
                $nameCol => ':name',
                $slugCol => ':slug',
                $emailCol => ':email',
                $phoneCol => ':phone',
                $statusCol => ':status',
                default => ':' . $c
            };
        }

        $sql = "INSERT INTO `$table` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $ph) . ")";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        self::redirect('/admin/institutions.php');
    }

    /* ---------------- INSTITUTIONS: UPDATE (form + submit) ---------------- */

    public static function institutionEditForm(PDO $pdo, int $id): void
    {
        $table = self::institutionsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de instituições.'); }

        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { http_response_code(404); exit('Instituição não encontrada.'); }

        $nameCol  = self::pickColumn($pdo, $table, ['name','nome','title','display_name']);
        $slugCol  = self::pickColumn($pdo, $table, ['slug']);
        $emailCol = self::pickColumn($pdo, $table, ['email']);
        $phoneCol = self::pickColumn($pdo, $table, ['phone','telefone']);
        $statusCol= self::pickColumn($pdo, $table, ['status','active']);

        $inst = [
            'id' => $row['id'] ?? $id,
            'name' => (string)($nameCol ? ($row[$nameCol] ?? '') : ''),
            'slug' => (string)($slugCol ? ($row[$slugCol] ?? '') : ''),
            'email' => (string)($emailCol ? ($row[$emailCol] ?? '') : ''),
            'phone' => (string)($phoneCol ? ($row[$phoneCol] ?? '') : ''),
            'status' => (string)($statusCol ? ($row[$statusCol] ?? 'active') : 'active'),
        ];

        // se active for 0/1, transforma para active/inactive
        if ($statusCol === 'active') {
            $inst['status'] = ((int)($row['active'] ?? 1) === 1) ? 'active' : 'inactive';
        }

        $title = 'Admin • Editar Instituição';
        $csrf  = self::csrfToken();
        $errors = [];

        $view = dirname(__DIR__) . '/Views/admin/institution_form.php';
        require $view;
    }

    public static function institutionEditSubmit(PDO $pdo, int $id): void
    {
        self::csrfCheck();

        $table = self::institutionsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de instituições.'); }

        $name   = trim((string)($_POST['name'] ?? ''));
        $slug   = trim((string)($_POST['slug'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $phone  = trim((string)($_POST['phone'] ?? ''));
        $status = trim((string)($_POST['status'] ?? 'active'));

        $errors = [];
        if ($name === '') $errors[] = 'Nome é obrigatório.';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email inválido.';

        $nameCol  = self::pickColumn($pdo, $table, ['name','nome','title','display_name']);
        $slugCol  = self::pickColumn($pdo, $table, ['slug']);
        $emailCol = self::pickColumn($pdo, $table, ['email']);
        $phoneCol = self::pickColumn($pdo, $table, ['phone','telefone']);
        $statusCol= self::pickColumn($pdo, $table, ['status','active']);

        if (!$nameCol) $errors[] = "Tabela `$table` não tem coluna de nome (name/nome/title/display_name).";

        if ($slugCol) {
            if ($slug === '') $slug = self::slugify($name);

            $st = $pdo->prepare("SELECT 1 FROM `$table` WHERE `$slugCol` = :s AND id <> :id LIMIT 1");
            $st->execute([':s' => $slug, ':id' => $id]);
            if ($st->fetchColumn()) $errors[] = 'Este slug já existe.';
        } else {
            $slug = '';
        }

        if ($errors) {
            $title = 'Admin • Editar Instituição';
            $csrf  = self::csrfToken();
            $inst  = compact('name','slug','email','phone','status') + ['id'=>$id];
            $view  = dirname(__DIR__) . '/Views/admin/institution_form.php';
            require $view;
            return;
        }

        $sets = [];
        $params = [':id' => $id];

        $sets[] = "`$nameCol` = :name";
        $params[':name'] = $name;

        if ($slugCol) { $sets[] = "`$slugCol` = :slug"; $params[':slug'] = $slug; }
        if ($emailCol) { $sets[] = "`$emailCol` = :email"; $params[':email'] = ($email === '' ? null : $email); }
        if ($phoneCol) { $sets[] = "`$phoneCol` = :phone"; $params[':phone'] = ($phone === '' ? null : $phone); }

        if ($statusCol) {
            if ($statusCol === 'active') {
                $sets[] = "`active` = :status";
                $params[':status'] = ($status === 'active' || $status === '1' || $status === 'true') ? 1 : 0;
            } else {
                $sets[] = "`$statusCol` = :status";
                $params[':status'] = $status;
            }
        }

        $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE id = :id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        self::redirect('/admin/institutions.php');
    }

    /* ---------------- INSTITUTIONS: DELETE ---------------- */

    public static function institutionDelete(PDO $pdo, int $id): void
    {
        self::csrfCheck();

        $table = self::institutionsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de instituições.'); }

        $stmt = $pdo->prepare("DELETE FROM `$table` WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);

        self::redirect('/admin/institutions.php');
    }

    /* ---------------- DOCUMENTS: helpers ---------------- */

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
        // coluna que liga documento -> user
        // detecta se é tabela de "documentos" (português) ou "documents" (inglês) pelo nome retornado
        if (strpos($table, 'documentos') !== false) {
            $cands = ['usuario_id', 'user_id', 'owner_user_id'];
        } else {
            $cands = ['owner_user_id', 'user_id', 'owner_id'];
        }

        foreach ($cands as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function documentsTitleCol(PDO $pdo, string $table): ?string
    {
        if (strpos($table, 'documentos') !== false) {
            $cands = ['titulo', 'title', 'name'];
        } else {
            $cands = ['title', 'titulo', 'name'];
        }

        foreach ($cands as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function documentsDateCol(PDO $pdo, string $table): ?string
    {
        $cands = ['created_at','data_criacao','created','data','createdOn','created_on'];
        foreach ($cands as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    private static function documentsPublicIdCol(PDO $pdo, string $table): ?string
    {
        foreach (['public_id','uuid','publicId'] as $c) {
            if (self::hasColumn($pdo, $table, $c)) return $c;
        }
        return null;
    }

    /* ---------------- DOCUMENTS: LIST + FILTERS ---------------- */

    public static function documents(PDO $pdo): void
    {
        $table = self::documentsTable($pdo);
        if (!$table) {
            http_response_code(500);
            exit('Não existe tabela `documents` nem `documentos` no DB.');
        }

        $linkCol   = self::documentsLinkCol($pdo, $table);
        $titleCol  = self::documentsTitleCol($pdo, $table);
        $dateCol   = self::documentsDateCol($pdo, $table);
        $publicCol = self::documentsPublicIdCol($pdo, $table);

        // filtros
        $q        = trim((string)($_GET['q'] ?? ''));
        $userId   = (int)($_GET['user_id'] ?? 0);
        $dateFrom = trim((string)($_GET['from'] ?? '')); // YYYY-MM-DD
        $dateTo   = trim((string)($_GET['to'] ?? ''));   // YYYY-MM-DD

        // lista de users para dropdown (se existir)
        $users = [];
        if (self::tableExists($pdo, self::table('users'))) {
            $uCols = self::existingColumns($pdo, self::table('users'), ['id','name','display_name','email']);
            $sel = implode(', ', array_map(fn($c)=>"`$c`", $uCols));
            $users = $pdo->query("SELECT $sel FROM `" . self::table('users') . "` ORDER BY id DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
        }

        // colunas principais a mostrar
        $cols = self::existingColumns($pdo, $table, [
            'id',
            $publicCol ?? '',
            $linkCol ?? '',
            $titleCol ?? '',
            'status',
            $dateCol ?? '',
            'updated_at',
            'tenant_id'
        ]);
        $cols = array_values(array_filter($cols, fn($c)=>$c !== ''));

        if (empty($cols)) {
            http_response_code(500);
            exit("Tabela `$table` existe, mas não consegui detectar colunas para listar.");
        }

        $select = implode(', ', array_map(fn($c)=>"`$c`", $cols));

        $where = [];
        $params = [];

        if ($userId > 0 && $linkCol) {
            $where[] = "`$linkCol` = :uid";
            $params[':uid'] = $userId;
        }

        if ($dateFrom !== '' && $dateCol) {
            $where[] = "DATE(`$dateCol`) >= :df";
            $params[':df'] = $dateFrom;
        }
        if ($dateTo !== '' && $dateCol) {
            $where[] = "DATE(`$dateCol`) <= :dt";
            $params[':dt'] = $dateTo;
        }

        if ($q !== '') {
            $parts = [];

            // procurar por id numérico
            if (ctype_digit($q)) {
                $parts[] = "`id` = :qid";
                $params[':qid'] = (int)$q;
            }

            if ($titleCol) {
                $parts[] = "`$titleCol` LIKE :q";
            }
            if ($publicCol) {
                $parts[] = "`$publicCol` LIKE :q";
            }

            if ($titleCol || $publicCol) {
                $params[':q'] = '%' . $q . '%';
            }

            if ($parts) {
                $where[] = '(' . implode(' OR ', $parts) . ')';
            }
        }

        $sql = "SELECT $select FROM `$table`";
        if ($where) $sql .= " WHERE " . implode(' AND ', $where);
        $sql .= " ORDER BY `id` DESC LIMIT 500";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $title = 'Admin • Documentos';
        $csrf  = self::csrfToken();

        $view = dirname(__DIR__) . '/Views/admin/documents.php';
        require $view;
    }

    /* ---------------- DOCUMENTS: VIEW ---------------- */

    public static function documentView(PDO $pdo, int $id): void
    {
        $table = self::documentsTable($pdo);
        if (!$table) { http_response_code(500); exit('Sem tabela de documentos.'); }

        $stmt = $pdo->prepare("SELECT * FROM `$table` WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        $doc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$doc) { http_response_code(404); exit('Documento não encontrado.'); }

        // tenta achar uma coluna de “conteúdo”
        $contentCol = null;
        foreach (['content','body','html','text','conteudo','texto','json','data'] as $c) {
            if (array_key_exists($c, $doc)) { $contentCol = $c; break; }
        }

        $title = 'Admin • Ver Documento';
        $view = dirname(__DIR__) . '/Views/admin/document_view.php';
        require $view;
    }
}