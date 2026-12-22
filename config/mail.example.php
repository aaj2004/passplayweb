<?php
declare(strict_types=1);
return [
 'host' => getenv('SMTP_HOST') ?: '', 'port' => (int)(getenv('SMTP_PORT') ?: 587),
 'username' => getenv('SMTP_USER') ?: '', 'password' => getenv('SMTP_PASS') ?: '',
 'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls', 'from_address' => getenv('SMTP_FROM') ?: 'noreply@passplay.my.id',
 'from_name' => getenv('SMTP_FROM_NAME') ?: 'PassPlay',
 // URL publik aplikasi untuk tautan pemulihan kata sandi, mis. https://app.domainanda.com
 'app_url' => getenv('PASSPLAY_APP_URL') ?: '',
 // Isi hanya domain resmi penyedia yang memang mengizinkan undangan/transfer akses.
 'allowed_invite_hosts' => array_filter(array_map('trim', explode(',', getenv('INVITE_ALLOWED_HOSTS') ?: ''))),
];
