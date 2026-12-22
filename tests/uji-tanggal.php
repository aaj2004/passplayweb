<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/Inti/TanggalAman.php';
$cases = [
    ['2026-01-31','bulan',1,'2026-02-28'],
    ['2028-01-31','bulan',1,'2028-02-29'],
    ['2026-02-28','tahun',1,'2027-02-28'],
    ['2026-11-20','hari',7,'2026-11-27'],
    ['2026-12-31','bulan',2,'2027-02-28'],
];
foreach ($cases as [$date,$type,$amount,$expected]) {
    $actual = TanggalAman::tambah($date,$type,$amount);
    if ($actual !== $expected) { fwrite(STDERR,"GAGAL: {$date} + {$amount} {$type}; hasil {$actual}, harapan {$expected}\n"); exit(1); }
    echo "LULUS: {$date} + {$amount} {$type} = {$actual}\n";
}
try { TanggalAman::tambah('2026-02-31','bulan',1); fwrite(STDERR,"GAGAL: tanggal invalid diterima\n"); exit(1); }
catch (InvalidArgumentException) { echo "LULUS: tanggal invalid ditolak\n"; }
