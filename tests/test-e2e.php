<?php
declare(strict_types=1);

final class ApiTester {
    private string $baseUrl;
    private ?string $cookieFile;
    private ?string $csrfToken = null;

    public function __construct(string $baseUrl = 'http://127.0.0.1:8080') {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'pp_cookie_');
    }

    public function __destruct() {
        if ($this->cookieFile && file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function request(string $method, string $path, ?array $data = null, array $headers = []): array {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $this->cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $this->cookieFile);
        
        $reqHeaders = ['Accept: application/json'];
        if ($this->csrfToken) {
            $reqHeaders[] = 'X-CSRF-Token: ' . $this->csrfToken;
        }
        foreach ($headers as $h) {
            $reqHeaders[] = $h;
        }

        if ($data !== null) {
            $reqHeaders[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_SLASHES));
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException("cURL error on $method $path: $err");
        }

        $json = json_decode($raw, true);
        return [
            'status' => $status,
            'body' => $json,
            'raw' => $raw,
        ];
    }

    public function getCsrf(): ?string {
        return $this->csrfToken;
    }

    public function setCsrf(string $token): void {
        $this->csrfToken = $token;
    }

    public function getCookieFile(): string {
        return $this->cookieFile;
    }
}

function assertTest(bool $condition, string $label): void {
    if (!$condition) {
        echo "[\033[31mGAGAL\033[0m] $label\n";
        exit(1);
    }
    echo "[\033[32mLULUS\033[0m] $label\n";
}

echo "=== MEMULAI PENGUJIAN END-TO-END PASSPLAY ===\n";

$tester = new ApiTester();

// 1. Ambil CSRF token
$res = $tester->request('GET', '/api/csrf');
assertTest($res['status'] === 200 && !empty($res['body']['data']['token']), 'Ambil CSRF token');
$csrf = $res['body']['data']['token'];
$tester->setCsrf($csrf);

// 2. Login gagal dengan kata sandi salah (gunakan email uji agar tidak mengunci akun pemilik)
$res = $tester->request('POST', '/api/masuk', [
    'email' => 'penguji.salah@passplay.test',
    'kata_sandi' => 'SalahSandi123456#'
]);
assertTest($res['status'] === 401, 'Login salah ditolak (401)');

// 3. Login sukses dengan akun pemilik
$res = $tester->request('POST', '/api/masuk', [
    'email' => 'pemilik@passplay.test',
    'kata_sandi' => 'Rahasia12345678#'
]);
assertTest($res['status'] === 200 && $res['body']['data']['pengguna']['peran'] === 'pemilik', 'Login pemilik berhasil (200)');
$newCsrf = $res['body']['data']['csrf'] ?? $res['body']['csrf'] ?? null;
if ($newCsrf) {
    $tester->setCsrf($newCsrf);
}

// 4. Verifikasi sesi (/api/saya)
$res = $tester->request('GET', '/api/saya');
assertTest($res['status'] === 200 && $res['body']['data']['pengguna']['email'] === 'pemilik@passplay.test', 'Verifikasi sesi /api/saya');

// 5. Buat produk baru
$prodCode = 'NETFLIX-TEST-' . time();
$res = $tester->request('POST', '/api/produk', [
    'nama' => 'Netflix 4K Ultra Test',
    'kode' => $prodCode,
    'jenis' => 'stok_unit',
    'harga_modal_default' => 35000,
    'harga_jual_default' => 45000,
    'memerlukan_durasi' => 1,
    'opsi_durasi' => ['30 hari', 'custom'],
    'izin_pengalihan' => 'terverifikasi',
    'sumber_perolehan' => 'Distributor Resmi Test',
    'bukti_izin' => 'INVOICE-TEST-2026',
    'kolom_kustom' => [
        ['kunci' => 'profile_pin', 'label' => 'PIN Profil', 'jenis' => 'angka', 'wajib' => true]
    ]
]);
assertTest($res['status'] === 201 && !empty($res['body']['data']['id']), 'Buat produk berizin terverifikasi');
$prodId = (int)$res['body']['data']['id'];

// 6. Buat pelanggan
$res = $tester->request('POST', '/api/pelanggan', [
    'nama' => 'Budi Santoso',
    'email' => 'budi.santoso@test.id',
    'nomor_hp' => '08123456789',
    'catatan' => 'Pelanggan setia'
]);
assertTest($res['status'] === 201 && !empty($res['body']['data']['id']), 'Buat pelanggan baru (201)');
$custId = (int)$res['body']['data']['id'];

// 7. Masukkan 2 unit inventaris
$res = $tester->request('POST', '/api/inventaris', [
    'produk_id' => $prodId,
    'jumlah' => 2,
    'biaya_modal' => 35000,
    'sumber_perolehan' => 'Distributor Resmi Test',
    'bukti_perolehan' => 'https://example.com/bukti.pdf',
    'status_izin' => 'terverifikasi'
]);
assertTest($res['status'] === 201 && $res['body']['data']['jumlah'] === 2, 'Tambah 2 unit inventaris (201)');

// 8. Coba transaksi tanpa kolom kustom wajib
$idempotencyKey1 = 'req-key-' . bin2hex(random_bytes(16));
$res = $tester->request('POST', '/api/transaksi', [
    'kunci_permintaan' => $idempotencyKey1,
    'pelanggan_id' => $custId,
    'status_bayar' => 'dibayar',
    'items' => [
        [
            'produk_id' => $prodId,
            'jumlah' => 1,
            'durasi_jenis' => 'hari',
            'durasi_nilai' => 30,
            'data_kustom' => [] // missing profile_pin
        ]
    ]
]);
assertTest($res['status'] === 422, 'Transaksi tanpa kolom kustom wajib ditolak (422)');

// 9. Transaksi valid dengan kolom kustom dan durasi
$res = $tester->request('POST', '/api/transaksi', [
    'kunci_permintaan' => $idempotencyKey1,
    'pelanggan_id' => $custId,
    'status_bayar' => 'dibayar',
    'items' => [
        [
            'produk_id' => $prodId,
            'jumlah' => 1,
            'durasi_jenis' => 'hari',
            'durasi_nilai' => 30,
            'data_kustom' => ['profile_pin' => '1234']
        ]
    ]
]);
assertTest($res['status'] === 201 && !empty($res['body']['data']['id']), 'Transaksi 1 unit berhasil dibuat (201)');
$transId = (int)$res['body']['data']['id'];

// 10. Uji Idempotensi: Kirim ulang kunci yang sama
$res = $tester->request('POST', '/api/transaksi', [
    'kunci_permintaan' => $idempotencyKey1,
    'pelanggan_id' => $custId,
    'status_bayar' => 'dibayar',
    'items' => [
        [
            'produk_id' => $prodId,
            'jumlah' => 1,
            'durasi_jenis' => 'hari',
            'durasi_nilai' => 30,
            'data_kustom' => ['profile_pin' => '1234']
        ]
    ]
]);
assertTest($res['status'] === 200 && $res['body']['data']['id'] === $transId, 'Idempotensi: Permintaan duplikat mengembalikan transaksi sebelumnya');

// 11. Perubahan alur status: selesaikan transaksi
$res = $tester->request('PATCH', "/api/transaksi/$transId/status", [
    'status' => 'selesai'
]);
assertTest($res['status'] === 200, 'Perubahan status transaksi menjadi selesai (200)');

// 12. Uji Refund: tanpa alasan minimal 8 karakter -> gagal
$res = $tester->request('PATCH', "/api/transaksi/$transId/status", [
    'status' => 'refund',
    'alasan' => 'pendek',
    'pengembalian_dana_dikonfirmasi' => true
]);
assertTest($res['status'] === 422, 'Refund dengan alasan pendek ditolak (422)');

// 13. Uji Refund: tanpa konfirmasi pengembalian dana -> gagal
$res = $tester->request('PATCH', "/api/transaksi/$transId/status", [
    'status' => 'refund',
    'alasan' => 'Akun mengalami kendala dan dana dikembalikan',
    'pengembalian_dana_dikonfirmasi' => false
]);
assertTest($res['status'] === 422, 'Refund tanpa konfirmasi dana ditolak (422)');

// 14. Uji Refund valid
$res = $tester->request('PATCH', "/api/transaksi/$transId/status", [
    'status' => 'refund',
    'alasan' => 'Pelanggan minta ganti layanan dan dana sudah dikembalikan.',
    'pengembalian_dana_dikonfirmasi' => true
]);
assertTest($res['status'] === 200, 'Refund transaksi berhasil (200)');

// 15. Verifikasi unit inventaris masuk status 'ditahan' (TIDAK kembali ke stok otomatis)
require_once dirname(__DIR__) . '/app/Inti/KoneksiBasisData.php';
$db = KoneksiBasisData::connection();
$q = $db->prepare("SELECT i.id, i.status FROM inventaris i JOIN detail_inventaris di ON di.inventaris_id=i.id JOIN detail_transaksi dt ON dt.id=di.detail_transaksi_id WHERE dt.transaksi_id=?");
$q->execute([$transId]);
$refundedUnit = $q->fetch();
assertTest($refundedUnit && $refundedUnit['status'] === 'ditahan', 'Aturan bisnis: Unit digital masuk status DITAHAN, bukan tersedia otomatis');

// 16. Verifikasi pelepasan unit inventaris ditahan oleh pemilik
$unitId = (int)$refundedUnit['id'];
$res = $tester->request('POST', "/api/inventaris/$unitId/lepaskan", [
    'sudah_diperiksa' => true,
    'alasan' => 'Unit kredensial telah diperiksa ulang dan aman.'
]);
assertTest($res['status'] === 200, 'Pelepasan unit ditahan oleh pemilik berhasil');

$q = $db->prepare("SELECT status FROM inventaris WHERE id=?");
$q->execute([$unitId]);
assertTest($q->fetchColumn() === 'tersedia', 'Status unit kembali ke tersedia setelah diverifikasi');

// 17. Uji Transaksi Bersamaan (Concurrency / Race Condition)
// Stok yang ada saat ini dihitung:
$q = $db->prepare("SELECT COUNT(*) FROM inventaris WHERE produk_id=? AND status='tersedia' AND status_izin='terverifikasi'");
$q->execute([$prodId]);
$availableBefore = (int)$q->fetchColumn();
echo "Stok tersedia untuk pengujian transaksi bersamaan: $availableBefore unit\n";

// Sekarang kita luncurkan 2 proses paralel secara simultan membeli produk yang sama
// menggunakan cURL multi-handle
$mh = curl_multi_init();
$ch1 = curl_init('http://127.0.0.1:8080/api/transaksi');
$ch2 = curl_init('http://127.0.0.1:8080/api/transaksi');

$body1 = json_encode([
    'kunci_permintaan' => 'conc-req-1-' . bin2hex(random_bytes(16)),
    'pelanggan_id' => $custId,
    'status_bayar' => 'dibayar',
    'items' => [
        [
            'produk_id' => $prodId,
            'jumlah' => $availableBefore, // ambil semua sisa stok
            'durasi_jenis' => 'hari',
            'durasi_nilai' => 30,
            'data_kustom' => ['profile_pin' => '9999']
        ]
    ]
], JSON_UNESCAPED_SLASHES);

$body2 = json_encode([
    'kunci_permintaan' => 'conc-req-2-' . bin2hex(random_bytes(16)),
    'pelanggan_id' => $custId,
    'status_bayar' => 'dibayar',
    'items' => [
        [
            'produk_id' => $prodId,
            'jumlah' => $availableBefore, // coba ambil jumlah yang sama secara bersamaan
            'durasi_jenis' => 'hari',
            'durasi_nilai' => 30,
            'data_kustom' => ['profile_pin' => '8888']
        ]
    ]
], JSON_UNESCAPED_SLASHES);

$headers = [
    'Accept: application/json',
    'Content-Type: application/json',
    'X-CSRF-Token: ' . $tester->getCsrf(),
];

$tasks = [
    [$ch1, $body1],
    [$ch2, $body2],
];

foreach ($tasks as [$ch, $b]) {
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $b);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $tester->getCookieFile());
    curl_setopt($ch, CURLOPT_COOKIEJAR, $tester->getCookieFile());
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_multi_add_handle($mh, $ch);
}

$running = null;
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh);
} while ($running > 0);

$res1Raw = curl_multi_getcontent($ch1);
$code1 = curl_getinfo($ch1, CURLINFO_HTTP_CODE);
$res2Raw = curl_multi_getcontent($ch2);
$code2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);

curl_multi_remove_handle($mh, $ch1);
curl_multi_remove_handle($mh, $ch2);
curl_multi_close($mh);
curl_close($ch1);
curl_close($ch2);

$codes = [$code1, $code2];
sort($codes);
// Satu request harus berhasil (201) dan request lainnya harus gagal stok tidak mencukupi (422)
echo "Hasil status transaksi bersamaan: Request A = $code1, Request B = $code2\n";
assertTest($codes === [201, 422], 'Pengujian transaksi bersamaan: Satu berhasil (201) dan satu ditolak kehabisan stok (422), tidak terjadi overselling');

// Sisa stok harus tepat 0
$q = $db->prepare("SELECT COUNT(*) FROM inventaris WHERE produk_id=? AND status='tersedia' AND status_izin='terverifikasi'");
$q->execute([$prodId]);
$availableAfter = (int)$q->fetchColumn();
assertTest($availableAfter === 0, 'Sisa stok tepat 0 (tidak ada saldo negatif atau duplikasi pengeluaran stok)');

// Bersihkan produk uji coba yang baru saja dibuat agar tidak mengotori database toko
$delRes = $tester->request('DELETE', "/api/produk/{$prodId}?force=1");
if ($delRes['status'] !== 200) {
    echo "Pembersihan produk uji coba gagal ({$delRes['status']}): " . json_encode($delRes['body']) . "\n";
} else {
    echo "[LULUS] Pembersihan mandiri data pengujian selesai (database tetap bersih)\n";
}

echo "\n=== SEMUA PENGUJIAN END-TO-END BERHASIL DILALUI DENGAN SUKSES ===\n";
