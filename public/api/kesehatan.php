<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
 require dirname(__DIR__, 2) . '/app/Inti/KoneksiBasisData.php';
 KoneksiBasisData::connection()->query('SELECT 1');
 http_response_code(200);
 echo json_encode(['status'=>'sehat','aplikasi'=>'PassPlay','database'=>'terhubung']);
} catch (Throwable $e) {
 error_log('[PassPlay health] '.$e->getMessage());
 http_response_code(503);
 echo json_encode(['status'=>'perlu_pemeriksaan','aplikasi'=>'PassPlay','database'=>'tidak_terhubung']);
}
