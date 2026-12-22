<?php
declare(strict_types=1);
final class Respons {
    public static function ok(array $data = [], string $pesan = 'Berhasil.'): never { Permintaan::json(200, ['berhasil'=>true,'pesan'=>$pesan,'data'=>$data]); }
    public static function created(array $data = [], string $pesan = 'Data berhasil dibuat.'): never { Permintaan::json(201, ['berhasil'=>true,'pesan'=>$pesan,'data'=>$data]); }
    public static function fail(int $status, string $pesan, array $errors = []): never { Permintaan::json($status, ['berhasil'=>false,'pesan'=>$pesan,'kesalahan'=>$errors]); }
}
