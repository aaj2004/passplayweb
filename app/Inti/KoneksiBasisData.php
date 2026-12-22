<?php
declare(strict_types=1);
final class KoneksiBasisData {
    private static ?PDO $db = null;
    public static function connection(): PDO {
        if (self::$db) return self::$db;
        $file = dirname(__DIR__, 2) . '/config/database.php';
        if (!is_file($file)) $file = dirname(__DIR__, 2) . '/config/basis_data.php';
        if (!is_file($file)) throw new RuntimeException('Database configuration not found. Copy database.example.php to database.php.');
        $c = require $file;
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $c['host'], $c['port'] ?? '3306', $c['name'], $c['charset'] ?? 'utf8mb4');
        self::$db = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
        ]);
        return self::$db;
    }
}
