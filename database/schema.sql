SET NAMES utf8mb4;
SET time_zone = '+00:00';
CREATE TABLE IF NOT EXISTS pengguna (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, kontak VARCHAR(80) NULL,
 kata_sandi VARCHAR(255) NOT NULL, peran ENUM('pemilik','admin','karyawan','reseller') NOT NULL DEFAULT 'karyawan', aktif TINYINT(1) NOT NULL DEFAULT 1, status_approval ENUM('disetujui','pending','ditolak') NOT NULL DEFAULT 'disetujui',
 login_gagal INT NOT NULL DEFAULT 0, terkunci_sampai DATETIME NULL, login_terakhir DATETIME NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS kategori_produk (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(100) NOT NULL UNIQUE, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS produk (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kategori_id BIGINT UNSIGNED NULL, nama VARCHAR(150) NOT NULL, kode VARCHAR(60) NOT NULL UNIQUE,
 deskripsi TEXT NULL, jenis ENUM('stok_unit','lisensi','undangan','layanan') NOT NULL DEFAULT 'layanan', status ENUM('aktif','arsip') NOT NULL DEFAULT 'aktif',
 harga_modal_default DECIMAL(15,2) NOT NULL DEFAULT 0, harga_jual_default DECIMAL(15,2) NOT NULL DEFAULT 0, bukti_izin VARCHAR(500) NULL,
 memerlukan_durasi TINYINT(1) NOT NULL DEFAULT 1, opsi_durasi JSON NULL, kolom_kustom JSON NULL, alur_status JSON NULL,
 izin_pengalihan ENUM('terverifikasi','belum_dipastikan','tidak_diizinkan') NOT NULL DEFAULT 'belum_dipastikan', sumber_perolehan VARCHAR(190) NULL,
 internal_canva TINYINT(1) NOT NULL DEFAULT 0, invite_url VARCHAR(500) NULL,
 dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL,
 CONSTRAINT fk_produk_kategori FOREIGN KEY (kategori_id) REFERENCES kategori_produk(id) ON DELETE SET NULL,
 CONSTRAINT fk_produk_pembuat FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_produk_status(status), INDEX idx_produk_nama(nama), INDEX idx_produk_internal_canva(internal_canva)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS pelanggan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(150) NOT NULL, email VARCHAR(190) NULL, nomor_hp VARCHAR(30) NULL,
 catatan TEXT NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL,
 INDEX idx_pelanggan_email(email), INDEX idx_pelanggan_hp(nomor_hp)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS pemasok (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nama VARCHAR(150) NOT NULL, email VARCHAR(190) NULL, catatan TEXT NULL,
 dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS inventaris (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, produk_id BIGINT UNSIGNED NOT NULL, kode_unit VARCHAR(100) NULL,
 sumber_perolehan VARCHAR(190) NULL, bukti_perolehan VARCHAR(500) NULL, biaya_modal DECIMAL(15,2) NOT NULL DEFAULT 0,
 status_izin ENUM('terverifikasi','belum_dipastikan','tidak_diizinkan') NOT NULL DEFAULT 'belum_dipastikan',
 status ENUM('tersedia','ditahan','terjual','kedaluwarsa','dibatalkan') NOT NULL DEFAULT 'tersedia',
 data_kustom JSON NULL, masuk_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, dibuat_oleh BIGINT UNSIGNED NULL,
 CONSTRAINT fk_inv_produk FOREIGN KEY(produk_id) REFERENCES produk(id), CONSTRAINT fk_inv_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_inv_status(produk_id,status), UNIQUE KEY uq_inv_kode(kode_unit)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS mutasi_stok (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, produk_id BIGINT UNSIGNED NOT NULL, inventaris_id BIGINT UNSIGNED NULL,
 jenis ENUM('masuk','keluar','penyesuaian','penahanan','pelepasan') NOT NULL, jumlah INT NOT NULL, alasan VARCHAR(255) NOT NULL,
 referensi VARCHAR(100) NULL, pengguna_id BIGINT UNSIGNED NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_mutasi_produk FOREIGN KEY(produk_id) REFERENCES produk(id), CONSTRAINT fk_mutasi_inv FOREIGN KEY(inventaris_id) REFERENCES inventaris(id) ON DELETE SET NULL,
 CONSTRAINT fk_mutasi_user FOREIGN KEY(pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS transaksi (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nomor VARCHAR(40) NOT NULL UNIQUE, kunci_permintaan VARCHAR(80) NULL UNIQUE, hash_permintaan CHAR(64) NULL, pelanggan_id BIGINT UNSIGNED NULL,
 status ENUM('menunggu','diproses','selesai','dibatalkan','refund') NOT NULL DEFAULT 'menunggu', status_bayar ENUM('belum_bayar','dibayar','dikembalikan') NOT NULL DEFAULT 'belum_bayar',
 subtotal DECIMAL(15,2) NOT NULL DEFAULT 0, diskon DECIMAL(15,2) NOT NULL DEFAULT 0, total DECIMAL(15,2) NOT NULL DEFAULT 0,
 metode_bayar VARCHAR(50) NULL, catatan TEXT NULL, alasan_status TEXT NULL, dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL,
 CONSTRAINT fk_trans_pelanggan FOREIGN KEY(pelanggan_id) REFERENCES pelanggan(id) ON DELETE SET NULL,
 CONSTRAINT fk_trans_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_trans_tanggal(dibuat_pada), INDEX idx_trans_status(status), INDEX idx_trans_pelanggan(pelanggan_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS detail_transaksi (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, transaksi_id BIGINT UNSIGNED NOT NULL, produk_id BIGINT UNSIGNED NOT NULL,
 inventaris_id BIGINT UNSIGNED NULL, nama_produk VARCHAR(150) NOT NULL, jumlah INT NOT NULL, harga_modal DECIMAL(15,2) NOT NULL DEFAULT 0,
 harga_jual DECIMAL(15,2) NOT NULL, total DECIMAL(15,2) NOT NULL, data_kustom JSON NULL,
 CONSTRAINT fk_detail_trans FOREIGN KEY(transaksi_id) REFERENCES transaksi(id), CONSTRAINT fk_detail_produk FOREIGN KEY(produk_id) REFERENCES produk(id),
 CONSTRAINT fk_detail_inv FOREIGN KEY(inventaris_id) REFERENCES inventaris(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS langganan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, detail_transaksi_id BIGINT UNSIGNED NOT NULL, pelanggan_id BIGINT UNSIGNED NULL,
 mulai_pada DATE NOT NULL, durasi_jenis ENUM('hari','bulan','tahun','custom','tanpa_batas') NOT NULL DEFAULT 'hari', durasi_nilai INT NULL,
 berakhir_pada DATE NULL, status ENUM('aktif','akan_berakhir','berakhir','dibatalkan') NOT NULL DEFAULT 'aktif', data_kustom JSON NULL,
 dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_langganan_detail FOREIGN KEY(detail_transaksi_id) REFERENCES detail_transaksi(id),
 CONSTRAINT fk_langganan_pelanggan FOREIGN KEY(pelanggan_id) REFERENCES pelanggan(id) ON DELETE SET NULL, INDEX idx_langganan_akhir(berakhir_pada,status)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS pengeluaran (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kategori VARCHAR(100) NOT NULL, keterangan VARCHAR(255) NOT NULL,
 jumlah DECIMAL(15,2) NOT NULL, tanggal DATE NOT NULL, bukti VARCHAR(500) NULL, dibuat_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_pengeluaran_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS notifikasi (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, pengguna_id BIGINT UNSIGNED NULL, jenis VARCHAR(40) NOT NULL,
 judul VARCHAR(180) NOT NULL, pesan TEXT NOT NULL, tautan VARCHAR(500) NULL, dibaca_pada DATETIME NULL,
 dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_notif_user FOREIGN KEY(pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 INDEX idx_notif_baca(pengguna_id,dibaca_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS log_aktivitas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, pengguna_id BIGINT UNSIGNED NULL, aksi VARCHAR(80) NOT NULL,
 entitas VARCHAR(80) NOT NULL, entitas_id BIGINT UNSIGNED NULL, detail_json JSON NULL, alamat_ip VARCHAR(45) NULL,
 dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, CONSTRAINT fk_log_user FOREIGN KEY(pengguna_id) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_log_waktu(dibuat_pada), INDEX idx_log_entitas(entitas,entitas_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS email_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, penerima VARCHAR(190) NOT NULL, subjek VARCHAR(255) NOT NULL,
 status ENUM('antrean','terkirim','gagal') NOT NULL DEFAULT 'antrean', pesan_gagal TEXT NULL, dikirim_pada DATETIME NULL,
 dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_email_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL, INDEX idx_email_user_time(dibuat_oleh,dibuat_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS pengaturan (
 kunci VARCHAR(100) PRIMARY KEY, nilai TEXT NULL, diubah_pada DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS percobaan_masuk (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, identitas VARCHAR(190) NOT NULL, alamat_ip VARCHAR(45) NOT NULL,
 berhasil TINYINT(1) NOT NULL DEFAULT 0, dibuat_pada DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_login_rate(identitas,alamat_ip,dibuat_pada)
) ENGINE=InnoDB;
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
CREATE TABLE IF NOT EXISTS konektor_supplier (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nama_supplier VARCHAR(150) NOT NULL, username_bot VARCHAR(190) NOT NULL UNIQUE,
 dialek VARCHAR(50) NOT NULL DEFAULT 'otomatis', perintah_awal VARCHAR(160) NOT NULL DEFAULT '/start', tombol_katalog VARCHAR(160) NULL,
 jumlah_bawaan VARCHAR(60) NOT NULL DEFAULT '1x', metode_bayar_bawaan VARCHAR(100) NOT NULL DEFAULT 'QRIS', langkah_setelah_bayar JSON NULL,
 tombol_cek_status VARCHAR(100) NOT NULL DEFAULT 'Cek Status', katalog_terakhir_json LONGTEXT NULL, terakhir_dipelajari DATETIME NULL,
 aktif TINYINT(1) NOT NULL DEFAULT 1, dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS layanan_produk_supplier (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, konektor_id BIGINT UNSIGNED NOT NULL,
 nama VARCHAR(160) NOT NULL, slug VARCHAR(180) NOT NULL UNIQUE, deskripsi TEXT NULL,
 data_diperlukan TEXT NULL, syarat_ketentuan TEXT NULL, draft_percakapan_awal TEXT NULL,
 harga_reseller DECIMAL(15,2) NULL, aktif TINYINT(1) NOT NULL DEFAULT 0,
 alur_ditetapkan TINYINT(1) NOT NULL DEFAULT 0, dibuat_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL,
 CONSTRAINT fk_layanan_supplier_konektor FOREIGN KEY(konektor_id) REFERENCES konektor_supplier(id) ON DELETE CASCADE,
 CONSTRAINT fk_layanan_supplier_pembuat FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_layanan_supplier_publik(aktif, alur_ditetapkan)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS produk_supplier_bot (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, produk_id BIGINT UNSIGNED NOT NULL, konektor_id BIGINT UNSIGNED NULL,
 nama_supplier VARCHAR(150) NOT NULL, username_bot VARCHAR(190) NOT NULL,
 perintah_cek VARCHAR(160) NOT NULL DEFAULT '/start', tombol_pilihan VARCHAR(160) NULL,
 label_produk_wajib VARCHAR(255) NULL, kata_kunci_tolak VARCHAR(255) NULL, kode_sku_bot VARCHAR(100) NULL,
 batas_harga_maks DECIMAL(15,2) NULL, prioritas INT NOT NULL DEFAULT 100,
 alur_json JSON NULL,
 harga_terakhir DECIMAL(15,2) NOT NULL DEFAULT 0, stok_status VARCHAR(30) NOT NULL DEFAULT 'belum_dicek', status_deteksi VARCHAR(40) NULL,
 balasan_terakhir TEXT NULL, terakhir_dicek DATETIME NULL, aktif TINYINT(1) NOT NULL DEFAULT 1,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, diubah_pada DATETIME NULL,
 CONSTRAINT fk_supplier_bot_produk FOREIGN KEY(produk_id) REFERENCES produk(id) ON DELETE CASCADE,
 CONSTRAINT fk_supplier_bot_konektor FOREIGN KEY(konektor_id) REFERENCES konektor_supplier(id) ON DELETE SET NULL,
 INDEX idx_supplier_bot_produk(produk_id,aktif), INDEX idx_supplier_bot_konektor(konektor_id)
) ENGINE=InnoDB;

-- Antrean pemenuhan dipisahkan dari transaksi/penjualan. Operator tidak perlu
-- mengetahui bot atau identitas supplier untuk menuntaskan sebuah pesanan.
CREATE TABLE IF NOT EXISTS pemenuhan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor VARCHAR(40) NOT NULL UNIQUE,
 produk_id BIGINT UNSIGNED NOT NULL,
 supplier_bot_id BIGINT UNSIGNED NULL,
 mode ENUM('telegram','manual') NOT NULL DEFAULT 'telegram',
 status ENUM('draft','cek_harga','harga_tersedia','diproses_bot','menunggu_pembayaran','menunggu_hasil','hasil_tersedia','selesai','perlu_perhatian','dibatalkan') NOT NULL DEFAULT 'draft',
 input_pemenuhan JSON NULL,
 harga_supplier DECIMAL(15,2) NULL,
 qris_base64 MEDIUMTEXT NULL,
 qris_nominal DECIMAL(15,2) NULL,
 qris_kedaluwarsa VARCHAR(120) NULL,
 hasil_pemenuhan JSON NULL,
 catatan_internal TEXT NULL,
 pesan_kesalahan VARCHAR(500) NULL,
 dibuat_oleh BIGINT UNSIGNED NULL,
 diproses_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 diubah_pada DATETIME NULL,
 selesai_pada DATETIME NULL,
 CONSTRAINT fk_pemenuhan_produk FOREIGN KEY(produk_id) REFERENCES produk(id),
 CONSTRAINT fk_pemenuhan_supplier FOREIGN KEY(supplier_bot_id) REFERENCES produk_supplier_bot(id) ON DELETE SET NULL,
 CONSTRAINT fk_pemenuhan_pembuat FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 CONSTRAINT fk_pemenuhan_pemroses FOREIGN KEY(diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_pemenuhan_status(status), INDEX idx_pemenuhan_waktu(dibuat_pada)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS detail_inventaris (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, detail_transaksi_id BIGINT UNSIGNED NOT NULL, inventaris_id BIGINT UNSIGNED NOT NULL,
 CONSTRAINT fk_di_detail FOREIGN KEY(detail_transaksi_id) REFERENCES detail_transaksi(id),
 CONSTRAINT fk_di_inv FOREIGN KEY(inventaris_id) REFERENCES inventaris(id),
 INDEX idx_di_inv(inventaris_id), UNIQUE KEY uq_di(detail_transaksi_id, inventaris_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS netflix_cookie_ekstrak (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 label VARCHAR(150) NOT NULL,
 cookie_netflix TEXT NOT NULL,
 catatan VARCHAR(255) NULL,
 tipe_stok ENUM('1u1p','anti_limit','campuran') NOT NULL DEFAULT '1u1p',
 kuota_maks INT NOT NULL DEFAULT 5,
 terpakai INT NOT NULL DEFAULT 0,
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
CREATE TABLE IF NOT EXISTS netflix_penjualan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 nomor VARCHAR(40) NOT NULL UNIQUE,
 cookie_slot_id BIGINT UNSIGNED NULL,
 paket ENUM('1u1p','anti_limit','full_garansi') NOT NULL,
 harga_jual DECIMAL(15,2) NOT NULL,
 nama_pembeli VARCHAR(150) NOT NULL,
 kontak_pembeli VARCHAR(60) NULL,
 profil_pin VARCHAR(100) NULL,
 durasi_hari INT NOT NULL DEFAULT 30,
 mulai_pada DATE NOT NULL,
 berakhir_pada DATE NULL,
 metode_bayar VARCHAR(50) NOT NULL DEFAULT 'QRIS',
 status_bayar ENUM('lunas','belum_bayar','refund') NOT NULL DEFAULT 'lunas',
 catatan VARCHAR(255) NULL,
 dibuat_oleh BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 diubah_pada DATETIME NULL,
 CONSTRAINT fk_nf_jual_slot FOREIGN KEY(cookie_slot_id) REFERENCES netflix_cookie_ekstrak(id) ON DELETE SET NULL,
 CONSTRAINT fk_nf_jual_user FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_nf_jual_paket(paket, status_bayar),
 INDEX idx_nf_jual_waktu(dibuat_pada),
 INDEX idx_nf_jual_slot(cookie_slot_id)
) ENGINE=InnoDB;
INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES ('netflix_ekstrak_bot', '@gemesrorccbot');
CREATE TABLE IF NOT EXISTS reseller_dompet (
 user_id BIGINT UNSIGNED PRIMARY KEY, saldo DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 total_topup DECIMAL(15,2) NOT NULL DEFAULT 0.00, total_belanja DECIMAL(15,2) NOT NULL DEFAULT 0.00,
 diperbarui_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_reseller_dompet_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reseller_mutasi_saldo (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL,
 jenis ENUM('topup','pembelian','refund','refund_pengajuan','koreksi_admin') NOT NULL, nominal DECIMAL(15,2) NOT NULL,
 saldo_sebelum DECIMAL(15,2) NOT NULL, saldo_sesudah DECIMAL(15,2) NOT NULL, referensi VARCHAR(80) NULL,
 keterangan VARCHAR(255) NOT NULL, dibuat_oleh BIGINT UNSIGNED NULL, dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_rms_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 CONSTRAINT fk_rms_actor FOREIGN KEY(dibuat_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_rms_user_waktu(user_id, dibuat_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reseller_topup (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nomor VARCHAR(40) NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL,
 nominal_dasar DECIMAL(15,2) NOT NULL, kode_unik INT NOT NULL, total_bayar DECIMAL(15,2) NOT NULL,
 qris_payload TEXT NOT NULL, status ENUM('menunggu','lunas','kedaluwarsa','dibatalkan','ditolak') NOT NULL DEFAULT 'menunggu',
 metode VARCHAR(40) NOT NULL DEFAULT 'qris_gopay', referensi_webhook VARCHAR(255) NULL, kedaluwarsa_pada DATETIME NOT NULL,
 dikonfirmasi_oleh BIGINT UNSIGNED NULL, dibayar_pada DATETIME NULL, dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_rtop_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 CONSTRAINT fk_rtop_admin FOREIGN KEY(dikonfirmasi_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_rtop_match(status, total_bayar, kedaluwarsa_pada), INDEX idx_rtop_user(user_id, id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reseller_netflix_order (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nomor VARCHAR(40) NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL,
 cookie_slot_id BIGINT UNSIGNED NULL, paket ENUM('1u1p','anti_limit','full_garansi') NOT NULL, perangkat ENUM('pc','mobile','tv') NOT NULL,
 harga_bayar DECIMAL(15,2) NOT NULL, nama_pembeli VARCHAR(150) NULL, link_akses TEXT NOT NULL,
 expires_at VARCHAR(64) NULL, refresh_terpakai INT NOT NULL DEFAULT 0, status ENUM('aktif','refund') NOT NULL DEFAULT 'aktif',
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_rnf_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 CONSTRAINT fk_rnf_slot FOREIGN KEY(cookie_slot_id) REFERENCES netflix_cookie_ekstrak(id) ON DELETE SET NULL,
 INDEX idx_rnf_user_waktu(user_id, dibuat_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reseller_refund_pengajuan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nomor VARCHAR(40) NOT NULL UNIQUE, user_id BIGINT UNSIGNED NOT NULL,
 nominal DECIMAL(15,2) NOT NULL, bank VARCHAR(100) NOT NULL, rekening VARCHAR(100) NOT NULL,
 nama_pemilik VARCHAR(120) NOT NULL, alasan VARCHAR(300) NOT NULL,
 status ENUM('menunggu','selesai','ditolak') NOT NULL DEFAULT 'menunggu',
 diproses_oleh BIGINT UNSIGNED NULL, diproses_pada DATETIME NULL, dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_rrp_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 CONSTRAINT fk_rrp_admin FOREIGN KEY(diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 INDEX idx_rrp_user_status(user_id, status), INDEX idx_rrp_status_waktu(status, dibuat_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reseller_klaim_garansi (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nomor VARCHAR(40) NOT NULL UNIQUE, order_awal_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL, alasan VARCHAR(300) NOT NULL,
 status ENUM('menunggu','diberikan','ditolak') NOT NULL DEFAULT 'menunggu',
 order_pengganti_id BIGINT UNSIGNED NULL, diproses_oleh BIGINT UNSIGNED NULL, diproses_pada DATETIME NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_rkg_awal FOREIGN KEY(order_awal_id) REFERENCES reseller_netflix_order(id) ON DELETE CASCADE,
 CONSTRAINT fk_rkg_user FOREIGN KEY(user_id) REFERENCES pengguna(id) ON DELETE CASCADE,
 CONSTRAINT fk_rkg_pengganti FOREIGN KEY(order_pengganti_id) REFERENCES reseller_netflix_order(id) ON DELETE SET NULL,
 CONSTRAINT fk_rkg_admin FOREIGN KEY(diproses_oleh) REFERENCES pengguna(id) ON DELETE SET NULL,
 UNIQUE KEY uq_rkg_order_awal(order_awal_id), INDEX idx_rkg_status(status, dibuat_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS canva_publik_klaim (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, produk_id BIGINT UNSIGNED NOT NULL, nama_penerima VARCHAR(120) NOT NULL,
 email_penerima VARCHAR(190) NOT NULL, alamat_ip VARCHAR(45) NOT NULL, email_log_id BIGINT UNSIGNED NULL,
 dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_cpk_produk FOREIGN KEY(produk_id) REFERENCES produk(id) ON DELETE CASCADE,
 CONSTRAINT fk_cpk_email FOREIGN KEY(email_log_id) REFERENCES email_log(id) ON DELETE SET NULL,
 INDEX idx_cpk_email(produk_id, email_penerima, dibuat_pada), INDEX idx_cpk_ip(alamat_ip, dibuat_pada), INDEX idx_cpk_waktu(dibuat_pada)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS canva_kopi_dukungan (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kode VARCHAR(40) NOT NULL UNIQUE, nama_pengirim VARCHAR(80) NOT NULL DEFAULT 'Sobat Canva',
 pesan VARCHAR(220) NULL, nominal INT NOT NULL, status ENUM('qr_dibuat','terkirim_konfirmasi') NOT NULL DEFAULT 'qr_dibuat',
 alamat_ip VARCHAR(45) NOT NULL, dikonfirmasi_pada DATETIME NULL, dibuat_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_ckd_ip_waktu(alamat_ip, dibuat_pada), INDEX idx_ckd_waktu(dibuat_pada)
) ENGINE=InnoDB;
INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES
('reseller_harga_1u1p', '15000'),('reseller_harga_anti_limit', '20000'),('reseller_harga_full_garansi', '20000'),('reseller_daftar_mandiri_aktif', '1'),
('reseller_refund_whatsapp', ''),('reseller_problem_whatsapp', ''),('reseller_garansi_whatsapp_karyawan', ''),
('qris_gopay_merchant_raw', ''),('topup_maks_nominal', '100000'),('canva_publik_aktif', '1'),
('canva_publik_limit_harian', '30'),('canva_publik_limit_ip_harian', '2'),
('canva_publik_turnstile_site_key', ''),('canva_publik_turnstile_secret', ''),
('canva_iklan_reseller_aktif', '1'),('canva_kopi_aktif', '1'),
('canva_kopi_link_eksternal', ''),('canva_kopi_pesan', 'Suka dengan program Canva Gratis ini? Traktir Admin secangkir kopi untuk membantu biaya server & layanan.'),('canva_grup_link_eksternal', '');
INSERT IGNORE INTO kategori_produk(nama) VALUES ('Hiburan'),('Desain dan Kreativitas'),('Produktivitas'),('Komunikasi'),('Lainnya');
INSERT IGNORE INTO produk(nama,kode,deskripsi,jenis,memerlukan_durasi,opsi_durasi,kolom_kustom,alur_status,izin_pengalihan,sumber_perolehan)
VALUES
('Netflix','NETFLIX','Template awal. Verifikasi ketentuan pengalihan sebelum dijual.','stok_unit',1,'["7 hari","30 hari","custom"]','[]','["menunggu","diproses","selesai"]','belum_dipastikan',''),
('Canva','CANVA','Template undangan. Gunakan akses undangan resmi.','undangan',1,'["30 hari","custom"]','[]','["menunggu","undangan_dikirim","diterima"]','belum_dipastikan',''),
('CapCut','CAPCUT','Template lisensi. Verifikasi ketentuan penyedia.','lisensi',1,'["7 hari","30 hari","6 bulan","1 tahun"]','[]','["menunggu","diproses","selesai"]','belum_dipastikan',''),
('Zoom','ZOOM','Template lisensi. Verifikasi ketentuan penyedia.','lisensi',1,'["30 hari","6 bulan","1 tahun"]','[]','["menunggu","diproses","selesai"]','belum_dipastikan','');
