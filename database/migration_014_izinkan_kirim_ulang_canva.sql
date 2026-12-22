-- Izinkan email yang sama meminta pengiriman ulang undangan Canva publik.
-- Batas per IP, cooldown 60 detik, dan kuota harian tetap berlaku di aplikasi.
ALTER TABLE canva_publik_klaim
  DROP INDEX uq_cpk_produk_email;
2