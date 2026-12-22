CREATE TABLE IF NOT EXISTS pemulihan_kata_sandi (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pengguna_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 kedaluwarsa_pada DATETIME NOT NULL,
 digunakan_pada DATETIME NULL,
 alamat_ip VARCHAR(45) NOT NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_pemulihan_pengguna FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 INDEX idx_pemulihan_pengguna_waktu(pengguna_id,dibuat_pada),
 INDEX idx_pemulihan_kedaluwarsa(kedaluwarsa_pada)
) ENGINE=InnoDB;
