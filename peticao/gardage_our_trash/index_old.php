<?php
require __DIR__ . '/../app/init.php';

if (isset($_SESSION['user_id'])) {
    header('Location: editor.php');
    exit;
}

header('Location: login.php');
exit;



