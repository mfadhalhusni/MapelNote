<?php
/**
 * config.sample.php — contoh konfigurasi database.
 *
 * LANGKAH INSTALASI:
 *   1. Salin berkas ini menjadi  inc/config.php
 *   2. Isi host, nama database, user, dan sandi sesuai data dari cPanel.
 *   3. Jangan pernah meng-commit inc/config.php ke Git.
 *
 * Catatan cPanel: host biasanya "localhost" dan nama database/user
 * berawalan nama akun cPanel, misalnya "guruku_mapelnote".
 */

return [
    // --- Koneksi database ---
    'db_host'  => 'localhost',
    'db_port'  => 3306,
    'db_nama'  => 'namacpanel_mapelnote',
    'db_user'  => 'namacpanel_mapel',
    'db_sandi' => 'GANTI_DENGAN_SANDI_DATABASE',

    // --- Identitas aplikasi ---
    'nama_aplikasi' => 'Skapsya Note',

    // --- Zona waktu untuk tampilan tanggal ("2 jam lalu") ---
    'zona_waktu' => 'Asia/Jakarta',
];
