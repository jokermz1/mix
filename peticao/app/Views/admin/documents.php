<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $documents */
/** @var array $users */
/** @var string $csrf */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

// map users id -> label
$uMap = [];
foreach ($users as $u) {
  $uid = (int)($u['id'] ?? 0);
  $name = $u['name'] ?? ($u['display_name'] ?? ('User #' . $uid));
  $email = $u['email'] ?? '';
  $uMap[$uid] = trim($name . ($email ? " ($email)" : ''));
}

$q        = (string)($_GET['q'] ?? '');
$userId   = (int)($_GET['user_id'] ?? 0);
$from     = (string)($_GET['from'] ?? '');
$to       = (string)($_GET['to'] ?? '');
?>
<main class="nexus-editor-main">
  <div class="sidebar-title"><?= h($title) ?></div>

  <div class="holo-card" style="padding:12px; margin-bottom:12px;">
    <form method="get" action="<?= app_path('admin/documents.php') ?>" style="display:grid; grid-template-columns: 1.2fr 1fr 0.8fr 0.8fr auto; gap:10px; align-items:end;">
      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Pesquisa (título / id / public_id)</label>
        <input name="q" value="<?= h($q) ?>"
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Usuário</label>
        <select name="user_id"
                style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
          <option value="0">Todos</option>
          <?php foreach ($uMap as $uid => $label): ?>
            <option value="<?= (int)$uid ?>" <?= $userId === (int)$uid ? 'selected' : '' ?>>
              <?= h($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">De</label>
        <input type="date" name="from" value="<?= h($from) ?>"
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Até</label>
        <input type="date" name="to" value="<?= h($to) ?>"
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
      </div>

      <div style="display:flex; gap:10px;">
        <button class="insert-btn" type="submit">Filtrar</button>
        <a class="insert-btn" href="<?= app_path('admin/documents.php') ?>" style="text-decoration:none; opacity:.9;">Limpar</a>
      </div>
    </form>
  </div>

  <div class="holo-card" style="padding:12px;">
    <div style="overflow:auto;">
      <table style="width:100%; border-collapse:collapse;">
        <thead>
          <tr style="text-align:left; opacity:.9;">
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">ID</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Título</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Usuário</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Data</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Status</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12); width:140px;">Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($documents)): ?>
          <tr><td colspan="6" style="padding:14px; opacity:.85;">Sem registos.</td></tr>
        <?php else: ?>
          <?php foreach ($documents as $d): ?>
            <?php
              $id = (int)($d['id'] ?? 0);
              $title = $d['title'] ?? ($d['titulo'] ?? ($d['name'] ?? ''));
              $uid = (int)($d['owner_user_id'] ?? ($d['user_id'] ?? ($d['usuario_id'] ?? 0)));
              $date = $d['created_at'] ?? ($d['data_criacao'] ?? ($d['data'] ?? ($d['created'] ?? '')));
              $status = $d['status'] ?? (isset($d['active']) ? ((int)$d['active'] === 1 ? 'active' : 'inactive') : '');
            ?>
            <tr>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= $id ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($title) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);">
                <?= $uid > 0 ? h($uMap[$uid] ?? ('User #' . $uid)) : '-' ?>
              </td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($date) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($status) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);">
                <a class="insert-btn" href="<?= app_path('admin/document_view.php') ?>?id=<?= $id ?>" style="text-decoration:none;">Ver</a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>