-- Jalankan setelah migration_003_resep_supplier.sql pada database lama.
ALTER TABLE pemenuhan MODIFY status ENUM('draft','cek_harga','harga_tersedia','diproses_bot','menunggu_pembayaran','menunggu_hasil','hasil_tersedia','selesai','perlu_perhatian','dibatalkan') NOT NULL DEFAULT 'draft';
