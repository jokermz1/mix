<?php
declare(strict_types=1);
/** @var string $error */
/** @var string $return */

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
$title = 'Criar conta para responder';
?>
<!doctype html>
<html lang="pt">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($title) ?></title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;900&display=swap">
  <style>
    :root{--bg:#070b18;--border:rgba(255,255,255,.12);--text:#eaf0ff;--muted:#9aa8c9;--a:#6ee7ff;--b:#a78bfa;}
    body{margin:0; min-height:100vh; display:grid; place-items:center; padding:16px; font-family:Inter,system-ui;
      background:
        radial-gradient(1200px 700px at 10% 10%, rgba(110,231,255,.14), transparent 55%),
        radial-gradient(900px 600px at 90% 20%, rgba(167,139,250,.14), transparent 55%),
        var(--bg);
      color:var(--text);}
    .card{width:min(520px,100%); border:1px solid var(--border); background:rgba(255,255,255,.03); border-radius:18px; box-shadow:0 18px 44px rgba(0,0,0,.45); overflow:hidden;}
    .head{padding:16px; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;}
    .head h1{margin:0; font-size:16px; font-weight:950}
    .body{padding:16px; display:grid; gap:12px}
    .hint{color:var(--muted); font-size:13px}
    label{font-size:12px; color:var(--muted); font-weight:900}
    input{width:100%; padding:11px 12px; border-radius:14px; border:1px solid var(--border); background:rgba(255,255,255,.03); color:var(--text); outline:none}
    .btn{display:inline-flex; gap:8px; align-items:center; justify-content:center; padding:11px 12px; border-radius:14px; border:1px solid rgba(110,231,255,.35);
      background: linear-gradient(90deg, rgba(110,231,255,.16), rgba(167,139,250,.12)); color:var(--text); font-weight:950; cursor:pointer;}
    .btn2{display:inline-flex; gap:8px; align-items:center; justify-content:center; padding:11px 12px; border-radius:14px; border:1px solid var(--border);
      background: rgba(255,255,255,.03); color:var(--text); font-weight:950; text-decoration:none;}
    .err{border:1px solid rgba(251,113,133,.35); background: rgba(251,113,133,.10); padding:10px 12px; border-radius:14px; color:#fecdd3; font-weight:900;}
    .row{display:flex; gap:10px; flex-wrap:wrap;}
    .row > *{flex:1}
  </style>
</head>
<body>
  <div class="card">
    <div class="head">
      <h1><i class="fa-solid fa-user-plus"></i> <?= e($title) ?></h1>
      <a class="btn2" href="<?= e($return) ?>"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
    </div>
    <form class="body" method="post" action="">
      <?php if (!empty($error)): ?>
        <div class="err"><?= e($error) ?></div>
      <?php endif; ?>

      <div class="hint">Crie uma conta pública para responder. (Esta conta é separada do painel customer/admin.)</div>

      <input type="hidden" name="return" value="<?= e($return) ?>">

      <div>
        <label>Nome</label>
        <input name="name" required>
      </div>

      <div>
        <label>Email</label>
        <input type="email" name="email" required>
      </div>

      <div>
        <label>Senha</label>
        <input type="password" name="password" required>
      </div>

      <div class="row">
        <button class="btn" type="submit"><i class="fa-solid fa-check"></i> Criar conta</button>
        <a class="btn2" href="<?= app_path('respond/login.php') ?>?return=<?= urlencode($return) ?>"><i class="fa-solid fa-right-to-bracket"></i> Já tenho conta</a>
      </div>
    </form>
  </div>
</body>
</html>
