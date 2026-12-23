<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/app/Inti/KoneksiBasisData.php';
require dirname(__DIR__, 2) . '/app/Inti/Permintaan.php';
require dirname(__DIR__, 2) . '/app/Inti/Keamanan.php';
require dirname(__DIR__, 2) . '/app/Inti/Autentikasi.php';
require dirname(__DIR__, 2) . '/app/Inti/AuditAktivitas.php';
require dirname(__DIR__, 2) . '/app/Inti/Respons.php';
date_default_timezone_set('UTC');

require dirname(__DIR__, 2) . '/app/Inti/TanggalAman.php';
require dirname(__DIR__, 2) . '/app/Inti/QrisDinamis.php';
require dirname(__DIR__, 2) . '/app/Inti/ResellerCanvaPublik.php';
require dirname(__DIR__, 2) . '/app/Inti/RahasiaLokal.php';

function ekstrakHargaDanStok(string $teks): array {
    $teksClean = trim($teks);
    if ($teksClean === '') return ['harga' => 0, 'stok' => 'belum_dicek'];
    $harga = 0;
    if (preg_match('/(?:rp\.?|idr)\s*([0-9]{1,3}(?:[.,][0-9]{3})*(?:[.,][0-9]{2})?|[0-9]+)\b/i', $teksClean, $m)) {
        $rawAmt = preg_replace('/[.,][0-9]{2}$/', '', $m[1]) ?? $m[1];
        $raw = str_replace(['.', ','], '', $rawAmt);
        $harga = (float)$raw;
    } elseif (preg_match('/\b([0-9]+(?:\.[0-9]+)?)\s*k\b/i', $teksClean, $m)) {
        $harga = (float)$m[1] * 1000;
    } elseif (preg_match('/\b([1-9][0-9]{0,2}\.[0-9]{3})\b/', $teksClean, $m)) {
        $harga = (float)str_replace('.', '', $m[1]);
    }
    $lower = strtolower($teksClean);
    $stok = 'tersedia';
    if (preg_match('/(habis|kosong|out of stock|sold out|stok:\s*0\b)/i', $lower)) {
        $stok = 'habis';
    } elseif (preg_match('/(gangguan|maintenance|eror|error|perbaikan)/i', $lower)) {
        $stok = 'gangguan';
    }
    return ['harga' => $harga, 'stok' => $stok];
}

function validasiKolomProduk(array $fields): array {
    if (count($fields) > 40) throw new DomainException('Maksimal 40 kolom tambahan per produk.');
    $hasil = []; $seen = [];
    foreach ($fields as $field) {
        if (!is_array($field)) throw new DomainException('Konfigurasi kolom produk tidak valid.');
        $key = trim((string)($field['kunci'] ?? ''));
        $label = trim((string)($field['label'] ?? ''));
        $type = (string)($field['jenis'] ?? 'teks');
        if (!preg_match('/^[a-z][a-z0-9_]{0,49}$/', $key) || $label === '' || mb_strlen($label) > 80 || isset($seen[$key])) {
            throw new DomainException('Nama atau label kolom produk tidak valid atau duplikat.');
        }
        if (!in_array($type, ['teks','angka','tanggal','tautan'], true)) throw new DomainException('Jenis kolom produk tidak didukung.');
        $seen[$key] = true;
        $hasil[] = ['kunci'=>$key,'label'=>$label,'jenis'=>$type,'wajib'=>!empty($field['wajib'])];
    }
    return $hasil;
}
function validasiDaftarTeks(mixed $items, int $maks = 30): array {
    if (!is_array($items) || count($items) > $maks) throw new DomainException('Daftar pilihan tidak valid.');
    $out=[]; foreach($items as $item){if(!is_string($item)||trim($item)===''||mb_strlen($item)>80)throw new DomainException('Setiap pilihan harus berupa teks maksimal 80 karakter.');$out[]=trim($item);} return array_values(array_unique($out));
}
function normalisasiUsernameBot(string $bot): string {
    $clean = trim($bot);
    if ($clean === '') return '';
    if (str_starts_with($clean, 'https://t.me/')) {
        $clean = '@' . str_replace('/', '', explode('?', substr($clean, 13))[0]);
    } elseif (!str_starts_with($clean, '@')) {
        $clean = '@' . $clean;
    }
    return $clean;
}
function muatBrandingToko(PDO $db): array {
    $st = $db->query("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ('brand_nama', 'brand_subjudul', 'brand_logo_data')");
    $raw = $st ? ($st->fetchAll(PDO::FETCH_KEY_PAIR) ?: []) : [];
    $nama = trim((string)($raw['brand_nama'] ?? ''));
    $subjudul = trim((string)($raw['brand_subjudul'] ?? ''));
    $logoData = trim((string)($raw['brand_logo_data'] ?? ''));
    return [
        'nama' => $nama !== '' ? $nama : 'PassPlay',
        'subjudul' => $subjudul !== '' ? $subjudul : 'RUANG KERJA DIGITAL PASSPLAY',
        'logo_data' => $logoData,
    ];
}
function validasiLogoBrandData(string $raw): string {
    $clean = trim($raw);
    if ($clean === '') return '';
    if (strlen($clean) > 60000) {
        throw new DomainException('Ukuran logo melebihi batas. Pilih gambar yang lebih kecil.');
    }
    if (!preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $clean, $m)) {
        throw new DomainException('Format logo harus berupa gambar PNG, JPG, atau WebP.');
    }
    $bin = base64_decode($m[2], true);
    if ($bin === false || strlen($bin) < 16 || strlen($bin) > 45000) {
        throw new DomainException('Data gambar logo tidak valid atau terlalu besar.');
    }
    $info = @getimagesizefromstring($bin);
    if (!is_array($info) || empty($info[0]) || empty($info[1])) {
        throw new DomainException('Berkas logo bukan gambar yang valid.');
    }
    $w = (int)$info[0];
    $h = (int)$info[1];
    $mime = (string)($info['mime'] ?? '');
    if ($w < 16 || $h < 16 || $w > 512 || $h > 512 || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
        throw new DomainException('Dimensi logo harus 16–512 px dengan format PNG, JPG, atau WebP.');
    }
    return 'data:' . $mime . ';base64,' . base64_encode($bin);
}
function validasiUrlWorker(string $url): string {
    $clean = rtrim(trim($url), '/');
    if ($clean === '') return 'http://127.0.0.1:5050';
    $parts = parse_url($clean);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || !filter_var($clean, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('URL Worker Telegram tidak valid.');
    }
    if (!empty($parts['user']) || !empty($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        throw new RuntimeException('URL Worker Telegram tidak boleh memuat kredensial, query, atau fragment.');
    }
    $scheme = strtolower((string)$parts['scheme']);
    $host = strtolower(trim((string)$parts['host'], '[]'));
    $isLoopback = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
    if ($scheme !== 'https' && !($scheme === 'http' && $isLoopback)) {
        throw new RuntimeException('URL Worker jarak jauh wajib menggunakan HTTPS.');
    }
    return $clean;
}
function bacaKonfigurasiWorker(): array {
    $cfgFile = dirname(__DIR__, 2) . '/config/integrasi_internal.php';
    $cfg = is_file($cfgFile) ? require $cfgFile : [];
    if (!is_array($cfg)) $cfg = [];

    $envMap = [];
    foreach ([
        dirname(__DIR__, 4) . '/passplay_n8n/.env',
        dirname(__DIR__, 3) . '/passplay_n8n/.env',
    ] as $envPath) {
        if (!is_file($envPath)) continue;
        foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $trim = trim($line);
            if ($trim === '' || str_starts_with($trim, '#') || !str_contains($trim, '=')) continue;
            [$k, $v] = explode('=', $trim, 2);
            $envMap[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
        }
        break;
    }

    $pick = static function (array $envNames, string $cfgKey = '', array $dotEnvKeys = []) use ($cfg, $envMap): string {
        foreach ($envNames as $en) {
            $val = trim((string)(getenv($en) ?: ($_ENV[$en] ?? '')));
            if ($val !== '') return $val;
        }
        if ($cfgKey !== '') {
            $cv = trim((string)($cfg[$cfgKey] ?? ''));
            if ($cv !== '') return $cv;
        }
        foreach ($dotEnvKeys as $dk) {
            $dv = trim((string)($envMap[$dk] ?? ''));
            if ($dv !== '') return $dv;
        }
        return '';
    };

    $rawUrl = $pick(['PASSPLAY_WORKER_URL', 'WORKER_BASE_URL'], 'worker_url', ['PASSPLAY_WORKER_URL', 'WORKER_BASE_URL']);
    $url = validasiUrlWorker($rawUrl !== '' ? $rawUrl : 'http://127.0.0.1:5050');
    $key = $pick(['WORKER_API_KEY'], 'worker_api_key', ['WORKER_API_KEY', 'PASSPLAY_INTERNAL_TOKEN']);
    if ($key === '') {
        $key = $pick(['PASSPLAY_INTERNAL_TOKEN'], 'n8n_ingest_token', ['PASSPLAY_INTERNAL_TOKEN']);
    }
    return [
        'url' => $url,
        'key' => $key,
        'cf_id' => $pick(['CF_ACCESS_CLIENT_ID'], 'cf_access_client_id', ['CF_ACCESS_CLIENT_ID']),
        'cf_secret' => $pick(['CF_ACCESS_CLIENT_SECRET'], 'cf_access_client_secret', ['CF_ACCESS_CLIENT_SECRET']),
    ];
}
function bacaKunciWorker(): string {
    return bacaKonfigurasiWorker()['key'];
}
function panggilWorkerHttp(string $method, string $endpoint, ?array $payload = null, int $timeout = 60, int $connectTimeout = 5, int $retries = 0): array {
    $cfg = bacaKonfigurasiWorker();
    $ep = '/' . ltrim($endpoint, '/');
    $methodUpper = strtoupper($method);
    $isRemoteHttps = str_starts_with(strtolower($cfg['url']), 'https://');
    $effectiveTimeout = $isRemoteHttps ? min(max(5, $timeout), 95) : max(5, $timeout);
    $headers = ['Accept: application/json', 'Expect:'];
    if ($cfg['key'] !== '') $headers[] = 'X-Worker-Key: ' . $cfg['key'];
    if ($cfg['cf_id'] !== '' && $cfg['cf_secret'] !== '') {
        $headers[] = 'CF-Access-Client-Id: ' . $cfg['cf_id'];
        $headers[] = 'CF-Access-Client-Secret: ' . $cfg['cf_secret'];
    }
    $bodyStr = null;
    if ($methodUpper !== 'GET') {
        $headers[] = 'Content-Type: application/json';
        $bodyStr = $payload === null ? '' : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    $maxAttempts = max(1, 1 + $retries);
    $last = ['ok' => false, 'code' => 0, 'error' => '', 'data' => []];
    $pretransferRetried = false;
    for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
        if ($attempt > 0) {
            usleep(250000);
        }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $methodUpper,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $effectiveTimeout,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($bodyStr !== null) {
            $opts[CURLOPT_POSTFIELDS] = $bodyStr;
        }
        $ch = curl_init($cfg['url'] . $ep);
        curl_setopt_array($ch, $opts);
        $res = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $pretransferTime = (float)curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME);
        curl_close($ch);
        $json = $res ? (json_decode((string)$res, true) ?: []) : [];
        if ($err === '' && $code >= 500 && empty($json)) {
            $err = match ($code) {
                502, 530 => "Tunnel Cloudflare/Worker mengembalikan HTTP {$code} (pastikan worker & tunnel aktif di HP/server).",
                522, 524 => "Tunnel Cloudflare timeout (HTTP {$code}) saat menunggu respons worker.",
                default => "Server tunnel/worker mengembalikan HTTP {$code}.",
            };
        }
        $last = ['ok' => !$err && $code >= 200 && $code < 400 && !empty($json), 'code' => $code, 'error' => $err, 'data' => $json];
        $isTransient = $err !== '' || $code === 0 || in_array($code, [502, 503, 504, 520, 522, 524, 530], true);
        if ($last['ok']) {
            break;
        }
        $canPretransferRetry = !$pretransferRetried && $code === 0 && $pretransferTime <= 0.0;
        if ($canPretransferRetry && $attempt + 1 >= $maxAttempts) {
            $pretransferRetried = true;
            $maxAttempts++;
            continue;
        }
        if (!$isTransient) {
            break;
        }
    }
    return $last;
}
function panggilWorkerTelegram(string $endpoint, array $payload, int $timeout = 60): array {
    $ep = '/' . ltrim($endpoint, '/');
    $safeRetryEndpoints = [
        '/api/ekstrak-netflix',
        '/api/cek-produk-menu',
        '/api/pelajari-bot',
        '/api/auto-cari-harga',
        '/api/cek-status-pesanan',
        '/api/batal-pesanan-bot',
    ];
    $retries = in_array($ep, $safeRetryEndpoints, true) ? 1 : 0;
    return panggilWorkerHttp('POST', $ep, $payload, $timeout, 8, $retries);
}
function kirimNotifPemilikAdmin(PDO $db, string $jenis, string $judul, string $pesan, ?string $tautan = null): void {
    $judulClean = mb_substr(trim($judul), 0, 180);
    $pesanClean = trim($pesan);
    if ($judulClean === '' || $pesanClean === '') return;
    $targets = $db->query("SELECT id FROM pengguna WHERE aktif = 1 AND peran IN ('pemilik', 'admin')")->fetchAll(PDO::FETCH_COLUMN);
    $cekDup = $db->prepare("SELECT id FROM notifikasi WHERE pengguna_id = ? AND judul = ? AND pesan = ? AND dibaca_pada IS NULL AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) LIMIT 1");
    $ins = $db->prepare('INSERT INTO notifikasi (pengguna_id, jenis, judul, pesan, tautan) VALUES (?, ?, ?, ?, ?)');
    foreach ($targets as $uid) {
        $uidInt = (int)$uid;
        $cekDup->execute([$uidInt, $judulClean, $pesanClean]);
        if (!$cekDup->fetchColumn()) {
            $ins->execute([$uidInt, mb_substr($jenis, 0, 40), $judulClean, $pesanClean, $tautan]);
        }
    }
}
function gabungConfigSupplier(array $row, callable $decode): array {
    $alur = $decode($row['alur_json'] ?? null);
    $setelahBayar = $decode($row['kon_setelah_bayar'] ?? null);
    $konKatalog = $decode($row['kon_katalog_json'] ?? $row['kon_katalog'] ?? null);
    $pilihan = (string)($alur['produk'] ?? $alur['pilihan_produk'] ?? $row['tombol_pilihan'] ?? '');
    $labelWajib = trim((string)($row['label_produk_wajib'] ?? $alur['label_produk'] ?? ''));
    $kataTolak = trim((string)($row['kata_kunci_tolak'] ?? $alur['kata_kunci_tolak'] ?? ''));
    $kodeSku = trim((string)($row['kode_sku_bot'] ?? $alur['kode_sku'] ?? ''));
    $batasMax = isset($row['batas_harga_maks']) && $row['batas_harga_maks'] !== null
        ? (float)$row['batas_harga_maks']
        : (isset($alur['batas_harga_maks']) && (float)$alur['batas_harga_maks'] > 0 ? (float)$alur['batas_harga_maks'] : null);
    $jedaRaw = (float)($alur['jeda_antar_aksi'] ?? ($konKatalog['pengaturan_teruji']['jeda_antar_aksi'] ?? 3.5));
    $jedaAman = max(3.0, min(8.0, $jedaRaw > 0 ? $jedaRaw : 3.5));
    return [
        'username_bot' => (string)($row['kon_username_bot'] ?? $row['username_bot']),
        'nama_supplier' => (string)($row['kon_nama_supplier'] ?? $row['nama_supplier']),
        'perintah_awal' => (string)($row['kon_perintah_awal'] ?? $row['perintah_cek'] ?? '/start') ?: '/start',
        'dialek' => (string)($alur['dialek'] ?? $row['kon_dialek'] ?? 'otomatis'),
        'tombol_produk' => (string)($alur['tombol_produk'] ?? $row['kon_tombol_katalog'] ?? ''),
        'kategori' => (string)($alur['kategori'] ?? ''),
        'pilihan_produk' => $pilihan,
        'label_produk_wajib' => $labelWajib,
        'kata_kunci_tolak' => $kataTolak,
        'kode_sku' => $kodeSku,
        'batas_harga_maks' => $batasMax,
        'jumlah' => (string)($alur['jumlah'] ?? $row['kon_jumlah_bawaan'] ?? '1x'),
        'metode_pembayaran' => (string)($alur['metode_pembayaran'] ?? $row['kon_metode_bayar'] ?? 'QRIS 1'),
        'setelah_pembayaran' => !empty($alur['setelah_pembayaran']) && is_array($alur['setelah_pembayaran']) ? $alur['setelah_pembayaran'] : ($setelahBayar ?: ['Lewati']),
        'tombol_cek_status' => (string)($alur['tombol_cek_status'] ?? $row['kon_tombol_cek_status'] ?? 'Cek Status'),
        'jeda_antar_aksi' => $jedaAman,
        'alur' => $alur,
    ];
}
function simpanAlurTerujiKonektor(
    PDO $db,
    int $konId,
    array $konRow,
    array $params,
    callable $decode,
    callable $json
): array {
    $dialek = trim((string)($params['dialek'] ?? $konRow['dialek'] ?? 'otomatis')) ?: 'otomatis';
    if (!in_array($dialek, ['otomatis', 'list_paginated', 'reply_kategori', 'inline_tombol', 'perintah_teks'], true)) {
        $dialek = 'otomatis';
    }
    $perintah = trim((string)($params['perintah_awal'] ?? $konRow['perintah_awal'] ?? '/start')) ?: '/start';
    $tombolProduk = trim((string)($params['tombol_produk'] ?? ''));
    $kategori = trim((string)($params['kategori'] ?? ''));
    $pilihan = trim((string)($params['pilihan_produk'] ?? ''));
    $labelWajib = trim((string)($params['label_produk_wajib'] ?? ''));
    $kataTolak = trim((string)($params['kata_kunci_tolak'] ?? ''));
    $kodeSku = trim((string)($params['kode_sku'] ?? ''));
    $jumlah = trim((string)($params['jumlah'] ?? $konRow['jumlah_bawaan'] ?? '1x')) ?: '1x';
    $metode = trim((string)($params['metode_pembayaran'] ?? $konRow['metode_bayar_bawaan'] ?? 'QRIS 1')) ?: 'QRIS 1';
    $setelahBayar = is_array($params['langkah_setelah_pembayaran'] ?? null)
        ? array_values(array_filter(array_map(static fn($x) => trim((string)$x), $params['langkah_setelah_pembayaran'])))
        : ($decode($konRow['langkah_setelah_bayar'] ?? null) ?: ['Lewati']);
    if (empty($setelahBayar)) $setelahBayar = ['Lewati'];
    $jeda = max(3.0, min(8.0, (float)($params['jeda_antar_aksi'] ?? 3.5)));
    $batasHarga = isset($params['batas_harga_maks']) && (float)$params['batas_harga_maks'] > 0
        ? (float)$params['batas_harga_maks']
        : null;

    $snap = $decode($konRow['katalog_terakhir_json'] ?? null);
    if (!is_array($snap)) $snap = [];
    // Satu konektor hanya menyimpan satu hasil uji aktif: hasil terbaru mengganti
    // metadata dan jejak uji sebelumnya, bukan menambah atau memakai fallback lama.
    $langkahUji = is_array($params['langkah_checkout'] ?? null)
        ? array_values(array_slice($params['langkah_checkout'], 0, 20))
        : [];
    $terujiMeta = [
        'dialek' => $dialek,
        'perintah_awal' => $perintah,
        'tombol_katalog' => $tombolProduk,
        'kategori_terakhir' => $kategori,
        'pilihan_terakhir' => $pilihan,
        'jumlah' => $jumlah,
        'metode_pembayaran' => $metode,
        'jeda_antar_aksi' => $jeda,
        'diuji_pada' => gmdate('c'),
        'langkah_checkout' => $langkahUji,
    ];
    $snap['pengaturan_teruji'] = $terujiMeta;

    $db->prepare('UPDATE konektor_supplier SET dialek = ?, perintah_awal = ?, tombol_katalog = ?, jumlah_bawaan = ?, metode_bayar_bawaan = ?, langkah_setelah_bayar = ?, katalog_terakhir_json = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')
       ->execute([$dialek, $perintah, $tombolProduk ?: null, $jumlah, $metode, $json($setelahBayar), $json($snap), $konId]);

    $db->prepare('UPDATE produk_supplier_bot SET perintah_cek = ?, diubah_pada = UTC_TIMESTAMP() WHERE konektor_id = ?')
       ->execute([$perintah, $konId]);

    $produkBotId = (int)($params['produk_bot_id'] ?? 0);
    if ($produkBotId > 0) {
        $qBot = $db->prepare('SELECT * FROM produk_supplier_bot WHERE id = ? AND konektor_id = ? LIMIT 1');
        $qBot->execute([$produkBotId, $konId]);
        if ($botRow = $qBot->fetch()) {
            $alur = $decode($botRow['alur_json'] ?? null);
            if (!is_array($alur)) $alur = [];
            // Hapus recipe hasil uji lama sebelum menulis hasil uji terbaru.
            foreach (['dialek', 'tombol_produk', 'kategori', 'produk', 'pilihan_produk', 'label_produk', 'kata_kunci_tolak', 'kode_sku', 'jumlah', 'metode_pembayaran', 'setelah_pembayaran', 'jeda_antar_aksi', 'batas_harga_maks', 'teruji_qris', 'teruji_pada'] as $key) {
                unset($alur[$key]);
            }
            $alur['dialek'] = $dialek;
            $alur['tombol_produk'] = $tombolProduk;
            $alur['kategori'] = $kategori;
            $alur['produk'] = $pilihan;
            $alur['pilihan_produk'] = $pilihan;
            $alur['label_produk'] = $labelWajib;
            $alur['kata_kunci_tolak'] = $kataTolak;
            $alur['kode_sku'] = $kodeSku;
            $alur['jumlah'] = $jumlah;
            $alur['metode_pembayaran'] = $metode;
            $alur['setelah_pembayaran'] = $setelahBayar;
            $alur['jeda_antar_aksi'] = $jeda;
            if ($batasHarga !== null) $alur['batas_harga_maks'] = $batasHarga;
            $alur['teruji_qris'] = true;
            $alur['teruji_pada'] = gmdate('c');

            $db->prepare('UPDATE produk_supplier_bot SET tombol_pilihan = ?, label_produk_wajib = ?, kata_kunci_tolak = ?, kode_sku_bot = ?, batas_harga_maks = ?, alur_json = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')
               ->execute([
                   $pilihan !== '' ? $pilihan : ($botRow['tombol_pilihan'] ?? null),
                   $labelWajib !== '' ? $labelWajib : ($botRow['label_produk_wajib'] ?? null),
                   $kataTolak !== '' ? $kataTolak : null,
                   $kodeSku !== '' ? $kodeSku : ($botRow['kode_sku_bot'] ?? null),
                   $batasHarga !== null ? $batasHarga : ($botRow['batas_harga_maks'] ?? null),
                   $json($alur),
                   $produkBotId,
               ]);
        }
    }
    return $terujiMeta;
}
function pastikanKonektorUntukBot(PDO $db, string $namaSupplier, string $usernameBot, string $perintahAwal = '/start'): int {
    $botNorm = normalisasiUsernameBot($usernameBot);
    $cek = $db->prepare('SELECT id FROM konektor_supplier WHERE username_bot = ? LIMIT 1');
    $cek->execute([$botNorm]);
    $existing = $cek->fetchColumn();
    if ($existing) return (int)$existing;
    $ins = $db->prepare('INSERT INTO konektor_supplier (nama_supplier, username_bot, perintah_awal, aktif) VALUES (?, ?, ?, 1)');
    $ins->execute([trim($namaSupplier) ?: $botNorm, $botNorm, trim($perintahAwal) ?: '/start']);
    return (int)$db->lastInsertId();
}
function normalisasiTeksCariProduk(string $teks): string {
    $low = strtolower(trim($teks));
    $low = str_replace(['cacput', 'cap cut', 'aligh motion', 'alightmotion', 'piscart'], ['capcut', 'capcut', 'alight motion', 'alight motion', 'picsart'], $low);
    // Alias yang lazim dipakai katalog bot supplier. Ini membuat Agent mencocokkan
    // makna produk, bukan hanya ejaan persis dari satu supplier.
    $low = (string)preg_replace('/\b(?:yt|youtube)\b/u', 'youtube', $low);
    $low = (string)preg_replace('/\b(?:express\s*vpn|vpn\s*express|expressvpn)\b/u', 'expressvpn', $low);
    $low = (string)preg_replace('/\b(?:ind\s*plan|indplan|individual\s*plan)\b/u', 'individual', $low);
    $low = (string)preg_replace('/\b(?:fam\s*plan|famplan|family\s*plan)\b/u', 'family', $low);
    $low = (string)preg_replace('/\b(?:priv|private)\b/u', 'private', $low);
    return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $low));
}
function ekstrakInfoDurasiTipe(string $teks): ?array {
    $clean = strtolower(trim($teks));
    if ($clean === '') return null;
    // Buang keterangan garansi/warranty agar '3 Months Access (3 Day Warranty)' tidak terbaca 3 Hari
    $clean = (string)preg_replace('/\(\s*\d+\s*(?:day|days|hari|d|b|bln|bulan|m|mo|y|thn|tahun)\s*(?:warr?anty|garansi|gar)\b[^)]*\)/iu', ' ', $clean);
    $clean = (string)preg_replace('/(?:\bgaransi|\bgar|\bwarranty)\s*[:=]?\s*\d+\s*(?:day|days|hari|d|b|bln|bulan|m|mo|y|thn|tahun)?/iu', ' ', $clean);

    if (preg_match('/\b(?:edu\s*lifetime|edulifetime|lifetime|permanen|selamanya)\b/i', $clean)) {
        $isEdu = str_contains($clean, 'edu');
        return [
            'key' => 'lifetime',
            'label' => $isEdu ? 'Edu Lifetime' : 'Lifetime',
            'opsi_durasi' => $isEdu ? 'edu lifetime' : 'lifetime',
            'kode_suffix' => $isEdu ? 'EDULIFE' : 'LIFE',
        ];
    }
    if (preg_match('/\b(\d{1,2})\s*(?:tahun|thn|years?|yr)\b|\b(\d{1,2})y\b/i', $clean, $m)) {
        $n = (int)($m[1] !== '' ? $m[1] : $m[2]);
        if ($n >= 1 && $n <= 10) {
            return ['key' => "{$n}_tahun", 'label' => "{$n} Tahun", 'opsi_durasi' => "{$n} tahun", 'kode_suffix' => "{$n}T"];
        }
    }
    $hasTokenUnit = str_contains($clean, 'token');
    if (preg_match('/\b(\d{1,2})\s*(?:bulan|bln|months?|mo)\b/i', $clean, $m) || (!$hasTokenUnit && preg_match('/\b(1|2|3|6|12)[bm]\b/i', $clean, $m))) {
        $n = (int)$m[1];
        if ($n === 12) return ['key' => '1_tahun', 'label' => '1 Tahun', 'opsi_durasi' => '1 tahun', 'kode_suffix' => '1T'];
        if ($n >= 1 && $n <= 24) {
            return ['key' => "{$n}_bulan", 'label' => "{$n} Bulan", 'opsi_durasi' => ($n === 1 ? '30 hari' : "{$n} bulan"), 'kode_suffix' => "{$n}B"];
        }
    }
    if (preg_match('/\b(\d{1,3})\s*(?:hari|days?|d)\b|\b(\d{1,3})d\b/i', $clean, $m)) {
        $n = (int)($m[1] !== '' ? $m[1] : ($m[2] ?? 0));
        if ($n >= 1 && $n <= 365) {
            if ($n === 30) return ['key' => '1_bulan', 'label' => '1 Bulan', 'opsi_durasi' => '30 hari', 'kode_suffix' => '1B'];
            if ($n === 365) return ['key' => '1_tahun', 'label' => '1 Tahun', 'opsi_durasi' => '1 tahun', 'kode_suffix' => '1T'];
            return ['key' => "{$n}_hari", 'label' => "{$n} Hari", 'opsi_durasi' => "{$n} hari", 'kode_suffix' => "{$n}H"];
        }
    }
    return null;
}
function ekstrakDurasiEksplisitVarian(array $prod, callable $decodeJson): ?string {
    $opsi = is_array($prod['opsi_durasi'] ?? null) ? $prod['opsi_durasi'] : $decodeJson($prod['opsi_durasi'] ?? null);
    if (count($opsi) === 1) {
        $info = ekstrakInfoDurasiTipe((string)$opsi[0]);
        if ($info) return $info['key'];
    }
    $kode = strtoupper(trim((string)($prod['kode'] ?? '')));
    if (preg_match('/(?:^|[-_])(EDULIFE|LIFE|LIFETIME)$/i', $kode)) return 'lifetime';
    if (preg_match('/(?:^|[-_])(\d{1,2})[TY]$/i', $kode, $m)) return ((int)$m[1]) . '_tahun';
    if (preg_match('/(?:^|[-_]|CNV)(\d{1,2})[BM]$/i', $kode, $m)) {
        $n = (int)$m[1];
        return $n === 12 ? '1_tahun' : "{$n}_bulan";
    }
    if (preg_match('/(?:^|[-_])(\d{1,3})[HD]$/i', $kode, $m)) {
        $n = (int)$m[1];
        return $n === 30 ? '1_bulan' : "{$n}_hari";
    }
    $infoNama = ekstrakInfoDurasiTipe((string)($prod['nama'] ?? ''));
    if ($infoNama) return $infoNama['key'];
    $desc = trim((string)($prod['deskripsi'] ?? ''));
    if (preg_match('/^(?:varian|tipe)\s+([^\n]+)/i', $desc, $md)) {
        $infoDesc = ekstrakInfoDurasiTipe((string)$md[1]);
        if ($infoDesc) return $infoDesc['key'];
    }
    return null;
}
function tokenMerekInduk(string $namaProduk): array {
    $stop = ['pro', 'premium', 'plus', 'uhd', '4k', 'vip', 'plan', 'family', 'famplan', 'indplan', 'individual', 'private', 'privat', 'sharing', 'shared', 'link', 'invite', 'account', 'akun', 'key', 'resmi', 'official', 'anti', 'limit', 'hari', 'day', 'days', 'bulan', 'month', 'months', 'tahun', 'year', 'lifetime'];
    $words = array_values(array_filter(explode(' ', normalisasiTeksCariProduk($namaProduk)), fn($w) => (strlen($w) >= 2 && !in_array($w, $stop, true) && !ctype_digit($w))));
    return !empty($words) ? $words : array_values(array_filter(explode(' ', normalisasiTeksCariProduk($namaProduk)), fn($w) => strlen($w) >= 2));
}
function tokenTipeAksesProduk(string $namaProduk): array {
    $known = ['individual', 'family', 'private', 'sharing', 'edu', 'student', 'business'];
    $words = explode(' ', normalisasiTeksCariProduk($namaProduk));
    return array_values(array_unique(array_filter($words, fn(string $word): bool => in_array($word, $known, true))));
}
function buatKodeVarianUnik(PDO $db, string $namaProduk, string $suffix): string {
    $words = tokenMerekInduk($namaProduk);
    $base = strtoupper(substr(preg_replace('/[^a-z0-9]+/i', '', $words[0] ?? 'PROD') ?: 'PROD', 0, 14));
    $suf = strtoupper(substr(preg_replace('/[^a-z0-9]+/i', '', $suffix) ?: 'VAR', 0, 12));
    $cand = substr("{$base}-{$suf}", 0, 56);
    $chk = $db->prepare('SELECT id FROM produk WHERE kode = ? LIMIT 1');
    $chk->execute([$cand]);
    if (!$chk->fetchColumn()) return $cand;
    for ($i = 2; $i < 100; $i++) {
        $next = substr("{$cand}-{$i}", 0, 60);
        $chk->execute([$next]);
        if (!$chk->fetchColumn()) return $next;
    }
    return substr("{$base}-" . time(), 0, 60);
}
function validasiUrlCanva(string $url): string {
    $clean = trim($url);
    if ($clean === '' || mb_strlen($clean) > 500 || !filter_var($clean, FILTER_VALIDATE_URL)) {
        throw new DomainException('URL undangan Canva tidak valid. Harus berupa tautan HTTPS ke https://www.canva.com/... atau https://canva.com/...');
    }
    $parts = parse_url($clean);
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    $host = strtolower((string)($parts['host'] ?? ''));
    if ($scheme !== 'https' || isset($parts['user']) || isset($parts['pass']) || !in_array($host, ['canva.com', 'www.canva.com'], true)) {
        throw new DomainException('Hanya domain resmi canva.com atau www.canva.com (HTTPS) yang diizinkan.');
    }
    return $clean;
}
function muatKonfigurasiEmail(PDO $db): array {
    $emailConfigFile = dirname(__DIR__, 2) . '/config/mail.php';
    if (!is_file($emailConfigFile)) $emailConfigFile = dirname(__DIR__, 2) . '/config/surel.php';
    if (!is_file($emailConfigFile)) throw new RuntimeException('Konfigurasi SMTP belum tersedia.');
    $ec = require $emailConfigFile;
    $rawOverride = $db->query("SELECT nilai FROM pengaturan WHERE kunci = 'email_smtp_kustom' LIMIT 1")->fetchColumn();
    $ov = $rawOverride ? (json_decode((string)$rawOverride, true) ?: []) : [];
    $merged = $ec;
    foreach (['host', 'encryption', 'from_address', 'from_name'] as $k) {
        if (isset($ov[$k]) && is_string($ov[$k]) && trim($ov[$k]) !== '') {
            $merged[$k] = trim($ov[$k]);
        }
    }
    if (!empty($ov['host'])) {
        $merged['username'] = trim((string)($ov['username'] ?? ''));
        $rawSmtpPass = (string)($ov['password'] ?? '');
        try {
            $merged['password'] = RahasiaLokal::decryptSecret($rawSmtpPass);
        } catch (Throwable) {
            $merged['password'] = '';
        }
    } else {
        if (isset($ov['username']) && trim((string)$ov['username']) !== '') $merged['username'] = trim((string)$ov['username']);
        if (isset($ov['password']) && (string)$ov['password'] !== '') {
            try {
                $merged['password'] = RahasiaLokal::decryptSecret((string)$ov['password']);
            } catch (Throwable) {
                $merged['password'] = '';
            }
        }
    }
    if (!empty($ov['port']) && (int)$ov['port'] > 0 && (int)$ov['port'] <= 65535) {
        $merged['port'] = (int)$ov['port'];
    }
    $merged['sumber'] = !empty($ov['from_address']) ? 'pengaturan_toko' : ((($merged['host'] ?? '') !== '127.0.0.1' && ($merged['from_address'] ?? '') !== 'noreply@passplay.test') ? 'env' : 'dev');
    return $merged;
}
function pastikanTabelIdempotensiUmum(PDO $db): void {
    static $ready = false;
    if ($ready) return;
    $db->exec("CREATE TABLE IF NOT EXISTS permintaan_idempoten (
        kunci VARCHAR(100) PRIMARY KEY,
        endpoint VARCHAR(80) NOT NULL,
        pengguna_id BIGINT UNSIGNED NULL,
        hash_permintaan CHAR(64) NOT NULL,
        status_http SMALLINT UNSIGNED NOT NULL,
        respons_json MEDIUMTEXT NOT NULL,
        dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        kedaluwarsa_pada DATETIME NOT NULL,
        INDEX idx_idem_exp (kedaluwarsa_pada)
    ) ENGINE=InnoDB");
    $ready = true;
}
function bacaKunciIdempoten(array $body): string {
    $raw = trim((string)($body['kunci_permintaan'] ?? $_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
    if ($raw === '') return '';
    if (!preg_match('/^[A-Za-z0-9._:-]{16,80}$/', $raw)) {
        throw new DomainException('Kunci permintaan (idempotency key) tidak valid.', 422);
    }
    return $raw;
}
/**
 * Menjalankan operasi mutasi/create dengan proteksi kunci idempotensi opsional
 * dan optional named lock tunggal agar aman terhadap klik ganda/balapan paralel.
 */
function denganIdempotenUmum(PDO $db, string $endpoint, ?int $userId, array $body, callable $execute, string $lockName = ''): never {
    $kunciRaw = bacaKunciIdempoten($body);
    $jalankan = function () use ($db, $endpoint, $userId, $body, $kunciRaw, $execute): array {
        if ($kunciRaw === '') {
            $res = $execute();
            $status = (int)($res['status'] ?? 200);
            return [
                'status' => $status,
                'data' => $res['data'] ?? [],
                'pesan' => (string)($res['pesan'] ?? ($status === 201 ? 'Data berhasil dibuat.' : 'Berhasil.')),
            ];
        }
        pastikanTabelIdempotensiUmum($db);
        $bodyNorm = $body;
        unset($bodyNorm['kunci_permintaan']);
        $reqHash = hash('sha256', $endpoint . '|' . ($userId ?? 0) . '|' . (json_encode($bodyNorm, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'));
        $storageKey = hash('sha256', $endpoint . ':' . ($userId ?? 0) . ':' . $kunciRaw);

        $db->prepare('DELETE FROM permintaan_idempoten WHERE kedaluwarsa_pada <= UTC_TIMESTAMP()')->execute();
        $q = $db->prepare('SELECT hash_permintaan, status_http, respons_json FROM permintaan_idempoten WHERE kunci = ? LIMIT 1');
        $q->execute([$storageKey]);
        $existing = $q->fetch();
        if ($existing) {
            if (!hash_equals((string)$existing['hash_permintaan'], $reqHash)) {
                throw new DomainException('Kunci permintaan sudah digunakan untuk isi data berbeda. Muat ulang formulir sebelum mencoba lagi.', 409);
            }
            $decoded = json_decode((string)$existing['respons_json'], true);
            return [
                'status' => (int)$existing['status_http'],
                'data' => is_array($decoded['data'] ?? null) ? $decoded['data'] : [],
                'pesan' => (string)($decoded['pesan'] ?? 'Permintaan sudah diproses sebelumnya.'),
            ];
        }

        $res = $execute();
        $status = (int)($res['status'] ?? 200);
        $payload = [
            'data' => $res['data'] ?? [],
            'pesan' => (string)($res['pesan'] ?? ($status === 201 ? 'Data berhasil dibuat.' : 'Berhasil.')),
        ];
        if ($status >= 200 && $status < 300) {
            $db->prepare('INSERT INTO permintaan_idempoten(kunci, endpoint, pengguna_id, hash_permintaan, status_http, respons_json, kedaluwarsa_pada) VALUES(?, ?, ?, ?, ?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))')
               ->execute([
                   $storageKey,
                   mb_substr($endpoint, 0, 80),
                   $userId,
                   $reqHash,
                   $status,
                   json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
               ]);
        }
        return ['status' => $status, 'data' => $payload['data'], 'pesan' => $payload['pesan']];
    };

    $effectiveLock = $lockName;
    if ($effectiveLock === '' && $kunciRaw !== '') {
        $effectiveLock = 'passplay_idem_' . substr(hash('sha256', $endpoint . ':' . ($userId ?? 0) . ':' . $kunciRaw), 0, 40);
    }
    $hasil = $effectiveLock !== ''
        ? ResellerCanvaPublik::withNamedLock($db, $effectiveLock, 5, $jalankan)
        : $jalankan();
    $status = (int)($hasil['status'] ?? 200);
    if ($status === 201) Respons::created($hasil['data'] ?? [], (string)($hasil['pesan'] ?? 'Data berhasil dibuat.'));
    Respons::ok($hasil['data'] ?? [], (string)($hasil['pesan'] ?? 'Berhasil.'));
}
function simpanPembaruanPemenuhanDariStatus(PDO $db, int $id, array $expectedStatuses, string $setSql, array $params): bool {
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT status FROM pemenuhan WHERE id = ? FOR UPDATE');
        $q->execute([$id]);
        $cur = $q->fetchColumn();
        if ($cur === false || !in_array((string)$cur, $expectedStatuses, true)) {
            $db->rollBack();
            return false;
        }
        $placeholders = implode(',', array_fill(0, count($expectedStatuses), '?'));
        $stmt = $db->prepare("UPDATE pemenuhan SET {$setSql} WHERE id = ? AND status IN ({$placeholders})");
        $stmt->execute(array_merge($params, [$id], $expectedStatuses));
        $ok = $stmt->rowCount() > 0;
        $db->commit();
        return $ok;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
function pastikanTabelPemulihanSandi(PDO $db): void {
    static $checked = false;
    if ($checked) return;
    $db->exec("CREATE TABLE IF NOT EXISTS pemulihan_kata_sandi (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        pengguna_id BIGINT UNSIGNED NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        kedaluwarsa_pada DATETIME NOT NULL,
        digunakan_pada DATETIME NULL,
        alamat_ip VARCHAR(45) NOT NULL,
        dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_pemulihan_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
        INDEX idx_pemulihan_pengguna_waktu(pengguna_id,dibuat_pada),
        INDEX idx_pemulihan_kedaluwarsa(kedaluwarsa_pada)
    ) ENGINE=InnoDB");
    $checked = true;
}
function urlPemulihanKataSandi(array $emailConfig, string $token): string {
    $base = trim((string)($emailConfig['app_url'] ?? ''));
    if ($base === '') {
        $base = trim((string)(getenv('PASSPLAY_APP_URL') ?: ''));
    }
    if ($base === '') {
        $hostRaw = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', $hostRaw) ?? '';
        if ($host === '' || $host !== $hostRaw || !preg_match('/^(localhost|127\.0\.0\.1|\[::1\]|[a-z0-9-]+(?:\.[a-z0-9-]+)+)(?::\d{1,5})?$/i', $host)) {
            throw new RuntimeException('URL aplikasi untuk email pemulihan belum dikonfigurasi.');
        }
        $allowedHosts = array_filter(array_map('strtolower', array_map('trim', (array)($emailConfig['allowed_app_hosts'] ?? []))));
        $hostOnly = strtolower(preg_replace('/:\d+$/', '', $host) ?? $host);
        $serverName = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? '')));
        if (!empty($allowedHosts)) {
            if (!in_array($hostOnly, $allowedHosts, true)) {
                throw new RuntimeException('Host aplikasi untuk email pemulihan tidak diizinkan.');
            }
        } elseif ($serverName !== '' && $serverName !== '_' && $serverName !== '0.0.0.0' && $serverName !== $hostOnly && !in_array($hostOnly, ['localhost', '127.0.0.1', '[::1]'], true)) {
            throw new RuntimeException('Host permintaan tidak sesuai konfigurasi server.');
        }
        $secure = Keamanan::isHttpsRequest();
        $base = ($secure ? 'https' : 'http') . '://' . $host;
    }
    if (!filter_var($base, FILTER_VALIDATE_URL)) throw new RuntimeException('PASSPLAY_APP_URL tidak valid.');
    return rtrim($base, '/') . '/reset?token=' . rawurlencode($token);
}
function kirimEmailPemulihanSandi(PDO $db, array $emailConfig, string $email, string $nama, string $url): void {
    $host = trim((string)($emailConfig['host'] ?? ''));
    if ($host === '') {
        throw new RuntimeException('Server SMTP belum dikonfigurasi. Lengkapi pengaturan SMTP di Pusat Email atau config/mail.php.');
    }
    $log = $db->prepare("INSERT INTO email_log(penerima, subjek, status) VALUES(?, 'Atur Ulang Kata Sandi PassPlay', 'antrean')");
    $log->execute([$email]); $logId = (int)$db->lastInsertId();
    try {
        $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        if (!is_file($autoload)) throw new RuntimeException('PHPMailer belum dipasang.');
        require_once $autoload;
        $brandName = (string)(muatBrandingToko($db)['nama'] ?? $emailConfig['from_name'] ?? 'PassPlay');
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP(); $mail->Host = $host; $mail->Port = (int)$emailConfig['port']; $mail->Timeout = 15;
        $hasAuth = trim((string)($emailConfig['username'] ?? '')) !== '' && (string)($emailConfig['password'] ?? '') !== '';
        $mail->SMTPAuth = $hasAuth;
        if ($hasAuth) { $mail->Username = (string)$emailConfig['username']; $mail->Password = (string)$emailConfig['password']; }
        $mail->SMTPSecure = ($emailConfig['encryption'] ?? '') === 'ssl' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : (($emailConfig['encryption'] ?? '') === 'tls' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
        if (empty($emailConfig['encryption']) || ($emailConfig['encryption'] ?? '') === 'none') $mail->SMTPAutoTLS = false;
        $mail->CharSet = 'UTF-8'; $mail->setFrom((string)$emailConfig['from_address'], (string)$emailConfig['from_name']);
        $mail->addAddress($email, $nama); $mail->isHTML(true); $mail->Subject = 'Atur Ulang Kata Sandi ' . $brandName;
        $safeName = htmlspecialchars($nama, ENT_QUOTES, 'UTF-8');
        $safeBrand = htmlspecialchars($brandName, ENT_QUOTES, 'UTF-8');
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $mail->Body = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:24px auto;padding:28px;border:1px solid #e5e7eb;border-radius:12px;background:#ffffff;color:#1e293b"><h2 style="margin:0 0 12px 0;color:#0f172a;font-size:20px">' . $safeBrand . ' · Atur Ulang Kata Sandi</h2><p style="margin:0 0 12px 0;font-size:15px;line-height:1.6">Halo <b>' . $safeName . '</b>,</p><p style="margin:0 0 18px 0;font-size:14px;line-height:1.6;color:#334155">Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda. Tautan ini berlaku selama 30 menit dan hanya dapat digunakan satu kali.</p><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0"><tr><td align="center" bgcolor="#0f172a" style="border-radius:8px;background-color:#0f172a"><a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="background-color:#0f172a;color:#ffffff;text-decoration:none;padding:13px 22px;border-radius:8px;font-family:Arial,Helvetica,sans-serif;font-size:14px;font-weight:bold;display:inline-block">Atur Ulang Kata Sandi</a></td></tr></table><p style="margin:14px 0 8px 0;font-size:12px;color:#64748b">Jika tombol tidak berfungsi, salin dan buka tautan berikut di browser:</p><p style="margin:0 0 16px 0;font-size:12px;word-break:break-all;color:#0284c7">' . $safeUrl . '</p><p style="margin:0;font-size:12px;color:#64748b">Jika Anda tidak meminta pengaturan ulang ini, abaikan email ini.</p></div>';
        $mail->AltBody = "Atur ulang kata sandi {$brandName}: {$url}. Tautan berlaku 30 menit.";
        $mail->send(); $db->prepare("UPDATE email_log SET status='terkirim', dikirim_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$logId]);
    } catch (Throwable $e) {
        $db->prepare("UPDATE email_log SET status='gagal', pesan_gagal=? WHERE id=?")->execute([substr($e->getMessage(), 0, 500), $logId]);
        throw $e;
    }
}
function normalisasiCookieNetflix(string $raw): string {
    $clean = trim((string)preg_replace('/[\r\n]+/', ' ', trim($raw)));
    if ($clean === '') {
        throw new DomainException('Cookie Netflix wajib diisi.');
    }
    if (str_starts_with($clean, '/')) {
        throw new DomainException('Format cookie Netflix tidak valid.');
    }
    if (!preg_match('/netflixid\s*=/i', $clean)) {
        $clean = 'NetflixId=' . $clean;
    } else {
        $clean = (string)preg_replace('/netflixid\s*=/i', 'NetflixId=', $clean, 1);
    }
    if (!preg_match('/NetflixId=([^\s;]+)/', $clean, $m) || mb_strlen(trim($m[1])) < 16) {
        throw new DomainException('Nilai NetflixId= pada cookie terlalu pendek atau tidak valid.');
    }
    if (mb_strlen($clean) > 8000) {
        throw new DomainException('Cookie Netflix terlalu panjang (maksimal 8.000 karakter).');
    }
    return $clean;
}
function muatBotEkstrakNetflix(PDO $db): string {
    $val = $db->query("SELECT nilai FROM pengaturan WHERE kunci = 'netflix_ekstrak_bot' LIMIT 1")->fetchColumn();
    $norm = normalisasiUsernameBot((string)($val ?: '@gemesrorccbot'));
    return $norm !== '' ? $norm : '@gemesrorccbot';
}
function formatBarisNetflixEkstrak(array $row, bool $isOperator): array {
    $storedCookie = (string)($row['cookie_netflix'] ?? '');
    $rawCookie = '';
    if (trim($storedCookie) !== '') {
        try {
            $rawCookie = RahasiaLokal::decryptSecret($storedCookie);
        } catch (Throwable) {
            $rawCookie = '';
        }
    }
    $tail = mb_strlen($rawCookie) > 8 ? mb_substr($rawCookie, -8) : '';
    $kuota = max(1, (int)($row['kuota_maks'] ?? 5));
    $terpakai = max(0, (int)($row['terpakai'] ?? 0));
    $expRaw = trim((string)($row['expires_at'] ?? ''));
    $linkExpired = false;
    if ($expRaw !== '') {
        try {
            $expDt = new DateTimeImmutable(str_replace(' ', 'T', $expRaw), new DateTimeZone('Asia/Jakarta'));
            $nowWib = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
            $linkExpired = ($expDt <= $nowWib);
        } catch (Throwable) {
            $linkExpired = false;
        }
    }
    $row['aktif'] = ((int)($row['aktif'] ?? 0)) === 1;
    $row['tipe_stok'] = (string)($row['tipe_stok'] ?? '1u1p');
    $row['kuota_maks'] = $kuota;
    $row['terpakai'] = $terpakai;
    $row['sisa_kuota'] = max(0, $kuota - $terpakai);
    $row['link_kedaluwarsa'] = $linkExpired;
    $row['cookie_tersedia'] = trim($storedCookie) !== '';
    $row['cookie_pratinjau'] = $tail !== '' ? ('NetflixId=••••' . $tail) : 'Cookie tersimpan';
    if ($isOperator) {
        unset($row['cookie_netflix']);
        $row['cookie_pratinjau'] = 'Cookie tersimpan';
        $row['pesan_status'] = trim((string)preg_replace('/@[A-Za-z0-9_]+/', '[bot ekstrak]', (string)($row['pesan_status'] ?? '')));
    } else {
        $row['cookie_netflix'] = $rawCookie;
    }
    return $row;
}
function hargaStandarPaketNetflix(string $paket): float {
    return $paket === 'anti_limit' ? 20000.0 : 15000.0;
}
function ringkasanPenjualanNetflix(PDO $db): array {
    $todayWib = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
    $fromUtc = $todayWib->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    $toUtc = $todayWib->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

    $agg = $db->query("
        SELECT
          COALESCE(SUM(CASE WHEN paket='1u1p' AND status_bayar <> 'refund' THEN 1 ELSE 0 END), 0) AS qty_1u1p,
          COALESCE(SUM(CASE WHEN paket='1u1p' AND status_bayar <> 'refund' THEN harga_jual ELSE 0 END), 0) AS omzet_1u1p,
          COALESCE(SUM(CASE WHEN paket='anti_limit' AND status_bayar <> 'refund' THEN 1 ELSE 0 END), 0) AS qty_anti_limit,
          COALESCE(SUM(CASE WHEN paket='anti_limit' AND status_bayar <> 'refund' THEN harga_jual ELSE 0 END), 0) AS omzet_anti_limit,
          COALESCE(SUM(CASE WHEN status_bayar='lunas' THEN 1 ELSE 0 END), 0) AS qty_lunas,
          COALESCE(SUM(CASE WHEN status_bayar='lunas' THEN harga_jual ELSE 0 END), 0) AS omzet_lunas,
          COALESCE(SUM(CASE WHEN status_bayar='belum_bayar' THEN 1 ELSE 0 END), 0) AS qty_belum_bayar,
          COALESCE(SUM(CASE WHEN status_bayar='belum_bayar' THEN harga_jual ELSE 0 END), 0) AS omzet_belum_bayar
        FROM netflix_penjualan
    ")->fetch() ?: [];

    $qHari = $db->prepare("
        SELECT
          COALESCE(SUM(CASE WHEN status_bayar <> 'refund' THEN 1 ELSE 0 END), 0) AS qty,
          COALESCE(SUM(CASE WHEN status_bayar <> 'refund' THEN harga_jual ELSE 0 END), 0) AS omzet,
          COALESCE(SUM(CASE WHEN paket='1u1p' AND status_bayar <> 'refund' THEN 1 ELSE 0 END), 0) AS qty_1u1p,
          COALESCE(SUM(CASE WHEN paket='1u1p' AND status_bayar <> 'refund' THEN harga_jual ELSE 0 END), 0) AS omzet_1u1p,
          COALESCE(SUM(CASE WHEN paket='anti_limit' AND status_bayar <> 'refund' THEN 1 ELSE 0 END), 0) AS qty_anti_limit,
          COALESCE(SUM(CASE WHEN paket='anti_limit' AND status_bayar <> 'refund' THEN harga_jual ELSE 0 END), 0) AS omzet_anti_limit
        FROM netflix_penjualan
        WHERE dibuat_pada >= ? AND dibuat_pada < ?
    ");
    $qHari->execute([$fromUtc, $toUtc]);
    $hari = $qHari->fetch() ?: [];

    $stokAgg = $db->query("
        SELECT
          COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) AS total_sisa,
          COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' THEN kuota_maks ELSE 0 END), 0) AS total_kuota,
          COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' AND tipe_stok='1u1p' THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) AS sisa_1u1p,
          COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' AND tipe_stok='anti_limit' THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) AS sisa_anti_limit
        FROM netflix_cookie_ekstrak
    ")->fetch() ?: [];

    return [
        'penjualan_1u1p' => ['jumlah' => (int)($agg['qty_1u1p'] ?? 0), 'omzet' => (float)($agg['omzet_1u1p'] ?? 0), 'harga_standar' => 15000],
        'penjualan_anti_limit' => ['jumlah' => (int)($agg['qty_anti_limit'] ?? 0), 'omzet' => (float)($agg['omzet_anti_limit'] ?? 0), 'harga_standar' => 20000],
        'total_terjual' => (int)($agg['qty_1u1p'] ?? 0) + (int)($agg['qty_anti_limit'] ?? 0),
        'total_omzet' => (float)($agg['omzet_1u1p'] ?? 0) + (float)($agg['omzet_anti_limit'] ?? 0),
        'lunas' => ['jumlah' => (int)($agg['qty_lunas'] ?? 0), 'omzet' => (float)($agg['omzet_lunas'] ?? 0)],
        'belum_bayar' => ['jumlah' => (int)($agg['qty_belum_bayar'] ?? 0), 'omzet' => (float)($agg['omzet_belum_bayar'] ?? 0)],
        'hari_ini' => [
            'jumlah' => (int)($hari['qty'] ?? 0),
            'omzet' => (float)($hari['omzet'] ?? 0),
            'jumlah_1u1p' => (int)($hari['qty_1u1p'] ?? 0),
            'omzet_1u1p' => (float)($hari['omzet_1u1p'] ?? 0),
            'jumlah_anti_limit' => (int)($hari['qty_anti_limit'] ?? 0),
            'omzet_anti_limit' => (float)($hari['omzet_anti_limit'] ?? 0),
        ],
        'stok' => [
            'sisa_total' => (int)($stokAgg['total_sisa'] ?? 0),
            'kuota_total' => (int)($stokAgg['total_kuota'] ?? 0),
            'sisa_1u1p' => (int)($stokAgg['sisa_1u1p'] ?? 0),
            'sisa_anti_limit' => (int)($stokAgg['sisa_anti_limit'] ?? 0),
        ],
    ];
}
function kumpulkanRekomendasiTipe(PDO $db, callable $decodeJson): array {
    $prods = $db->query("SELECT * FROM produk WHERE status = 'aktif' ORDER BY id ASC")->fetchAll();
    if (empty($prods)) return [];
    $groups = [];
    foreach ($prods as $p) {
        if (!empty($p['internal_canva'])) continue;
        $name = trim((string)$p['nama']);
        if ($name === '' || str_starts_with((string)$p['kode'], 'NETFLIX-TEST-')) continue;
        if (!isset($groups[$name])) {
            $groups[$name] = [
                'nama' => $name,
                'contoh' => $p,
                'tokens' => tokenMerekInduk($name),
                'durasi_terdaftar' => [],
            ];
        }
        $dk = ekstrakDurasiEksplisitVarian($p, $decodeJson);
        if ($dk !== null) $groups[$name]['durasi_terdaftar'][$dk] = true;
    }

    $konektors = $db->query('SELECT id, nama_supplier, username_bot, katalog_terakhir_json FROM konektor_supplier WHERE aktif = 1 ORDER BY id ASC')->fetchAll();
    $suggestions = [];
    foreach ($konektors as $kon) {
        $snap = $decodeJson($kon['katalog_terakhir_json'] ?? null);
        $items = is_array($snap['item_katalog'] ?? null) ? $snap['item_katalog'] : [];
        foreach ($items as $it) {
            if (!empty($it['is_grup'])) continue;
            $itemNama = trim((string)($it['nama'] ?? ''));
            if ($itemNama === '' || str_contains($itemNama, '+')) continue;
            $dur = ekstrakInfoDurasiTipe($itemNama);
            if (!$dur) continue;
            $itemNorm = normalisasiTeksCariProduk($itemNama);
            $itemWords = explode(' ', $itemNorm);

            $matchedGroup = null;
            foreach ($groups as $g) {
                if (empty($g['tokens'])) continue;
                $primary = $g['tokens'][0];
                if (in_array($primary, $itemWords, true) || str_contains($itemNorm, $primary)) {
                    $matchedGroup = $g;
                    break;
                }
            }
            if (!$matchedGroup) continue;
            $durKey = $dur['key'];
            if (!empty($matchedGroup['durasi_terdaftar'][$durKey])) continue;

            $sKey = $matchedGroup['nama'] . '::' . $durKey;
            if (!isset($suggestions[$sKey])) {
                $suggestions[$sKey] = [
                    'key' => $sKey,
                    'master_nama' => $matchedGroup['nama'],
                    'master_contoh_id' => (int)$matchedGroup['contoh']['id'],
                    'durasi_key' => $durKey,
                    'tipe_label' => $dur['label'],
                    'opsi_durasi' => $dur['opsi_durasi'],
                    'kode_saran' => buatKodeVarianUnik($db, $matchedGroup['nama'], $dur['kode_suffix']),
                    'bot_cocok' => [],
                ];
            }
            $konId = (int)$kon['id'];
            $alreadyBot = false;
            foreach ($suggestions[$sKey]['bot_cocok'] as $b) {
                if ((int)$b['konektor_id'] === $konId) { $alreadyBot = true; break; }
            }
            if (!$alreadyBot) {
                $suggestions[$sKey]['bot_cocok'][] = [
                    'konektor_id' => $konId,
                    'nama_supplier' => $kon['nama_supplier'],
                    'username_bot' => $kon['username_bot'],
                    'nomor' => (string)($it['nomor'] ?? ''),
                    'kategori' => (string)($it['kategori'] ?? ''),
                    'nama_item_bot' => $itemNama,
                    'harga' => (float)($it['harga'] ?? 0),
                    'stok' => (string)($it['stok'] ?? 'belum_dicek'),
                ];
            }
        }
    }
    $out = array_values($suggestions);
    usort($out, fn($a, $b) => count($b['bot_cocok']) <=> count($a['bot_cocok']) ?: strcmp($a['master_nama'], $b['master_nama']));
    return $out;
}
function enrichItemsDenganSaranProduk(PDO $db, array $items, int $konId, callable $decodeJson, ?array $prods = null, ?array $maps = null): array {
    if ($prods === null) {
        $prods = $db->query("SELECT id, nama, kode, opsi_durasi, deskripsi, internal_canva FROM produk WHERE status = 'aktif' ORDER BY id ASC")->fetchAll();
    }
    if ($maps === null) {
        $mq = $db->prepare('SELECT produk_id, tombol_pilihan, label_produk_wajib, alur_json FROM produk_supplier_bot WHERE konektor_id = ?');
        $mq->execute([$konId]);
        $maps = $mq->fetchAll();
    }
    $durCache = [];
    $groups = [];
    foreach ($prods as $p) {
        if (!empty($p['internal_canva'])) continue;
        $dk = ekstrakDurasiEksplisitVarian($p, $decodeJson);
        $durCache[(int)$p['id']] = $dk;
        $gName = trim((string)$p['nama']);
        if (!isset($groups[$gName])) {
            $groups[$gName] = ['nama' => $gName, 'contoh_id' => (int)$p['id'], 'durasi_terdaftar' => []];
        }
        if ($dk !== null) $groups[$gName]['durasi_terdaftar'][$dk] = true;
    }

    foreach ($items as &$it) {
        $itemNama = (string)($it['nama'] ?? '');
        $itemNorm = normalisasiTeksCariProduk($itemNama);
        $itemWords = explode(' ', $itemNorm);
        $itemDur = ekstrakInfoDurasiTipe($itemNama);
        $itemTipeAkses = tokenTipeAksesProduk($itemNama);
        $saranProd = null;
        $matchedMaster = null;

        foreach ($prods as $p) {
            if (!empty($p['internal_canva'])) continue;
            $pTokens = tokenMerekInduk((string)$p['nama']);
            if (empty($pTokens)) continue;
            $primary = $pTokens[0];
            if (!in_array($primary, $itemWords, true) && !str_contains($itemNorm, $primary)) continue;
            $produkTipeAkses = tokenTipeAksesProduk((string)$p['nama']);
            // Jangan samakan paket Family/Individual/Private hanya karena mereknya sama.
            if (!empty($itemTipeAkses) && !empty($produkTipeAkses) && empty(array_intersect($itemTipeAkses, $produkTipeAkses))) continue;

            if (!$matchedMaster) $matchedMaster = $groups[trim((string)$p['nama'])] ?? null;
            $prodDur = $durCache[(int)$p['id']] ?? null;
            $score = 10;
            foreach ($pTokens as $pw) {
                if (in_array($pw, $itemWords, true) || str_contains($itemNorm, $pw)) $score += 5;
            }
            if (!empty($itemTipeAkses) && !empty(array_intersect($itemTipeAkses, $produkTipeAkses))) $score += 40;
            if ($itemDur !== null && $prodDur !== null) {
                if ($prodDur === $itemDur['key']) {
                    $score += 1000;
                } else {
                    $score -= 900;
                }
            } elseif ($itemDur === null && $prodDur !== null) {
                $score -= 5;
            }
            if ($score > 0 && (!$saranProd || $score > $saranProd['score'])) {
                $saranProd = ['id' => (int)$p['id'], 'nama' => $p['nama'], 'kode' => $p['kode'], 'score' => $score];
            }
        }
        $it['saran_produk_id'] = $saranProd['id'] ?? null;
        $it['saran_produk_nama'] = $saranProd['nama'] ?? null;
        $it['saran_produk_kode'] = $saranProd['kode'] ?? null;
        $it['saran_produk_keyakinan'] = $saranProd
            ? ($saranProd['score'] >= 1000 ? 'tinggi' : ($saranProd['score'] >= 50 ? 'sedang' : 'rendah'))
            : 'tidak_ada';

        $it['saran_buat_tipe'] = null;
        if ($matchedMaster && $itemDur !== null && empty($matchedMaster['durasi_terdaftar'][$itemDur['key']]) && !str_contains($itemNama, '+') && empty($it['is_grup'])) {
            $it['saran_buat_tipe'] = [
                'master_nama' => $matchedMaster['nama'],
                'master_contoh_id' => $matchedMaster['contoh_id'],
                'durasi_key' => $itemDur['key'],
                'tipe_label' => $itemDur['label'],
                'opsi_durasi' => $itemDur['opsi_durasi'],
                'kode_saran' => buatKodeVarianUnik($db, $matchedMaster['nama'], $itemDur['kode_suffix']),
            ];
        }

        $it['sudah_dipasang_ke'] = [];
        $itLow = strtolower(trim($itemNama));
        $itKat = strtolower(trim((string)($it['kategori'] ?? '')));
        foreach ($maps as $em) {
            $lbl = strtolower(trim((string)($em['label_produk_wajib'] ?? '')));
            $emAlur = $decodeJson($em['alur_json'] ?? null);
            $emKat = strtolower(trim((string)($emAlur['kategori'] ?? '')));
            $matchLabel = ($lbl !== '' && ($itLow === $lbl || str_contains($itLow, $lbl)));
            $matchNum = ((string)$em['tombol_pilihan'] !== '' && (string)$em['tombol_pilihan'] === (string)($it['nomor'] ?? '') && ($emKat === '' || $emKat === $itKat));
            if ($matchLabel || $matchNum) {
                $it['sudah_dipasang_ke'][] = (int)$em['produk_id'];
            }
        }
    }
    unset($it);
    return $items;
}
function pasangkanMappingSupplier(PDO $db, array $kon, array $it, callable $jsonEncode, callable $decodeJson): bool {
    $prodId = (int)($it['produk_id'] ?? 0);
    $label = trim((string)($it['label_produk_wajib'] ?? $it['nama'] ?? ''));
    if ($prodId <= 0 || $label === '') return false;
    $konId = (int)$kon['id'];
    $nomor = trim((string)($it['nomor_pilihan'] ?? $it['nomor'] ?? ''));
    $kategori = trim((string)($it['kategori'] ?? ''));
    $tolak = trim((string)($it['kata_kunci_tolak'] ?? ''));
    $sku = trim((string)($it['kode_sku_bot'] ?? ''));
    $batas = isset($it['batas_harga_maks']) && (float)$it['batas_harga_maks'] > 0 ? (float)$it['batas_harga_maks'] : null;
    $harga = max(0, (float)($it['harga_terakhir'] ?? $it['harga'] ?? 0));
    $stokRaw = (string)($it['stok_status'] ?? $it['stok'] ?? 'belum_dicek');
    $stok = in_array($stokRaw, ['tersedia','habis','gangguan','belum_dicek'], true) ? $stokRaw : 'belum_dicek';
    $prio = max(1, (int)($it['prioritas'] ?? 100));

    $alur = [
      'dialek' => $kon['dialek'],
      'tombol_produk' => $kon['tombol_katalog'] ?: '',
      'kategori' => $kategori,
      'produk' => $nomor,
      'pilihan_produk' => $nomor,
      'label_produk' => $label,
      'kata_kunci_tolak' => $tolak,
      'kode_sku' => $sku,
      'batas_harga_maks' => $batas,
      'jumlah' => $kon['jumlah_bawaan'] ?: '1x',
      'metode_pembayaran' => $kon['metode_bayar_bawaan'] ?: 'QRIS',
      'setelah_pembayaran' => $decodeJson($kon['langkah_setelah_bayar'] ?? null) ?: ['Lewati'],
      'tombol_cek_status' => $kon['tombol_cek_status'] ?: 'Cek Status',
    ];

    $cek = $db->prepare('SELECT id FROM produk_supplier_bot WHERE produk_id = ? AND konektor_id = ? LIMIT 1');
    $cek->execute([$prodId, $konId]);
    $existId = $cek->fetchColumn();
    if ($existId) {
      $db->prepare('UPDATE produk_supplier_bot SET nama_supplier=?, username_bot=?, perintah_cek=?, tombol_pilihan=?, label_produk_wajib=?, kata_kunci_tolak=?, kode_sku_bot=?, batas_harga_maks=?, prioritas=?, alur_json=?, harga_terakhir=CASE WHEN ? > 0 THEN ? ELSE harga_terakhir END, stok_status=CASE WHEN ? <> "belum_dicek" THEN ? ELSE stok_status END, aktif=1, diubah_pada=UTC_TIMESTAMP() WHERE id=?')
         ->execute([$kon['nama_supplier'], $kon['username_bot'], $kon['perintah_awal'], $nomor ?: null, $label, $tolak ?: null, $sku ?: null, $batas, $prio, $jsonEncode($alur), $harga, $harga, $stok, $stok, (int)$existId]);
    } else {
      $db->prepare('INSERT INTO produk_supplier_bot (produk_id, konektor_id, nama_supplier, username_bot, perintah_cek, tombol_pilihan, label_produk_wajib, kata_kunci_tolak, kode_sku_bot, batas_harga_maks, prioritas, alur_json, harga_terakhir, stok_status, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)')
         ->execute([$prodId, $konId, $kon['nama_supplier'], $kon['username_bot'], $kon['perintah_awal'], $nomor ?: null, $label, $tolak ?: null, $sku ?: null, $batas, $prio, $jsonEncode($alur), $harga, $stok]);
    }
    return true;
}
function terapkanHasilDeteksiAgen(PDO $db, array &$row, array $cfg, array $json, string $produkNama, callable $jsonEncode): array {
    $statusDeteksi = (string)($json['status_deteksi'] ?? ($json['ditemukan'] ? 'ok' : 'nama_tidak_terdeteksi'));
    $harga = (float)($json['harga'] ?? 0);
    $stok = (string)($json['stok'] ?? 'belum_dicek');
    $nomorBaru = trim((string)($json['nomor_terpilih'] ?? $json['pilihan_produk'] ?? ''));
    $nomorLama = trim((string)($json['nomor_lama'] ?? ''));
    $namaTerdeteksi = trim((string)($json['nama_terdeteksi'] ?? ''));
    $skuTerdeteksi = trim((string)($json['kode_sku_terdeteksi'] ?? ''));
    $kandidatMirip = is_array($json['kandidat_mirip'] ?? null) ? $json['kandidat_mirip'] : [];
    $trace = !empty($json['langkah_navigasi']) ? ('Alur Eksplorasi: ' . implode(' ➔ ', $json['langkah_navigasi']) . "\n\n") : '';
    $peringatan = null;

    if ($statusDeteksi === 'nama_tidak_terdeteksi' || empty($json['ditemukan'])) {
        $stok = 'tidak_terdeteksi';
        $statusDeteksi = 'nama_tidak_terdeteksi';
        $row['harga_terakhir'] = 0;
        $row['stok_status'] = $stok;
        $row['status_deteksi'] = $statusDeteksi;
        $infoMirip = !empty($kandidatMirip) ? (' Kandidat mirip terlihat: ' . implode(', ', $kandidatMirip) . '.') : '';
        $msgBalas = trim((string)($json['pesan'] ?? "Produk '{$produkNama}' tidak terdeteksi di bot."));
        $row['balasan_terakhir'] = $trace . $msgBalas . $infoMirip;
        $row['terakhir_dicek'] = gmdate('Y-m-d H:i:s');
        $db->prepare('UPDATE produk_supplier_bot SET harga_terakhir = 0, stok_status = ?, status_deteksi = ?, balasan_terakhir = ?, terakhir_dicek = UTC_TIMESTAMP() WHERE id = ?')
            ->execute([$stok, $statusDeteksi, $row['balasan_terakhir'], $row['id']]);
        $targetLbl = $cfg['label_produk_wajib'] !== '' ? $cfg['label_produk_wajib'] : $produkNama;
        $notifMsg = "Nama produk '{$targetLbl}' tidak terdeteksi saat cek langsung ke {$cfg['nama_supplier']} ({$cfg['username_bot']}).{$infoMirip}";
        kirimNotifPemilikAdmin($db, 'peringatan_agent', "Nama Produk Tidak Terdeteksi · {$produkNama}", $notifMsg);
        $peringatan = ['jenis' => 'nama_tidak_terdeteksi', 'supplier' => $cfg['nama_supplier'], 'pesan' => $notifMsg];
    } else {
        $alurUpdated = $cfg['alur'];
        if ($nomorBaru !== '' && ($statusDeteksi === 'nomor_bergeser' || empty($alurUpdated['produk']))) {
            $alurUpdated['produk'] = $nomorBaru;
            $alurUpdated['pilihan_produk'] = $nomorBaru;
        }
        if ($skuTerdeteksi !== '' && empty($row['kode_sku_bot'])) {
            $row['kode_sku_bot'] = $skuTerdeteksi;
        }
        $row['harga_terakhir'] = $harga;
        $row['stok_status'] = $stok;
        $row['status_deteksi'] = $statusDeteksi;
        $row['tombol_pilihan'] = $nomorBaru !== '' ? $nomorBaru : ($row['tombol_pilihan'] ?? null);
        $row['balasan_terakhir'] = $trace . (string)($json['teks_balasan'] ?? $json['pesan'] ?? '');
        $row['terakhir_dicek'] = gmdate('Y-m-d H:i:s');
        $db->prepare('UPDATE produk_supplier_bot SET tombol_pilihan = ?, kode_sku_bot = COALESCE(NULLIF(?, ""), kode_sku_bot), alur_json = ?, harga_terakhir = ?, stok_status = ?, status_deteksi = ?, balasan_terakhir = ?, terakhir_dicek = UTC_TIMESTAMP() WHERE id = ?')
            ->execute([
                $row['tombol_pilihan'],
                $skuTerdeteksi,
                !empty($alurUpdated) ? $jsonEncode($alurUpdated) : null,
                $harga,
                $stok,
                $statusDeteksi,
                $row['balasan_terakhir'],
                $row['id'],
            ]);

        if ($statusDeteksi === 'nomor_bergeser' && $nomorBaru !== '') {
            $notifMsg = "Nomor pilihan produk '{$produkNama}' di {$cfg['nama_supplier']} ({$cfg['username_bot']}) bergeser dari [" . ($nomorLama ?: '?') . "] menjadi [{$nomorBaru}] ({$namaTerdeteksi}). Agent telah mempelajari dan memperbarui nomor otomatis.";
            kirimNotifPemilikAdmin($db, 'info_agent', "Nomor Menu Bergeser · {$produkNama}", $notifMsg);
            $peringatan = ['jenis' => 'nomor_bergeser', 'supplier' => $cfg['nama_supplier'], 'pesan' => $notifMsg];
        }
        if ($stok === 'habis' || $statusDeteksi === 'stok_habis') {
            $targetLbl = $namaTerdeteksi ?: ($cfg['label_produk_wajib'] ?: $produkNama);
            $notifMsg = "Stok '{$targetLbl}' pada {$cfg['nama_supplier']} ({$cfg['username_bot']}) terdeteksi kosong/habis (0 unit) saat pengecekan langsung.";
            kirimNotifPemilikAdmin($db, 'stok_supplier', "Stok Supplier Kosong · {$produkNama}", $notifMsg);
            $peringatan = ['jenis' => 'stok_habis', 'supplier' => $cfg['nama_supplier'], 'pesan' => $notifMsg];
        } elseif ($statusDeteksi === 'harga_melebihi_batas') {
            $notifMsg = "Harga '{$produkNama}' pada {$cfg['nama_supplier']} (Rp " . number_format($harga, 0, ',', '.') . ") melebihi batas maksimal modal.";
            kirimNotifPemilikAdmin($db, 'peringatan_agent', "Harga Melebihi Batas · {$produkNama}", $notifMsg);
            $peringatan = ['jenis' => 'harga_melebihi_batas', 'supplier' => $cfg['nama_supplier'], 'pesan' => $notifMsg];
        }
    }
    return ['status_deteksi' => $statusDeteksi, 'peringatan' => $peringatan];
}
function apakahKonektorPunyaAlurQrisTeruji(PDO $db, array $kon, callable $decode): bool {
    $snap = $decode($kon['katalog_terakhir_json'] ?? null);
    $tested = is_array($snap['pengaturan_teruji'] ?? null) ? $snap['pengaturan_teruji'] : null;
    if ($tested && trim((string)($tested['diuji_pada'] ?? '')) !== '') {
        return true;
    }
    $konId = (int)($kon['id'] ?? 0);
    if ($konId <= 0) return false;
    $q = $db->prepare('SELECT alur_json FROM produk_supplier_bot WHERE konektor_id = ? AND aktif = 1 AND alur_json IS NOT NULL');
    $q->execute([$konId]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $rawAlur) {
        $alur = $decode($rawAlur);
        if (!empty($alur['teruji_qris'])) {
            return true;
        }
    }
    return false;
}
function bersihkanTeksLayananPublik(mixed $raw, int $maxLen, string $label): string {
    $clean = trim(strip_tags((string)($raw ?? '')));
    $clean = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean);
    if (mb_strlen($clean) > $maxLen) {
        throw new DomainException("{$label} maksimal {$maxLen} karakter.", 422);
    }
    return $clean;
}
function validasiInputLayananSupplier(PDO $db, array $kon, array $body, callable $decode): array {
    $nama = bersihkanTeksLayananPublik($body['nama'] ?? '', 160, 'Nama layanan');
    if ($nama === '') {
        throw new DomainException('Nama layanan wajib diisi.', 422);
    }
    $deskripsi = bersihkanTeksLayananPublik($body['deskripsi'] ?? '', 3000, 'Deskripsi publik');
    $dataDiperlukan = bersihkanTeksLayananPublik($body['data_diperlukan'] ?? '', 3000, 'Data yang diperlukan');
    $syaratKetentuan = bersihkanTeksLayananPublik($body['syarat_ketentuan'] ?? '', 5000, 'Syarat & ketentuan');

    $teksPublik = $nama . "\n" . $deskripsi . "\n" . $dataDiperlukan . "\n" . $syaratKetentuan;
    if (preg_match('/(?:https?:\/\/)?(?:t\.me|telegram\.me)\/[A-Za-z0-9_]{3,}/i', $teksPublik)
        || preg_match('/(?:^|[\s(])@[A-Za-z0-9_]{4,}/u', $teksPublik)) {
        throw new DomainException('Teks layanan publik tidak boleh memuat username bot (@...) atau tautan Telegram supplier.', 422);
    }
    $semuaKonektor = $db->query('SELECT nama_supplier, username_bot FROM konektor_supplier')->fetchAll();
    foreach ($semuaKonektor as $rowKon) {
        $supName = trim((string)($rowKon['nama_supplier'] ?? ''));
        if (mb_strlen($supName) >= 3 && preg_match('/(?<![\pL\pN])' . preg_quote($supName, '/') . '(?![\pL\pN])/iu', $teksPublik)) {
            throw new DomainException('Teks layanan publik tidak boleh mencantumkan nama supplier internal.', 422);
        }
        $botHandle = ltrim(trim((string)($rowKon['username_bot'] ?? '')), '@');
        if (strlen($botHandle) >= 4 && preg_match('/(?<![A-Za-z0-9_])' . preg_quote($botHandle, '/') . '(?![A-Za-z0-9_])/i', $teksPublik)) {
            throw new DomainException('Teks layanan publik tidak boleh mencantumkan identitas bot supplier.', 422);
        }
    }

    $hargaRaw = $body['harga_reseller'] ?? null;
    $harga = null;
    if ($hargaRaw !== null && $hargaRaw !== '') {
        if (!is_numeric($hargaRaw) || !is_finite((float)$hargaRaw) || (float)$hargaRaw < 0 || (float)$hargaRaw > 1000000000) {
            throw new DomainException('Harga reseller tidak valid.', 422);
        }
        $harga = (float)$hargaRaw;
    }

    $alurDitetapkan = !empty($body['alur_ditetapkan']);
    $aktif = !empty($body['aktif']);
    if ($alurDitetapkan && !apakahKonektorPunyaAlurQrisTeruji($db, $kon, $decode)) {
        throw new DomainException('Alur belum dapat ditetapkan. Jalankan Uji QRIS hingga QR muncul lalu simpan alur teruji pada konektor ini terlebih dahulu.', 422);
    }
    if ($aktif) {
        if ((int)($kon['aktif'] ?? 0) !== 1) {
            throw new DomainException('Konektor supplier sedang nonaktif. Aktifkan konektor terlebih dahulu sebelum menampilkan layanan.', 422);
        }
        if (!$alurDitetapkan) {
            throw new DomainException('Layanan belum dapat ditampilkan ke reseller sebelum alur QRIS teruji ditetapkan.', 422);
        }
        if ($harga === null || $harga <= 0) {
            throw new DomainException('Isi harga reseller lebih dari Rp 0 sebelum menampilkan layanan ke reseller.', 422);
        }
    }

    return [
        'nama' => $nama,
        'deskripsi' => $deskripsi !== '' ? $deskripsi : null,
        'data_diperlukan' => $dataDiperlukan !== '' ? $dataDiperlukan : null,
        'syarat_ketentuan' => $syaratKetentuan !== '' ? $syaratKetentuan : null,
        'harga_reseller' => $harga,
        'alur_ditetapkan' => $alurDitetapkan ? 1 : 0,
        'aktif' => $aktif ? 1 : 0,
    ];
}
Keamanan::boot();
$method = Permintaan::method(); $path = Permintaan::path();
if ($path === '/api/csrf' && $method === 'GET') Respons::ok(['token'=>Keamanan::csrf()]);
$adalahMasukN8n = in_array($path, ['/api/internal/supplier-insight','/api/internal/worker-health'], true) && $method === 'POST';
$adalahWebhookTopup = ($path === '/api/topup/webhook-mutasi' && $method === 'POST');
if (!$adalahMasukN8n && !$adalahWebhookTopup) {
  Keamanan::verifyCsrf();
}
try {
 $db = KoneksiBasisData::connection(); $body = Permintaan::body(); $u = null;
 $json = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
 $decode = fn($v) => $v ? (json_decode($v,true) ?: []) : [];
 $audit = fn($aksi,$entitas,$id=null,$detail=[]) => AuditAktivitas::log($db,$aksi,$entitas,$id,$detail);
 $cekBatasGagalToken = static function (string $identitas) use ($db): string {
   $ip = Keamanan::clientIp();
   $q = $db->prepare("SELECT COUNT(*) FROM percobaan_masuk WHERE identitas = ? AND alamat_ip = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) AND berhasil = 0");
   $q->execute([$identitas, $ip]);
   if ((int)$q->fetchColumn() >= 15) {
     Respons::fail(429, 'Terlalu banyak percobaan otorisasi gagal. Coba lagi 15 menit kemudian.');
   }
   return $ip;
 };
 $catatGagalToken = static function (string $identitas, string $ip) use ($db): void {
   $db->prepare('INSERT INTO percobaan_masuk(identitas, alamat_ip, berhasil) VALUES(?, ?, 0)')->execute([$identitas, $ip]);
 };
 if ($adalahMasukN8n) {
   $ipTok = $cekBatasGagalToken('internal_n8n');
   $berkasKonfigurasiInternal = dirname(__DIR__, 2) . '/config/integrasi_internal.php';
   $konfigurasiInternal = is_file($berkasKonfigurasiInternal) ? require $berkasKonfigurasiInternal : [];
   $tokenHarapan = (string)($konfigurasiInternal['n8n_ingest_token'] ?? '');
   $tokenDikirim = (string)($_SERVER['HTTP_X_PASSPLAY_INTERNAL_TOKEN'] ?? $_SERVER['HTTP_X_PASSSPLAY_INTERNAL_TOKEN'] ?? '');
   if (strlen($tokenHarapan) < 32 || $tokenDikirim === '' || !hash_equals($tokenHarapan, $tokenDikirim)) {
     $catatGagalToken('internal_n8n', $ipTok);
     Respons::fail(401, 'Token integrasi internal tidak valid.');
   }
   if ($path === '/api/internal/worker-health') {
     $status=trim((string)($body['status']??'offline'));$pesan=mb_substr(trim((string)($body['pesan']??'')),0,500);
     if(!in_array($status,['ready','needs_login','offline'],true)) Respons::fail(422,'Status worker tidak valid.');
     $simpan=$db->prepare("INSERT INTO pengaturan(kunci,nilai,diubah_pada) VALUES('telegram_worker_health',?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai),diubah_pada=UTC_TIMESTAMP()");$simpan->execute([$json(['status'=>$status,'pesan'=>$pesan])]);Respons::ok(['status'=>$status]);
   }
   $botId = (int)($body['supplier_bot_id'] ?? 0);
   $harga = (float)($body['harga_supplier'] ?? 0);
   $stok = strtolower(trim((string)($body['stok'] ?? 'belum_dicek')));
   $ringkasan = trim(strip_tags((string)($body['ringkasan'] ?? '')));
   if ($botId <= 0 || $harga < 0 || $harga > 100000000) {
     Respons::fail(422, 'ID bot supplier atau harga hasil analisis tidak valid.');
   }
   if (!in_array($stok, ['tersedia','habis','gangguan','belum_dicek'], true)) $stok = 'belum_dicek';
   if (mb_strlen($ringkasan) > 1000) $ringkasan = mb_substr($ringkasan, 0, 1000);
   $cekBot = $db->prepare('SELECT id FROM produk_supplier_bot WHERE id = ? LIMIT 1');
   $cekBot->execute([$botId]);
   if (!$cekBot->fetch()) Respons::fail(404, 'Bot supplier tidak ditemukan.');
   $simpan = $db->prepare('UPDATE produk_supplier_bot SET harga_terakhir = ?, stok_status = ?, balasan_terakhir = ?, terakhir_dicek = UTC_TIMESTAMP() WHERE id = ?');
   $simpan->execute([$harga, $stok, $ringkasan, $botId]);
   $audit('sinkronisasi_n8n','supplier_bot',$botId,['harga'=>$harga,'stok'=>$stok]);
   Respons::ok(['supplier_bot_id'=>$botId,'harga_supplier'=>$harga,'stok'=>$stok], 'Hasil analisis n8n tersimpan.');
 }
 if ($adalahWebhookTopup) {
   $ipHook = $cekBatasGagalToken('webhook_topup');
   $cfgPub = ResellerCanvaPublik::muatPengaturan($db);
   $secretHarapan = (string)$cfgPub['topup_webhook_secret'];
   $secretDikirim = ResellerCanvaPublik::bacaSecretHeaderWebhook();
   if (strlen($secretHarapan) < 24 || $secretDikirim === '' || !hash_equals($secretHarapan, $secretDikirim)) {
     $catatGagalToken('webhook_topup', $ipHook);
     Respons::fail(401, 'Secret webhook top-up tidak valid.');
   }
   $nominalMasuk = ResellerCanvaPublik::ekstrakNominalMutasi($body);
   if ($nominalMasuk <= 0) {
     Respons::ok(['cocok' => false], 'Notifikasi diabaikan karena bukan nominal kredit yang valid.');
   }
   $refRaw = mb_substr(trim((string)($body['referensi'] ?? $body['teks'] ?? $body['pesan'] ?? 'Webhook Mutasi GoPay')), 0, 250);
   $resKredit = ResellerCanvaPublik::withNamedLock($db, 'passplay_topup_nominal', 5, function () use ($db, $nominalMasuk, $refRaw, $audit) {
     $db->exec("UPDATE reseller_topup SET status = 'kedaluwarsa' WHERE status = 'menunggu' AND kedaluwarsa_pada <= UTC_TIMESTAMP()");
     $qMatch = $db->prepare("SELECT id FROM reseller_topup WHERE status = 'menunggu' AND ROUND(total_bayar) = ? AND kedaluwarsa_pada > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1");
     $qMatch->execute([$nominalMasuk]);
     $matchedTopupId = (int)$qMatch->fetchColumn();
     if ($matchedTopupId > 0) {
       return ResellerCanvaPublik::terapkanKreditTopup($db, $matchedTopupId, $refRaw, null, $audit, true);
     }
     // Idempoten untuk webhook identik/berulang yang tiba sesaat setelah top-up dilunasi.
     $qDup = $db->prepare(
       "SELECT t.id, t.nomor, t.user_id, t.total_bayar, u.nama AS reseller_nama, COALESCE(w.saldo, 0) AS saldo_saat_ini
        FROM reseller_topup t
        JOIN pengguna u ON u.id = t.user_id
        LEFT JOIN reseller_dompet w ON w.user_id = t.user_id
        WHERE t.status = 'lunas'
          AND ROUND(t.total_bayar) = ?
          AND (
            (? <> '' AND ? <> 'Webhook Mutasi GoPay' AND t.referensi_webhook = ?)
            OR t.dibayar_pada >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 SECOND)
          )
        ORDER BY t.dibayar_pada DESC, t.id DESC
        LIMIT 1"
     );
     $qDup->execute([$nominalMasuk, $refRaw, $refRaw, $refRaw]);
     $dup = $qDup->fetch();
     if ($dup) {
       return [
         'id' => (int)$dup['id'],
         'nomor' => $dup['nomor'],
         'reseller_id' => (int)$dup['user_id'],
         'reseller_nama' => $dup['reseller_nama'],
         'total_bayar' => (float)$dup['total_bayar'],
         'saldo_sesudah' => (float)$dup['saldo_saat_ini'],
         'sudah_diproses' => true,
       ];
     }
     return null;
   });
   if ($resKredit === null) {
     Respons::ok(['cocok' => false, 'nominal' => $nominalMasuk], 'Belum ada tagihan top-up aktif dengan nominal tersebut.');
   }
   if (empty($resKredit['sudah_diproses'])) {
     kirimNotifPemilikAdmin($db, 'topup_reseller_lunas', "Top-Up Reseller Lunas · {$resKredit['nomor']}", "{$resKredit['reseller_nama']} mengisi saldo Rp " . number_format((float)$resKredit['total_bayar'], 0, ',', '.') . ' via QRIS GoPay otomatis.');
   }
   $msgHook = !empty($resKredit['sudah_diproses'])
     ? 'Tagihan top-up ini sudah diproses sebelumnya.'
     : 'Saldo reseller berhasil ditambahkan.';
   Respons::ok(['cocok' => true] + $resKredit, $msgHook);
 }
 if ($path === '/api/publik/branding' && $method === 'GET') {
   Respons::ok(muatBrandingToko($db));
 }
 if ($path === '/api/publik/canva' && $method === 'GET') {
   $cfgPub = ResellerCanvaPublik::muatPengaturan($db);
   $prod = $db->query("SELECT id, nama FROM produk WHERE internal_canva = 1 AND status = 'aktif' AND TRIM(COALESCE(invite_url, '')) <> '' ORDER BY id DESC LIMIT 1")->fetch();
   [$fromUtc, $toUtc] = ResellerCanvaPublik::batasHariIniUtc();
   $qUsed = $db->prepare('SELECT COUNT(*) FROM canva_publik_klaim WHERE dibuat_pada >= ? AND dibuat_pada < ?');
   $qUsed->execute([$fromUtc, $toUtc]);
   $usedToday = (int)$qUsed->fetchColumn();
   $sisaHariIni = $prod && $cfgPub['canva_publik_aktif'] ? max(0, $cfgPub['canva_publik_limit_harian'] - $usedToday) : 0;
   $kopiMerchant = '';
   if ($cfgPub['qris_gopay_merchant_raw'] !== '') {
     try {
       $kopiMerchant = QrisDinamis::validasiQris($cfgPub['qris_gopay_merchant_raw'])['merchant_nama'];
     } catch (Throwable) {
       $kopiMerchant = '';
     }
   }
   $supportWa = preg_replace('/\D+/', '', (string)($cfgPub['reseller_problem_whatsapp'] ?: $cfgPub['reseller_refund_whatsapp'])) ?? '';
   $supportEmail = '';
   try {
     $ecPub = muatKonfigurasiEmail($db);
     $candEmail = strtolower(trim((string)($ecPub['from_address'] ?? '')));
     if (filter_var($candEmail, FILTER_VALIDATE_EMAIL) && ($ecPub['sumber'] ?? '') !== 'dev') {
       $supportEmail = $candEmail;
     }
   } catch (Throwable) {
     $supportEmail = '';
   }
   Respons::ok([
     'aktif' => $cfgPub['canva_publik_aktif'],
     'slug' => $cfgPub['canva_publik_slug'],
     'tersedia' => (bool)$prod && $cfgPub['canva_publik_aktif'] && $sisaHariIni > 0,
     'nama_program' => $prod ? (string)$prod['nama'] : 'Canva Gratis PassPlay',
     'kuota_harian' => $cfgPub['canva_publik_limit_harian'],
     'terpakai_hari_ini' => $usedToday,
     'sisa_hari_ini' => $sisaHariIni,
     'daftar_reseller_aktif' => $cfgPub['reseller_daftar_mandiri_aktif'],
     'turnstile_site_key' => $cfgPub['canva_publik_turnstile_site_key'],
     'iklan_reseller' => [
       'aktif' => $cfgPub['canva_iklan_reseller_aktif'],
       'harga_1u1p' => (int)round($cfgPub['reseller_harga_1u1p']),
       'harga_anti_limit' => (int)round($cfgPub['reseller_harga_anti_limit']),
       'daftar_mandiri_aktif' => $cfgPub['reseller_daftar_mandiri_aktif'],
     ],
     'kopi_admin' => [
       'aktif' => $cfgPub['canva_kopi_aktif'],
       'qris_tersedia' => ($kopiMerchant !== ''),
       'merchant_nama' => $kopiMerchant,
       'pesan' => $cfgPub['canva_kopi_pesan'],
     ],
     'grup_eksternal' => $cfgPub['canva_grup_link_eksternal'],
     'support' => [
       'whatsapp' => $supportWa,
       'email' => $supportEmail,
     ],
     'branding' => muatBrandingToko($db),
   ]);
 }
 if ($path === '/api/publik/kopi' && $method === 'POST') {
   if (trim((string)($body['website_url'] ?? '')) !== '') {
     Respons::fail(422, 'Permintaan tidak valid.');
   }
   $cfgPub = ResellerCanvaPublik::muatPengaturan($db);
   if (!$cfgPub['canva_kopi_aktif']) {
     Respons::fail(422, 'Fitur dukungan Program Canva Gratis sedang tidak aktif.');
   }
   $ip = Keamanan::clientIp();
   if (!ResellerCanvaPublik::verifikasiTurnstile($cfgPub['canva_publik_turnstile_secret'], (string)($body['turnstile_token'] ?? ''), $ip)) {
     Respons::fail(422, 'Verifikasi keamanan anti-bot tidak valid. Muat ulang dan coba lagi.');
   }
   $nominal = (int)round((float)($body['nominal'] ?? 0));
   if ($nominal < 1000 || $nominal > 100000 || ($nominal % 1000) !== 0) {
     Respons::fail(422, 'Nominal dukungan harus antara Rp 1.000 hingga Rp 100.000 dalam kelipatan Rp 1.000.');
   }
   if ($cfgPub['qris_gopay_merchant_raw'] === '') {
     Respons::fail(422, 'QRIS dukungan belum tersedia.');
   }
   $nama = mb_substr(trim(strip_tags((string)($body['nama'] ?? ''))), 0, 80);
   if ($nama === '') $nama = 'Sobat Canva';
   $pesan = mb_substr(trim(strip_tags((string)($body['pesan'] ?? ''))), 0, 220);

   $infoQr = QrisDinamis::validasiQris($cfgPub['qris_gopay_merchant_raw']);
   $qrisDyn = QrisDinamis::buatDinamis($cfgPub['qris_gopay_merchant_raw'], $nominal);

   $createdKopi = ResellerCanvaPublik::withNamedLock($db, 'passplay_kopi_create', 5, function () use ($db, $ip, $nominal, $nama, $pesan, $audit) {
     $db->beginTransaction();
     try {
       $qCool = $db->prepare('SELECT COUNT(*) FROM canva_kopi_dukungan WHERE alamat_ip = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 SECOND) FOR UPDATE');
       $qCool->execute([$ip]);
       if ((int)$qCool->fetchColumn() > 0) {
         throw new DomainException('Mohon tunggu sebentar sebelum membuat kode QRIS kopi berikutnya.', 429);
       }
       $qHour = $db->prepare('SELECT COUNT(*) FROM canva_kopi_dukungan WHERE alamat_ip = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR) FOR UPDATE');
       $qHour->execute([$ip]);
       if ((int)$qHour->fetchColumn() >= 10) {
         throw new DomainException('Batas pembuatan QRIS dukungan per jam telah tercapai. Terima kasih!', 429);
       }
       $qBendung = $db->prepare("SELECT 1 FROM reseller_topup WHERE status = 'menunggu' AND ROUND(total_bayar) = ? AND kedaluwarsa_pada > UTC_TIMESTAMP() LIMIT 1 FOR UPDATE");
       $qBendung->execute([$nominal]);
       if ($qBendung->fetchColumn()) {
         throw new DomainException('Nominal ini sedang dipakai antrean tagihan lain. Silakan pilih nominal kelipatan Rp 1.000 lainnya.', 409);
       }
       $kode = 'KOPI-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
       $db->prepare('INSERT INTO canva_kopi_dukungan(kode, nama_pengirim, pesan, nominal, status, alamat_ip) VALUES(?, ?, ?, ?, \'qr_dibuat\', ?)')
          ->execute([$kode, $nama, $pesan !== '' ? $pesan : null, $nominal, $ip]);
       $newKopiId = (int)$db->lastInsertId();
       $audit('buat_qr_kopi_publik', 'canva_kopi_dukungan', $newKopiId, ['kode' => $kode, 'nominal' => $nominal]);
       $db->commit();
       return ['id' => $newKopiId, 'kode' => $kode];
     } catch (Throwable $e) {
       if ($db->inTransaction()) $db->rollBack();
       throw $e;
     }
   });

   Respons::created([
     'kode' => $createdKopi['kode'],
     'nominal' => $nominal,
     'merchant_nama' => $infoQr['merchant_nama'],
     'qris_payload' => $qrisDyn,
     'nama_pengirim' => $nama,
     'pesan' => $pesan,
   ], 'QRIS dukungan berhasil dibuat. Silakan pindai melalui aplikasi pembayaran favorit Anda.');
 }
 if (preg_match('#^/api/publik/kopi/(KOPI-\d{8}-[A-F0-9]{6})/konfirmasi$#', $path, $mKopi) && $method === 'POST') {
   if (trim((string)($body['website_url'] ?? '')) !== '') {
     Respons::fail(422, 'Permintaan tidak valid.');
   }
   $kode = $mKopi[1];
   $qRow = $db->prepare('SELECT id, kode, nama_pengirim, pesan, nominal, status, alamat_ip FROM canva_kopi_dukungan WHERE kode = ? LIMIT 1');
   $qRow->execute([$kode]);
   $row = $qRow->fetch();
   if (!$row) {
     Respons::fail(404, 'Referensi dukungan tidak ditemukan.');
   }
   $ip = Keamanan::clientIp();
   if (!hash_equals((string)$row['alamat_ip'], $ip)) {
     Respons::fail(403, 'Konfirmasi hanya dapat dikirim dari perangkat yang membuat QRIS ini.');
   }
   if ((string)$row['status'] === 'qr_dibuat') {
     $upd = $db->prepare("UPDATE canva_kopi_dukungan SET status = 'terkirim_konfirmasi', dikonfirmasi_pada = UTC_TIMESTAMP() WHERE id = ? AND status = 'qr_dibuat'");
     $upd->execute([(int)$row['id']]);
     if ($upd->rowCount() > 0) {
       $audit('konfirmasi_kopi_publik', 'canva_kopi_dukungan', (int)$row['id'], ['kode' => $kode, 'nominal' => (int)$row['nominal']]);
       $msgExtra = trim((string)($row['pesan'] ?? ''));
       kirimNotifPemilikAdmin(
         $db,
         'kopi_admin_canva',
         "Dukungan Program Canva Gratis · {$kode}",
         "{$row['nama_pengirim']} mengonfirmasi dukungan Rp " . number_format((int)$row['nominal'], 0, ',', '.') . ($msgExtra !== '' ? " — \"{$msgExtra}\"" : '') . ' (cek mutasi GoPay Anda).'
       );
     }
   }
   Respons::ok(['kode' => $kode, 'status' => 'terkirim_konfirmasi'], 'Terima kasih, dukungan Anda telah diterima.');
 }
 if ($path === '/api/publik/canva/klaim' && $method === 'POST') {
   if (trim((string)($body['website_url'] ?? '')) !== '') {
     Respons::fail(422, 'Permintaan tidak valid.');
   }
   $cfgPub = ResellerCanvaPublik::muatPengaturan($db);
   if (!$cfgPub['canva_publik_aktif']) {
     Respons::fail(422, 'Program undangan Canva gratis publik sedang ditutup sementara.');
   }
   $ip = Keamanan::clientIp();
   if (!ResellerCanvaPublik::verifikasiTurnstile($cfgPub['canva_publik_turnstile_secret'], (string)($body['turnstile_token'] ?? ''), $ip)) {
     Respons::fail(422, 'Verifikasi keamanan anti-bot tidak valid. Muat ulang dan coba lagi.');
   }
   $nama = trim((string)($body['nama'] ?? ''));
   $email = strtolower(trim((string)($body['email'] ?? '')));
   if ($nama === '' || mb_strlen($nama) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
     Respons::fail(422, 'Nama lengkap dan alamat email valid wajib diisi.');
   }
   $reserved = ResellerCanvaPublik::withNamedLock($db, 'passplay_canva_klaim', 5, function () use ($db, $cfgPub, $ip, $nama, $email) {
     $qCool = $db->prepare('SELECT COUNT(*) FROM canva_publik_klaim WHERE alamat_ip = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 60 SECOND)');
     $qCool->execute([$ip]);
     if ((int)$qCool->fetchColumn() > 0) {
       Respons::fail(429, 'Mohon tunggu 1 menit sebelum mengirim permintaan undangan berikutnya.');
     }
     [$fromUtc, $toUtc] = ResellerCanvaPublik::batasHariIniUtc();
     $qIp = $db->prepare('SELECT COUNT(*) FROM canva_publik_klaim WHERE alamat_ip = ? AND dibuat_pada >= ? AND dibuat_pada < ?');
     $qIp->execute([$ip, $fromUtc, $toUtc]);
     if ((int)$qIp->fetchColumn() >= $cfgPub['canva_publik_limit_ip_harian']) {
       Respons::fail(429, 'Batas klaim undangan Canva gratis dari perangkat/IP Anda hari ini telah tercapai.');
     }
     $qTot = $db->prepare('SELECT COUNT(*) FROM canva_publik_klaim WHERE dibuat_pada >= ? AND dibuat_pada < ?');
     $qTot->execute([$fromUtc, $toUtc]);
     $usedToday = (int)$qTot->fetchColumn();
     if ($usedToday >= $cfgPub['canva_publik_limit_harian']) {
       Respons::fail(422, 'Kuota Canva gratis hari ini sudah habis. Silakan coba kembali besok.');
     }
     $prod = $db->query("SELECT id, nama, invite_url FROM produk WHERE internal_canva = 1 AND status = 'aktif' AND TRIM(COALESCE(invite_url, '')) <> '' ORDER BY id DESC LIMIT 1")->fetch();
     if (!$prod) {
       Respons::fail(422, 'Link tim Canva gratis belum tersedia atau sedang diperbarui oleh pemilik toko.');
     }
     // Email yang sama boleh meminta pengiriman ulang. Proteksi penyalahgunaan
     // tetap dijaga oleh cooldown, batas IP harian, dan kuota harian di atas.
     validasiUrlCanva((string)$prod['invite_url']);
     $emailSubject = 'Undangan Canva Gratis — ' . (trim((string)$prod['nama']) ?: 'PassPlay');
     try {
       $logId = ResellerCanvaPublik::buatAntreanEmailLog($db, $email, $emailSubject, null);
     } catch (PDOException $logErr) {
       $drvCode = (int)($logErr->errorInfo[1] ?? 0);
       error_log('[PassPlay Publik Canva EmailLog] ' . $logErr->getMessage());
       throw new DomainException("Pendaftaran undangan Canva belum dapat diproses karena kendala sistem (Kode: EML-{$drvCode}). Silakan hubungi Tim Support untuk perbaikan kendala.", 500);
     }
     try {
       $db->prepare('INSERT INTO canva_publik_klaim(produk_id, nama_penerima, email_penerima, alamat_ip, email_log_id) VALUES(?, ?, ?, ?, ?)')
          ->execute([(int)$prod['id'], $nama, $email, $ip, $logId]);
     } catch (PDOException $e) {
       if ((string)$e->getCode() === '23000') {
         ResellerCanvaPublik::longgarkanKolomNullablePublik($db);
         try {
           $db->prepare('INSERT INTO canva_publik_klaim(produk_id, nama_penerima, email_penerima, alamat_ip, email_log_id) VALUES(?, ?, ?, ?, ?)')
              ->execute([(int)$prod['id'], $nama, $email, $ip, $logId]);
         } catch (PDOException $retryErr) {
           error_log('[PassPlay Publik Canva DB] ' . $retryErr->getMessage());
           $db->prepare('DELETE FROM email_log WHERE id = ?')->execute([$logId]);
           $drvCode = (int)($retryErr->errorInfo[1] ?? 0);
           throw new DomainException("Pendaftaran undangan Canva belum dapat diproses karena kendala sistem (Kode: CPK-{$drvCode}). Silakan hubungi Tim Support untuk perbaikan kendala.", 500);
         }
       } else {
         $db->prepare('DELETE FROM email_log WHERE id = ?')->execute([$logId]);
         $drvCode = (int)($e->errorInfo[1] ?? 0);
         error_log('[PassPlay Publik Canva DB] ' . $e->getMessage());
         throw new DomainException("Pendaftaran undangan Canva belum dapat diproses karena kendala sistem (Kode: DB-{$drvCode}). Silakan hubungi Tim Support untuk perbaikan kendala.", 500);
       }
     }
     return [
       'claim_id' => (int)$db->lastInsertId(),
       'log_id' => $logId,
       'email_subject' => $emailSubject,
       'prod' => $prod,
       'used_today' => $usedToday,
     ];
   });
   $claimId = (int)$reserved['claim_id'];
   $logId = (int)$reserved['log_id'];
   $emailSubject = (string)$reserved['email_subject'];
   $prod = $reserved['prod'];
   $usedToday = (int)$reserved['used_today'];
   try {
     ResellerCanvaPublik::kirimEmailUndanganCanva(
       $db,
       $email,
       $nama,
       $emailSubject,
       (string)$prod['nama'],
       (string)$prod['invite_url'],
       null,
       'muatKonfigurasiEmail',
       'validasiUrlCanva',
       $logId
     );
   } catch (DomainException $e) {
     $db->prepare('DELETE FROM canva_publik_klaim WHERE id = ?')->execute([$claimId]);
     throw $e;
   } catch (Throwable $e) {
     $db->prepare('DELETE FROM canva_publik_klaim WHERE id = ?')->execute([$claimId]);
     error_log('[PassPlay Publik Canva] ' . $e->getMessage());
     throw new DomainException('Pengiriman undangan Canva sedang mengalami kendala teknis. Silakan hubungi Tim Support untuk perbaikan kendala.', 502);
   }
   try {
     $audit('klaim_canva_publik', 'canva_publik_klaim', $claimId, ['produk_id' => (int)$prod['id'], 'email' => $email]);
   } catch (PDOException $e) {
     if ((string)$e->getCode() === '23000') {
       ResellerCanvaPublik::longgarkanKolomNullablePublik($db);
       try {
         $audit('klaim_canva_publik', 'canva_publik_klaim', $claimId, ['produk_id' => (int)$prod['id'], 'email' => $email]);
       } catch (Throwable $retryAuditErr) {
         error_log('[PassPlay Publik Audit] ' . $retryAuditErr->getMessage());
       }
     } else {
       error_log('[PassPlay Publik Audit] ' . $e->getMessage());
     }
   } catch (Throwable $e) {
     error_log('[PassPlay Publik Audit] ' . $e->getMessage());
   }
   $sisaBaru = max(0, $cfgPub['canva_publik_limit_harian'] - ($usedToday + 1));
   Respons::ok(['sisa_hari_ini' => $sisaBaru], 'Undangan Canva gratis berhasil dikirim ke email Anda. Periksa kotak masuk atau folder Spam.');
 }
 if ($path === '/api/reseller/daftar' && $method === 'POST') {
   $cfgPub = ResellerCanvaPublik::muatPengaturan($db);
   if (!$cfgPub['reseller_daftar_mandiri_aktif']) {
     Respons::fail(403, 'Pendaftaran reseller mandiri sedang ditutup. Hubungi Tim PassPlay untuk bantuan.');
   }
   $ip = Keamanan::clientIp();
   if (!ResellerCanvaPublik::verifikasiTurnstile($cfgPub['canva_publik_turnstile_secret'], (string)($body['turnstile_token'] ?? ''), $ip)) {
     Respons::fail(422, 'Verifikasi keamanan anti-bot tidak valid. Muat ulang dan coba lagi.');
   }
   $qRate = $db->prepare("SELECT COUNT(*) FROM log_aktivitas WHERE aksi = 'daftar_reseller' AND alamat_ip = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)");
   $qRate->execute([$ip]);
   if ((int)$qRate->fetchColumn() >= 5) {
     Respons::fail(429, 'Terlalu banyak permintaan pendaftaran dari IP ini. Coba lagi 1 jam kemudian.');
   }
   $nama = trim((string)($body['nama'] ?? ''));
   $email = strtolower(trim((string)($body['email'] ?? '')));
   $kontak = trim((string)($body['kontak'] ?? ''));
   $pass = (string)($body['kata_sandi'] ?? '');
   // Honeypot: field ini tidak pernah terlihat oleh pengguna normal.
   if (trim((string)($body['website_url'] ?? '')) !== '') {
     Respons::fail(422, 'Data pendaftaran tidak valid.');
   }
   if ($nama === '' || mb_strlen($nama) > 100 || preg_match('/[\x00-\x1F\x7F]/u', $nama) || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || mb_strlen($kontak) < 5 || mb_strlen($kontak) > 60 || preg_match('/[\x00-\x1F\x7F]/u', $kontak) || strlen($pass) < 12 || strlen($pass) > 128) {
     Respons::fail(422, 'Nama, email valid, nomor WA/Telegram aktif, dan kata sandi minimal 12 karakter wajib diisi.');
   }
   if (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass)) {
     Respons::fail(422, 'Kata sandi harus memuat setidaknya satu huruf dan satu angka.');
   }
   $cekEmail = $db->prepare('SELECT id FROM pengguna WHERE email = ? LIMIT 1');
   $cekEmail->execute([$email]);
   if ($cekEmail->fetchColumn()) {
     Respons::fail(409, 'Alamat email tersebut sudah terdaftar. Gunakan email lain atau hubungi Tim PassPlay.');
   }
   $db->beginTransaction();
   try {
     $ins = $db->prepare("INSERT INTO pengguna(nama, email, kontak, kata_sandi, peran, aktif, status_approval) VALUES(?, ?, ?, ?, 'reseller', 0, 'pending')");
     $ins->execute([$nama, $email, $kontak, password_hash($pass, PASSWORD_DEFAULT)]);
     $newResellerId = (int)$db->lastInsertId();
     ResellerCanvaPublik::pastikanDompet($db, $newResellerId);
     $audit('daftar_reseller', 'pengguna', $newResellerId, ['email' => $email, 'kontak' => $kontak]);
     $db->commit();
   } catch (Throwable $e) {
     if ($db->inTransaction()) $db->rollBack();
     throw $e;
   }
   kirimNotifPemilikAdmin($db, 'reseller_pending', "Pendaftaran Reseller Baru · {$nama}", "Akun reseller baru ({$email} · kontak {$kontak}) mendaftar mandiri dan menunggu persetujuan Tim PassPlay.");
   Respons::created(['status_approval' => 'pending'], 'Pendaftaran berhasil dikirim. Akun reseller Anda menunggu persetujuan/aktivasi dari Owner atau Admin.');
 }
 if ($path === '/api/lupa-kata-sandi' && $method === 'POST') {
   pastikanTabelPemulihanSandi($db);
   $email = strtolower(trim((string)($body['email'] ?? '')));
   $ip = Keamanan::clientIp();
   if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Respons::fail(422, 'Masukkan alamat email yang valid.');
   $qRate = $db->prepare('SELECT COUNT(*) FROM pemulihan_kata_sandi WHERE alamat_ip = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)');
   $qRate->execute([$ip]);
   if ((int)$qRate->fetchColumn() >= 5) Respons::fail(429, 'Terlalu banyak permintaan. Coba lagi dalam satu jam.');
   $qUser = $db->prepare('SELECT id,nama,email,aktif,status_approval FROM pengguna WHERE email = ? LIMIT 1');
   $qUser->execute([$email]); $target = $qUser->fetch();
   // Respons selalu sama agar alamat email terdaftar tidak dapat ditebak.
   $msg = 'Jika alamat email terdaftar dan aktif, tautan pengaturan ulang telah dikirim.';
   if (!$target || (int)$target['aktif'] !== 1 || ($target['status_approval'] ?? 'disetujui') !== 'disetujui') Respons::ok([], $msg);
   $qRecent = $db->prepare('SELECT COUNT(*) FROM pemulihan_kata_sandi WHERE pengguna_id = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE)');
   $qRecent->execute([(int)$target['id']]);
   if ((int)$qRecent->fetchColumn() > 0) Respons::ok([], $msg);
   $token = bin2hex(random_bytes(32));
   $tokenHash = hash('sha256', $token);
   $db->prepare('UPDATE pemulihan_kata_sandi SET digunakan_pada = UTC_TIMESTAMP() WHERE pengguna_id = ? AND digunakan_pada IS NULL')->execute([(int)$target['id']]);
   $db->prepare('INSERT INTO pemulihan_kata_sandi(pengguna_id, token_hash, kedaluwarsa_pada, alamat_ip) VALUES(?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE), ?)')->execute([(int)$target['id'], $tokenHash, $ip]);
   $emailConfig = muatKonfigurasiEmail($db);
   try {
     $resetUrl = urlPemulihanKataSandi($emailConfig, $token);
     kirimEmailPemulihanSandi($db, $emailConfig, (string)$target['email'], (string)$target['nama'], $resetUrl);
   } catch (Throwable $e) {
     // Hapus token yang gagal terkirim agar pengguna tidak terkunci jeda 5 menit setelah memperbaiki SMTP.
     $db->prepare('DELETE FROM pemulihan_kata_sandi WHERE token_hash = ?')->execute([$tokenHash]);
     error_log('[PassPlay Reset Sandi] ' . $e->getMessage());
     $smtpEmpty = trim((string)($emailConfig['host'] ?? '')) === '';
     Respons::fail(
       502,
       $smtpEmpty
         ? 'Email pemulihan belum dapat dikirim karena SMTP belum dikonfigurasi di Pusat Email / config/mail.php.'
         : 'Email pemulihan belum dapat dikirim. Periksa pengaturan SMTP atau hubungi Tim PassPlay.'
     );
   }
   $audit('minta_pemulihan_sandi', 'pengguna', (int)$target['id']);
   Respons::ok([], $msg);
 }
 if ($path === '/api/atur-ulang-kata-sandi' && $method === 'POST') {
   pastikanTabelPemulihanSandi($db);
   $token = trim((string)($body['token'] ?? '')); $pass = (string)($body['kata_sandi_baru'] ?? '');
   if (!preg_match('/^[a-f0-9]{64}$/', $token) || strlen($pass) < 12) Respons::fail(422, 'Tautan atau kata sandi baru tidak valid. Kata sandi minimal 12 karakter.');
   $q = $db->prepare('SELECT p.id, p.pengguna_id, u.peran FROM pemulihan_kata_sandi p JOIN pengguna u ON u.id = p.pengguna_id WHERE p.token_hash = ? AND p.digunakan_pada IS NULL AND p.kedaluwarsa_pada > UTC_TIMESTAMP() AND u.aktif = 1 LIMIT 1 FOR UPDATE');
   $db->beginTransaction();
   try {
     $q->execute([hash('sha256', $token)]); $reset = $q->fetch();
     if (!$reset) throw new DomainException('Tautan pengaturan ulang tidak valid atau sudah kedaluwarsa.');
     $peranTarget = (string)($reset['peran'] ?? '');
     $minLen = $peranTarget === 'reseller' ? 12 : 14;
     if (strlen($pass) < $minLen) {
       throw new DomainException("Untuk akun {$peranTarget}, kata sandi baru minimal {$minLen} karakter.");
     }
     if ($peranTarget === 'reseller' && (!preg_match('/[A-Za-z]/', $pass) || !preg_match('/\d/', $pass))) {
       throw new DomainException('Kata sandi baru reseller harus memuat setidaknya satu huruf dan satu angka.');
     }
     $db->prepare('UPDATE pengguna SET kata_sandi = ?, login_gagal = 0, terkunci_sampai = NULL, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), (int)$reset['pengguna_id']]);
     $db->prepare('UPDATE pemulihan_kata_sandi SET digunakan_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([(int)$reset['id']]);
     $audit('atur_ulang_kata_sandi', 'pengguna', (int)$reset['pengguna_id']);
     $db->commit();
   } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
   if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['pengguna']['id']) && (int)$_SESSION['pengguna']['id'] === (int)$reset['pengguna_id']) {
     $_SESSION = [];
     session_regenerate_id(true);
   }
   Respons::ok([], 'Kata sandi berhasil diperbarui. Silakan masuk dengan kata sandi baru.');
 }
 if ($path === '/api/masuk' && $method === 'POST') {
   $email = strtolower(trim((string)($body['email']??''))); $pass=(string)($body['kata_sandi']??'');
   if (!filter_var($email,FILTER_VALIDATE_EMAIL) || $pass==='') Respons::fail(422,'Email dan kata sandi wajib diisi.');
   $ipAddr = Keamanan::clientIp();
   $qIp = $db->prepare("SELECT COUNT(*) FROM percobaan_masuk WHERE alamat_ip=? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) AND berhasil=0");
   $qIp->execute([$ipAddr]); if ((int)$qIp->fetchColumn()>=25) Respons::fail(429,'Terlalu banyak percobaan login gagal dari jaringan Anda. Coba lagi 15 menit kemudian.');
   $q=$db->prepare("SELECT COUNT(*) FROM percobaan_masuk WHERE identitas=? AND alamat_ip=? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE) AND berhasil=0");
   $q->execute([$email,$ipAddr]); if ((int)$q->fetchColumn()>=8) Respons::fail(429,'Terlalu banyak percobaan masuk. Coba lagi 15 menit kemudian.');
   $q=$db->prepare('SELECT * FROM pengguna WHERE email=? LIMIT 1'); $q->execute([$email]); $row=$q->fetch();
   $passValid = $row && password_verify($pass,$row['kata_sandi']);
   $approval = (string)($row['status_approval'] ?? 'disetujui');
   $ok = $passValid && (int)$row['aktif']===1 && $approval==='disetujui';
   $q=$db->prepare('INSERT INTO percobaan_masuk(identitas,alamat_ip,berhasil) VALUES(?,?,?)'); $q->execute([$email,$ipAddr,(int)$ok]);
   if ($passValid && $approval==='pending') Respons::fail(403,'Akun reseller Anda masih menunggu aktivasi oleh Owner atau Admin.');
   if ($passValid && $approval==='ditolak') Respons::fail(403,'Pendaftaran akun reseller Anda ditolak.');
   if (!$ok) Respons::fail(401,'Email atau kata sandi tidak sesuai, atau akun tidak aktif.');
   session_regenerate_id(true); unset($_SESSION['csrf']); Autentikasi::startAuthenticatedSession($row); Keamanan::csrf();
   $db->prepare('UPDATE pengguna SET login_terakhir=UTC_TIMESTAMP(),login_gagal=0 WHERE id=?')->execute([$row['id']]);
   $audit('masuk','pengguna',(int)$row['id']); Respons::ok(['pengguna'=>Autentikasi::user(),'csrf'=>Keamanan::csrf()],'Berhasil masuk.');
 }
 if ($path === '/api/keluar' && $method === 'POST') { $u=Autentikasi::requireUser(); $audit('keluar','pengguna',(int)$u['id']); $_SESSION=[]; session_regenerate_id(true); Respons::ok([], 'Berhasil keluar.'); }
 if ($path === '/api/saya' && $method === 'GET') Respons::ok(['pengguna'=>Autentikasi::requireUser(),'csrf'=>Keamanan::csrf(),'branding'=>muatBrandingToko($db)]);
 $u=Autentikasi::requireUser();
 if ($path === '/api/saya/kata-sandi' && $method === 'POST') {
   $actorId = (int)$u['id'];
   $ipPwd = $cekBatasGagalToken('ubah_sandi_' . $actorId);
   $oldPass = (string)($body['kata_sandi_lama'] ?? '');
   $newPass = (string)($body['kata_sandi_baru'] ?? '');
   $minLen = ($u['peran'] ?? '') === 'reseller' ? 12 : 14;
   if ($oldPass === '' || strlen($newPass) < $minLen) {
     Respons::fail(422, "Kata sandi saat ini dan kata sandi baru minimal {$minLen} karakter wajib diisi.");
   }
   if (($u['peran'] ?? '') === 'reseller' && (!preg_match('/[A-Za-z]/', $newPass) || !preg_match('/\d/', $newPass))) {
     Respons::fail(422, 'Kata sandi baru harus memuat setidaknya satu huruf dan satu angka.');
   }
   $qSelf = $db->prepare('SELECT kata_sandi, aktif FROM pengguna WHERE id = ? LIMIT 1');
   $qSelf->execute([$actorId]);
   $self = $qSelf->fetch();
   if (!$self || (int)$self['aktif'] !== 1 || !password_verify($oldPass, (string)$self['kata_sandi'])) {
     $catatGagalToken('ubah_sandi_' . $actorId, $ipPwd);
     Respons::fail(403, 'Kata sandi saat ini tidak sesuai.');
   }
   $newHash = password_hash($newPass, PASSWORD_DEFAULT);
   $db->prepare('UPDATE pengguna SET kata_sandi = ?, login_gagal = 0, terkunci_sampai = NULL, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')
      ->execute([$newHash, $actorId]);
   $qFresh = $db->prepare('SELECT id,nama,email,peran,aktif,kata_sandi FROM pengguna WHERE id = ? LIMIT 1');
   $qFresh->execute([$actorId]);
   if ($freshRow = $qFresh->fetch()) {
     session_regenerate_id(true);
     unset($_SESSION['csrf']);
     Autentikasi::startAuthenticatedSession($freshRow);
   }
   $audit('ubah_kata_sandi_sendiri', 'pengguna', $actorId);
   Respons::ok(['csrf' => Keamanan::csrf()], 'Kata sandi akun Anda berhasil diperbarui.');
 }
 if (($u['peran'] ?? '') === 'reseller') {
   $bolehReseller = ($path === '/api/reseller' || (str_starts_with($path, '/api/reseller/') && !str_starts_with($path, '/api/reseller/admin')));
   if (!$bolehReseller) {
     Respons::fail(403, 'Akses ditolak: akun reseller hanya dapat mengakses portal reseller.');
   }
 }
 if ($path === '/api/ringkasan' && $method==='GET') {
   $todayLocal=new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta'));
   $fromUtc=$todayLocal->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
   $toUtc=$todayLocal->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
   $q=$db->prepare("SELECT COALESCE(SUM(total),0) FROM transaksi WHERE status NOT IN ('dibatalkan','refund') AND dibuat_pada>=? AND dibuat_pada<?");$q->execute([$fromUtc,$toUtc]);$sales=(float)$q->fetchColumn();
   $qNf=$db->prepare("SELECT COALESCE(SUM(harga_jual),0) FROM netflix_penjualan WHERE status_bayar <> 'refund' AND dibuat_pada>=? AND dibuat_pada<?");$qNf->execute([$fromUtc,$toUtc]);$sales += (float)$qNf->fetchColumn();
   $orders=(int)$db->query("SELECT COUNT(*) FROM pemenuhan WHERE status IN ('draft','diproses_bot','menunggu_pembayaran','menunggu_hasil')")->fetchColumn();
   $stock=(int)$db->query("SELECT COUNT(*) FROM inventaris WHERE status='tersedia' AND status_izin='terverifikasi'")->fetchColumn();
   $stock += (int)$db->query("SELECT COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) FROM netflix_cookie_ekstrak")->fetchColumn();
   $q=$db->prepare("SELECT COUNT(*) FROM pemenuhan WHERE status IN ('draft','diproses_bot','menunggu_pembayaran','menunggu_hasil')");$q->execute();$expiry=(int)$q->fetchColumn();
   $recent=$db->query("SELECT x.id,x.nomor,p.nama pelanggan,x.status,x.dibuat_pada FROM pemenuhan x JOIN produk p ON p.id=x.produk_id ORDER BY x.id DESC LIMIT 8")->fetchAll();
   Respons::ok(['penjualan_hari_ini'=>$sales,'pesanan_aktif'=>$orders,'stok_tersedia'=>$stock,'segera_berakhir'=>$expiry,'transaksi_terbaru'=>$recent]);
 }
 if ($path === '/api/produk' && $method==='GET') {
   $rows=$db->query('SELECT p.*,k.nama kategori, COALESCE(sb.cnt, 0) AS supplier_bot_count FROM produk p LEFT JOIN kategori_produk k ON k.id=p.kategori_id LEFT JOIN (SELECT produk_id, COUNT(*) AS cnt FROM produk_supplier_bot WHERE aktif=1 GROUP BY produk_id) sb ON sb.produk_id=p.id ORDER BY p.id DESC')->fetchAll();
   $isOperator = (($u['peran'] ?? '') === 'karyawan');
   foreach($rows as &$r){
     $r['opsi_durasi']=$decode($r['opsi_durasi']);
     $r['kolom_kustom']=$decode($r['kolom_kustom']);
     $r['alur_status']=$decode($r['alur_status']);
     $r['internal_canva']=((int)($r['internal_canva'] ?? 0)) === 1;
     $r['invite_url_tersedia']=trim((string)($r['invite_url'] ?? '')) !== '';
     $r['supplier_bot_count']=(int)($r['supplier_bot_count'] ?? 0);
     if ($isOperator) {
       unset($r['invite_url'], $r['harga_modal_default'], $r['sumber_perolehan'], $r['bukti_izin']);
     }
   }
   unset($r);
   Respons::ok($rows);
 }
 if ($path === '/api/produk' && $method==='POST') {
   Autentikasi::requireRole(['pemilik','admin']);
   $isCanvaInternal = filter_var($body['internal_canva'] ?? false, FILTER_VALIDATE_BOOLEAN);
   $name=trim((string)($body['nama']??'')); $code=strtoupper(trim((string)($body['kode']??'')));
   if ($isCanvaInternal && $code === '') $code = 'CANVA-INT';
   if($name===''||mb_strlen($name)>150||!preg_match('/^[A-Z0-9_-]{2,60}$/',$code)) Respons::fail(422,'Nama produk atau kode produk tidak valid. Kode hanya boleh berisi huruf, angka, garis bawah, dan tanda hubung.');
   $permit=$body['izin_pengalihan']??'belum_dipastikan';
   if(!in_array($permit,['terverifikasi','belum_dipastikan','tidak_diizinkan'],true)) Respons::fail(422,'Status izin tidak valid.');
   if($permit==='terverifikasi' && $u['peran']!=='pemilik') Respons::fail(403,'Hanya pemilik yang dapat memverifikasi izin pengalihan produk.');
   if($permit==='terverifikasi' && (trim((string)($body['bukti_izin']??''))==='' || trim((string)($body['sumber_perolehan']??''))==='')) Respons::fail(422,'Sumber perolehan dan referensi bukti verifikasi wajib dicatat sebelum produk dinyatakan layak dijual.');
   $jenis=$body['jenis']??'layanan'; if(!in_array($jenis,['stok_unit','lisensi','undangan','layanan'],true)) Respons::fail(422,'Jenis produk tidak valid.');
   $hargaModal=max(0,(float)($body['harga_modal_default']??0)); $hargaJual=max(0,(float)($body['harga_jual_default']??0));
   $needsDuration=(int)($body['memerlukan_durasi']??1); if(!in_array($needsDuration,[0,1],true)) Respons::fail(422,'Pengaturan kebutuhan durasi tidak valid.');
   $fields=validasiKolomProduk($body['kolom_kustom']??[]);
   $durations=validasiDaftarTeks($body['opsi_durasi']??[],30);
   $inviteUrl = trim((string)($body['invite_url'] ?? ''));
   if ($isCanvaInternal) {
     $inviteUrl = validasiUrlCanva($inviteUrl);
     $jenis = 'undangan';
     $needsDuration = 0;
     $durations = ['tanpa batas'];
   }
   denganIdempotenUmum($db, 'POST /api/produk', (int)$u['id'], $body, function () use ($db, $body, $name, $code, $jenis, $hargaModal, $hargaJual, $needsDuration, $json, $durations, $fields, $permit, $u, $isCanvaInternal, $inviteUrl, $audit) {
     $q=$db->prepare('INSERT INTO produk(kategori_id,nama,kode,deskripsi,jenis,harga_modal_default,harga_jual_default,bukti_izin,memerlukan_durasi,opsi_durasi,kolom_kustom,alur_status,izin_pengalihan,sumber_perolehan,dibuat_oleh,internal_canva,invite_url) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
     $q->execute([$body['kategori_id']??null,$name,$code,$body['deskripsi']??null,$jenis,$hargaModal,$hargaJual,$body['bukti_izin']??null,$needsDuration,$json($durations),$json($fields),$json($body['alur_status']??['menunggu','diproses','selesai']),$permit,$body['sumber_perolehan']??null,$u['id'],(int)$isCanvaInternal,$isCanvaInternal?$inviteUrl:null]);
     $id=(int)$db->lastInsertId(); $audit('buat','produk',$id,['nama'=>$name,'internal_canva'=>$isCanvaInternal]);
     return ['status'=>201,'data'=>['id'=>$id]];
   });
 }
 if (preg_match('#^/api/produk/(\d+)$#',$path,$m)) {
   $id=(int)$m[1];
   if($method==='PUT') {
     Autentikasi::requireRole(['pemilik','admin']);
     $q=$db->prepare('SELECT * FROM produk WHERE id=?'); $q->execute([$id]); $old=$q->fetch(); if(!$old) Respons::fail(404,'Produk tidak ditemukan.');
     $permit=$body['izin_pengalihan']??$old['izin_pengalihan'];
     if(!in_array($permit,['terverifikasi','belum_dipastikan','tidak_diizinkan'],true)) Respons::fail(422,'Status izin tidak valid.');
     if($permit!==$old['izin_pengalihan'] && $u['peran']!=='pemilik') Respons::fail(403,'Perubahan status verifikasi izin hanya dapat dilakukan pemilik.');
     if($permit==='terverifikasi' && (trim((string)($body['bukti_izin']??$old['bukti_izin']??''))==='' || trim((string)($body['sumber_perolehan']??$old['sumber_perolehan']??''))==='')) Respons::fail(422,'Sumber perolehan dan referensi bukti verifikasi wajib dicatat.');
     $isCanvaInternal = array_key_exists('internal_canva', $body)
       ? filter_var($body['internal_canva'], FILTER_VALIDATE_BOOLEAN)
       : (((int)($old['internal_canva'] ?? 0)) === 1);
     $jenis=$body['jenis']??$old['jenis']; if(!in_array($jenis,['stok_unit','lisensi','undangan','layanan'],true)) Respons::fail(422,'Jenis produk tidak valid.');
     $status=$body['status']??$old['status']; if(!in_array($status,['aktif','arsip'],true)) Respons::fail(422,'Status produk tidak valid.');if($status!==$old['status']&&$u['peran']!=='pemilik')Respons::fail(403,'Hanya pemilik yang dapat mengarsipkan atau mengaktifkan kembali produk.');
     $name=trim((string)($body['nama']??$old['nama'])); if($name==='') Respons::fail(422,'Nama produk wajib diisi.');
     $fields=validasiKolomProduk($body['kolom_kustom']??$decode($old['kolom_kustom']));
     $durations=validasiDaftarTeks($body['opsi_durasi']??$decode($old['opsi_durasi']),30);
     $needsDuration=in_array((int)($body['memerlukan_durasi']??$old['memerlukan_durasi']),[0,1],true)?(int)($body['memerlukan_durasi']??$old['memerlukan_durasi']):(int)$old['memerlukan_durasi'];
     $code=strtoupper(trim((string)($body['kode']??$old['kode'])));if(!preg_match('/^[A-Z0-9_-]{2,60}$/',$code))Respons::fail(422,'Kode produk tidak valid.');
     $newInviteUrl=array_key_exists('invite_url', $body) ? trim((string)$body['invite_url']) : trim((string)($old['invite_url']??''));
     if ($isCanvaInternal) {
       $newInviteUrl = validasiUrlCanva($newInviteUrl);
       $jenis = 'undangan';
       $needsDuration = 0;
       if (empty($durations)) $durations = ['tanpa batas'];
     } else {
       $newInviteUrl = '';
     }
     $q=$db->prepare('UPDATE produk SET kategori_id=?,nama=?,kode=?,deskripsi=?,jenis=?,status=?,harga_modal_default=?,harga_jual_default=?,bukti_izin=?,memerlukan_durasi=?,opsi_durasi=?,kolom_kustom=?,alur_status=?,izin_pengalihan=?,sumber_perolehan=?,internal_canva=?,invite_url=?,diubah_pada=UTC_TIMESTAMP() WHERE id=?');
     $q->execute([$body['kategori_id']??$old['kategori_id'],$name,$code,$body['deskripsi']??$old['deskripsi'],$jenis,$status,max(0,(float)($body['harga_modal_default']??$old['harga_modal_default'])),max(0,(float)($body['harga_jual_default']??$old['harga_jual_default'])),$body['bukti_izin']??$old['bukti_izin'],$needsDuration,$json($durations),$json($fields),$json($body['alur_status']??$decode($old['alur_status'])),$permit,$body['sumber_perolehan']??$old['sumber_perolehan'],(int)$isCanvaInternal,$newInviteUrl!==''?$newInviteUrl:null,$id]);
     $audit('ubah','produk',$id,['nama'=>$name,'izin_pengalihan'=>$permit,'internal_canva'=>$isCanvaInternal,'invite_url_diubah'=>($newInviteUrl!==trim((string)($old['invite_url']??'')))]); Respons::ok();
   }
   if($method==='DELETE') { 
      Autentikasi::requireRole(['pemilik']); 
      $check = $db->prepare('SELECT id, nama, status FROM produk WHERE id = ?');
      $check->execute([$id]);
      $prod = $check->fetch(PDO::FETCH_ASSOC);
      if (!$prod) Respons::fail(404, 'Produk tidak ditemukan.');

      $trxCheck = $db->prepare('SELECT COUNT(*) FROM detail_transaksi WHERE produk_id = ?');
      $trxCheck->execute([$id]);
      $hasTrx = (int)$trxCheck->fetchColumn();

      $invCheck = $db->prepare('SELECT COUNT(*) FROM inventaris WHERE produk_id = ?');
      $invCheck->execute([$id]);
      $hasInv = (int)$invCheck->fetchColumn();

      $force = isset($_GET['force']) && ($_GET['force'] === '1' || $_GET['force'] === 'true');

      if (($hasTrx > 0 || $hasInv > 0) && !$force) {
        $db->prepare("UPDATE produk SET status='arsip',diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$id]); 
        $audit('arsipkan','produk',$id,['nama'=>$prod['nama']]); 
        Respons::ok([
          'dihapus_permanen' => false,
          'diarsipkan' => true
        ], "Produk \"{$prod['nama']}\" memiliki riwayat transaksi/stok sehingga otomatis dialihkan ke status arsip."); 
      } else {
        // Hapus berjenjang sesuai integritas foreign key (langganan -> detail_inventaris -> detail_transaksi -> transaksi -> mutasi -> inventaris -> supplier_bot -> produk)
        $dtRows = $db->query("SELECT id, transaksi_id FROM detail_transaksi WHERE produk_id = {$id}")->fetchAll(PDO::FETCH_ASSOC);
        $dtIds = array_map('intval', array_column($dtRows, 'id'));
        $trxIds = array_unique(array_map('intval', array_column($dtRows, 'transaksi_id')));
        $invIds = array_map('intval', $db->query("SELECT id FROM inventaris WHERE produk_id = {$id}")->fetchAll(PDO::FETCH_COLUMN));

        if (!empty($dtIds)) {
          $inDt = implode(',', $dtIds);
          $db->query("DELETE FROM langganan WHERE detail_transaksi_id IN ({$inDt})");
          $db->query("DELETE FROM detail_inventaris WHERE detail_transaksi_id IN ({$inDt})");
        }
        if (!empty($invIds)) {
          $inInv = implode(',', $invIds);
          $db->query("DELETE FROM detail_inventaris WHERE inventaris_id IN ({$inInv})");
          $db->query("DELETE FROM mutasi_stok WHERE inventaris_id IN ({$inInv})");
        }

        $db->prepare('DELETE FROM detail_transaksi WHERE produk_id=?')->execute([$id]);

        foreach ($trxIds as $tId) {
          $rem = (int)$db->query("SELECT COUNT(*) FROM detail_transaksi WHERE transaksi_id = {$tId}")->fetchColumn();
          if ($rem === 0) {
            $db->prepare('DELETE FROM transaksi WHERE id = ?')->execute([$tId]);
          }
        }

        $db->prepare('DELETE FROM mutasi_stok WHERE produk_id=?')->execute([$id]);
        $db->prepare('DELETE FROM inventaris WHERE produk_id=?')->execute([$id]);
        $db->prepare('DELETE FROM pemenuhan WHERE produk_id=?')->execute([$id]);
        $db->prepare('DELETE FROM produk_supplier_bot WHERE produk_id=?')->execute([$id]);
        $db->prepare('DELETE FROM produk WHERE id=?')->execute([$id]);
        $audit('hapus','produk',$id,['nama'=>$prod['nama'], 'force'=>$force]); 
        Respons::ok([
          'dihapus_permanen' => true,
          'diarsipkan' => false
        ], "Produk \"{$prod['nama']}\" berhasil dihapus secara permanen dari sistem."); 
      }
    }
 }

 if ($path === '/api/produk/bersihkan-dummy' && $method === 'POST') {
   Autentikasi::requireRole(['pemilik']);
   $stmt = $db->query("SELECT id, nama, kode FROM produk WHERE kode LIKE 'NETFLIX-TEST-%' OR nama LIKE '%Test%'");
   $dummies = $stmt->fetchAll(PDO::FETCH_ASSOC);
   $deletedCount = 0;

   foreach ($dummies as $dp) {
     $pId = (int)$dp['id'];
     $dtRows = $db->query("SELECT id, transaksi_id FROM detail_transaksi WHERE produk_id = {$pId}")->fetchAll(PDO::FETCH_ASSOC);
     $dtIds = array_map('intval', array_column($dtRows, 'id'));
     $trxIds = array_unique(array_map('intval', array_column($dtRows, 'transaksi_id')));
     $invIds = array_map('intval', $db->query("SELECT id FROM inventaris WHERE produk_id = {$pId}")->fetchAll(PDO::FETCH_COLUMN));

     if (!empty($dtIds)) {
       $inDt = implode(',', $dtIds);
       $db->query("DELETE FROM langganan WHERE detail_transaksi_id IN ({$inDt})");
       $db->query("DELETE FROM detail_inventaris WHERE detail_transaksi_id IN ({$inDt})");
     }
     if (!empty($invIds)) {
       $inInv = implode(',', $invIds);
       $db->query("DELETE FROM detail_inventaris WHERE inventaris_id IN ({$inInv})");
       $db->query("DELETE FROM mutasi_stok WHERE inventaris_id IN ({$inInv})");
     }

     $db->prepare('DELETE FROM detail_transaksi WHERE produk_id=?')->execute([$pId]);

     foreach ($trxIds as $tId) {
       $rem = (int)$db->query("SELECT COUNT(*) FROM detail_transaksi WHERE transaksi_id = {$tId}")->fetchColumn();
       if ($rem === 0) {
         $db->prepare('DELETE FROM transaksi WHERE id = ?')->execute([$tId]);
       }
     }

     $db->prepare('DELETE FROM mutasi_stok WHERE produk_id=?')->execute([$pId]);
     $db->prepare('DELETE FROM inventaris WHERE produk_id=?')->execute([$pId]);
     $db->prepare('DELETE FROM pemenuhan WHERE produk_id=?')->execute([$pId]);
     $db->prepare('DELETE FROM produk_supplier_bot WHERE produk_id=?')->execute([$pId]);
     $db->prepare('DELETE FROM produk WHERE id=?')->execute([$pId]);
     $deletedCount++;
   }

   $audit('bersihkan_dummy', 'produk', 0, ['jumlah' => $deletedCount]);
   Respons::ok(['terhapus' => $deletedCount], "Berhasil membersihkan {$deletedCount} data produk dummy pengujian beserta transaksinya.");
 }

 if (preg_match('#^/api/produk/(\\d+)/arsip$#',$path,$m) && $method==='POST') {
   Autentikasi::requireRole(['pemilik']);
   $id = (int)$m[1];
   $db->prepare("UPDATE produk SET status='arsip',diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
   $audit('arsipkan','produk',$id);
   Respons::ok([], 'Produk berhasil diarsipkan.');
 }

 if (preg_match('#^/api/produk/(\\d+)/pulihkan$#',$path,$m) && $method==='POST') {
   Autentikasi::requireRole(['pemilik']);
   $id = (int)$m[1];
   $db->prepare("UPDATE produk SET status='aktif',diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
   $audit('pulihkan','produk',$id);
   Respons::ok([], 'Produk berhasil dipulihkan ke status aktif.');
 }
 if ($path==='/api/pelanggan' && $method==='GET') Respons::ok($db->query('SELECT * FROM pelanggan ORDER BY id DESC LIMIT 500')->fetchAll());
 if ($path==='/api/pelanggan' && $method==='POST') { $name=trim((string)($body['nama']??'')); if($name==='') Respons::fail(422,'Nama pelanggan wajib diisi.');if(!empty($body['email'])&&!filter_var($body['email'],FILTER_VALIDATE_EMAIL))Respons::fail(422,'Format email pelanggan tidak valid.'); denganIdempotenUmum($db,'POST /api/pelanggan',(int)$u['id'],$body,function()use($db,$body,$name,$audit){$q=$db->prepare('INSERT INTO pelanggan(nama,email,nomor_hp,catatan) VALUES(?,?,?,?)');$q->execute([$name,$body['email']??null,$body['nomor_hp']??null,$body['catatan']??null]);$id=(int)$db->lastInsertId();$audit('buat','pelanggan',$id);return['status'=>201,'data'=>['id'=>$id]];}); }
 if(preg_match('#^/api/pelanggan/(\d+)$#',$path,$m)&&$method==='PUT'){ $id=(int)$m[1];$name=trim((string)($body['nama']??''));$email=strtolower(trim((string)($body['email']??'')));if($name===''||($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)))Respons::fail(422,'Nama atau email pelanggan tidak valid.');$q=$db->prepare('UPDATE pelanggan SET nama=?,email=?,nomor_hp=?,catatan=?,diubah_pada=UTC_TIMESTAMP() WHERE id=?');$q->execute([$name,$email!==''?$email:null,$body['nomor_hp']??null,$body['catatan']??null,$id]);if($q->rowCount()===0){$check=$db->prepare('SELECT id FROM pelanggan WHERE id=?');$check->execute([$id]);if(!$check->fetch())Respons::fail(404,'Pelanggan tidak ditemukan.');}$audit('ubah','pelanggan',$id);Respons::ok(); }
 if ($path==='/api/inventaris' && $method==='GET') {
   $rows=$db->query("
     SELECT 
       i.*,
       p.nama as produk,
       p.kode as kode_produk,
       p.harga_jual_default as harga_jual,
       p.opsi_durasi,
       p.kolom_kustom as produk_kolom_kustom,
       p.jenis as produk_jenis,
       pel.nama as nama_pelanggan,
       pel.nomor_hp as nomor_hp_pelanggan,
       l.mulai_pada,
       l.berakhir_pada,
       l.durasi_jenis,
       l.durasi_nilai,
       l.status as status_langganan
     FROM inventaris i
     JOIN produk p ON p.id = i.produk_id
     LEFT JOIN (
       SELECT di.inventaris_id, MAX(di.detail_transaksi_id) as detail_transaksi_id
       FROM detail_inventaris di
       GROUP BY di.inventaris_id
     ) latest_di ON latest_di.inventaris_id = i.id
     LEFT JOIN detail_transaksi dt ON dt.id = latest_di.detail_transaksi_id
     LEFT JOIN transaksi t ON t.id = dt.transaksi_id
     LEFT JOIN pelanggan pel ON pel.id = t.pelanggan_id
     LEFT JOIN langganan l ON l.detail_transaksi_id = dt.id
     ORDER BY i.id DESC LIMIT 500
   ")->fetchAll();
   $isOperator = (($u['peran'] ?? '') === 'karyawan');
   foreach($rows as &$r){
     $r['data_kustom']=$decode($r['data_kustom']);
     $r['opsi_durasi']=$decode($r['opsi_durasi']);
     $r['produk_kolom_kustom']=$decode($r['produk_kolom_kustom']);
     if ($isOperator) {
       unset($r['biaya_modal'], $r['bukti_perolehan'], $r['sumber_perolehan']);
     }
   }
   unset($r);
   Respons::ok($rows);
 }
 if ($path==='/api/inventaris' && $method==='POST') {
   Autentikasi::requireRole(['pemilik','admin']); $pid=(int)($body['produk_id']??0); $qty=(int)($body['jumlah']??0); if($qty<1||$qty>500)Respons::fail(422,'Jumlah inventaris harus antara 1 dan 500 unit.'); $permit=$body['status_izin']??'belum_dipastikan';
   $q=$db->prepare('SELECT izin_pengalihan,jenis FROM produk WHERE id=? AND status="aktif"');$q->execute([$pid]);$prod=$q->fetch();if(!$prod)Respons::fail(404,'Produk tidak ditemukan.');
   if($prod['izin_pengalihan']!=='terverifikasi')Respons::fail(422,'Izin pengalihan produk belum diverifikasi pada katalog.');if($prod['jenis']==='layanan')Respons::fail(422,'Produk layanan tidak memerlukan pencatatan unit inventaris.');
   if($permit!=='terverifikasi') Respons::fail(422,'Unit inventaris hanya dapat ditambahkan sebagai stok jual setelah izin pengalihan terverifikasi.');
   if(trim((string)($body['bukti_perolehan']??''))===''||mb_strlen((string)$body['bukti_perolehan'])>500) Respons::fail(422,'Referensi bukti perolehan wajib dicatat maksimal 500 karakter.');if((float)($body['biaya_modal']??0)<0)Respons::fail(422,'Biaya modal tidak boleh negatif.');
   $dataKustom = is_array($body['data_kustom']??null) ? $body['data_kustom'] : [];
   denganIdempotenUmum($db, 'POST /api/inventaris', (int)$u['id'], $body, function () use ($db, $pid, $qty, $body, $dataKustom, $json, $u, $audit) {
     $db->beginTransaction(); try {
       $q=$db->prepare("INSERT INTO inventaris(produk_id,kode_unit,sumber_perolehan,bukti_perolehan,biaya_modal,status_izin,status,data_kustom,dibuat_oleh) VALUES(?,?,?,?,?,'terverifikasi','tersedia',?,?)");
       for($i=0;$i<$qty;$i++){
         $kodeUnit = ($qty===1 && !empty($body['kode_unit'])) ? trim((string)$body['kode_unit']) : (substr(preg_replace('/[^A-Z0-9_-]/','',strtoupper((string)($body['kode_awal']??'UNIT'))),0,30).'-'.bin2hex(random_bytes(4)));
         $q->execute([$pid,$kodeUnit,$body['sumber_perolehan']??null,$body['bukti_perolehan']??null,(float)($body['biaya_modal']??0),$json($dataKustom),$u['id']]);
       }
       $db->prepare("INSERT INTO mutasi_stok(produk_id,jenis,jumlah,alasan,pengguna_id) VALUES(?,'masuk',?,'Penerimaan inventaris',?)")->execute([$pid,$qty,$u['id']]);
       $audit('stok_masuk','inventaris',null,['produk_id'=>$pid,'jumlah'=>$qty]);
       $db->commit();
     }catch(Throwable $e){$db->rollBack();throw $e;}
     return ['status'=>201,'data'=>['jumlah'=>$qty]];
   });
 }
 if(preg_match('#^/api/inventaris/(\d+)$#',$path,$m)&&$method==='PUT'){
   Autentikasi::requireRole(['pemilik','admin']);
   $id=(int)$m[1];
   $dataKustom = is_array($body['data_kustom']??null) ? $body['data_kustom'] : [];
   $q=$db->prepare("UPDATE inventaris SET data_kustom=?, biaya_modal=COALESCE(?, biaya_modal), sumber_perolehan=COALESCE(?, sumber_perolehan), bukti_perolehan=COALESCE(?, bukti_perolehan) WHERE id=?");
   $q->execute([$json($dataKustom), isset($body['biaya_modal'])?(float)$body['biaya_modal']:null, $body['sumber_perolehan']??null, $body['bukti_perolehan']??null, $id]);
   $audit('ubah','inventaris',$id);
   Respons::ok();
 }
 if ($path==='/api/transaksi' && $method==='GET') { $rows=$db->query('SELECT t.*,p.nama pelanggan FROM transaksi t LEFT JOIN pelanggan p ON p.id=t.pelanggan_id ORDER BY t.id DESC LIMIT 500')->fetchAll(); Respons::ok($rows); }
 if ($path==='/api/transaksi' && $method==='POST') {
   $items=$body['items']??[]; if(!is_array($items)||count($items)<1||count($items)>30)Respons::fail(422,'Transaksi harus memiliki 1 sampai 30 baris produk.');
   $paymentStatus=$body['status_bayar']??'belum_bayar'; if(!in_array($paymentStatus,['belum_bayar','dibayar'],true)) Respons::fail(422,'Status pembayaran tidak valid.');if($paymentStatus==='dibayar'&&!in_array($u['peran'],['pemilik','admin'],true))Respons::fail(403,'Hanya pengelola yang dapat mengonfirmasi pembayaran.');
   $idempotency=trim((string)($body['kunci_permintaan']??'')); if($idempotency!=='' && !preg_match('/^[A-Za-z0-9._:-]{20,80}$/',$idempotency)) Respons::fail(422,'Kunci permintaan transaksi tidak valid.');
   $requestHash=hash('sha256',json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
   if($idempotency!==''){$q=$db->prepare('SELECT id,nomor,total,hash_permintaan FROM transaksi WHERE kunci_permintaan=? LIMIT 1');$q->execute([$idempotency]);$existing=$q->fetch();if($existing){if(!hash_equals((string)$existing['hash_permintaan'],$requestHash))Respons::fail(409,'Kunci transaksi sudah digunakan untuk isi permintaan yang berbeda. Muat ulang formulir sebelum mencoba kembali.');Respons::ok(['id'=>$existing['id'],'nomor'=>$existing['nomor'],'total'=>$existing['total']],'Transaksi ini sudah pernah diterima.');}}
   $isManager = in_array($u['peran'] ?? '', ['pemilik', 'admin'], true);
   $discount=max(0,(float)($body['diskon']??0));
   if ($discount > 0 && !$isManager) Respons::fail(403, 'Hanya Owner atau Admin yang dapat memberikan diskon transaksi.');
   $db->beginTransaction(); try {
    $subtotal=0;$prepared=[];
    foreach($items as $it){$pid=(int)($it['produk_id']??0);$qty=(int)($it['jumlah']??0);if($qty<1||$qty>100)throw new DomainException('Jumlah setiap baris transaksi harus antara 1 dan 100 unit.');$q=$db->prepare("SELECT id,nama,jenis,izin_pengalihan,harga_modal_default,harga_jual_default,memerlukan_durasi,kolom_kustom,opsi_durasi FROM produk WHERE id=? AND status='aktif'");$q->execute([$pid]);$p=$q->fetch();if(!$p||$p['izin_pengalihan']!=='terverifikasi')throw new DomainException('Produk tidak ditemukan atau izin pengalihannya belum terverifikasi.');
      $hasCustomPrice = array_key_exists('harga_jual', $it) && $it['harga_jual'] !== null && $it['harga_jual'] !== '';
      if (!$isManager && $hasCustomPrice && abs((float)$it['harga_jual'] - (float)$p['harga_jual_default']) > 0.001) {
        $db->rollBack();
        Respons::fail(403, 'Hanya Owner atau Admin yang dapat mengubah harga jual dari katalog.');
      }
      $price = ($isManager && $hasCustomPrice) ? max(0, (float)$it['harga_jual']) : max(0, (float)$p['harga_jual_default']);
      $durationType=$it['durasi_jenis']??null; $durationValue=(int)($it['durasi_nilai']??0);$customEnd=(string)($it['tanggal_akhir_kustom']??'');
      if((int)$p['memerlukan_durasi']===1 && (!$durationType || !in_array($durationType,['hari','bulan','tahun','custom','tanpa_batas'],true) || ($durationType!=='tanpa_batas'&&$durationType!=='custom'&&($durationValue<1||$durationValue>3650)))) throw new DomainException('Durasi aktivasi wajib diisi dan harus valid untuk produk '.$p['nama'].'.');
      if($durationType==='custom' && $customEnd==='') throw new DomainException('Tanggal akhir khusus wajib diisi.');
      $durationOptions=$decode($p['opsi_durasi']);if($durationType&&$durationOptions){$label=match($durationType){'hari'=>$durationValue.' hari','bulan'=>$durationValue.' bulan','tahun'=>$durationValue.' tahun','custom'=>'custom','tanpa_batas'=>'tanpa batas'};$normalizedOptions=array_map(static fn($x)=>mb_strtolower(trim((string)$x)),$durationOptions);if(!in_array(mb_strtolower($label),$normalizedOptions,true)&&!($durationType==='tanpa_batas'&&in_array('tanpa_batas',$normalizedOptions,true)))throw new DomainException('Durasi tersebut tidak tersedia pada konfigurasi produk '.$p['nama'].'.');}
      $custom=$it['data_kustom']??[]; if(!is_array($custom)) throw new DomainException('Data tambahan produk tidak valid.');
      $fieldDefs=$decode($p['kolom_kustom']); $allowedKeys=[];
      foreach($fieldDefs as $field){$key=(string)($field['kunci']??'');if($key==='')continue;$allowedKeys[]=$key;$value=$custom[$key]??'';if(!is_scalar($value))throw new DomainException('Isi kolom '.$field['label'].' harus berupa nilai sederhana.');if(!empty($field['wajib']) && trim((string)$value)==='')throw new DomainException('Kolom '.$field['label'].' wajib diisi.');if($value==='')continue;$type=$field['jenis']??'teks';if($type==='angka'&&!is_numeric($value))throw new DomainException('Kolom '.$field['label'].' harus berupa angka.');if($type==='tanggal'&&(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)))throw new DomainException('Format tanggal pada kolom '.$field['label'].' tidak valid.');if($type==='tautan'&&(!filter_var($value,FILTER_VALIDATE_URL)||parse_url($value,PHP_URL_SCHEME)!=='https'))throw new DomainException('Kolom '.$field['label'].' harus berupa tautan HTTPS.');if(is_string($value)&&mb_strlen($value)>1000)throw new DomainException('Isi kolom '.$field['label'].' terlalu panjang.');}
      if(array_diff(array_keys($custom),$allowedKeys))throw new DomainException('Data tambahan berisi kolom yang tidak dikenal.');
      $units=[];$costTotal=0;
      if(in_array($p['jenis'],['stok_unit','lisensi','undangan'],true)){
        $q=$db->prepare("SELECT id,biaya_modal FROM inventaris WHERE produk_id=? AND status='tersedia' AND status_izin='terverifikasi' ORDER BY id LIMIT ? FOR UPDATE");$q->bindValue(1,$pid,PDO::PARAM_INT);$q->bindValue(2,$qty,PDO::PARAM_INT);$q->execute();$stocks=$q->fetchAll();
        if(count($stocks)<$qty) throw new DomainException('Stok produk tidak mencukupi.');
        foreach($stocks as $stock){$units[]=(int)$stock['id'];$costTotal+=(float)$stock['biaya_modal'];$db->prepare("UPDATE inventaris SET status='terjual' WHERE id=?")->execute([$stock['id']]);$db->prepare("INSERT INTO mutasi_stok(produk_id,inventaris_id,jenis,jumlah,alasan,pengguna_id) VALUES(?,?,'keluar',1,'Penjualan',?)")->execute([$pid,$stock['id'],$u['id']]);}
      }
      $line=$price*$qty;$subtotal+=$line;$modalPerUnit=in_array($p['jenis'],['stok_unit','lisensi','undangan'],true)?($qty>0?$costTotal/$qty:0):(float)$p['harga_modal_default'];$prepared[]=[$pid,$units,$p['nama'],$qty,$modalPerUnit,$price,$line,$custom,$durationType,$durationValue,$customEnd];
    }
    if($discount>$subtotal)throw new DomainException('Diskon tidak boleh melebihi subtotal.');$total=$subtotal-$discount;$number='PP-'.gmdate('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
    $q=$db->prepare('INSERT INTO transaksi(nomor,kunci_permintaan,hash_permintaan,pelanggan_id,status,status_bayar,subtotal,diskon,total,metode_bayar,catatan,dibuat_oleh) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');$q->execute([$number,$idempotency!==''?$idempotency:null,$idempotency!==''?$requestHash:null,$body['pelanggan_id']??null,'diproses',$paymentStatus,$subtotal,$discount,$total,$body['metode_bayar']??null,$body['catatan']??null,$u['id']]);$tid=(int)$db->lastInsertId();
    $q=$db->prepare('INSERT INTO detail_transaksi(transaksi_id,produk_id,inventaris_id,nama_produk,jumlah,harga_modal,harga_jual,total,data_kustom) VALUES(?,?,?,?,?,?,?,?,?)');
    foreach($prepared as $it){$firstUnit=$it[1][0]??null;$q->execute([$tid,$it[0],$firstUnit,$it[2],$it[3],$it[4],$it[5],$it[6],$json($it[7])]);$detailId=(int)$db->lastInsertId(); foreach($it[1] as $unitId){$db->prepare('INSERT INTO detail_inventaris(detail_transaksi_id,inventaris_id) VALUES(?,?)')->execute([$detailId,$unitId]);}
      if($it[8]){$startRaw=(string)($body['tanggal_aktivasi']??(new DateTimeImmutable('today',new DateTimeZone('Asia/Jakarta')))->format('Y-m-d'));$start=DateTimeImmutable::createFromFormat('!Y-m-d',$startRaw,new DateTimeZone('UTC'));if(!$start||$start->format('Y-m-d')!==$startRaw)throw new DomainException('Tanggal aktivasi tidak valid.');$n=(int)$it[9];if(!in_array($it[8],['hari','bulan','tahun','custom','tanpa_batas'],true)||($it[8]!=='tanpa_batas'&&$it[8]!=='custom'&&($n<1||$n>3650)))throw new DomainException('Durasi langganan tidak valid.');if($it[8]==='custom'){$endDate=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$it[10],new DateTimeZone('UTC'));if(!$endDate||$endDate->format('Y-m-d')!==$it[10]||$endDate<=$start)throw new DomainException('Tanggal akhir khusus harus valid dan setelah tanggal aktivasi.');$end=$endDate->format('Y-m-d');}else{$end=$it[8]==='tanpa_batas'?null:TanggalAman::tambah($startRaw,$it[8],$n);}$db->prepare('INSERT INTO langganan(detail_transaksi_id,pelanggan_id,mulai_pada,durasi_jenis,durasi_nilai,berakhir_pada,status,data_kustom) VALUES(?,?,?,?,?,?,?,?)')->execute([$detailId,$body['pelanggan_id']??null,$start->format('Y-m-d'),$it[8],in_array($it[8],['tanpa_batas','custom'],true)?null:$n,$end,'aktif',$json($it[7])]);}
    }
    $audit('buat','transaksi',$tid,['nomor'=>$number,'total'=>$total]);$db->commit();Respons::created(['id'=>$tid,'nomor'=>$number,'total'=>$total]);
   }catch(DomainException $e){$db->rollBack();Respons::fail(422,$e->getMessage());}catch(PDOException $e){$db->rollBack();if($idempotency!=='' && (string)$e->getCode()==='23000'){$q=$db->prepare('SELECT id,nomor,total,hash_permintaan FROM transaksi WHERE kunci_permintaan=? LIMIT 1');$q->execute([$idempotency]);$existing=$q->fetch();if($existing){if(hash_equals((string)$existing['hash_permintaan'],$requestHash))Respons::ok(['id'=>$existing['id'],'nomor'=>$existing['nomor'],'total'=>$existing['total']],'Transaksi ini sudah pernah diterima.');Respons::fail(409,'Kunci transaksi telah digunakan untuk permintaan berbeda.');}}throw $e;}catch(Throwable $e){$db->rollBack();throw $e;}
 }
 if ($path==='/api/karyawan' && $method==='GET') { Autentikasi::requireRole(['pemilik','admin']); $rows=$db->query("SELECT id,nama,email,peran,aktif,login_terakhir,dibuat_pada FROM pengguna WHERE peran IN ('pemilik','admin','karyawan') ORDER BY id")->fetchAll();Respons::ok($rows); }
 if ($path==='/api/karyawan' && $method==='POST') {
   Autentikasi::requireRole(['pemilik']);
   $name=trim((string)($body['nama']??''));$email=strtolower(trim((string)($body['email']??'')));$pass=(string)($body['kata_sandi']??'');$role=$body['peran']??'karyawan';
   if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<14||!in_array($role,['admin','karyawan'],true)) Respons::fail(422,'Nama, email, peran, dan kata sandi minimal 14 karakter wajib valid.');
   denganIdempotenUmum($db, 'POST /api/karyawan', (int)$u['id'], $body, function () use ($db, $name, $email, $pass, $role, $audit) {
     $db->beginTransaction();
     try {
       $count=(int)$db->query("SELECT COUNT(*) FROM pengguna WHERE peran IN ('admin','karyawan') FOR UPDATE")->fetchColumn();
       if($count>=5) throw new DomainException('Batas maksimal 5 akun karyawan/admin telah tercapai.', 422);
       $qDup=$db->prepare('SELECT id FROM pengguna WHERE email = ? LIMIT 1');
       $qDup->execute([$email]);
       if($qDup->fetchColumn()) throw new DomainException('Alamat email tersebut sudah terdaftar.', 409);
       $q=$db->prepare('INSERT INTO pengguna(nama,email,kata_sandi,peran) VALUES(?,?,?,?)');
       $q->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$role]);
       $id=(int)$db->lastInsertId();
       $audit('buat','pengguna',$id);
       $db->commit();
       return ['status'=>201,'data'=>['id'=>$id]];
     } catch (Throwable $e) {
       if ($db->inTransaction()) $db->rollBack();
       throw $e;
     }
   }, 'passplay_karyawan_create');
 }
 if(preg_match('#^/api/karyawan/(\d+)/kata-sandi$#',$path,$m)&&$method==='POST'){
   Autentikasi::requireRole(['pemilik']);
   $id=(int)$m[1];
   $pass=(string)($body['kata_sandi_baru']??'');
   if(strlen($pass)<14) Respons::fail(422,'Kata sandi baru minimal 14 karakter.');
   $qTarget=$db->prepare("SELECT id,nama,email,peran FROM pengguna WHERE id=? AND peran IN ('pemilik','admin','karyawan') LIMIT 1");
   $qTarget->execute([$id]);
   $target=$qTarget->fetch();
   if(!$target) Respons::fail(404,'Akun pengguna tidak ditemukan.');
   if($target['peran']==='pemilik' || $id===(int)$u['id']){
     $actorId=(int)$u['id'];
     $ipPwd=$cekBatasGagalToken('reset_sandi_operator_'.$actorId);
     $actorPass=(string)($body['kata_sandi_aktor']??'');
     $qActor=$db->prepare('SELECT kata_sandi,aktif FROM pengguna WHERE id=? LIMIT 1');
     $qActor->execute([$actorId]);
     $actor=$qActor->fetch();
     if(!$actor || (int)$actor['aktif']!==1 || $actorPass==='' || !password_verify($actorPass,(string)$actor['kata_sandi'])){
       $catatGagalToken('reset_sandi_operator_'.$actorId,$ipPwd);
       Respons::fail(403,'Kata sandi akun Pemilik saat ini tidak sesuai.');
     }
   }
   $newHash = password_hash($pass, PASSWORD_DEFAULT);
   $db->prepare('UPDATE pengguna SET kata_sandi=?,login_gagal=0,terkunci_sampai=NULL,diubah_pada=UTC_TIMESTAMP() WHERE id=?')
      ->execute([$newHash, $id]);
   if ($id === (int)$u['id']) {
     $qFresh = $db->prepare('SELECT id,nama,email,peran,aktif,kata_sandi FROM pengguna WHERE id=? LIMIT 1');
     $qFresh->execute([$id]);
     if ($freshRow = $qFresh->fetch()) {
       session_regenerate_id(true);
       unset($_SESSION['csrf']);
       Autentikasi::startAuthenticatedSession($freshRow);
     }
   }
   $audit('reset_kata_sandi','pengguna',$id,['peran_target'=>$target['peran']]);
   Respons::ok(['csrf' => Keamanan::csrf()], "Kata sandi {$target['nama']} berhasil diperbarui.");
 }
 if(preg_match('#^/api/karyawan/(\d+)(?:/hapus)?$#',$path,$m) && (($method==='DELETE' && !str_ends_with($path,'/hapus')) || ($method==='POST' && str_ends_with($path,'/hapus')))){
   Autentikasi::requireRole(['pemilik']);
   $id=(int)$m[1];
   $actorId=(int)$u['id'];
   if($id===$actorId) Respons::fail(422,'Akun yang sedang Anda gunakan tidak dapat dihapus.');
   $ipDel=$cekBatasGagalToken('hapus_operator_'.$actorId);
   $actorPass=(string)($body['kata_sandi_aktor']??'');
   $qActor=$db->prepare('SELECT kata_sandi,aktif FROM pengguna WHERE id=? LIMIT 1');
   $qActor->execute([$actorId]);
   $actor=$qActor->fetch();
   if(!$actor || (int)$actor['aktif']!==1 || $actorPass==='' || !password_verify($actorPass,(string)$actor['kata_sandi'])){
     $catatGagalToken('hapus_operator_'.$actorId,$ipDel);
     Respons::fail(403,'Kata sandi akun Pemilik saat ini tidak sesuai.');
   }
   $db->beginTransaction();
   try{
     $qTarget=$db->prepare("SELECT id,nama,email,peran,aktif FROM pengguna WHERE id=? AND peran IN ('pemilik','admin','karyawan') LIMIT 1 FOR UPDATE");
     $qTarget->execute([$id]);
     $target=$qTarget->fetch();
     if(!$target) throw new DomainException('Akun pengguna tidak ditemukan.');
     if($target['peran']==='pemilik'){
       $qOwner=$db->prepare("SELECT COUNT(*) FROM pengguna WHERE peran='pemilik' AND aktif=1 AND id<>?");
       $qOwner->execute([$id]);
       if((int)$qOwner->fetchColumn()<1) throw new DomainException('Minimal harus tersisa satu akun Pemilik aktif.');
     }
     $db->prepare('DELETE FROM pengguna WHERE id=?')->execute([$id]);
     $audit('hapus_pengguna','pengguna',$id,['nama'=>$target['nama'],'email'=>$target['email'],'peran'=>$target['peran']]);
     $db->commit();
     Respons::ok([], "Akun {$target['nama']} berhasil dihapus.");
   }catch(DomainException $e){
     if($db->inTransaction()) $db->rollBack();
     Respons::fail($e->getMessage()==='Akun pengguna tidak ditemukan.'?404:422, $e->getMessage());
   }catch(Throwable $e){
     if($db->inTransaction()) $db->rollBack();
     throw $e;
   }
 }
 if(preg_match('#^/api/karyawan/(\d+)$#',$path,$m)&&$method==='PATCH'){Autentikasi::requireRole(['pemilik']);$id=(int)$m[1];if($id===(int)$u['id'])Respons::fail(422,'Akun sendiri tidak dapat dinonaktifkan dari menu ini.');$active=(int)($body['aktif']??0);if(!in_array($active,[0,1],true))Respons::fail(422,'Status akun tidak valid.');$db->prepare("UPDATE pengguna SET aktif=? WHERE id=? AND peran IN ('admin','karyawan')")->execute([$active,$id]);$audit('ubah_status','pengguna',$id,['aktif'=>$active]);Respons::ok();}

 if(preg_match('#^/api/inventaris/(\d+)/lepaskan$#',$path,$m)&&$method==='POST'){
   Autentikasi::requireRole(['pemilik']); $id=(int)$m[1]; $reason=trim((string)($body['alasan']??''));
   if(empty($body['sudah_diperiksa'])||mb_strlen($reason)<8)Respons::fail(422,'Pemilik harus mengonfirmasi pemeriksaan unit dan mencatat alasan minimal 8 karakter.');
   $db->beginTransaction();try{$q=$db->prepare('SELECT produk_id,status,status_izin FROM inventaris WHERE id=? FOR UPDATE');$q->execute([$id]);$unit=$q->fetch();if(!$unit)throw new DomainException('Unit inventaris tidak ditemukan.');if($unit['status']!=='ditahan'||$unit['status_izin']!=='terverifikasi')throw new DomainException('Hanya unit berstatus ditahan dan izin terverifikasi yang dapat diperiksa untuk dilepas.');$db->prepare("UPDATE inventaris SET status='tersedia' WHERE id=?")->execute([$id]);$db->prepare("INSERT INTO mutasi_stok(produk_id,inventaris_id,jenis,jumlah,alasan,pengguna_id) VALUES(?,?,'pelepasan',1,?,?)")->execute([$unit['produk_id'],$id,$reason,$u['id']]);$audit('lepaskan_unit','inventaris',$id,['alasan'=>$reason]);$db->commit();Respons::ok([], 'Unit dikembalikan ke stok tersedia setelah pemeriksaan pemilik.');}catch(DomainException $e){$db->rollBack();Respons::fail(422,$e->getMessage());}catch(Throwable $e){$db->rollBack();throw $e;}
 }
 if(preg_match('#^/api/transaksi/(\d+)/status$#',$path,$m)&&$method==='PATCH'){
   Autentikasi::requireRole(['pemilik','admin']); $id=(int)$m[1]; $status=$body['status']??'';
   $allowed=['menunggu','diproses','selesai','dibatalkan','refund']; if(!in_array($status,$allowed,true)) Respons::fail(422,'Status transaksi tidak valid.');
   $reason=trim((string)($body['alasan']??''));
   if(in_array($status,['dibatalkan','refund'],true)&&mb_strlen($reason)<8) Respons::fail(422,'Alasan pembatalan atau refund minimal 8 karakter wajib dicatat.');
   if($status==='refund'&&empty($body['pengembalian_dana_dikonfirmasi'])) Respons::fail(422,'Konfirmasi bahwa dana benar-benar telah dikembalikan wajib diberikan.');
   $db->beginTransaction(); try {
     $q=$db->prepare('SELECT status,status_bayar FROM transaksi WHERE id=? FOR UPDATE'); $q->execute([$id]); $old=$q->fetch();
     if(!$old) throw new DomainException('Transaksi tidak ditemukan.');
     if(in_array($old['status'],['refund','dibatalkan'],true)) throw new DomainException('Transaksi yang telah dibatalkan atau direfund bersifat final.');
     $transitions=['menunggu'=>['diproses','dibatalkan'],'diproses'=>['selesai','dibatalkan','refund'],'selesai'=>['refund']];
     if(!in_array($status,$transitions[$old['status']]??[],true)) throw new DomainException('Perubahan status tidak sesuai alur transaksi.');
     if($status==='refund' && $old['status_bayar']!=='dibayar') throw new DomainException('Refund hanya dapat dicatat untuk transaksi yang sudah dibayar.');
     if($status==='dibatalkan' && $old['status_bayar']==='dibayar') throw new DomainException('Transaksi yang sudah dibayar harus melalui prosedur refund, bukan pembatalan biasa.');
     if($status==='selesai' && $old['status_bayar']!=='dibayar') throw new DomainException('Transaksi harus berstatus dibayar sebelum ditandai selesai.');
     // Unit digital yang dibatalkan/refund masuk status ditahan. Tidak ada pengembalian ke stok jual otomatis.
     $q=$db->prepare("SELECT di.inventaris_id,i.produk_id FROM detail_inventaris di JOIN detail_transaksi d ON d.id=di.detail_transaksi_id JOIN inventaris i ON i.id=di.inventaris_id WHERE d.transaksi_id=? AND i.status='terjual' FOR UPDATE"); $q->execute([$id]);
     foreach($q->fetchAll() as $unit){$db->prepare("UPDATE inventaris SET status='ditahan' WHERE id=? AND status='terjual'")->execute([$unit['inventaris_id']]);$db->prepare("INSERT INTO mutasi_stok(produk_id,inventaris_id,jenis,jumlah,alasan,pengguna_id) VALUES(?,?,'penahanan',1,?,?)")->execute([$unit['produk_id'],$unit['inventaris_id'],'Pemeriksaan diperlukan setelah pembatalan/refund',$u['id']]);}
     $payment=$status==='refund'?'dikembalikan':null;
     $q=$db->prepare('UPDATE transaksi SET status=?,status_bayar=COALESCE(?,status_bayar),alasan_status=?,diubah_pada=UTC_TIMESTAMP() WHERE id=?');
     $q->execute([$status,$payment,$reason!==''?$reason:null,$id]);
     $audit('ubah_status','transaksi',$id,['status'=>$status,'alasan'=>$reason]); $db->commit(); Respons::ok([], 'Status transaksi diperbarui. Stok digital tidak dikembalikan otomatis.');
   } catch(DomainException $e){$db->rollBack();Respons::fail(422,$e->getMessage());} catch(Throwable $e){$db->rollBack();throw $e;}
 }
 if($path==='/api/email/pengaturan'&&$method==='GET'){
   Autentikasi::requireRole(['pemilik','admin','karyawan']);
   $ec=muatKonfigurasiEmail($db);
   Respons::ok([
     'from_address'=>(string)$ec['from_address'],
     'from_name'=>(string)$ec['from_name'],
     'host'=>(string)$ec['host'],
     'port'=>(int)$ec['port'],
     'encryption'=>(string)$ec['encryption'],
     'username_terpasang'=>trim((string)($ec['username']??''))!=='',
     'password_terpasang'=>trim((string)($ec['password']??''))!=='',
     'sumber'=>(string)($ec['sumber']??'dev'),
     'bisa_ubah'=>($u['peran']==='pemilik'),
   ]);
 }
 if($path==='/api/email/pengaturan'&&$method==='PUT'){
   Autentikasi::requireRole(['pemilik']);
   $rawOld=$db->query("SELECT nilai FROM pengaturan WHERE kunci = 'email_smtp_kustom' LIMIT 1")->fetchColumn();
   $oldOv=$rawOld?(json_decode((string)$rawOld,true)?:[]):[];
   $fromAddress=strtolower(trim((string)($body['from_address']??'')));
   $fromName=trim((string)($body['from_name']??'PassPlay'));
   if(!filter_var($fromAddress,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$fromAddress.$fromName)){
     Respons::fail(422,'Alamat email pengirim tidak valid.');
   }
   if($fromName===''||mb_strlen($fromName)>100)Respons::fail(422,'Nama pengirim wajib diisi (maksimal 100 karakter).');
   $host=trim((string)($body['host']??($oldOv['host']??'')));
   $port=(int)($body['port']??($oldOv['port']??0));
   $enc=strtolower(trim((string)($body['encryption']??($oldOv['encryption']??'tls'))));
   if($host!==''&&!preg_match('/^[a-zA-Z0-9.-]{2,190}$/',$host))Respons::fail(422,'Host SMTP tidak valid.');
   if($port!==0&&($port<1||$port>65535))Respons::fail(422,'Port SMTP harus antara 1 sampai 65535.');
   if(!in_array($enc,['tls','ssl','none',''],true))Respons::fail(422,'Enkripsi SMTP harus tls, ssl, atau none.');
   // Username tidak pernah dikembalikan ke browser. Form pengaturan karena itu
   // mengirim string kosong bila pemilik hanya mengubah field lain; jangan sampai
   // nilai kosong tersebut menghapus kredensial SMTP yang sudah tersimpan.
   $usernameInput=array_key_exists('username',$body)?trim((string)$body['username']):'';
   $username=$usernameInput!==''?$usernameInput:(string)($oldOv['username']??'');
   $passwordInput=array_key_exists('password',$body)?(string)$body['password']:'';
   if ($passwordInput !== '') {
     $password = RahasiaLokal::encryptSecret($passwordInput);
   } else {
     $oldPassRaw = (string)($oldOv['password'] ?? '');
     $password = ($oldPassRaw !== '' && !RahasiaLokal::isEncrypted($oldPassRaw))
       ? RahasiaLokal::encryptSecret($oldPassRaw)
       : $oldPassRaw;
   }
   $newOv=[
     'from_address'=>$fromAddress,
     'from_name'=>$fromName,
     'host'=>$host,
     'port'=>$port>0?$port:null,
     'encryption'=>$enc!==''?$enc:null,
     'username'=>$username,
     'password'=>$password,
   ];
   $stmt=$db->prepare("INSERT INTO pengaturan(kunci,nilai,diubah_pada) VALUES('email_smtp_kustom',?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai),diubah_pada=UTC_TIMESTAMP()");
   $stmt->execute([$json($newOv)]);
   $audit('ubah_pengaturan_email','email',0,['from_address'=>$fromAddress,'host'=>$host]);
   Respons::ok([],'Konfigurasi email pengirim berhasil disimpan.');
 }
 if($path==='/api/email/pengaturan'&&$method==='DELETE'){
   Autentikasi::requireRole(['pemilik']);
   $db->prepare("DELETE FROM pengaturan WHERE kunci = 'email_smtp_kustom'")->execute();
   $audit('reset_pengaturan_email','email',0);
   Respons::ok([],'Pengaturan email dikembalikan ke konfigurasi server (.env).');
 }
 if($path==='/api/email/kirim'&&$method==='POST'){
   Autentikasi::requireRole(['pemilik','admin','karyawan']);
   $to=trim((string)($body['penerima']??''));
   $subject=trim((string)($body['subjek']??'Undangan Canva Pro Anda — PassPlay'));
   $produkId=(int)($body['produk_id']??0);
   $productName='Canva Pro';
   $inviteInput=trim((string)($body['tautan_undangan']??''));
   if(!filter_var($to,FILTER_VALIDATE_EMAIL)||$subject===''||mb_strlen($subject)>255||preg_match('/[\r\n]/',$subject))Respons::fail(422,'Email penerima atau subjek tidak valid.');
   if($u['peran']==='karyawan' && $produkId<=0){
     Respons::fail(422,'Operator wajib memilih produk Canva internal (misalnya Canva Free) agar tautan diambil aman dari server.');
   }
   if($produkId>0){
     $pq=$db->prepare("SELECT id,nama,internal_canva,invite_url FROM produk WHERE id=? AND status='aktif' LIMIT 1");
     $pq->execute([$produkId]);
     $prodRow=$pq->fetch();
     if(!$prodRow || empty($prodRow['internal_canva']))Respons::fail(422,'Produk Canva internal aktif tidak ditemukan.');
     $productName=trim((string)$prodRow['nama'])?:'Canva Pro';
     $invite=trim((string)($prodRow['invite_url']??''));
     if($invite==='')Respons::fail(422,'Tautan undangan Canva belum diatur Tim PassPlay pada produk "'.$productName.'".');
   }else{
     $invite=$inviteInput;
   }
   // Pengiriman email via PHPMailer SMTP dipusatkan di ResellerCanvaPublik::kirimEmailUndanganCanva
   denganIdempotenUmum($db, 'POST /api/email/kirim', (int)$u['id'], $body, function () use ($db, $to, $body, $subject, $productName, $invite, $u, $audit, $produkId) {
     $limit=$db->prepare('SELECT COUNT(*) FROM email_log WHERE dibuat_oleh=? AND dibuat_pada>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR)');$limit->execute([$u['id']]);if((int)$limit->fetchColumn()>=60) throw new DomainException('Batas pengiriman 60 email per jam telah tercapai.', 429);
     try {
       $logId = ResellerCanvaPublik::kirimEmailUndanganCanva(
         $db,
         $to,
         trim((string)($body['nama_penerima']??''))?:'Pelanggan',
         $subject,
         $productName,
         $invite,
         (int)$u['id'],
         'muatKonfigurasiEmail',
         'validasiUrlCanva'
       );
       $audit('kirim_email','email',$logId,['penerima'=>$to,'produk_id'=>$produkId?:null]);
       return ['status'=>200,'data'=>['id'=>$logId],'pesan'=>'Email undangan berhasil dikirim.'];
     } catch (RuntimeException $e) {
       Respons::fail(502, $e->getMessage());
     }
   });
 }
 if($path==='/api/email/riwayat'&&$method==='GET'){
   Autentikasi::requireRole(['pemilik','admin','karyawan']);
   if($u['peran']==='karyawan'){
     $q=$db->prepare('SELECT id,penerima,subjek,status,dikirim_pada,dibuat_pada FROM email_log WHERE dibuat_oleh=? ORDER BY id DESC LIMIT 100');
     $q->execute([$u['id']]);
     Respons::ok($q->fetchAll());
   }
   Respons::ok($db->query('SELECT id,penerima,subjek,status,dikirim_pada,dibuat_pada FROM email_log ORDER BY id DESC LIMIT 100')->fetchAll());
 }

 if ($path==='/api/pengeluaran' && $method==='GET') { Autentikasi::requireRole(['pemilik','admin']); Respons::ok($db->query('SELECT e.*,u.nama dibuat_oleh_nama FROM pengeluaran e LEFT JOIN pengguna u ON u.id=e.dibuat_oleh ORDER BY tanggal DESC LIMIT 500')->fetchAll()); }
 if ($path==='/api/pengeluaran' && $method==='POST') {
   Autentikasi::requireRole(['pemilik','admin']);
   $amount = (float)($body['jumlah'] ?? 0);
   $kategori = trim((string)($body['kategori'] ?? ''));
   $keterangan = trim((string)($body['keterangan'] ?? ''));
   $tanggalRaw = trim((string)($body['tanggal'] ?? ''));
   $tanggalDt = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalRaw, new DateTimeZone('UTC'));
   if (!is_finite($amount) || $amount <= 0 || $amount > 1000000000 || $kategori === '' || mb_strlen($kategori) > 80 || $keterangan === '' || mb_strlen($keterangan) > 255 || !$tanggalDt || $tanggalDt->format('Y-m-d') !== $tanggalRaw) {
     Respons::fail(422, 'Kategori, keterangan, tanggal (YYYY-MM-DD), dan nominal pengeluaran wajib valid.');
   }
   denganIdempotenUmum($db, 'POST /api/pengeluaran', (int)$u['id'], $body, function () use ($db, $kategori, $keterangan, $amount, $tanggalDt, $u, $audit) {
     $q = $db->prepare('INSERT INTO pengeluaran(kategori,keterangan,jumlah,tanggal,dibuat_oleh) VALUES(?,?,?,?,?)');
     $q->execute([$kategori, $keterangan, $amount, $tanggalDt->format('Y-m-d'), $u['id']]);
     $id = (int)$db->lastInsertId();
     $audit('buat', 'pengeluaran', $id);
     return ['status' => 201, 'data' => ['id' => $id]];
   });
 }
 if ($path==='/api/notifikasi' && $method==='GET') { $q=$db->prepare('SELECT * FROM notifikasi WHERE pengguna_id IS NULL OR pengguna_id=? ORDER BY id DESC LIMIT 100');$q->execute([$u['id']]);Respons::ok($q->fetchAll()); }
 if(preg_match('#^/api/notifikasi/(\d+)/baca$#',$path,$m)&&$method==='POST'){$db->prepare('UPDATE notifikasi SET dibaca_pada=UTC_TIMESTAMP() WHERE id=? AND (pengguna_id IS NULL OR pengguna_id=?)')->execute([(int)$m[1],$u['id']]);Respons::ok();}
 if($path==='/api/log-aktivitas'&&$method==='GET'){Autentikasi::requireRole(['pemilik','admin']);Respons::ok($db->query('SELECT l.*,u.nama pengguna FROM log_aktivitas l LEFT JOIN pengguna u ON u.id=l.pengguna_id ORDER BY l.id DESC LIMIT 200')->fetchAll());}
 if($path==='/api/laporan/ekspor.csv'&&$method==='GET'){
   Autentikasi::requireRole(['pemilik','admin']);
   $zona=new DateTimeZone('Asia/Jakarta');$awalRaw=(string)($_GET['dari']??(new DateTimeImmutable('first day of this month',$zona))->format('Y-m-d'));$akhirRaw=(string)($_GET['sampai']??(new DateTimeImmutable('today',$zona))->format('Y-m-d'));
   $awal=DateTimeImmutable::createFromFormat('!Y-m-d',$awalRaw,$zona);$akhir=DateTimeImmutable::createFromFormat('!Y-m-d',$akhirRaw,$zona);
   if(!$awal||!$akhir||$awal->format('Y-m-d')!==$awalRaw||$akhir->format('Y-m-d')!==$akhirRaw||$akhir<$awal||$awal->diff($akhir)->days>366)Respons::fail(422,'Rentang tanggal ekspor tidak valid atau melebihi 366 hari.');
   $from=$awal->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');$to=$akhir->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
   $q=$db->prepare("SELECT t.nomor,t.dibuat_pada,COALESCE(p.nama,'Pelanggan umum') pelanggan,t.total,COALESCE(h.hpp,0) hpp,(t.total-COALESCE(h.hpp,0)) laba_kotor,t.status,t.status_bayar,u.nama petugas FROM transaksi t LEFT JOIN pelanggan p ON p.id=t.pelanggan_id LEFT JOIN pengguna u ON u.id=t.dibuat_oleh LEFT JOIN (SELECT transaksi_id,SUM(harga_modal*jumlah) hpp FROM detail_transaksi GROUP BY transaksi_id) h ON h.transaksi_id=t.id WHERE t.dibuat_pada>=? AND t.dibuat_pada<? ORDER BY t.dibuat_pada DESC");$q->execute([$from,$to]);
   header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="passplay-laporan-penjualan-'.$awalRaw.'-'.$akhirRaw.'.csv"');header('Cache-Control: no-store');
   echo "\xEF\xBB\xBF";$out=fopen('php://output','w');fputcsv($out,['Nomor transaksi','Waktu UTC','Pelanggan','Penjualan','HPP','Laba kotor','Status','Status pembayaran','Petugas'],',','"','');
   $safe=function($v){$v=(string)$v;return preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;};
   foreach($q->fetchAll() as $row){$cells=array_values($row);foreach($cells as &$cell)$cell=$safe($cell);unset($cell);fputcsv($out,$cells,',','"','');}fclose($out);exit;
 }
 if($path==='/api/laporan/ringkas'&&$method==='GET'){Autentikasi::requireRole(['pemilik','admin']);$rev=(float)$db->query("SELECT COALESCE(SUM(total),0) FROM transaksi WHERE status NOT IN('dibatalkan','refund')")->fetchColumn();$revNf=(float)$db->query("SELECT COALESCE(SUM(harga_jual),0) FROM netflix_penjualan WHERE status_bayar <> 'refund'")->fetchColumn();$rev+=$revNf;$cost=(float)$db->query('SELECT COALESCE(SUM(harga_modal*jumlah),0) FROM detail_transaksi d JOIN transaksi t ON t.id=d.transaksi_id WHERE t.status NOT IN(\'dibatalkan\',\'refund\')')->fetchColumn();$expense=(float)$db->query('SELECT COALESCE(SUM(jumlah),0) FROM pengeluaran')->fetchColumn();Respons::ok(['omzet'=>$rev,'omzet_netflix'=>$revNf,'hpp'=>$cost,'pengeluaran'=>$expense,'estimasi_laba_bersih'=>$rev-$cost-$expense]);}

  // Antrean pemenuhan: bukan kasir, melainkan remote control aman untuk agent supplier.
  if ($path === '/api/pemenuhan' && $method === 'GET') {
    $isOperator = (($u['peran'] ?? '') === 'karyawan');
    $q=$db->query("SELECT x.*,p.nama produk_nama,p.kode produk_kode,u.nama dibuat_oleh_nama FROM pemenuhan x JOIN produk p ON p.id=x.produk_id LEFT JOIN pengguna u ON u.id=x.dibuat_oleh ORDER BY x.id DESC LIMIT 200");
    $rows=$q->fetchAll();
    foreach($rows as &$row){
      $row['input_pemenuhan']=$decode($row['input_pemenuhan']);
      $row['hasil_pemenuhan']=$decode($row['hasil_pemenuhan']);
      if ($isOperator) {
        unset($row['supplier_bot_id']);
        if (is_array($row['hasil_pemenuhan'])) {
          unset($row['hasil_pemenuhan']['nama_supplier'], $row['hasil_pemenuhan']['username_bot'], $row['hasil_pemenuhan']['kandidat']);
          if (!empty($row['hasil_pemenuhan']['pesan'])) {
            $row['hasil_pemenuhan']['pesan'] = preg_replace('/\s*\([^)]+\)\.\s*Anda dapat membuat QRIS\./', '. Anda dapat membuat QRIS.', (string)$row['hasil_pemenuhan']['pesan']) ?? (string)$row['hasil_pemenuhan']['pesan'];
            $row['hasil_pemenuhan']['pesan'] = preg_replace('/@[A-Za-z0-9_]+/', '[bot supplier]', (string)$row['hasil_pemenuhan']['pesan']) ?? (string)$row['hasil_pemenuhan']['pesan'];
          }
        }
        if (!empty($row['pesan_kesalahan'])) {
          $row['pesan_kesalahan'] = preg_replace('/@[A-Za-z0-9_]+/', '[bot supplier]', (string)$row['pesan_kesalahan']) ?? (string)$row['pesan_kesalahan'];
        }
      }
    }
    unset($row);
    Respons::ok($rows);
  }
  if ($path === '/api/pemenuhan' && $method === 'POST') {
    $produkId=(int)($body['produk_id']??0); $mode=$body['mode']??'telegram'; $input=is_array($body['input_pemenuhan']??null)?$body['input_pemenuhan']:[];
    if(!in_array($mode,['telegram','manual'],true)||$produkId<=0) Respons::fail(422,'Produk dan mode pemenuhan wajib valid.');
    $p=$db->prepare("SELECT id,nama FROM produk WHERE id=? AND status='aktif'");$p->execute([$produkId]);if(!$p->fetch())Respons::fail(404,'Produk aktif tidak ditemukan.');
    denganIdempotenUmum($db, 'POST /api/pemenuhan', (int)$u['id'], $body, function () use ($db, $produkId, $mode, $input, $json, $body, $u, $audit) {
      $nomor='PF-'.gmdate('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
      $q=$db->prepare('INSERT INTO pemenuhan(nomor,produk_id,mode,input_pemenuhan,catatan_internal,dibuat_oleh) VALUES(?,?,?,?,?,?)');
      $q->execute([$nomor,$produkId,$mode,$json($input),mb_substr(trim((string)($body['catatan_internal']??'')),0,500),(int)$u['id']]);$id=(int)$db->lastInsertId();$audit('buat','pemenuhan',$id,['mode'=>$mode]);
      return ['status'=>201,'data'=>['id'=>$id,'nomor'=>$nomor]];
    });
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/cek-harga$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];
    $db->beginTransaction();
    try {
      $qJob=$db->prepare("SELECT x.*, p.nama produk_nama FROM pemenuhan x JOIN produk p ON p.id=x.produk_id WHERE x.id=? FOR UPDATE");
      $qJob->execute([$id]);
      $job=$qJob->fetch();
      if(!$job || $job['mode']!=='telegram' || !in_array((string)$job['status'],['draft','perlu_perhatian','harga_tersedia'],true)){
        $db->rollBack();
        Respons::fail(422,'Tugas tidak ditemukan atau bukan dalam status yang siap untuk cek harga.');
      }
      $qSup=$db->prepare("SELECT s.*, ks.nama_supplier kon_nama_supplier, ks.username_bot kon_username_bot, ks.dialek kon_dialek, ks.perintah_awal kon_perintah_awal, ks.tombol_katalog kon_tombol_katalog, ks.jumlah_bawaan kon_jumlah_bawaan, ks.metode_bayar_bawaan kon_metode_bayar, ks.langkah_setelah_bayar kon_setelah_bayar, ks.tombol_cek_status kon_tombol_cek_status, ks.katalog_terakhir_json kon_katalog_json FROM produk_supplier_bot s LEFT JOIN konektor_supplier ks ON ks.id=s.konektor_id WHERE s.produk_id=? AND s.aktif=1 AND (ks.id IS NULL OR ks.aktif=1) ORDER BY s.prioritas ASC, (CASE WHEN s.harga_terakhir > 0 THEN s.harga_terakhir ELSE 999999999 END) ASC, s.id ASC");
      $qSup->execute([$job['produk_id']]);
      $candidates=$qSup->fetchAll();
      if(empty($candidates)){
        $db->rollBack();
        Respons::fail(422,'Belum ada konektor supplier aktif untuk paket produk ini.');
      }
      $db->prepare("UPDATE pemenuhan SET status='cek_harga',diproses_oleh=?,pesan_kesalahan=NULL,diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([(int)$u['id'],$id]);
      $db->commit();
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }

    @set_time_limit(300);

    $selectedCand=null; $selectedDetail=null; $lastErr='Harga atau stok supplier belum dapat divalidasi.'; $sawIncomplete=true;
    $validOffers=[]; $ringkasanBanding=[];
    foreach($candidates as &$cand){
      $cfg=gabungConfigSupplier($cand,$decode);
      if($cfg['label_produk_wajib']==='' && $cfg['pilihan_produk']==='' && $cfg['kode_sku']===''){
        continue;
      }
      $sawIncomplete=false;
      $payload=[
        'username_bot'=>$cfg['username_bot'],
        'perintah_awal'=>$cfg['perintah_awal'],
        'dialek'=>$cfg['dialek'],
        'tombol_produk'=>$cfg['tombol_produk'],
        'kategori'=>$cfg['kategori'],
        'pilihan_produk'=>$cfg['pilihan_produk'],
        'label_produk_wajib'=>$cfg['label_produk_wajib'] ?: $job['produk_nama'],
        'target_produk'=>$job['produk_nama'],
        'kata_kunci_tolak'=>$cfg['kata_kunci_tolak'],
        'kode_sku'=>$cfg['kode_sku'],
        'batas_harga_maks'=>$cfg['batas_harga_maks'],
        'timeout_detik'=>40,
      ];
      $resW=panggilWorkerTelegram('/api/cek-produk-menu',$payload,80);
      $reply=$resW['data'];
      if(!$resW['ok'] || empty($reply['berhasil']) || empty($reply['produk_terpilih']['harga'])){
        $errDetail=$resW['error'] ?: ($reply['detail'] ?? 'Produk tidak terdeteksi di supplier.');
        $lastErr=$errDetail;
        $statusErr=str_contains(strtolower($errDetail),'melebihi batas') ? 'harga_melebihi_batas' : 'nama_tidak_terdeteksi';
        terapkanHasilDeteksiAgen($db,$cand,$cfg,['ditemukan'=>false,'status_deteksi'=>$statusErr,'pesan'=>$errDetail],$job['produk_nama'],$json);
        $ringkasanBanding[]=['supplier_bot_id'=>(int)$cand['id'],'nama_supplier'=>$cfg['nama_supplier'],'status'=>$statusErr];
        continue;
      }
      $detail=$reply['produk_terpilih'];
      $detHasil=terapkanHasilDeteksiAgen($db,$cand,$cfg,[
        'ditemukan'=>true,
        'status_deteksi'=>$reply['status_deteksi'] ?? (($detail['stok'] ?? '')==='habis' ? 'stok_habis' : 'ok'),
        'harga'=>$detail['harga'],
        'stok'=>$detail['stok'] ?? 'tersedia',
        'nomor_terpilih'=>$reply['pilihan_produk'] ?? '',
        'nomor_lama'=>$reply['nomor_lama'] ?? '',
        'nama_terdeteksi'=>$reply['nama_terdeteksi'] ?? '',
        'kode_sku_terdeteksi'=>$reply['kode_sku_terdeteksi'] ?? '',
        'teks_balasan'=>$detail['teks'] ?? '',
        'langkah_navigasi'=>$reply['langkah_navigasi'] ?? [],
      ],$job['produk_nama'],$json);
      $stokLive = (string)($detail['stok'] ?? 'belum_dicek');
      if(in_array($stokLive, ['habis', 'gangguan', 'tidak_terdeteksi'], true) || $detHasil['status_deteksi']==='harga_melebihi_batas'){
        $lastErr=$stokLive==='habis' ? 'Stok paket di supplier saat ini habis.' : ($stokLive==='gangguan' ? 'Layanan supplier sedang gangguan.' : 'Harga supplier melebihi batas maksimal.');
        $ringkasanBanding[]=['supplier_bot_id'=>(int)$cand['id'],'nama_supplier'=>$cfg['nama_supplier'],'harga'=>(float)$detail['harga'],'status'=>$stokLive==='habis' ? 'stok_habis' : ($stokLive==='gangguan' ? 'gangguan' : 'harga_melebihi_batas')];
        continue;
      }
      $hargaLive=(float)$detail['harga'];
      if($hargaLive<=0){
        $lastErr='Nominal harga supplier tidak valid.';
        continue;
      }
      $validOffers[]=[
        'cand'=>$cand,
        'detail'=>$detail,
        'harga'=>$hargaLive,
        'waktu'=>$reply['waktu_cek'] ?? gmdate('c'),
      ];
      $ringkasanBanding[]=['supplier_bot_id'=>(int)$cand['id'],'nama_supplier'=>$cfg['nama_supplier'],'harga'=>$hargaLive,'status'=>'siap'];
    }
    unset($cand);

    if(!empty($validOffers)){
      usort($validOffers, static function(array $a, array $b): int {
        $cmp = $a['harga'] <=> $b['harga'];
        if ($cmp !== 0) return $cmp;
        $prio = ((int)$a['cand']['prioritas']) <=> ((int)$b['cand']['prioritas']);
        return $prio !== 0 ? $prio : ((int)$a['cand']['id'] <=> (int)$b['cand']['id']);
      });
      $best = $validOffers[0];
      $selectedCand = $best['cand'];
      $selectedDetail = $best['detail'];
      $lastReplyTime = $best['waktu'];
    }

    if($sawIncomplete){
      $msg='Recipe supplier belum lengkap: atur label produk target atau nomor menu pada konektor supplier terlebih dahulu.';
      if(!simpanPembaruanPemenuhanDariStatus($db,$id,['cek_harga'],"status='perlu_perhatian',pesan_kesalahan=?,diubah_pada=UTC_TIMESTAMP()",[$msg])){
        Respons::fail(409,'Tugas pemenuhan sudah dibatalkan atau berubah status saat cek harga berlangsung.');
      }
      Respons::fail(422,$msg);
    }
    if(!$selectedCand || !$selectedDetail){
      $pesanFail=mb_substr($lastErr,0,500);
      $isOperator = (($u['peran'] ?? '') === 'karyawan');
      $pesanClient = $isOperator ? (preg_replace('/@[A-Za-z0-9_]+/', '[bot supplier]', $pesanFail) ?? $pesanFail) : $pesanFail;
      if(!simpanPembaruanPemenuhanDariStatus($db,$id,['cek_harga'],"status='perlu_perhatian',pesan_kesalahan=?,diubah_pada=UTC_TIMESTAMP()",[$pesanClient])){
        Respons::fail(409,'Tugas pemenuhan sudah dibatalkan atau berubah status saat cek harga berlangsung.');
      }
      $audit('gagal_cek_harga','pemenuhan',$id);
      Respons::fail(502,$pesanClient);
    }

    $isOperator = (($u['peran'] ?? '') === 'karyawan');
    $hasil=[
      'pesan'=>'Harga termurah telah dipilih dari '.count($validOffers).' supplier siap stok. Anda dapat membuat QRIS.',
      'diperbarui_pada'=>$lastReplyTime ?? gmdate('c'),
      'jumlah_kandidat_valid'=>count($validOffers),
      'nama_supplier'=>$selectedCand['nama_supplier'],
      'username_bot'=>$selectedCand['username_bot'],
    ];
    if(!simpanPembaruanPemenuhanDariStatus($db,$id,['cek_harga'],"supplier_bot_id=?,status='harga_tersedia',harga_supplier=?,hasil_pemenuhan=?,diubah_pada=UTC_TIMESTAMP()",[(int)$selectedCand['id'],(float)$selectedDetail['harga'],$json($hasil)])){
      $audit('abaikan_cek_harga_karena_batal','pemenuhan',$id);
      Respons::fail(409,'Tugas pemenuhan sudah dibatalkan atau berubah status saat cek harga berlangsung.');
    }
    $audit('cek_harga','pemenuhan',$id,['harga'=>$selectedDetail['harga'],'supplier_bot_id'=>(int)$selectedCand['id'],'kandidat'=>$ringkasanBanding]);
    if ($isOperator) {
      Respons::ok([
        'status'=>'harga_tersedia',
        'harga_supplier'=>(float)$selectedDetail['harga'],
        'jumlah_kandidat_valid'=>count($validOffers),
      ]);
    }
    Respons::ok([
      'status'=>'harga_tersedia',
      'harga_supplier'=>(float)$selectedDetail['harga'],
      'supplier_bot_id'=>(int)$selectedCand['id'],
      'nama_supplier'=>$selectedCand['nama_supplier'],
      'username_bot'=>$selectedCand['username_bot'],
      'jumlah_kandidat_valid'=>count($validOffers),
      'kandidat'=>$ringkasanBanding,
    ]);
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/mulai$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];$q=$db->prepare('SELECT x.*,p.nama produk_nama FROM pemenuhan x JOIN produk p ON p.id=x.produk_id WHERE x.id=? FOR UPDATE');$db->beginTransaction();$q->execute([$id]);$job=$q->fetch();
    if(!$job){$db->rollBack();Respons::fail(404,'Tugas pemenuhan tidak ditemukan.');} if(($job['mode']==='manual'&&!in_array($job['status'],['draft','perlu_perhatian'],true))||($job['mode']!=='manual'&&$job['status']!=='harga_tersedia')){$db->rollBack();Respons::fail(422,$job['mode']==='manual'?'Tugas manual tidak dapat dimulai dari status saat ini.':'Cek harga dan paket terlebih dahulu sebelum membuat QRIS.');}
    if($job['mode']==='manual'){$db->prepare("UPDATE pemenuhan SET status='menunggu_hasil',diproses_oleh=?,diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([(int)$u['id'],$id]);$db->commit();$audit('mulai_manual','pemenuhan',$id);Respons::ok(['status'=>'menunggu_hasil']);}
    $sqlSup="SELECT s.*, ks.nama_supplier kon_nama_supplier, ks.username_bot kon_username_bot, ks.dialek kon_dialek, ks.perintah_awal kon_perintah_awal, ks.tombol_katalog kon_tombol_katalog, ks.jumlah_bawaan kon_jumlah_bawaan, ks.metode_bayar_bawaan kon_metode_bayar, ks.langkah_setelah_bayar kon_setelah_bayar, ks.tombol_cek_status kon_tombol_cek_status, ks.katalog_terakhir_json kon_katalog_json FROM produk_supplier_bot s LEFT JOIN konektor_supplier ks ON ks.id=s.konektor_id WHERE " . (!empty($job['supplier_bot_id']) ? "s.id=? AND s.aktif=1" : "s.produk_id=? AND s.aktif=1") . " ORDER BY s.prioritas ASC, s.id ASC LIMIT 1";
    $bot=$db->prepare($sqlSup);
    $bot->execute([!empty($job['supplier_bot_id']) ? (int)$job['supplier_bot_id'] : (int)$job['produk_id']]);
    $supplier=$bot->fetch();
    if(!$supplier){$db->rollBack();Respons::fail(422,'Produk ini belum memiliki konektor bot aktif. Owner perlu mengatur bot supplier terlebih dahulu.');}
    $db->prepare("UPDATE pemenuhan SET supplier_bot_id=?,status='diproses_bot',diproses_oleh=?,pesan_kesalahan=NULL,diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([(int)$supplier['id'],(int)$u['id'],$id]);$db->commit();
    $cfg=gabungConfigSupplier($supplier,$decode);
    $pakaiResep=($cfg['label_produk_wajib']!=='' || $cfg['pilihan_produk']!=='' || $cfg['kode_sku']!=='');
    $payload=$pakaiResep?[
      'username_bot'=>$cfg['username_bot'],
      'perintah_awal'=>$cfg['perintah_awal'],
      'dialek'=>$cfg['dialek'],
      'tombol_produk'=>$cfg['tombol_produk'],
      'kategori'=>$cfg['kategori'],
      'pilihan_produk'=>$cfg['pilihan_produk'],
      'label_produk_wajib'=>$cfg['label_produk_wajib'] ?: $job['produk_nama'],
      'kata_kunci_tolak'=>$cfg['kata_kunci_tolak'],
      'kode_sku'=>$cfg['kode_sku'],
      'batas_harga_maks'=>$cfg['batas_harga_maks'],
      'jumlah'=>$cfg['jumlah'],
      'metode_pembayaran'=>$cfg['metode_pembayaran'],
      'langkah_setelah_pembayaran'=>$cfg['setelah_pembayaran'],
      'timeout_detik'=>55,
      'jeda_antar_aksi'=>$cfg['jeda_antar_aksi'] ?? 3.5
    ]:[
      'username_bot'=>$cfg['username_bot'],
      'perintah'=>$cfg['perintah_awal'],
      'klik_tombol'=>$supplier['tombol_pilihan']?:null,
      'timeout_detik'=>35
    ];
    $resW=panggilWorkerTelegram($pakaiResep?'/api/buat-pesanan-qris':'/api/kirim-perintah',$payload,150);
    $reply=$resW['data'];
    if(!$resW['ok']||empty($reply['berhasil'])){
      $rawPesan=mb_substr($resW['error']?:($reply['detail']??$reply['pesan']??'Bot belum memberikan balasan.'),0,500);
      $pesan = (($u['peran'] ?? '') === 'karyawan') ? (preg_replace('/@[A-Za-z0-9_]+/', '[bot supplier]', $rawPesan) ?? $rawPesan) : $rawPesan;
      if(!simpanPembaruanPemenuhanDariStatus($db,$id,['diproses_bot'],"status='perlu_perhatian',pesan_kesalahan=?,diubah_pada=UTC_TIMESTAMP()",[$pesan])){
        $audit('abaikan_mulai_gagal_karena_batal','pemenuhan',$id);
        Respons::fail(409,'Tugas pemenuhan sudah dibatalkan atau statusnya berubah saat bot sedang memproses.');
      }
      if(str_contains(strtolower($pesan),'label')||str_contains(strtolower($pesan),'batas')){kirimNotifPemilikAdmin($db,'peringatan_agent',"Proteksi Pembelian Terpicu · {$job['produk_nama']}",$pesan);}
      $audit('gagal_mulai_bot','pemenuhan',$id);
      Respons::fail(502,$pesan);
    }
    $teks=(string)($reply['teks_balasan']??'');$harga=(float)($reply['qris']['nominal']??0)?:ekstrakHargaDanStok($teks)['harga'];$isQris=$pakaiResep||((bool)preg_match('/qris|scan.*bayar|pembayaran/i',$teks)||!empty($reply['media_base64']));$qris=$reply['qris']??[];$qrisImg=$qris['gambar_base64']??$reply['media_base64']??null;
    if($isQris && empty($qrisImg)){
      $pesan='Gambar QRIS tidak ditemukan dari balasan bot supplier.';
      if(!simpanPembaruanPemenuhanDariStatus($db,$id,['diproses_bot'],"status='perlu_perhatian',pesan_kesalahan=?,diubah_pada=UTC_TIMESTAMP()",[$pesan])){
        $audit('abaikan_mulai_qris_kosong_karena_batal','pemenuhan',$id);
        Respons::fail(409,'Tugas pemenuhan sudah dibatalkan atau statusnya berubah saat bot sedang memproses.');
      }
      Respons::fail(422,$pesan);
    }
    $status=$isQris?'menunggu_pembayaran':'menunggu_hasil';
    // Do not mirror a supplier conversation into the operator UI. Only a
    // neutral state and a QRIS image (when present) cross this boundary.
    $hasil=[
      'pesan'=>$isQris?'QRIS sudah diterima dan siap dipindai dari web. Lakukan pembayaran lalu tekan Cek hasil supplier.':'Agent menerima respons awal dan sedang menunggu hasil produk.',
      'diperbarui_pada'=>$reply['tanggal']??gmdate('c'),
      'qris_msg_id'=>!empty($qris['pesan_id'])?(int)$qris['pesan_id']:null,
      'qris_waktu'=>$reply['waktu_dibuat']??($reply['tanggal']??gmdate('c')),
    ];
    $qrisNominal=$qris['nominal']??($harga?:null);$qrisExp=$qris['kedaluwarsa']??null;
    if(!simpanPembaruanPemenuhanDariStatus($db,$id,['diproses_bot'],"status=?,harga_supplier=?,qris_base64=?,qris_nominal=?,qris_kedaluwarsa=?,hasil_pemenuhan=?,diubah_pada=UTC_TIMESTAMP()",[$status,$harga?:null,$isQris?$qrisImg:null,$qrisNominal,$qrisExp,$json($hasil)])){
      $audit('abaikan_mulai_karena_batal','pemenuhan',$id,['status_bot'=>$status]);
      Respons::fail(409,'Tugas pemenuhan sudah dibatalkan oleh admin/operator saat bot sedang memproses pesanan.');
    }
    $audit('mulai_bot','pemenuhan',$id,['status'=>$status]);Respons::ok(['status'=>$status,'qris_base64'=>$isQris?$qrisImg:null,'qris_nominal'=>$qrisNominal,'qris_kedaluwarsa'=>$qrisExp,'harga_supplier'=>$harga?:null]);
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/ulangi$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];
    $q=$db->prepare("UPDATE pemenuhan SET status='draft',qris_base64=NULL,qris_nominal=NULL,qris_kedaluwarsa=NULL,pesan_kesalahan=NULL,hasil_pemenuhan=NULL,diubah_pada=UTC_TIMESTAMP() WHERE id=? AND status IN ('menunggu_pembayaran','perlu_perhatian','harga_tersedia')");
    $q->execute([$id]);
    if(!$q->rowCount()) Respons::fail(422,'Tugas tidak dapat direset pada status saat ini.');
    $audit('ulangi','pemenuhan',$id);
    Respons::ok(['status'=>'draft'],'Tugas pemenuhan dikembalikan ke status siap cek harga.');
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/batal$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];
    $alasan=mb_substr(trim((string)($body['alasan']??'Dibatalkan dari web oleh admin/operator.')),0,500);
    $db->beginTransaction();
    try {
      $q=$db->prepare("SELECT x.*, s.username_bot, ks.username_bot AS kon_username_bot FROM pemenuhan x LEFT JOIN produk_supplier_bot s ON s.id=x.supplier_bot_id LEFT JOIN konektor_supplier ks ON ks.id=s.konektor_id WHERE x.id=? FOR UPDATE");
      $q->execute([$id]);
      $job=$q->fetch();
      if(!$job || !in_array((string)$job['status'],['draft','cek_harga','harga_tersedia','diproses_bot','menunggu_pembayaran','menunggu_hasil','perlu_perhatian'],true)){
        $db->rollBack();
        Respons::fail(422,'Tugas pemenuhan tidak ditemukan atau sudah selesai/dibatalkan.');
      }
      // Tetapkan status 'dibatalkan' terlebih dahulu di dalam transaksi sebelum menghubungi worker agar respon bot yang terlambat tidak menghidupkan kembali tugas ini.
      $db->prepare("UPDATE pemenuhan SET status='dibatalkan',qris_base64=NULL,pesan_kesalahan=?,diproses_oleh=?,diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$alasan?:null,(int)$u['id'],$id]);
      $audit('batal','pemenuhan',$id,['alasan'=>$alasan]);
      $db->commit();
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }
    $botTarget=$job['kon_username_bot']?:$job['username_bot']??'';
    if(($job['mode']??'')==='telegram' && $botTarget!==''){
      panggilWorkerTelegram('/api/batal-pesanan-bot',['username_bot'=>$botTarget,'timeout_detik'=>10],14);
    }
    Respons::ok(['status'=>'dibatalkan'],'Tugas pemenuhan berhasil dibatalkan.');
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/cek-hasil$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];
    $q=$db->prepare("SELECT x.*,s.username_bot,s.alur_json,ks.username_bot kon_username_bot,ks.tombol_cek_status kon_tombol_cek_status FROM pemenuhan x JOIN produk_supplier_bot s ON (x.supplier_bot_id IS NOT NULL AND s.id=x.supplier_bot_id) OR (x.supplier_bot_id IS NULL AND s.produk_id=x.produk_id AND s.aktif=1) LEFT JOIN konektor_supplier ks ON ks.id=s.konektor_id WHERE x.id=? AND x.status='menunggu_pembayaran' ORDER BY s.id ASC LIMIT 1");
    $q->execute([$id]);$job=$q->fetch();if(!$job)Respons::fail(422,'Tugas tidak menunggu hasil pembayaran atau konektor tidak tersedia.');
    $alur=$decode($job['alur_json']??null);
    $prevHasil=$decode($job['hasil_pemenuhan']??null);
    $setelahPesanId=!empty($prevHasil['qris_msg_id'])?(int)$prevHasil['qris_msg_id']:null;
    $setelahWaktu=(string)($prevHasil['qris_waktu']??(!empty($job['diubah_pada'])?gmdate('c',strtotime($job['diubah_pada'].' UTC')):''));
    $resW=panggilWorkerTelegram('/api/cek-status-pesanan',[
      'username_bot'=>$job['kon_username_bot']?:$job['username_bot'],
      'tombol_cek_status'=>$alur['tombol_cek_status']??$job['kon_tombol_cek_status']??'Cek Status',
      'setelah_pesan_id'=>$setelahPesanId,
      'setelah_waktu'=>$setelahWaktu!==''?$setelahWaktu:null,
      'timeout_detik'=>25,
    ],40);
    $reply=$resW['data'];
    if(!$resW['ok'])Respons::fail(($resW['code']>=400 && $resW['code']<500) ? $resW['code'] : 502, mb_substr($resW['error']?:($reply['detail']??$reply['pesan']??'Gagal membaca pesan balasan bot supplier.'),0,500));
    if(empty($reply['berhasil']))Respons::fail(422,mb_substr($reply['pesan']??$reply['detail']??'Bot supplier belum mengirim pesan hasil setelah QRIS.',0,500));
    $hasil=(string)($reply['teks_produk_mentah']??'');if($hasil===''||preg_match('/(input tidak valid|batal untuk kembali|menunggu pembayaran|belum dibayar|jangan spam)/i',$hasil))Respons::fail(422,'Hasil produk yang valid belum tersedia dari supplier. Pastikan QRIS sudah dibayar lalu coba lagi.');
    if(!simpanPembaruanPemenuhanDariStatus($db,$id,['menunggu_pembayaran'],"status='hasil_tersedia',hasil_pemenuhan=?,diproses_oleh=?,diubah_pada=UTC_TIMESTAMP()",[$json(['pesan'=>$hasil,'diperbarui_pada'=>$reply['waktu_cek']??gmdate('c')]),(int)$u['id']])){
      Respons::fail(409,'Tugas pemenuhan sudah dibatalkan atau statusnya berubah saat memeriksa hasil.');
    }
    $audit('cek_hasil_supplier','pemenuhan',$id);Respons::ok(['status'=>'hasil_tersedia']);
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/hasil$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];$hasil=trim((string)($body['hasil']??''));if($hasil===''||mb_strlen($hasil)>12000)Respons::fail(422,'Hasil pemenuhan wajib diisi dan maksimal 12.000 karakter.');$q=$db->prepare("UPDATE pemenuhan SET hasil_pemenuhan=?,status='hasil_tersedia',diproses_oleh=?,pesan_kesalahan=NULL,diubah_pada=UTC_TIMESTAMP() WHERE id=? AND status IN ('draft','menunggu_hasil','menunggu_pembayaran','perlu_perhatian')");$q->execute([$json(['pesan'=>$hasil,'diperbarui_pada'=>gmdate('c')]),(int)$u['id'],$id]);if(!$q->rowCount())Respons::fail(422,'Tugas tidak dapat diperbarui pada status saat ini.');$audit('simpan_hasil','pemenuhan',$id);Respons::ok();
  }
  if (preg_match('#^/api/pemenuhan/(\d+)/selesai$#',$path,$m) && $method==='POST') {
    $id=(int)$m[1];$q=$db->prepare("UPDATE pemenuhan SET status='selesai',selesai_pada=UTC_TIMESTAMP(),diubah_pada=UTC_TIMESTAMP() WHERE id=? AND status='hasil_tersedia'");$q->execute([$id]);if(!$q->rowCount())Respons::fail(422,'Hanya tugas dengan hasil tersedia yang dapat diselesaikan.');$audit('selesai','pemenuhan',$id);Respons::ok();
  }
   if($path==='/api/telegram/status'&&$method==='GET'){
    Autentikasi::requireRole(['pemilik','admin']);
    if (session_status() === PHP_SESSION_ACTIVE) {
      session_write_close();
    }
    $resW = panggilWorkerHttp('GET', '/api/status', null, 12, 6, 1);
    if(!$resW['ok']){
      $errMsg = trim((string)($resW['error'] ?? ''));
      if ($errMsg === '' && ($resW['code'] ?? 0) >= 400) {
        $detail = trim((string)($resW['data']['detail'] ?? $resW['data']['pesan'] ?? ''));
        $errMsg = $detail !== ''
          ? "Worker Telegram mengembalikan HTTP {$resW['code']}: {$detail}"
          : "Worker Telegram mengembalikan HTTP {$resW['code']}.";
      }
      Respons::ok([
        'status'=>'offline',
        'terhubung'=>false,
        'pengguna'=>null,
        'qr_base64'=>null,
        'pesan'=>$errMsg !== '' ? $errMsg : 'Layanan worker Telegram belum aktif atau tidak dapat dijangkau.',
      ]);
    }
    Respons::ok($resW['data']?:['status'=>'offline','terhubung'=>false,'pengguna'=>null,'qr_base64'=>null,'pesan'=>'Gagal membaca status Telegram.']);
  }
  if($path==='/api/telegram/logout'&&$method==='POST'){
    Autentikasi::requireRole(['pemilik','admin']);
    $resW = panggilWorkerHttp('POST', '/api/logout', null, 8, 5);
    if($resW['code']>=400 && $resW['code']<500){Respons::fail($resW['code'], $resW['data']['detail'] ?? $resW['data']['pesan'] ?? 'Operasi Telegram sedang berjalan. Coba beberapa saat lagi.');}
    if($resW['error'] || $resW['code'] === 0 || $resW['code'] >= 500){Respons::fail(502,'Gagal menghubungi worker Telegram untuk reset sesi.');}
    $audit('logout','telegram',0,['keterangan'=>'Sesi Telegram direset']);
    Respons::ok($resW['data']?:['berhasil'=>true]);
  }
  if($path==='/api/telegram/kirim'&&$method==='POST'){
    Autentikasi::requireRole(['pemilik','admin']);
    if (session_status() === PHP_SESSION_ACTIVE) {
      session_write_close();
    }
    $resW = panggilWorkerHttp('POST', '/api/kirim-perintah', $body, 45, 5);
    if($resW['error'] || $resW['code'] === 0){Respons::fail(502,'Koneksi ke worker Telegram gagal atau waktu tunggu habis: '.($resW['error'] ?: 'tidak ada respons'));}
    if($resW['code']>=400){Respons::fail($resW['code'],$resW['data']['detail']??'Perintah Telegram gagal diproses.');}
    Respons::ok($resW['data']?:['berhasil'=>true]);
  }

  // ==================== ROUTE KONEKTOR SUPPLIER TERPUSAT & AGENT LEARNER ====================
  if ($path === '/api/konektor-supplier' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $rows = $db->query('SELECT ks.*, COUNT(s.id) AS jumlah_varian, SUM(CASE WHEN s.aktif = 1 THEN 1 ELSE 0 END) AS varian_aktif FROM konektor_supplier ks LEFT JOIN produk_supplier_bot s ON s.konektor_id = ks.id GROUP BY ks.id ORDER BY ks.id ASC')->fetchAll();
    $prodsAll = $db->query("SELECT id, nama, kode, opsi_durasi, deskripsi, internal_canva FROM produk WHERE status = 'aktif' ORDER BY id ASC")->fetchAll();
    $mapsAll = $db->query('SELECT s.id, s.konektor_id, s.produk_id, p.nama AS produk_nama, p.kode AS produk_kode, s.tombol_pilihan, s.label_produk_wajib, s.kata_kunci_tolak, s.kode_sku_bot, s.batas_harga_maks, s.harga_terakhir, s.stok_status, s.prioritas, s.aktif, s.alur_json FROM produk_supplier_bot s JOIN produk p ON p.id = s.produk_id ORDER BY s.prioritas ASC, s.id ASC')->fetchAll();
    $mapsByKon = [];
    foreach ($mapsAll as $mp) {
      $mapsByKon[(int)$mp['konektor_id']][] = $mp;
    }
    foreach ($rows as &$r) {
      $konId = (int)$r['id'];
      $r['langkah_setelah_bayar'] = $decode($r['langkah_setelah_bayar'] ?? null);
      $snap = $decode($r['katalog_terakhir_json'] ?? null);
      if (!empty($snap['item_katalog']) && is_array($snap['item_katalog'])) {
        $snap['item_katalog'] = enrichItemsDenganSaranProduk($db, $snap['item_katalog'], $konId, $decode, $prodsAll, $mapsByKon[$konId] ?? []);
      }
      $r['katalog_terakhir'] = $snap;
      $r['alur_teruji'] = is_array($snap['pengaturan_teruji'] ?? null) ? $snap['pengaturan_teruji'] : null;
      $r['layanan_siap_qris'] = apakahKonektorPunyaAlurQrisTeruji($db, $r, $decode);
      $r['jeda_bawaan'] = (float)($snap['pengaturan_teruji']['jeda_antar_aksi'] ?? 3.5);
      $varianList = [];
      foreach (($mapsByKon[$konId] ?? []) as $mp) {
        $alurMp = $decode($mp['alur_json'] ?? null);
        $varianList[] = [
          'id' => (int)$mp['id'],
          'produk_id' => (int)$mp['produk_id'],
          'produk_nama' => (string)$mp['produk_nama'],
          'produk_kode' => (string)$mp['produk_kode'],
          'tombol_pilihan' => (string)($mp['tombol_pilihan'] ?? ''),
          'label_produk_wajib' => (string)($mp['label_produk_wajib'] ?? ''),
          'kata_kunci_tolak' => (string)($mp['kata_kunci_tolak'] ?? $alurMp['kata_kunci_tolak'] ?? ''),
          'kode_sku_bot' => (string)($mp['kode_sku_bot'] ?? ''),
          'batas_harga_maks' => $mp['batas_harga_maks'] !== null ? (float)$mp['batas_harga_maks'] : null,
          'harga_terakhir' => (float)($mp['harga_terakhir'] ?? 0),
          'stok_status' => (string)($mp['stok_status'] ?? 'belum_dicek'),
          'aktif' => (int)$mp['aktif'] === 1,
          'kategori' => (string)($alurMp['kategori'] ?? ''),
          'pilihan_produk' => (string)($alurMp['produk'] ?? $alurMp['pilihan_produk'] ?? $mp['tombol_pilihan'] ?? ''),
          'jeda_antar_aksi' => (float)($alurMp['jeda_antar_aksi'] ?? $r['jeda_bawaan']),
          'teruji_qris' => !empty($alurMp['teruji_qris']),
        ];
      }
      $r['varian_terpasang'] = $varianList;
      unset($r['katalog_terakhir_json']);
    }
    unset($r);
    Respons::ok($rows);
  }

  if ($path === '/api/rekomendasi-tipe-supplier' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $rekom = kumpulkanRekomendasiTipe($db, $decode);
    Respons::ok(['rekomendasi' => $rekom]);
  }

  if ($path === '/api/produk/buat-tipe-cepat' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $nama = trim((string)($body['nama'] ?? ''));
    $tipeLabel = trim((string)($body['tipe_label'] ?? ''));
    $opsiDurasi = trim((string)($body['opsi_durasi'] ?? $tipeLabel));
    $templateId = (int)($body['template_produk_id'] ?? 0);
    if ($nama === '' || $tipeLabel === '') {
      Respons::fail(422, 'Nama produk induk dan nama tipe/durasi wajib diisi.');
    }

    $tpl = null;
    if ($templateId > 0) {
      $tq = $db->prepare('SELECT * FROM produk WHERE id = ? LIMIT 1');
      $tq->execute([$templateId]);
      $tpl = $tq->fetch() ?: null;
    }
    if (!$tpl) {
      $tq = $db->prepare('SELECT * FROM produk WHERE LOWER(TRIM(nama)) = LOWER(?) ORDER BY id ASC LIMIT 1');
      $tq->execute([$nama]);
      $tpl = $tq->fetch() ?: null;
    }

    $durInfo = ekstrakInfoDurasiTipe($tipeLabel);
    $suffix = $durInfo['kode_suffix'] ?? (preg_replace('/[^A-Z0-9]+/', '', strtoupper($tipeLabel)) ?: 'VAR');
    $kodeInput = strtoupper(trim((string)($body['kode'] ?? '')));
    if ($kodeInput !== '' && preg_match('/^[A-Z0-9_-]{2,60}$/', $kodeInput)) {
      $chkK = $db->prepare('SELECT id FROM produk WHERE kode = ? LIMIT 1');
      $chkK->execute([$kodeInput]);
      $code = $chkK->fetchColumn() ? buatKodeVarianUnik($db, $nama, $suffix) : $kodeInput;
    } else {
      $code = buatKodeVarianUnik($db, $nama, $suffix);
    }

    $botsToLink = is_array($body['hubungkan_bots'] ?? null) ? $body['hubungkan_bots'] : [];
    $hargaBotMin = 0.0;
    foreach ($botsToLink as $bt) {
      $hb = (float)($bt['harga'] ?? $bt['harga_terakhir'] ?? 0);
      if ($hb > 0 && ($hargaBotMin <= 0 || $hb < $hargaBotMin)) $hargaBotMin = $hb;
    }

    $hargaModal = isset($body['harga_modal_default']) && (float)$body['harga_modal_default'] > 0
      ? (float)$body['harga_modal_default']
      : ($hargaBotMin > 0 ? $hargaBotMin : (float)($tpl['harga_modal_default'] ?? 0));
    $hargaJual = isset($body['harga_jual_default']) && (float)$body['harga_jual_default'] > 0
      ? (float)$body['harga_jual_default']
      : 0.0;

    $jenis = (string)($body['jenis'] ?? ($tpl['jenis'] ?? 'stok_unit'));
    if (!in_array($jenis, ['stok_unit', 'lisensi', 'undangan', 'layanan'], true)) $jenis = 'stok_unit';

    $permit = $tpl['izin_pengalihan'] ?? 'belum_dipastikan';
    if ($permit === 'terverifikasi' && $u['peran'] !== 'pemilik') $permit = 'belum_dipastikan';

    $kolomKustom = $tpl ? $decode($tpl['kolom_kustom'] ?? null) : [];
    $alurStatus = $tpl ? ($decode($tpl['alur_status'] ?? null) ?: ['menunggu', 'diproses', 'selesai']) : ['menunggu', 'diproses', 'selesai'];
    $deskripsi = trim((string)($body['deskripsi'] ?? '')) ?: "Varian {$tipeLabel} · {$nama}";
    $durList = [$opsiDurasi ?: strtolower($tipeLabel)];

    $ins = $db->prepare('INSERT INTO produk(kategori_id, nama, kode, deskripsi, jenis, harga_modal_default, harga_jual_default, bukti_izin, memerlukan_durasi, opsi_durasi, kolom_kustom, alur_status, izin_pengalihan, sumber_perolehan, dibuat_oleh) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $ins->execute([
      $tpl['kategori_id'] ?? null,
      $nama,
      $code,
      $deskripsi,
      $jenis,
      $hargaModal,
      $hargaJual,
      $tpl['bukti_izin'] ?? null,
      1,
      $json($durList),
      $json($kolomKustom),
      $json($alurStatus),
      $permit,
      $tpl['sumber_perolehan'] ?? null,
      $u['id'],
    ]);
    $newProdId = (int)$db->lastInsertId();

    $linkedCount = 0;
    if (!empty($botsToLink)) {
      $kq = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
      foreach ($botsToLink as $bt) {
        $konId = (int)($bt['konektor_id'] ?? 0);
        if ($konId <= 0) continue;
        $kq->execute([$konId]);
        $kon = $kq->fetch();
        if (!$kon) continue;
        $itemBind = [
          'produk_id' => $newProdId,
          'nomor_pilihan' => $bt['nomor'] ?? $bt['nomor_pilihan'] ?? '',
          'kategori' => $bt['kategori'] ?? '',
          'label_produk_wajib' => $bt['nama_item_bot'] ?? $bt['label_produk_wajib'] ?? $nama,
          'harga_terakhir' => $bt['harga'] ?? $bt['harga_terakhir'] ?? 0,
          'stok_status' => $bt['stok'] ?? $bt['stok_status'] ?? 'belum_dicek',
        ];
        if (pasangkanMappingSupplier($db, $kon, $itemBind, $json, $decode)) {
          $linkedCount++;
        }
      }
    }

    $pq = $db->prepare('SELECT p.*, k.nama kategori FROM produk p LEFT JOIN kategori_produk k ON k.id = p.kategori_id WHERE p.id = ?');
    $pq->execute([$newProdId]);
    $createdProd = $pq->fetch() ?: ['id' => $newProdId, 'nama' => $nama, 'kode' => $code];
    $createdProd['opsi_durasi'] = $decode($createdProd['opsi_durasi'] ?? null);
    $createdProd['kolom_kustom'] = $decode($createdProd['kolom_kustom'] ?? null);
    $createdProd['alur_status'] = $decode($createdProd['alur_status'] ?? null);

    $audit('buat_tipe_cepat', 'produk', $newProdId, ['nama' => $nama, 'kode' => $code, 'tipe' => $tipeLabel, 'bot_terhubung' => $linkedCount]);
    Respons::created([
      'id' => $newProdId,
      'produk' => $createdProd,
      'bot_terhubung' => $linkedCount,
    ], "Tipe '{$nama} · {$tipeLabel}' ({$code}) berhasil dibuat" . ($linkedCount > 0 ? " & terhubung ke {$linkedCount} bot supplier." : '.'));
  }

  if ($path === '/api/konektor-supplier' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $nama = trim((string)($body['nama_supplier'] ?? ''));
    $bot = normalisasiUsernameBot((string)($body['username_bot'] ?? ''));
    $dialek = trim((string)($body['dialek'] ?? 'otomatis')) ?: 'otomatis';
    $perintah = trim((string)($body['perintah_awal'] ?? '/start')) ?: '/start';
    $tombolKat = trim((string)($body['tombol_katalog'] ?? '')) ?: null;
    $jumlah = trim((string)($body['jumlah_bawaan'] ?? '1x')) ?: '1x';
    $metode = trim((string)($body['metode_bayar_bawaan'] ?? 'QRIS')) ?: 'QRIS';
    $setelah = is_array($body['langkah_setelah_bayar'] ?? null) ? $body['langkah_setelah_bayar'] : ['Lewati'];
    $tombolStatus = trim((string)($body['tombol_cek_status'] ?? 'Cek Status')) ?: 'Cek Status';
    if ($nama === '' || $bot === '') Respons::fail(422, 'Nama supplier dan username bot wajib diisi.');
    if (!in_array($dialek, ['otomatis','list_paginated','reply_kategori','inline_tombol','perintah_teks'], true)) $dialek = 'otomatis';
    $q = $db->prepare('INSERT INTO konektor_supplier (nama_supplier, username_bot, dialek, perintah_awal, tombol_katalog, jumlah_bawaan, metode_bayar_bawaan, langkah_setelah_bayar, tombol_cek_status, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)');
    $q->execute([$nama, $bot, $dialek, $perintah, $tombolKat, $jumlah, $metode, $json($setelah), $tombolStatus]);
    $id = (int)$db->lastInsertId();
    $audit('buat', 'konektor_supplier', $id, ['nama' => $nama, 'bot' => $bot]);
    Respons::created(['id' => $id]);
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)$#', $path, $m) && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $nama = trim((string)($body['nama_supplier'] ?? ''));
    $bot = normalisasiUsernameBot((string)($body['username_bot'] ?? ''));
    $dialek = trim((string)($body['dialek'] ?? 'otomatis')) ?: 'otomatis';
    $perintah = trim((string)($body['perintah_awal'] ?? '/start')) ?: '/start';
    $tombolKat = trim((string)($body['tombol_katalog'] ?? '')) ?: null;
    $jumlah = trim((string)($body['jumlah_bawaan'] ?? '1x')) ?: '1x';
    $metode = trim((string)($body['metode_bayar_bawaan'] ?? 'QRIS')) ?: 'QRIS';
    $setelah = is_array($body['langkah_setelah_bayar'] ?? null) ? $body['langkah_setelah_bayar'] : ['Lewati'];
    $tombolStatus = trim((string)($body['tombol_cek_status'] ?? 'Cek Status')) ?: 'Cek Status';
    $aktif = isset($body['aktif']) ? (int)$body['aktif'] : 1;
    if ($nama === '' || $bot === '') Respons::fail(422, 'Nama supplier dan username bot wajib diisi.');
    if (!in_array($dialek, ['otomatis','list_paginated','reply_kategori','inline_tombol','perintah_teks'], true)) $dialek = 'otomatis';
    $db->prepare('UPDATE konektor_supplier SET nama_supplier=?, username_bot=?, dialek=?, perintah_awal=?, tombol_katalog=?, jumlah_bawaan=?, metode_bayar_bawaan=?, langkah_setelah_bayar=?, tombol_cek_status=?, aktif=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?')
       ->execute([$nama, $bot, $dialek, $perintah, $tombolKat, $jumlah, $metode, $json($setelah), $tombolStatus, $aktif, $id]);
    $db->prepare('UPDATE produk_supplier_bot SET nama_supplier=?, username_bot=?, perintah_cek=?, diubah_pada=UTC_TIMESTAMP() WHERE konektor_id=?')
       ->execute([$nama, $bot, $perintah, $id]);
    $audit('ubah', 'konektor_supplier', $id, ['nama' => $nama]);
    Respons::ok([], 'Konektor supplier berhasil diperbarui.');
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)$#', $path, $m) && $method === 'DELETE') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $db->prepare('DELETE FROM konektor_supplier WHERE id = ?')->execute([$id]);
    $audit('hapus', 'konektor_supplier', $id);
    Respons::ok([], 'Konektor supplier berhasil dihapus.');
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)/uji-checkout$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $qKon = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
    $qKon->execute([$id]);
    $kon = $qKon->fetch();
    if (!$kon) Respons::fail(404, 'Konektor supplier tidak ditemukan.');

    $snapKon = $decode($kon['katalog_terakhir_json'] ?? null);
    $cfgBase = [
      'username_bot' => (string)$kon['username_bot'],
      'perintah_awal' => (string)($kon['perintah_awal'] ?: '/start'),
      'dialek' => (string)($kon['dialek'] ?: 'otomatis'),
      'tombol_produk' => (string)($kon['tombol_katalog'] ?? ''),
      'kategori' => '',
      'pilihan_produk' => '',
      'label_produk_wajib' => '',
      'kata_kunci_tolak' => '',
      'kode_sku' => '',
      'batas_harga_maks' => null,
      'jumlah' => (string)($kon['jumlah_bawaan'] ?: '1x'),
      'metode_pembayaran' => (string)($kon['metode_bayar_bawaan'] ?: 'QRIS 1'),
      'setelah_pembayaran' => $decode($kon['langkah_setelah_bayar'] ?? null) ?: ['Lewati'],
      'jeda_antar_aksi' => max(3.0, min(8.0, (float)($snapKon['pengaturan_teruji']['jeda_antar_aksi'] ?? 3.5))),
    ];

    $produkBotId = (int)($body['produk_bot_id'] ?? 0);
    if ($produkBotId > 0) {
      $qBot = $db->prepare('SELECT s.*, ks.nama_supplier kon_nama_supplier, ks.username_bot kon_username_bot, ks.dialek kon_dialek, ks.perintah_awal kon_perintah_awal, ks.tombol_katalog kon_tombol_katalog, ks.jumlah_bawaan kon_jumlah_bawaan, ks.metode_bayar_bawaan kon_metode_bayar, ks.langkah_setelah_bayar kon_setelah_bayar, ks.tombol_cek_status kon_tombol_cek_status, ks.katalog_terakhir_json kon_katalog_json FROM produk_supplier_bot s LEFT JOIN konektor_supplier ks ON ks.id = s.konektor_id WHERE s.id = ? AND s.konektor_id = ? LIMIT 1');
      $qBot->execute([$produkBotId, $id]);
      if ($rowBot = $qBot->fetch()) {
        $cfgBase = gabungConfigSupplier($rowBot, $decode);
      }
    }

    $str = static fn(string $key, string $fallback): string => array_key_exists($key, $body) ? trim((string)$body[$key]) : $fallback;
    $pilihan = $str('pilihan_produk', $cfgBase['pilihan_produk']);
    $labelWajib = $str('label_produk_wajib', $cfgBase['label_produk_wajib']);
    $kodeSku = $str('kode_sku', $cfgBase['kode_sku']);
    if ($pilihan === '' && $labelWajib === '' && $kodeSku === '') {
      Respons::fail(422, 'Isi minimal Nomor/Pilihan Produk, Label Produk Target, atau Kode SKU untuk menguji checkout sampai QRIS.');
    }

    // Bila katalog sudah dipelajari, target uji harus berasal dari snapshot bot.
    // Ini mencegah admin mengirim nomor, label, atau SKU tebakan ke bot supplier baru.
    $knownItems = is_array($snapKon['item_katalog'] ?? null) ? $snapKon['item_katalog'] : [];
    if (!empty($knownItems)) {
      $normTarget = static fn($value): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$value) ?? ''));
      $targetValid = false;
      foreach ($knownItems as $knownItem) {
        if (!is_array($knownItem)) continue;
        $knownChoice = $normTarget($knownItem['pilihan'] ?? $knownItem['nomor'] ?? '');
        $knownLabel = $normTarget($knownItem['nama'] ?? '');
        $knownSku = $normTarget($knownItem['kode_sku'] ?? '');
        if (($pilihan !== '' && $normTarget($pilihan) === $knownChoice)
          || ($labelWajib !== '' && $normTarget($labelWajib) === $knownLabel)
          || ($kodeSku !== '' && $knownSku !== '' && $normTarget($kodeSku) === $knownSku)) {
          $targetValid = true;
          break;
        }
      }
      if (!$targetValid) {
        Respons::fail(422, 'Target uji tidak ditemukan pada katalog bot terakhir. Pelajari ulang bot lalu pilih varian yang terdeteksi.');
      }
    }

    $setelahBayar = is_array($body['langkah_setelah_pembayaran'] ?? null)
      ? array_values(array_filter(array_map(static fn($x) => trim((string)$x), $body['langkah_setelah_pembayaran'])))
      : $cfgBase['setelah_pembayaran'];
    $jeda = isset($body['jeda_antar_aksi'])
      ? max(3.0, min(8.0, (float)$body['jeda_antar_aksi']))
      : (float)($cfgBase['jeda_antar_aksi'] ?? 3.5);
    $timeout = isset($body['timeout_detik']) ? max(15, min(120, (int)$body['timeout_detik'])) : 55;
    $batasHarga = isset($body['batas_harga_maks']) && (float)$body['batas_harga_maks'] > 0 ? (float)$body['batas_harga_maks'] : $cfgBase['batas_harga_maks'];

    $payload = [
      'username_bot' => $cfgBase['username_bot'],
      'perintah_awal' => $str('perintah_awal', $cfgBase['perintah_awal']) ?: '/start',
      'dialek' => $str('dialek', $cfgBase['dialek']) ?: 'otomatis',
      'tombol_produk' => $str('tombol_produk', $cfgBase['tombol_produk']),
      'kategori' => $str('kategori', $cfgBase['kategori']),
      'pilihan_produk' => $pilihan,
      'label_produk_wajib' => $labelWajib,
      'kata_kunci_tolak' => $str('kata_kunci_tolak', $cfgBase['kata_kunci_tolak']),
      'kode_sku' => $kodeSku,
      'batas_harga_maks' => $batasHarga,
      'jumlah' => $str('jumlah', $cfgBase['jumlah']) ?: '1x',
      'metode_pembayaran' => $str('metode_pembayaran', $cfgBase['metode_pembayaran']) ?: 'QRIS 1',
      'langkah_setelah_pembayaran' => $setelahBayar ?: ['Lewati'],
      'timeout_detik' => $timeout,
      'jeda_antar_aksi' => $jeda,
    ];

    $resW = panggilWorkerTelegram('/api/buat-pesanan-qris', $payload, 150);
    if ($resW['code'] === 0) {
      Respons::fail(502, $resW['error'] ?: 'Worker Telegram tidak merespons. Pastikan daemon worker aktif.');
    }
    $reply = $resW['data'];
    $qris = $reply['qris'] ?? [];
    $qrisImg = $qris['gambar_base64'] ?? $reply['media_base64'] ?? null;
    $siapBayar = $resW['ok'] && !empty($reply['berhasil']) && !empty($qrisImg);
    $pesanHasil = $siapBayar
      ? 'QRIS berhasil dimunculkan dan bot siap dibayar.'
      : (string)($reply['detail'] ?? $reply['pesan'] ?? $resW['error'] ?? 'Bot belum memunculkan gambar QRIS pada langkah checkout ini.');

    $alurTersimpan = false;
    $alurTerujiSaved = null;
    if ($siapBayar && !empty($body['simpan_otomatis'])) {
      $pilihanFinal = trim((string)($reply['pilihan_produk'] ?? $pilihan)) ?: $pilihan;
      $alurTerujiSaved = simpanAlurTerujiKonektor($db, $id, $kon, [
        'produk_bot_id' => $produkBotId,
        'dialek' => $payload['dialek'],
        'perintah_awal' => $payload['perintah_awal'],
        'tombol_produk' => $payload['tombol_produk'],
        'kategori' => $payload['kategori'],
        'pilihan_produk' => $pilihanFinal,
        'label_produk_wajib' => $labelWajib,
        'kata_kunci_tolak' => $payload['kata_kunci_tolak'],
        'kode_sku' => $kodeSku,
        'jumlah' => $payload['jumlah'],
        'metode_pembayaran' => $payload['metode_pembayaran'],
        'langkah_setelah_pembayaran' => $payload['langkah_setelah_pembayaran'],
        'batas_harga_maks' => $batasHarga,
        'jeda_antar_aksi' => $jeda,
        'langkah_checkout' => $reply['langkah_checkout'] ?? [],
      ], $decode, $json);
      $alurTersimpan = true;
      $pesanHasil .= ' Alur & jeda teruji otomatis tersimpan untuk Agent.';
    }

    $audit('uji_checkout', 'konektor_supplier', $id, [
      'siap_bayar' => $siapBayar,
      'alur_tersimpan' => $alurTersimpan,
      'pilihan_produk' => $reply['pilihan_produk'] ?? $pilihan,
      'nominal' => $qris['nominal'] ?? null,
    ]);

    Respons::ok([
      'berhasil' => $siapBayar,
      'siap_bayar' => $siapBayar,
      'alur_tersimpan' => $alurTersimpan,
      'alur_teruji' => $alurTerujiSaved,
      'pesan' => $pesanHasil,
      'status' => $reply['status'] ?? ($siapBayar ? 'menunggu_pembayaran' : 'perlu_penyesuaian'),
      'pilihan_produk' => $reply['pilihan_produk'] ?? $pilihan,
      'teks_balasan' => $reply['teks_balasan'] ?? '',
      'langkah_checkout' => $reply['langkah_checkout'] ?? [],
      'qris' => $qrisImg ? [
        'gambar_base64' => $qrisImg,
        'nominal' => $qris['nominal'] ?? null,
        'kedaluwarsa' => $qris['kedaluwarsa'] ?? null,
        'referensi' => $qris['referensi'] ?? null,
        'pesan_id' => $qris['pesan_id'] ?? null,
      ] : null,
      'waktu_dibuat' => $reply['waktu_dibuat'] ?? gmdate('c'),
    ]);
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)/simpan-alur$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $jejakUji = $body['langkah_checkout'] ?? null;
    if (!is_array($jejakUji) || count($jejakUji) < 1) {
      Respons::fail(422, 'Alur hanya dapat disimpan setelah uji checkout berhasil dan jejak langkah bot tersedia.');
    }
    $qKon = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
    $qKon->execute([$id]);
    $kon = $qKon->fetch();
    if (!$kon) Respons::fail(404, 'Konektor supplier tidak ditemukan.');
    $savedMeta = simpanAlurTerujiKonektor($db, $id, $kon, $body, $decode, $json);
    $audit('simpan_alur_teruji', 'konektor_supplier', $id, [
      'produk_bot_id' => (int)($body['produk_bot_id'] ?? 0),
      'jeda_antar_aksi' => $savedMeta['jeda_antar_aksi'],
      'dialek' => $savedMeta['dialek'],
    ]);
    Respons::ok([
      'alur_tersimpan' => true,
      'alur_teruji' => $savedMeta,
    ], 'Alur & jeda uji QRIS berhasil disimpan ke pengaturan Agent.');
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)/batal-uji$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $qKon = $db->prepare('SELECT id, username_bot FROM konektor_supplier WHERE id = ? LIMIT 1');
    $qKon->execute([$id]);
    $kon = $qKon->fetch();
    if (!$kon) Respons::fail(404, 'Konektor supplier tidak ditemukan.');
    $resW = panggilWorkerTelegram('/api/batal-pesanan-bot', ['username_bot' => $kon['username_bot'], 'timeout_detik' => 12], 18);
    if (!$resW['ok']) {
      Respons::fail(502, $resW['error'] ?: ($resW['data']['detail'] ?? 'Gagal mengirim perintah batal ke bot supplier.'));
    }
    $audit('batal_uji', 'konektor_supplier', $id);
    Respons::ok($resW['data'], 'Sesi uji coba pada bot supplier sudah dibatalkan.');
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)/pelajari$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $q = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
    $q->execute([$id]);
    $kon = $q->fetch();
    if (!$kon) Respons::fail(404, 'Konektor supplier tidak ditemukan.');

    $payload = [
      'username_bot' => $kon['username_bot'],
      'perintah_awal' => trim((string)($body['perintah_awal'] ?? $kon['perintah_awal'])) ?: '/start',
      'tombol_katalog' => trim((string)($body['tombol_katalog'] ?? $kon['tombol_katalog'] ?? '')) ?: null,
      'kategori' => trim((string)($body['kategori'] ?? '')) ?: null,
      'max_halaman' => max(1, min(10, (int)($body['max_halaman'] ?? 6))),
      'timeout_detik' => 40,
    ];
    @set_time_limit(130);
    $resW = panggilWorkerTelegram('/api/pelajari-bot', $payload, 105);
    if (!$resW['ok'] || empty($resW['data']['berhasil'])) {
      Respons::fail(502, $resW['error'] ?: ($resW['data']['detail'] ?? 'Worker gagal mempelajari katalog bot.'));
    }

    $learned = $resW['data'];
    $items = enrichItemsDenganSaranProduk($db, is_array($learned['item_katalog'] ?? null) ? $learned['item_katalog'] : [], $id, $decode);

    $snapshot = [
      'dialek_terdeteksi' => $learned['dialek_terdeteksi'] ?? 'otomatis',
      'halaman_dipindai' => (int)($learned['halaman_dipindai'] ?? 1),
      'total_item' => count($items),
      'tombol_menu' => $learned['tombol_menu'] ?? [],
      'cuplikan_teks' => $learned['cuplikan_teks'] ?? '',
      'item_katalog' => $items,
      'langkah_navigasi' => $learned['langkah_navigasi'] ?? [],
    ];
    $learnedDialek = trim((string)($learned['dialek_terdeteksi'] ?? ''));
    $canAdoptDialek = $learnedDialek !== '' && ($learnedDialek !== 'pesan_tunggal' || count($items) > 0);
    $newDialek = ($canAdoptDialek && (in_array((string)$kon['dialek'], ['otomatis', 'pesan_tunggal', 'inline_menu'], true) || (count($items) > 0 && $learnedDialek !== 'pesan_tunggal')))
      ? $learnedDialek
      : $kon['dialek'];
    $db->prepare('UPDATE konektor_supplier SET dialek = ?, katalog_terakhir_json = ?, terakhir_dipelajari = UTC_TIMESTAMP(), diubah_pada = UTC_TIMESTAMP() WHERE id = ?')
       ->execute([$newDialek, $json($snapshot), $id]);
    $audit('pelajari_bot', 'konektor_supplier', $id, ['total_item' => count($items), 'dialek' => $newDialek]);
    Respons::ok($snapshot, "Agent berhasil mempelajari " . count($items) . " item dari katalog bot.");
  }

  if (preg_match('#^/api/konektor-supplier/(\d+)/pasangkan$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $konId = (int)$m[1];
    $q = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
    $q->execute([$konId]);
    $kon = $q->fetch();
    if (!$kon) Respons::fail(404, 'Konektor supplier tidak ditemukan.');
    $items = $body['items'] ?? [];
    if (!is_array($items) || empty($items)) Respons::fail(422, 'Pilih minimal satu item varian untuk dipasangkan.');
    $buatProdukOtomatis = filter_var($body['buat_produk_otomatis'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $saved = 0;
    $dibuat = 0;
    $dipakai = 0;
    $produkDalamBatch = [];
    $cekProdukAktif = $db->prepare("SELECT id FROM produk WHERE id = ? AND status = 'aktif' AND internal_canva = 0 LIMIT 1");
    $db->beginTransaction();
    try {
      foreach ($items as $it) {
        if (!is_array($it)) continue;
        $prodId = (int)($it['produk_id'] ?? 0);
        $label = trim((string)($it['label_produk_wajib'] ?? ''));
        if ($prodId <= 0 && $buatProdukOtomatis && $label !== '') {
          // Jangan membuat duplikat bila produk dengan nama item bot telah ada.
          $cariProduk = $db->prepare("SELECT id FROM produk WHERE status = 'aktif' AND internal_canva = 0 AND LOWER(TRIM(nama)) = LOWER(TRIM(?)) LIMIT 1");
          $cariProduk->execute([$label]);
          $prodId = (int)($cariProduk->fetchColumn() ?: 0);
          if ($prodId > 0) {
            $dipakai++;
          } else {
            $hargaModal = max(0, (float)($it['harga_terakhir'] ?? $it['harga'] ?? 0));
            $kode = buatKodeVarianUnik($db, $label, 'BOT');
            $buat = $db->prepare("INSERT INTO produk(kategori_id,nama,kode,deskripsi,jenis,harga_modal_default,harga_jual_default,bukti_izin,memerlukan_durasi,opsi_durasi,kolom_kustom,alur_status,izin_pengalihan,sumber_perolehan,dibuat_oleh,internal_canva,invite_url) VALUES(NULL,?,?,?,?,?,?,NULL,0,?,?,?,'belum_dipastikan',NULL,?,0,NULL)");
            $buat->execute([
              $label,
              $kode,
              'Dibuat otomatis dari katalog bot ' . $kon['nama_supplier'] . '. Harga jual perlu ditetapkan sebelum dijual.',
              'layanan',
              $hargaModal,
              0,
              $json([]),
              $json([]),
              $json(['menunggu', 'diproses', 'selesai']),
              $u['id'],
            ]);
            $prodId = (int)$db->lastInsertId();
            $dibuat++;
          }
          $it['produk_id'] = $prodId;
        }
        if ($prodId <= 0) {
          throw new DomainException('Setiap item harus memiliki produk target atau aktifkan pembuatan produk otomatis.');
        }
        $cekProdukAktif->execute([$prodId]);
        if (!$cekProdukAktif->fetchColumn()) {
          throw new DomainException('Produk target tidak tersedia, telah diarsipkan, atau bukan produk yang dapat dipasangkan ke bot.');
        }
        // Satu produk hanya memiliki satu alur untuk satu konektor. Menolak duplikasi
        // mencegah item terakhir diam-diam menimpa tombol/durasi item sebelumnya.
        if (isset($produkDalamBatch[$prodId])) {
          throw new DomainException('Satu produk tidak dapat dipasangkan ke dua item bot pada konektor yang sama. Buat varian produk terpisah untuk tiap durasi/paket.');
        }
        $produkDalamBatch[$prodId] = true;
        if (pasangkanMappingSupplier($db, $kon, $it, $json, $decode)) {
          $saved++;
        }
      }
      $db->commit();
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }
    $audit('pasangkan_varian', 'konektor_supplier', $konId, ['jumlah' => $saved, 'produk_dibuat_otomatis' => $dibuat, 'produk_dipakai' => $dipakai]);
    Respons::ok(['tersimpan' => $saved, 'produk_dibuat_otomatis' => $dibuat, 'produk_dipakai' => $dipakai], "{$saved} mapping varian berhasil dipasangkan ke konektor {$kon['nama_supplier']}. {$dibuat} produk dibuat otomatis.");
  }

  // ==================== ROUTE SUPPLIER BOT TELEGRAM & KOMPARASI HARGA ====================
  if ($path === '/api/supplier-bot/saudara' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $prodId = (int)($_GET['produk_id'] ?? 0);
    if ($prodId <= 0) Respons::ok([]);
    $pq = $db->prepare('SELECT id, nama, kode FROM produk WHERE id = ? LIMIT 1');
    $pq->execute([$prodId]);
    $target = $pq->fetch();
    if (!$target) Respons::ok([]);

    $existingBots = $db->prepare('SELECT konektor_id, username_bot FROM produk_supplier_bot WHERE produk_id = ? AND aktif = 1');
    $existingBots->execute([$prodId]);
    $alreadyKon = [];
    $alreadyUser = [];
    foreach ($existingBots->fetchAll() as $eb) {
      if (!empty($eb['konektor_id'])) $alreadyKon[(int)$eb['konektor_id']] = true;
      if (!empty($eb['username_bot'])) $alreadyUser[strtolower((string)$eb['username_bot'])] = true;
    }

    $sq = $db->prepare("SELECT s.*, p.nama AS sumber_nama, p.kode AS sumber_kode FROM produk_supplier_bot s JOIN produk p ON p.id = s.produk_id WHERE s.aktif = 1 AND s.produk_id <> ? AND LOWER(TRIM(p.nama)) = LOWER(TRIM(?)) AND COALESCE(p.internal_canva, 0) = 0 ORDER BY s.prioritas ASC, s.id ASC");
    $sq->execute([$prodId, $target['nama']]);
    $candidates = $sq->fetchAll();
    $out = [];
    $seenKey = [];
    foreach ($candidates as $c) {
      $kid = (int)($c['konektor_id'] ?? 0);
      $ubot = strtolower((string)($c['username_bot'] ?? ''));
      if (($kid > 0 && isset($alreadyKon[$kid])) || ($ubot !== '' && isset($alreadyUser[$ubot]))) continue;
      $dedup = $kid > 0 ? "k:{$kid}" : "u:{$ubot}";
      if (isset($seenKey[$dedup])) continue;
      $seenKey[$dedup] = true;
      $out[] = [
        'id' => (int)$c['id'],
        'konektor_id' => $kid ?: null,
        'nama_supplier' => $c['nama_supplier'],
        'username_bot' => $c['username_bot'],
        'sumber_produk_id' => (int)$c['produk_id'],
        'sumber_kode' => $c['sumber_kode'],
        'label_produk_wajib' => $c['label_produk_wajib'],
        'harga_terakhir' => (float)($c['harga_terakhir'] ?? 0),
        'stok_status' => $c['stok_status'],
      ];
    }
    Respons::ok($out);
  }

  if ($path === '/api/supplier-bot/salin' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $targetId = (int)($body['target_produk_id'] ?? 0);
    if ($targetId <= 0) Respons::fail(422, 'ID produk tujuan tidak valid.');
    $tq = $db->prepare('SELECT * FROM produk WHERE id = ? LIMIT 1');
    $tq->execute([$targetId]);
    $target = $tq->fetch();
    if (!$target || !empty($target['internal_canva'])) Respons::fail(422, 'Produk tujuan tidak valid untuk supplier bot.');

    $targetDur = ekstrakDurasiEksplisitVarian($target, $decode);
    $brandTokens = tokenMerekInduk((string)$target['nama']);
    $primaryToken = $brandTokens[0] ?? '';

    $sq = $db->prepare("SELECT s.*, ks.dialek AS kon_dialek, ks.perintah_awal AS kon_perintah_awal, ks.tombol_katalog AS kon_tombol_katalog, ks.jumlah_bawaan AS kon_jumlah_bawaan, ks.metode_bayar_bawaan AS kon_metode_bayar, ks.langkah_setelah_bayar AS kon_setelah_bayar, ks.tombol_cek_status AS kon_tombol_cek_status, ks.katalog_terakhir_json AS kon_katalog FROM produk_supplier_bot s JOIN produk p ON p.id = s.produk_id LEFT JOIN konektor_supplier ks ON ks.id = s.konektor_id WHERE s.aktif = 1 AND s.produk_id <> ? AND LOWER(TRIM(p.nama)) = LOWER(TRIM(?)) AND COALESCE(p.internal_canva, 0) = 0 ORDER BY s.prioritas ASC, s.id ASC");
    $sq->execute([$targetId, $target['nama']]);
    $siblings = $sq->fetchAll();

    $eq = $db->prepare('SELECT konektor_id, username_bot FROM produk_supplier_bot WHERE produk_id = ? AND aktif = 1');
    $eq->execute([$targetId]);
    $existingKon = [];
    $existingUser = [];
    foreach ($eq->fetchAll() as $eb) {
      if (!empty($eb['konektor_id'])) $existingKon[(int)$eb['konektor_id']] = true;
      if (!empty($eb['username_bot'])) $existingUser[strtolower((string)$eb['username_bot'])] = true;
    }

    $copied = 0;
    $matchedCatalog = 0;
    $seenCopy = [];
    foreach ($siblings as $sib) {
      $kid = (int)($sib['konektor_id'] ?? 0);
      $ubot = strtolower((string)($sib['username_bot'] ?? ''));
      if (($kid > 0 && isset($existingKon[$kid])) || ($ubot !== '' && isset($existingUser[$ubot]))) continue;
      $dedup = $kid > 0 ? "k:{$kid}" : "u:{$ubot}";
      if (isset($seenCopy[$dedup])) continue;
      $seenCopy[$dedup] = true;

      // Cari item katalog paling cocok dengan varian baru di cache konektor (jika sudah pernah scan)
      $bestMatch = null;
      if ($primaryToken !== '' && !empty($sib['kon_katalog'])) {
        $snap = $decode($sib['kon_katalog']);
        foreach (($snap['item_katalog'] ?? []) as $it) {
          if (!empty($it['is_grup'])) continue;
          $itName = (string)($it['nama'] ?? '');
          $itNorm = normalisasiTeksCariProduk($itName);
          if ($itNorm === '' || !str_contains($itNorm, $primaryToken)) continue;
          $itDur = ekstrakInfoDurasiTipe($itName);
          if ($targetDur !== null) {
            if ($itDur && $itDur['key'] === $targetDur) {
              $bestMatch = $it;
              break;
            }
          }
        }
      }

      $sibAlur = $decode($sib['alur_json'] ?? null);
      if ($bestMatch) {
        $matchedCatalog++;
        $btn = (string)($bestMatch['nomor'] ?? '');
        $lbl = trim((string)($bestMatch['nama'] ?? ''));
        $sku = trim((string)($bestMatch['kode_sku'] ?? ''));
        $harga = max(0, (float)($bestMatch['harga'] ?? 0));
        $stok = in_array((string)($bestMatch['stok'] ?? ''), ['tersedia','habis','gangguan','belum_dicek'], true) ? (string)$bestMatch['stok'] : 'belum_dicek';
        $kat = trim((string)($bestMatch['kategori'] ?? ''));
      } else {
        $btn = null;
        $durHuman = $targetDur ? str_replace('_', ' ', $targetDur) : '';
        $lbl = trim((string)$target['nama'] . ($durHuman !== '' ? ' ' . $durHuman : ''));
        $sku = null;
        $harga = 0.0;
        $stok = 'belum_dicek';
        $kat = (string)($sibAlur['kategori'] ?? '');
      }

      $newAlur = [
        'dialek' => (string)($sib['kon_dialek'] ?? $sibAlur['dialek'] ?? 'otomatis'),
        'tombol_produk' => (string)($sib['kon_tombol_katalog'] ?? $sibAlur['tombol_produk'] ?? ''),
        'kategori' => $kat,
        'produk' => $btn ?: '',
        'pilihan_produk' => $btn ?: '',
        'label_produk' => $lbl,
        'kata_kunci_tolak' => (string)($sib['kata_kunci_tolak'] ?? ''),
        'kode_sku' => $sku ?: '',
        'batas_harga_maks' => null,
        'jumlah' => (string)($sib['kon_jumlah_bawaan'] ?? $sibAlur['jumlah'] ?? '1x'),
        'metode_pembayaran' => (string)($sib['kon_metode_bayar'] ?? $sibAlur['metode_pembayaran'] ?? 'QRIS'),
        'setelah_pembayaran' => $decode($sib['kon_setelah_bayar'] ?? null) ?: ($sibAlur['setelah_pembayaran'] ?? ['Lewati']),
        'tombol_cek_status' => (string)($sib['kon_tombol_cek_status'] ?? $sibAlur['tombol_cek_status'] ?? 'Cek Status'),
      ];

      $realKonId = $kid > 0 ? $kid : pastikanKonektorUntukBot($db, (string)$sib['nama_supplier'], (string)$sib['username_bot'], (string)($sib['perintah_cek'] ?? '/start'));
      $ins = $db->prepare('INSERT INTO produk_supplier_bot (produk_id, konektor_id, nama_supplier, username_bot, perintah_cek, tombol_pilihan, label_produk_wajib, kata_kunci_tolak, kode_sku_bot, batas_harga_maks, prioritas, alur_json, harga_terakhir, stok_status, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, 1)');
      $ins->execute([
        $targetId,
        $realKonId,
        $sib['nama_supplier'],
        $sib['username_bot'],
        $sib['perintah_cek'] ?: '/start',
        $btn ?: null,
        $lbl ?: null,
        $sib['kata_kunci_tolak'] ?: null,
        $sku ?: null,
        (int)($sib['prioritas'] ?? 100),
        $json($newAlur),
        $harga,
        $stok,
      ]);
      $copied++;
    }
    $audit('salin_supplier_varian', 'produk', $targetId, ['disalin' => $copied, 'otomatis_cocok' => $matchedCatalog]);
    Respons::ok(['disalin' => $copied, 'otomatis_cocok' => $matchedCatalog], $copied > 0 ? "{$copied} supplier dari varian lain berhasil dihubungkan ({$matchedCatalog} langsung cocok dari katalog bot)." : 'Semua supplier saudara sudah terhubung di varian ini.');
  }

  if ($path === '/api/supplier-bot' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $prodId = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
    $sqlBase = 'SELECT s.*, ks.dialek AS kon_dialek, ks.tombol_katalog AS kon_tombol_katalog, p.nama as produk_nama, p.kode as produk_kode, p.harga_modal_default, p.harga_jual_default FROM produk_supplier_bot s JOIN produk p ON p.id = s.produk_id LEFT JOIN konektor_supplier ks ON ks.id = s.konektor_id ';
    $orderTermurah = "CASE WHEN s.harga_terakhir > 0 AND s.stok_status = 'tersedia' AND COALESCE(s.status_deteksi, '') <> 'harga_melebihi_batas' THEN 0 WHEN s.harga_terakhir > 0 AND s.stok_status = 'habis' THEN 1 WHEN s.harga_terakhir > 0 THEN 2 ELSE 3 END ASC, (CASE WHEN s.harga_terakhir > 0 THEN s.harga_terakhir ELSE 999999999 END) ASC, s.prioritas ASC, s.id ASC";
    if ($prodId > 0) {
      $q = $db->prepare($sqlBase . 'WHERE s.produk_id = ? ORDER BY ' . $orderTermurah);
      $q->execute([$prodId]);
    } else {
      $q = $db->query($sqlBase . 'ORDER BY s.produk_id ASC, ' . $orderTermurah);
    }
    $rows=$q->fetchAll();foreach($rows as &$row){$row['alur_json']=$decode($row['alur_json']??null);}unset($row);Respons::ok($rows);
  }

  if ($path === '/api/supplier-bot' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $prodId = (int)($body['produk_id'] ?? 0);
    $konIdInput = (int)($body['konektor_id'] ?? 0);
    $nama = trim((string)($body['nama_supplier'] ?? ''));
    $bot = normalisasiUsernameBot((string)($body['username_bot'] ?? ''));
    $cmd = trim((string)($body['perintah_cek'] ?? '/start')) ?: '/start';
    $btn = trim((string)($body['tombol_pilihan'] ?? '')) ?: null;
    $labelWajib = trim((string)($body['label_produk_wajib'] ?? '')) ?: null;
    $kataTolak = trim((string)($body['kata_kunci_tolak'] ?? '')) ?: null;
    $kodeSku = trim((string)($body['kode_sku_bot'] ?? '')) ?: null;
    $batasMaks = isset($body['batas_harga_maks']) && (float)$body['batas_harga_maks'] > 0 ? (float)$body['batas_harga_maks'] : null;
    $prioritas = max(1, (int)($body['prioritas'] ?? 100));
    $harga = (float)($body['harga_terakhir'] ?? 0);
    $alur = is_array($body['alur'] ?? null) ? $body['alur'] : null;

    if ($konIdInput > 0) {
      $qk = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
      $qk->execute([$konIdInput]);
      $kon = $qk->fetch();
      if (!$kon) Respons::fail(404, 'Konektor supplier terpilih tidak ditemukan.');
      $nama = $kon['nama_supplier'];
      $bot = $kon['username_bot'];
      $cmd = $kon['perintah_awal'] ?: $cmd;
    }
    if ($prodId <= 0 || $nama === '' || $bot === '') {
      Respons::fail(422, 'Produk dan konektor / nama supplier serta username bot wajib diisi.');
    }
    $konId = $konIdInput > 0 ? $konIdInput : pastikanKonektorUntukBot($db, $nama, $bot, $cmd);

    if ($alur) {
      if (!empty($alur['pilihan_produk']) && empty($alur['produk'])) $alur['produk'] = $alur['pilihan_produk'];
      if (!empty($alur['produk']) && empty($alur['pilihan_produk'])) $alur['pilihan_produk'] = $alur['produk'];
      if ($labelWajib && empty($alur['label_produk'])) $alur['label_produk'] = $labelWajib;
    } elseif ($btn || $labelWajib || $kataTolak || $kodeSku || $batasMaks) {
      $alur = array_filter([
        'produk' => $btn,
        'pilihan_produk' => $btn,
        'label_produk' => $labelWajib,
        'kata_kunci_tolak' => $kataTolak,
        'kode_sku' => $kodeSku,
        'batas_harga_maks' => $batasMaks,
      ], fn($v) => $v !== null && $v !== '');
    }

    $q = $db->prepare('INSERT INTO produk_supplier_bot (produk_id, konektor_id, nama_supplier, username_bot, perintah_cek, tombol_pilihan, label_produk_wajib, kata_kunci_tolak, kode_sku_bot, batas_harga_maks, prioritas, alur_json, harga_terakhir, stok_status, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "belum_dicek", 1)');
    $q->execute([$prodId, $konId, $nama, $bot, $cmd, $btn, $labelWajib, $kataTolak, $kodeSku, $batasMaks, $prioritas, $alur ? $json($alur) : null, $harga]);
    $id = (int)$db->lastInsertId();
    $audit('buat', 'supplier_bot', $id, ['nama' => $nama, 'bot' => $bot, 'konektor_id' => $konId]);
    Respons::created(['id' => $id, 'konektor_id' => $konId]);
  }

  if (preg_match('#^/api/supplier-bot/(\d+)$#', $path, $m) && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $konIdInput = (int)($body['konektor_id'] ?? 0);
    $nama = trim((string)($body['nama_supplier'] ?? ''));
    $bot = normalisasiUsernameBot((string)($body['username_bot'] ?? ''));
    $cmd = trim((string)($body['perintah_cek'] ?? '/start')) ?: '/start';
    $btn = trim((string)($body['tombol_pilihan'] ?? '')) ?: null;
    $labelWajib = trim((string)($body['label_produk_wajib'] ?? '')) ?: null;
    $kataTolak = trim((string)($body['kata_kunci_tolak'] ?? '')) ?: null;
    $kodeSku = trim((string)($body['kode_sku_bot'] ?? '')) ?: null;
    $batasMaks = isset($body['batas_harga_maks']) && (float)$body['batas_harga_maks'] > 0 ? (float)$body['batas_harga_maks'] : null;
    $prioritas = max(1, (int)($body['prioritas'] ?? 100));
    $harga = (float)($body['harga_terakhir'] ?? 0);
    $alur = is_array($body['alur'] ?? null) ? $body['alur'] : null;
    $aktif = isset($body['aktif']) ? (int)$body['aktif'] : 1;

    if ($konIdInput > 0) {
      $qk = $db->prepare('SELECT * FROM konektor_supplier WHERE id = ? LIMIT 1');
      $qk->execute([$konIdInput]);
      $kon = $qk->fetch();
      if ($kon) {
        $nama = $kon['nama_supplier'];
        $bot = $kon['username_bot'];
        $cmd = $kon['perintah_awal'] ?: $cmd;
      }
    }
    if ($nama === '' || $bot === '') {
      Respons::fail(422, 'Nama supplier dan username bot wajib diisi.');
    }
    $konId = $konIdInput > 0 ? $konIdInput : pastikanKonektorUntukBot($db, $nama, $bot, $cmd);

    if ($alur) {
      if (!empty($alur['pilihan_produk']) && empty($alur['produk'])) $alur['produk'] = $alur['pilihan_produk'];
      if (!empty($alur['produk']) && empty($alur['pilihan_produk'])) $alur['pilihan_produk'] = $alur['produk'];
      if ($labelWajib && empty($alur['label_produk'])) $alur['label_produk'] = $labelWajib;
    } elseif ($btn || $labelWajib || $kataTolak || $kodeSku || $batasMaks) {
      $alur = array_filter([
        'produk' => $btn,
        'pilihan_produk' => $btn,
        'label_produk' => $labelWajib,
        'kata_kunci_tolak' => $kataTolak,
        'kode_sku' => $kodeSku,
        'batas_harga_maks' => $batasMaks,
      ], fn($v) => $v !== null && $v !== '');
    }

    $q = $db->prepare('UPDATE produk_supplier_bot SET konektor_id = ?, nama_supplier = ?, username_bot = ?, perintah_cek = ?, tombol_pilihan = ?, label_produk_wajib = ?, kata_kunci_tolak = ?, kode_sku_bot = ?, batas_harga_maks = ?, prioritas = ?, alur_json = ?, harga_terakhir = ?, aktif = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ?');
    $q->execute([$konId, $nama, $bot, $cmd, $btn, $labelWajib, $kataTolak, $kodeSku, $batasMaks, $prioritas, $alur ? $json($alur) : null, $harga, $aktif, $id]);
    $audit('ubah', 'supplier_bot', $id);
    Respons::ok([], 'Supplier bot berhasil diperbarui.');
  }

  if (preg_match('#^/api/supplier-bot/(\d+)$#', $path, $m) && $method === 'DELETE') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $db->prepare('DELETE FROM produk_supplier_bot WHERE id = ?')->execute([$id]);
    $audit('hapus', 'supplier_bot', $id);
    Respons::ok([], 'Supplier bot berhasil dihapus.');
  }

  if ($path === '/api/supplier-bot/bandingkan' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $prodId = (int)($body['produk_id'] ?? 0);
    if ($prodId <= 0) Respons::fail(422, 'Produk ID wajib dipilih.');
    
    $prodQ = $db->prepare('SELECT * FROM produk WHERE id = ?');
    $prodQ->execute([$prodId]);
    $produk = $prodQ->fetch();
    if (!$produk) Respons::fail(404, 'Produk tidak ditemukan.');

    $q = $db->prepare('SELECT s.*, ks.nama_supplier kon_nama_supplier, ks.username_bot kon_username_bot, ks.dialek kon_dialek, ks.perintah_awal kon_perintah_awal, ks.tombol_katalog kon_tombol_katalog, ks.jumlah_bawaan kon_jumlah_bawaan, ks.metode_bayar_bawaan kon_metode_bayar, ks.langkah_setelah_bayar kon_setelah_bayar, ks.tombol_cek_status kon_tombol_cek_status FROM produk_supplier_bot s LEFT JOIN konektor_supplier ks ON ks.id = s.konektor_id WHERE s.produk_id = ? AND s.aktif = 1 ORDER BY s.prioritas ASC, s.harga_terakhir ASC, s.id ASC');
    $q->execute([$prodId]);
    $bots = $q->fetchAll();
    if (empty($bots)) {
      Respons::fail(422, 'Belum ada supplier bot yang didaftarkan untuk produk '.$produk['nama'].'. Silakan tambahkan bot supplier terlebih dahulu.');
    }

    $liveCheck = !empty($body['live']);
    if ($liveCheck) {
      @set_time_limit(300);
    }
    $peringatanAgent = [];
    if ($liveCheck) {
      foreach ($bots as &$b) {
        $cfg = gabungConfigSupplier($b, $decode);
        $resW = panggilWorkerTelegram('/api/auto-cari-harga', [
          'username_bot' => $cfg['username_bot'],
          'target_produk' => $produk['nama'],
          'perintah_awal' => $cfg['perintah_awal'],
          'dialek' => $cfg['dialek'],
          'tombol_katalog' => $cfg['tombol_produk'] ?: null,
          'kategori' => $cfg['kategori'] ?: null,
          'pilihan_produk' => $cfg['pilihan_produk'] ?: null,
          'label_produk_wajib' => $cfg['label_produk_wajib'],
          'kata_kunci_tolak' => $cfg['kata_kunci_tolak'],
          'kode_sku' => $cfg['kode_sku'],
          'batas_harga_maks' => $cfg['batas_harga_maks'],
          'max_langkah' => 8,
          'timeout_detik' => 45
        ], 75);
        if ($resW['ok'] && !empty($resW['data']['berhasil'])) {
          $det = terapkanHasilDeteksiAgen($db, $b, $cfg, $resW['data'], $produk['nama'], $json);
          if (!empty($det['peringatan'])) {
            $peringatanAgent[] = $det['peringatan'];
          }
        } else {
          $b['live_error'] = true;
          $detailData = is_array($resW['data'] ?? null) ? $resW['data'] : [];
          $msgErr = $resW['error'] ?: ($detailData['detail'] ?? $detailData['pesan'] ?? 'Worker gagal terhubung.');
          if ((int)($resW['code'] ?? 0) === 422 || (array_key_exists('ditemukan', $detailData) && empty($detailData['ditemukan']))) {
            $det = terapkanHasilDeteksiAgen($db, $b, $cfg, [
              'ditemukan' => false,
              'status_deteksi' => str_contains(strtolower($msgErr), 'melebihi batas') ? 'harga_melebihi_batas' : 'nama_tidak_terdeteksi',
              'pesan' => $msgErr,
            ], $produk['nama'], $json);
            if (!empty($det['peringatan'])) {
              $peringatanAgent[] = $det['peringatan'];
            }
          } else {
            $peringatanAgent[] = ['jenis' => 'worker_error', 'supplier' => $cfg['nama_supplier'], 'pesan' => $msgErr];
          }
        }
      }
      unset($b);
    }

    $isBotReadyEligible = static function (array $row): bool {
      if (!empty($row['live_error'])) return false;
      $h = (float)($row['harga_terakhir'] ?? 0);
      if ($h <= 0) return false;
      $stok = (string)($row['stok_status'] ?? 'belum_dicek');
      $det = (string)($row['status_deteksi'] ?? '');
      return $stok === 'tersedia' && $det !== 'harga_melebihi_batas';
    };
    $bucketBot = static function (array $row) use ($isBotReadyEligible): int {
      if ($isBotReadyEligible($row)) return 0;
      $h = (float)($row['harga_terakhir'] ?? 0);
      if ($h > 0 && ($row['stok_status'] ?? '') === 'habis') return 1;
      if ($h > 0 && !in_array((string)($row['stok_status'] ?? ''), ['tidak_terdeteksi'], true)) return 2;
      return 3;
    };

    usort($bots, static function(array $a, array $b) use ($bucketBot): int {
      $ba = $bucketBot($a);
      $bb = $bucketBot($b);
      if ($ba !== $bb) return $ba <=> $bb;
      $ha = (float)($a['harga_terakhir'] ?? 0);
      $hb = (float)($b['harga_terakhir'] ?? 0);
      if ($ha > 0 && $hb > 0) {
        $cmp = $ha <=> $hb;
        if ($cmp !== 0) return $cmp;
      } elseif ($ha > 0) {
        return -1;
      } elseif ($hb > 0) {
        return 1;
      }
      $prio = ((int)($a['prioritas'] ?? 100)) <=> ((int)($b['prioritas'] ?? 100));
      return $prio !== 0 ? $prio : ((int)$a['id'] <=> (int)$b['id']);
    });

    $termurah = null;
    foreach ($bots as $b) {
      if ($isBotReadyEligible($b)) {
        $termurah = $b;
        break;
      }
    }

    $readyPrices = [];
    foreach ($bots as $b) {
      if ($isBotReadyEligible($b)) {
        $readyPrices[] = (float)$b['harga_terakhir'];
      }
    }
    $minPrice = $termurah ? (float)$termurah['harga_terakhir'] : 0.0;
    $maxPrice = count($readyPrices) > 1 ? max($readyPrices) : $minPrice;
    $penghematan = max(0, $maxPrice - $minPrice);

    $ranking = [];
    $rank = 1;
    foreach ($bots as $b) {
      $h = (float)$b['harga_terakhir'];
      $diff = $minPrice > 0 && $h > 0 ? ($h - $minPrice) : 0;
      $ranking[] = [
        'rank' => $rank++,
        'id' => $b['id'],
        'konektor_id' => $b['konektor_id'] ?? null,
        'nama_supplier' => $b['nama_supplier'],
        'username_bot' => $b['username_bot'],
        'perintah_cek' => $b['perintah_cek'],
        'tombol_pilihan' => $b['tombol_pilihan'],
        'label_produk_wajib' => $b['label_produk_wajib'] ?? null,
        'kata_kunci_tolak' => $b['kata_kunci_tolak'] ?? null,
        'kode_sku_bot' => $b['kode_sku_bot'] ?? null,
        'batas_harga_maks' => $b['batas_harga_maks'] ?? null,
        'harga' => $h,
        'selisih' => $diff,
        'is_termurah' => ($termurah && $b['id'] === $termurah['id'] && $minPrice > 0),
        'stok_status' => $b['stok_status'],
        'status_deteksi' => $b['status_deteksi'] ?? null,
        'terakhir_dicek' => $b['terakhir_dicek'],
        'balasan' => $b['balasan_terakhir'],
        'balasan_terakhir' => $b['balasan_terakhir']
      ];
    }

    $rekomendasi = 'Belum ada supplier berstok tersedia dengan harga valid yang cocok. Periksa stok/label produk pada masing-masing bot supplier.';
    if ($termurah && $minPrice > 0) {
      $rekomendasi = 'Beli dari ' . $termurah['nama_supplier'] . ' (' . $termurah['username_bot'] . ') seharga Rp ' . number_format($minPrice, 0, ',', '.') . ($penghematan > 0 ? ('. Menghemat hingga Rp ' . number_format($penghematan, 0, ',', '.') . ' per unit dibanding supplier siap stok lain.') : '.');
    } else {
      $habisTermurah = null;
      foreach ($bots as $b) {
        if ((float)$b['harga_terakhir'] > 0 && ($b['stok_status'] ?? '') === 'habis') {
          $habisTermurah = $b;
          break;
        }
      }
      if ($habisTermurah) {
        $rekomendasi = 'Harga terendah terdeteksi Rp ' . number_format((float)$habisTermurah['harga_terakhir'], 0, ',', '.') . ' di ' . $habisTermurah['nama_supplier'] . ' (' . $habisTermurah['username_bot'] . '), tetapi stok saat ini HABIS dan belum ada supplier lain yang siap stok.';
      }
    }

    Respons::ok([
      'produk' => [
        'id' => $produk['id'],
        'nama' => $produk['nama'],
        'kode' => $produk['kode'],
        'harga_modal_saat_ini' => (float)$produk['harga_modal_default'],
        'harga_jual_saat_ini' => (float)$produk['harga_jual_default']
      ],
      'jumlah_supplier' => count($bots),
      'termurah' => ($minPrice > 0) ? $termurah : null,
      'penghematan_maksimal' => $penghematan,
      'ranking' => $ranking,
      'peringatan_agent' => $peringatanAgent,
      'rekomendasi' => $rekomendasi
    ]);
  }

  if ($path === '/api/supplier-bot/terapkan-modal' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $prodId = (int)($body['produk_id'] ?? 0);
    $modal = (float)($body['harga_modal'] ?? 0);
    if ($prodId <= 0 || $modal <= 0) Respons::fail(422, 'Produk ID dan harga modal harus valid.');
    $db->prepare('UPDATE produk SET harga_modal_default = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([$modal, $prodId]);
    $audit('ubah_harga_modal', 'produk', $prodId, ['harga_modal_baru' => $modal]);
    Respons::ok([], 'Harga modal produk berhasil diperbarui ke Rp ' . number_format($modal, 0, ',', '.') . '.');
  }

  
  // ==================== ROUTE N8N AUTOMATION SETTINGS ====================
  if ($path === '/api/n8n/status' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $settings = $db->query("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ('n8n_monitoring_aktif', 'n8n_monitoring_interval', 'n8n_terakhir_dijalankan')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $aktif = ($settings['n8n_monitoring_aktif'] ?? '1') === '1';
    $interval = (int)($settings['n8n_monitoring_interval'] ?? 6);
    $terakhir = $settings['n8n_terakhir_dijalankan'] ?? null;
    Respons::ok([
      'aktif' => $aktif,
      'interval_jam' => $interval,
      'terakhir_dijalankan' => $terakhir,
      'workflow_id' => '1AcyFcZp604cuaYO',
      'pesan' => $aktif ? "Otomatisasi n8n aktif (pemantauan harga terjadwal setiap {$interval} jam)." : "Otomatisasi n8n dinonaktifkan (hanya manual)."
    ]);
  }

  if ($path === '/api/n8n/toggle' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $aktif = !empty($body['aktif']);
    $interval = max(1, min(168, (int)($body['interval_jam'] ?? 6)));
    
    $stmt = $db->prepare("INSERT INTO pengaturan (kunci, nilai, diubah_pada) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), diubah_pada = UTC_TIMESTAMP()");
    $stmt->execute(['n8n_monitoring_aktif', $aktif ? '1' : '0']);
    $stmt->execute(['n8n_monitoring_interval', (string)$interval]);

    $wfId = '1AcyFcZp604cuaYO';
    $n8nUrl = rtrim(trim((string)(getenv('N8N_API_URL') ?: ($_ENV['N8N_API_URL'] ?? ''))), '/');
    $n8nKey = trim((string)(getenv('N8N_API_KEY') ?: ($_ENV['N8N_API_KEY'] ?? '')));
    if ($n8nUrl !== '' && $n8nKey !== '' && filter_var($n8nUrl, FILTER_VALIDATE_URL)) {
      $ep = $n8nUrl . '/api/v1/workflows/' . rawurlencode($wfId) . '/' . ($aktif ? 'activate' : 'deactivate');
      $chN8n = curl_init($ep);
      curl_setopt_array($chN8n, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => '{}',
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'X-N8N-API-KEY: ' . $n8nKey],
        CURLOPT_TIMEOUT => 5,
        CURLOPT_CONNECTTIMEOUT => 2,
      ]);
      @curl_exec($chN8n);
      curl_close($chN8n);
    }

    $audit('ubah_otomatisasi', 'n8n', 0, ['aktif' => $aktif, 'interval_jam' => $interval]);
    Respons::ok([
      'aktif' => $aktif,
      'interval_jam' => $interval,
      'pesan' => $aktif ? "Pemantauan otomatis n8n BERHASIL DIAKTIFKAN (setiap {$interval} jam)." : "Pemantauan otomatis n8n BERHASIL DINONAKTIFKAN."
    ]);
  }

  if ($path === '/api/n8n/trigger-manual' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $db->prepare("UPDATE pengaturan SET nilai = UTC_TIMESTAMP(), diubah_pada = UTC_TIMESTAMP() WHERE kunci = 'n8n_terakhir_dijalankan'")->execute();
    Respons::ok([], 'Siklus otomatisasi n8n berhasil dipicu.');
  }

  // ==================== ROUTE EKSTRAK LINK AKUN NETFLIX (COOKIE -> 3 LINK) ====================
  if ($path === '/api/netflix-ekstrak/pengaturan' && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik']);
    $bot = normalisasiUsernameBot((string)($body['username_bot'] ?? ''));
    if ($bot === '' || mb_strlen($bot) > 120) {
      Respons::fail(422, 'Username bot ekstrak Netflix tidak valid.');
    }
    $stmt = $db->prepare("INSERT INTO pengaturan(kunci, nilai, diubah_pada) VALUES('netflix_ekstrak_bot', ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai), diubah_pada=UTC_TIMESTAMP()");
    $stmt->execute([$bot]);
    $audit('ubah_bot_netflix', 'pengaturan', 0, ['bot' => $bot]);
    Respons::ok(['username_bot' => $bot], "Bot ekstrak Netflix diatur ke {$bot}.");
  }

  if ($path === '/api/netflix-ekstrak' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $isOperator = (($u['peran'] ?? '') === 'karyawan');
    $sql = "SELECT n.*, u1.nama AS dibuat_oleh_nama, u2.nama AS diekstrak_oleh_nama
            FROM netflix_cookie_ekstrak n
            LEFT JOIN pengguna u1 ON u1.id = n.dibuat_oleh
            LEFT JOIN pengguna u2 ON u2.id = n.diekstrak_oleh "
         . ($isOperator ? "WHERE n.aktif = 1 " : "")
         . "ORDER BY n.aktif DESC, n.id DESC LIMIT 200";
    $rows = $db->query($sql)->fetchAll();
    foreach ($rows as &$row) {
      $row = formatBarisNetflixEkstrak($row, $isOperator);
    }
    unset($row);
    $meta = [
      'bisa_kelola_cookie' => !$isOperator,
      'bisa_ubah_bot' => ($u['peran'] === 'pemilik'),
      'bot_terkonfigurasi' => true,
    ];
    if (!$isOperator) {
      $meta['username_bot'] = muatBotEkstrakNetflix($db);
    }
    Respons::ok(['items' => $rows, 'pengaturan' => $meta]);
  }

  if ($path === '/api/netflix-ekstrak' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $label = trim((string)($body['label'] ?? ''));
    if ($label === '' || mb_strlen($label) > 150) {
      Respons::fail(422, 'Nama label akun Netflix wajib diisi (maksimal 150 karakter).');
    }
    $cookie = normalisasiCookieNetflix((string)($body['cookie_netflix'] ?? ''));
    $cookieStored = RahasiaLokal::encryptSecret($cookie);
    $catatan = trim((string)($body['catatan'] ?? ''));
    if (mb_strlen($catatan) > 255) {
      Respons::fail(422, 'Catatan maksimal 255 karakter.');
    }
    $tipeStok = (string)($body['tipe_stok'] ?? '1u1p');
    if (!in_array($tipeStok, ['1u1p', 'anti_limit', 'campuran'], true)) {
      Respons::fail(422, 'Tipe stok Netflix harus 1u1p, anti_limit, atau campuran.');
    }
    $kuotaMaks = max(1, min(100, (int)($body['kuota_maks'] ?? 5)));
    $aktif = array_key_exists('aktif', $body) ? (filter_var($body['aktif'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : 1;
    $ins = $db->prepare('INSERT INTO netflix_cookie_ekstrak(label, cookie_netflix, catatan, tipe_stok, kuota_maks, terpakai, aktif, dibuat_oleh) VALUES(?, ?, ?, ?, ?, 0, ?, ?)');
    $ins->execute([$label, $cookieStored, $catatan !== '' ? $catatan : null, $tipeStok, $kuotaMaks, $aktif, (int)$u['id']]);
    $newId = (int)$db->lastInsertId();
    $audit('buat_cookie_netflix', 'netflix_cookie_ekstrak', $newId, ['label' => $label, 'tipe_stok' => $tipeStok, 'kuota_maks' => $kuotaMaks]);

    if (!empty($body['ekstrak_sekarang']) && $aktif === 1) {
      $botUser = muatBotEkstrakNetflix($db);
      $resW = panggilWorkerTelegram('/api/ekstrak-netflix', [
        'username_bot' => $botUser,
        'cookie' => $cookie,
        'perintah_awal' => '/start',
        'timeout_detik' => 50,
      ], 95);
      $reply = $resW['data'];
      if ($resW['ok'] && !empty($reply['berhasil']) && !empty($reply['valid'])) {
        $db->prepare("UPDATE netflix_cookie_ekstrak SET status='valid', expires_at=?, link_pc=?, link_mobile=?, link_tv=?, pesan_status=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
          ->execute([
            $reply['expires_at'] ?: null,
            $reply['link_pc'] ?: null,
            $reply['link_mobile'] ?: null,
            $reply['link_tv'] ?: null,
            mb_substr((string)($reply['pesan'] ?? '3 link akses berhasil diekstrak.'), 0, 500),
            (int)$u['id'],
            $newId,
          ]);
        $rowQ = $db->prepare('SELECT n.*, u1.nama AS dibuat_oleh_nama, u2.nama AS diekstrak_oleh_nama FROM netflix_cookie_ekstrak n LEFT JOIN pengguna u1 ON u1.id=n.dibuat_oleh LEFT JOIN pengguna u2 ON u2.id=n.diekstrak_oleh WHERE n.id=?');
        $rowQ->execute([$newId]);
        $item = $rowQ->fetch();
        Respons::created(formatBarisNetflixEkstrak($item, false), 'Cookie tersimpan & 3 link akses Netflix berhasil diekstrak.');
      }
      if ($resW['ok'] && isset($reply['valid']) && !$reply['valid']) {
        $pesan = mb_substr((string)($reply['pesan'] ?? 'Cookie Netflix tidak valid atau kedaluwarsa.'), 0, 500);
        $db->prepare("UPDATE netflix_cookie_ekstrak SET status='tidak_valid', pesan_status=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
          ->execute([$pesan, (int)$u['id'], $newId]);
        Respons::created(['id' => $newId, 'valid' => false, 'pesan' => $pesan], 'Cookie tersimpan namun dinyatakan tidak valid oleh bot ekstrak.');
      }
      $errW = mb_substr((string)($resW['error'] ?: ($reply['detail'] ?? 'Worker Telegram belum dapat mengekstrak cookie.')), 0, 500);
      $db->prepare("UPDATE netflix_cookie_ekstrak SET status='gagal', pesan_status=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$errW, $newId]);
      Respons::created(['id' => $newId, 'valid' => false, 'pesan' => $errW], 'Cookie tersimpan; klik Ekstrak Link saat worker Telegram siap.');
    }

    Respons::created(['id' => $newId], 'Cookie Netflix berhasil disimpan.');
  }

  if (preg_match('#^/api/netflix-ekstrak/(\d+)$#', $path, $m) && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $qOld = $db->prepare('SELECT * FROM netflix_cookie_ekstrak WHERE id = ? LIMIT 1');
    $qOld->execute([$id]);
    $old = $qOld->fetch();
    if (!$old) Respons::fail(404, 'Slot cookie Netflix tidak ditemukan.');

    $label = array_key_exists('label', $body) ? trim((string)$body['label']) : (string)$old['label'];
    if ($label === '' || mb_strlen($label) > 150) Respons::fail(422, 'Label akun wajib diisi (maksimal 150 karakter).');
    $catatan = array_key_exists('catatan', $body) ? trim((string)$body['catatan']) : (string)($old['catatan'] ?? '');
    if (mb_strlen($catatan) > 255) Respons::fail(422, 'Catatan maksimal 255 karakter.');
    $tipeStok = array_key_exists('tipe_stok', $body) ? (string)$body['tipe_stok'] : (string)($old['tipe_stok'] ?? '1u1p');
    if (!in_array($tipeStok, ['1u1p', 'anti_limit', 'campuran'], true)) Respons::fail(422, 'Tipe stok tidak valid.');
    $kuotaMaks = array_key_exists('kuota_maks', $body) ? max(1, min(100, (int)$body['kuota_maks'])) : max(1, (int)($old['kuota_maks'] ?? 5));
    $terpakai = array_key_exists('terpakai', $body) ? max(0, min($kuotaMaks, (int)$body['terpakai'])) : max(0, (int)($old['terpakai'] ?? 0));
    $aktif = array_key_exists('aktif', $body) ? (filter_var($body['aktif'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0) : (int)$old['aktif'];

    $newCookieRaw = trim((string)($body['cookie_netflix'] ?? ''));
    if ($newCookieRaw !== '') {
      $cookie = RahasiaLokal::encryptSecret(normalisasiCookieNetflix($newCookieRaw));
      $db->prepare("UPDATE netflix_cookie_ekstrak SET label=?, cookie_netflix=?, catatan=?, tipe_stok=?, kuota_maks=?, terpakai=?, aktif=?, status='siap', expires_at=NULL, link_pc=NULL, link_mobile=NULL, link_tv=NULL, pesan_status=NULL, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
        ->execute([$label, $cookie, $catatan !== '' ? $catatan : null, $tipeStok, $kuotaMaks, $terpakai, $aktif, $id]);
    } else {
      $oldCookieRaw = (string)($old['cookie_netflix'] ?? '');
      if ($oldCookieRaw !== '' && !RahasiaLokal::isEncrypted($oldCookieRaw)) {
        $db->prepare('UPDATE netflix_cookie_ekstrak SET label=?, cookie_netflix=?, catatan=?, tipe_stok=?, kuota_maks=?, terpakai=?, aktif=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?')
          ->execute([$label, RahasiaLokal::encryptSecret($oldCookieRaw), $catatan !== '' ? $catatan : null, $tipeStok, $kuotaMaks, $terpakai, $aktif, $id]);
      } else {
        $db->prepare('UPDATE netflix_cookie_ekstrak SET label=?, catatan=?, tipe_stok=?, kuota_maks=?, terpakai=?, aktif=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?')
          ->execute([$label, $catatan !== '' ? $catatan : null, $tipeStok, $kuotaMaks, $terpakai, $aktif, $id]);
      }
    }
    $audit('ubah_cookie_netflix', 'netflix_cookie_ekstrak', $id, ['label' => $label, 'tipe_stok' => $tipeStok, 'kuota_maks' => $kuotaMaks, 'cookie_diganti' => ($newCookieRaw !== '')]);
    Respons::ok([], 'Slot cookie Netflix berhasil diperbarui.');
  }

  if (preg_match('#^/api/netflix-ekstrak/(\d+)$#', $path, $m) && $method === 'DELETE') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $qDel = $db->prepare('DELETE FROM netflix_cookie_ekstrak WHERE id = ?');
    $qDel->execute([$id]);
    if ($qDel->rowCount() === 0) Respons::fail(404, 'Slot cookie Netflix tidak ditemukan.');
    $audit('hapus_cookie_netflix', 'netflix_cookie_ekstrak', $id);
    Respons::ok([], 'Slot cookie Netflix berhasil dihapus.');
  }

  if (preg_match('#^/api/netflix-ekstrak/(\d+)/ekstrak$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $id = (int)$m[1];
    $isOperator = (($u['peran'] ?? '') === 'karyawan');
    $q = $db->prepare('SELECT * FROM netflix_cookie_ekstrak WHERE id = ? LIMIT 1');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row) Respons::fail(404, 'Slot cookie Netflix tidak ditemukan.');
    if (empty($row['aktif'])) Respons::fail(422, 'Slot cookie Netflix ini sedang dinonaktifkan.');
    if (trim((string)$row['cookie_netflix']) === '') Respons::fail(422, 'Cookie belum disiapkan oleh Owner.');
    $cookiePlain = RahasiaLokal::decryptSecret((string)$row['cookie_netflix']);

    $botUser = muatBotEkstrakNetflix($db);
    $resW = panggilWorkerTelegram('/api/ekstrak-netflix', [
      'username_bot' => $botUser,
      'cookie' => $cookiePlain,
      'perintah_awal' => '/start',
      'timeout_detik' => 50,
    ], 95);
    $reply = $resW['data'];

    if (!$resW['ok']) {
      $rawErr = $resW['error'] ?: ($reply['detail'] ?? $reply['pesan'] ?? 'Gagal menghubungi worker Telegram.');
      $safeErr = mb_substr(trim((string)preg_replace('/@[A-Za-z0-9_]+/', '[bot ekstrak]', $rawErr)), 0, 500);
      $db->prepare("UPDATE netflix_cookie_ekstrak SET status='gagal', pesan_status=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$safeErr, $id]);
      $audit('gagal_ekstrak_netflix', 'netflix_cookie_ekstrak', $id, ['detail' => $safeErr]);
      Respons::fail(502, $isOperator ? $safeErr : $rawErr);
    }

    if (empty($reply['valid']) || (empty($reply['link_pc']) && empty($reply['link_mobile']) && empty($reply['link_tv']))) {
      $msgFail = mb_substr((string)($reply['pesan'] ?? 'Cookie Netflix tidak valid atau kedaluwarsa.'), 0, 500);
      $db->prepare("UPDATE netflix_cookie_ekstrak SET status='tidak_valid', expires_at=NULL, link_pc=NULL, link_mobile=NULL, link_tv=NULL, pesan_status=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
        ->execute([$msgFail, (int)$u['id'], $id]);
      kirimNotifPemilikAdmin($db, 'cookie_netflix_mati', "Cookie Netflix Mati · {$row['label']}", "Ekstraksi untuk {$row['label']} gagal karena cookie dinyatakan mati/invalid. Silakan perbarui cookie di menu Ekstrak Netflix.");
      $audit('cookie_netflix_mati', 'netflix_cookie_ekstrak', $id);
      Respons::fail(422, $msgFail);
    }

    $pesanOk = mb_substr((string)($reply['pesan'] ?? '3 link akses Netflix berhasil diekstrak.'), 0, 500);
    $db->prepare("UPDATE netflix_cookie_ekstrak SET status='valid', expires_at=?, link_pc=?, link_mobile=?, link_tv=?, pesan_status=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
      ->execute([
        $reply['expires_at'] ?: null,
        $reply['link_pc'] ?: null,
        $reply['link_mobile'] ?: null,
        $reply['link_tv'] ?: null,
        $pesanOk,
        (int)$u['id'],
        $id,
      ]);
    $audit('ekstrak_netflix', 'netflix_cookie_ekstrak', $id, ['expires_at' => $reply['expires_at'] ?? null]);

    $qFresh = $db->prepare('SELECT n.*, u1.nama AS dibuat_oleh_nama, u2.nama AS diekstrak_oleh_nama FROM netflix_cookie_ekstrak n LEFT JOIN pengguna u1 ON u1.id=n.dibuat_oleh LEFT JOIN pengguna u2 ON u2.id=n.diekstrak_oleh WHERE n.id=?');
    $qFresh->execute([$id]);
    $fresh = $qFresh->fetch();
    Respons::ok(formatBarisNetflixEkstrak($fresh, $isOperator), 'Link akses PC, Mobile, dan TV berhasil diambil dari bot ekstrak.');
  }

  // ==================== ROUTE PENCATATAN PENJUALAN KHUSUS NETFLIX (1U1P Rp 15.000 vs ANTI LIMIT Rp 20.000) ====================
  if ($path === '/api/netflix-penjualan/ekspor.csv' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $rows = $db->query("SELECT p.nomor, p.dibuat_pada, p.paket, p.harga_jual, p.nama_pembeli, p.kontak_pembeli, p.profil_pin, p.durasi_hari, p.mulai_pada, p.berakhir_pada, p.metode_bayar, p.status_bayar, COALESCE(s.label, '-') AS slot_cookie, COALESCE(u.nama, '-') AS petugas FROM netflix_penjualan p LEFT JOIN netflix_cookie_ekstrak s ON s.id = p.cookie_slot_id LEFT JOIN pengguna u ON u.id = p.dibuat_oleh ORDER BY p.id DESC LIMIT 1000")->fetchAll();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="passplay-penjualan-netflix-' . gmdate('Ymd') . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Nomor', 'Waktu UTC', 'Paket', 'Harga Jual', 'Pembeli', 'Kontak', 'Profil/PIN', 'Durasi (Hari)', 'Mulai', 'Berakhir', 'Metode Bayar', 'Status Bayar', 'Slot Cookie', 'Petugas'], ',', '"', '');
    $safe = static function ($v): string {
      $s = (string)$v;
      return preg_match('/^[=+@\-\t\r]/', $s) ? ("'" . $s) : $s;
    };
    foreach ($rows as $row) {
      $row['paket'] = $row['paket'] === 'anti_limit' ? 'Anti Limit' : '1U1P';
      $cells = array_values($row);
      foreach ($cells as &$c) $c = $safe($c);
      unset($c);
      fputcsv($out, $cells, ',', '"', '');
    }
    fclose($out);
    exit;
  }

  if ($path === '/api/netflix-penjualan' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $paketFilter = trim((string)($_GET['paket'] ?? ''));
    $where = '';
    $params = [];
    if (in_array($paketFilter, ['1u1p', 'anti_limit'], true)) {
      $where = 'WHERE p.paket = ?';
      $params[] = $paketFilter;
    }
    $q = $db->prepare("SELECT p.*, s.label AS slot_label, u.nama AS dibuat_oleh_nama FROM netflix_penjualan p LEFT JOIN netflix_cookie_ekstrak s ON s.id = p.cookie_slot_id LEFT JOIN pengguna u ON u.id = p.dibuat_oleh {$where} ORDER BY p.id DESC LIMIT 300");
    $q->execute($params);
    $rows = $q->fetchAll();
    foreach ($rows as &$r) {
      $r['harga_jual'] = (float)$r['harga_jual'];
      $r['durasi_hari'] = (int)$r['durasi_hari'];
    }
    unset($r);
    Respons::ok([
      'items' => $rows,
      'ringkasan' => ringkasanPenjualanNetflix($db),
    ]);
  }

  if ($path === '/api/netflix-penjualan' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $paket = (string)($body['paket'] ?? '');
    if (!in_array($paket, ['1u1p', 'anti_limit'], true)) {
      Respons::fail(422, 'Paket Netflix wajib dipilih: 1u1p atau anti_limit.');
    }
    $namaPembeli = trim((string)($body['nama_pembeli'] ?? ''));
    if ($namaPembeli === '' || mb_strlen($namaPembeli) > 150) {
      Respons::fail(422, 'Nama pembeli wajib diisi (maksimal 150 karakter).');
    }
    $kontak = trim((string)($body['kontak_pembeli'] ?? ''));
    $profilPin = trim((string)($body['profil_pin'] ?? ''));
    $metode = trim((string)($body['metode_bayar'] ?? 'QRIS')) ?: 'QRIS';
    $catatan = trim((string)($body['catatan'] ?? ''));
    $statusBayar = (string)($body['status_bayar'] ?? 'lunas');
    if (!in_array($statusBayar, ['lunas', 'belum_bayar'], true)) {
      Respons::fail(422, 'Status bayar awal harus lunas atau belum_bayar.');
    }
    $durasiHari = max(1, min(3650, (int)($body['durasi_hari'] ?? 30)));
    $mulaiRaw = trim((string)($body['mulai_pada'] ?? (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d')));
    $mulaiDate = DateTimeImmutable::createFromFormat('!Y-m-d', $mulaiRaw, new DateTimeZone('Asia/Jakarta'));
    if (!$mulaiDate || $mulaiDate->format('Y-m-d') !== $mulaiRaw) {
      Respons::fail(422, 'Tanggal mulai langganan tidak valid.');
    }
    $berakhirStr = $mulaiDate->modify("+{$durasiHari} days")->format('Y-m-d');

    $hargaDefault = hargaStandarPaketNetflix($paket);
    $isManager = in_array($u['peran'] ?? '', ['pemilik', 'admin'], true);
    $hargaJual = ($isManager && isset($body['harga_jual']) && is_numeric($body['harga_jual']) && (float)$body['harga_jual'] >= 0)
      ? (float)$body['harga_jual']
      : $hargaDefault;

    $slotIdInput = !empty($body['cookie_slot_id']) ? (int)$body['cookie_slot_id'] : null;

    $db->beginTransaction();
    try {
      if ($slotIdInput !== null && $slotIdInput > 0) {
        $qSlot = $db->prepare('SELECT * FROM netflix_cookie_ekstrak WHERE id = ? FOR UPDATE');
        $qSlot->execute([$slotIdInput]);
        $slot = $qSlot->fetch();
        if (!$slot || empty($slot['aktif'])) {
          throw new DomainException('Slot cookie Netflix terpilih tidak ditemukan atau nonaktif.');
        }
        if ((string)$slot['tipe_stok'] !== 'campuran' && (string)$slot['tipe_stok'] !== $paket) {
          $labelStok = $slot['tipe_stok'] === 'anti_limit' ? 'Anti Limit' : '1U1P';
          $labelReq = $paket === 'anti_limit' ? 'Anti Limit' : '1U1P';
          throw new DomainException("Slot \"{$slot['label']}\" khusus tipe {$labelStok}, tidak sesuai dengan paket {$labelReq}.");
        }
        if ((int)$slot['terpakai'] >= (int)$slot['kuota_maks']) {
          throw new DomainException("Kuota stok pada slot \"{$slot['label']}\" sudah penuh ({$slot['terpakai']}/{$slot['kuota_maks']}).");
        }
        $db->prepare('UPDATE netflix_cookie_ekstrak SET terpakai = terpakai + 1, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([$slotIdInput]);
      }

      $nomor = 'NF-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
      $ins = $db->prepare('INSERT INTO netflix_penjualan(nomor, cookie_slot_id, paket, harga_jual, nama_pembeli, kontak_pembeli, profil_pin, durasi_hari, mulai_pada, berakhir_pada, metode_bayar, status_bayar, catatan, dibuat_oleh) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
      $ins->execute([
        $nomor,
        $slotIdInput ?: null,
        $paket,
        $hargaJual,
        $namaPembeli,
        $kontak !== '' ? mb_substr($kontak, 0, 60) : null,
        $profilPin !== '' ? mb_substr($profilPin, 0, 100) : null,
        $durasiHari,
        $mulaiRaw,
        $berakhirStr,
        mb_substr($metode, 0, 50),
        $statusBayar,
        $catatan !== '' ? mb_substr($catatan, 0, 255) : null,
        (int)$u['id'],
      ]);
      $newSaleId = (int)$db->lastInsertId();
      $audit('catat_penjualan_netflix', 'netflix_penjualan', $newSaleId, ['nomor' => $nomor, 'paket' => $paket, 'harga_jual' => $hargaJual, 'cookie_slot_id' => $slotIdInput]);
      $db->commit();

      $qOut = $db->prepare('SELECT p.*, s.label AS slot_label, u.nama AS dibuat_oleh_nama FROM netflix_penjualan p LEFT JOIN netflix_cookie_ekstrak s ON s.id = p.cookie_slot_id LEFT JOIN pengguna u ON u.id = p.dibuat_oleh WHERE p.id = ?');
      $qOut->execute([$newSaleId]);
      $saleRow = $qOut->fetch();
      Respons::created([
        'item' => $saleRow,
        'ringkasan' => ringkasanPenjualanNetflix($db),
      ], 'Penjualan Netflix berhasil dicatat.');
    } catch (DomainException $e) {
      $db->rollBack();
      Respons::fail(422, $e->getMessage());
    } catch (Throwable $e) {
      $db->rollBack();
      throw $e;
    }
  }

  if (preg_match('#^/api/netflix-penjualan/(\d+)$#', $path, $m) && $method === 'PATCH') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $saleId = (int)$m[1];
    $newStatus = (string)($body['status_bayar'] ?? '');
    if (!in_array($newStatus, ['lunas', 'belum_bayar', 'refund'], true)) {
      Respons::fail(422, 'Status bayar penjualan tidak valid.');
    }
    $isManager = in_array($u['peran'] ?? '', ['pemilik', 'admin'], true);
    if ($newStatus === 'refund' && !$isManager) {
      Respons::fail(403, 'Hanya Owner atau Admin yang dapat melakukan refund penjualan.');
    }
    $db->beginTransaction();
    try {
      $q = $db->prepare('SELECT * FROM netflix_penjualan WHERE id = ? FOR UPDATE');
      $q->execute([$saleId]);
      $sale = $q->fetch();
      if (!$sale) throw new DomainException('Catatan penjualan Netflix tidak ditemukan.');
      $oldStatus = (string)$sale['status_bayar'];
      if ($oldStatus === $newStatus) {
        $db->commit();
        Respons::ok(['ringkasan' => ringkasanPenjualanNetflix($db)], 'Status penjualan sudah sesuai.');
      }
      if ($newStatus === 'refund' && !empty($sale['cookie_slot_id'])) {
        $db->prepare('UPDATE netflix_cookie_ekstrak SET terpakai = GREATEST(0, terpakai - 1), diubah_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([(int)$sale['cookie_slot_id']]);
      } elseif ($oldStatus === 'refund' && $newStatus !== 'refund' && !empty($sale['cookie_slot_id'])) {
        $qSlot = $db->prepare('SELECT kuota_maks, terpakai FROM netflix_cookie_ekstrak WHERE id = ? FOR UPDATE');
        $qSlot->execute([(int)$sale['cookie_slot_id']]);
        $sl = $qSlot->fetch();
        if ($sl && (int)$sl['terpakai'] < (int)$sl['kuota_maks']) {
          $db->prepare('UPDATE netflix_cookie_ekstrak SET terpakai = terpakai + 1, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([(int)$sale['cookie_slot_id']]);
        }
      }
      $db->prepare('UPDATE netflix_penjualan SET status_bayar = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')->execute([$newStatus, $saleId]);
      $audit('ubah_status_penjualan_netflix', 'netflix_penjualan', $saleId, ['dari' => $oldStatus, 'ke' => $newStatus]);
      $db->commit();
      Respons::ok(['ringkasan' => ringkasanPenjualanNetflix($db)], 'Status pembayaran Netflix berhasil diperbarui.');
    } catch (DomainException $e) {
      $db->rollBack();
      Respons::fail(422, $e->getMessage());
    } catch (Throwable $e) {
      $db->rollBack();
      throw $e;
    }
  }

  // ==================== LAYANAN PRODUK SUPPLIER (ADMIN) ====================
  if ($path === '/api/layanan-supplier' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $rows = $db->query("SELECT l.*, k.nama_supplier, k.username_bot, k.aktif AS konektor_aktif, k.katalog_terakhir_json FROM layanan_produk_supplier l JOIN konektor_supplier k ON k.id=l.konektor_id ORDER BY l.diubah_pada DESC, l.id DESC")->fetchAll();
    foreach ($rows as &$row) {
      $row['harga_reseller'] = $row['harga_reseller'] !== null ? (float)$row['harga_reseller'] : null;
      $row['alur_teruji_qris'] = apakahKonektorPunyaAlurQrisTeruji($db, [
        'id' => (int)$row['konektor_id'],
        'katalog_terakhir_json' => $row['katalog_terakhir_json'] ?? null,
      ], $decode);
      $row['konektor_aktif'] = ((int)($row['konektor_aktif'] ?? 0)) === 1;
      unset($row['katalog_terakhir_json']);
    }
    unset($row);
    Respons::ok($rows);
  }
  if ($path === '/api/layanan-supplier' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $konId = (int)($body['konektor_id'] ?? 0);
    if ($konId <= 0) Respons::fail(422, 'Konektor bot supplier wajib dipilih.');
    $qKon = $db->prepare('SELECT id, nama_supplier, username_bot, aktif, katalog_terakhir_json FROM konektor_supplier WHERE id=? LIMIT 1');
    $qKon->execute([$konId]);
    $kon = $qKon->fetch();
    if (!$kon) Respons::fail(404, 'Konektor supplier tidak ditemukan.');
    $validated = validasiInputLayananSupplier($db, $kon, $body, $decode);
    $snapshot = $decode($kon['katalog_terakhir_json'] ?? null);
    $draft = trim((string)($snapshot['cuplikan_teks'] ?? ''));
    denganIdempotenUmum($db, 'POST /api/layanan-supplier', (int)$u['id'], $body, function () use ($db, $konId, $validated, $draft, $u, $audit) {
      $slugBase = trim((string)preg_replace('/[^a-z0-9]+/i', '-', strtolower($validated['nama'])), '-');
      $slug = ($slugBase ?: 'layanan') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
      $ins = $db->prepare('INSERT INTO layanan_produk_supplier(konektor_id,nama,slug,deskripsi,data_diperlukan,syarat_ketentuan,draft_percakapan_awal,harga_reseller,aktif,alur_ditetapkan,dibuat_oleh,diubah_pada) VALUES(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())');
      $ins->execute([
        $konId,
        $validated['nama'],
        $slug,
        $validated['deskripsi'],
        $validated['data_diperlukan'],
        $validated['syarat_ketentuan'],
        $draft !== '' ? $draft : null,
        $validated['harga_reseller'],
        $validated['aktif'],
        $validated['alur_ditetapkan'],
        (int)$u['id'],
      ]);
      $id = (int)$db->lastInsertId();
      $audit('buat_layanan_supplier', 'layanan_produk_supplier', $id, [
        'konektor_id' => $konId,
        'nama' => $validated['nama'],
        'aktif' => $validated['aktif'],
        'alur_ditetapkan' => $validated['alur_ditetapkan'],
      ]);
      return [
        'status' => 201,
        'data' => ['id' => $id, 'draft_percakapan_awal' => $draft],
        'pesan' => $validated['aktif'] ? 'Layanan dibuat dan langsung ditampilkan ke reseller.' : 'Layanan dibuat. Tinjau draf percakapan bot sebelum dipublikasikan.',
      ];
    });
  }
  if (preg_match('#^/api/layanan-supplier/(\d+)$#', $path, $m) && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $qLayanan = $db->prepare('SELECT l.id, l.konektor_id, k.nama_supplier, k.username_bot, k.aktif AS konektor_aktif, k.katalog_terakhir_json FROM layanan_produk_supplier l JOIN konektor_supplier k ON k.id=l.konektor_id WHERE l.id=? LIMIT 1');
    $qLayanan->execute([$id]);
    $layanan = $qLayanan->fetch();
    if (!$layanan) Respons::fail(404, 'Layanan tidak ditemukan.');
    $konRow = [
      'id' => (int)$layanan['konektor_id'],
      'nama_supplier' => $layanan['nama_supplier'],
      'username_bot' => $layanan['username_bot'],
      'aktif' => $layanan['konektor_aktif'],
      'katalog_terakhir_json' => $layanan['katalog_terakhir_json'] ?? null,
    ];
    $validated = validasiInputLayananSupplier($db, $konRow, $body, $decode);
    $stmt = $db->prepare('UPDATE layanan_produk_supplier SET nama=?,deskripsi=?,data_diperlukan=?,syarat_ketentuan=?,harga_reseller=?,aktif=?,alur_ditetapkan=?,diubah_pada=UTC_TIMESTAMP() WHERE id=?');
    $stmt->execute([
      $validated['nama'],
      $validated['deskripsi'],
      $validated['data_diperlukan'],
      $validated['syarat_ketentuan'],
      $validated['harga_reseller'],
      $validated['aktif'],
      $validated['alur_ditetapkan'],
      $id,
    ]);
    $audit('ubah_layanan_supplier', 'layanan_produk_supplier', $id, [
      'nama' => $validated['nama'],
      'aktif' => $validated['aktif'],
      'alur_ditetapkan' => $validated['alur_ditetapkan'],
    ]);
    Respons::ok([], 'Layanan produk supplier diperbarui.');
  }
  if (preg_match('#^/api/layanan-supplier/(\d+)$#', $path, $m) && $method === 'DELETE') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $id = (int)$m[1];
    $qDel = $db->prepare('DELETE FROM layanan_produk_supplier WHERE id = ?');
    $qDel->execute([$id]);
    if ($qDel->rowCount() === 0) Respons::fail(404, 'Layanan tidak ditemukan.');
    $audit('hapus_layanan_supplier', 'layanan_produk_supplier', $id);
    Respons::ok([], 'Layanan produk supplier dihapus.');
  }

  // ==================== PORTAL RESELLER NETFLIX (SALDO + QRIS GOPAY + ZERO COOKIE) ====================
  if ($path === '/api/reseller/ringkasan' && $method === 'GET') {
    Autentikasi::requireRole(['reseller']);
    $uid = (int)$u['id'];
    ResellerCanvaPublik::pastikanDompet($db, $uid);
    $db->exec("UPDATE reseller_topup SET status = 'kedaluwarsa' WHERE status = 'menunggu' AND kedaluwarsa_pada <= UTC_TIMESTAMP()");

    $cfgRes = ResellerCanvaPublik::muatPengaturan($db);
    $dompet = $db->prepare('SELECT saldo, total_topup, total_belanja, diperbarui_pada FROM reseller_dompet WHERE user_id = ?');
    $dompet->execute([$uid]);
    $w = $dompet->fetch() ?: ['saldo' => 0, 'total_topup' => 0, 'total_belanja' => 0];
    $saldoSaatIni = (float)$w['saldo'];
    $harga1u1p = (float)$cfgRes['reseller_harga_1u1p'];
    $hargaAntiLimit = (float)$cfgRes['reseller_harga_anti_limit'];
    $hargaFullGaransi = (float)$cfgRes['reseller_harga_full_garansi'];
    $qKontakReseller = $db->prepare('SELECT kontak FROM pengguna WHERE id = ? LIMIT 1');
    $qKontakReseller->execute([$uid]);
    $kontakReseller = (string)($qKontakReseller->fetchColumn() ?: '');

    $merchantNama = '';
    $qrisReady = false;
    if ($cfgRes['qris_gopay_merchant_raw'] !== '') {
      try {
        $infoQr = QrisDinamis::validasiQris($cfgRes['qris_gopay_merchant_raw']);
        $merchantNama = $infoQr['merchant_nama'];
        $qrisReady = true;
      } catch (Throwable) {
        $qrisReady = false;
      }
    }

    $qOrders = $db->prepare('SELECT id, nomor, paket, perangkat, harga_bayar, nama_pembeli, link_akses, expires_at, refresh_terpakai, status, dibuat_pada FROM reseller_netflix_order WHERE user_id = ? ORDER BY id DESC LIMIT 50');
    $qOrders->execute([$uid]);
    $orders = $qOrders->fetchAll();
    foreach ($orders as &$ord) {
      $ord['harga_bayar'] = (float)$ord['harga_bayar'];
      $ord['refresh_terpakai'] = (int)$ord['refresh_terpakai'];
      $ord['bisa_refresh'] = ($ord['status'] === 'aktif' && $ord['refresh_terpakai'] < 1 && strtotime($ord['dibuat_pada'] . ' UTC') >= (time() - 900));
    }
    unset($ord);

    $qTopups = $db->prepare('SELECT id, nomor, nominal_dasar, kode_unik, total_bayar, qris_payload, status, metode, kedaluwarsa_pada, dibayar_pada, dibuat_pada FROM reseller_topup WHERE user_id = ? ORDER BY id DESC LIMIT 30');
    $qTopups->execute([$uid]);
    $topups = $qTopups->fetchAll();
    foreach ($topups as &$tp) {
      $tp['nominal_dasar'] = (float)$tp['nominal_dasar'];
      $tp['total_bayar'] = (float)$tp['total_bayar'];
      $tp['kode_unik'] = (int)$tp['kode_unik'];
    }
    unset($tp);

    $qMut = $db->prepare('SELECT id, jenis, nominal, saldo_sebelum, saldo_sesudah, referensi, keterangan, dibuat_pada FROM reseller_mutasi_saldo WHERE user_id = ? ORDER BY id DESC LIMIT 40');
    $qMut->execute([$uid]);
    $mutasi = $qMut->fetchAll();

    $qRef = $db->prepare('SELECT id, nomor, nominal, bank, rekening, nama_pemilik, alasan, status, diproses_pada, dibuat_pada FROM reseller_refund_pengajuan WHERE user_id = ? ORDER BY id DESC LIMIT 20');
    $qRef->execute([$uid]);
    $refundRequests = $qRef->fetchAll();
    foreach ($refundRequests as &$rr) {
      $rr['nominal'] = (float)$rr['nominal'];
    }
    unset($rr);

    $qWar = $db->prepare('SELECT k.id, k.nomor, k.order_awal_id, o.nomor AS order_nomor, k.alasan, k.status, k.diproses_pada, k.dibuat_pada FROM reseller_klaim_garansi k LEFT JOIN reseller_netflix_order o ON o.id = k.order_awal_id WHERE k.user_id = ? ORDER BY k.id DESC LIMIT 20');
    $qWar->execute([$uid]);
    $warrantyClaims = $qWar->fetchAll();
    // Data publik saja; jangan pernah mengirim bot, slug internal, alur, atau draf percakapan supplier ke reseller.
    $layananSupplier = $db->query("SELECT l.id, l.nama, l.deskripsi, l.data_diperlukan, l.syarat_ketentuan, l.harga_reseller FROM layanan_produk_supplier l JOIN konektor_supplier k ON k.id=l.konektor_id WHERE l.aktif=1 AND l.alur_ditetapkan=1 AND l.harga_reseller IS NOT NULL AND l.harga_reseller > 0 AND k.aktif=1 ORDER BY l.nama ASC")->fetchAll();
    foreach ($layananSupplier as &$layanan) $layanan['harga_reseller'] = (float)$layanan['harga_reseller'];
    unset($layanan);

    Respons::ok([
      'saldo' => $saldoSaatIni,
      'total_topup' => (float)$w['total_topup'],
      'total_belanja' => (float)$w['total_belanja'],
      'harga_paket' => [
        '1u1p' => $harga1u1p,
        'anti_limit' => $hargaAntiLimit,
        'full_garansi' => $hargaFullGaransi,
      ],
      // UI memakai data ini untuk menutup pengambilan paket baru jika saldo tidak cukup.
      // Endpoint aktivasi tetap memverifikasi saldo lagi di dalam transaksi.
      'akses_aktivasi' => [
        '1u1p' => $saldoSaatIni >= $harga1u1p,
        'anti_limit' => $saldoSaatIni >= $hargaAntiLimit,
        'full_garansi' => $saldoSaatIni >= $hargaFullGaransi,
        'terbuka' => $saldoSaatIni >= min($harga1u1p, $hargaAntiLimit),
      ],
      'kuota_tersedia' => ResellerCanvaPublik::hitungKuotaNetflixTersedia($db),
      'layanan_supplier' => $layananSupplier,
      'topup' => [
        'qris_terkonfigurasi' => $qrisReady,
        'merchant_nama' => $merchantNama,
        'min_nominal' => 1000,
        'maks_nominal' => $cfgRes['topup_maks_nominal'],
      ],
      'refund' => [
        'admin_whatsapp' => $cfgRes['reseller_refund_whatsapp'],
        'kontak_akun' => $kontakReseller,
      ],
      'problem' => [
        'admin_whatsapp' => $cfgRes['reseller_problem_whatsapp'],
      ],
      'garansi' => [
        'admin_whatsapp' => $cfgRes['reseller_refund_whatsapp'],
        'karyawan_whatsapp' => $cfgRes['reseller_garansi_whatsapp_karyawan'],
      ],
      'orders' => $orders,
      'topups' => $topups,
      'mutasi' => $mutasi,
      'refund_requests' => $refundRequests,
      'warranty_claims' => $warrantyClaims,
    ]);
  }

  if (preg_match('#^/api/reseller/garansi/(\d+)/klaim$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['reseller']);
    $uid = (int)$u['id']; $orderId = (int)$m[1];
    $alasan = mb_substr(trim(strip_tags((string)($body['alasan'] ?? ''))), 0, 300);
    if (mb_strlen($alasan) < 8) Respons::fail(422, 'Alasan klaim garansi minimal 8 karakter.');
    $q = $db->prepare("SELECT id, nomor, dibuat_pada FROM reseller_netflix_order WHERE id=? AND user_id=? AND paket='full_garansi' AND status='aktif' LIMIT 1");
    $q->execute([$orderId, $uid]); $order = $q->fetch();
    if (!$order) Respons::fail(404, 'Pesanan Full Garansi tidak ditemukan.');
    if (strtotime($order['dibuat_pada'] . ' UTC') < time() - (28 * 86400)) Respons::fail(422, 'Masa garansi 28 hari untuk pesanan ini sudah berakhir.');
    try {
      $nomor = 'KLG-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
      $db->prepare('INSERT INTO reseller_klaim_garansi(nomor,order_awal_id,user_id,alasan) VALUES(?,?,?,?)')->execute([$nomor, $orderId, $uid, $alasan]);
      $id = (int)$db->lastInsertId();
      $audit('klaim_garansi_reseller', 'reseller_klaim_garansi', $id, ['nomor'=>$nomor, 'order_awal_id'=>$orderId]);
      kirimNotifPemilikAdmin($db, 'klaim_garansi_reseller', "Klaim Full Garansi · {$nomor}", "{$u['nama']} mengajukan klaim garansi untuk order {$order['nomor']}: {$alasan}");
      $cfg = ResellerCanvaPublik::muatPengaturan($db);
      Respons::created(['nomor'=>$nomor, 'admin_whatsapp'=>$cfg['reseller_refund_whatsapp'], 'karyawan_whatsapp'=>$cfg['reseller_garansi_whatsapp_karyawan']], 'Klaim garansi tercatat dan menunggu verifikasi.');
    } catch (PDOException $e) { Respons::fail(422, 'Klaim untuk pesanan ini sudah pernah diajukan.'); }
  }

  if ($path === '/api/reseller/refund/pengajuan' && $method === 'POST') {
    Autentikasi::requireRole(['reseller']);
    $uid = (int)$u['id'];
    $nominalRaw = $body['nominal'] ?? null;
    if (!is_numeric($nominalRaw) || (float)$nominalRaw !== (float)(int)$nominalRaw) {
      Respons::fail(422, 'Nominal refund harus berupa rupiah bulat.');
    }
    $nominal = (int)$nominalRaw;
    $bank = mb_substr(trim(strip_tags((string)($body['bank'] ?? ''))), 0, 100);
    $rekening = mb_substr(preg_replace('/[^0-9A-Za-z .-]/', '', (string)($body['rekening'] ?? '')) ?? '', 0, 100);
    $namaPemilik = mb_substr(trim(strip_tags((string)($body['nama_pemilik'] ?? ''))), 0, 120);
    $alasan = mb_substr(trim(strip_tags((string)($body['alasan'] ?? ''))), 0, 300);
    if ($nominal < 1000 || $bank === '' || strlen($rekening) < 4 || $namaPemilik === '' || mb_strlen($alasan) < 8) {
      Respons::fail(422, 'Data pengajuan refund belum lengkap atau tidak valid.');
    }
    $db->beginTransaction();
    try {
      ResellerCanvaPublik::pastikanDompet($db, $uid);
      $pending = $db->prepare("SELECT id FROM reseller_refund_pengajuan WHERE user_id = ? AND status = 'menunggu' LIMIT 1 FOR UPDATE");
      $pending->execute([$uid]);
      if ($pending->fetch()) throw new DomainException('Masih ada pengajuan refund yang menunggu verifikasi admin.');
      $qWal = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ? FOR UPDATE');
      $qWal->execute([$uid]);
      $saldoSebelum = (float)$qWal->fetchColumn();
      if ($saldoSebelum < $nominal) throw new DomainException('Saldo tidak mencukupi untuk nominal refund yang diajukan.');
      $nomor = 'RFD-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
      $saldoSesudah = $saldoSebelum - $nominal;
      $db->prepare('INSERT INTO reseller_refund_pengajuan(nomor,user_id,nominal,bank,rekening,nama_pemilik,alasan) VALUES(?,?,?,?,?,?,?)')->execute([$nomor, $uid, $nominal, $bank, $rekening, $namaPemilik, $alasan]);
      $refundId = (int)$db->lastInsertId();
      $db->prepare('UPDATE reseller_dompet SET saldo = ?, diperbarui_pada = UTC_TIMESTAMP() WHERE user_id = ?')->execute([$saldoSesudah, $uid]);
      $db->prepare("INSERT INTO reseller_mutasi_saldo(user_id,jenis,nominal,saldo_sebelum,saldo_sesudah,referensi,keterangan,dibuat_oleh) VALUES(?, 'refund_pengajuan', ?, ?, ?, ?, ?, ?)")->execute([$uid, -$nominal, $saldoSebelum, $saldoSesudah, $nomor, 'Saldo ditahan untuk pengajuan refund', $uid]);
      $audit('ajukan_refund_reseller', 'reseller_refund_pengajuan', $refundId, ['nomor' => $nomor, 'nominal' => $nominal]);
      $db->commit();
      kirimNotifPemilikAdmin($db, 'refund_reseller_baru', "Pengajuan Refund Saldo · {$nomor}", "{$u['nama']} mengajukan refund Rp " . number_format($nominal, 0, ',', '.') . " ke {$bank} ({$rekening} a.n. {$namaPemilik}).");
      Respons::created(['nomor' => $nomor, 'nominal' => $nominal, 'saldo_sesudah' => $saldoSesudah], 'Pengajuan refund tercatat. Saldo terkait sedang ditahan untuk verifikasi.');
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }
  }

  if ($path === '/api/reseller/topup' && $method === 'POST') {
    Autentikasi::requireRole(['reseller']);
    $uid = (int)$u['id'];
    $cfgRes = ResellerCanvaPublik::muatPengaturan($db);
    if ($cfgRes['qris_gopay_merchant_raw'] === '') {
      Respons::fail(422, 'QRIS dukungan belum tersedia.');
    }
    $infoQr = QrisDinamis::validasiQris($cfgRes['qris_gopay_merchant_raw']);
    $nominalRaw = $body['nominal'] ?? null;
    if (!is_numeric($nominalRaw) || !is_finite((float)$nominalRaw)) {
      Respons::fail(422, 'Nominal top-up tidak valid.');
    }
    $nominalDasar = (int)round((float)$nominalRaw);
    $maksNominal = (int)$cfgRes['topup_maks_nominal'];
    if ($nominalDasar < 1000 || $nominalDasar > $maksNominal) {
      Respons::fail(422, 'Nominal top-up harus antara Rp 1.000 hingga Rp ' . number_format($maksNominal, 0, ',', '.') . '.');
    }

    // Jaga total_bayar tetap <= maksNominal (Rp 100.000) agar UMI 0% MDR tetap akurat
    $basis = min($nominalDasar, max(1000, $maksNominal - 1000));

    $createdTopup = ResellerCanvaPublik::withNamedLock($db, 'passplay_topup_nominal', 5, function () use ($db, $uid, $cfgRes, $infoQr, $nominalDasar, $maksNominal, $basis, $audit) {
      $db->exec("UPDATE reseller_topup SET status = 'kedaluwarsa' WHERE status = 'menunggu' AND kedaluwarsa_pada <= UTC_TIMESTAMP()");
      $qPendingCnt = $db->prepare("SELECT COUNT(*) FROM reseller_topup WHERE user_id = ? AND status = 'menunggu' AND kedaluwarsa_pada > UTC_TIMESTAMP()");
      $qPendingCnt->execute([$uid]);
      if ((int)$qPendingCnt->fetchColumn() >= 3) {
        Respons::fail(422, 'Anda memiliki 3 tagihan top-up yang masih menunggu pembayaran. Selesaikan atau batalkan terlebih dahulu.');
      }

      $db->beginTransaction();
      try {
        $usedSet = array_flip(array_map('intval', $db->query("SELECT ROUND(total_bayar) FROM reseller_topup WHERE status = 'menunggu' AND kedaluwarsa_pada > UTC_TIMESTAMP()")->fetchAll(PDO::FETCH_COLUMN)));
        $kodeUnik = 0;
        $totalBayar = 0;
        for ($try = 0; $try < 60; $try++) {
          $candKode = random_int(101, 999);
          $candTotal = $basis + $candKode;
          if ($candTotal <= $maksNominal && !isset($usedSet[$candTotal])) {
            $kodeUnik = $candKode;
            $totalBayar = $candTotal;
            break;
          }
        }
        if ($kodeUnik <= 0) {
          throw new DomainException('Kombinasi kode unik top-up sedang padat. Coba nominal sedikit berbeda (mis. kurang/tambah Rp 1.000).');
        }

        $qrisDyn = QrisDinamis::buatDinamis($cfgRes['qris_gopay_merchant_raw'], $totalBayar);
        $nomor = 'TP-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $expUtc = gmdate('Y-m-d H:i:s', time() + 1800);
        $ins = $db->prepare("INSERT INTO reseller_topup(nomor, user_id, nominal_dasar, kode_unik, total_bayar, qris_payload, status, metode, kedaluwarsa_pada) VALUES(?, ?, ?, ?, ?, ?, 'menunggu', 'qris_gopay', ?)");
        $ins->execute([$nomor, $uid, $nominalDasar, $kodeUnik, $totalBayar, $qrisDyn, $expUtc]);
        $newTopId = (int)$db->lastInsertId();
        $audit('buat_topup_reseller', 'reseller_topup', $newTopId, ['nomor' => $nomor, 'total_bayar' => $totalBayar]);
        $db->commit();

        return [
          'id' => $newTopId,
          'nomor' => $nomor,
          'nominal_dasar' => $nominalDasar,
          'kode_unik' => $kodeUnik,
          'total_bayar' => $totalBayar,
          'qris_payload' => $qrisDyn,
          'merchant_nama' => $infoQr['merchant_nama'],
          'kedaluwarsa_pada' => $expUtc,
        ];
      } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
      }
    });

    kirimNotifPemilikAdmin($db, 'topup_reseller_baru', "Tagihan Top-Up Baru · {$createdTopup['nomor']}", "{$u['nama']} membuat tagihan QRIS GoPay sebesar Rp " . number_format((float)$createdTopup['total_bayar'], 0, ',', '.') . '.');
    Respons::created($createdTopup, 'Tagihan QRIS GoPay siap dibayar.');
  }

  if (preg_match('#^/api/reseller/topup/(\d+)/batal$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['reseller']);
    $topId = (int)$m[1];
    $q = $db->prepare("UPDATE reseller_topup SET status = 'dibatalkan' WHERE id = ? AND user_id = ? AND status = 'menunggu'");
    $q->execute([$topId, (int)$u['id']]);
    if ($q->rowCount() === 0) Respons::fail(422, 'Tagihan tidak ditemukan atau tidak lagi berstatus menunggu.');
    $audit('batal_topup_reseller', 'reseller_topup', $topId);
    Respons::ok([], 'Tagihan top-up berhasil dibatalkan.');
  }

  if ($path === '/api/reseller/netflix/aktifkan' && $method === 'POST') {
    Autentikasi::requireRole(['reseller']);
    $uid = (int)$u['id'];
    $paket = (string)($body['paket'] ?? '');
    $perangkat = (string)($body['perangkat'] ?? '');
    $namaPembeli = trim(strip_tags((string)($body['nama_pembeli'] ?? '')));
    $setujuKetentuan = ($body['setuju_ketentuan'] ?? false) === true;
    if (!in_array($paket, ['1u1p', 'anti_limit', 'full_garansi'], true)) {
      Respons::fail(422, 'Pilih paket Netflix terlebih dahulu.');
    }
    if (!in_array($perangkat, ['pc', 'mobile', 'tv'], true)) {
      Respons::fail(422, 'Pilih 1 perangkat login yang akan digunakan: PC, Mobile, atau TV.');
    }
    if (mb_strlen($namaPembeli) > 100 || preg_match('/[\x00-\x1F\x7F]/u', $namaPembeli)) {
      Respons::fail(422, 'Catatan/nama pembeli maksimal 100 karakter.');
    }
    if (!$setujuKetentuan) {
      Respons::fail(422, 'Anda harus menyetujui ketentuan pembelian sebelum aktivasi Netflix.');
    }

    $orderCreated = ResellerCanvaPublik::withNamedLock(
      $db,
      'passplay_reseller_act_' . $uid,
      2,
      function () use ($db, $uid, $u, $paket, $perangkat, $namaPembeli, $setujuKetentuan, $audit) {
        $qCool = $db->prepare('SELECT COUNT(*) FROM reseller_netflix_order WHERE user_id = ? AND dibuat_pada > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 SECOND)');
        $qCool->execute([$uid]);
        if ((int)$qCool->fetchColumn() > 0) {
          Respons::fail(429, 'Mohon tunggu 10 detik antar aktivasi untuk menjaga kestabilan sistem.');
        }

        $cfgRes = ResellerCanvaPublik::muatPengaturan($db);
        $hargaReseller = $paket === '1u1p' ? (float)$cfgRes['reseller_harga_1u1p'] : ($paket === 'full_garansi' ? (float)$cfgRes['reseller_harga_full_garansi'] : (float)$cfgRes['reseller_harga_anti_limit']);
        ResellerCanvaPublik::pastikanDompet($db, $uid);
        $qSaldo = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ?');
        $qSaldo->execute([$uid]);
        if ((float)$qSaldo->fetchColumn() < $hargaReseller) {
          Respons::fail(422, 'Saldo Anda belum mencukupi (butuh ' . 'Rp ' . number_format($hargaReseller, 0, ',', '.') . '). Silakan top up terlebih dahulu.');
        }

        $qSlots = $db->prepare("SELECT * FROM netflix_cookie_ekstrak WHERE aktif = 1 AND status <> 'tidak_valid' AND (tipe_stok = ? OR tipe_stok = 'campuran') AND terpakai < kuota_maks AND TRIM(COALESCE(cookie_netflix, '')) <> '' ORDER BY (status = 'valid') DESC, terpakai ASC, id ASC LIMIT 4");
        $qSlots->execute([$paket === 'full_garansi' ? 'anti_limit' : $paket]);
        $candidates = $qSlots->fetchAll();
        if (empty($candidates)) {
          Respons::fail(422, 'Kuota slot Netflix untuk paket ini sedang habis. Tunggu pengisian stok dari Admin/Owner.');
        }

        $botUser = muatBotEkstrakNetflix($db);
        $lastErr = 'Sistem belum dapat menyiapkan link akses Netflix saat ini.';

        foreach ($candidates as $slot) {
          $slotId = (int)$slot['id'];
          if (!ResellerCanvaPublik::linkSlotMasihSegar($slot, $perangkat)) {
            $slotCookiePlain = RahasiaLokal::decryptSecret((string)$slot['cookie_netflix']);
            $resW = panggilWorkerTelegram('/api/ekstrak-netflix', [
              'username_bot' => $botUser,
              'cookie' => $slotCookiePlain,
              'perintah_awal' => '/start',
              'timeout_detik' => 50,
            ], 95);
            $reply = $resW['data'];
            if (!$resW['ok']) {
              $lastErr = 'Layanan sinkronisasi akses sedang sibuk. Saldo Anda belum dipotong, silakan coba beberapa saat lagi.';
              continue;
            }
            if (empty($reply['valid']) || (empty($reply['link_pc']) && empty($reply['link_mobile']) && empty($reply['link_tv']))) {
              $msgFail = mb_substr((string)($reply['pesan'] ?? 'Sesi akses kedaluwarsa.'), 0, 500);
              $db->prepare("UPDATE netflix_cookie_ekstrak SET status='tidak_valid', expires_at=NULL, link_pc=NULL, link_mobile=NULL, link_tv=NULL, pesan_status=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
                 ->execute([$msgFail, $uid, $slotId]);
              kirimNotifPemilikAdmin($db, 'cookie_netflix_mati', "Slot Netflix Mati saat Klaim Reseller · {$slot['label']}", "Slot {$slot['label']} ditandai tidak valid oleh bot ekstrak saat diminta reseller {$u['nama']}.");
              $lastErr = 'Slot cadangan sedang disiapkan ulang. Silakan coba lagi.';
              continue;
            }
            $db->prepare("UPDATE netflix_cookie_ekstrak SET status='valid', expires_at=?, link_pc=?, link_mobile=?, link_tv=?, pesan_status=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
               ->execute([
                 $reply['expires_at'] ?: null,
                 $reply['link_pc'] ?: null,
                 $reply['link_mobile'] ?: null,
                 $reply['link_tv'] ?: null,
                 mb_substr((string)($reply['pesan'] ?? 'Link akses berhasil diperbarui.'), 0, 500),
                 $uid,
                 $slotId,
               ]);
            $slot['link_pc'] = $reply['link_pc'] ?? null;
            $slot['link_mobile'] = $reply['link_mobile'] ?? null;
            $slot['link_tv'] = $reply['link_tv'] ?? null;
            $slot['expires_at'] = $reply['expires_at'] ?? null;
            $slot['status'] = 'valid';
          }

          $chosenLink = trim((string)($slot['link_' . $perangkat] ?? ''));
          if ($chosenLink === '') {
            $lastErr = 'Tautan khusus perangkat ' . strtoupper($perangkat) . ' tidak tersedia pada slot ini.';
            continue;
          }

          $db->beginTransaction();
          try {
            $qWal = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ? FOR UPDATE');
            $qWal->execute([$uid]);
            $saldoNow = (float)$qWal->fetchColumn();
            if ($saldoNow < $hargaReseller) {
              throw new DomainException('Saldo Anda tidak cukup untuk mengaktifkan paket ini.');
            }

            $qSlLock = $db->prepare('SELECT id, aktif, status, kuota_maks, terpakai, expires_at, link_pc, link_mobile, link_tv FROM netflix_cookie_ekstrak WHERE id = ? FOR UPDATE');
            $qSlLock->execute([$slotId]);
            $slLock = $qSlLock->fetch();
            if (!$slLock || empty($slLock['aktif']) || (string)$slLock['status'] !== 'valid' || (int)$slLock['terpakai'] >= (int)$slLock['kuota_maks']) {
              $db->rollBack();
              $lastErr = 'Kuota slot baru saja terambil oleh pengguna lain. Mencoba slot berikutnya…';
              continue;
            }
            $linkFinal = trim((string)($slLock['link_' . $perangkat] ?? $chosenLink));
            if ($linkFinal === '') {
              $db->rollBack();
              continue;
            }

            $saldoAfter = $saldoNow - $hargaReseller;
            $nomorRes = 'RN-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $nomorJual = 'NF-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $db->prepare('UPDATE reseller_dompet SET saldo = ?, total_belanja = total_belanja + ?, diperbarui_pada = UTC_TIMESTAMP() WHERE user_id = ?')
               ->execute([$saldoAfter, $hargaReseller, $uid]);
            $db->prepare('UPDATE netflix_cookie_ekstrak SET terpakai = terpakai + 1, diubah_pada = UTC_TIMESTAMP() WHERE id = ?')
               ->execute([$slotId]);
            $db->prepare("INSERT INTO reseller_mutasi_saldo(user_id, jenis, nominal, saldo_sebelum, saldo_sesudah, referensi, keterangan, dibuat_oleh) VALUES(?, 'pembelian', ?, ?, ?, ?, ?, ?)")
               ->execute([
                 $uid,
                 -$hargaReseller,
                 $saldoNow,
                 $saldoAfter,
                 $nomorRes,
                 'Aktivasi Netflix ' . ($paket === 'full_garansi' ? 'Full Garansi' : ($paket === 'anti_limit' ? 'Anti Limit' : '1U1P')) . ' (' . strtoupper($perangkat) . ')',
                 $uid,
               ]);

            $insOrd = $db->prepare("INSERT INTO reseller_netflix_order(nomor, user_id, cookie_slot_id, paket, perangkat, harga_bayar, nama_pembeli, link_akses, expires_at, refresh_terpakai, status) VALUES(?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'aktif')");
            $insOrd->execute([
              $nomorRes,
              $uid,
              $slotId,
              $paket,
              $perangkat,
              $hargaReseller,
              $namaPembeli !== '' ? $namaPembeli : null,
              $linkFinal,
              $slLock['expires_at'] ?: ($slot['expires_at'] ?: null),
            ]);
            $newOrdId = (int)$db->lastInsertId();

            $todayJkt = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')));
            $endJkt = $todayJkt->modify('+30 days')->format('Y-m-d');
            $db->prepare("INSERT INTO netflix_penjualan(nomor, cookie_slot_id, paket, harga_jual, nama_pembeli, kontak_pembeli, profil_pin, durasi_hari, mulai_pada, berakhir_pada, metode_bayar, status_bayar, catatan, dibuat_oleh) VALUES(?, ?, ?, ?, ?, NULL, ?, 30, ?, ?, 'Saldo Reseller', 'lunas', ?, ?)")
               ->execute([
                 $nomorJual,
                 $slotId,
                 $paket,
                 $hargaReseller,
                 $namaPembeli !== '' ? $namaPembeli : ('Reseller: ' . $u['nama']),
                 strtoupper($perangkat),
                 $todayJkt->format('Y-m-d'),
                 $endJkt,
                 "Order Reseller {$nomorRes}",
                 $uid,
               ]);

            $audit('aktivasi_netflix_reseller', 'reseller_netflix_order', $newOrdId, [
              'nomor' => $nomorRes,
              'paket' => $paket,
              'perangkat' => $perangkat,
              'harga' => $hargaReseller,
              'setuju_ketentuan' => $setujuKetentuan,
            ]);
            $db->commit();

            return [
              'id' => $newOrdId,
              'nomor' => $nomorRes,
              'paket' => $paket,
              'perangkat' => $perangkat,
              'harga_bayar' => $hargaReseller,
              'nama_pembeli' => $namaPembeli !== '' ? $namaPembeli : null,
              'link_akses' => $linkFinal,
              'expires_at' => $slLock['expires_at'] ?: ($slot['expires_at'] ?: null),
              'sisa_saldo' => $saldoAfter,
            ];
          } catch (DomainException $e) {
            if ($db->inTransaction()) $db->rollBack();
            Respons::fail(422, $e->getMessage());
          } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
          }
        }
        Respons::fail(422, $lastErr);
      },
      'Aktivasi sebelumnya masih diproses. Tunggu beberapa detik lalu coba lagi.',
      429
    );

    Respons::created($orderCreated, 'Akses Netflix (' . strtoupper($perangkat) . ') berhasil diaktifkan.');
  }

  if (preg_match('#^/api/reseller/netflix/order/(\d+)/refresh$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['reseller']);
    $ordId = (int)$m[1];
    $uid = (int)$u['id'];
    $ord = null;
    $slot = null;
    $slotId = 0;

    $db->beginTransaction();
    try {
      $qOrd = $db->prepare('SELECT * FROM reseller_netflix_order WHERE id = ? AND user_id = ? LIMIT 1 FOR UPDATE');
      $qOrd->execute([$ordId, $uid]);
      $ord = $qOrd->fetch();
      if (!$ord || $ord['status'] !== 'aktif') {
        $db->rollBack();
        Respons::fail(404, 'Riwayat aktivasi Netflix tidak ditemukan.');
      }
      if ((int)$ord['refresh_terpakai'] >= 1) {
        throw new DomainException('Jatah refresh gratis (1x) pada pesanan ini sudah digunakan.');
      }
      if (strtotime($ord['dibuat_pada'] . ' UTC') < (time() - 900)) {
        throw new DomainException('Masa tenggang refresh link gratis (15 menit setelah pembelian) sudah berakhir.');
      }
      $slotId = (int)($ord['cookie_slot_id'] ?? 0);
      if ($slotId <= 0) {
        throw new DomainException('Slot sumber akses tidak lagi tersedia untuk refresh.');
      }
      $qSlot = $db->prepare('SELECT * FROM netflix_cookie_ekstrak WHERE id = ? LIMIT 1');
      $qSlot->execute([$slotId]);
      $slot = $qSlot->fetch();
      if (!$slot || empty($slot['aktif']) || (string)$slot['status'] === 'tidak_valid') {
        throw new DomainException('Slot akses sudah dinonaktifkan. Hubungi Admin bila ada kendala.');
      }
      $resv = $db->prepare('UPDATE reseller_netflix_order SET refresh_terpakai = refresh_terpakai + 1 WHERE id = ? AND refresh_terpakai < 1');
      $resv->execute([$ordId]);
      if ($resv->rowCount() === 0) {
        throw new DomainException('Jatah refresh gratis (1x) pada pesanan ini sudah digunakan.');
      }
      $db->commit();
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }

    $slotCookiePlain = RahasiaLokal::decryptSecret((string)$slot['cookie_netflix']);
    $resW = panggilWorkerTelegram('/api/ekstrak-netflix', [
      'username_bot' => muatBotEkstrakNetflix($db),
      'cookie' => $slotCookiePlain,
      'perintah_awal' => '/start',
      'timeout_detik' => 50,
    ], 95);
    $reply = $resW['data'];
    $perangkat = (string)$ord['perangkat'];
    if (!$resW['ok'] || empty($reply['valid']) || empty($reply['link_' . $perangkat])) {
      $db->prepare('UPDATE reseller_netflix_order SET refresh_terpakai = GREATEST(0, refresh_terpakai - 1) WHERE id = ?')->execute([$ordId]);
      Respons::fail(502, 'Gagal memperbarui link saat ini. Coba lagi sesaat lagi atau hubungi Admin.');
    }
    $newLink = trim((string)$reply['link_' . $perangkat]);
    $newExp = $reply['expires_at'] ?: null;

    $db->prepare("UPDATE netflix_cookie_ekstrak SET status='valid', expires_at=?, link_pc=?, link_mobile=?, link_tv=?, terakhir_diekstrak=UTC_TIMESTAMP(), diekstrak_oleh=?, diubah_pada=UTC_TIMESTAMP() WHERE id=?")
       ->execute([$newExp, $reply['link_pc'] ?: null, $reply['link_mobile'] ?: null, $reply['link_tv'] ?: null, $uid, $slotId]);
    $db->prepare('UPDATE reseller_netflix_order SET link_akses = ?, expires_at = ? WHERE id = ?')
       ->execute([$newLink, $newExp, $ordId]);
    $audit('refresh_netflix_reseller', 'reseller_netflix_order', $ordId, ['perangkat' => $perangkat]);

    Respons::ok([
      'id' => $ordId,
      'nomor' => $ord['nomor'],
      'perangkat' => $perangkat,
      'link_akses' => $newLink,
      'expires_at' => $newExp,
      'refresh_terpakai' => 1,
    ], 'Link akses ' . strtoupper($perangkat) . ' berhasil diperbarui.');
  }

  // ==================== ADMIN / OWNER KELOLA RESELLER, HARGA, QRIS GOPAY & CANVA PUBLIK ====================
  if ($path === '/api/reseller/admin' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $db->exec("UPDATE reseller_topup SET status = 'kedaluwarsa' WHERE status = 'menunggu' AND kedaluwarsa_pada <= UTC_TIMESTAMP()");
    $cfgRes = ResellerCanvaPublik::muatPengaturan($db);

    $resellers = $db->query("SELECT p.id, p.nama, p.email, p.kontak, p.aktif, p.status_approval, p.login_terakhir, p.dibuat_pada, COALESCE(d.saldo, 0) AS saldo, COALESCE(d.total_topup, 0) AS total_topup, COALESCE(d.total_belanja, 0) AS total_belanja FROM pengguna p LEFT JOIN reseller_dompet d ON d.user_id = p.id WHERE p.peran = 'reseller' ORDER BY (p.status_approval = 'pending') DESC, p.id DESC")->fetchAll();
    foreach ($resellers as &$rs) {
      $rs['aktif'] = (int)$rs['aktif'] === 1;
      $rs['saldo'] = (float)$rs['saldo'];
      $rs['total_topup'] = (float)$rs['total_topup'];
      $rs['total_belanja'] = (float)$rs['total_belanja'];
    }
    unset($rs);

    $topups = $db->query('SELECT t.id, t.nomor, t.user_id, u.nama AS reseller_nama, u.email AS reseller_email, t.nominal_dasar, t.kode_unik, t.total_bayar, t.status, t.metode, t.referensi_webhook, t.kedaluwarsa_pada, t.dibayar_pada, t.dibuat_pada FROM reseller_topup t JOIN pengguna u ON u.id = t.user_id ORDER BY t.id DESC LIMIT 60')->fetchAll();
    foreach ($topups as &$tp) {
      $tp['nominal_dasar'] = (float)$tp['nominal_dasar'];
      $tp['total_bayar'] = (float)$tp['total_bayar'];
    }
    unset($tp);

    $klaimCanva = $db->query('SELECT k.id, k.nama_penerima, k.email_penerima, k.alamat_ip, k.dibuat_pada, p.nama AS produk_nama FROM canva_publik_klaim k LEFT JOIN produk p ON p.id = k.produk_id ORDER BY k.id DESC LIMIT 50')->fetchAll();
    $kopiDukungan = $db->query('SELECT id, kode, nama_pengirim, pesan, nominal, status, dikonfirmasi_pada, dibuat_pada FROM canva_kopi_dukungan ORDER BY id DESC LIMIT 30')->fetchAll();
    foreach ($kopiDukungan as &$kd) {
      $kd['nominal'] = (int)$kd['nominal'];
    }
    unset($kd);

    $refundRequests = $db->query("SELECT r.id, r.nomor, r.user_id, u.nama AS reseller_nama, u.email AS reseller_email, r.nominal, r.bank, r.rekening, r.nama_pemilik, r.alasan, r.status, r.diproses_pada, r.dibuat_pada FROM reseller_refund_pengajuan r JOIN pengguna u ON u.id = r.user_id ORDER BY (r.status = 'menunggu') DESC, r.id DESC LIMIT 60")->fetchAll();
    foreach ($refundRequests as &$rr) {
      $rr['nominal'] = (float)$rr['nominal'];
    }
    unset($rr);

    $warrantyClaims = $db->query("SELECT k.id, k.nomor, k.order_awal_id, o.nomor AS order_nomor, k.user_id, u.nama AS reseller_nama, u.email AS reseller_email, k.alasan, k.status, k.diproses_pada, k.dibuat_pada FROM reseller_klaim_garansi k JOIN pengguna u ON u.id = k.user_id LEFT JOIN reseller_netflix_order o ON o.id = k.order_awal_id ORDER BY (k.status = 'menunggu') DESC, k.id DESC LIMIT 60")->fetchAll();

    [$fromUtc, $toUtc] = ResellerCanvaPublik::batasHariIniUtc();
    $qToday = $db->prepare('SELECT COUNT(*) FROM canva_publik_klaim WHERE dibuat_pada >= ? AND dibuat_pada < ?');
    $qToday->execute([$fromUtc, $toUtc]);

    $merchantInfo = null;
    if ($cfgRes['qris_gopay_merchant_raw'] !== '') {
      try {
        $merchantInfo = QrisDinamis::validasiQris($cfgRes['qris_gopay_merchant_raw']);
      } catch (Throwable) {
        $merchantInfo = null;
      }
    }

    $isOwner = (($u['peran'] ?? '') === 'pemilik');
    $isKaryawan = (($u['peran'] ?? '') === 'karyawan');
    Respons::ok([
      'resellers' => $resellers,
      'topups' => $isKaryawan ? [] : $topups,
      'refund_requests' => $isKaryawan ? [] : $refundRequests,
      'warranty_claims' => $isKaryawan ? [] : $warrantyClaims,
      'canva_klaims' => $isKaryawan ? [] : $klaimCanva,
      'kopi_dukungan' => $isKaryawan ? [] : $kopiDukungan,
      'canva_terpakai_hari_ini' => (int)$qToday->fetchColumn(),
      'kuota_netflix' => ResellerCanvaPublik::hitungKuotaNetflixTersedia($db),
      'pengaturan' => [
        'reseller_harga_1u1p' => $isKaryawan ? 0 : $cfgRes['reseller_harga_1u1p'],
        'reseller_harga_anti_limit' => $isKaryawan ? 0 : $cfgRes['reseller_harga_anti_limit'],
        'reseller_harga_full_garansi' => $isKaryawan ? 0 : $cfgRes['reseller_harga_full_garansi'],
        'reseller_daftar_mandiri_aktif' => $isKaryawan ? false : $cfgRes['reseller_daftar_mandiri_aktif'],
        'reseller_refund_whatsapp' => $isKaryawan ? '' : $cfgRes['reseller_refund_whatsapp'],
        'reseller_problem_whatsapp' => $isKaryawan ? '' : $cfgRes['reseller_problem_whatsapp'],
        'reseller_garansi_whatsapp_karyawan' => $isKaryawan ? '' : $cfgRes['reseller_garansi_whatsapp_karyawan'],
        'qris_gopay_merchant_raw' => $isKaryawan ? '' : $cfgRes['qris_gopay_merchant_raw'],
        'qris_merchant_nama' => $isKaryawan ? '' : ($merchantInfo ? $merchantInfo['merchant_nama'] : ''),
        'qris_merchant_kota' => $isKaryawan ? '' : ($merchantInfo ? $merchantInfo['merchant_kota'] : ''),
        'topup_webhook_secret' => $isOwner ? $cfgRes['topup_webhook_secret'] : '',
        'topup_webhook_secret_set' => $cfgRes['topup_webhook_secret'] !== '',
        'topup_maks_nominal' => $isKaryawan ? 0 : $cfgRes['topup_maks_nominal'],
        'canva_publik_aktif' => $isKaryawan ? false : $cfgRes['canva_publik_aktif'],
        'canva_publik_slug' => $cfgRes['canva_publik_slug'],
        'canva_publik_limit_harian' => $isKaryawan ? 0 : $cfgRes['canva_publik_limit_harian'],
        'canva_publik_limit_ip_harian' => $isKaryawan ? 0 : $cfgRes['canva_publik_limit_ip_harian'],
        'canva_publik_turnstile_site_key' => $cfgRes['canva_publik_turnstile_site_key'],
        'canva_publik_turnstile_secret_set' => $cfgRes['canva_publik_turnstile_secret'] !== '',
        'canva_iklan_reseller_aktif' => $isKaryawan ? false : $cfgRes['canva_iklan_reseller_aktif'],
        'canva_kopi_aktif' => $isKaryawan ? false : $cfgRes['canva_kopi_aktif'],
        'canva_kopi_link_eksternal' => $cfgRes['canva_kopi_link_eksternal'],
        'canva_kopi_pesan' => $isKaryawan ? '' : $cfgRes['canva_kopi_pesan'],
        'canva_grup_link_eksternal' => $isKaryawan ? '' : $cfgRes['canva_grup_link_eksternal'],
      ],
    ]);
  }

  if ($path === '/api/reseller/admin' && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $nama = trim((string)($body['nama'] ?? ''));
    $email = strtolower(trim((string)($body['email'] ?? '')));
    $kontak = trim((string)($body['kontak'] ?? ''));
    $autoGen = !empty($body['auto_generate_password']) || trim((string)($body['kata_sandi'] ?? '')) === '';
    $pass = $autoGen ? ResellerCanvaPublik::generateKataSandiUnik(16) : (string)($body['kata_sandi'] ?? '');
    $saldoAwal = (($u['peran'] ?? '') === 'karyawan') ? 0.0 : max(0.0, (float)($body['saldo_awal'] ?? 0));
    if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 12) {
      Respons::fail(422, 'Nama, email valid, dan kata sandi minimal 12 karakter wajib diisi.');
    }
    $db->beginTransaction();
    try {
      $ins = $db->prepare("INSERT INTO pengguna(nama, email, kontak, kata_sandi, peran, aktif, status_approval) VALUES(?, ?, ?, ?, 'reseller', 1, 'disetujui')");
      $ins->execute([$nama, $email, $kontak !== '' ? $kontak : null, password_hash($pass, PASSWORD_DEFAULT)]);
      $rid = (int)$db->lastInsertId();
      ResellerCanvaPublik::pastikanDompet($db, $rid);
      if ($saldoAwal > 0) {
        $db->prepare('UPDATE reseller_dompet SET saldo = ?, total_topup = ? WHERE user_id = ?')->execute([$saldoAwal, $saldoAwal, $rid]);
        $db->prepare("INSERT INTO reseller_mutasi_saldo(user_id, jenis, nominal, saldo_sebelum, saldo_sesudah, referensi, keterangan, dibuat_oleh) VALUES(?, 'koreksi_admin', ?, 0, ?, 'ADMIN-INIT', 'Saldo awal akun reseller', ?)")
           ->execute([$rid, $saldoAwal, $saldoAwal, (int)$u['id']]);
      }
      $audit('buat_reseller', 'pengguna', $rid, ['email' => $email, 'saldo_awal' => $saldoAwal, 'auto_generate' => $autoGen]);
      $db->commit();
      Respons::created([
        'id' => $rid,
        'nama' => $nama,
        'email' => $email,
        'kata_sandi_dibuat' => $autoGen ? $pass : null,
      ], 'Akun reseller berhasil dibuat & diaktifkan.');
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }
  }

  if ($path === '/api/reseller/admin/pengaturan/canva-link' && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $link = trim((string)($body['canva_kopi_link_eksternal'] ?? ''));
    if ($link !== '') {
      $parts = parse_url($link);
      if (mb_strlen($link) > 500 || !filter_var($link, FILTER_VALIDATE_URL) || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
        Respons::fail(422, 'Tautan Canva harus berupa URL HTTPS yang valid.');
      }
    }
    $db->prepare("INSERT INTO pengaturan(kunci, nilai, diubah_pada) VALUES('canva_kopi_link_eksternal', ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai), diubah_pada=UTC_TIMESTAMP()")
       ->execute([$link]);
    $audit('ubah_tautan_canva_reseller', 'pengaturan', 0, ['oleh_peran' => $u['peran'] ?? '']);
    Respons::ok(['canva_kopi_link_eksternal' => $link], 'Tautan Canva berhasil diperbarui.');
  }

  if (preg_match('#^/api/reseller/admin/(\d+)/status$#', $path, $m) && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin', 'karyawan']);
    $rid = (int)$m[1];
    $qRes = $db->prepare("SELECT id, nama, email, aktif, status_approval FROM pengguna WHERE id = ? AND peran = 'reseller' LIMIT 1");
    $qRes->execute([$rid]);
    $resRow = $qRes->fetch();
    if (!$resRow) Respons::fail(404, 'Akun reseller tidak ditemukan.');
    if (($u['peran'] ?? '') === 'karyawan' && !in_array((string)($body['aksi'] ?? ''), ['setujui', 'tolak'], true)) {
      Respons::fail(403, 'Karyawan hanya dapat menyetujui atau menolak pendaftaran reseller.');
    }

    if (array_key_exists('koreksi_saldo', $body)) {
      $delta = (float)$body['koreksi_saldo'];
      $alasan = trim((string)($body['alasan_koreksi'] ?? ''));
      if ($delta == 0.0 || mb_strlen($alasan) < 4) {
        Respons::fail(422, 'Nominal koreksi tidak boleh 0 dan alasan koreksi wajib diisi (minimal 4 karakter).');
      }
      $db->beginTransaction();
      try {
        ResellerCanvaPublik::pastikanDompet($db, $rid);
        $qWal = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ? FOR UPDATE');
        $qWal->execute([$rid]);
        $saldoNow = (float)$qWal->fetchColumn();
        $saldoBaru = $saldoNow + $delta;
        if ($saldoBaru < 0) {
          throw new DomainException('Koreksi saldo menyebabkan saldo reseller menjadi negatif.');
        }
        $db->prepare('UPDATE reseller_dompet SET saldo = ?, diperbarui_pada = UTC_TIMESTAMP() WHERE user_id = ?')->execute([$saldoBaru, $rid]);
        $db->prepare("INSERT INTO reseller_mutasi_saldo(user_id, jenis, nominal, saldo_sebelum, saldo_sesudah, referensi, keterangan, dibuat_oleh) VALUES(?, 'koreksi_admin', ?, ?, ?, 'KOREKSI-ADMIN', ?, ?)")
           ->execute([$rid, $delta, $saldoNow, $saldoBaru, mb_substr($alasan, 0, 255), (int)$u['id']]);
        $audit('koreksi_saldo_reseller', 'reseller_dompet', $rid, ['delta' => $delta, 'alasan' => $alasan, 'saldo_sesudah' => $saldoBaru]);
        $db->commit();
        Respons::ok(['saldo' => $saldoBaru], 'Saldo reseller berhasil diperbarui.');
      } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
      }
    }

    if (!empty($body['auto_generate_password']) || !empty($body['kata_sandi_baru'])) {
      $autoReset = !empty($body['auto_generate_password']);
      $newPass = $autoReset ? ResellerCanvaPublik::generateKataSandiUnik(16) : (string)($body['kata_sandi_baru'] ?? '');
      if (strlen($newPass) < 12) Respons::fail(422, 'Kata sandi baru reseller minimal 12 karakter.');
      $db->prepare("UPDATE pengguna SET kata_sandi = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ? AND peran = 'reseller'")->execute([password_hash($newPass, PASSWORD_DEFAULT), $rid]);
      $audit('reset_sandi_reseller', 'pengguna', $rid, ['auto_generate' => $autoReset]);
      Respons::ok([
        'id' => $rid,
        'nama' => $resRow['nama'],
        'email' => $resRow['email'],
        'kata_sandi_baru' => $newPass,
      ], 'Kata sandi unik baru reseller berhasil dibuat.');
    }

    $aksi = (string)($body['aksi'] ?? '');
    if ($aksi === 'setujui') {
      $db->prepare("UPDATE pengguna SET aktif = 1, status_approval = 'disetujui', diubah_pada = UTC_TIMESTAMP() WHERE id = ? AND peran = 'reseller'")->execute([$rid]);
      $audit('setujui_reseller', 'pengguna', $rid);
      Respons::ok([], "Akun reseller {$resRow['nama']} sudah diaktifkan.");
    } elseif ($aksi === 'tolak') {
      $db->prepare("UPDATE pengguna SET aktif = 0, status_approval = 'ditolak', diubah_pada = UTC_TIMESTAMP() WHERE id = ? AND peran = 'reseller'")->execute([$rid]);
      $audit('tolak_reseller', 'pengguna', $rid);
      Respons::ok([], "Pendaftaran reseller {$resRow['nama']} ditolak.");
    } elseif (array_key_exists('aktif', $body)) {
      $aktif = filter_var($body['aktif'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
      $db->prepare("UPDATE pengguna SET aktif = ?, diubah_pada = UTC_TIMESTAMP() WHERE id = ? AND peran = 'reseller'")->execute([$aktif, $rid]);
      $audit('ubah_status_reseller', 'pengguna', $rid, ['aktif' => $aktif]);
      Respons::ok([], $aktif ? 'Akun reseller diaktifkan.' : 'Akun reseller dinonaktifkan.');
    }
    Respons::fail(422, 'Aksi pembaruan akun reseller tidak dikenali.');
  }

  if ($path === '/api/reseller/admin/pengaturan' && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $h1u1p = (float)($body['reseller_harga_1u1p'] ?? 15000);
    $hAnti = (float)($body['reseller_harga_anti_limit'] ?? 20000);
    $hFullGaransi = (float)($body['reseller_harga_full_garansi'] ?? 20000);
    if ($h1u1p < 1000 || $hAnti < 1000 || $hFullGaransi < 1000) {
      Respons::fail(422, 'Harga paket reseller minimal Rp 1.000.');
    }
    $daftarMandiri = !empty($body['reseller_daftar_mandiri_aktif']) ? '1' : '0';
    $refundWhatsapp = preg_replace('/\D+/', '', (string)($body['reseller_refund_whatsapp'] ?? '')) ?? '';
    $problemWhatsapp = preg_replace('/\D+/', '', (string)($body['reseller_problem_whatsapp'] ?? '')) ?? '';
    $garansiWhatsappKaryawan = preg_replace('/\D+/', '', (string)($body['reseller_garansi_whatsapp_karyawan'] ?? '')) ?? '';
    if ($refundWhatsapp !== '' && (strlen($refundWhatsapp) < 8 || strlen($refundWhatsapp) > 16)) {
      Respons::fail(422, 'Nomor WhatsApp admin refund tidak valid.');
    }
    if ($problemWhatsapp !== '' && (strlen($problemWhatsapp) < 8 || strlen($problemWhatsapp) > 16)) {
      Respons::fail(422, 'Nomor WhatsApp admin untuk pengajuan problem tidak valid.');
    }
    if ($garansiWhatsappKaryawan !== '' && (strlen($garansiWhatsappKaryawan) < 8 || strlen($garansiWhatsappKaryawan) > 16)) {
      Respons::fail(422, 'Nomor WhatsApp karyawan garansi tidak valid.');
    }
    $kopiLinkEksternal = trim((string)($body['canva_kopi_link_eksternal'] ?? ''));
    if ($kopiLinkEksternal !== '') {
      $kopiLinkParts = parse_url($kopiLinkEksternal);
      $kopiScheme = strtolower((string)($kopiLinkParts['scheme'] ?? ''));
      if (mb_strlen($kopiLinkEksternal) > 500 || !filter_var($kopiLinkEksternal, FILTER_VALIDATE_URL) || $kopiScheme !== 'https' || isset($kopiLinkParts['user']) || isset($kopiLinkParts['pass'])) {
        Respons::fail(422, 'Tautan dukungan kopi eksternal harus berupa URL HTTPS yang valid.');
      }
    }
    $grupLinkEksternal = trim((string)($body['canva_grup_link_eksternal'] ?? ''));
    if ($grupLinkEksternal !== '') {
      $grupLinkParts = parse_url($grupLinkEksternal);
      $grupScheme = strtolower((string)($grupLinkParts['scheme'] ?? ''));
      if (mb_strlen($grupLinkEksternal) > 500 || !filter_var($grupLinkEksternal, FILTER_VALIDATE_URL) || $grupScheme !== 'https' || isset($grupLinkParts['user']) || isset($grupLinkParts['pass'])) {
        Respons::fail(422, 'Tautan grup eksternal harus berupa URL HTTPS yang valid.');
      }
    }
    if (!empty($body['regenerate_webhook_secret']) && ($u['peran'] ?? '') !== 'pemilik') {
      Respons::fail(403, 'Hanya Pemilik yang dapat memutar secret webhook top-up.');
    }
    $qrisRaw = trim((string)($body['qris_gopay_merchant_raw'] ?? ''));
    $qrisRaw = preg_replace('/[\r\n]+/', '', $qrisRaw) ?? '';
    $merchantNama = '';
    if ($qrisRaw !== '') {
      $infoQr = QrisDinamis::validasiQris($qrisRaw);
      $merchantNama = $infoQr['merchant_nama'];
    }
    $maksTopup = max(10000, min(100000, (int)($body['topup_maks_nominal'] ?? 100000)));
    $canvaAktif = !empty($body['canva_publik_aktif']) ? '1' : '0';
    $hasSlugInput = array_key_exists('canva_publik_slug', $body);
    $canvaSlug = 'canva';
    if ($hasSlugInput) {
      $rawSlug = trim((string)($body['canva_publik_slug'] ?? ''));
      if ($rawSlug !== '') {
        $canvaSlug = ResellerCanvaPublik::normalisasiSlugCanva($rawSlug);
        if (!ResellerCanvaPublik::apakahSlugCanvaValid($canvaSlug)) {
          Respons::fail(422, 'Slug link Canva publik harus 3–40 karakter huruf kecil, angka, atau tanda hubung (-) dan tidak memakai rute sistem (seperti api, app, login, daftar).');
        }
      }
    }
    $limitHarian = max(1, min(1000, (int)($body['canva_publik_limit_harian'] ?? 30)));
    $limitIp = max(1, min(20, (int)($body['canva_publik_limit_ip_harian'] ?? 2)));
    $turnstileSite = trim((string)($body['canva_publik_turnstile_site_key'] ?? ''));
    $turnstileSec = trim((string)($body['canva_publik_turnstile_secret'] ?? ''));
    $iklanResellerAktif = !array_key_exists('canva_iklan_reseller_aktif', $body) || !empty($body['canva_iklan_reseller_aktif']) ? '1' : '0';
    $kopiAktif = !array_key_exists('canva_kopi_aktif', $body) || !empty($body['canva_kopi_aktif']) ? '1' : '0';
    $kopiPesan = mb_substr(trim(strip_tags((string)($body['canva_kopi_pesan'] ?? ''))), 0, 220);

    $up = $db->prepare("INSERT INTO pengaturan(kunci, nilai, diubah_pada) VALUES(?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai), diubah_pada=UTC_TIMESTAMP()");
    $up->execute(['reseller_harga_1u1p', (string)(int)$h1u1p]);
    $up->execute(['reseller_harga_anti_limit', (string)(int)$hAnti]);
    $up->execute(['reseller_harga_full_garansi', (string)(int)$hFullGaransi]);
    $up->execute(['reseller_daftar_mandiri_aktif', $daftarMandiri]);
    $up->execute(['reseller_refund_whatsapp', $refundWhatsapp]);
    $up->execute(['reseller_problem_whatsapp', $problemWhatsapp]);
    $up->execute(['reseller_garansi_whatsapp_karyawan', $garansiWhatsappKaryawan]);
    $up->execute(['qris_gopay_merchant_raw', $qrisRaw]);
    $up->execute(['topup_maks_nominal', (string)$maksTopup]);
    $up->execute(['canva_publik_aktif', $canvaAktif]);
    if ($hasSlugInput) {
      $up->execute(['canva_publik_slug', $canvaSlug]);
    }
    $up->execute(['canva_publik_limit_harian', (string)$limitHarian]);
    $up->execute(['canva_publik_limit_ip_harian', (string)$limitIp]);
    $up->execute(['canva_publik_turnstile_site_key', $turnstileSite]);
    if (array_key_exists('canva_publik_turnstile_secret', $body) && $turnstileSec !== '__KEEP__') {
      $up->execute(['canva_publik_turnstile_secret', $turnstileSec]);
    }
    if (array_key_exists('canva_iklan_reseller_aktif', $body)) {
      $up->execute(['canva_iklan_reseller_aktif', $iklanResellerAktif]);
    }
    if (array_key_exists('canva_kopi_aktif', $body)) {
      $up->execute(['canva_kopi_aktif', $kopiAktif]);
    }
    if (array_key_exists('canva_kopi_link_eksternal', $body)) {
      $up->execute(['canva_kopi_link_eksternal', $kopiLinkEksternal]);
    }
    if (array_key_exists('canva_kopi_pesan', $body)) {
      $up->execute(['canva_kopi_pesan', $kopiPesan]);
    }
    if (array_key_exists('canva_grup_link_eksternal', $body)) {
      $up->execute(['canva_grup_link_eksternal', $grupLinkEksternal]);
    }
    if (!empty($body['regenerate_webhook_secret'])) {
      $up->execute(['topup_webhook_secret', bin2hex(random_bytes(24))]);
    }
    $audit('ubah_pengaturan_reseller_canva', 'pengaturan', 0, [
      'harga_1u1p' => (int)$h1u1p,
      'harga_anti_limit' => (int)$hAnti,
      'harga_full_garansi' => (int)$hFullGaransi,
      'qris_configured' => ($qrisRaw !== ''),
      'canva_publik_aktif' => ($canvaAktif === '1'),
    ]);
    Respons::ok(['qris_merchant_nama' => $merchantNama], 'Pengaturan harga reseller, QRIS GoPay, dan Canva publik berhasil disimpan.');
  }

  if (preg_match('#^/api/reseller/admin/topup/(\d+)/konfirmasi$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $topId = (int)$m[1];
    $aksi = (string)($body['aksi'] ?? 'lunas');
    if ($aksi === 'tolak') {
      $q = $db->prepare("UPDATE reseller_topup SET status = 'ditolak', dikonfirmasi_oleh = ?, referensi_webhook = ? WHERE id = ? AND status = 'menunggu'");
      $q->execute([(int)$u['id'], mb_substr(trim((string)($body['catatan'] ?? 'Ditolak Admin')), 0, 250), $topId]);
      if ($q->rowCount() === 0) Respons::fail(422, 'Tagihan top-up tidak ditemukan atau sudah selesai.');
      $audit('tolak_topup_admin', 'reseller_topup', $topId);
      Respons::ok([], 'Tagihan top-up ditolak.');
    }
    $res = ResellerCanvaPublik::terapkanKreditTopup($db, $topId, mb_substr(trim((string)($body['catatan'] ?? 'ACC Manual Admin')), 0, 250), (int)$u['id'], $audit);
    kirimNotifPemilikAdmin($db, 'topup_reseller_manual', "ACC Top-Up Manual · {$res['nomor']}", "{$u['nama']} ({$u['peran']}) menyetujui top-up manual {$res['reseller_nama']} sebesar Rp " . number_format((float)$res['total_bayar'], 0, ',', '.') . '.');
    Respons::ok($res, "Top-up {$res['nomor']} disetujui dan saldo Rp " . number_format((float)$res['total_bayar'], 0, ',', '.') . ' masuk.');
  }

  if (preg_match('#^/api/reseller/admin/refund/(\d+)/proses$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $refundId = (int)$m[1];
    $aksi = (string)($body['aksi'] ?? '');
    if (!in_array($aksi, ['selesai', 'tolak'], true)) {
      Respons::fail(422, 'Aksi verifikasi refund harus selesai atau tolak.');
    }
    $db->beginTransaction();
    try {
      $qRef = $db->prepare('SELECT * FROM reseller_refund_pengajuan WHERE id = ? LIMIT 1 FOR UPDATE');
      $qRef->execute([$refundId]);
      $refRow = $qRef->fetch();
      if (!$refRow) {
        $db->rollBack();
        Respons::fail(404, 'Pengajuan refund tidak ditemukan.');
      }
      if ((string)$refRow['status'] !== 'menunggu') {
        throw new DomainException('Pengajuan refund ini sudah diproses sebelumnya (' . $refRow['status'] . ').');
      }
      $rid = (int)$refRow['user_id'];
      $nom = (float)$refRow['nominal'];
      if ($aksi === 'selesai') {
        $db->prepare("UPDATE reseller_refund_pengajuan SET status = 'selesai', diproses_oleh = ?, diproses_pada = UTC_TIMESTAMP() WHERE id = ?")
           ->execute([(int)$u['id'], $refundId]);
        $db->prepare("INSERT INTO notifikasi(pengguna_id, jenis, judul, pesan) VALUES(?, 'refund_disetujui', ?, ?)")
           ->execute([$rid, "Refund Disetujui · {$refRow['nomor']}", 'Pengajuan refund Rp ' . number_format($nom, 0, ',', '.') . ' telah ditandai selesai/dicairkan oleh tim PassPlay.']);
        $audit('setujui_refund_reseller', 'reseller_refund_pengajuan', $refundId, ['nomor' => $refRow['nomor'], 'nominal' => $nom]);
        $db->commit();
        Respons::ok(['status' => 'selesai'], "Pengajuan refund {$refRow['nomor']} ditandai selesai.");
      }

      ResellerCanvaPublik::pastikanDompet($db, $rid);
      $qWal = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ? FOR UPDATE');
      $qWal->execute([$rid]);
      $saldoNow = (float)$qWal->fetchColumn();
      $saldoAfter = $saldoNow + $nom;
      $db->prepare('UPDATE reseller_dompet SET saldo = ?, diperbarui_pada = UTC_TIMESTAMP() WHERE user_id = ?')->execute([$saldoAfter, $rid]);
      $db->prepare("INSERT INTO reseller_mutasi_saldo(user_id, jenis, nominal, saldo_sebelum, saldo_sesudah, referensi, keterangan, dibuat_oleh) VALUES(?, 'refund', ?, ?, ?, ?, ?, ?)")
         ->execute([$rid, $nom, $saldoNow, $saldoAfter, $refRow['nomor'], "Pengajuan refund {$refRow['nomor']} ditolak — saldo dikembalikan", (int)$u['id']]);
      $db->prepare("UPDATE reseller_refund_pengajuan SET status = 'ditolak', diproses_oleh = ?, diproses_pada = UTC_TIMESTAMP() WHERE id = ?")
         ->execute([(int)$u['id'], $refundId]);
      $db->prepare("INSERT INTO notifikasi(pengguna_id, jenis, judul, pesan) VALUES(?, 'refund_ditolak', ?, ?)")
         ->execute([$rid, "Refund Ditolak · {$refRow['nomor']}", 'Pengajuan refund Anda ditolak dan saldo Rp ' . number_format($nom, 0, ',', '.') . ' telah dikembalikan ke dompet.']);
      $audit('tolak_refund_reseller', 'reseller_refund_pengajuan', $refundId, ['nomor' => $refRow['nomor'], 'nominal' => $nom, 'saldo_sesudah' => $saldoAfter]);
      $db->commit();
      Respons::ok(['status' => 'ditolak', 'saldo_sesudah' => $saldoAfter], "Pengajuan refund {$refRow['nomor']} ditolak dan saldo dikembalikan ke reseller.");
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }
  }

  if (preg_match('#^/api/reseller/admin/garansi/(\d+)/proses$#', $path, $m) && $method === 'POST') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $claimId = (int)$m[1];
    $aksi = (string)($body['aksi'] ?? '');
    if (!in_array($aksi, ['diberikan', 'ditolak'], true)) {
      Respons::fail(422, 'Aksi verifikasi klaim garansi harus diberikan atau ditolak.');
    }
    $db->beginTransaction();
    try {
      $qCl = $db->prepare('SELECT * FROM reseller_klaim_garansi WHERE id = ? LIMIT 1 FOR UPDATE');
      $qCl->execute([$claimId]);
      $clRow = $qCl->fetch();
      if (!$clRow) {
        $db->rollBack();
        Respons::fail(404, 'Klaim garansi tidak ditemukan.');
      }
      if ((string)$clRow['status'] !== 'menunggu') {
        throw new DomainException('Klaim garansi ini sudah diproses sebelumnya (' . $clRow['status'] . ').');
      }
      $db->prepare('UPDATE reseller_klaim_garansi SET status = ?, diproses_oleh = ?, diproses_pada = UTC_TIMESTAMP() WHERE id = ?')
         ->execute([$aksi, (int)$u['id'], $claimId]);
      $db->prepare("INSERT INTO notifikasi(pengguna_id, jenis, judul, pesan) VALUES(?, 'garansi_diproses', ?, ?)")
         ->execute([(int)$clRow['user_id'], "Klaim Garansi " . ($aksi === 'diberikan' ? 'Disetujui' : 'Ditolak') . " · {$clRow['nomor']}", $aksi === 'diberikan' ? "Klaim garansi {$clRow['nomor']} telah diverifikasi dan disetujui tim." : "Klaim garansi {$clRow['nomor']} ditolak setelah verifikasi tim."]);
      $audit('proses_garansi_reseller', 'reseller_klaim_garansi', $claimId, ['nomor' => $clRow['nomor'], 'status' => $aksi]);
      $db->commit();
      Respons::ok(['status' => $aksi], "Klaim garansi {$clRow['nomor']} diperbarui ke status {$aksi}.");
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }
  }

  if ($path === '/api/sistem/branding' && $method === 'PUT') {
    Autentikasi::requireRole(['pemilik']);
    $nama = trim((string)($body['nama'] ?? 'PassPlay'));
    $subjudul = trim((string)($body['subjudul'] ?? 'RUANG KERJA DIGITAL PASSPLAY'));
    if ($nama === '' || mb_strlen($nama) > 50 || preg_match('/[\x00-\x1F\x7F]/u', $nama)) {
      Respons::fail(422, 'Nama brand wajib diisi (maksimal 50 karakter).');
    }
    if ($subjudul === '' || mb_strlen($subjudul) > 80 || preg_match('/[\x00-\x1F\x7F]/u', $subjudul)) {
      Respons::fail(422, 'Tagline halaman publik wajib diisi (maksimal 80 karakter).');
    }
    $logoData = validasiLogoBrandData((string)($body['logo_data'] ?? ''));
    $upsert = $db->prepare('INSERT INTO pengaturan(kunci, nilai, diubah_pada) VALUES(?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai), diubah_pada=UTC_TIMESTAMP()');
    $upsert->execute(['brand_nama', $nama]);
    $upsert->execute(['brand_subjudul', $subjudul]);
    $upsert->execute(['brand_logo_data', $logoData]);
    $audit('ubah_branding', 'pengaturan', 0, ['nama' => $nama, 'logo_kustom' => ($logoData !== '')]);
    Respons::ok(muatBrandingToko($db), 'Logo & identitas brand berhasil disimpan.');
  }

  if ($path === '/api/sistem/branding' && $method === 'DELETE') {
    Autentikasi::requireRole(['pemilik']);
    $db->exec("DELETE FROM pengaturan WHERE kunci IN ('brand_nama', 'brand_subjudul', 'brand_logo_data')");
    $audit('reset_branding', 'pengaturan', 0);
    Respons::ok(muatBrandingToko($db), 'Logo & identitas brand dikembalikan ke bawaan.');
  }

  if ($path === '/api/sistem/ringkasan-reset' && $method === 'GET') {
    Autentikasi::requireRole(['pemilik', 'admin']);
    $hitung = static fn(string $sql): int => (int)$db->query($sql)->fetchColumn();
    Respons::ok([
      'frasa_konfirmasi' => 'RESET DATA PASSPLAY',
      'data_operasional' => [
        'produk' => $hitung('SELECT COUNT(*) FROM produk'),
        'pelanggan' => $hitung('SELECT COUNT(*) FROM pelanggan'),
        'inventaris' => $hitung('SELECT COUNT(*) FROM inventaris'),
        'transaksi' => $hitung('SELECT COUNT(*) FROM transaksi'),
        'pemenuhan' => $hitung('SELECT COUNT(*) FROM pemenuhan'),
        'langganan' => $hitung('SELECT COUNT(*) FROM langganan'),
        'pengeluaran' => $hitung('SELECT COUNT(*) FROM pengeluaran'),
        'produk_supplier_bot' => $hitung('SELECT COUNT(*) FROM produk_supplier_bot'),
        'netflix_penjualan' => $hitung('SELECT COUNT(*) FROM netflix_penjualan'),
        'canva_klaim_kopi' => $hitung('SELECT COUNT(*) FROM canva_publik_klaim') + $hitung('SELECT COUNT(*) FROM canva_kopi_dukungan'),
      ],
      'reseller' => [
        'akun_reseller' => $hitung("SELECT COUNT(*) FROM pengguna WHERE peran = 'reseller'"),
        'topup_order_klaim' => $hitung('SELECT COUNT(*) FROM reseller_topup')
          + $hitung('SELECT COUNT(*) FROM reseller_netflix_order')
          + $hitung('SELECT COUNT(*) FROM reseller_refund_pengajuan')
          + $hitung('SELECT COUNT(*) FROM reseller_klaim_garansi'),
      ],
      'cookie_netflix' => $hitung('SELECT COUNT(*) FROM netflix_cookie_ekstrak'),
      'akun_karyawan' => $hitung("SELECT COUNT(*) FROM pengguna WHERE peran = 'karyawan'"),
      'log_notifikasi' => $hitung('SELECT COUNT(*) FROM log_aktivitas')
        + $hitung('SELECT COUNT(*) FROM notifikasi')
        + $hitung('SELECT COUNT(*) FROM email_log'),
      'dipertahankan' => [
        'admin_pemilik' => $hitung("SELECT COUNT(*) FROM pengguna WHERE peran IN ('pemilik', 'admin')"),
        'konektor_supplier' => $hitung('SELECT COUNT(*) FROM konektor_supplier'),
        'kategori_produk' => $hitung('SELECT COUNT(*) FROM kategori_produk'),
        'pengaturan' => $hitung('SELECT COUNT(*) FROM pengaturan'),
      ],
    ]);
  }

  if ($path === '/api/sistem/reset-data' && $method === 'POST') {
    $u = Autentikasi::requireRole(['pemilik', 'admin']);
    $actorId = (int)$u['id'];
    $ipReset = $cekBatasGagalToken('reset_sistem_' . $actorId);

    $konfirmasi = trim((string)($body['konfirmasi'] ?? ''));
    if ($konfirmasi !== 'RESET DATA PASSPLAY') {
      Respons::fail(422, 'Ketik tepat "RESET DATA PASSPLAY" pada kolom konfirmasi.');
    }

    $kataSandi = (string)($body['kata_sandi'] ?? '');
    $qPwd = $db->prepare("SELECT kata_sandi, peran, aktif FROM pengguna WHERE id = ? LIMIT 1");
    $qPwd->execute([$actorId]);
    $aktor = $qPwd->fetch();
    if (!$aktor || (int)$aktor['aktif'] !== 1 || !in_array($aktor['peran'], ['pemilik', 'admin'], true)) {
      Respons::fail(403, 'Akses ditolak untuk reset data sistem.');
    }
    if ($kataSandi === '' || !password_verify($kataSandi, (string)$aktor['kata_sandi'])) {
      $catatGagalToken('reset_sistem_' . $actorId, $ipReset);
      Respons::fail(403, 'Kata sandi akun Anda tidak sesuai.');
    }

    $hapusProdukPelanggan = !array_key_exists('hapus_produk_pelanggan', $body) || filter_var($body['hapus_produk_pelanggan'], FILTER_VALIDATE_BOOLEAN);
    $hapusReseller = !array_key_exists('hapus_reseller', $body) || filter_var($body['hapus_reseller'], FILTER_VALIDATE_BOOLEAN);
    $hapusCookieNetflix = !array_key_exists('hapus_cookie_netflix', $body) || filter_var($body['hapus_cookie_netflix'], FILTER_VALIDATE_BOOLEAN);
    $hapusKaryawan = filter_var($body['hapus_karyawan'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $hapusLog = !array_key_exists('hapus_log', $body) || filter_var($body['hapus_log'], FILTER_VALIDATE_BOOLEAN);

    if (!$hapusProdukPelanggan && !$hapusReseller && !$hapusCookieNetflix && !$hapusKaryawan && !$hapusLog) {
      Respons::fail(422, 'Pilih minimal satu kategori data yang ingin direset.');
    }

    $terhapus = [];
    $tabelUntukAutoInc = [];
    $existingTables = array_flip($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));

    $hapusTabel = static function (string $tabel, string $where = '', array $params = []) use ($db, &$terhapus, &$tabelUntukAutoInc, $existingTables): void {
      if (!preg_match('/^[a-z0-9_]+$/', $tabel)) {
        throw new RuntimeException('Nama tabel tidak valid.');
      }
      if (!isset($existingTables[$tabel])) {
        return;
      }
      $sql = $where === '' ? "DELETE FROM `{$tabel}`" : "DELETE FROM `{$tabel}` WHERE {$where}";
      $stmt = $db->prepare($sql);
      $stmt->execute($params);
      $terhapus[$tabel] = $stmt->rowCount();
      if ($where === '') {
        $tabelUntukAutoInc[] = $tabel;
      }
    };

    $db->beginTransaction();
    try {
      // Hapus berurutan dari tabel anak ke induk agar aman terhadap Foreign Key.
      // Akun pemilik/admin, konektor_supplier (bot/worker), pengaturan, dan kategori_produk tidak disentuh.
      if ($hapusProdukPelanggan) {
        foreach ([
          'detail_inventaris',
          'langganan',
          'detail_transaksi',
          'transaksi',
          'mutasi_stok',
          'pemenuhan',
          'produk_supplier_bot',
          'inventaris',
          'canva_publik_klaim',
          'canva_kopi_dukungan',
          'pelanggan',
          'produk',
          'pemasok',
          'pengeluaran',
          'netflix_penjualan',
        ] as $tbl) {
          $hapusTabel($tbl);
        }
      }

      if ($hapusReseller) {
        foreach ([
          'reseller_klaim_garansi',
          'reseller_refund_pengajuan',
          'reseller_netflix_order',
          'reseller_topup',
          'reseller_mutasi_saldo',
          'reseller_dompet',
        ] as $tbl) {
          $hapusTabel($tbl);
        }
        $hapusTabel('pengguna', "peran = 'reseller' AND peran NOT IN ('pemilik', 'admin') AND id <> ?", [$actorId]);
      }

      if ($hapusCookieNetflix) {
        $hapusTabel('netflix_cookie_ekstrak');
      }

      if ($hapusKaryawan) {
        $hapusTabel('pengguna', "peran = 'karyawan' AND peran NOT IN ('pemilik', 'admin') AND id <> ?", [$actorId]);
      }

      if ($hapusLog) {
        foreach (['notifikasi', 'email_log', 'pemulihan_kata_sandi', 'percobaan_masuk', 'log_aktivitas'] as $tbl) {
          $hapusTabel($tbl);
        }
      }

      $audit('reset_sistem', 'sistem', null, [
        'opsi' => [
          'hapus_produk_pelanggan' => $hapusProdukPelanggan,
          'hapus_reseller' => $hapusReseller,
          'hapus_cookie_netflix' => $hapusCookieNetflix,
          'hapus_karyawan' => $hapusKaryawan,
          'hapus_log' => $hapusLog,
        ],
        'terhapus' => $terhapus,
      ]);

      $db->commit();
    } catch (Throwable $e) {
      if ($db->inTransaction()) $db->rollBack();
      throw $e;
    }

    // Reset AUTO_INCREMENT di luar transaksi agar DDL tidak mengganggu atomisitas DELETE.
    foreach (array_unique($tabelUntukAutoInc) as $tbl) {
      try {
        $db->exec("ALTER TABLE `{$tbl}` AUTO_INCREMENT = 1");
      } catch (Throwable $e) {
        // Abaikan bila hak ALTER dibatasi oleh konfigurasi shared hosting.
      }
    }

    $totalDihapus = array_sum($terhapus);
    Respons::ok([
      'total_baris_dihapus' => $totalDihapus,
      'terhapus' => $terhapus,
      'dipertahankan' => [
        'admin_pemilik' => (int)$db->query("SELECT COUNT(*) FROM pengguna WHERE peran IN ('pemilik', 'admin')")->fetchColumn(),
        'konektor_supplier' => (int)$db->query('SELECT COUNT(*) FROM konektor_supplier')->fetchColumn(),
        'kategori_produk' => (int)$db->query('SELECT COUNT(*) FROM kategori_produk')->fetchColumn(),
        'pengaturan' => (int)$db->query('SELECT COUNT(*) FROM pengaturan')->fetchColumn(),
      ],
    ], "Reset selesai ({$totalDihapus} catatan dihapus). Akun Admin/Pemilik serta konfigurasi bot, worker, dan pengaturan tetap aman.");
  }

    Permintaan::json(404,['berhasil'=>false,'pesan'=>'Endpoint tidak ditemukan.']);
} catch (DomainException $e) {
    $code = (int)$e->getCode();
    Permintaan::json(in_array($code, [403, 404, 409, 429, 500, 502], true) ? $code : 422, ['berhasil'=>false,'pesan'=>$e->getMessage()]);
} catch (PDOException $e) {
    error_log('[PassPlay DB] '.$e->getMessage());
    $isPublicReq = str_starts_with($path, '/api/publik/') || in_array($path, ['/api/reseller/daftar', '/api/lupa-sandi', '/api/reset-sandi'], true);
    if ($isPublicReq) {
        Permintaan::json(500, ['berhasil'=>false,'pesan'=>'Permintaan belum dapat diproses karena kendala teknis sistem. Silakan hubungi Tim Support untuk perbaikan kendala.']);
    }
    if ((string)$e->getCode()==='23000') Permintaan::json(409,['berhasil'=>false,'pesan'=>'Data bertentangan dengan catatan yang sudah ada. Periksa kode unik atau relasi data.']);
    Permintaan::json(500,['berhasil'=>false,'pesan'=>'Terjadi kesalahan penyimpanan data. Periksa konfigurasi atau log server.']);
}
catch (Throwable $e) {
    error_log('[PassPlay] '.$e->getMessage());
    $isPublicReq = str_starts_with($path, '/api/publik/') || in_array($path, ['/api/reseller/daftar', '/api/lupa-sandi', '/api/reset-sandi'], true);
    if ($isPublicReq) {
        Permintaan::json(500, ['berhasil'=>false,'pesan'=>'Terjadi kendala teknis pada layanan publik. Silakan hubungi Tim Support untuk perbaikan kendala.']);
    }
    Permintaan::json(500,['berhasil'=>false,'pesan'=>'Terjadi kesalahan pada server.']);
}
