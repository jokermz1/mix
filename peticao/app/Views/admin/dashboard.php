<?php
// Se você já usa includes:
@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';
?>

<main style="padding:16px">
  <h1><?= htmlspecialchars($title ?? 'Dashboard', ENT_QUOTES, 'UTF-8') ?></h1>

  <div style="display:grid;grid-template-columns:repeat(4,minmax(160px,1fr));gap:12px;margin-top:12px">
    <div><strong>Users</strong><br><?= (int)$counts['users'] ?></div>
    <div><strong>Instituições</strong><br><?= (int)$counts['institutions'] ?></div>
    <div><strong>Documentos</strong><br><?= (int)$counts['documents'] ?></div>
    <div><strong>Actividades</strong><br><?= (int)$counts['activities'] ?></div>
  </div>
</main>

<?php @include dirname(__DIR__, 3) . '/includes/admin_footer.php'; ?>