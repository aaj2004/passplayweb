CREATE TABLE IF NOT EXISTS reseller_klaim_garansi (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nomor VARCHAR(40) NOT NULL UNIQUE,
  order_awal_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  alasan VARCHAR(300) NOT NULL,
  status ENUM('menunggu','diberikan','ditolak') NOT NULL DEFAULT 'menunggu',
  order_pengganti_id BIGINT UNSIGNED NULL,
  diproses_oleh BIGINT UNSIGNED NULL,
  diproses_pada DATETIME NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rkg_awal FOREIGN KEY(order_awal_id) REFERENCES reseller_netflix_order(id) ON DELETE CASCADE,
  CONSTRAINT fk_rkg_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
  CONSTRAINT fk_rkg_pengganti FOREIGN KEY(order_pengganti_id) REFERENCES reseller_netflix_order(id) ON DELETE SET NULL,
  CONSTRAINT fk_rkg_admin FOREIGN KEY(diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
  UNIQUE KEY uq_rkg_order_awal(order_awal_id),
  INDEX idx_rkg_status(status, dibuat_pada)
) ENGINE=InnoDB;
INSERT IGNORE INTO pengaturan(kunci, nilai) VALUES ('reseller_garansi_whatsapp_karyawan', '');
