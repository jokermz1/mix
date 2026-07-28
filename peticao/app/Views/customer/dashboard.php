<?php
declare(strict_types=1);

/** @var string $title */
/** @var int $myDocs */

$baseUrl   = rtrim((string)($baseUrl ?? (function_exists('app_base') ? app_base() : '')), '/');
$activeNav = 'dashboard';

$pageActions = '
  <a class="btn primary" href="' . $baseUrl . '/customer/editor.php">➕ Criar Documento</a>
  <a class="btn" href="' . $baseUrl . '/customer/documents.php">📄 Meus Documentos</a>
';

//require __DIR__ . '/header.php';
@include dirname(__DIR__, 3) . '/includes/header.php';
?>

<div class="card">
  <div class="card-h">
    <div>
      <div style="font-weight:800;">Resumo</div>
      <div class="muted" style="font-size:12px;">Visão geral da sua conta</div>
    </div>
  </div>
  <div class="card-b">
    <div style="display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap:12px;">
      <div class="list-item">
        <div class="t">Documentos</div>
        <div style="font-size:26px; font-weight:850; margin-top:6px;"><?= (int)$myDocs ?></div>
        <div class="d">Total de documentos associados</div>
      </div>
      <div class="list-item">
        <div class="t">Status</div>
        <div style="font-size:26px; font-weight:850; margin-top:6px;">Ativo</div>
        <div class="d">Conta operacional</div>
      </div>
      <div class="list-item">
        <div class="t">Atalhos</div>
        <div class="d" style="margin-top:8px;">
          <a class="btn" href="<?= $baseUrl ?>/customer/editor.php">Abrir editor</a>
        </div>
      </div>
    </div>
  </div>
</div>

<?php 
//require __DIR__ . '/footer.php'; 
@include dirname(__DIR__, 3) . '/includes/footer.php';
?>
