-- Jalankan setelah migration_002_pemenuhan.sql pada database lama.
ALTER TABLE produk_supplier_bot ADD COLUMN alur_json JSON NULL AFTER tombol_pilihan;
