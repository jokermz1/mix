<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $users */
/** @var array $cols */
/** @var string $csrf */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';

$svgEdit = '<svg viewBox="0 0 24 24" fill="none"><path d="M12 20h9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4 11.5-11.5Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg>';
$svgTrash = '<svg viewBox="0 0 24 24" fill="none"><path d="M3 6h18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M8 6V4h8v2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="M7 6l1 16h8l1-16" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M10 11v6M14 11v6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
$svgDocs = '<svg viewBox="0 0 24 24" fill="none"><path d="M7 3h7l3 3v15a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M14 3v4h4" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M9 12h6M9 16h6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
?>

<main class="nexus-editor-main">
  <div class="sidebar-title"><?= htmlspecialchars($title) ?></div>

  <div style="margin: 10px 0;">
    <a class="insert-btn" href="<?= app_path('admin/user_create.php') ?>" style="text-decoration:none;">+ Criar Utilizador</a>
  </div>

  <div class="holo-card" style="overflow:auto;">
    <table style="width:100%; border-collapse:collapse;">
      <thead>
        <tr>
          <?php foreach ($cols as $c): ?>
            <th style="text-align:left; padding:10px; border-bottom:1px solid rgba(255,255,255,.08);">
              <?= htmlspecialchars($c) ?>
            </th>
          <?php endforeach; ?>
          <th style="padding:10px; border-bottom:1px solid rgba(255,255,255,.08);">Ações</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <?php foreach ($cols as $c): ?>
              <?php
                $val = (string)($u[$c] ?? '');
                // Deixa a linha clicável para ver documentos
                $isId = strtolower($c) === 'id';
              ?>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.06);">
                <?php if ($isId): ?>
                  <a href="<?= app_path('admin/user_documents.php') ?>?user_id=<?= (int)$val ?>" style="text-decoration:none;">
                    <?= htmlspecialchars($val) ?>
                  </a>
                <?php else: ?>
                  <?= htmlspecialchars($val) ?>
                <?php endif; ?>
              </td>
            <?php endforeach; ?>

            <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.06); white-space:nowrap;">
              <a class="insert-btn" href="<?= app_path('admin/user_edit.php') ?>?id=<?= (int)($u['id'] ?? 0) ?>" style="text-decoration:none;">Editar</a>

              <form method="post" action="<?= app_path('admin/user_delete.php') ?>" style="display:inline;" onsubmit="return confirm('Apagar este utilizador?');">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)($u['id'] ?? 0) ?>">
                <button class="insert-btn" type="submit" style="cursor:pointer;">Apagar</button>
              </form>

              <a class="insert-btn" href="<?= app_path('admin/user_documents.php') ?>?user_id=<?= (int)($u['id'] ?? 0) ?>" style="text-decoration:none;">Docs</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</main>

<?php @include dirname(__DIR__, 3) . '/includes/admin_footer.php'; ?>