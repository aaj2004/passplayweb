<?php
declare(strict_types=1);
$public = __DIR__ . '/public';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_contains($path, '..') || str_starts_with(basename($path), '.')) {
    http_response_code(403);
    exit;
}
$file = $public . $path;
if ($path === '/' || $path === '/app' || $path === '/app/' || $path === '/app/index.html') {
    if (is_file($public . '/app/index.html')) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        readfile($public . '/app/index.html');
        return true;
    }
}
if ($path !== '/' && is_file($file)) return false;
if (str_starts_with($path, '/api')) {
    if (is_file($file)) return false;
    require $public . '/api/index.php';
    return true;
}
if ($path !== '/' && pathinfo($path, PATHINFO_EXTENSION) !== '' && !str_ends_with($path, '.html')) {
    return false;
}
if (is_file($public . '/app/index.html')) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    readfile($public . '/app/index.html');
    return true;
}
return false;
