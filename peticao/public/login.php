<?php
require __DIR__ . '/../app/init.php';

use App\Controllers\LoginController;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    LoginController::submit($conn);
} else {
    LoginController::show('');
}



