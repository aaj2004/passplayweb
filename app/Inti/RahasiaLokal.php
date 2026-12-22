<?php
declare(strict_types=1);

/**
 * Helper enkripsi simetris lokal (AES-256-GCM) untuk melindungi kredensial SMTP,
 * cookie Netflix, dan cadangan basis data agar tidak tersimpan plaintext pada SQL/disk.
 */
final class RahasiaLokal {
    private const PREFIX = 'enc:v1:';
    private const BLOB_HEADER = 'PPBKv1';

    public static function appKey(): string {
        $raw = trim((string)(getenv('PASSPLAY_APP_KEY') ?: ($_ENV['PASSPLAY_APP_KEY'] ?? '')));
        if ($raw !== '') {
            return self::normalizeKey($raw);
        }

        $keyFile = dirname(__DIR__, 2) . '/config/kunci_aplikasi.php';
        if (is_file($keyFile)) {
            $loaded = require $keyFile;
            if (is_string($loaded) && trim($loaded) !== '') {
                return self::normalizeKey(trim($loaded));
            }
        }

        $dir = dirname($keyFile);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Direktori konfigurasi kunci aplikasi tidak dapat dibuat.');
        }
        $hex = bin2hex(random_bytes(32));
        $php = "<?php\ndeclare(strict_types=1);\nreturn '{$hex}';\n";
        $tmp = $keyFile . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $php, LOCK_EX) === false) {
            throw new RuntimeException('Berkas kunci aplikasi lokal gagal dibuat.');
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $keyFile)) {
            @unlink($tmp);
            $loadedAgain = is_file($keyFile) ? (require $keyFile) : '';
            if (is_string($loadedAgain) && trim($loadedAgain) !== '') {
                return self::normalizeKey(trim($loadedAgain));
            }
            throw new RuntimeException('Berkas kunci aplikasi lokal gagal diselesaikan.');
        }
        @chmod($keyFile, 0600);
        return self::normalizeKey($hex);
    }

    public static function normalizeKey(string $secret): string {
        $clean = trim($secret);
        if ($clean === '') {
            throw new InvalidArgumentException('Kunci enkripsi tidak boleh kosong.');
        }
        if (preg_match('/^[a-f0-9]{64}$/i', $clean)) {
            $bin = hex2bin($clean);
            if ($bin !== false && strlen($bin) === 32) {
                return $bin;
            }
        }
        return hash('sha256', $clean, true);
    }

    public static function isEncrypted(string $value): bool {
        return str_starts_with($value, self::PREFIX);
    }

    public static function encryptSecret(string $plain): string {
        if ($plain === '') return '';
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('Ekstensi OpenSSL wajib aktif untuk enkripsi rahasia.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::appKey(), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new RuntimeException('Gagal mengenkripsi rahasia lokal.');
        }
        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    public static function decryptSecret(string $stored): string {
        if ($stored === '') return '';
        if (!self::isEncrypted($stored)) {
            return $stored;
        }
        if (!function_exists('openssl_decrypt')) {
            throw new RuntimeException('Ekstensi OpenSSL wajib aktif untuk dekripsi rahasia.');
        }
        $payload = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($payload === false || strlen($payload) < 29) {
            throw new RuntimeException('Format data terenkripsi tidak valid.');
        }
        $iv = substr($payload, 0, 12);
        $tag = substr($payload, 12, 16);
        $cipher = substr($payload, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', self::appKey(), OPENSSL_RAW_DATA, $iv, $tag, '');
        if ($plain === false) {
            throw new RuntimeException('Dekripsi rahasia gagal (kunci tidak cocok atau data rusak).');
        }
        return $plain;
    }

    public static function encryptBackupBlob(string $binary, string $keySecret): string {
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('Ekstensi OpenSSL wajib aktif untuk mengenkripsi cadangan.');
        }
        $key = self::normalizeKey($keySecret);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($binary, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::BLOB_HEADER, 16);
        if ($cipher === false || strlen($tag) !== 16) {
            throw new RuntimeException('Gagal mengenkripsi berkas cadangan.');
        }
        return self::BLOB_HEADER . $iv . $tag . $cipher;
    }

    public static function decryptBackupBlob(string $encoded, string $keySecret): string {
        if (!function_exists('openssl_decrypt')) {
            throw new RuntimeException('Ekstensi OpenSSL wajib aktif untuk mendekripsi cadangan.');
        }
        $hdrLen = strlen(self::BLOB_HEADER);
        if (!str_starts_with($encoded, self::BLOB_HEADER) || strlen($encoded) < ($hdrLen + 28)) {
            throw new RuntimeException('Format berkas cadangan terenkripsi tidak dikenali.');
        }
        $key = self::normalizeKey($keySecret);
        $iv = substr($encoded, $hdrLen, 12);
        $tag = substr($encoded, $hdrLen + 12, 16);
        $cipher = substr($encoded, $hdrLen + 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::BLOB_HEADER);
        if ($plain === false) {
            throw new RuntimeException('Dekripsi berkas cadangan gagal (kunci salah atau berkas rusak).');
        }
        return $plain;
    }
}
