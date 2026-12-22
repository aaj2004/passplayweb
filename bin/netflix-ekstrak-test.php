<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }

require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';

$db = KoneksiBasisData::connection();
$checks = 0;
$failed = 0;

$assert = static function (bool $cond, string $label, string $detail = '') use (&$checks, &$failed): void {
    $checks++;
    echo ($cond ? '[PASS] ' : '[FAIL] ') . $label . ($cond || $detail === '' ? '' : " ({$detail})") . PHP_EOL;
    if (!$cond) $failed++;
};

$http = static function (string $method, string $path, array $body = [], string $cookieFile = '', string $csrf = ''): array {
    $ch = curl_init('http://127.0.0.1:8080/api' . $path);
    $headers = ['Accept: application/json'];
    if ($csrf !== '') $headers[] = 'X-CSRF-Token: ' . $csrf;
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 20,
    ];
    if ($cookieFile !== '') {
        $opts[CURLOPT_COOKIEJAR] = $cookieFile;
        $opts[CURLOPT_COOKIEFILE] = $cookieFile;
    }
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [
        'status' => $code,
        'error' => $err,
        'raw' => (string)$raw,
        'json' => $raw ? (json_decode((string)$raw, true) ?: []) : [],
    ];
};

$tmpDir = sys_get_temp_dir();
$ownerCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_nf_owner_' . getmypid() . '.cookies';
$opCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_nf_op_' . getmypid() . '.cookies';
$ownerId = null;
$opId = null;
$slotId1 = null;
$slotIdAnti = null;
$saleIds = [];
$savedBot = $db->query("SELECT nilai FROM pengaturan WHERE kunci = 'netflix_ekstrak_bot' LIMIT 1")->fetchColumn();

try {
    // 1. Cek skema stok & penjualan Netflix
    $colsSlot = array_column($db->query('SHOW COLUMNS FROM netflix_cookie_ekstrak')->fetchAll(), 'Field');
    foreach (['label', 'cookie_netflix', 'tipe_stok', 'kuota_maks', 'terpakai', 'link_pc', 'link_mobile', 'link_tv', 'expires_at', 'status'] as $col) {
        $assert(in_array($col, $colsSlot, true), "Kolom netflix_cookie_ekstrak.{$col} tersedia");
    }
    $colsJual = array_column($db->query('SHOW COLUMNS FROM netflix_penjualan')->fetchAll(), 'Field');
    foreach (['nomor', 'cookie_slot_id', 'paket', 'harga_jual', 'nama_pembeli', 'status_bayar'] as $col) {
        $assert(in_array($col, $colsJual, true), "Kolom netflix_penjualan.{$col} tersedia");
    }
    $assert(is_string($savedBot) && $savedBot !== '', 'Pengaturan default netflix_ekstrak_bot tersimpan', (string)$savedBot);

    // 2. Buat akun Owner & Operator sementara
    $passPlain = 'PassPlayTest#2026!';
    $passHash = password_hash($passPlain, PASSWORD_DEFAULT);
    $tag = bin2hex(random_bytes(3));
    $ownerEmail = "nf.owner.{$tag}@passplay.test";
    $opEmail = "nf.operator.{$tag}@passplay.test";

    $db->prepare("INSERT INTO pengguna (nama, email, kata_sandi, peran, aktif) VALUES (?, ?, ?, 'pemilik', 1)")
       ->execute(["NF Owner {$tag}", $ownerEmail, $passHash]);
    $ownerId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO pengguna (nama, email, kata_sandi, peran, aktif) VALUES (?, ?, ?, 'karyawan', 1)")
       ->execute(["NF Operator {$tag}", $opEmail, $passHash]);
    $opId = (int)$db->lastInsertId();

    // 3. Login Owner & siapkan 2 slot stok (1U1P kuota 1 & Anti Limit kuota 2)
    $csrfOwner = ($http('GET', '/csrf', [], $ownerCookie))['json']['data']['token'] ?? '';
    $loginOwner = $http('POST', '/masuk', ['email' => $ownerEmail, 'kata_sandi' => $passPlain], $ownerCookie, $csrfOwner);
    $csrfOwner = $loginOwner['json']['data']['csrf'] ?? $csrfOwner;
    $assert($loginOwner['status'] === 200, 'Login Owner uji berhasil');

    $badCookie = $http('POST', '/netflix-ekstrak', [
        'label' => "Netflix Uji {$tag}",
        'cookie_netflix' => 'short123',
    ], $ownerCookie, $csrfOwner);
    $assert($badCookie['status'] === 422, 'Cookie terlalu pendek ditolak 422');

    $secretCookieVal = "v%3D3%26ct%3DTestTokenSecretXYZ{$tag}1234567890";
    $okCreate1 = $http('POST', '/netflix-ekstrak', [
        'label' => "Netflix 1U1P {$tag}",
        'cookie_netflix' => $secretCookieVal,
        'tipe_stok' => '1u1p',
        'kuota_maks' => 1,
        'aktif' => true,
        'ekstrak_sekarang' => false,
    ], $ownerCookie, $csrfOwner);
    $slotId1 = (int)($okCreate1['json']['data']['id'] ?? 0);
    $assert($okCreate1['status'] === 201 && $slotId1 > 0, 'Owner berhasil membuat stok cookie 1U1P kuota 1');

    $okCreateAnti = $http('POST', '/netflix-ekstrak', [
        'label' => "Netflix Anti Limit {$tag}",
        'cookie_netflix' => $secretCookieVal,
        'tipe_stok' => 'anti_limit',
        'kuota_maks' => 2,
        'aktif' => true,
        'ekstrak_sekarang' => false,
    ], $ownerCookie, $csrfOwner);
    $slotIdAnti = (int)($okCreateAnti['json']['data']['id'] ?? 0);
    $assert($okCreateAnti['status'] === 201 && $slotIdAnti > 0, 'Owner berhasil membuat stok cookie Anti Limit kuota 2');

    // Simulasikan link hasil ekstrak & expires lampau (untuk uji link_kedaluwarsa)
    $db->prepare("UPDATE netflix_cookie_ekstrak SET status='valid', expires_at='2026-11-23 19:47:23', link_pc=?, link_mobile=?, link_tv=? WHERE id=?")
       ->execute([
           'https://netflix.com/?nftoken=pc_test_' . $tag,
           'https://netflix.com/?nftoken=mob_test_' . $tag,
           'https://netflix.com/tv9?nftoken=tv_test_' . $tag,
           $slotId1,
       ]);

    // 4. Login Operator & uji masking + catat penjualan 1U1P (15.000) & Anti Limit (20.000)
    $csrfOp = ($http('GET', '/csrf', [], $opCookie))['json']['data']['token'] ?? '';
    $loginOp = $http('POST', '/masuk', ['email' => $opEmail, 'kata_sandi' => $passPlain], $opCookie, $csrfOp);
    $csrfOp = $loginOp['json']['data']['csrf'] ?? $csrfOp;
    $assert($loginOp['status'] === 200, 'Login Operator uji berhasil');

    $opGet = $http('GET', '/netflix-ekstrak', [], $opCookie, $csrfOp);
    $opCfg = $opGet['json']['data']['pengaturan'] ?? [];
    $assert(!array_key_exists('username_bot', $opCfg), 'Username bot disembunyikan dari Operator');

    $foundOpItem = null;
    foreach ($opGet['json']['data']['items'] ?? [] as $it) {
        if ((int)($it['id'] ?? 0) === $slotId1) {
            $foundOpItem = $it;
            break;
        }
    }
    $assert($foundOpItem !== null && !array_key_exists('cookie_netflix', $foundOpItem ?? []), 'Raw cookie tidak dikirim ke Operator');
    $assert(($foundOpItem['link_kedaluwarsa'] ?? false) === true, 'Link lampau terdeteksi otomatis sebagai kedaluwarsa');
    $assert(($foundOpItem['link_pc'] ?? '') === "https://netflix.com/?nftoken=pc_test_{$tag}" && ($foundOpItem['link_mobile'] ?? '') === "https://netflix.com/?nftoken=mob_test_{$tag}" && ($foundOpItem['link_tv'] ?? '') === "https://netflix.com/tv9?nftoken=tv_test_{$tag}", 'Operator mendapat ke-3 link akses (PC, Mobile, TV)');

    // Uji mismatch tipe (slot 1u1p tidak boleh dipakai jual anti_limit)
    $mismatchSale = $http('POST', '/netflix-penjualan', [
        'paket' => 'anti_limit',
        'cookie_slot_id' => $slotId1,
        'nama_pembeli' => "Buyer Salah Slot {$tag}",
    ], $opCookie, $csrfOp);
    $assert($mismatchSale['status'] === 422, 'Penjualan Anti Limit ditolak pada slot khusus 1U1P');

    // Catat 1U1P sebagai Operator (walau kirim harga_jual palsu 1000, server kunci 15000 untuk Operator)
    $sale1u1p = $http('POST', '/netflix-penjualan', [
        'paket' => '1u1p',
        'cookie_slot_id' => $slotId1,
        'nama_pembeli' => "Budi 1U1P {$tag}",
        'kontak_pembeli' => '081234567890',
        'profil_pin' => 'Profil 1 · PIN 1111',
        'harga_jual' => 1000,
    ], $opCookie, $csrfOp);
    $s1Id = (int)($sale1u1p['json']['data']['item']['id'] ?? 0);
    if ($s1Id > 0) $saleIds[] = $s1Id;
    $assert($sale1u1p['status'] === 201 && (float)($sale1u1p['json']['data']['item']['harga_jual'] ?? 0) === 15000.0, 'Penjualan Netflix 1U1P tercatat Rp 15.000 (harga operator dikunci)');

    // Kuota slot 1U1P tadi kuota_maks=1 -> sekarang harus penuh (0 sisa)
    $overQuota = $http('POST', '/netflix-penjualan', [
        'paket' => '1u1p',
        'cookie_slot_id' => $slotId1,
        'nama_pembeli' => "Buyer Over Kuota {$tag}",
    ], $opCookie, $csrfOp);
    $assert($overQuota['status'] === 422, 'Penjualan melebihi kuota stok slot ditolak 422');

    // Catat Anti Limit Rp 20.000
    $saleAnti = $http('POST', '/netflix-penjualan', [
        'paket' => 'anti_limit',
        'cookie_slot_id' => $slotIdAnti,
        'nama_pembeli' => "Sari Anti Limit {$tag}",
        'profil_pin' => 'Profil 2 · PIN 2222',
    ], $opCookie, $csrfOp);
    $sAntiId = (int)($saleAnti['json']['data']['item']['id'] ?? 0);
    if ($sAntiId > 0) $saleIds[] = $sAntiId;
    $assert($saleAnti['status'] === 201 && (float)($saleAnti['json']['data']['item']['harga_jual'] ?? 0) === 20000.0, 'Penjualan Netflix Anti Limit tercatat Rp 20.000');

    // Operator dilarang refund (403)
    $opRefund = $http('PATCH', "/netflix-penjualan/{$s1Id}", ['status_bayar' => 'refund'], $opCookie, $csrfOp);
    $assert($opRefund['status'] === 403, 'Operator ditolak 403 saat mencoba refund penjualan');

    // Owner refund penjualan s1 -> kuota slot1 harus kembali sisa 1
    $ownerRefund = $http('PATCH', "/netflix-penjualan/{$s1Id}", ['status_bayar' => 'refund'], $ownerCookie, $csrfOwner);
    $assert($ownerRefund['status'] === 200, 'Owner berhasil refund penjualan 1U1P');
    $slot1After = $db->prepare('SELECT terpakai, kuota_maks FROM netflix_cookie_ekstrak WHERE id = ?');
    $slot1After->execute([$slotId1]);
    $sl1 = $slot1After->fetch();
    $assert((int)($sl1['terpakai'] ?? -1) === 0, 'Refund mengembalikan kuota terpakai slot cookie menjadi 0');

    // Verifikasi breakdown penjualan GET /api/netflix-penjualan?paket=anti_limit
    $listAnti = $http('GET', '/netflix-penjualan?paket=anti_limit', [], $ownerCookie, $csrfOwner);
    $foundAnti = false;
    foreach ($listAnti['json']['data']['items'] ?? [] as $sr) {
        if ((int)($sr['id'] ?? 0) === $sAntiId && $sr['paket'] === 'anti_limit') {
            $foundAnti = true;
            break;
        }
    }
    $assert($foundAnti, 'Filter GET /api/netflix-penjualan?paket=anti_limit memisahkan penjualan Anti Limit Rp 20.000');

} finally {
    foreach ($saleIds as $sid) {
        $db->prepare('DELETE FROM netflix_penjualan WHERE id = ?')->execute([$sid]);
    }
    foreach (array_filter([$slotId1, $slotIdAnti]) as $id) {
        $db->prepare('DELETE FROM netflix_cookie_ekstrak WHERE id = ?')->execute([$id]);
    }
    foreach (array_filter([$opId, $ownerId]) as $uid) {
        $db->prepare('DELETE FROM log_aktivitas WHERE pengguna_id = ?')->execute([$uid]);
        $db->prepare('DELETE FROM pengguna WHERE id = ?')->execute([$uid]);
    }
    @unlink($ownerCookie);
    @unlink($opCookie);
}

echo PHP_EOL . "Total checks: {$checks}; Failed: {$failed}" . PHP_EOL;
exit($failed ? 1 : 0);
