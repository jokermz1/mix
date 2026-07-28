<?php
declare(strict_types=1);

$baseUrl   = rtrim((string)($baseUrl ?? (function_exists('app_base') ? app_base() : '')), '/');
$title     = (string)($title ?? 'Em manutenção');
$activeNav = (string)($activeNav ?? 'settings');

$pageActions = '
  <a class="btn" href="' . $baseUrl . '/customer/index.php">🏠 Dashboard</a>
  <a class="btn primary" href="' . $baseUrl . '/customer/editor.php">➕ Criar Documento</a>
';

@include dirname(__DIR__, 3) . '/includes/header.php';
?>

<div class="card">
  <div class="card-h">
    <div>
      <div style="font-weight:850;">Funcionalidade indisponível</div>
      <div class="muted" style="font-size:12px;">Em manutenção / não implementado</div>
    </div>
  </div>

  <div class="card-b">
    <div class="list-item">
      <div class="t">Em manutenção</div>
      <div class="d" style="line-height:1.6;">
        Esta área está em <strong>manutenção</strong> ou ainda não foi implementada.<br>
        Volta mais tarde.
      </div>

      <div style="margin-top:12px; display:flex; gap:10px; flex-wrap:wrap;">
        <a class="btn" href="<?= $baseUrl ?>/customer/index.php">← Voltar ao Dashboard</a>
        <a class="btn" href="<?= $baseUrl ?>/customer/documents.php">📄 Meus Documentos</a>
        <a class="btn primary" href="<?= $baseUrl ?>/customer/editor.php">➕ Abrir Editor</a>
      </div>
    </div>
  </div>
</div>

<?php
@include dirname(__DIR__, 3) . '/includes/footer.php';
?>