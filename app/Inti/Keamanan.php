<?php
declare(strict_types=1);
final class Keamanan {
    public static function boot(): void {
        @ini_set('display_errors', '0');
        $secure = self::isHttpsRequest();
        if ($secure) header('Strict-Transport-Security: max-age=31536000');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        session_name('PASSPLAYSESSID');
        session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        header('Cache-Control: no-store, private, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; base-uri 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com data:; script-src 'self' https://challenges.cloudflare.com; frame-src https://challenges.cloudflare.com; connect-src 'self'; form-action 'self'");
    }
    public static function isHttpsRequest(): bool {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
        if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') return true;
        $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote !== '' && self::isTrustedProxy($remote)) {
            $proto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
            if ($proto === 'https') return true;
            $cfVisitor = (string)($_SERVER['HTTP_CF_VISITOR'] ?? '');
            if ($cfVisitor !== '' && str_contains($cfVisitor, '"https"')) return true;
        }
        return false;
    }
    public static function clientIp(): string {
        $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remote === '' || !self::isTrustedProxy($remote)) {
            return substr($remote, 0, 45);
        }
        $cfIp = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return substr($cfIp, 0, 45);
        }
        $xff = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($xff !== '') {
            $parts = array_reverse(array_map('trim', explode(',', $xff)));
            foreach ($parts as $cand) {
                if ($cand !== '' && filter_var($cand, FILTER_VALIDATE_IP) && !self::isTrustedProxy($cand)) {
                    return substr($cand, 0, 45);
                }
            }
        }
        return substr($remote, 0, 45);
    }
    private static function isTrustedProxy(string $ip): bool {
        $raw = trim((string)(getenv('PASSPLAY_TRUSTED_PROXIES') ?: ($_ENV['PASSPLAY_TRUSTED_PROXIES'] ?? '')));
        if ($raw === '' || !filter_var($ip, FILTER_VALIDATE_IP)) return false;
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $entry) {
            if (self::ipMatchesCidr($ip, $entry)) return true;
        }
        return false;
    }
    private static function ipMatchesCidr(string $ip, string $cidr): bool {
        if (!str_contains($cidr, '/')) {
            $a = @inet_pton($ip);
            $b = @inet_pton($cidr);
            return $a !== false && $b !== false && $a === $b;
        }
        [$net, $bitsStr] = explode('/', $cidr, 2);
        if (!is_numeric($bitsStr)) return false;
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) return false;
        $bits = (int)$bitsStr;
        $maxBits = strlen($ipBin) * 8;
        if ($bits < 0 || $bits > $maxBits) return false;
        $bytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($netBin, 0, $bytes)) return false;
        if ($rem > 0) {
            $mask = (0xFF << (8 - $rem)) & 0xFF;
            if ((ord($ipBin[$bytes]) & $mask) !== (ord($netBin[$bytes]) & $mask)) return false;
        }
        return true;
    }
    public static function csrf(): string {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }
    public static function verifyCsrf(): void {
        if (in_array(Permintaan::method(), ['GET','HEAD','OPTIONS'])) return;
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!$sent || !hash_equals($_SESSION['csrf'] ?? '', $sent)) Permintaan::json(419, ['pesan'=>'Sesi keamanan tidak valid. Muat ulang halaman dan coba kembali.']);
    }
}
