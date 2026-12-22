-- Migration 006: Slot Cookie Netflix & Ekstraksi Link Akses (PC, Mobile, TV)
-- Jalankan setelah migration_005_canva_internal.sql pada database lama.

CREATE TABLE IF NOT EXISTS netflix_cookie_ekstrak (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 label VARCHAR(150) NOT NULL,
 cookie_netflix TEXT NOT NULL,
 catatan VARCHAR(255) NULL,
 aktif TINYINT(1) NOT NULL DEFAULT 1,
 status ENUM('siap','valid','tidak_valid','gagal') NOT NULL DEFAULT 'siap',
 expires_at VARCHAR(64) NULL,
 link_pc TEXT NULL,
 link_mobile TEXT NULL,
 link_tv TEXT NULL,
 pesan_status VARCHAR(500) NULL,
 terakhir_diekstrak DATETIME NULL,
 dibuat_oleh BIGINT UNSIGNED NULL,
 diekstrak_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 diubah_pada DATETIME NULL,
 CONSTRAINT fk_netflix_cookie_pembuat FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 CONSTRAINT fk_netflix_cookie_ekstrak FOREIGN KEY(diekstrak_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_netflix_cookie_aktif_status(aktif, status)
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES ('netflix_ekstrak_bot', '@gemesrorccbot');
