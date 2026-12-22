<?php
declare(strict_types=1);
final class Autentikasi {
    public static function user(): ?array { return $_SESSION['pengguna'] ?? null; }
    public static function signature(array $u): string {
        return hash('sha256', (string)($u['id'] ?? '') . '|' . (string)($u['peran'] ?? '') . '|' . (string)($u['kata_sandi'] ?? ''));
    }
    public static function startAuthenticatedSession(array $u): void {
        $_SESSION['pengguna'] = self::publicUser($u);
        $_SESSION['aktivitas_terakhir'] = time();
        $_SESSION['auth_sig'] = self::signature($u);
    }
    public static function requireUser(): array {
        $u = self::user();
        if (!$u) Respons::fail(401, 'Sesi berakhir. Silakan masuk kembali.');
        $now=time();$last=(int)($_SESSION['aktivitas_terakhir']??$now);
        if($now-$last>43200){$_SESSION=[];session_regenerate_id(true);Respons::fail(401,'Sesi berakhir karena tidak aktif selama 12 jam. Silakan masuk kembali.');}
        $_SESSION['aktivitas_terakhir']=$now;
        $q=KoneksiBasisData::connection()->prepare('SELECT id,nama,email,peran,aktif,status_approval,kata_sandi FROM pengguna WHERE id=? LIMIT 1');
        $q->execute([$u['id']]);$fresh=$q->fetch();
        if(!$fresh||(int)$fresh['aktif']!==1||($fresh['status_approval']??'disetujui')!=='disetujui'){$_SESSION=[];session_regenerate_id(true);Respons::fail(401,'Akun tidak aktif atau menunggu persetujuan pemilik aplikasi.');}
        $sessionSig = (string)($_SESSION['auth_sig'] ?? '');
        if ($sessionSig === '' || !hash_equals(self::signature($fresh), $sessionSig)) {
            $_SESSION = [];
            session_regenerate_id(true);
            Respons::fail(401, 'Sesi berakhir karena kata sandi atau hak akses akun berubah. Silakan masuk kembali.');
        }
        $_SESSION['pengguna']=self::publicUser($fresh);
        return $_SESSION['pengguna'];
    }
    public static function requireRole(array $roles): array {
        $u = self::requireUser();
        if (!in_array($u['peran'], $roles, true)) Respons::fail(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        return $u;
    }
    public static function publicUser(array $u): array {
        return ['id'=>(int)$u['id'],'nama'=>$u['nama'],'email'=>$u['email'],'peran'=>$u['peran'],'aktif'=>(bool)$u['aktif']];
    }
}
