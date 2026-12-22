<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }
$email = strtolower(trim((string)($argv[1] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php change-password.php email@domain.com\n"); exit(1);
}
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') @shell_exec('stty -echo');
fwrite(STDOUT, 'New password (minimum 14 characters): ');
$password = rtrim((string)fgets(STDIN), "\r\n");
fwrite(STDOUT, "\nConfirm password: ");
$confirm = rtrim((string)fgets(STDIN), "\r\n");
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') @shell_exec('stty echo');
fwrite(STDOUT, "\n");
if (strlen($password) < 14 || !hash_equals($password, $confirm)) {
    fwrite(STDERR, "Password must be at least 14 characters and match confirmation.\n"); exit(1);
}
$db = KoneksiBasisData::connection();
$q = $db->prepare('UPDATE pengguna SET kata_sandi=?,login_gagal=0,terkunci_sampai=NULL,diubah_pada=UTC_TIMESTAMP() WHERE email=?');
$q->execute([password_hash($password, PASSWORD_DEFAULT), $email]);
if ($q->rowCount() === 0) {
    $check = $db->prepare('SELECT id FROM pengguna WHERE email=?'); $check->execute([$email]);
    if (!$check->fetch()) { fwrite(STDERR, "Account not found.\n"); exit(1); }
}
unset($password, $confirm);
fwrite(STDOUT, "Password updated successfully.\n");
