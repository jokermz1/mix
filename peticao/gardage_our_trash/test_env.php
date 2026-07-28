<?php
require __DIR__ . '/../app/bootstrap.php';
echo $_ENV['DB_HOST'] ?? 'SEM_ENV';



