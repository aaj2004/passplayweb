-- Migration 007: Kuota Stok Cookie Netflix & Pencatatan Penjualan (1U1P Rp15.000 vs Anti Limit Rp20.000)
-- Jalankan setelah migration_006_netflix_ekstrak.sql pada database lama.

ALTER TABLE netflix_cookie_ekstrak
  ADD COLUMN tipe_stok ENUM('1u1p','anti_limit','campuran') NOT NULL DEFAULT '1u1p' AFTER catatan,
  ADD COLUMN kuota_maks INT NOT NULL DEFAULT 5 AFTER tipe_stok,
  ADD COLUMN terpakai INT NOT NULL DEFAULT 0 AFTER kuota_maks;

CREATE TABLE IF NOT EXISTS netflix_penjualan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor VARCHAR(40) NOT NULL UNIQUE,
 cookie_slot_id BIGINT UNSIGNED NULL,
 paket ENUM('1u1p','anti_limit') NOT NULL,
 harga_jual DECIMAL(15,2) NOT NULL,
 nama_pembeli VARCHAR(150) NOT NULL,
 kontak_pembeli VARCHAR(60) NULL,
 profil_pin VARCHAR(100) NULL,
 durasi_hari INT NOT NULL DEFAULT 30,
 mulai_pada DATE NOT NULL,
 berakhir_pada DATE NULL,
 metode_bayar VARCHAR(50) NOT NULL DEFAULT 'QRIS',
 status_bayar ENUM('lunas','belum_bayar','refund') NOT NULL DEFAULT 'lunas',
 catatan VARCHAR(255) NULL,
 dibuat_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 diubah_pada DATETIME NULL,
 CONSTRAINT fk_nf_jual_slot FOREIGN KEY(cookie_slot_id) REFERENCES netflix_cookie_ekstrak(id) ON DELETE SET NULL,
 CONSTRAINT fk_nf_jual_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_nf_jual_paket(paket, status_bayar),
 INDEX idx_nf_jual_waktu(dibuat_pada),
 INDEX idx_nf_jual_slot(cookie_slot_id)
) ENGINE=InnoDB;
