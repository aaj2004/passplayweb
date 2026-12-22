-- Layanan produk supplier yang aman ditampilkan pada portal reseller.
-- Jalankan sekali pada instalasi lama, setelah migration_014_reseller_problem_whatsapp.sql.

CREATE TABLE IF NOT EXISTS layanan_produk_supplier (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  konektor_id BIGINT UNSIGNED NOT NULL,
  nama VARCHAR(160) NOT NULL,
  slug VARCHAR(180) NOT NULL UNIQUE,
  deskripsi TEXT NULL,
  data_diperlukan TEXT NULL,
  syarat_ketentuan TEXT NULL,
  draft_percakapan_awal TEXT NULL,
  harga_reseller DECIMAL(15,2) NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 0,
  alur_ditetapkan TINYINT(1) NOT NULL DEFAULT 0,
  dibuat_oleh BIGINT UNSIGNED NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah_pada DATETIME NULL,
  CONSTRAINT fk_layanan_supplier_konektor FOREIGN KEY (konektor_id) REFERENCES konektor_supplier(id) ON DELETE CASCADE,
  CONSTRAINT fk_layanan_supplier_pembuat FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
  INDEX idx_layanan_supplier_publik (aktif, alur_ditetapkan)
) ENGINE=InnoDB;
