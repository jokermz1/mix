<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $userRow */
/** @var array $documents */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';
?>

<main class="nexus-editor-main">
  <div class="sidebar-title"><?= htmlspecialchars($title) ?></div>

  <div class="holo-card" style="padding:12px; margin-bottom:12px;">
    <div><strong>User:</strong> #<?= (int)($userRow['id'] ?? 0) ?></div>
    <div><strong>Nome:</strong> <?= htmlspecialchars((string)($userRow['display_name'] ?? '')) ?></div>
    <div><strong>Email:</strong> <?= htmlspecialchars((string)($userRow['email'] ?? '')) ?></div>
    <div style="margin-top:10px;">
      <a class="insert-btn" href="<?= app_path('admin/users.php') ?>" style="text-decoration:none;">← Voltar para Users</a>
    </div>
  </div>

  <div class="holo-card" style="padding:12px; max-width:100%; overflow-x:auto; min-width:0;">
  <table style="width:100%; border-collapse:collapse; table-layout:fixed;">
      <thead>
        <tr>
          <?php
            $cols = array_keys($documents[0] ?? ['id'=>1]);
            foreach ($cols as $c):
          ?>
            <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.06);
              word-break:break-word; overflow-wrap:anywhere;">
              <?= htmlspecialchars((string)($d[$c] ?? '')) ?>
            </td>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($documents as $d): ?>
          <tr>
            <?php foreach ($cols as $c): ?>
              <td style="padding:10px; border-bottom:1px solid rgba(255,255,255,.06);">
                <?= htmlspecialchars((string)($d[$c] ?? '')) ?>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>

        <?php if (empty($documents)): ?>
          <tr><td style="padding:10px;">Sem documentos associados a este utilizador.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</main>

<?php @include dirname(__DIR__, 3) . '/includes/admin_footer.php'; ?>