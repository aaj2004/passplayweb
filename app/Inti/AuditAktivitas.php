<?php
declare(strict_types=1);
final class AuditAktivitas {
    public static function log(PDO $db, string $aksi, string $entitas, ?int $entitasId = null, array $detail = []): void {
        $u = Autentikasi::user();
        $q = $db->prepare('INSERT INTO log_aktivitas (pengguna_id, aksi, entitas, entitas_id, detail_json, alamat_ip, dibuat_pada) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())');
        $ip = class_exists('Keamanan') ? Keamanan::clientIp() : substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 45);
        $q->execute([$u['id'] ?? null, $aksi, $entitas, $entitasId, json_encode($detail, JSON_UNESCAPED_UNICODE), $ip]);
    }
}
