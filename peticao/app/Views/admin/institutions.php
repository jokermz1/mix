<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $rows */
/** @var string $csrf */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';

if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}
?>
<main class="nexus-editor-main">
  <div class="sidebar-title"><?= h($title) ?></div>

  <div class="holo-card" style="padding:12px; margin-bottom:12px; display:flex; gap:10px; align-items:center; justify-content:space-between;">
    <div>
      <div style="font-weight:700;">Instituições</div>
      <div style="opacity:.85; font-size:13px;">Gerir registos (criar, editar e apagar).</div>
    </div>
    <div>
      <a class="insert-btn" href="<?= app_path('admin/institution_create.php') ?>" style="text-decoration:none;">+ Nova Instituição</a>
    </div>
  </div>

  <div class="holo-card" style="padding:12px;">
    <div style="overflow:auto;">
      <table style="width:100%; border-collapse:collapse;">
        <thead>
          <tr style="text-align:left; opacity:.9;">
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">ID</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Nome</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Slug</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Email</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Telefone</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12);">Estado</th>
            <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.12); width:180px;">Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="7" style="padding:14px; opacity:.85;">Sem registos.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $id = (int)($r['id'] ?? 0);

              // tenta inferir “nome” de várias colunas possíveis
              $nome = $r['name'] ?? ($r['nome'] ?? ($r['title'] ?? ($r['display_name'] ?? '')));
              $slug = $r['slug'] ?? '';
              $email = $r['email'] ?? '';
              $tel = $r['phone'] ?? ($r['telefone'] ?? '');
              $status = $r['status'] ?? (array_key_exists('active', $r) ? ((int)$r['active'] === 1 ? 'active' : 'inactive') : '');
            ?>
            <tr>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= $id ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($nome) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($slug) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($email) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($tel) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);"><?= h($status) ?></td>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08); display:flex; gap:8px;">
                <a class="insert-btn" href="<?= app_path('admin/institution_edit.php') ?>?id=<?= $id ?>" style="text-decoration:none;">Editar</a>

                <form method="post" action="<?= app_path('admin/institution_delete.php') ?>?id=<?= $id ?>" onsubmit="return confirm('Apagar esta instituição?');" style="display:inline;">
                  <input type="hidden" name="_csrf" value="<?= h($csrf) ?>">
                  <button class="insert-btn" type="submit" style="background:rgba(255,80,80,.18); border:1px solid rgba(255,80,80,.35);">
                    Apagar
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>