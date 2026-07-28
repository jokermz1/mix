<?php
declare(strict_types=1);

/** @var string $title */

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

  <div class="holo-card" style="padding:14px; margin-bottom:12px;">
    <div style="font-weight:800; font-size:18px; margin-bottom:6px;">Funcionalidade indisponível</div>
    <div style="opacity:.85; line-height:1.5;">
      Esta área está em <strong>manutenção</strong> ou ainda não foi implementada.<br>
      Volta mais tarde.
    </div>

    <div style="margin-top:12px;">
      <a class="insert-btn" href="<?= app_path('admin/index.php') ?>" style="text-decoration:none;">← Voltar ao Dashboard</a>
    </div>
  </div>
</main>