<?php
declare(strict_types=1);

// Script to add public_id column to documentos table (if missing) and populate unique values for existing rows.
// Uses app/init.php for DB connection.

$pdo = require __DIR__ . '/../app/init.php';
$table = 'documentos';

try {
    // detect prefixed table name if any
    // check if table exists as is
    $st = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t LIMIT 1");
    $st->execute([':t' => $table]);
    if (!$st->fetchColumn()) {
        // try prefixed variant from config or env
        $prefix = '';
        if (defined('DB_TABLE_PREFIX')) $prefix = DB_TABLE_PREFIX;
        elseif (!empty($_ENV['DB_TABLE_PREFIX'])) $prefix = $_ENV['DB_TABLE_PREFIX'];
        $tablePref = $prefix . $table;
        $st->execute([':t' => $tablePref]);
        if ($st->fetchColumn()) {
            $table = $tablePref;
        } else {
            throw new RuntimeException("Table '$table' not found (nor prefixed variant). Aborting.");
        }
    }

    echo "Using table: $table\n";

    // Check if column exists
    $colSt = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = 'public_id' LIMIT 1");
    $colSt->execute([':t' => $table]);
    $has = (bool)$colSt->fetchColumn();

    if (!$has) {
        // add column
        echo "Adding column public_id...\n";
        $pdo->beginTransaction();
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `public_id` VARCHAR(64) DEFAULT NULL");
        $pdo->commit();
        echo "Column added.\n";
    } else {
        echo "Column public_id already exists.\n";
    }

    // Populate missing public_id values
    $sel = $pdo->prepare("SELECT id FROM `$table` WHERE public_id IS NULL OR public_id = ''");
    $sel->execute();
    $rows = $sel->fetchAll(PDO::FETCH_COLUMN) ?: [];
    echo "Found " . count($rows) . " rows needing public_id.\n";

    $updated = 0;
    foreach ($rows as $id) {
        $pid = null;
        for ($i = 0; $i < 10; $i++) {
            $candidate = bin2hex(random_bytes(16));
            $chk = $pdo->prepare("SELECT 1 FROM `$table` WHERE public_id = :p LIMIT 1");
            $chk->execute([':p' => $candidate]);
            if (!$chk->fetchColumn()) { $pid = $candidate; break; }
        }
        if ($pid === null) $pid = bin2hex(random_bytes(16));

        $up = $pdo->prepare("UPDATE `$table` SET public_id = :p WHERE id = :id");
        $up->execute([':p' => $pid, ':id' => $id]);
        $updated++;
        echo "Updated id={$id} -> {$pid}\n";
    }

    // Create unique index if not exists
    // Check index
    $ixChk = $pdo->prepare("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = :t AND index_name = 'ux_{$table}_public_id' LIMIT 1");
    $ixChk->execute([':t' => $table]);
    if (!$ixChk->fetchColumn()) {
        echo "Adding unique index ux_{$table}_public_id on public_id...\n";
        try {
            $pdo->exec("ALTER TABLE `$table` ADD UNIQUE INDEX `ux_{$table}_public_id` (`public_id`)");
            echo "Unique index added.\n";
        } catch (Throwable $e) {
            echo "Could not add unique index (possible duplicates): " . $e->getMessage() . "\n";
        }
    } else {
        echo "Unique index already exists.\n";
    }

    echo "Done. Updated $updated rows.\n";

    // Also write an SQL migration file for system scripts
    $sqlFile = __DIR__ . '/alter_table_add_public_id.sql';
    $sql = "-- Migration: add public_id to documentos\n";
    $sql .= "ALTER TABLE `{$table}` ADD COLUMN `public_id` VARCHAR(64) DEFAULT NULL;\n";
    $sql .= "-- Populate with random hex tokens (run via PHP script for safety)\n";
    file_put_contents($sqlFile, $sql);
    echo "Wrote migration SQL to $sqlFile\n";

} catch (Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
