<?php
declare(strict_types=1);

// quick DB inspector for documents table and columns
try {
    $pdo = require __DIR__ . '/../app/init.php';
    $prefix = getenv('DB_TABLE_PREFIX') ?: '';
    $found = [];
    foreach (['documents','documentos'] as $t) {
        $names = [$t, $prefix . $t];
        foreach ($names as $name) {
            $st = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t LIMIT 1");
            $st->execute([':t' => $name]);
            if ($st->fetchColumn()) {
                $colst = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t");
                $colst->execute([':t' => $name]);
                $cols = $colst->fetchAll(PDO::FETCH_COLUMN);
                $found[$name] = $cols;
            }
        }
    }

    echo json_encode(['ok' => true, 'found' => $found], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
