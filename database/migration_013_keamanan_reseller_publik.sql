-- Migration 013: Penguatan constraint unik klaim Canva publik (mencegah race condition email duplikat).
ALTER TABLE canva_publik_klaim
  ADD UNIQUE KEY uq_cpk_produk_email(produk_id, email_penerima);
