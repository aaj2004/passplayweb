-- Migration 008: Portal Reseller Netflix (Saldo + QRIS GoPay Dinamis) & Halaman Publik Canva Gratis
-- Jalankan setelah migration_007_netflix_stok_penjualan.sql

ALTER TABLE pengguna
  MODIFY COLUMN peran ENUM('pemilik','admin','karyawan','reseller') NOT NULL DEFAULT 'karyawan',
  ADD COLUMN kontak VARCHAR(80) NULL AFTER email,
  ADD COLUMN status_approval ENUM('disetujui','pending','ditolak') NOT NULL DEFAULT 'disetujui' AFTER aktif;

CREATE TABLE IF NOT EXISTS reseller_dompet (
  user_id BIGINT UNSIGNED PRIMARY KEY,
  saldo DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  total_topup DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  total_belanja DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_reseller_dompet_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reseller_mutasi_saldo (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  jenis ENUM('topup','pembelian','refund','koreksi_admin') NOT NULL,
  nominal DECIMAL(15,2) NOT NULL,
  saldo_sebelum DECIMAL(15,2) NOT NULL,
  saldo_sesudah DECIMAL(15,2) NOT NULL,
  referensi VARCHAR(80) NULL,
  keterangan VARCHAR(255) NOT NULL,
  dibuat_oleh BIGINT UNSIGNED NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rms_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_rms_actor FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
  INDEX idx_rms_user_waktu(user_id, dibuat_pada)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reseller_topup (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nomor VARCHAR(40) NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  nominal_dasar DECIMAL(15,2) NOT NULL,
  kode_unik INT NOT NULL,
  total_bayar DECIMAL(15,2) NOT NULL,
  qris_payload TEXT NOT NULL,
  status ENUM('menunggu','lunas','kedaluwarsa','dibatalkan','ditolak') NOT NULL DEFAULT 'menunggu',
  metode VARCHAR(40) NOT NULL DEFAULT 'qris_gopay',
  referensi_webhook VARCHAR(255) NULL,
  kedaluwarsa_pada DATETIME NOT NULL,
  dikonfirmasi_oleh BIGINT UNSIGNED NULL,
  dibayar_pada DATETIME NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rtop_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_rtop_admin FOREIGN KEY(dikonfirmasi_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
  INDEX idx_rtop_match(status, total_bayar, kedaluwarsa_pada),
  INDEX idx_rtop_user(user_id, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reseller_netflix_order (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nomor VARCHAR(40) NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  cookie_slot_id BIGINT UNSIGNED NULL,
  paket ENUM('1u1p','anti_limit') NOT NULL,
  perangkat ENUM('pc','mobile','tv') NOT NULL,
  harga_bayar DECIMAL(15,2) NOT NULL,
  nama_pembeli VARCHAR(150) NULL,
  link_akses TEXT NOT NULL,
  expires_at VARCHAR(64) NULL,
  refresh_terpakai INT NOT NULL DEFAULT 0,
  status ENUM('aktif','refund') NOT NULL DEFAULT 'aktif',
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rnf_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_rnf_slot FOREIGN KEY(cookie_slot_id) REFERENCES netflix_cookie_ekstrak(id) ON DELETE SET NULL,
  INDEX idx_rnf_user_waktu(user_id, dibuat_pada)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS canva_publik_klaim (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  produk_id BIGINT UNSIGNED NOT NULL,
  nama_penerima VARCHAR(120) NOT NULL,
  email_penerima VARCHAR(190) NOT NULL,
  alamat_ip VARCHAR(45) NOT NULL,
  email_log_id BIGINT UNSIGNED NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cpk_produk FOREIGN KEY(produk_id) REFERENCES produk(id) ON DELETE CASCADE,
  CONSTRAINT fk_cpk_email FOREIGN KEY(email_log_id) REFERENCES email_log(id) ON DELETE SET NULL,
  INDEX idx_cpk_email(produk_id, email_penerima, dibuat_pada),
  INDEX idx_cpk_ip(alamat_ip, dibuat_pada),
  INDEX idx_cpk_waktu(dibuat_pada)
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES
  ('reseller_harga_1u1p', '15000'),
  ('reseller_harga_anti_limit', '20000'),
  ('reseller_daftar_mandiri_aktif', '1'),
  ('qris_gopay_merchant_raw', ''),
  ('topup_maks_nominal', '100000'),
  ('canva_publik_aktif', '1'),
  ('canva_publik_limit_harian', '30'),
  ('canva_publik_limit_ip_harian', '2'),
  ('canva_publik_turnstile_site_key', ''),
  ('canva_publik_turnstile_secret', '');
