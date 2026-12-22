<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
require dirname(__DIR__) . '/app/Inti/RahasiaLokal.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Tidak ditemukan\n"); }

$encryptFlag = in_array('--encrypt', $argv ?? [], true);
$backupKey = trim((string)(getenv('PASSPLAY_BACKUP_KEY') ?: ($_ENV['PASSPLAY_BACKUP_KEY'] ?? '')));
if ($encryptFlag && $backupKey === '') {
    throw new RuntimeException('PASSPLAY_BACKUP_KEY harus diset di environment saat menjalankan --encrypt.');
}

$db = KoneksiBasisData::connection();
$dir = dirname(__DIR__) . '/storage/cadangan';
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    throw new RuntimeException('Direktori cadangan tidak dapat dibuat.');
}
chmod($dir, 0700);
$stamp = gmdate('Ymd-His');
$finalGz = $dir . '/passplay-' . $stamp . '.sql.gz';
$final = $backupKey !== '' ? ($finalGz . '.enc') : $finalGz;
$temp = $finalGz . '.' . bin2hex(random_bytes(4)) . '.sementara';
$out = gzopen($temp, 'wb9');
if ($out === false) throw new RuntimeException('Berkas cadangan sementara tidak dapat dibuat.');
chmod($temp, 0600);
$write = static function (string $text) use ($out): void {
    if (gzwrite($out, $text) === false) throw new RuntimeException('Penulisan cadangan gagal.');
};
try {
    $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        $safe = '`' . str_replace('`', '``', (string)$table) . '`';
        $create = $db->query('SHOW CREATE TABLE ' . $safe)->fetch(PDO::FETCH_NUM);
        if (!$create || empty($create[1])) throw new RuntimeException('Struktur tabel tidak dapat dibaca: ' . $table);
        $write("DROP TABLE IF EXISTS {$safe};\n" . $create[1] . ";\n");
        $rows = $db->query('SELECT * FROM ' . $safe);
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $columns = array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', array_keys($row));
            $values = array_map(static function ($value) use ($db): string {
                if ($value === null) return 'NULL';
                $quoted = $db->quote((string)$value);
                if ($quoted === false) throw new RuntimeException('Nilai data tidak dapat dikutip untuk cadangan.');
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
        if ($rawGz === false) throw new RuntimeException('Berkas cadangan sementara gagal dibaca untuk enkripsi.');
        $encData = RahasiaLokal::encryptBackupBlob($rawGz, $backupKey);
        $tempEnc = $final . '.' . bin2hex(random_bytes(4)) . '.sementara';
        if (file_put_contents($tempEnc, $encData, LOCK_EX) === false) throw new RuntimeException('Penulisan berkas cadangan terenkripsi gagal.');
        chmod($tempEnc, 0600);
        if (!rename($tempEnc, $final)) {
            @unlink($tempEnc);
            throw new RuntimeException('Berkas cadangan terenkripsi tidak dapat diselesaikan.');
        }
        chmod($final, 0600);
    } else {
        if (!rename($temp, $final)) throw new RuntimeException('Berkas cadangan tidak dapat diselesaikan.');
        chmod($final, 0600);
    }
    foreach (glob($dir . '/passplay-*.sql.gz*') ?: [] as $old) {
        if ($old !== $final && filemtime($old) < time() - 30 * 86400) @unlink($old);
    }
    fwrite(STDOUT, "Cadangan berhasil dibuat: {$final}\n");
    if ($backupKey === '') {
        fwrite(STDOUT, "Catatan: set environment PASSPLAY_BACKUP_KEY agar berkas cadangan terenkripsi AES-256-GCM otomatis.\n");
    } else {
        fwrite(STDOUT, "Cadangan terenkripsi AES-256-GCM (PPBKv1).\n");
    }
} catch (Throwable $e) {
    @gzclose($out);
    @unlink($temp);
    throw $e;
}
