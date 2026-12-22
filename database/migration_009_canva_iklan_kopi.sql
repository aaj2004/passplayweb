-- Migrasi 009: Dukungan Iklan Reseller Netflix & Fitur Belikan Kopi Admin di Halaman Canva Gratis

CREATE TABLE IF NOT EXISTS canva_kopi_dukungan (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(40) NOT NULL UNIQUE,
  nama_pengirim VARCHAR(80) NOT NULL DEFAULT 'Sobat Canva',
  pesan VARCHAR(220) NULL,
  nominal INT NOT NULL,
  status ENUM('qr_dibuat','terkirim_konfirmasi') NOT NULL DEFAULT 'qr_dibuat',
  alamat_ip VARCHAR(45) NOT NULL,
  dikonfirmasi_pada DATETIME NULL,
  dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ckd_ip_waktu(alamat_ip, dibuat_pada),
  INDEX idx_ckd_waktu(dibuat_pada)
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES
  ('canva_iklan_reseller_aktif', '1'),
  ('canva_kopi_aktif', '1'),
  ('canva_kopi_link_eksternal', ''),
  ('canva_kopi_pesan', 'Suka dengan program Canva Gratis ini? Traktir Admin secangkir kopi untuk membantu biaya server & layanan.');
