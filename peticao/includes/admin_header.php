<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$userName = $_SESSION['user_name'] ?? '—';
$userRole = $_SESSION['user_role'] ?? '—';

$initial = strtoupper(mb_substr((string)$userName, 0, 1));
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title><?= htmlspecialchars($title ?? 'Painel') ?></title>
  <link rel="stylesheet" href="<?= app_path('assets/css/style.css') ?>">
  <link rel="icon" href="https://cdn-icons-png.flaticon.com/512/2972/2972531.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap" rel="stylesheet">
</head>
<body>

<div class="nexus-top-bar">
  <div class="user-holo-card">
    <div class="hologram-avatar"><?= htmlspecialchars($initial) ?></div>
    <div class="user-greeting">
      <h3><?= htmlspecialchars($userName) ?></h3>
      <p><?= htmlspecialchars($userRole) ?></p>
    </div>
  </div>

  <div class="nexus-actions">
    <a class="nexus-btn" href="<?= app_path('menu.php') ?>">Menu</a>
    <a class="nexus-btn danger" href="<?= app_path('logout.php') ?>">Sair</a>
  </div>
</div>

<div class="nexus-editor-container" style="grid-template-columns: 280px 1fr;">