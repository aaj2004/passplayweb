<?php
declare(strict_types=1);

/**
 * Parser dan generator QRIS dinamis standar EMVCo (CRC-16/CCITT-FALSE)
 * untuk mengubah QRIS Merchant Statis (mis. GoPay Merchant UMKM) menjadi QRIS ber-nominal.
 */
final class QrisDinamis {
    public static function crc16Ccitt(string $data): string {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($crc & 0x8000) !== 0) {
                    $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
                } else {
                    $crc = ($crc << 1) & 0xFFFF;
                }
            }
        }
        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }

    /**
     * Pecah payload EMVCo TLV top-level tanpa merusak panjang tag.
     *
     * @return array<int, array{tag: string, val: string}>
     */
    public static function parseTlv(string $qris): array {
        $clean = trim($qris);
        if ($clean === '' || !str_starts_with($clean, '0002')) {
            throw new DomainException('Format string bukan QRIS EMVCo yang valid (wajib diawali 000201...).');
        }
        $items = [];
        $pos = 0;
        $total = strlen($clean);
        while ($pos < $total) {
            if ($pos + 4 > $total) {
                throw new DomainException('Struktur tag QRIS terpotong atau tidak lengkap.');
            }
            $tag = substr($clean, $pos, 2);
            $lenStr = substr($clean, $pos + 2, 2);
            if (!ctype_digit($tag) || !ctype_digit($lenStr)) {
                throw new DomainException('Header TLV QRIS mengandung karakter tidak valid.');
            }
            $len = (int)$lenStr;
            $pos += 4;
            if ($pos + $len > $total) {
                throw new DomainException("Panjang tag QRIS {$tag} melebihi panjang string.");
            }
            $val = substr($clean, $pos, $len);
            $pos += $len;
            $items[] = ['tag' => $tag, 'val' => $val];
        }
        return $items;
    }

    public static function validasiQris(string $qris): array {
        $clean = preg_replace('/[\r\n]+/', '', trim($qris)) ?? '';
        $tlv = self::parseTlv($clean);
        $map = [];
        foreach ($tlv as $it) {
            $map[$it['tag']] = $it['val'];
        }
        if (($map['00'] ?? '') !== '01') {
            throw new DomainException('Payload Format Indicator QRIS tidak valid.');
        }
        if (($map['58'] ?? '') !== 'ID') {
            throw new DomainException('Kode negara pada QRIS harus ID (Indonesia).');
        }
        if (empty($map['63']) || strlen($map['63']) !== 4) {
            throw new DomainException('Checksum CRC16 (Tag 63) pada QRIS tidak ditemukan.');
        }
        $posCrc = strrpos($clean, '6304');
        if ($posCrc === false || $posCrc !== strlen($clean) - 8) {
            throw new DomainException('Posisi checksum CRC16 QRIS tidak sesuai standar.');
        }
        $expected = self::crc16Ccitt(substr($clean, 0, $posCrc + 4));
        if (strtoupper($map['63']) !== $expected) {
            throw new DomainException('Checksum QRIS tidak cocok (string QRIS kemungkinan rusak atau terpotong).');
        }
        return [
            'raw' => $clean,
            'merchant_nama' => trim((string)($map['59'] ?? 'Merchant QRIS')),
            'merchant_kota' => trim((string)($map['60'] ?? '')),
            'statis' => (($map['01'] ?? '11') === '11'),
            'acquirer_info' => trim((string)($map['26'] ?? $map['27'] ?? $map['51'] ?? '')),
        ];
    }

    public static function buatDinamis(string $staticQris, int $nominal): string {
        if ($nominal < 100 || $nominal > 100000) {
            throw new DomainException('Nominal QRIS harus antara Rp 100 hingga Rp 100.000.');
        }
        $info = self::validasiQris($staticQris);
        $tlv = self::parseTlv($info['raw']);
        $amountStr = (string)$nominal;

        $out = '';
        $amountInserted = false;
        foreach ($tlv as $it) {
            $tag = $it['tag'];
            $val = $it['val'];
            if ($tag === '63' || $tag === '54') {
                continue;
            }
            if ($tag === '01') {
                $val = '12'; // Dinamis
            }
            if (!$amountInserted && (int)$tag > 54) {
                $out .= '54' . str_pad((string)strlen($amountStr), 2, '0', STR_PAD_LEFT) . $amountStr;
                $amountInserted = true;
            }
            $out .= $tag . str_pad((string)strlen($val), 2, '0', STR_PAD_LEFT) . $val;
        }
        if (!$amountInserted) {
            $out .= '54' . str_pad((string)strlen($amountStr), 2, '0', STR_PAD_LEFT) . $amountStr;
        }
        $base = $out . '6304';
        return $base . self::crc16Ccitt($base);
    }
}
