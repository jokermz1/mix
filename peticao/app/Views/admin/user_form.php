<?php
declare(strict_types=1);

/** @var string $title */
/** @var array $user */
/** @var array $errors */
/** @var string $csrf */

@include dirname(__DIR__, 3) . '/includes/admin_header.php';
@include dirname(__DIR__, 3) . '/includes/admin_nav.php';

$isEdit = !empty($user['id']);
$action = $isEdit
  ? app_path('admin/user_edit.php?id=' . (int)$user['id'])
  : app_path('admin/user_create.php');
?>

<main class="nexus-editor-main">
  <div class="sidebar-title"><?= htmlspecialchars($title) ?></div>

  <?php if (!empty($errors)): ?>
    <div class="holo-card" style="margin:10px 0;">
      <ul>
        <?php foreach ($errors as $e): ?>
          <li><?= htmlspecialchars($e) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="holo-card" style="padding:14px; max-width:700px;">
    <form method="post" action="<?= htmlspecialchars($action) ?>">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
        <?php if ($isEdit): ?>
        <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
        <?php endif; ?>

        <div class="property-controls">
        <div class="property-item">
            <div class="property-label">Nome</div>
            <input class="property-input" type="text" name="name"
            value="<?= htmlspecialchars((string)($user['name'] ?? '')) ?>" required>
        </div>

        <div class="property-item">
            <div class="property-label">Email</div>
            <input class="property-input" type="email" name="email"
            value="<?= htmlspecialchars((string)($user['email'] ?? '')) ?>" required>
        </div>

        <div class="property-item">
            <div class="property-label">Senha <?= $isEdit ? '(deixe vazio para manter)' : '' ?></div>
            <input class="property-input" type="password" name="password" value="" <?= $isEdit ? '' : 'required' ?>>
        </div>

        <div class="property-item">
            <div class="property-label">Role</div>
            <select class="property-input" name="role">
            <?php
                $roles = ['admin','institution_admin','institution_manager','customer'];
                $cur = (string)($user['role'] ?? 'customer');
            ?>
            <?php foreach ($roles as $r): ?>
                <option value="<?= $r ?>" <?= $cur===$r?'selected':'' ?>><?= $r ?></option>
            <?php endforeach; ?>
            </select>
        </div>

        <div class="property-item">
            <div class="property-label">Instituição</div>

            <input
            class="property-input"
            type="text"
            id="tenantSearch"
            placeholder="Pesquisar instituição..."
            autocomplete="off"
            />

            <select class="property-input" name="tenant_id" id="tenantSelect">
            <option value="">— Selecione instituição —</option>
            </select>

            <small style="opacity:.8">Dica: digite para filtrar. O valor salvo é o ID.</small>
        </div>

        <div class="property-item">
            <div class="property-label">Status</div>
            <select class="property-input" name="status">
            <?php $st = (string)($user['status'] ?? 'active'); ?>
            <option value="active" <?= $st==='active'?'selected':'' ?>>active</option>
            <option value="inactive" <?= $st==='inactive'?'selected':'' ?>>inactive</option>
            <option value="blocked" <?= $st==='blocked'?'selected':'' ?>>blocked</option>
            </select>
        </div>

        <div style="display:flex; gap:10px; margin-top:10px;">
            <button class="insert-btn" type="submit" style="cursor:pointer;">
            <?= $isEdit ? 'Atualizar' : 'Criar' ?>
            </button>
            <a class="insert-btn" href="<?= app_path('admin/users.php') ?>" style="text-decoration:none;">Voltar</a>
        </div>
        </div>
    </form>
  </div>
</main>

<script>
(() => {
  const searchEl = document.getElementById('tenantSearch');
  const selectEl = document.getElementById('tenantSelect');

  const currentTenantId = <?= json_encode((string)($user['tenant_id'] ?? '')) ?>;

  // ✅ caminho certo com base do projeto (ex: /peticaosaas/public/...)
  const API_URL = <?= json_encode(app_path('api/admin_institutions.php')) ?>;

  function setOptions(items) {
    const keepFirst = selectEl.querySelector('option[value=""]');
    selectEl.innerHTML = '';
    selectEl.appendChild(keepFirst);

    for (const it of items) {
      const opt = document.createElement('option');
      opt.value = String(it.id);
      opt.textContent = `${it.name} (#${it.id})`;
      selectEl.appendChild(opt);
    }
    if (currentTenantId) selectEl.value = String(currentTenantId);
  }

  async function loadTenants(q='') {
    const url = new URL(API_URL, window.location.origin);
    if (q) url.searchParams.set('q', q);
    url.searchParams.set('limit', '50');

    try {
      const res = await fetch(url.toString(), { credentials: 'same-origin' });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);

      // evita erro quando backend devolve HTML (ex: redirect para login)
      const ct = (res.headers.get('content-type') || '');
      if (!ct.includes('application/json')) throw new Error('Resposta não é JSON (provável redirect/login).');

      const data = await res.json();
      const items = Array.isArray(data.items) ? data.items : (Array.isArray(data) ? data : []);
      setOptions(items);
    } catch (e) {
      console.error('Falha ao carregar instituições:', e);
    }
  }

  let t = null;
  searchEl.addEventListener('input', () => {
    clearTimeout(t);
    t = setTimeout(() => loadTenants(searchEl.value.trim()), 250);
  });

  loadTenants('');
})();
</script>

<?php @include dirname(__DIR__, 3) . '/includes/admin_footer.php'; ?>