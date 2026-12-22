<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }
if ($argc < 3) {
    fwrite(STDERR, "Usage: php create-owner.php \"Owner Name\" email@domain.com\n");
    exit(1);
}
$nama = trim($argv[1]);
$email = strtolower(trim($argv[2]));
if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Name or email is invalid.\n"); exit(1);
}
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') { @shell_exec('stty -echo'); }
fwrite(STDOUT, "Enter owner password (minimum 14 characters): ");
$password = rtrim((string)fgets(STDIN), "\r\n");
fwrite(STDOUT, "\nConfirm password: ");
$confirm = rtrim((string)fgets(STDIN), "\r\n");
if (function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/') { @shell_exec('stty echo'); }
fwrite(STDOUT, "\n");
if (strlen($password) < 14 || !hash_equals($password, $confirm)) {
    fwrite(STDERR, "Password must be at least 14 characters and match confirmation.\n"); exit(1);
}
$db = KoneksiBasisData::connection();
$db->beginTransaction();
try {
    $db->exec("INSERT IGNORE INTO pengaturan(kunci,nilai) VALUES('inisialisasi_pemilik','0')");
    $lock = $db->query("SELECT nilai FROM pengaturan WHERE kunci='inisialisasi_pemilik' FOR UPDATE")->fetchColumn();
    $q = $db->query("SELECT COUNT(*) FROM pengguna WHERE peran='pemilik'");
    if ((int)$q->fetchColumn() > 0 || $lock === '1') throw new RuntimeException('Owner account already exists.');
    $q = $db->prepare("INSERT INTO pengguna(nama,email,kata_sandi,peran) VALUES(?,?,?,'pemilik')");
    $q->execute([$nama, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $db->prepare("UPDATE pengaturan SET nilai='1' WHERE kunci='inisialisasi_pemilik'")->execute();
    $db->commit();
    fwrite(STDOUT, "Owner account created successfully. Store your credentials securely.\n");
} catch (Throwable $e) {
    $db->rollBack(); fwrite(STDERR, $e->getMessage() . "\n"); exit(1);
} finally { unset($password, $confirm); }
