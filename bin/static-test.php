<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }
$root = dirname(__DIR__, 2);
$checks = 0; $failed = 0;
$assert = static function (bool $condition, string $label) use (&$checks, &$failed): void {
    $checks++;
    echo ($condition ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$condition) $failed++;
};
$files = [
    'index.html','src/main.tsx','src/App.tsx','src/index.css','src/components/ui/button.tsx','src/components/ui/card.tsx','src/lib/utils.ts','package.json',
    'backend/public/api/index.php','backend/database/schema.sql','backend/app/Inti/Keamanan.php',
    'backend/app/Inti/Autentikasi.php','backend/app/Inti/KoneksiBasisData.php',
    'backend/bin/create-owner.php','backend/bin/backup-database.php',
    'docs/ARENHOST-INSTALLATION-GUIDE.md','docs/ACCEPTANCE-TEST-LIST.md'
];
foreach ($files as $file) $assert(is_file($root . '/' . $file), 'File ' . $file);
$html = file_get_contents($root . '/index.html') ?: '';
$assert(str_contains($html, '/src/main.tsx') && is_file($root . '/src/main.tsx'), 'Vite entry point matches source file');
$sql = file_get_contents($root . '/backend/database/schema.sql') ?: '';
foreach (['pengguna','produk','inventaris','mutasi_stok','transaksi','detail_transaksi','detail_inventaris','pelanggan','langganan','pengeluaran','notifikasi','log_aktivitas','email_log','percobaan_masuk','layanan_produk_supplier'] as $table) {
    $assert((bool)preg_match('/CREATE TABLE IF NOT EXISTS\s+' . preg_quote($table, '/') . '\b/i', $sql), 'Table ' . $table);
}
$api = file_get_contents($root . '/backend/public/api/index.php') ?: '';
foreach (['verifyCsrf','password_verify','password_hash','FOR UPDATE','izin_pengalihan','kunci_permintaan','PHPMailer','Hanya pemilik yang dapat memverifikasi izin pengalihan produk.','log-aktivitas'] as $needle) {
    $assert(str_contains($api, $needle), 'API Control ' . $needle);
}
$ui = file_get_contents($root . '/src/App.tsx') ?: '';
foreach (['Masuk ke PassPlay','Dasbor Operasional','Email Center','Notifications','theme'] as $needle) {
    $assert(str_contains($ui, $needle), 'UI element ' . $needle);
}
echo PHP_EOL . "Total checks: {$checks}; Failed: {$failed}" . PHP_EOL;
exit($failed ? 1 : 0);
