-- Migrasi 002: Konektor Supplier Terpusat, Guardrail Label Varian, & Kunci Supplier Pemenuhan
-- Backup database sebelum menjalankan migrasi pada instalasi yang sudah berjalan.

CREATE TABLE IF NOT EXISTS konektor_supplier (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_supplier VARCHAR(150) NOT NULL,
  username_bot VARCHAR(190) NOT NULL UNIQUE,
  dialek VARCHAR(50) NOT NULL DEFAULT 'otomatis',
  perintah_awal VARCHAR(160) NOT NULL DEFAULT '/start',
  tombol_katalog VARCHAR(160) NULL,
  jumlah_bawaan VARCHAR(60) NOT NULL DEFAULT '1x',
  metode_bayar_bawaan VARCHAR(100) NOT NULL DEFAULT 'QRIS',
  langkah_setelah_bayar JSON NULL,
  tombol_cek_status VARCHAR(100) NOT NULL DEFAULT 'Cek Status',
  katalog_terakhir_json LONGTEXT NULL,
  terakhir_dipelajari DATETIME NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  diubah_pada DATETIME NULL
) ENGINE=InnoDB;

ALTER TABLE produk_supplier_bot
  ADD COLUMN konektor_id BIGINT UNSIGNED NULL AFTER produk_id,
  ADD COLUMN label_produk_wajib VARCHAR(255) NULL AFTER tombol_pilihan,
  ADD COLUMN kata_kunci_tolak VARCHAR(255) NULL AFTER label_produk_wajib,
  ADD COLUMN kode_sku_bot VARCHAR(100) NULL AFTER kata_kunci_tolak,
  ADD COLUMN batas_harga_maks DECIMAL(15,2) NULL AFTER kode_sku_bot,
  ADD COLUMN prioritas INT NOT NULL DEFAULT 100 AFTER batas_harga_maks,
  MODIFY COLUMN stok_status VARCHAR(30) NOT NULL DEFAULT 'belum_dicek',
  ADD COLUMN status_deteksi VARCHAR(40) NULL AFTER stok_status,
  ADD INDEX idx_supplier_bot_konektor(konektor_id),
  ADD CONSTRAINT fk_supplier_bot_konektor FOREIGN KEY (konektor_id) REFERENCES konektor_supplier(id) ON DELETE SET NULL;

ALTER TABLE pemenuhan
  ADD COLUMN supplier_bot_id BIGINT UNSIGNED NULL AFTER produk_id,
  ADD CONSTRAINT fk_pemenuhan_supplier FOREIGN KEY (supplier_bot_id) REFERENCES produk_supplier_bot(id) ON DELETE SET NULL;
