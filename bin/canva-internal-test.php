<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit("Not found\n"); }

require dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';

$baseUrl = 'http://127.0.0.1:8080/api';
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
        CURLOPT_TIMEOUT => 15,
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

// Temp files & cleanup trackers
$tmpDir = sys_get_temp_dir();
$ownerCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_test_owner_' . getmypid() . '.cookies';
$opCookie = $tmpDir . DIRECTORY_SEPARATOR . 'pp_test_op_' . getmypid() . '.cookies';
$smtpCaptureFile = $tmpDir . DIRECTORY_SEPARATOR . 'pp_smtp_cap_' . getmypid() . '.json';
$smtpScriptFile = $tmpDir . DIRECTORY_SEPARATOR . 'pp_smtp_srv_' . getmypid() . '.py';

$ownerId = null;
$opId = null;
$testProdId = null;
$tmpCapcutId = null;
$smtpProc = null;
$savedPrevEmailCfg = $db->query("SELECT nilai FROM pengaturan WHERE kunci = 'email_smtp_kustom' LIMIT 1")->fetchColumn();

try {
    // 1. Database schema checks
    $cols = array_column($db->query('SHOW COLUMNS FROM produk')->fetchAll(), 'Field');
    $assert(in_array('internal_canva', $cols, true), 'Kolom produk.internal_canva tersedia');
    $assert(in_array('invite_url', $cols, true), 'Kolom produk.invite_url tersedia');
    $canvaFree = $db->query("SELECT id, nama, kode, internal_canva FROM produk WHERE kode = 'CANVA-INT' LIMIT 1")->fetch();
    $assert((bool)$canvaFree && (int)$canvaFree['internal_canva'] === 1 && $canvaFree['nama'] === 'Canva Free', 'Produk internal Canva Free (CANVA-INT) terdaftar');

    // 2. Create temporary Owner & Operator test accounts (safe cleanup at end)
    $passPlain = 'PassPlayTest#2026!';
    $passHash = password_hash($passPlain, PASSWORD_DEFAULT);
    $tag = bin2hex(random_bytes(3));
    $ownerEmail = "e2e.owner.{$tag}@passplay.test";
    $opEmail = "e2e.operator.{$tag}@passplay.test";

    $db->prepare("INSERT INTO pengguna (nama, email, kata_sandi, peran, aktif) VALUES (?, ?, ?, 'pemilik', 1)")
       ->execute(["Owner Uji {$tag}", $ownerEmail, $passHash]);
    $ownerId = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO pengguna (nama, email, kata_sandi, peran, aktif) VALUES (?, ?, ?, 'karyawan', 1)")
       ->execute(["Operator Uji {$tag}", $opEmail, $passHash]);
    $opId = (int)$db->lastInsertId();

    // 3. Login as Owner
    $csrfOwner = ($http('GET', '/csrf', [], $ownerCookie))['json']['data']['token'] ?? '';
    $assert($csrfOwner !== '', 'Owner mendapat token CSRF');
    $loginOwner = $http('POST', '/masuk', ['email' => $ownerEmail, 'kata_sandi' => $passPlain], $ownerCookie, $csrfOwner);
    $csrfOwner = $loginOwner['json']['data']['csrf'] ?? $csrfOwner;
    $assert($loginOwner['status'] === 200, 'Login Owner berhasil', $loginOwner['raw']);

    // 4. Validate Canva-only URL enforcement on POST /api/produk
    $badUrlRes = $http('POST', '/produk', [
        'nama' => "Canva Uji {$tag}",
        'kode' => "CNVUJI-BAD-{$tag}",
        'jenis' => 'undangan',
        'internal_canva' => true,
        'invite_url' => 'https://spotify.com/invite/abc',
    ], $ownerCookie, $csrfOwner);
    $assert($badUrlRes['status'] === 422, 'Domain non-Canva (spotify.com) ditolak 422');

    $httpUrlRes = $http('POST', '/produk', [
        'nama' => "Canva Uji {$tag}",
        'kode' => "CNVUJI-HTTP-{$tag}",
        'jenis' => 'undangan',
        'internal_canva' => true,
        'invite_url' => 'http://www.canva.com/brand/join?token=abc',
    ], $ownerCookie, $csrfOwner);
    $assert($httpUrlRes['status'] === 422, 'Skema non-HTTPS (http://) ditolak 422');

    $okProdRes = $http('POST', '/produk', [
        'nama' => "Canva Free Uji {$tag}",
        'kode' => "CNVUJI-{$tag}",
        'jenis' => 'undangan',
        'internal_canva' => true,
        'invite_url' => 'https://www.canva.com/brand/join?token=initial123',
        'izin_pengalihan' => 'terverifikasi',
        'sumber_perolehan' => 'Internal Test',
        'bukti_izin' => 'Test Bukti',
    ], $ownerCookie, $csrfOwner);
    $assert($okProdRes['status'] === 201 && !empty($okProdRes['json']['data']['id']), 'Pembuatan produk Canva internal dengan https://www.canva.com/... berhasil', $okProdRes['raw']);
    $testProdId = (int)($okProdRes['json']['data']['id'] ?? 0);

    // 5. Owner updates invite_url via PUT /api/produk/{id}
    $putRes = $http('PUT', "/produk/{$testProdId}", [
        'invite_url' => 'https://canva.com/brand/join?token=updated456',
    ], $ownerCookie, $csrfOwner);
    $assert($putRes['status'] === 200, 'Owner berhasil mengubah invite_url produk Canva internal', $putRes['raw']);

    // Verify GET /produk for Owner still returns invite_url
    $ownerProds = $http('GET', '/produk', [], $ownerCookie, $csrfOwner);
    $foundOwnerProd = null;
    foreach (($ownerProds['json']['data'] ?? []) as $p) {
        if ((int)($p['id'] ?? 0) === $testProdId) { $foundOwnerProd = $p; break; }
    }
    $assert(
        $foundOwnerProd && ($foundOwnerProd['invite_url'] ?? '') === 'https://canva.com/brand/join?token=updated456',
        'Owner melihat invite_url terbaru via GET /api/produk'
    );

    // 6. Verify supplier bot recommendations ignore internal_canva product
    $rekRes = $http('GET', '/rekomendasi-tipe-supplier', [], $ownerCookie, $csrfOwner);
    $collidesWithInternal = false;
    foreach (($rekRes['json']['data']['rekomendasi'] ?? []) as $rec) {
        if (str_contains((string)($rec['master_nama'] ?? ''), 'Canva Free')) {
            $collidesWithInternal = true;
        }
    }
    $assert(!$collidesWithInternal, 'Rekomendasi tipe bot supplier mengabaikan produk internal Canva');

    // 6b. Verify supplier_bot_count + sibling supplier copy endpoints
    $capcutProd = null;
    foreach (($ownerProds['json']['data'] ?? []) as $p) {
        if (strtoupper((string)($p['kode'] ?? '')) === 'CAPCUT') { $capcutProd = $p; break; }
    }
    $assert(
        $capcutProd && isset($capcutProd['supplier_bot_count']) && (int)$capcutProd['supplier_bot_count'] >= 1,
        'GET /api/produk mengembalikan supplier_bot_count akurat untuk CAPCUT'
    );
    $tmpVarRes = $http('POST', '/produk', [
        'nama' => 'CapCut',
        'kode' => "CAPCUT-TESTUJI-{$tag}",
        'jenis' => 'stok_unit',
        'memerlukan_durasi' => 1,
        'opsi_durasi' => ['7 hari'],
    ], $ownerCookie, $csrfOwner);
    $tmpCapcutId = (int)($tmpVarRes['json']['data']['id'] ?? 0);
    $assert($tmpVarRes['status'] === 201 && $tmpCapcutId > 0, 'Pembuatan varian sementara CapCut berhasil untuk uji salin supplier');
    if ($tmpCapcutId > 0) {
        $sibRes = $http('GET', "/supplier-bot/saudara?produk_id={$tmpCapcutId}", [], $ownerCookie, $csrfOwner);
        $sibList = $sibRes['json']['data'] ?? [];
        $assert($sibRes['status'] === 200 && count($sibList) >= 1, 'GET /api/supplier-bot/saudara mendeteksi supplier dari varian CAPCUT');
        $copyRes = $http('POST', '/supplier-bot/salin', ['target_produk_id' => $tmpCapcutId], $ownerCookie, $csrfOwner);
        $assert($copyRes['status'] === 200 && (int)($copyRes['json']['data']['disalin'] ?? 0) >= 1, 'POST /api/supplier-bot/salin menghubungkan supplier ke varian baru');
    }

    // 7. Start temporary local Python mock SMTP server on 127.0.0.1:11025
    $pyCode = <<<'PY'
import socket, sys, json, quopri

cap_path = sys.argv[1]
srv = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
srv.bind(('127.0.0.1', 11025))
srv.listen(4)
srv.settimeout(12)

conn, _ = srv.accept()
conn.settimeout(8)
conn.sendall(b"220 passplay-mock-smtp ESMTP\r\n")

mail_from = ""
rcpt_to = []
data_buf = b""
in_data = False
buf = b""

while True:
    chunk = conn.recv(4096)
    if not chunk:
        break
    buf += chunk
    if in_data:
        end_idx = buf.find(b"\r\n.\r\n")
        if end_idx != -1:
            data_buf = buf[:end_idx]
            buf = buf[end_idx + 5:]
            in_data = False
            conn.sendall(b"250 2.0.0 OK queued\r\n")
        continue
    while b"\r\n" in buf:
        line, buf = buf.split(b"\r\n", 1)
        txt = line.decode('utf-8', 'replace')
        up = txt.upper()
        if up.startswith("EHLO") or up.startswith("HELO"):
            conn.sendall(b"250-passplay-mock-smtp\r\n250 SIZE 10485760\r\n")
        elif up.startswith("MAIL FROM:"):
            mail_from = txt[10:].strip()
            conn.sendall(b"250 2.1.0 Ok\r\n")
        elif up.startswith("RCPT TO:"):
            rcpt_to.append(txt[8:].strip())
            conn.sendall(b"250 2.1.5 Ok\r\n")
        elif up == "DATA":
            conn.sendall(b"354 End data with <CR><LF>.<CR><LF>\r\n")
            in_data = True
            end_idx = buf.find(b"\r\n.\r\n")
            if end_idx != -1:
                data_buf = buf[:end_idx]
                buf = buf[end_idx + 5:]
                in_data = False
                conn.sendall(b"250 2.0.0 OK queued\r\n")
            break
        elif up == "QUIT":
            conn.sendall(b"221 Bye\r\n")
            conn.close()
            srv.close()
            decoded = quopri.decodestring(data_buf).decode('utf-8', 'replace')
            with open(cap_path, 'w', encoding='utf-8') as f:
                json.dump({
                    'mail_from': mail_from,
                    'rcpt_to': rcpt_to,
                    'raw': data_buf.decode('utf-8', 'replace'),
                    'decoded': decoded
                }, f)
            sys.exit(0)
        else:
            conn.sendall(b"250 OK\r\n")
PY;
    file_put_contents($smtpScriptFile, $pyCode);
    $pythonExe = 'd:\\Projects\\pro_passplay\\passplay_n8n\\worker\\venv\\Scripts\\python.exe';
    if (!is_file($pythonExe)) $pythonExe = 'python';
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $smtpProc = proc_open("\"{$pythonExe}\" \"{$smtpScriptFile}\" \"{$smtpCaptureFile}\"", $descriptors, $pipes);
    $assert(is_resource($smtpProc), 'Server mock SMTP lokal berhasil dijalankan pada port 11025');
    usleep(350000);

    // 8. Owner sets custom domain sender email via PUT /api/email/pengaturan
    $cfgPut = $http('PUT', '/email/pengaturan', [
        'from_address' => 'undangan@domainkita.id',
        'from_name' => 'PassPlay Domain Resmi',
        'host' => '127.0.0.1',
        'port' => 11025,
        'encryption' => 'none',
        'username' => '',
        'password' => '',
    ], $ownerCookie, $csrfOwner);
    $assert($cfgPut['status'] === 200, 'Owner berhasil mengatur email pengirim custom (domainkita.id)', $cfgPut['raw']);

    // 9. Login as Operator (karyawan) & test security boundaries + sending invite
    $csrfOp = ($http('GET', '/csrf', [], $opCookie))['json']['data']['token'] ?? '';
    $loginOp = $http('POST', '/masuk', ['email' => $opEmail, 'kata_sandi' => $passPlain], $opCookie, $csrfOp);
    $csrfOp = $loginOp['json']['data']['csrf'] ?? $csrfOp;
    $assert($loginOp['status'] === 200, 'Login Operator (karyawan) berhasil');

    // Operator cannot see invite_url in GET /api/produk
    $opProds = $http('GET', '/produk', [], $opCookie, $csrfOp);
    $foundOpProd = null;
    foreach (($opProds['json']['data'] ?? []) as $p) {
        if ((int)($p['id'] ?? 0) === $testProdId) { $foundOpProd = $p; break; }
    }
    $assert(
        $foundOpProd && !array_key_exists('invite_url', $foundOpProd) && ($foundOpProd['invite_url_tersedia'] ?? false) === true,
        'Security: Operator TIDAK menerima raw invite_url dari GET /api/produk'
    );

    // Operator cannot edit produk or email settings
    $opEditRes = $http('PUT', "/produk/{$testProdId}", ['invite_url' => 'https://www.canva.com/hack'], $opCookie, $csrfOp);
    $assert($opEditRes['status'] === 403, 'Security: Operator ditolak 403 saat mencoba mengubah invite_url');

    $opCfgRes = $http('PUT', '/email/pengaturan', ['from_address' => 'hack@evil.test', 'from_name' => 'Hack'], $opCookie, $csrfOp);
    $assert($opCfgRes['status'] === 403, 'Security: Operator ditolak 403 saat mencoba mengubah email pengirim');

    $opManualSend = $http('POST', '/email/kirim', [
        'penerima' => 'buyer@contoh.test',
        'tautan_undangan' => 'https://www.canva.com/brand/join?token=arbitrary',
    ], $opCookie, $csrfOp);
    $assert($opManualSend['status'] === 422, 'Security: Operator ditolak saat mencoba mengirim URL manual tanpa produk_id');

    // Operator sends Canva invite ONLY with produk_id + buyer email!
    $opSendRes = $http('POST', '/email/kirim', [
        'produk_id' => $testProdId,
        'penerima' => 'pembeli@contoh.test',
        'nama_penerima' => 'Budi Santoso',
        'subjek' => 'Undangan Canva Pro Anda — PassPlay',
    ], $opCookie, $csrfOp);
    $assert($opSendRes['status'] === 200, 'Operator berhasil mengirim undangan Canva ke buyer menggunakan produk_id', $opSendRes['raw']);

    // Wait briefly for SMTP script to finish writing capture
    for ($i = 0; $i < 20 && !is_file($smtpCaptureFile); $i++) usleep(100000);
    $assert(is_file($smtpCaptureFile), 'Mock SMTP menerima email terkirim');
    if (is_file($smtpCaptureFile)) {
        $cap = json_decode((string)file_get_contents($smtpCaptureFile), true) ?: [];
        $bodyDecoded = (string)($cap['decoded'] ?? '') . "\n" . (string)($cap['raw'] ?? '');
        $assert(str_contains((string)($cap['mail_from'] ?? ''), 'undangan@domainkita.id'), 'SMTP MAIL FROM memakai email domain custom (undangan@domainkita.id)', (string)($cap['mail_from'] ?? ''));
        $assert(str_contains(implode(',', $cap['rcpt_to'] ?? []), 'pembeli@contoh.test'), 'SMTP RCPT TO tepat ke pembeli@contoh.test');
        $assert(str_contains($bodyDecoded, 'PassPlay Domain Resmi'), 'Email HTML menyertakan nama pengirim custom');
        $assert(str_contains($bodyDecoded, '#0061e0') && str_contains($bodyDecoded, 'Buka Undangan Canva Pro'), 'Email HTML memiliki tombol biru (#0061e0) "Buka Undangan Canva Pro"');
        $assert(str_contains($bodyDecoded, 'https://canva.com/brand/join?token=updated456'), 'Email HTML menautkan invite_url terbaru dari Owner');
    }

    // Operator can view own send history
    $opHist = $http('GET', '/email/riwayat', [], $opCookie, $csrfOp);
    $assert($opHist['status'] === 200 && count($opHist['json']['data'] ?? []) >= 1, 'Operator melihat riwayat pengiriman email miliknya');

} finally {
    if ($smtpProc && is_resource($smtpProc)) {
        @proc_terminate($smtpProc);
        @proc_close($smtpProc);
    }
    if ($savedPrevEmailCfg !== false && $savedPrevEmailCfg !== null) {
        $db->prepare("INSERT INTO pengaturan(kunci,nilai,diubah_pada) VALUES('email_smtp_kustom',?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)")->execute([$savedPrevEmailCfg]);
    } else {
        $db->exec("DELETE FROM pengaturan WHERE kunci = 'email_smtp_kustom'");
    }
    if ($opId) {
        $db->prepare('DELETE FROM email_log WHERE dibuat_oleh = ?')->execute([$opId]);
        $db->prepare('DELETE FROM log_aktivitas WHERE pengguna_id = ?')->execute([$opId]);
    }
    if ($ownerId) {
        $db->prepare('DELETE FROM email_log WHERE dibuat_oleh = ?')->execute([$ownerId]);
        $db->prepare('DELETE FROM log_aktivitas WHERE pengguna_id = ?')->execute([$ownerId]);
    }
    if ($testProdId) {
        $db->prepare('DELETE FROM produk WHERE id = ?')->execute([$testProdId]);
    }
    if ($tmpCapcutId) {
        $db->prepare('DELETE FROM produk_supplier_bot WHERE produk_id = ?')->execute([$tmpCapcutId]);
        $db->prepare('DELETE FROM produk WHERE id = ?')->execute([$tmpCapcutId]);
    }
    foreach (array_filter([$opId, $ownerId]) as $uid) {
        $db->prepare('DELETE FROM pengguna WHERE id = ?')->execute([$uid]);
    }
    @unlink($ownerCookie);
    @unlink($opCookie);
    @unlink($smtpCaptureFile);
    @unlink($smtpScriptFile);
}

echo PHP_EOL . "Total checks: {$checks}; Failed: {$failed}" . PHP_EOL;
exit($failed ? 1 : 0);
