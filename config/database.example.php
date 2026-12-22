<?php
declare(strict_types=1);
return [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'name' => getenv('DB_NAME') ?: 'passplay',
    'user' => getenv('DB_USER') ?: 'passplay_user',
    'pass' => getenv('DB_PASS') ?: '',
    'charset' => 'utf8mb4',
];
