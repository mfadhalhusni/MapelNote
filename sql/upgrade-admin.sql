-- =====================================================================
-- Skapsya Note — MIGRASI untuk instalasi yang sudah ada
-- Menambah fitur: halaman /admin (username + sandi admin) sebagai
-- pengganti halaman "Ganti PIN".
--
-- Jalankan SEKALI lewat phpMyAdmin (tab SQL). Aman diulang: memakai
-- CREATE TABLE IF NOT EXISTS.
--
-- Akun admin tidak dibuat di sini. Setelah migrasi:
--   1. Buka https://domain-anda.com/admin
--   2. Masukkan PIN aplikasi + tentukan username & sandi admin
--   3. Hapus berkas ganti_pin.php dan api/ganti_pin.php bila masih ada
-- =====================================================================

CREATE TABLE IF NOT EXISTS `percobaan_admin` (
  `id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip`    VARCHAR(45) NOT NULL,
  `waktu` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_percobaan_admin_ip_waktu` (`ip`, `waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
