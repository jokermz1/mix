<?php
require_once __DIR__ . '/../../app/init.php';
require_once __DIR__ . '/../../app/Middlewares/Auth.php';

require_role(['admin']);
$title = "Admin • Users";
include __DIR__ . '/../../includes/admin_header.php';
include __DIR__ . '/../../includes/admin_nav.php';

$pdo = $GLOBALS['pdo'];
$prefix = defined('DB_TABLE_PREFIX') ? DB_TABLE_PREFIX : '';

$rows = $pdo->query("
  SELECT u.id, u.email, u.name, u.role, u.status, t.name AS tenant_name, u.created_at
  FROM `{$prefix}users` u
  LEFT JOIN `{$prefix}tenants` t ON t.id = u.tenant_id
  ORDER BY u.id DESC
  LIMIT 200
")->fetchAll(PDO::FETCH_ASSOC);
?>
<main class="nexus-editor-main">
  <div class="sidebar-title">Users</div>

  <div class="holo-card" style="cursor:default;">
    <div class="doc-header">
      <div class="doc-title">Lista</div>
      <div class="doc-actions">
        <button class="nexus-btn small primary" onclick="alert('Criar user via modal/API');">+ Novo</button>
      </div>
    </div>

    <div style="overflow:auto;">
      <table style="width:100%; border-collapse:collapse; color:#e2e8f0;">
        <thead>
          <tr style="text-align:left; color:#94a3b8;">
            <th style="padding:10px;">ID</th>
            <th style="padding:10px;">Nome</th>
            <th style="padding:10px;">Email</th>
            <th style="padding:10px;">Role</th>
            <th style="padding:10px;">Tenant</th>
            <th style="padding:10px;">Status</th>
            <th style="padding:10px;">Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr style="border-top:1px solid rgba(255,255,255,0.08);">
            <td style="padding:10px;"><?= (int)$r['id'] ?></td>
            <td style="padding:10px;"><?= htmlspecialchars($r['name']) ?></td>
            <td style="padding:10px;"><?= htmlspecialchars($r['email']) ?></td>
            <td style="padding:10px;"><?= htmlspecialchars($r['role']) ?></td>
            <td style="padding:10px;"><?= htmlspecialchars($r['tenant_name'] ?? '—') ?></td>
            <td style="padding:10px;"><?= htmlspecialchars($r['status']) ?></td>
            <td style="padding:10px; display:flex; gap:8px;">
              <button class="nexus-btn small" onclick="location.href='<?= app_path('admin/documents.php?user_id=' . (int)$r['id']) ?>'">Docs</button>
              <button class="nexus-btn small danger" onclick="nexusConfirm('Bloquear este user?', () => bloquear(<?= (int)$r['id'] ?>))">Bloquear</button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>

<script>
async function bloquear(id){
  const res = await fetch('<?= app_path('api/admin_users.php') ?>', {
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify({action:'block', id})
  });
  const j = await res.json();
  if(!j.ok) return alert(j.error || 'Falha');
  location.reload();
}
</script>
<?php include __DIR__ . '/../../includes/admin_footer.php'; ?>