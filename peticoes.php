<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

session_start();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/peticoes_helpers.php';

if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit();
}

if (!function_exists('e')) {
    function e(?string $string): string
    {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

function limparTextoPost(string $campo): string
{
    return trim((string) ($_POST[$campo] ?? ''));
}

function categoriaPost(): ?string
{
    $categoria = limparTextoPost('categoria');
    return $categoria !== '' ? $categoria : null;
}

function registrarAcaoModelo(PDO $db, int $usuario_id, string $acao, int $modelo_id): void
{
    if (function_exists('registrarLog')) {
        registrarLog($db, $usuario_id, $acao, 'modelos_peticao', $modelo_id);
    }
}

function parametrosAcessoModelo(int $id, int $usuario_id, bool $is_admin): array
{
    return $is_admin ? [$id] : [$id, $usuario_id];
}

function condicaoAcessoModelo(bool $is_admin, string $alias = ''): string
{
    $prefixo = $alias !== '' ? $alias . '.' : '';
    return $is_admin ? "{$prefixo}id = ?" : "{$prefixo}id = ? AND {$prefixo}usuario_id = ?";
}

function buscarModeloPermitido(PDO $db, int $id, int $usuario_id, bool $is_admin): ?array
{
    $stmt = $db->prepare("SELECT * FROM modelos_peticao WHERE " . condicaoAcessoModelo($is_admin));
    $stmt->execute(parametrosAcessoModelo($id, $usuario_id, $is_admin));
    $modelo = $stmt->fetch(PDO::FETCH_ASSOC);

    return $modelo ?: null;
}

$db = Database::getConnection();
$usuario_id = (int) $_SESSION['usuario_id'];
$nivel = $_SESSION['nivel_acesso'] ?? $_SESSION['usuario_nivel'] ?? 'usuario';
$is_admin = in_array($nivel, ['admin', 'superadmin'], true);
$msg = $_GET['msg'] ?? '';
$error = '';

try {
    garantirEstruturaModelosPeticao($db);
} catch (Throwable $e) {
    $error = 'Erro ao preparar a tabela de peticoes: ' . $e->getMessage();
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $titulo = limparTextoPost('titulo');
        $conteudo = sanitizarConteudoPeticao((string) ($_POST['conteudo'] ?? ''));

        if ($titulo === '' || textoVisivelPeticao($conteudo) === '') {
            $error = 'Titulo e conteudo sao obrigatorios.';
        } else {
            $arquivo = null;
            try {
                $arquivo = processarUploadPeticao('arquivo');
                $stmt = $db->prepare(
                    "INSERT INTO modelos_peticao
                        (public_id, titulo, categoria, conteudo, usuario_id, escritorio_id, arquivo_nome_original, arquivo_caminho, arquivo_mime, arquivo_tamanho)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    gerarPublicIdPeticao($db),
                    $titulo,
                    categoriaPost(),
                    $conteudo,
                    $usuario_id,
                    $arquivo['arquivo_nome_original'] ?? null,
                    $arquivo['arquivo_caminho'] ?? null,
                    $arquivo['arquivo_mime'] ?? null,
                    $arquivo['arquivo_tamanho'] ?? null,
                ]);

                registrarAcaoModelo($db, $usuario_id, 'adicionar_modelo', (int) $db->lastInsertId());
                header('Location: peticoes.php?msg=criado');
                exit();
            } catch (Throwable $e) {
                if ($arquivo && !empty($arquivo['arquivo_caminho'])) {
                    removerArquivoPeticao($arquivo['arquivo_caminho']);
                }
                $error = 'Erro ao criar modelo: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $titulo = limparTextoPost('titulo');
        $conteudo = sanitizarConteudoPeticao((string) ($_POST['conteudo'] ?? ''));

        if ($id <= 0 || $titulo === '' || textoVisivelPeticao($conteudo) === '') {
            $error = 'Titulo e conteudo sao obrigatorios.';
        } else {
            $arquivo = null;
            try {
                $modelo_antigo = buscarModeloPermitido($db, $id, $usuario_id, $is_admin);
                if (!$modelo_antigo) {
                    throw new RuntimeException('Modelo nao encontrado ou sem permissao.');
                }

                $arquivo = processarUploadPeticao('arquivo');
                $remover_arquivo = isset($_POST['remover_arquivo']);
                $sets = ['titulo = ?', 'categoria = ?', 'conteudo = ?', 'updated_at = NOW()'];
                $params = [$titulo, categoriaPost(), $conteudo];

                if ($arquivo || $remover_arquivo) {
                    $sets[] = 'arquivo_nome_original = ?';
                    $sets[] = 'arquivo_caminho = ?';
                    $sets[] = 'arquivo_mime = ?';
                    $sets[] = 'arquivo_tamanho = ?';
                    $params[] = $arquivo['arquivo_nome_original'] ?? null;
                    $params[] = $arquivo['arquivo_caminho'] ?? null;
                    $params[] = $arquivo['arquivo_mime'] ?? null;
                    $params[] = $arquivo['arquivo_tamanho'] ?? null;
                }

                $params = [...$params, ...parametrosAcessoModelo($id, $usuario_id, $is_admin)];
                $stmt = $db->prepare(
                    "UPDATE modelos_peticao
                     SET " . implode(', ', $sets) . "
                     WHERE " . condicaoAcessoModelo($is_admin)
                );
                $stmt->execute($params);

                if (($arquivo || $remover_arquivo) && !empty($modelo_antigo['arquivo_caminho'])) {
                    removerArquivoPeticao((string) $modelo_antigo['arquivo_caminho']);
                }

                registrarAcaoModelo($db, $usuario_id, 'editar_modelo', $id);
                header('Location: peticoes.php?msg=editado');
                exit();
            } catch (Throwable $e) {
                if ($arquivo && !empty($arquivo['arquivo_caminho'])) {
                    removerArquivoPeticao($arquivo['arquivo_caminho']);
                }
                $error = 'Erro ao editar modelo: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0) {
            try {
                $modelo_antigo = buscarModeloPermitido($db, $id, $usuario_id, $is_admin);
                if (!$modelo_antigo) {
                    throw new RuntimeException('Modelo nao encontrado ou sem permissao.');
                }

                $stmt = $db->prepare("DELETE FROM modelos_peticao WHERE " . condicaoAcessoModelo($is_admin));
                $stmt->execute(parametrosAcessoModelo($id, $usuario_id, $is_admin));

                if (!empty($modelo_antigo['arquivo_caminho'])) {
                    removerArquivoPeticao((string) $modelo_antigo['arquivo_caminho']);
                }

                registrarAcaoModelo($db, $usuario_id, 'excluir_modelo', $id);
                header('Location: peticoes.php?msg=excluido');
                exit();
            } catch (Throwable $e) {
                $error = 'Erro ao excluir modelo: ' . $e->getMessage();
            }
        }
    }

    if ($action === 'duplicate') {
        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0) {
            try {
                $original = buscarModeloPermitido($db, $id, $usuario_id, $is_admin);
                if (!$original) {
                    throw new RuntimeException('Modelo nao encontrado ou sem permissao.');
                }

                $arquivo = copiarArquivoPeticao($original);
                $stmt = $db->prepare(
                    "INSERT INTO modelos_peticao
                        (public_id, titulo, categoria, conteudo, usuario_id, arquivo_nome_original, arquivo_caminho, arquivo_mime, arquivo_tamanho)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([
                    gerarPublicIdPeticao($db),
                    $original['titulo'] . ' (Copia)',
                    $original['categoria'],
                    $original['conteudo'],
                    $usuario_id,
                    $arquivo['arquivo_nome_original'] ?? null,
                    $arquivo['arquivo_caminho'] ?? null,
                    $arquivo['arquivo_mime'] ?? null,
                    $arquivo['arquivo_tamanho'] ?? null,
                ]);

                registrarAcaoModelo($db, $usuario_id, 'duplicar_modelo', (int) $db->lastInsertId());
                header('Location: peticoes.php?msg=duplicado');
                exit();
            } catch (Throwable $e) {
                $error = 'Erro ao duplicar modelo: ' . $e->getMessage();
            }
        }
    }
}

$edit_modelo = null;
if (isset($_GET['edit'])) {
    $edit_modelo = buscarModeloPermitido($db, (int) $_GET['edit'], $usuario_id, $is_admin);
}

try {
    // Buscar modelos do escritório (todos os usuários do mesmo escritório)
    $where = $is_admin ? '1 = 1' : 'm.escritorio_id = (SELECT escritorio_id FROM usuarios WHERE id = ?)';
    $params = $is_admin ? [] : [$usuario_id];

    $stmt = $db->prepare(
        "SELECT m.*, u.nome AS usuario_nome
         FROM modelos_peticao m
         LEFT JOIN usuarios u ON m.usuario_id = u.id
         WHERE {$where}
         ORDER BY m.created_at DESC, m.id DESC"
    );
    $stmt->execute($params);
    $modelos = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $modelos = [];
    $error = 'Erro ao carregar modelos: ' . $e->getMessage();
}

try {
    $where = $is_admin ? "categoria IS NOT NULL AND categoria <> ''" : "usuario_id = ? AND categoria IS NOT NULL AND categoria <> ''";
    $params = $is_admin ? [] : [$usuario_id];
    $stmt = $db->prepare("SELECT DISTINCT categoria FROM modelos_peticao WHERE {$where} ORDER BY categoria");
    $stmt->execute($params);
    $categorias = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $categorias = [];
}

$stats = [
    'total' => count($modelos),
    'minhas' => 0,
    'categorias' => count($categorias),
];

foreach ($modelos as $modelo) {
    if ((int) ($modelo['usuario_id'] ?? 0) === $usuario_id) {
        $stats['minhas']++;
    }
}

$json_flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT;
$variaveis = ['{NOME_CLIENTE}', '{NUMERO_PROCESSO}', '{DATA_ATUAL}', '{NOME_ADVOGADO}', '{OAB_ADVOGADO}', '{NOME_JUIZ}', '{VALOR_CAUSA}', '{COMARCA}', '{VARA}'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modelos de Peticao - AdvSystem</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f3f4f6; color: #1f2937; }
        .main-content { margin-left: 280px; padding: 30px; min-height: 100vh; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap; margin-bottom: 25px; }
        .header h1 { display: flex; align-items: center; gap: 10px; font-size: 1.8rem; font-weight: 700; }
        .header h1 i { color: #667eea; }
        .badge-count { margin-left: 6px; padding: 4px 12px; border-radius: 20px; background: #e0e7ff; color: #4f46e5; font-size: 0.8rem; }
        .btn { padding: 10px 18px; border: none; border-radius: 12px; cursor: pointer; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s; text-decoration: none; font-size: 0.9rem; font-family: inherit; }
        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: #fff; box-shadow: 0 4px 12px rgba(102,126,234,0.28); }
        .btn-primary:hover { transform: translateY(-2px); }
        .btn-secondary { background: #e5e7eb; color: #374151; }
        .btn-secondary:hover { background: #d1d5db; }
        .btn-danger { background: #ef4444; color: #fff; }
        .btn-danger:hover { background: #dc2626; }
        .btn-warning { background: #f59e0b; color: #fff; }
        .btn-info { background: #3b82f6; color: #fff; }
        .btn-success { background: #10b981; color: #fff; }
        .btn-sm { padding: 7px 11px; font-size: 0.8rem; border-radius: 10px; }
        .message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; background: #d1fae5; color: #065f46; display: flex; align-items: center; gap: 10px; }
        .message.error { background: #fee2e2; color: #991b1b; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .stat-card { background: #fff; border-radius: 18px; padding: 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.08); }
        .stat-icon { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; margin-bottom: 12px; }
        .stat-icon.total { background: #e0e7ff; color: #4f46e5; }
        .stat-icon.minhas { background: #d1fae5; color: #059669; }
        .stat-icon.categorias { background: #fef3c7; color: #d97706; }
        .stat-value { font-size: 1.7rem; font-weight: 700; }
        .stat-label { color: #6b7280; font-size: 0.85rem; margin-top: 4px; }
        .filters-bar { background: #fff; padding: 15px 20px; border-radius: 16px; margin-bottom: 24px; display: flex; gap: 14px; flex-wrap: wrap; align-items: center; box-shadow: 0 1px 3px rgba(0,0,0,0.08); }
        .filters-bar input, .filters-bar select { padding: 9px 14px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 0.9rem; min-width: 200px; font-family: inherit; }
        .filters-bar input:focus, .filters-bar select:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .modelos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 20px; }
        .card { background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: all 0.25s; }
        .card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }
        .card-header { padding: 18px 20px; background: #f8fafc; border-bottom: 1px solid #e5e7eb; }
        .card-title { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; font-weight: 700; font-size: 1.05rem; }
        .card-id { margin-top: 8px; color: #6b7280; font-size: 0.78rem; font-family: monospace; word-break: break-all; }
        .categoria-badge, .file-badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 20px; background: #e0e7ff; color: #4f46e5; font-size: 0.75rem; font-weight: 700; }
        .file-badge { background: #d1fae5; color: #047857; margin-top: 10px; text-decoration: none; }
        .card-body { padding: 20px; }
        .preview { background: #f9fafb; padding: 13px; border-radius: 12px; min-height: 92px; max-height: 150px; overflow: hidden; color: #4b5563; font-size: 0.88rem; line-height: 1.55; white-space: pre-wrap; }
        .info-row { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 14px; color: #6b7280; font-size: 0.82rem; }
        .info-row i { color: #667eea; }
        .card-footer { padding: 15px 20px; background: #f9fafb; border-top: 1px solid #e5e7eb; display: flex; justify-content: flex-end; gap: 9px; flex-wrap: wrap; }
        .card-footer form { display: inline; }
        .empty-state { text-align: center; padding: 60px 20px; background: #fff; border-radius: 20px; }
        .empty-state i { font-size: 4rem; color: #d1d5db; margin-bottom: 18px; }
        .modal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.52); align-items: center; justify-content: center; z-index: 2000; padding: 20px; }
        .modal.active { display: flex; }
        .modal-content { background: #fff; border-radius: 24px; width: 100%; max-width: 820px; max-height: 92vh; overflow-y: auto; box-shadow: 0 25px 80px rgba(0,0,0,0.2); }
        .modal-content.large { max-width: 980px; }
        .modal-header { padding: 20px 24px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background: linear-gradient(135deg, #667eea, #764ba2); color: #fff; border-radius: 24px 24px 0 0; }
        .modal-header h3 { font-size: 1.15rem; display: flex; align-items: center; gap: 9px; }
        .modal-close { background: none; border: none; color: #fff; font-size: 1.55rem; cursor: pointer; text-decoration: none; line-height: 1; }
        .modal-body { padding: 24px; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; margin-bottom: 6px; font-weight: 700; font-size: 0.86rem; color: #374151; }
        .form-group input { width: 100%; padding: 11px 14px; border: 2px solid #e5e7eb; border-radius: 12px; font-size: 0.92rem; font-family: inherit; transition: all 0.2s; }
        .form-group input:focus, .rich-editor:focus { outline: none; border-color: #667eea; box-shadow: 0 0 0 3px rgba(102,126,234,0.1); }
        .editor-toolbar { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px; border: 2px solid #e5e7eb; border-bottom: 0; border-radius: 12px 12px 0 0; background: #f8fafc; }
        .tool-btn { width: 34px; height: 34px; border-radius: 9px; border: 1px solid #d1d5db; background: #fff; color: #374151; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
        .tool-btn:hover { background: #eef2ff; color: #4f46e5; border-color: #c7d2fe; }
        .tool-separator { width: 1px; min-height: 34px; background: #e5e7eb; margin: 0 4px; }
        .rich-editor { min-height: 300px; max-height: 52vh; overflow-y: auto; padding: 16px; border: 2px solid #e5e7eb; border-radius: 0 0 12px 12px; background: #fff; font-size: 0.94rem; line-height: 1.65; }
        .rich-editor:empty::before { content: attr(data-placeholder); color: #9ca3af; }
        .variables-help { padding: 14px; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 14px; margin-bottom: 18px; }
        .variables-help h4 { font-size: 0.88rem; margin-bottom: 10px; color: #374151; }
        .variable { border: none; background: #e0e7ff; color: #4f46e5; border-radius: 20px; padding: 5px 10px; font-size: 0.76rem; font-weight: 700; margin: 0 6px 8px 0; cursor: pointer; font-family: inherit; }
        .variable:hover { background: #c7d2fe; }
        .file-current { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px; color: #4b5563; font-size: 0.86rem; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .file-current a { color: #2563eb; text-decoration: none; font-weight: 700; }
        .check-inline { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; }
        .form-actions { display: flex; gap: 12px; justify-content: flex-end; margin-top: 22px; padding-top: 16px; border-top: 1px solid #e5e7eb; flex-wrap: wrap; }
        .preview-full { color: #374151; line-height: 1.65; word-break: break-word; }
        .preview-full p, .preview-full div { margin-bottom: 0.75rem; }
        .preview-variable { color: #4f46e5; font-weight: 700; }
        @media (max-width: 1024px) { .main-content { margin-left: 80px; } }
        @media (max-width: 768px) {
            .main-content { margin-left: 0; padding: 15px; }
            .modelos-grid { grid-template-columns: 1fr; }
            .form-row { grid-template-columns: 1fr; }
            .filters-bar input, .filters-bar select { width: 100%; min-width: 0; }
            .card-footer { justify-content: stretch; }
            .card-footer .btn, .card-footer form, .card-footer form button { width: 100%; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-content">
        <div class="header">
            <h1>
                <i class="fas fa-file-alt"></i>
                Modelos de Peticao
                <span class="badge-count"><?= count($modelos) ?> total</span>
            </h1>
            <button class="btn btn-primary" type="button" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Novo Modelo
            </button>
        </div>

        <?php if ($msg === 'criado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Modelo criado com sucesso!</div>
        <?php elseif ($msg === 'editado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Modelo atualizado!</div>
        <?php elseif ($msg === 'excluido'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Modelo excluido!</div>
        <?php elseif ($msg === 'duplicado'): ?>
            <div class="message"><i class="fas fa-check-circle"></i> Modelo duplicado!</div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error"><i class="fas fa-exclamation-triangle"></i> <?= e($error) ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon total"><i class="fas fa-database"></i></div>
                <div class="stat-value"><?= (int) $stats['total'] ?></div>
                <div class="stat-label">Total de Modelos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon minhas"><i class="fas fa-user"></i></div>
                <div class="stat-value"><?= (int) $stats['minhas'] ?></div>
                <div class="stat-label">Meus Modelos</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon categorias"><i class="fas fa-tags"></i></div>
                <div class="stat-value"><?= (int) $stats['categorias'] ?></div>
                <div class="stat-label">Categorias</div>
            </div>
        </div>

        <div class="filters-bar">
            <i class="fas fa-search" style="color:#9ca3af;"></i>
            <input type="text" id="filterSearch" placeholder="Buscar por titulo, categoria ou conteudo...">
            <select id="filterCategoria">
                <option value="">Todas as categorias</option>
                <?php foreach ($categorias as $categoria): ?>
                    <option value="<?= e($categoria) ?>"><?= e($categoria) ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($is_admin): ?>
                <select id="filterAutor">
                    <option value="">Todos os autores</option>
                    <option value="meus">Meus modelos</option>
                    <option value="outros">Outros usuarios</option>
                </select>
            <?php endif; ?>
            <button class="btn btn-secondary btn-sm" type="button" onclick="clearFilters()">
                <i class="fas fa-times"></i> Limpar
            </button>
        </div>

        <?php if (empty($modelos)): ?>
            <div class="empty-state">
                <i class="fas fa-file-alt"></i>
                <p>Nenhum modelo cadastrado ainda.</p>
                <button class="btn btn-primary" type="button" onclick="openCreateModal()" style="margin-top:18px;">
                    <i class="fas fa-plus"></i> Criar primeiro modelo
                </button>
            </div>
        <?php else: ?>
            <div class="modelos-grid" id="modelosGrid">
                <?php foreach ($modelos as $modelo): ?>
                    <?php
                    $conteudo_limpo = textoVisivelPeticao((string) $modelo['conteudo']);
                    $preview = strlen($conteudo_limpo) > 260 ? substr($conteudo_limpo, 0, 260) . '...' : $conteudo_limpo;
                    $autor = (int) ($modelo['usuario_id'] ?? 0) === $usuario_id ? 'meus' : 'outros';
                    $search = strtolower(($modelo['titulo'] ?? '') . ' ' . ($modelo['categoria'] ?? '') . ' ' . $conteudo_limpo . ' ' . ($modelo['usuario_nome'] ?? ''));
                    $public_url = urlPublicaPeticao($modelo['public_id'] ?? '');
                    ?>
                    <div class="card"
                         data-search="<?= e($search) ?>"
                         data-categoria="<?= e($modelo['categoria'] ?? '') ?>"
                         data-autor="<?= e($autor) ?>">
                        <div class="card-header">
                            <div class="card-title">
                                <span><?= e($modelo['titulo'] ?? 'Sem titulo') ?></span>
                                <?php if (!empty($modelo['categoria'])): ?>
                                    <span class="categoria-badge">
                                        <i class="fas fa-tag"></i> <?= e($modelo['categoria']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                            <div class="card-id">
                                ID #<?= (int) $modelo['id'] ?> | Public ID <?= e($modelo['public_id'] ?? '') ?>
                            </div>
                            <?php if (!empty($modelo['arquivo_caminho'])): ?>
                                <a class="file-badge" href="<?= e($modelo['arquivo_caminho']) ?>" target="_blank" rel="noopener noreferrer">
                                    <i class="fas fa-paperclip"></i> <?= e($modelo['arquivo_nome_original'] ?? 'Arquivo') ?>
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <div class="preview"><?= e($preview) ?></div>
                            <div class="info-row">
                                <span><i class="fas fa-user"></i> <?= e($modelo['usuario_nome'] ?? 'Desconhecido') ?></span>
                                <?php if (!empty($modelo['created_at'])): ?>
                                    <span><i class="fas fa-calendar"></i> <?= date('d/m/Y', strtotime((string) $modelo['created_at'])) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card-footer">
                            <button class="btn btn-info btn-sm" type="button" onclick='viewModelo(<?= json_encode($modelo, $json_flags) ?>)'>
                                <i class="fas fa-eye"></i> Visualizar
                            </button>
                            <a href="<?= e($public_url) ?>" class="btn btn-success btn-sm" target="_blank" rel="noopener noreferrer">
                                <i class="fas fa-globe"></i> Publico
                            </a>
                            <a href="?edit=<?= (int) $modelo['id'] ?>" class="btn btn-warning btn-sm">
                                <i class="fas fa-edit"></i> Editar
                            </a>
                            <form method="POST">
                                <input type="hidden" name="action" value="duplicate">
                                <input type="hidden" name="id" value="<?= (int) $modelo['id'] ?>">
                                <button class="btn btn-secondary btn-sm" type="submit" onclick="return confirm('Duplicar este modelo?')">
                                    <i class="fas fa-copy"></i> Duplicar
                                </button>
                            </form>
                            <form method="POST">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $modelo['id'] ?>">
                                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('Excluir este modelo? Esta acao nao pode ser desfeita.')">
                                    <i class="fas fa-trash"></i> Excluir
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="modal" id="createModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-plus"></i> Novo Modelo</h3>
                <button class="modal-close" type="button" onclick="closeCreateModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data" id="createForm" onsubmit="return validateModeloForm('createForm')">
                    <input type="hidden" name="action" value="create">
                    <div class="form-row">
                        <div class="form-group">
                            <label>Titulo *</label>
                            <input type="text" name="titulo" required placeholder="Ex: Peticao Inicial - Acao de Cobranca">
                        </div>
                        <div class="form-group">
                            <label>Categoria</label>
                            <input type="text" name="categoria" list="categoriasList" placeholder="Ex: Civel, Trabalhista, Criminal">
                        </div>
                    </div>
                    <datalist id="categoriasList">
                        <?php foreach ($categorias as $categoria): ?>
                            <option value="<?= e($categoria) ?>">
                        <?php endforeach; ?>
                    </datalist>

                    <div class="variables-help">
                        <h4><i class="fas fa-code"></i> Variaveis disponiveis</h4>
                        <?php foreach ($variaveis as $variavel): ?>
                            <button class="variable" type="button" onclick="insertVariable('conteudoCreateEditor', '<?= e($variavel) ?>')"><?= e($variavel) ?></button>
                        <?php endforeach; ?>
                    </div>

                    <div class="form-group">
                        <label>Conteudo do Modelo *</label>
                        <?php $editor_id = 'conteudoCreateEditor'; include __DIR__ . '/partials_peticao_toolbar.php'; ?>
                        <div id="conteudoCreateEditor" class="rich-editor" contenteditable="true" data-target="conteudoCreate" data-placeholder="Digite o conteudo do modelo aqui."></div>
                        <textarea name="conteudo" id="conteudoCreate" style="display:none;"></textarea>
                    </div>

                    <div class="form-group">
                        <label>Arquivo</label>
                        <input type="file" name="arquivo" accept=".pdf,.doc,.docx,.txt,.rtf,.jpg,.jpeg,.png,.webp">
                    </div>

                    <div class="form-actions">
                        <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar Modelo</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php if ($edit_modelo): ?>
        <div class="modal active" id="editModal">
            <div class="modal-content">
                <div class="modal-header">
                    <h3><i class="fas fa-edit"></i> Editar Modelo</h3>
                    <a href="peticoes.php" class="modal-close">&times;</a>
                </div>
                <div class="modal-body">
                    <form method="POST" enctype="multipart/form-data" id="editForm" onsubmit="return validateModeloForm('editForm')">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" value="<?= (int) $edit_modelo['id'] ?>">
                        <div class="form-row">
                            <div class="form-group">
                                <label>Titulo *</label>
                                <input type="text" name="titulo" required value="<?= e($edit_modelo['titulo']) ?>">
                            </div>
                            <div class="form-group">
                                <label>Categoria</label>
                                <input type="text" name="categoria" list="categoriasList" value="<?= e($edit_modelo['categoria'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="variables-help">
                            <h4><i class="fas fa-code"></i> Variaveis disponiveis</h4>
                            <?php foreach ($variaveis as $variavel): ?>
                                <button class="variable" type="button" onclick="insertVariable('conteudoEditEditor', '<?= e($variavel) ?>')"><?= e($variavel) ?></button>
                            <?php endforeach; ?>
                        </div>

                        <div class="form-group">
                            <label>Conteudo do Modelo *</label>
                            <?php $editor_id = 'conteudoEditEditor'; include __DIR__ . '/partials_peticao_toolbar.php'; ?>
                            <div id="conteudoEditEditor" class="rich-editor" contenteditable="true" data-target="conteudoEdit"><?= renderizarConteudoPeticao((string) $edit_modelo['conteudo']) ?></div>
                            <textarea name="conteudo" id="conteudoEdit" style="display:none;"><?= e(sanitizarConteudoPeticao((string) $edit_modelo['conteudo'])) ?></textarea>
                        </div>

                        <div class="form-group">
                            <label>Arquivo</label>
                            <?php if (!empty($edit_modelo['arquivo_caminho'])): ?>
                                <div class="file-current">
                                    <a href="<?= e($edit_modelo['arquivo_caminho']) ?>" target="_blank" rel="noopener noreferrer">
                                        <i class="fas fa-paperclip"></i> <?= e($edit_modelo['arquivo_nome_original'] ?? 'Arquivo') ?>
                                    </a>
                                    <span><?= e(formatarTamanhoArquivo(isset($edit_modelo['arquivo_tamanho']) ? (int) $edit_modelo['arquivo_tamanho'] : null)) ?></span>
                                    <label class="check-inline">
                                        <input type="checkbox" name="remover_arquivo" value="1"> Remover
                                    </label>
                                </div>
                            <?php endif; ?>
                            <input type="file" name="arquivo" accept=".pdf,.doc,.docx,.txt,.rtf,.jpg,.jpeg,.png,.webp" style="margin-top:10px;">
                        </div>

                        <div class="form-actions">
                            <a href="<?= e(urlPublicaPeticao($edit_modelo['public_id'] ?? '')) ?>" class="btn btn-success" target="_blank" rel="noopener noreferrer">
                                <i class="fas fa-globe"></i> Ver Publico
                            </a>
                            <a href="peticoes.php" class="btn btn-secondary">Cancelar</a>
                            <button type="submit" class="btn btn-primary">Atualizar Modelo</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="modal" id="viewModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h3 id="viewTitle"><i class="fas fa-eye"></i> Visualizar Modelo</h3>
                <button class="modal-close" type="button" onclick="closeViewModal()">&times;</button>
            </div>
            <div class="modal-body">
                <div id="viewConteudo" class="preview-full"></div>
                <div id="viewArquivo" class="file-current" style="display:none; margin-top:18px;"></div>
                <div class="form-actions">
                    <a id="viewPublicLink" class="btn btn-success" href="#" target="_blank" rel="noopener noreferrer">
                        <i class="fas fa-globe"></i> Ver Publico
                    </a>
                    <button type="button" class="btn btn-info" onclick="copyConteudo()">
                        <i class="fas fa-copy"></i> Copiar Conteudo
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="closeViewModal()">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentConteudo = '';

        function openCreateModal() {
            const form = document.getElementById('createForm');
            form.reset();
            const editor = document.getElementById('conteudoCreateEditor');
            editor.innerHTML = '';
            syncEditor('conteudoCreateEditor');
            document.getElementById('createModal').classList.add('active');
            setTimeout(() => form.querySelector('input[name="titulo"]').focus(), 80);
        }

        function closeCreateModal() {
            document.getElementById('createModal').classList.remove('active');
        }

        function closeViewModal() {
            document.getElementById('viewModal').classList.remove('active');
        }

        function syncEditor(editorId) {
            const editor = document.getElementById(editorId);
            const target = document.getElementById(editor.dataset.target);
            if (target) target.value = editor.innerHTML.trim();
        }

        function syncAllEditors(form) {
            form.querySelectorAll('.rich-editor').forEach((editor) => syncEditor(editor.id));
        }

        function validateModeloForm(formId) {
            const form = document.getElementById(formId);
            syncAllEditors(form);
            const titulo = form.querySelector('input[name="titulo"]').value.trim();
            const editor = form.querySelector('.rich-editor');
            const conteudoTexto = editor ? editor.innerText.trim() : '';

            if (!titulo || !conteudoTexto) {
                alert('Preencha o titulo e o conteudo do modelo.');
                return false;
            }

            return true;
        }

        function execEditorCommand(editorId, command, value = null) {
            const editor = document.getElementById(editorId);
            editor.focus();
            document.execCommand(command, false, value);
            syncEditor(editorId);
        }

        function setEditorBlock(editorId, tag) {
            execEditorCommand(editorId, 'formatBlock', tag);
        }

        function createEditorLink(editorId) {
            const url = prompt('URL');
            if (!url) return;
            execEditorCommand(editorId, 'createLink', url);
        }

        function insertVariable(editorId, variableText) {
            execEditorCommand(editorId, 'insertText', variableText);
        }

        document.querySelectorAll('.rich-editor').forEach((editor) => {
            editor.addEventListener('input', () => syncEditor(editor.id));
            editor.addEventListener('blur', () => syncEditor(editor.id));
            syncEditor(editor.id);
        });

        function escapeHtml(value) {
            return String(value || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function escapeRegExp(value) {
            return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        function applyVariablePreview(conteudo) {
            const replacements = {
                '{NOME_CLIENTE}': '[NOME DO CLIENTE]',
                '{NUMERO_PROCESSO}': '[NUMERO DO PROCESSO]',
                '{DATA_ATUAL}': <?= json_encode(date('d/m/Y'), $json_flags) ?>,
                '{NOME_ADVOGADO}': <?= json_encode($_SESSION['usuario_nome'] ?? 'Advogado', $json_flags) ?>,
                '{OAB_ADVOGADO}': '[OAB/UF]',
                '{NOME_JUIZ}': '[NOME DO JUIZ]',
                '{VALOR_CAUSA}': '[VALOR]',
                '{COMARCA}': '[COMARCA]',
                '{VARA}': '[VARA]'
            };

            let html = String(conteudo || '');
            if (!/<[a-z][\s\S]*>/i.test(html)) {
                html = escapeHtml(html).replace(/\n/g, '<br>');
            }
            Object.keys(replacements).forEach((key) => {
                html = html.replace(new RegExp(escapeRegExp(key), 'g'), '<span class="preview-variable">' + escapeHtml(replacements[key]) + '</span>');
            });

            return html;
        }

        function publicUrl(publicId) {
            return 'peticao_publica.php?id=' + encodeURIComponent(publicId || '');
        }

        function viewModelo(modelo) {
            currentConteudo = String(modelo.conteudo || '');
            document.getElementById('viewTitle').innerHTML = '<i class="fas fa-eye"></i> ' + escapeHtml(modelo.titulo || 'Visualizar Modelo');
            document.getElementById('viewConteudo').innerHTML = applyVariablePreview(currentConteudo);

            const publicLink = document.getElementById('viewPublicLink');
            publicLink.href = publicUrl(modelo.public_id || '');

            const arquivo = document.getElementById('viewArquivo');
            if (modelo.arquivo_caminho) {
                arquivo.style.display = 'flex';
                arquivo.innerHTML = '<a href="' + escapeHtml(modelo.arquivo_caminho) + '" target="_blank" rel="noopener noreferrer"><i class="fas fa-paperclip"></i> ' + escapeHtml(modelo.arquivo_nome_original || 'Arquivo') + '</a>';
            } else {
                arquivo.style.display = 'none';
                arquivo.innerHTML = '';
            }

            document.getElementById('viewModal').classList.add('active');
        }

        function copyConteudo() {
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = currentConteudo;
            const temp = document.createElement('textarea');
            temp.value = tempDiv.innerText;
            document.body.appendChild(temp);
            temp.select();
            document.execCommand('copy');
            document.body.removeChild(temp);
        }

        const filterSearch = document.getElementById('filterSearch');
        const filterCategoria = document.getElementById('filterCategoria');
        const filterAutor = document.getElementById('filterAutor');

        function applyFilters() {
            const searchTerm = (filterSearch.value || '').toLowerCase();
            const categoria = filterCategoria.value || '';
            const autor = filterAutor ? filterAutor.value : '';

            document.querySelectorAll('.card').forEach((card) => {
                const search = card.dataset.search || '';
                const cardCategoria = card.dataset.categoria || '';
                const cardAutor = card.dataset.autor || '';

                let show = true;
                if (searchTerm && !search.includes(searchTerm)) show = false;
                if (categoria && cardCategoria !== categoria) show = false;
                if (autor && cardAutor !== autor) show = false;

                card.style.display = show ? 'block' : 'none';
            });
        }

        function clearFilters() {
            filterSearch.value = '';
            filterCategoria.value = '';
            if (filterAutor) filterAutor.value = '';
            applyFilters();
        }

        filterSearch.addEventListener('keyup', applyFilters);
        filterCategoria.addEventListener('change', applyFilters);
        if (filterAutor) filterAutor.addEventListener('change', applyFilters);

        document.querySelectorAll('.modal').forEach((modal) => {
            modal.addEventListener('click', function (event) {
                if (event.target !== this) return;

                if (this.id === 'editModal') {
                    window.location.href = 'peticoes.php';
                    return;
                }

                this.classList.remove('active');
            });
        });
    </script>
</body>
</html>
