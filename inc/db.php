<?php
/**
 * db.php — memuat konfigurasi dan menyediakan satu koneksi PDO.
 * Semua query di aplikasi memakai PDO + prepared statement.
 */

/**
 * Baca konfigurasi dari inc/config.php (dibuat dari config.sample.php).
 * Hasil disimpan agar berkas hanya dibaca sekali per request.
 */
function konfigurasi(): array
{
    static $cfg = null;
    if (is_array($cfg)) {
        return $cfg;
    }

    $berkas = __DIR__ . '/config.php';
    if (!is_file($berkas)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        exit(
            "Konfigurasi database belum ada.\n\n" .
            "Salin inc/config.sample.php menjadi inc/config.php, lalu isi\n" .
            "host, nama database, user, dan sandi MySQL dari cPanel Anda."
        );
    }

    $muat = require $berkas;
    if (!is_array($muat)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Format inc/config.php tidak valid: harus mengembalikan array.');
    }

    $cfg = $muat + [
        'db_host'       => 'localhost',
        'db_port'       => 3306,
        'db_nama'       => '',
        'db_user'       => '',
        'db_sandi'      => '',
        'nama_aplikasi' => 'Skapsya Note',
        'zona_waktu'    => 'Asia/Jakarta',
    ];

    // Samakan zona waktu PHP dengan tampilan tanggal Indonesia.
    date_default_timezone_set((string) ($cfg['zona_waktu'] ?: 'Asia/Jakarta'));

    return $cfg;
}

/**
 * Koneksi PDO tunggal (singleton) ke MySQL/MariaDB.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c   = konfigurasi();
    $dsn = 'mysql:host=' . $c['db_host'] . ';port=' . (int) $c['db_port']
         . ';dbname=' . $c['db_nama'] . ';charset=utf8mb4';

    try {
        $pdo = new PDO($dsn, (string) $c['db_user'], (string) $c['db_sandi'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_STRINGIFY_FETCHES  => false,
        ]);
    } catch (PDOException $e) {
        // Detail teknis hanya masuk log server, tidak ditampilkan ke pengunjung.
        error_log('[MapelNote] Koneksi database gagal: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        exit("Tidak dapat terhubung ke database.\nPeriksa kembali kredensial pada inc/config.php.");
    }

    return $pdo;
}
