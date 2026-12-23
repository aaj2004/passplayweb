<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';

final class SmtpTester {
    private string $baseUrl;
    private ?string $cookieFile;
    private ?string $csrfToken = null;

    public function __construct(string $baseUrl = 'http://127.0.0.1:8080') {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'pp_smtp_cookie_');
    }

    public function __destruct() {
        if ($this->cookieFile && file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function request(string $method, string $path, ?array $data = null): array {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $this->cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $this->cookieFile);
        
        $reqHeaders = ['Accept: application/json'];
        if ($this->csrfToken) {
            $reqHeaders[] = 'X-CSRF-Token: ' . $this->csrfToken;
        }

        if ($data !== null) {
            $reqHeaders[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_SLASHES));
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => json_decode((string)$raw, true),
            'raw' => $raw,
        ];
    }

    public function setCsrf(string $token): void {
        $this->csrfToken = $token;
    }
}

function assertSmtp(bool $condition, string $label): void {
    if (!$condition) {
        echo "[\033[31mGAGAL\033[0m] $label\n";
        exit(1);
    }
    echo "[\033[32mLULUS\033[0m] $label\n";
}

echo "=== MEMULAI PENGUJIAN INTEGRASI SMTP ===\n";

$tester = new SmtpTester();

// 1. Ambil CSRF & Login Pemilik
$res = $tester->request('GET', '/api/csrf');
$tester->setCsrf($res['body']['data']['token'] ?? '');

$res = $tester->request('POST', '/api/masuk', [
    'email' => 'pemilik@passplay.test',
    'kata_sandi' => 'Rahasia12345678#'
]);
assertSmtp($res['status'] === 200, 'Login pemilik untuk uji SMTP');
$tester->setCsrf($res['body']['data']['csrf'] ?? '');

// 2. Uji kirim email dengan domain yang TIDAK diizinkan (evil.com)
$res = $tester->request('POST', '/api/email/kirim', [
    'penerima' => 'target@customer.id',
    'nama_penerima' => 'Target Customer',
    'subjek' => 'Undangan Akun',
    'tautan_undangan' => 'https://evil.com/invite'
]);
assertSmtp($res['status'] === 422, 'Domain tidak diizinkan ditolak (422)');

// 3. Uji kirim email non-HTTPS (http://canva.com)
$res = $tester->request('POST', '/api/email/kirim', [
    'penerima' => 'target@customer.id',
    'nama_penerima' => 'Target Customer',
    'subjek' => 'Undangan Akun',
    'tautan_undangan' => 'http://canva.com/brand/join'
]);
assertSmtp($res['status'] === 422, 'Tautan non-HTTPS ditolak (422)');

// 4. Jalankan mock SMTP server di background menggunakan python
$proc = proc_open('python ' . escapeshellarg(__DIR__ . '/mock_smtp.py'), [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
], $pipes);

// Tunggu 'READY'
$ready = trim((string)fgets($pipes[1]));
assertSmtp($ready === 'READY', 'Mock SMTP server aktif dan siap pada port 1025');

// 5. Uji kirim email valid ke mock SMTP
$res = $tester->request('POST', '/api/email/kirim', [
    'penerima' => 'pelanggan@domain.id',
    'nama_penerima' => 'Pelanggan Setia',
    'subjek' => 'Undangan Resmi Canva Pro',
    'tautan_undangan' => 'https://canva.com/brand/join?team=123'
]);

$done = trim((string)fgets($pipes[1]));
proc_close($proc);

assertSmtp($res['status'] === 200, 'Pengiriman email via SMTP berhasil (200 OK)');
$emailId = (int)($res['body']['data']['id'] ?? 0);

// 6. Verifikasi log email di database
$db = KoneksiBasisData::connection();
$q = $db->prepare('SELECT status, dikirim_pada FROM email_log WHERE id=?');
$q->execute([$emailId]);
$log = $q->fetch();
assertSmtp($log && $log['status'] === 'terkirim' && !empty($log['dikirim_pada']), 'Catatan email_log berstatus terkirim dengan stempel waktu');

echo "=== PENGUJIAN INTEGRASI SMTP SELESAI DAN LULUS ===\n";
