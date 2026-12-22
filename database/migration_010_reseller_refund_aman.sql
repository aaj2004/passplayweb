-- Pengajuan refund reseller yang tervalidasi server dan menahan saldo selama verifikasi.
ALTER TABLE reseller_mutasi_saldo
  MODIFY COLUMN jenis ENUM('topup','pembelian','refund','refund_pengajuan','koreksi_admin') NOT NULL;

CREATE TABLE IF NOT EXISTS reseller_refund_pengajuan (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nomor VARCHAR(40) NOT NULL UNIQUE,
  user_id BIGINT UNSIGNED NOT NULL,
  nominal DECIMAL(15,2) NOT NULL,
  bank VARCHAR(100) NOT NULL,
  rekening VARCHAR(100) NOT NULL,
  nama_pemilik VARCHAR(120) NOT NULL,
  alasan VARCHAR(300) NOT NULL,
  status ENUM('menunggu','selesai','ditolak') NOT NULL DEFAULT 'menunggu',
  diproses_oleh BIGINT UNSIGNED NULL,
  diproses_pada DATETIME NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rrp_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_rrp_admin FOREIGN KEY(diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
  INDEX idx_rrp_user_status(user_id, status),
  INDEX idx_rrp_status_waktu(status, dibuat_pada)
) ENGINE=InnoDB;
