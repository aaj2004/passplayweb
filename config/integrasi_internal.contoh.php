<?php
declare(strict_types=1);

/*
 * Salin file ini menjadi integrasi_internal.php, lalu ganti nilainya dengan
 * token acak minimal 32 karakter. File asli diabaikan oleh Git.
 *
 * Mode Hybrid (Web di Arenhost + Worker Telegram di Termux/VPS via Cloudflare Tunnel):
 * - worker_url: URL HTTPS tunnel worker Anda, mis. https://worker-rahasia.domainanda.my.id
 *   (Kosongkan atau biarkan http://127.0.0.1:5050 bila worker berjalan satu mesin dengan PHP.)
 * - worker_api_key: harus sama persis dengan WORKER_API_KEY di .env worker Telegram.
 * - cf_access_client_id / cf_access_client_secret: opsional jika memakai Cloudflare Access Service Token.
 */
return [
    'n8n_ingest_token' => 'GANTI_DENGAN_TOKEN_ACAK_MINIMAL_32_KARAKTER',
    'worker_url' => 'http://127.0.0.1:5050',
    'worker_api_key' => 'GANTI_DENGAN_KUNCI_WORKER_ACAK_MINIMAL_32_KARAKTER',
    'cf_access_client_id' => '',
    'cf_access_client_secret' => '',
];
