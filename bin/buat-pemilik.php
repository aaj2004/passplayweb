<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Tidak ditemukan\n"); }
if ($argc < 3) {
    fwrite(STDERR, "Cara pakai: php buat-pemilik.php \"Nama Pemilik\" email@domain.id\n");
    exit(1);
}
$nama = trim($argv[1]);
$email = strtolower(trim($argv[2]));
if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Nama atau email tidak valid.\n"); exit(1);
}
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') { @shell_exec('stty -echo'); }
fwrite(STDOUT, "Masukkan kata sandi pemilik (minimal 14 karakter): ");
$password = rtrim((string)fgets(STDIN), "\r\n");
fwrite(STDOUT, "\nKonfirmasi kata sandi: ");
$confirm = rtrim((string)fgets(STDIN), "\r\n");
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') { @shell_exec('stty echo'); }
fwrite(STDOUT, "\n");
if (strlen($password) < 14 || !hash_equals($password, $confirm)) {
    fwrite(STDERR, "Kata sandi minimal 14 karakter dan harus sama dengan konfirmasi.\n"); exit(1);
}
$db = KoneksiBasisData::connection();
$db->beginTransaction();
try {
    $db->exec("INSERT IGNORE INTO pengaturan(kunci,nilai) VALUES('inisialisasi_pemilik','0')");
    $lock = $db->query("SELECT nilai FROM pengaturan WHERE kunci='inisialisasi_pemilik' FOR UPDATE")->fetchColumn();
    $q = $db->query("SELECT COUNT(*) FROM pengguna WHERE peran='pemilik'");
    if ((int)$q->fetchColumn() > 0 || $lock === '1') throw new RuntimeException('Akun pemilik sudah ada.');
    $q = $db->prepare("INSERT INTO pengguna(nama,email,kata_sandi,peran) VALUES(?,?,?,'pemilik')");
    $q->execute([$nama, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $db->prepare("UPDATE pengaturan SET nilai='1' WHERE kunci='inisialisasi_pemilik'")->execute();
    $db->commit();
    fwrite(STDOUT, "Akun pemilik berhasil dibuat. Simpan kredensial dengan aman.\n");
} catch (Throwable $e) {
    $db->rollBack(); fwrite(STDERR, $e->getMessage() . "\n"); exit(1);
} finally { unset($password, $confirm); }
