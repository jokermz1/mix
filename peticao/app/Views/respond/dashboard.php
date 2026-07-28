<?php
declare(strict_types=1);

/**
 * Variables provided:
 * @var string $title
 * @var string $baseUrl
 * @var array $rows
 * @var array{responses:int,petitions:int} $stats
 */

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/style.css">
  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    .wrap{max-width:1100px;margin:0 auto;padding:18px;}
    .topbar{display:flex;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px;}
    .cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:14px;}
    .card{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:14px;}
    .table{width:100%;border-collapse:collapse;}
    .table th,.table td{padding:10px;border-bottom:1px solid rgba(255,255,255,.10);vertical-align:top;text-align:left;}
    .muted{opacity:.8}
    .btn{display:inline-flex;gap:8px;align-items:center;padding:8px 10px;border-radius:10px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:#fff;text-decoration:none;cursor:pointer}
    .btn.danger{border-color:rgba(255,80,80,.35);background:rgba(255,80,80,.10)}
    .pill{display:inline-block;padding:4px 8px;border-radius:999px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);font-size:12px;}
    .toast{margin-top:10px}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="topbar">
      <div>
        <div style="font-size:20px;font-weight:700;">Dashboard do Respondente</div>
        <div class="muted">Acompanhe petições e respostas enviadas.</div>
      </div>
      <div style="display:flex;gap:8px;">
        <a class="btn" href="<?= e($baseUrl) ?>/"><i class="fa-solid fa-house"></i> Início</a>
        <a class="btn" href="<?= e($baseUrl) ?>/respond/logout.php"><i class="fa-solid fa-right-from-bracket"></i> Sair</a>
      </div>
    </div>

    <div class="cards">
      <div class="card">
        <div class="muted">Total de respostas</div>
        <div style="font-size:28px;font-weight:800;"><?= (int)($stats['responses'] ?? 0) ?></div>
      </div>
      <div class="card">
        <div class="muted">Petições respondidas</div>
        <div style="font-size:28px;font-weight:800;"><?= (int)($stats['petitions'] ?? 0) ?></div>
      </div>
    </div>

    <div class="card">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;">
        <div style="font-weight:700;">Minhas respostas</div>
        <a class="btn" href="<?= e($baseUrl) ?>/"><i class="fa-solid fa-magnifying-glass"></i> Ver petições públicas</a>
      </div>

      <?php if (empty($rows)): ?>
        <div class="muted">Você ainda não respondeu nenhuma petição.</div>
      <?php else: ?>
        <div style="overflow:auto;">
          <table class="table">
            <thead>
              <tr>
                <th>Petição</th>
                <th>Minha resposta</th>
                <th style="width:220px;">Ações</th>
              </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r):
              $pid = (string)($r['public_id'] ?? '');
              $rid = (int)($r['response_id'] ?? 0);
              $title = (string)($r['doc_title'] ?? '');
              if ($title === '' || $title === '0') $title = 'Documento #' . (int)($r['document_id'] ?? 0);
              $msg = (string)($r['message'] ?? '');
            ?>
              <tr data-row="<?= $rid ?>">
                <td>
                  <div style="font-weight:700;"><?= e($title) ?></div>
                  <?php if ($pid !== ''): ?>
                    <div class="muted"><span class="pill">PID</span> <?= e($pid) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= nl2br(e($msg)) ?></td>
                <td>
                  <?php if ($pid !== ''): ?>
                                        <a class="btn" target="_blank" rel="noopener" href="<?= e($baseUrl) ?>/view.php?id=<?= urlencode($pid) ?>">
                      <i class="fa-solid fa-eye"></i> Ver publicação
                    </a>
                    <a class="btn" href="<?= e($baseUrl) ?>/respond/peticao.php?pid=<?= urlencode($pid) ?>&return=<?= urlencode(e($baseUrl) . '/respond/dashboard.php') ?>">
                      <i class="fa-solid fa-pen-to-square"></i> Editar
                    </a>
                    <button class="btn danger" type="button" onclick="deleteResp('<?= e($pid) ?>', <?= (int)$rid ?>, this)">
                      <i class="fa-solid fa-trash"></i> Remover
                    </button>
                  <?php else: ?>
                    <span class="muted">Sem public_id</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <div id="toast" class="toast muted"></div>
    </div>
  </div>

<script>
async function deleteResp(publicId, responseId, btn){
  if(!publicId || !responseId) return;
  if(!confirm("Remover sua resposta?")) return;

  btn.disabled = true;

  try{
    const r = await fetch("<?= e($baseUrl) ?>/api/public_response_delete.php", {
      method:"POST",
      headers:{ "Content-Type":"application/json" },
      body: JSON.stringify({ public_id: publicId, response_id: responseId })
    });
    const j = await r.json().catch(()=>({success:false,message:"Falha"}));
    if(!r.ok || !j.success){
      document.getElementById('toast').textContent = j.message || "Falha ao remover.";
      btn.disabled = false;
      return;
    }
    const tr = btn.closest("tr");
    if(tr) tr.remove();
    document.getElementById('toast').textContent = "Resposta removida.";
  }catch(e){
    document.getElementById('toast').textContent = "Erro de rede.";
    btn.disabled = false;
  }
}
</script>
</body>
</html>
