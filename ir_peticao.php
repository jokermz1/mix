<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/sso_generate.php';

if (empty($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

// Limpa tokens velhos — roda só 1 em cada 10 acessos para não sobrecarregar
if (rand(1, 10) === 1) {
    $db = Database::getConnection();
    $db->exec("DELETE FROM sso_tokens WHERE expires_at < NOW() OR used = 1");
}

$url = sso_peticao_url();

if (!$url) {
    header('Location: peticao/public/login.php');
    exit;
}

header('Location: ' . $url);
exit;