-- Jalankan satu kali pada instalasi yang sudah memakai skema sebelumnya.
-- Backup database sebelum menjalankan migrasi.
ALTER TABLE produk
  ADD COLUMN harga_modal_default DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER status,
  ADD COLUMN harga_jual_default DECIMAL(15,2) NOT NULL DEFAULT 0 AFTER harga_modal_default,
  ADD COLUMN bukti_izin VARCHAR(500) NULL AFTER harga_jual_default;
ALTER TABLE transaksi ADD COLUMN alasan_status TEXT NULL AFTER catatan, ADD COLUMN kunci_permintaan VARCHAR(80) NULL UNIQUE AFTER nomor, ADD COLUMN hash_permintaan CHAR(64) NULL AFTER kunci_permintaan;
CREATE INDEX idx_trans_pelanggan ON transaksi(pelanggan_id);

ALTER TABLE email_log ADD COLUMN dibuat_oleh BIGINT UNSIGNED NULL, ADD INDEX idx_email_user_time(dibuat_oleh,dibuat_pada), ADD CONSTRAINT fk_email_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL;

ALTER TABLE langganan MODIFY durasi_jenis ENUM('hari','bulan','tahun','custom','tanpa_batas') NOT NULL DEFAULT 'hari';
