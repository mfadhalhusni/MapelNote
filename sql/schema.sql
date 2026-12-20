-- =====================================================================
-- Skapsya Note
-- Skema database MySQL / MariaDB (utf8mb4)
--
-- Struktur: Mapel → Kelas (X/XI/XII) → Semester (ganjil/genap) → Materi
--           dan setiap materi boleh punya banyak tautan (tabel `tautan`).
--
-- Cara pakai (phpMyAdmin):
--   1. Pilih database yang sudah dibuat di cPanel.
--   2. Tab "Import" -> pilih berkas sql/schema.sql -> Go.
--   3. Hapus/ubah data contoh bila tidak diperlukan.
--
-- Akun admin (/admin) TIDAK diisi lewat SQL: buka halaman /admin sekali,
-- masukkan PIN aplikasi, lalu tentukan username + sandi admin di sana.
--
-- Sudah pernah memasang versi lama (satu link per materi, tanpa kelas)?
-- Jangan pakai berkas ini. Pakai sql/upgrade-kelas-tautan.sql.
-- =====================================================================

SET NAMES utf8mb4;

-- Urutan DROP dibalik dari urutan pembuatan agar foreign key aman.
DROP TABLE IF EXISTS `tautan`;
DROP TABLE IF EXISTS `materi`;
DROP TABLE IF EXISTS `mapel`;
DROP TABLE IF EXISTS `pengaturan`;
DROP TABLE IF EXISTS `percobaan_pin`;
DROP TABLE IF EXISTS `percobaan_admin`;

-- ---------------------------------------------------------------------
-- Mata pelajaran
-- ---------------------------------------------------------------------
CREATE TABLE `mapel` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama`        VARCHAR(60)  NOT NULL,
  `warna`       VARCHAR(7)   NOT NULL DEFAULT '#E0E7FF' COMMENT 'Kode hex latar palet pastel',
  `ikon`        VARCHAR(20)  NOT NULL DEFAULT 'buku'    COMMENT 'palet|storyboard|pentool|play|kamera|buku',
  `urutan`      INT NOT NULL DEFAULT 0,
  `dibuat_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mapel_urutan` (`urutan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Materi / pertemuan di dalam satu mapel, kelas, dan semester
-- ---------------------------------------------------------------------
CREATE TABLE `materi` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `mapel_id`    INT UNSIGNED NOT NULL,
  `kelas`       ENUM('X','XI','XII') NOT NULL DEFAULT 'X',
  `semester`    ENUM('ganjil','genap') NOT NULL DEFAULT 'ganjil',
  `judul`       VARCHAR(120) NOT NULL,
  `deskripsi`   TEXT NULL,
  `urutan`      INT NOT NULL DEFAULT 0,
  `dibuat_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `diubah_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_materi_mapel_kelas_semester_urutan` (`mapel_id`, `kelas`, `semester`, `urutan`),
  CONSTRAINT `fk_materi_mapel` FOREIGN KEY (`mapel_id`) REFERENCES `mapel` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tautan milik satu materi (boleh 1, 2, 5, ... per pertemuan)
-- ---------------------------------------------------------------------
CREATE TABLE `tautan` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `materi_id`   INT UNSIGNED NOT NULL,
  `url`         VARCHAR(500) NOT NULL,
  `urutan`      INT NOT NULL DEFAULT 0,
  `dibuat_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tautan_materi_urutan` (`materi_id`, `urutan`),
  CONSTRAINT `fk_tautan_materi` FOREIGN KEY (`materi_id`) REFERENCES `materi` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Pengaturan aplikasi (menyimpan pin_hash dan pin_panjang)
-- ---------------------------------------------------------------------
CREATE TABLE `pengaturan` (
  `kunci` VARCHAR(50) NOT NULL,
  `nilai` TEXT NOT NULL,
  PRIMARY KEY (`kunci`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Percobaan PIN gagal (anti tebak PIN: maks 5 kali / 15 menit / IP)
-- ---------------------------------------------------------------------
CREATE TABLE `percobaan_pin` (
  `id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip`    VARCHAR(45) NOT NULL,
  `waktu` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_percobaan_ip_waktu` (`ip`, `waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Percobaan login admin gagal (maks 5 kali / 15 menit / IP)
-- ---------------------------------------------------------------------
CREATE TABLE `percobaan_admin` (
  `id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip`    VARCHAR(45) NOT NULL,
  `waktu` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_percobaan_admin_ip_waktu` (`ip`, `waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA CONTOH
-- =====================================================================

INSERT INTO `mapel` (`id`, `nama`, `warna`, `ikon`, `urutan`) VALUES
  (1, 'Seni Budaya',   '#E0E7FF', 'palet',      1),
  (2, 'Storyboard',    '#D1FAE5', 'storyboard', 2),
  (3, 'Desain Grafis', '#FEF3C7', 'pentool',    3),
  (4, 'Animasi 2D',    '#FCE7F3', 'play',       4),
  (5, 'Fotografi',     '#E0F2FE', 'kamera',     5);

-- Kelas X: 4 pertemuan (Pertemuan 1 & 3 punya lebih dari satu link)
-- Kelas XI: 2 pertemuan, Kelas XII: 1 pertemuan
INSERT INTO `materi` (`id`, `mapel_id`, `kelas`, `semester`, `judul`, `deskripsi`, `urutan`) VALUES
  (1, 2, 'X',  'ganjil', 'Pertemuan 1 — Pengantar Storyboard',
   'Fungsi dan manfaat storyboard dalam produksi film, animasi, dan iklan.', 1),
  (2, 2, 'X',  'ganjil', 'Pertemuan 2 — Membuat Panel Cerita',
   'Latihan membuat 6 panel cerita pendek dari ide sederhana.', 2),
  (3, 2, 'X',  'ganjil', 'Pertemuan 3 — Template Lembar Kerja',
   'Dua versi template: cetak dan digital.', 3),
  (4, 2, 'X',  'ganjil', 'Pertemuan 4 — Rubrik Penilaian Storyboard',
   'Rubrik yang dipakai saat penilaian karya siswa, lengkap dengan indikator.', 4),
  (5, 2, 'XI', 'ganjil', 'Pertemuan 1 — Storyboard Iklan',
   'Membedah storyboard iklan pendek 30 detik.', 1),
  (6, 2, 'XI', 'ganjil', 'Pertemuan 2 — Revisi Karya',
   'Contoh karya sebelum dan sesudah revisi.', 2),
  (7, 2, 'XII', 'genap', 'Pertemuan 1 — Proyek Akhir Storyboard',
   'Brief proyek akhir dan contoh hasil tahun lalu.', 1);

-- Setiap baris = satu tautan. Satu materi boleh punya banyak tautan.
INSERT INTO `tautan` (`materi_id`, `url`, `urutan`) VALUES
  -- Pertemuan 1 kelas X: 2 link
  (1, 'https://drive.google.com/file/d/1ContohBerkasDrive/view', 1),
  (1, 'https://www.youtube.com/watch?v=ContohVideoStoryboard', 2),
  -- Pertemuan 2 kelas X: 1 link
  (2, 'https://www.youtube.com/watch?v=ContohPanelCerita', 1),
  -- Pertemuan 3 kelas X: 2 link
  (3, 'https://www.canva.com/design/DAFContohTemplate/view', 1),
  (3, 'https://docs.google.com/document/d/1ContohLembarKerja/edit', 2),
  -- Pertemuan 4 kelas X: 3 link
  (4, 'https://docs.google.com/presentation/d/1ContohPresentasi/edit', 1),
  (4, 'https://drive.google.com/file/d/1ContohRubrikPdf/view', 2),
  (4, 'https://drive.google.com/file/d/1ContohRubrikExcel/view', 3),
  -- Kelas XI
  (5, 'https://www.youtube.com/watch?v=ContohIklan', 1),
  (6, 'https://drive.google.com/drive/folders/1ContohFolderRevisi', 1),
  -- Kelas XII
  (7, 'https://docs.google.com/document/d/1ContohBriefProyek/edit', 1);

-- Catatan: PIN belum dibuat. Buka setup.php sekali untuk membuat PIN pertama.
