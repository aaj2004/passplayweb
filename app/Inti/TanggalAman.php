<?php
declare(strict_types=1);
final class TanggalAman
{
    /**
     * Menambah durasi kalender tanpa overflow. Contoh: 31 Januari + 1 bulan
     * menjadi hari terakhir Februari, bukan tanggal pada bulan berikutnya.
     */
    public static function tambah(string $tanggal, string $jenis, int $nilai): ?string
    {
        $awal = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal, new DateTimeZone('UTC'));
        if (!$awal || $awal->format('Y-m-d') !== $tanggal || $nilai < 1 || $nilai > 3650) {
            throw new InvalidArgumentException('Tanggal atau nilai durasi tidak valid.');
        }
        if ($jenis === 'hari') return $awal->modify('+' . $nilai . ' days')->format('Y-m-d');
        if (!in_array($jenis, ['bulan', 'tahun'], true)) return null;
        $jumlahBulan = $jenis === 'tahun' ? $nilai * 12 : $nilai;
        $tahun = (int)$awal->format('Y');
        $bulan = (int)$awal->format('n') + $jumlahBulan;
        $tahun += intdiv($bulan - 1, 12);
        $bulan = (($bulan - 1) % 12) + 1;
        $awalBulan = new DateTimeImmutable(sprintf('%04d-%02d-01', $tahun, $bulan), new DateTimeZone('UTC'));
        $hari = min((int)$awal->format('j'), (int)$awalBulan->format('t'));
        return sprintf('%04d-%02d-%02d', $tahun, $bulan, $hari);
    }
}
