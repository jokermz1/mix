<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $inst */
/** @var array $errors */
/** @var string $csrf */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$isEdit = !empty($inst['id']);
$action = $isEdit
  ? app_path('admin/user_edit.php?id=' . (int)$user['id'])
  : app_path('admin/user_create.php');
?>
<main class="nexus-editor-main">
  <div class="sidebar-title"><?= h($title) ?></div>

  <div class="holo-card" style="padding:12px; margin-bottom:12px; display:flex; justify-content:space-between; gap:10px; align-items:center;">
    <div style="font-weight:700;"><?= $isEdit ? 'Editar' : 'Criar' ?> Instituição</div>
    <a class="insert-btn" href="<?= app_path('admin/institutions.php') ?>" style="text-decoration:none;">← Voltar</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="holo-card" style="padding:12px; margin-bottom:12px; border:1px solid rgba(255,80,80,.35); background:rgba(255,80,80,.10);">
      <div style="font-weight:700; margin-bottom:6px;">Erros</div>
      <ul style="margin:0; padding-left:18px;">
        <?php foreach ($errors as $e): ?>
          <li><?= h($e) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form class="holo-card" style="padding:12px;" method="post" action="<?= h($action) ?>">
    <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">

    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Nome *</label>
        <input name="name" value="<?= h($inst['name'] ?? '') ?>" required
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Slug (opcional)</label>
        <input name="slug" value="<?= h($inst['slug'] ?? '') ?>"
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
        <div style="opacity:.75; font-size:12px; margin-top:6px;">Se a tabela tiver coluna <code>slug</code>, pode ser auto-gerado a partir do nome.</div>
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Email</label>
        <input name="email" value="<?= h($inst['email'] ?? '') ?>" type="email"
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Telefone</label>
        <input name="phone" value="<?= h($inst['phone'] ?? '') ?>"
               style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
      </div>

      <div>
        <label style="display:block; margin-bottom:6px; opacity:.9;">Estado</label>
        <select name="status"
                style="width:100%; padding:10px; border-radius:10px; border:1px solid rgba(255,255,255,.14); background:rgba(0,0,0,.15); color:#fff;">
          <?php $st = (string)($inst['status'] ?? 'active'); ?>
          <option value="active"   <?= $st === 'active' ? 'selected' : '' ?>>active</option>
          <option value="inactive" <?= $st === 'inactive' ? 'selected' : '' ?>>inactive</option>
        </select>
        <div style="opacity:.75; font-size:12px; margin-top:6px;">Se a tabela usar <code>active</code> (0/1), este select é convertido automaticamente.</div>
      </div>
    </div>

    <div style="margin-top:14px; display:flex; gap:10px;">
      <button class="insert-btn" type="submit"><?= $isEdit ? 'Guardar' : 'Criar' ?></button>
      <a class="insert-btn" href="<?= app_path('admin/institutions.php') ?>" style="text-decoration:none; opacity:.9;">Cancelar</a>
    </div>
  </form>
</main>