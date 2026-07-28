<?php
$role = $_SESSION['user_role'] ?? 'customer';

$links = [];
if ($role === 'admin') {
  $links = [
    '/admin/index.php' => 'Dashboard',
    '/admin/users.php' => 'Users',
    '/admin/institutions.php' => 'Instituições',
    '/admin/documents.php' => 'Documentos',
    '/admin/activities.php' => 'Actividades',
  ];
} else {
  // institution_admin / institution_manager
  $links = [
    '/institution/index.php' => 'Dashboard',
    '/institution/users.php' => 'Usuários',
    '/institution/documents.php' => 'Documentos',
    '/institution/activities.php' => 'Actividades',
  ];
}
?>
<aside class="nexus-sidebar">
  <div class="sidebar-title">Painel</div>
  <div class="insert-buttons-grid">
    <?php foreach ($links as $href => $label): ?>
      <a class="insert-btn" href="<?= app_path(ltrim((string)$href, '/')) ?>" style="text-decoration:none;">
        <i></i> <?= htmlspecialchars($label) ?>
      </a>
    <?php endforeach; ?>
  </div>
</aside>




