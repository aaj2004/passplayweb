<?php
declare(strict_types=1);
final class Permintaan {
    public static function json(int $status, array $data): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    public static function body(): array {
        $raw = file_get_contents('php://input') ?: '';
        if (strlen($raw) > 1048576) self::json(413, ['pesan' => 'Ukuran permintaan melebihi batas 1 MB.']);
        if ($raw === '') return [];
        $data = json_decode($raw, true);
        if (!is_array($data)) self::json(400, ['pesan' => 'Format JSON tidak valid.']);
        return $data;
    }
    public static function method(): string { return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'); }
    public static function path(): string {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return '/' . trim($path, '/');
    }
}
