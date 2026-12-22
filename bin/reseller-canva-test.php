<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }

require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
require dirname(__DIR__) . '/app/Inti/QrisDinamis.php';
require dirname(__DIR__) . '/app/Inti/ResellerCanvaPublik.php';

$db = KoneksiBasisData::connection();
$checks = 0;
$failed = 0;

$assert = static function (bool $cond, string $label, string $detail = '') use (&$checks, &$failed): void {
    $checks++;
    echo ($cond ? '[PASS] ' : '[FAIL] ') . $label . ($cond || $detail === '' ? '' : " ({$detail})") . PHP_EOL;
    if (!$cond) $failed++;
};

$http = static function (string $method, string $path, array $body = [], string $cookieFile = '', string $csrf = '', array $extraHeaders = []): array {
    $ch = curl_init('http://127.0.0.1:8080/api' . $path);
    $headers = array_merge(['Accept: application/json'], $extraHeaders);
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
$ownerCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_rc_owner_' . getmypid() . '.cookies';
$resellerCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_rc_res_' . getmypid() . '.cookies';
$pubCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_rc_pub_' . getmypid() . '.cookies';

$ownerId = null;
$resellerId = null;
$autoResellerId = null;
$slotId = null;
$kopiKodeTest = '';
$origSettings = [];
$settingKeys = [
    'reseller_harga_1u1p',
    'reseller_harga_anti_limit',
    'reseller_daftar_mandiri_aktif',
    'qris_gopay_merchant_raw',
    'topup_maks_nominal',
    'canva_publik_aktif',
    'canva_publik_limit_harian',
    'canva_publik_limit_ip_harian',
    'canva_iklan_reseller_aktif',
    'canva_kopi_aktif',
    'canva_kopi_link_eksternal',
    'canva_kopi_pesan',
];

try {
    foreach ($settingKeys as $k) {
        $v = $db->query("SELECT nilai FROM pengaturan WHERE kunci = " . $db->quote($k) . " LIMIT 1")->fetchColumn();
        $origSettings[$k] = $v === false ? null : (string)$v;
    }

    // 1. Cek Skema Tabel Migrasi 008 & 009
    $colsUser = array_column($db->query('SHOW COLUMNS FROM pengguna')->fetchAll(), 'Field');
    $assert(in_array('kontak', $colsUser, true), 'Kolom pengguna.kontak tersedia');
    $assert(in_array('status_approval', $colsUser, true), 'Kolom pengguna.status_approval tersedia');
    foreach (['reseller_dompet', 'reseller_mutasi_saldo', 'reseller_topup', 'reseller_netflix_order', 'canva_publik_klaim', 'canva_kopi_dukungan'] as $tbl) {
        $okTbl = (bool)$db->query('SHOW TABLES LIKE ' . $db->quote($tbl))->fetchColumn();
        $assert($okTbl, "Tabel {$tbl} tersedia");
    }

    // 2. Uji QrisDinamis EMVCo & CRC16
    $assert(QrisDinamis::crc16Ccitt('123456789') === '29B1', 'CRC-16/CCITT-FALSE sesuai vektor EMVCo');
    $errNonQris = false;
    try {
        QrisDinamis::validasiQris('gopay://transfer/08123456789');
    } catch (DomainException) {
        $errNonQris = true;
    }
    $assert($errNonQris, 'QrisDinamis menolak QR non-EMVCo (transfer pribadi biasa)');

    $tag26 = '0015ID.CO.GOPAY.WWW011193600914000';
    $baseQr = '00020101021126' . str_pad((string)strlen($tag26), 2, '0', STR_PAD_LEFT) . $tag26 . '5204549953033605802ID5912PASSPLAY UJI6007JAKARTA6105101106304';
    $staticQrSample = $baseQr . QrisDinamis::crc16Ccitt($baseQr);
    $dynQrSample = QrisDinamis::buatDinamis($staticQrSample, 50347);
    $dynInfo = QrisDinamis::validasiQris($dynQrSample);
    $assert($dynInfo['statis'] === false && str_contains($dynQrSample, '540550347'), 'QrisDinamis menyisipkan Tag 54 nominal dan mengubah ke Dinamis (010212)');

    // 3. Uji Publik Canva Status & Keamanan (tanpa login)
    $csrfPub = (string)($http('GET', '/csrf', [], $pubCookie)['json']['data']['token'] ?? '');
    $pubGet = $http('GET', '/publik/canva', [], $pubCookie);
    $assert($pubGet['status'] === 200, 'GET /publik/canva merespons 200 tanpa login');
    $assert(!str_contains($pubGet['raw'], 'invite_url') && !str_contains($pubGet['raw'], 'canva.com/brand'), 'GET /publik/canva tidak membocorkan invite_url');

    // Uji CSRF & Honeypot pada POST /publik/canva/klaim
    $noCsrf = $http('POST', '/publik/canva/klaim', ['nama' => 'Test', 'email' => 'test@example.com'], $pubCookie, '');
    $assert($noCsrf['status'] === 419, 'POST /publik/canva/klaim tanpa CSRF ditolak 419', (string)$noCsrf['status']);

    $honeypotTry = $http('POST', '/publik/canva/klaim', ['nama' => 'Bot', 'email' => 'bot@example.com', 'website_url' => 'https://spam.bot'], $pubCookie, $csrfPub);
    $assert($honeypotTry['status'] === 422, 'Honeypot bot pada /publik/canva/klaim ditolak 422', (string)$honeypotTry['status']);

    // 4. Uji Pendaftaran Mandiri Reseller + Approval Admin
    // Bersihkan sisa log uji @passplay.test agar eksekusi ulang test dalam <1 jam tetap terisolasi
    $db->exec("DELETE FROM log_aktivitas WHERE aksi = 'daftar_reseller' AND CAST(detail_json AS CHAR) LIKE '%@passplay.test%'");
    $tag = bin2hex(random_bytes(3));
    $resEmail = "reseller.uji.{$tag}@passplay.test";
    $resPass = 'ResellerPass#2026';

    $shortPass = $http('POST', '/reseller/daftar', [
        'nama' => 'Reseller Uji',
        'email' => $resEmail,
        'kontak' => '081234567890',
        'kata_sandi' => 'pendek123',
    ], $pubCookie, $csrfPub);
    $assert($shortPass['status'] === 422, 'Daftar reseller sandi < 12 karakter ditolak 422');

    $regOk = $http('POST', '/reseller/daftar', [
        'nama' => "Mitra Uji {$tag}",
        'email' => $resEmail,
        'kontak' => '081234567890',
        'kata_sandi' => $resPass,
    ], $pubCookie, $csrfPub);
    $assert($regOk['status'] === 201, 'Daftar reseller mandiri tersimpan pending (201)', $regOk['raw']);
    $resellerId = (int)$db->query('SELECT id FROM pengguna WHERE email = ' . $db->quote($resEmail))->fetchColumn();

    // Cek login sebelum disetujui: pakai CSRF session $resellerCookie sendiri; sandi salah harus 401 generik, sandi benar -> 403 menunggu ACC
    $csrfResInit = (string)($http('GET', '/csrf', [], $resellerCookie)['json']['data']['token'] ?? '');
    $wrongPwPending = $http('POST', '/masuk', ['email' => $resEmail, 'kata_sandi' => 'SalahTotal12345'], $resellerCookie, $csrfResInit);
    $assert($wrongPwPending['status'] === 401, 'Login reseller pending dgn sandi salah mengembalikan 401 generik (anti-enumerasi)', (string)$wrongPwPending['status']);

    $rightPwPending = $http('POST', '/masuk', ['email' => $resEmail, 'kata_sandi' => $resPass], $resellerCookie, $csrfResInit);
    $assert($rightPwPending['status'] === 403, 'Login reseller pending dgn sandi benar ditolak 403 menunggu persetujuan Admin', (string)$rightPwPending['status']);

    // Cek email duplikat daftar reseller -> 409
    $dupReg = $http('POST', '/reseller/daftar', [
        'nama' => 'Duplikat',
        'email' => $resEmail,
        'kontak' => '081234567890',
        'kata_sandi' => $resPass,
    ], $pubCookie, $csrfPub);
    $assert($dupReg['status'] === 409, 'Pendaftaran reseller dengan email duplikat ditolak 409', (string)$dupReg['status']);

    // 5. Login Owner sementara, setujui Reseller & atur Harga + QRIS GoPay
    $ownerPass = 'OwnerTestSec#2026!';
    $ownerEmail = "owner.rc.{$tag}@passplay.test";
    $db->prepare("INSERT INTO pengguna(nama, email, kata_sandi, peran, aktif, status_approval) VALUES(?, ?, ?, 'pemilik', 1, 'disetujui')")
       ->execute(["Owner RC {$tag}", $ownerEmail, password_hash($ownerPass, PASSWORD_DEFAULT)]);
    $ownerId = (int)$db->lastInsertId();

    $csrfOwn = (string)($http('GET', '/csrf', [], $ownerCookie)['json']['data']['token'] ?? '');
    $ownLogin = $http('POST', '/masuk', ['email' => $ownerEmail, 'kata_sandi' => $ownerPass], $ownerCookie, $csrfOwn);
    $csrfOwn = (string)($ownLogin['json']['data']['csrf'] ?? $csrfOwn);
    $assert($ownLogin['status'] === 200, 'Login Owner sementara berhasil');

    // Cek /karyawan tidak tercampur reseller
    $karyList = $http('GET', '/karyawan', [], $ownerCookie);
    $karyEmails = array_column($karyList['json']['data'] ?? [], 'email');
    $assert(!in_array($resEmail, $karyEmails, true), 'GET /karyawan mengisolasi akun reseller dari daftar operator');

    // Owner ACC reseller
    $accRes = $http('PUT', "/reseller/admin/{$resellerId}/status", ['aksi' => 'setujui'], $ownerCookie, $csrfOwn);
    $assert($accRes['status'] === 200, 'Owner berhasil menyetujui akun reseller', $accRes['raw']);

    // Owner set harga dinamis + string QRIS GoPay
    $setCfg = $http('PUT', '/reseller/admin/pengaturan', [
        'reseller_harga_1u1p' => 12000,
        'reseller_harga_anti_limit' => 17000,
        'reseller_daftar_mandiri_aktif' => true,
        'qris_gopay_merchant_raw' => $staticQrSample,
        'topup_maks_nominal' => 100000,
        'canva_publik_aktif' => true,
        'canva_publik_limit_harian' => 30,
        'canva_publik_limit_ip_harian' => 2,
    ], $ownerCookie, $csrfOwn);
    $assert($setCfg['status'] === 200, 'Owner mengatur harga reseller (12k/17k) & QRIS GoPay Merchant', $setCfg['raw']);

    $admGet = $http('GET', '/reseller/admin', [], $ownerCookie);
    $webhookSecret = (string)($admGet['json']['data']['pengaturan']['topup_webhook_secret'] ?? '');
    $assert(strlen($webhookSecret) >= 24, 'Webhook secret top-up tersedia untuk Owner/Admin');

    // 6. Login Reseller -> Audit Keamanan Firewall Ketat
    $csrfRes = (string)($http('GET', '/csrf', [], $resellerCookie)['json']['data']['token'] ?? '');
    $resLogin = $http('POST', '/masuk', ['email' => $resEmail, 'kata_sandi' => $resPass], $resellerCookie, $csrfRes);
    $csrfRes = (string)($resLogin['json']['data']['csrf'] ?? $csrfRes);
    $assert($resLogin['status'] === 200, 'Reseller yang sudah disetujui berhasil login');

    foreach (['/ringkasan', '/produk', '/netflix-ekstrak', '/pengeluaran', '/karyawan', '/email/riwayat', '/reseller/admin'] as $blockedPath) {
        $blk = $http('GET', $blockedPath, [], $resellerCookie);
        $assert($blk['status'] === 403, "Firewall memblokir Reseller akses GET {$blockedPath} (403)", (string)$blk['status']);
    }
    $blkAdmPut = $http('PUT', '/reseller/admin/pengaturan', ['reseller_harga_1u1p' => 1000], $resellerCookie, $csrfRes);
    $assert($blkAdmPut['status'] === 403, 'Firewall memblokir Reseller ubah harga admin (403)');

    // 7. Uji Top-Up 100rb (harus <= 100.000 dgn kode unik) + Webhook GoPay + Anti Replay
    $topReq = $http('POST', '/reseller/topup', ['nominal' => 100000], $resellerCookie, $csrfRes);
    $topData = $topReq['json']['data'] ?? [];
    $totalBayar = (int)($topData['total_bayar'] ?? 0);
    $assert($topReq['status'] === 201 && $totalBayar >= 99101 && $totalBayar <= 100000, 'Top-up 100k menjaga total_bayar <= Rp 100.000 (0% MDR UMI)', "bayar={$totalBayar}");
    $topQrInfo = QrisDinamis::validasiQris((string)($topData['qris_payload'] ?? ''));
    $assert($topQrInfo['statis'] === false && str_contains((string)$topData['qris_payload'], (string)$totalBayar), 'QRIS top-up reseller valid CRC16 & berisi nominal unik');

    // Webhook dengan secret salah -> 401
    $badHook = $http('POST', '/topup/webhook-mutasi', ['teks' => "Pembayaran QRIS diterima Rp {$totalBayar}"], '', '', ['X-Topup-Webhook-Secret: secret-palsu-123']);
    $assert($badHook['status'] === 401, 'Webhook mutasi secret salah ditolak 401');

    // Webhook teks transfer keluar harus diabaikan
    $outHook = $http('POST', '/topup/webhook-mutasi', ['teks' => "Transfer ke rekening lain Rp {$totalBayar} berhasil"], '', '', ["X-Topup-Webhook-Secret: {$webhookSecret}"]);
    $assert($outHook['status'] === 200 && empty($outHook['json']['data']['cocok']), 'Webhook transfer keluar tidak mengkredit saldo');

    // Webhook mutasi masuk GoPay valid
    $fmtNum = number_format($totalBayar, 0, ',', '.');
    $okHook = $http('POST', '/topup/webhook-mutasi', ['teks' => "GoPay Merchant: Pembayaran QRIS diterima sebesar Rp {$fmtNum}"], '', '', ["X-Topup-Webhook-Secret: {$webhookSecret}"]);
    $assert($okHook['status'] === 200 && !empty($okHook['json']['data']['cocok']), 'Webhook GoPay valid langsung mengkredit saldo reseller', $okHook['raw']);

    // Replay webhook yang sama tidak boleh mengkredit dua kali!
    $replayHook = $http('POST', '/topup/webhook-mutasi', ['teks' => "Pembayaran QRIS diterima sebesar Rp {$fmtNum}"], '', '', ["X-Topup-Webhook-Secret: {$webhookSecret}"]);
    $assert($replayHook['status'] === 200 && empty($replayHook['json']['data']['cocok']), 'Replay webhook kedua kali tidak menggandakan saldo');

    // 8. Uji Aktivasi Netflix Khusus Reseller (1 pilihan device, harga server, anti cookie leak)
    $db->prepare("INSERT INTO netflix_cookie_ekstrak(label, cookie_netflix, tipe_stok, kuota_maks, terpakai, aktif, status, expires_at, link_pc, link_mobile, link_tv, dibuat_oleh) VALUES(?, ?, '1u1p', 2, 0, 1, 'valid', '2099-12-31 23:59:59', 'https://nf.test/pc-rahasia', 'https://nf.test/mobile-ok', 'https://nf.test/tv-rahasia', ?)")
       ->execute(["Slot Uji Reseller {$tag}", 'NetflixId=rahasia_cookie_test_1234567890', $ownerId]);
    $slotId = (int)$db->lastInsertId();

    // Cek ringkasan reseller tidak pernah membocorkan cookie atau link slot mentah
    $ringRes = $http('GET', '/reseller/ringkasan', [], $resellerCookie);
    $assert($ringRes['status'] === 200 && (int)($ringRes['json']['data']['saldo'] ?? 0) === $totalBayar, 'Saldo reseller sesuai setelah webhook top-up');
    $assert(!str_contains($ringRes['raw'], 'rahasia_cookie_test') && !str_contains($ringRes['raw'], '@gemesrorccbot'), 'Ringkasan reseller 100% bebas paparan cookie & bot');

    // Persetujuan ketentuan wajib divalidasi server, bukan hanya checkbox pada UI.
    $actWithoutConsent = $http('POST', '/reseller/netflix/aktifkan', [
        'paket' => '1u1p',
        'perangkat' => 'mobile',
    ], $resellerCookie, $csrfRes);
    $assert($actWithoutConsent['status'] === 422, 'Aktivasi reseller ditolak tanpa persetujuan ketentuan', $actWithoutConsent['raw']);

    // Aktivasi hanya pilih Mobile + coba tamper harga di body (harus tetap potong harga server 12000!)
    $actOk = $http('POST', '/reseller/netflix/aktifkan', [
        'paket' => '1u1p',
        'perangkat' => 'mobile',
        'nama_pembeli' => 'Pembeli WA',
        'setuju_ketentuan' => true,
        'harga_bayar' => 1,
    ], $resellerCookie, $csrfRes);
    $actData = $actOk['json']['data'] ?? [];
    $assert($actOk['status'] === 201, 'Reseller berhasil aktivasi Netflix Mobile (201)', $actOk['raw']);
    $assert(($actData['link_akses'] ?? '') === 'https://nf.test/mobile-ok', 'Reseller hanya menerima link perangkat pilihan (Mobile)');
    $assert(!str_contains($actOk['raw'], 'pc-rahasia') && !str_contains($actOk['raw'], 'tv-rahasia') && !str_contains($actOk['raw'], 'NetflixId='), 'Respons aktivasi tidak membocorkan link device lain atau cookie');
    $assert((float)($actData['harga_bayar'] ?? 0) === 12000.0 && (int)($actData['sisa_saldo'] ?? 0) === ($totalBayar - 12000), 'Harga server 12k dipotong atomik (anti-tampering harga browser)');

    $usedNow = (int)$db->query("SELECT terpakai FROM netflix_cookie_ekstrak WHERE id = {$slotId}")->fetchColumn();
    $assert($usedNow === 1, 'Kuota terpakai slot cookie bertambah 1');

    // Cooldown 10 detik mencegah spam aktivasi Netflix berturut-turut (429)
    $actCooldown = $http('POST', '/reseller/netflix/aktifkan', ['paket' => '1u1p', 'perangkat' => 'pc', 'setuju_ketentuan' => true], $resellerCookie, $csrfRes);
    $assert($actCooldown['status'] === 429, 'Cooldown 10 detik mencegah spam aktivasi Netflix berturut-turut (429)');

    // Uji auto-generate kata sandi unik di POST /reseller/admin dan PUT /reseller/admin/{id}/status
    $autoEmail = "reseller.auto.{$tag}@passplay.test";
    $autoCreated = $http('POST', '/reseller/admin', [
        'nama' => "Mitra Auto {$tag}",
        'email' => $autoEmail,
        'kontak' => '0812999888',
        'auto_generate_password' => true,
        'saldo_awal' => 0,
    ], $ownerCookie, $csrfOwn);
    $autoPass1 = (string)($autoCreated['json']['data']['kata_sandi_dibuat'] ?? '');
    $autoResellerId = (int)($autoCreated['json']['data']['id'] ?? 0);
    $assert($autoCreated['status'] === 201 && strlen($autoPass1) === 16, 'Buat reseller auto-generate menghasilkan kata sandi unik 16 karakter', $autoCreated['raw']);

    $autoCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_rc_auto_' . getmypid() . '.cookies';
    $csrfAuto = (string)($http('GET', '/csrf', [], $autoCookie)['json']['data']['token'] ?? '');
    $loginAuto1 = $http('POST', '/masuk', ['email' => $autoEmail, 'kata_sandi' => $autoPass1], $autoCookie, $csrfAuto);
    $assert($loginAuto1['status'] === 200, 'Reseller berhasil login memakai kata sandi unik auto-generate');
    $csrfAuto2 = (string)($loginAuto1['json']['data']['csrf'] ?? $csrfAuto);

    $resetRes = $http('PUT', "/reseller/admin/{$autoResellerId}/status", ['auto_generate_password' => true], $ownerCookie, $csrfOwn);
    $autoPass2 = (string)($resetRes['json']['data']['kata_sandi_baru'] ?? '');
    $assert($resetRes['status'] === 200 && strlen($autoPass2) === 16 && $autoPass2 !== $autoPass1, 'Reset sandi unik menghasilkan kata sandi baru yang berbeda & valid');
    $revokedOld = $http('GET', '/reseller/ringkasan', [], $autoCookie);
    $assert($revokedOld['status'] === 401, 'Sesi lama reseller otomatis ditolak 401 setelah sandi direset Admin', (string)$revokedOld['status']);
    $csrfAuto3 = (string)($http('GET', '/csrf', [], $autoCookie)['json']['data']['token'] ?? $csrfAuto2);
    $loginAuto2 = $http('POST', '/masuk', ['email' => $autoEmail, 'kata_sandi' => $autoPass2], $autoCookie, $csrfAuto3);
    $assert($loginAuto2['status'] === 200, 'Reseller berhasil login memakai kata sandi unik hasil reset');
    @unlink($autoCookie);

    // Uji Iklan Reseller & Belikan Kopi Admin pada Portal Publik Canva
    $pubAfter = $http('GET', '/publik/canva', [], $pubCookie);
    $iklanData = $pubAfter['json']['data']['iklan_reseller'] ?? [];
    $kopiInfo = $pubAfter['json']['data']['kopi_admin'] ?? [];
    $assert(
        $pubAfter['status'] === 200
        && !empty($iklanData['aktif'])
        && (int)($iklanData['harga_1u1p'] ?? 0) === 12000
        && !empty($kopiInfo['aktif'])
        && !empty($kopiInfo['qris_tersedia'])
        && !str_contains($pubAfter['raw'], $staticQrSample),
        'GET /publik/canva menyertakan iklan reseller & status kopi tanpa membocorkan raw QRIS statis'
    );

    $kopiNoCsrf = $http('POST', '/publik/kopi', ['nominal' => 10000], $pubCookie, '');
    $assert($kopiNoCsrf['status'] === 419, 'POST /publik/kopi tanpa CSRF ditolak 419');

    $kopiOdd = $http('POST', '/publik/kopi', ['nominal' => 5123], $pubCookie, $csrfPub);
    $assert($kopiOdd['status'] === 422, 'POST /publik/kopi nominal bukan kelipatan Rp 1.000 ditolak 422');

    $kopiOk = $http('POST', '/publik/kopi', [
        'nominal' => 10000,
        'nama' => 'Tester Kopi',
        'pesan' => 'Semangat terus admin!',
    ], $pubCookie, $csrfPub);
    $kopiKodeTest = (string)($kopiOk['json']['data']['kode'] ?? '');
    $kopiQrStr = (string)($kopiOk['json']['data']['qris_payload'] ?? '');
    $kopiQrValid = false;
    if ($kopiQrStr !== '') {
        try {
            $qi = QrisDinamis::validasiQris($kopiQrStr);
            $kopiQrValid = ($qi['statis'] === false && str_contains($kopiQrStr, '540510000'));
        } catch (Throwable) {}
    }
    $assert($kopiOk['status'] === 201 && $kopiKodeTest !== '' && $kopiQrValid, 'POST /publik/kopi membuat QRIS dinamis EMVCo nominal Rp 10.000', $kopiOk['raw']);

    $kopiKonf = $http('POST', "/publik/kopi/{$kopiKodeTest}/konfirmasi", [], $pubCookie, $csrfPub);
    $assert($kopiKonf['status'] === 200, 'POST /publik/kopi/{kode}/konfirmasi berhasil');

    $badLink = $http('PUT', '/reseller/admin/pengaturan', [
        'reseller_harga_1u1p' => 12000,
        'reseller_harga_anti_limit' => 17000,
        'reseller_daftar_mandiri_aktif' => true,
        'qris_gopay_merchant_raw' => $staticQrSample,
        'topup_maks_nominal' => 100000,
        'canva_publik_aktif' => true,
        'canva_publik_limit_harian' => 30,
        'canva_publik_limit_ip_harian' => 2,
        'canva_kopi_link_eksternal' => 'javascript:alert(1)',
    ], $ownerCookie, $csrfOwn);
    $assert($badLink['status'] === 422, 'Link dukungan kopi non-HTTPS ditolak 422');

    // Nonaktifkan Canva publik oleh Owner -> publik langsung tertolak
    $offCanva = $http('PUT', '/reseller/admin/pengaturan', [
        'reseller_harga_1u1p' => 12000,
        'reseller_harga_anti_limit' => 17000,
        'reseller_daftar_mandiri_aktif' => false,
        'qris_gopay_merchant_raw' => $staticQrSample,
        'topup_maks_nominal' => 100000,
        'canva_publik_aktif' => false,
        'canva_publik_limit_harian' => 30,
        'canva_publik_limit_ip_harian' => 2,
    ], $ownerCookie, $csrfOwn);
    $assert($offCanva['status'] === 200, 'Owner menonaktifkan Canva publik & daftar mandiri berhasil');
    $klaimClosed = $http('POST', '/publik/canva/klaim', ['nama' => 'Budi', 'email' => 'budi@example.com'], $pubCookie, $csrfPub);
    $assert($klaimClosed['status'] === 422, 'Klaim Canva publik ditolak 422 saat fitur ditutup Owner', (string)$klaimClosed['status']);
    $daftarClosed = $http('POST', '/reseller/daftar', ['nama' => 'Budi', 'email' => 'budi.reg@example.com', 'kontak' => '08123456', 'kata_sandi' => 'PasswordKuat123!'], $pubCookie, $csrfPub);
    $assert($daftarClosed['status'] === 403, 'Pendaftaran mandiri reseller ditolak 403 saat ditutup Owner', (string)$daftarClosed['status']);
} finally {
    // Kembalikan pengaturan asli & bersihkan data uji sementara
    foreach ($origSettings as $k => $v) {
        if ($v === null) {
            $db->prepare('DELETE FROM pengaturan WHERE kunci = ?')->execute([$k]);
        } else {
            $db->prepare('INSERT INTO pengaturan(kunci, nilai) VALUES(?, ?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)')->execute([$k, $v]);
        }
    }
    if ($kopiKodeTest !== '') {
        $db->prepare('DELETE FROM canva_kopi_dukungan WHERE kode = ?')->execute([$kopiKodeTest]);
        $db->prepare("DELETE FROM log_aktivitas WHERE entitas = 'canva_kopi_dukungan'")->execute();
        $db->prepare("DELETE FROM notifikasi WHERE jenis = 'kopi_admin_canva' AND judul LIKE ?")->execute(["%{$kopiKodeTest}%"]);
    }
    if ($resellerId) {
        $db->prepare("DELETE FROM netflix_penjualan WHERE dibuat_oleh = ?")->execute([$resellerId]);
        $db->prepare("DELETE FROM log_aktivitas WHERE entitas = 'reseller_topup' OR entitas = 'reseller_netflix_order'")->execute();
        $db->prepare("DELETE FROM log_aktivitas WHERE aksi = 'daftar_reseller' AND entitas = 'pengguna' AND entitas_id = ?")->execute([$resellerId]);
        $db->prepare("DELETE FROM notifikasi WHERE pengguna_id = ?")->execute([$resellerId]);
        $db->prepare("DELETE FROM pengguna WHERE id = ?")->execute([$resellerId]);
    }
    if ($autoResellerId) {
        $db->prepare("DELETE FROM pengguna WHERE id = ?")->execute([$autoResellerId]);
    }
    if ($slotId) {
        $db->prepare("DELETE FROM netflix_cookie_ekstrak WHERE id = ?")->execute([$slotId]);
    }
    if ($ownerId) {
        $db->prepare("DELETE FROM pengguna WHERE id = ?")->execute([$ownerId]);
    }
    @unlink($ownerCookie);
    @unlink($resellerCookie);
    @unlink($pubCookie);
}

echo PHP_EOL . "Total checks: {$checks}; Failed: {$failed}" . PHP_EOL;
exit($failed ? 1 : 0);
