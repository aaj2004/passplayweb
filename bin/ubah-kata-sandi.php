<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Tidak ditemukan\n"); }
$email = strtolower(trim((string)($argv[1] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Cara pakai: php ubah-kata-sandi.php email@domain.id\n"); exit(1);
}
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') @shell_exec('stty -echo');
fwrite(STDOUT, 'Kata sandi baru (minimal 14 karakter): ');
$password = rtrim((string)fgets(STDIN), "\r\n");
fwrite(STDOUT, "\nKonfirmasi kata sandi: ");
$confirm = rtrim((string)fgets(STDIN), "\r\n");
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') @shell_exec('stty echo');
fwrite(STDOUT, "\n");
if (strlen($password) < 14 || !hash_equals($password, $confirm)) {
    fwrite(STDERR, "Kata sandi minimal 14 karakter dan konfirmasi harus sama.\n"); exit(1);
}
$db = KoneksiBasisData::connection();
$q = $db->prepare('UPDATE pengguna SET kata_sandi=?,login_gagal=0,terkunci_sampai=NULL,diubah_pada=UTC_TIMESTAMP() WHERE email=?');
$q->execute([password_hash($password, PASSWORD_DEFAULT), $email]);
if ($q->rowCount() === 0) {
    $check = $db->prepare('SELECT id FROM pengguna WHERE email=?'); $check->execute([$email]);
    if (!$check->fetch()) { fwrite(STDERR, "Akun tidak ditemukan.\n"); exit(1); }
}
unset($password, $confirm);
fwrite(STDOUT, "Kata sandi berhasil diperbarui.\n");
