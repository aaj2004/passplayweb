-- Migration 005: Produk Canva Internal (Invite via Email)
-- Jalankan setelah migration_004_cek_harga.sql pada database lama.
-- Tambahkan kolom internal_canva dan invite_url ke tabel produk.

ALTER TABLE produk
  ADD COLUMN internal_canva TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Produk Canva internal: kirim link invite ke email buyer',
  ADD COLUMN invite_url VARCHAR(500) NULL COMMENT 'URL undangan Canva (hanya https://www.canva.com/...)';

-- Index opsional untuk mempercepat filter produk internal Canva
ALTER TABLE produk ADD INDEX idx_produk_internal_canva (internal_canva);
