<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
require dirname(__DIR__) . '/app/Inti/RahasiaLokal.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }

$encryptFlag = in_array('--encrypt', $argv ?? [], true);
$backupKey = trim((string)(getenv('PASSPLAY_BACKUP_KEY') ?: ($_ENV['PASSPLAY_BACKUP_KEY'] ?? '')));
if ($encryptFlag && $backupKey === '') {
    throw new RuntimeException('PASSPLAY_BACKUP_KEY environment variable is required with --encrypt.');
}

$db = KoneksiBasisData::connection();
$dir = dirname(__DIR__) . '/storage/cadangan';
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    throw new RuntimeException('Unable to create backup directory.');
}
chmod($dir, 0700);
$stamp = gmdate('Ymd-His');
$finalGz = $dir . '/passplay-' . $stamp . '.sql.gz';
$final = $backupKey !== '' ? ($finalGz . '.enc') : $finalGz;
$temp = $finalGz . '.' . bin2hex(random_bytes(4)) . '.tmp';
$out = gzopen($temp, 'wb9');
if ($out === false) throw new RuntimeException('Unable to create temporary backup file.');
chmod($temp, 0600);
$write = static function (string $text) use ($out): void {
    if (gzwrite($out, $text) === false) throw new RuntimeException('Failed writing backup stream.');
};
try {
    $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $safe = '`' . str_replace('`', '``', (string)$table) . '`';
        $create = $db->query('SHOW CREATE TABLE ' . $safe)->fetch(PDO::FETCH_NUM);
        if (!$create || empty($create[1])) throw new RuntimeException('Unable to read table structure: ' . $table);
        $write("DROP TABLE IF EXISTS {$safe};\n" . $create[1] . ";\n");
        $rows = $db->query('SELECT * FROM ' . $safe);
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $columns = array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', array_keys($row));
            $values = array_map(static function ($value) use ($db): string {
                if ($value === null) return 'NULL';
                $quoted = $db->quote((string)$value);
                if ($quoted === false) throw new RuntimeException('Unable to quote value for backup.');
                return $quoted;
            }, array_values($row));
            $write('INSERT INTO ' . $safe . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ");\n");
        }
    }
    $write("SET FOREIGN_KEY_CHECKS=1;\n");
    gzclose($out);
    if ($backupKey !== '') {
        $rawGz = file_get_contents($temp);
        @unlink($temp);
        if ($rawGz === false) throw new RuntimeException('Unable to read temporary backup file for encryption.');
        $encData = RahasiaLokal::encryptBackupBlob($rawGz, $backupKey);
        $tempEnc = $final . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tempEnc, $encData, LOCK_EX) === false) throw new RuntimeException('Failed writing encrypted backup file.');
        chmod($tempEnc, 0600);
        if (!rename($tempEnc, $final)) {
            @unlink($tempEnc);
            throw new RuntimeException('Failed to finalize encrypted backup file.');
        }
        chmod($final, 0600);
    } else {
        if (!rename($temp, $final)) throw new RuntimeException('Failed to finalize backup file.');
        chmod($final, 0600);
    }
    foreach (glob($dir . '/passplay-*.sql.gz*') ?: [] as $old) {
        if ($old !== $final && filemtime($old) < time() - 30 * 86400) @unlink($old);
    }
    fwrite(STDOUT, "Backup created successfully: {$final}\n");
    if ($backupKey === '') {
        fwrite(STDOUT, "Note: Set PASSPLAY_BACKUP_KEY to encrypt backups automatically with AES-256-GCM.\n");
    } else {
        fwrite(STDOUT, "Backup encrypted with AES-256-GCM (PPBKv1).\n");
    }
} catch (Throwable $e) {
    @gzclose($out);
    @unlink($temp);
    throw $e;
}
