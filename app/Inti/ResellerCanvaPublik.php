<?php
declare(strict_types=1);

/**
 * Helper terpusat untuk Portal Publik Canva Gratis, Reseller Netflix (Dompet/Mutasi),
 * QRIS GoPay Dinamis, serta webhook konfirmasi mutasi top-up.
 */
final class ResellerCanvaPublik {
    public static function muatPengaturan(PDO $db): array {
        $keys = [
            'reseller_harga_1u1p',
            'reseller_harga_anti_limit',
            'reseller_harga_full_garansi',
            'reseller_daftar_mandiri_aktif',
            'reseller_refund_whatsapp',
            'reseller_problem_whatsapp',
            'reseller_garansi_whatsapp_karyawan',
            'qris_gopay_merchant_raw',
            'topup_webhook_secret',
            'topup_maks_nominal',
            'canva_publik_aktif',
            'canva_publik_slug',
            'canva_publik_limit_harian',
            'canva_publik_limit_ip_harian',
            'canva_publik_turnstile_site_key',
            'canva_publik_turnstile_secret',
            'canva_iklan_reseller_aktif',
            'canva_kopi_aktif',
            'canva_kopi_link_eksternal',
            'canva_kopi_pesan',
            'canva_grup_link_eksternal',
        ];
        $in = implode(',', array_fill(0, count($keys), '?'));
        $st = $db->prepare("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ({$in})");
        $st->execute($keys);
        $raw = $st->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $secret = trim((string)($raw['topup_webhook_secret'] ?? ''));
        if (strlen($secret) < 24) {
            $secret = bin2hex(random_bytes(24));
            $db->prepare("INSERT INTO pengaturan(kunci, nilai, diubah_pada) VALUES('topup_webhook_secret', ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai), diubah_pada=UTC_TIMESTAMP()")
               ->execute([$secret]);
        }

        $maksTopup = (int)($raw['topup_maks_nominal'] ?? 100000);
        if ($maksTopup < 10000 || $maksTopup > 100000) {
            $maksTopup = 100000;
        }

        $defaultPesanKopi = 'Suka dengan program Canva Gratis ini? Traktir Admin secangkir kopi untuk membantu biaya server & layanan.';
        $rawSlug = trim((string)($raw['canva_publik_slug'] ?? ''));
        $slug = 'canva';
        if ($rawSlug !== '') {
            $kandidat = self::normalisasiSlugCanva($rawSlug);
            if (self::apakahSlugCanvaValid($kandidat)) {
                $slug = $kandidat;
            }
        }

        return [
            'reseller_harga_1u1p' => max(1000.0, (float)($raw['reseller_harga_1u1p'] ?? 15000)),
            'reseller_harga_anti_limit' => max(1000.0, (float)($raw['reseller_harga_anti_limit'] ?? 20000)),
            'reseller_harga_full_garansi' => max(1000.0, (float)($raw['reseller_harga_full_garansi'] ?? 20000)),
            'reseller_daftar_mandiri_aktif' => (($raw['reseller_daftar_mandiri_aktif'] ?? '1') === '1'),
            'reseller_refund_whatsapp' => trim((string)($raw['reseller_refund_whatsapp'] ?? '')),
            'reseller_problem_whatsapp' => trim((string)($raw['reseller_problem_whatsapp'] ?? '')),
            'reseller_garansi_whatsapp_karyawan' => trim((string)($raw['reseller_garansi_whatsapp_karyawan'] ?? '')),
            'qris_gopay_merchant_raw' => trim((string)($raw['qris_gopay_merchant_raw'] ?? '')),
            'topup_webhook_secret' => $secret,
            'topup_maks_nominal' => $maksTopup,
            'canva_publik_aktif' => (($raw['canva_publik_aktif'] ?? '1') === '1'),
            'canva_publik_slug' => $slug,
            'canva_publik_limit_harian' => max(1, min(1000, (int)($raw['canva_publik_limit_harian'] ?? 30))),
            'canva_publik_limit_ip_harian' => max(1, min(20, (int)($raw['canva_publik_limit_ip_harian'] ?? 2))),
            'canva_publik_turnstile_site_key' => trim((string)($raw['canva_publik_turnstile_site_key'] ?? '')),
            'canva_publik_turnstile_secret' => trim((string)($raw['canva_publik_turnstile_secret'] ?? '')),
            'canva_iklan_reseller_aktif' => (($raw['canva_iklan_reseller_aktif'] ?? '1') === '1'),
            'canva_kopi_aktif' => (($raw['canva_kopi_aktif'] ?? '1') === '1'),
            'canva_kopi_link_eksternal' => trim((string)($raw['canva_kopi_link_eksternal'] ?? '')),
            'canva_kopi_pesan' => trim((string)($raw['canva_kopi_pesan'] ?? '')) ?: $defaultPesanKopi,
            'canva_grup_link_eksternal' => trim((string)($raw['canva_grup_link_eksternal'] ?? '')),
        ];
    }

    private const RESERVED_SLUGS = [
        'api', 'app', 'assets', 'login', 'masuk', 'daftar', 'register', 'gabung',
        'lupa', 'reset', 'reseller', 'admin', 'dashboard', 'dasbor', 'config',
        'database', 'storage', 'vendor', 'favicon', 'robots', 'sitemap', 'health', 'kesehatan',
    ];

    public static function normalisasiSlugCanva(string $raw): string {
        $s = strtolower(trim($raw, " \t\n\r\0\x0B/"));
        $s = preg_replace('/[\s_]+/', '-', $s) ?? $s;
        $s = preg_replace('/-+/', '-', $s) ?? $s;
        return trim($s, '-');
    }

    public static function apakahSlugCanvaValid(string $slug): bool {
        if ($slug === '' || in_array($slug, self::RESERVED_SLUGS, true)) {
            return false;
        }
        return (bool)preg_match('/^[a-z0-9](?:[a-z0-9]|-(?=[a-z0-9])){2,39}$/', $slug);
    }

    public static function pastikanDompet(PDO $db, int $userId): void {
        $db->prepare('INSERT IGNORE INTO reseller_dompet(user_id, saldo, total_topup, total_belanja) VALUES(?, 0, 0, 0)')
           ->execute([$userId]);
    }

    public static function hitungKuotaNetflixTersedia(PDO $db): array {
        $row = $db->query("
            SELECT
              COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' AND (tipe_stok='1u1p' OR tipe_stok='campuran') THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) AS kuota_1u1p,
              COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' AND (tipe_stok='anti_limit' OR tipe_stok='campuran') THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) AS kuota_anti_limit,
              COALESCE(SUM(CASE WHEN aktif=1 AND status <> 'tidak_valid' THEN GREATEST(0, kuota_maks - terpakai) ELSE 0 END), 0) AS kuota_total
            FROM netflix_cookie_ekstrak
        ")->fetch() ?: [];
        return [
            '1u1p' => (int)($row['kuota_1u1p'] ?? 0),
            'anti_limit' => (int)($row['kuota_anti_limit'] ?? 0),
            'total' => (int)($row['kuota_total'] ?? 0),
        ];
    }

    public static function batasHariIniUtc(): array {
        $todayWib = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
        return [
            $todayWib->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $todayWib->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ];
    }

    public static function linkSlotMasihSegar(array $slot, string $perangkat): bool {
        $col = 'link_' . $perangkat;
        $url = trim((string)($slot[$col] ?? ''));
        if ($url === '' || (string)($slot['status'] ?? '') !== 'valid') {
            return false;
        }
        $expRaw = trim((string)($slot['expires_at'] ?? ''));
        if ($expRaw === '') {
            return false;
        }
        try {
            $expDt = new DateTimeImmutable(str_replace(' ', 'T', $expRaw), new DateTimeZone('Asia/Jakarta'));
            $minSafe = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('+10 minutes');
            return $expDt > $minSafe;
        } catch (Throwable) {
            return false;
        }
    }

    public static function apakahDuplicateKeyPdo(PDOException $e): bool {
        $driverCode = (int)($e->errorInfo[1] ?? 0);
        return $driverCode === 1062 || str_contains(strtolower($e->getMessage()), 'duplicate entry');
    }

    public static function longgarkanKolomNullablePublik(PDO $db): void {
        foreach ([
            'ALTER TABLE email_log MODIFY COLUMN dibuat_oleh BIGINT UNSIGNED NULL DEFAULT NULL',
            'ALTER TABLE canva_publik_klaim MODIFY COLUMN email_log_id BIGINT UNSIGNED NULL DEFAULT NULL',
            'ALTER TABLE log_aktivitas MODIFY COLUMN pengguna_id BIGINT UNSIGNED NULL DEFAULT NULL',
        ] as $ddl) {
            try {
                $db->exec($ddl);
            } catch (Throwable) {
                // Abaikan bila hak ALTER dibatasi atau kolom sudah nullable.
            }
        }
    }

    public static function buatAntreanEmailLog(PDO $db, string $to, string $subject, ?int $dibuatOleh): int {
        try {
            $log = $db->prepare("INSERT INTO email_log(penerima, subjek, status, dibuat_oleh) VALUES(?, ?, 'antrean', ?)");
            $log->execute([$to, $subject, $dibuatOleh]);
            return (int)$db->lastInsertId();
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000' && $dibuatOleh === null) {
                self::longgarkanKolomNullablePublik($db);
                try {
                    $log = $db->prepare("INSERT INTO email_log(penerima, subjek, status, dibuat_oleh) VALUES(?, ?, 'antrean', ?)");
                    $log->execute([$to, $subject, null]);
                    return (int)$db->lastInsertId();
                } catch (PDOException) {
                    // Jika shared hosting menolak ALTER COLUMN, pakai ID pemilik/pengguna aktif pertama untuk FK log.
                    $fallbackUid = (int)($db->query("SELECT id FROM pengguna WHERE aktif = 1 ORDER BY (peran = 'pemilik') DESC, id ASC LIMIT 1")->fetchColumn() ?: 0);
                    if ($fallbackUid > 0) {
                        $log = $db->prepare("INSERT INTO email_log(penerima, subjek, status, dibuat_oleh) VALUES(?, ?, 'antrean', ?)");
                        $log->execute([$to, $subject, $fallbackUid]);
                        return (int)$db->lastInsertId();
                    }
                    throw $e;
                }
            }
            throw $e;
        }
    }

    public static function kirimEmailUndanganCanva(
        PDO $db,
        string $to,
        string $namaPenerima,
        string $subject,
        string $productName,
        string $inviteUrl,
        ?int $dibuatOleh,
        callable $muatSmtp,
        callable $validUrl,
        ?int $existingEmailLogId = null
    ): int {
        $invite = $validUrl($inviteUrl);
        $ec = $muatSmtp($db);
        // Pengiriman berjalan di request HTTP (bukan worker antrean). Bila proses PHP
        // sebelumnya dihentikan hosting saat koneksi SMTP menggantung, log akan tetap
        // berstatus "antrean". Tandai entri lama sebagai gagal agar tidak menyesatkan
        // operator bahwa sistem akan mencoba mengirimnya kembali.
        $db->prepare("UPDATE email_log
            SET status='gagal', pesan_gagal='Waktu koneksi SMTP habis sebelum pengiriman selesai. Silakan kirim ulang.'
            WHERE status='antrean' AND dibuat_pada < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 20 MINUTE)")
            ->execute();
        $logId = ($existingEmailLogId !== null && $existingEmailLogId > 0)
            ? $existingEmailLogId
            : self::buatAntreanEmailLog($db, $to, $subject, $dibuatOleh);

        try {
            $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
            if (!is_file($autoload)) {
                throw new RuntimeException('PHPMailer belum dipasang melalui Composer.');
            }
            require_once $autoload;
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $ec['host'];
            // Nilai bawaan PHPMailer adalah 300 detik. Pada shared hosting, request
            // sering dihentikan lebih dulu; exception pun tidak sempat menandai log
            // sebagai gagal. Batas ini harus lebih singkat dari timeout PHP/web server.
            $mail->Timeout = 15;
            $hasAuth = (trim((string)($ec['username'] ?? '')) !== '' && (string)($ec['password'] ?? '') !== '');
            $mail->SMTPAuth = $hasAuth;
            if ($hasAuth) {
                $mail->Username = (string)$ec['username'];
                $mail->Password = (string)$ec['password'];
            }
            $mail->Port = (int)$ec['port'];
            $mail->SMTPSecure = ($ec['encryption'] === 'ssl'
                ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : ($ec['encryption'] === 'tls' ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : ''));
            if (empty($ec['encryption']) || $ec['encryption'] === 'none') {
                $mail->SMTPAutoTLS = false;
            }
            // Diagnostik koneksi produksi: sengaja tidak mencatat kredensial, penerima,
            // atau isi email. Ini membantu membedakan cache DNS PHP-FPM dari masalah
            // host/port SMTP saat hosting dan terminal menghasilkan resolusi berbeda.
            $smtpHost = trim((string)$ec['host']);
            $ipv4 = $smtpHost !== '' ? (@gethostbynamel($smtpHost) ?: []) : [];
            $ipv6 = [];
            if ($smtpHost !== '' && function_exists('dns_get_record') && defined('DNS_AAAA')) {
                $aaaa = @dns_get_record($smtpHost, DNS_AAAA) ?: [];
                foreach ($aaaa as $record) {
                    if (is_array($record) && !empty($record['ipv6'])) $ipv6[] = (string)$record['ipv6'];
                }
            }
            $probeErrno = 0;
            $probeError = '';
            $probeTarget = (($ec['encryption'] ?? '') === 'ssl' ? 'ssl://' : 'tcp://') . $smtpHost . ':' . (int)$mail->Port;
            $probeContext = stream_context_create(['ssl' => [
                'peer_name' => $smtpHost,
                'verify_peer' => true,
                'verify_peer_name' => true,
                'SNI_enabled' => true,
            ]]);
            $probe = $smtpHost !== '' ? @stream_socket_client($probeTarget, $probeErrno, $probeError, 8, STREAM_CLIENT_CONNECT, $probeContext) : false;
            $probeOk = is_resource($probe);
            if ($probeOk) fclose($probe);
            error_log(sprintf(
                '[PassPlay SMTP diagnosa] sapi=%s host=%s port=%d encryption=%s ipv4=%s ipv6=%s probe=%s probe_errno=%d probe_error=%s',
                PHP_SAPI,
                $smtpHost,
                (int)$mail->Port,
                (string)($ec['encryption'] ?? 'none'),
                implode(',', array_slice($ipv4, 0, 4)) ?: '-',
                implode(',', array_slice($ipv6, 0, 4)) ?: '-',
                $probeOk ? 'ok' : 'gagal',
                $probeErrno,
                $probeError !== '' ? substr($probeError, 0, 180) : '-'
            ));
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($ec['from_address'], $ec['from_name']);
            $mail->addAddress($to);
            $mail->isHTML(true);
            $safeUrl = htmlspecialchars($invite, ENT_QUOTES, 'UTF-8');
            $safeName = htmlspecialchars(trim($namaPenerima) ?: 'Pelanggan', ENT_QUOTES, 'UTF-8');
            $safeBrand = htmlspecialchars((string)($ec['from_name'] ?: 'PassPlay'), ENT_QUOTES, 'UTF-8');
            $safeProd = htmlspecialchars($productName, ENT_QUOTES, 'UTF-8');
            $mail->Subject = $subject;
            $mail->Body = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:24px auto;padding:28px;border:1px solid #e5e7eb;border-radius:12px;background:#ffffff;color:#1e293b"><h2 style="margin:0 0 12px 0;color:#0f172a;font-size:20px">' . $safeBrand . '</h2><p style="margin:0 0 12px 0;font-size:15px;line-height:1.6">Halo <b>' . $safeName . '</b>,</p><p style="margin:0 0 18px 0;font-size:14px;line-height:1.6;color:#334155">Undangan akses <b>' . $safeProd . '</b> Anda telah disiapkan. Klik tombol di bawah ini untuk membuka undangan Canva Anda:</p><table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0"><tr><td align="center" bgcolor="#0061e0" style="border-radius:8px;background-color:#0061e0"><a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="background-color:#0061e0;color:#ffffff;text-decoration:none;padding:13px 24px;border-radius:8px;font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;display:inline-block">Buka Undangan Canva Pro</a></td></tr></table><p style="margin:18px 0 0 0;font-size:12px;color:#64748b">Jika Anda tidak mengenali pesan ini, silakan abaikan email ini.</p></div>';
            $mail->AltBody = 'Halo ' . $safeName . ', undangan akses ' . $productName . ' Anda telah siap. Buka melalui tautan berikut: ' . $invite;
            $mail->send();
            $db->prepare("UPDATE email_log SET status='terkirim', dikirim_pada=UTC_TIMESTAMP() WHERE id=?")->execute([$logId]);
            return $logId;
        } catch (Throwable $e) {
            $db->prepare("UPDATE email_log SET status='gagal', pesan_gagal=? WHERE id=?")->execute([substr($e->getMessage(), 0, 500), $logId]);
            error_log('[PassPlay SMTP] ' . $e->getMessage());
            throw new RuntimeException('Email gagal dikirim. Periksa konfigurasi SMTP dan log server.', 502, $e);
        }
    }

    public static function verifikasiTurnstile(string $secret, string $token, string $ip): bool {
        if ($secret === '') {
            return true;
        }
        $tok = trim($token);
        if ($tok === '' || strlen($tok) > 4096) {
            return false;
        }
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'secret' => $secret,
                'response' => $tok,
                'remoteip' => $ip,
            ]),
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 4,
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        $data = $res ? (json_decode((string)$res, true) ?: []) : [];
        return !empty($data['success']);
    }

    public static function bacaSecretHeaderWebhook(): string {
        $h1 = trim((string)($_SERVER['HTTP_X_TOPUP_WEBHOOK_SECRET'] ?? ''));
        if ($h1 !== '') return $h1;
        $auth = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
        if ($auth === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                $lk = strtolower((string)$k);
                if ($lk === 'x-topup-webhook-secret') return trim((string)$v);
                if ($lk === 'authorization') $auth = trim((string)$v);
            }
        }
        if (preg_match('/^Bearer\s+(.+)$/i', $auth, $m)) {
            return trim($m[1]);
        }
        return '';
    }

    public static function ekstrakNominalMutasi(array $body): int {
        $text = trim((string)($body['teks'] ?? $body['pesan'] ?? $body['message'] ?? $body['notification'] ?? ''));
        $jenis = strtolower(trim((string)($body['jenis'] ?? '')));
        if ($jenis !== '' && in_array($jenis, ['keluar', 'debit', 'out', 'pengeluaran'], true)) {
            return 0;
        }
        if ($text !== '') {
            // Mutasi keluar eksplisit (tarik/transfer keluar/debit) selalu ditolak meskipun ada kata "berhasil diterima".
            $strictOut = (bool)preg_match('/\b(transfer ke|kirim ke|mengirim|tarik|penarikan|bayar ke|keluar|debit|top up ke|kirim saldo)\b/i', $text);
            if ($strictOut) {
                return 0;
            }
            $hasOut = (bool)preg_match('/\b(pembelian)\b/i', $text);
            $hasIn = (bool)preg_match('/\b(diterima|masuk|pembayaran qris|terima dana|kredit|berhasil diterima)\b/i', $text);
            if ($hasOut && !$hasIn) {
                return 0;
            }
        }

        if (isset($body['nominal']) && is_numeric($body['nominal'])) {
            $val = (int)round((float)$body['nominal']);
            return ($val > 0 && $val <= 150000) ? $val : 0;
        }
        $pattern = '/(?:rp\.?|idr)\s*([0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]{4,6})(?:[.,]00)?\b/i';
        if ($text !== '' && preg_match('/(?:diterima|masuk|pembayaran qris|terima dana|kredit|sebesar|nominal)\D{0,25}' . substr($pattern, 1), $text, $m)) {
            $val = (int)str_replace(['.', ','], '', $m[1]);
            return ($val > 0 && $val <= 150000) ? $val : 0;
        }
        if ($text !== '' && preg_match($pattern, $text, $m)) {
            $val = (int)str_replace(['.', ','], '', $m[1]);
            return ($val > 0 && $val <= 150000) ? $val : 0;
        }
        return 0;
    }

    /**
     * Eksekusi blok kritis di bawah named lock MySQL agar aman dari race condition (TOCTOU).
     */
    public static function withNamedLock(
        PDO $db,
        string $lockName,
        int $timeoutSec,
        callable $callback,
        string $busyMessage = 'Permintaan sebelumnya masih diproses. Coba sesaat lagi.',
        int $busyCode = 429
    ): mixed {
        $qLock = $db->prepare('SELECT GET_LOCK(?, ?)');
        $qLock->execute([$lockName, max(0, $timeoutSec)]);
        if ((int)$qLock->fetchColumn() !== 1) {
            throw new DomainException($busyMessage, $busyCode);
        }
        try {
            return $callback();
        } finally {
            try {
                $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
            } catch (Throwable) {
                // Abaikan jika koneksi sudah terputus; MySQL otomatis melepas session lock.
            }
        }
    }

    /**
     * Harus dipanggil saat caller belum memulai transaction atau di dalam transaction aktif?
     * Menjalankan transaksi atomik sendiri agar aman dipakai webhook maupun konfirmasi manual.
     */
    public static function terapkanKreditTopup(
        PDO $db,
        int $topupId,
        string $refWebhook,
        ?int $adminId,
        callable $audit,
        bool $idempotenJikaLunas = false
    ): array {
        $db->beginTransaction();
        try {
            $qTop = $db->prepare('SELECT t.*, u.nama AS reseller_nama FROM reseller_topup t JOIN pengguna u ON u.id = t.user_id WHERE t.id = ? FOR UPDATE');
            $qTop->execute([$topupId]);
            $top = $qTop->fetch();
            if (!$top) {
                throw new DomainException('Tagihan top-up tidak ditemukan.');
            }
            if ((string)$top['status'] !== 'menunggu') {
                if ($idempotenJikaLunas && (string)$top['status'] === 'lunas') {
                    $uid = (int)$top['user_id'];
                    $qWal = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ? LIMIT 1');
                    $qWal->execute([$uid]);
                    $saldoSaatIni = (float)$qWal->fetchColumn();
                    $db->commit();
                    return [
                        'id' => $topupId,
                        'nomor' => $top['nomor'],
                        'reseller_id' => $uid,
                        'reseller_nama' => $top['reseller_nama'],
                        'total_bayar' => (float)$top['total_bayar'],
                        'saldo_sesudah' => $saldoSaatIni,
                        'sudah_diproses' => true,
                    ];
                }
                throw new DomainException('Tagihan top-up sudah diproses sebelumnya (' . $top['status'] . ').');
            }

            $uid = (int)$top['user_id'];
            self::pastikanDompet($db, $uid);
            $qWal = $db->prepare('SELECT saldo FROM reseller_dompet WHERE user_id = ? FOR UPDATE');
            $qWal->execute([$uid]);
            $saldoSebelum = (float)$qWal->fetchColumn();
            $nominalKredit = (float)$top['total_bayar'];
            $saldoSesudah = $saldoSebelum + $nominalKredit;

            $db->prepare('UPDATE reseller_dompet SET saldo = ?, total_topup = total_topup + ?, diperbarui_pada = UTC_TIMESTAMP() WHERE user_id = ?')
               ->execute([$saldoSesudah, $nominalKredit, $uid]);
            $db->prepare("UPDATE reseller_topup SET status = 'lunas', metode = ?, referensi_webhook = ?, dikonfirmasi_oleh = ?, dibayar_pada = UTC_TIMESTAMP() WHERE id = ?")
               ->execute([$adminId ? 'manual_admin' : 'qris_gopay_webhook', mb_substr($refWebhook, 0, 250) ?: null, $adminId, $topupId]);

            $ket = $adminId
                ? "Top-up {$top['nomor']} dikonfirmasi Admin/Owner"
                : "Top-up {$top['nomor']} terkonfirmasi otomatis QRIS GoPay";
            $db->prepare("INSERT INTO reseller_mutasi_saldo(user_id, jenis, nominal, saldo_sebelum, saldo_sesudah, referensi, keterangan, dibuat_oleh) VALUES(?, 'topup', ?, ?, ?, ?, ?, ?)")
               ->execute([$uid, $nominalKredit, $saldoSebelum, $saldoSesudah, $top['nomor'], $ket, $adminId]);

            $db->prepare("INSERT INTO notifikasi(pengguna_id, jenis, judul, pesan) VALUES(?, 'topup_berhasil', ?, ?)")
               ->execute([
                   $uid,
                   "Top-Up Berhasil · {$top['nomor']}",
                   'Saldo Rp ' . number_format($nominalKredit, 0, ',', '.') . ' sudah masuk ke dompet reseller Anda.',
               ]);

            $audit($adminId ? 'konfirmasi_topup_admin' : 'topup_webhook_lunas', 'reseller_topup', $topupId, [
                'nomor' => $top['nomor'],
                'reseller_id' => $uid,
                'total_bayar' => $nominalKredit,
                'saldo_sesudah' => $saldoSesudah,
            ]);

            $db->commit();
            return [
                'id' => $topupId,
                'nomor' => $top['nomor'],
                'reseller_id' => $uid,
                'reseller_nama' => $top['reseller_nama'],
                'total_bayar' => $nominalKredit,
                'saldo_sesudah' => $saldoSesudah,
                'sudah_diproses' => false,
            ];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Buat kata sandi unik acak menggunakan CSPRNG (random_int) tanpa karakter membingungkan (0/O/l/1/I).
     */
    public static function generateKataSandiUnik(int $length = 16): string {
        $len = max(12, min(32, $length));
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnpqrstuvwxyz';
        $digits = '23456789';
        $symbols = '@#%*-_!';
        $all = $upper . $lower . $digits . $symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];
        for ($i = count($chars); $i < $len; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        // Fisher-Yates shuffle dengan random_int agar posisi kelas karakter tidak dapat ditebak
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }
}
