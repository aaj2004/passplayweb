-- Paket Full Garansi memakai slot Anti Limit, tetapi dicatat terpisah dari paket standar.
ALTER TABLE reseller_netflix_order
  MODIFY COLUMN paket ENUM('1u1p','anti_limit','full_garansi') NOT NULL;
ALTER TABLE netflix_penjualan
  MODIFY COLUMN paket ENUM('1u1p','anti_limit','full_garansi') NOT NULL;
INSERT IGNORE INTO pengaturan(kunci, nilai) VALUES ('reseller_harga_full_garansi', '20000');
