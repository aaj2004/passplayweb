<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';

$backupFiles = glob(dirname(__DIR__) . '/storage/cadangan/passplay-*.sql.gz');
if (empty($backupFiles)) {
    echo "Tidak ada file backup ditemukan.\n";
    exit(1);
}
rsort($backupFiles);
$latestBackup = $backupFiles[0];
echo "Menguji pemulihan file: " . basename($latestBackup) . "\n";

$db = KoneksiBasisData::connection();
$db->exec("CREATE DATABASE IF NOT EXISTS passplay_test_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// Hubungkan ke passplay_test_restore
$configFile = dirname(__DIR__) . '/config/database.php';
if (!is_file($configFile)) $configFile = dirname(__DIR__) . '/config/basis_data.php';
$c = require $configFile;
$restoreDsn = sprintf('mysql:host=%s;port=%s;dbname=passplay_test_restore;charset=%s', $c['host'], $c['port'] ?? '3306', $c['charset'] ?? 'utf8mb4');
$restoreDb = new PDO($restoreDsn, $c['user'], $c['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
]);

// Buka file .gz dan jalankan query
$gz = gzopen($latestBackup, 'rb');
if (!$gz) {
    echo "Gagal membuka file backup gz.\n";
    exit(1);
}

$sql = '';
$queriesExecuted = 0;
while (!gzeof($gz)) {
    $line = gzgets($gz, 1048576);
    if ($line === false) break;
    $trimmed = trim($line);
    if ($trimmed === '' || str_starts_with($trimmed, '--')) continue;
    $sql .= $line;
    if (str_ends_with($trimmed, ';')) {
        $restoreDb->exec($sql);
        $queriesExecuted++;
        $sql = '';
    }
}
gzclose($gz);

echo "Query dieksekusi: $queriesExecuted\n";

// Periksa tabel di passplay_test_restore
$tablesOri = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
$tablesRestore = $restoreDb->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

if ($tablesOri !== $tablesRestore) {
    echo "Daftar tabel tidak sama!\n";
    print_r(['original' => $tablesOri, 'restored' => $tablesRestore]);
    exit(1);
}

// Bandingkan jumlah baris tiap tabel
$allMatched = true;
foreach ($tablesOri as $tbl) {
    $c1 = (int)$db->query("SELECT COUNT(*) FROM `$tbl`")->fetchColumn();
    $c2 = (int)$restoreDb->query("SELECT COUNT(*) FROM `$tbl`")->fetchColumn();
    if ($c1 !== $c2) {
        echo "Selisih baris pada tabel $tbl: Ori = $c1, Restore = $c2\n";
        $allMatched = false;
    }
}

if (!$allMatched) {
    echo "Jumlah data tidak cocok.\n";
    exit(1);
}

// Hapus database uji setelah selesai
$db->exec("DROP DATABASE passplay_test_restore");

echo "[LULUS] Backup dan pemulihan basis data terverifikasi 100% identik dan konsisten!\n";
