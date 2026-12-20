-- =====================================================================
-- Skapsya Note — MIGRASI untuk instalasi yang sudah ada
-- Menambah fitur:
--   1. Kelas X / XI / XII pada setiap materi
--   2. Banyak tautan per pertemuan (tabel `tautan`)
--
-- Jalankan SEKALI lewat phpMyAdmin (tab SQL) pada database yang sudah
-- berisi data. AMANKAN DULU dengan Export database sebelum menjalankan.
--
-- Bila aplikasi Anda sama sekali belum dipakai (belum ada data penting),
-- lebih mudah: hapus semua tabel lalu import ulang sql/schema.sql.
-- =====================================================================

START TRANSACTION;

-- 1. Tambah kolom kelas (semua materi lama otomatis masuk kelas X).
ALTER TABLE `materi`
  ADD COLUMN `kelas` ENUM('X','XI','XII') NOT NULL DEFAULT 'X' AFTER `mapel_id`;

-- 2. Buat tabel tautan.
CREATE TABLE IF NOT EXISTS `tautan` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `materi_id`   INT UNSIGNED NOT NULL,
  `url`         VARCHAR(500) NOT NULL,
  `urutan`      INT NOT NULL DEFAULT 0,
  `dibuat_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tautan_materi_urutan` (`materi_id`, `urutan`),
  CONSTRAINT `fk_tautan_materi` FOREIGN KEY (`materi_id`) REFERENCES `materi` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Pindahkan link lama (kolom materi.url) menjadi satu baris di tabel tautan.
INSERT INTO `tautan` (`materi_id`, `url`, `urutan`)
SELECT `id`, `url`, 1 FROM `materi`
 WHERE `url` IS NOT NULL AND `url` <> '';

-- 4. Hapus kolom url lama (data sudah dipindahkan pada langkah 3).
ALTER TABLE `materi` DROP COLUMN `url`;

-- 5. Index baru: daftar materi diambil per mapel + kelas + semester.
--    Index lama boleh dibiarkan (tidak mengganggu), atau dihapus manual
--    lewat phpMyAdmin bila ingin rapi.
ALTER TABLE `materi` ADD KEY `idx_materi_mapel_kelas_semester_urutan`
  (`mapel_id`, `kelas`, `semester`, `urutan`);

COMMIT;

-- =====================================================================
-- Sesudah migrasi
-- =====================================================================
-- * Semua materi lama berada di Kelas X. Pindahkan bila perlu, contoh:
--     UPDATE materi SET kelas = 'XI' WHERE id IN (5, 6);
-- * Nomor urut lama tetap dipakai apa adanya.
