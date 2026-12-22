-- Jalankan sekali pada instalasi yang sudah ada. Buat backup database dahulu.
CREATE TABLE IF NOT EXISTS produk_supplier_bot (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, produk_id BIGINT UNSIGNED NOT NULL,
 nama_supplier VARCHAR(150) NOT NULL, username_bot VARCHAR(190) NOT NULL,
 perintah_cek VARCHAR(160) NOT NULL DEFAULT '/start', tombol_pilihan VARCHAR(160) NULL,
 harga_terakhir DECIMAL(15,2) NOT NULL DEFAULT 0, stok_status VARCHAR(30) NOT NULL DEFAULT 'belum_dicek',
 balasan_terakhir TEXT NULL, terakhir_dicek DATETIME NULL, aktif TINYINT(1) NOT NULL DEFAULT 1,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL,
 CONSTRAINT fk_supplier_bot_produk FOREIGN KEY(produk_id) REFERENCES produk(id) ON DELETE CASCADE,
 INDEX idx_supplier_bot_produk(produk_id,aktif)
) ENGINE=InnoDB;
CREATE TABLE pemenuhan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor VARCHAR(40) NOT NULL UNIQUE,
 produk_id BIGINT UNSIGNED NOT NULL,
 mode ENUM('telegram','manual') NOT NULL DEFAULT 'telegram',
 status ENUM('draft','diproses_bot','menunggu_pembayaran','menunggu_hasil','hasil_tersedia','selesai','perlu_perhatian','dibatalkan') NOT NULL DEFAULT 'draft',
 input_pemenuhan JSON NULL, harga_supplier DECIMAL(15,2) NULL,
 qris_base64 MEDIUMTEXT NULL, qris_nominal DECIMAL(15,2) NULL, qris_kedaluwarsa VARCHAR(120) NULL,
 hasil_pemenuhan JSON NULL, catatan_internal TEXT NULL, pesan_kesalahan VARCHAR(500) NULL,
 dibuat_oleh BIGINT UNSIGNED NULL, diproses_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL, selesai_pada DATETIME NULL,
 CONSTRAINT fk_pemenuhan_produk FOREIGN KEY(produk_id) REFERENCES produk(id),
 CONSTRAINT fk_pemenuhan_pembuat FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 CONSTRAINT fk_pemenuhan_pemroses FOREIGN KEY(diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_pemenuhan_status(status), INDEX idx_pemenuhan_waktu(dibuat_pada)
) ENGINE=InnoDB;
