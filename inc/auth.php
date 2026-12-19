<?php
/**
 * auth.php — sesi, PIN, kunci sementara (rate limit), dan pelindung halaman.
 *
 * Aturan sesi:
 *  - cookie sesi tanpa masa berlaku (hilang saat browser ditutup)
 *  - batas idle 30 menit
 *  - HttpOnly, SameSite=Strict, Secure bila HTTPS
 *  - session_regenerate_id() setiap kali berhasil masuk
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

const SESI_IDLE_DETIK   = 1800; // 30 menit tanpa aktivitas
const PIN_MAKS_SALAH    = 5;    // maksimal percobaan salah per IP
const PIN_JENDELA_DETIK = 900;  // jendela & durasi kunci: 15 menit

/**
 * Nyalakan sesi dengan konfigurasi cookie yang aman.
 */
function mulai_sesi(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    header_keamanan();
    set_exception_handler('tangani_galat');

    $port   = (string) ($_SERVER['SERVER_PORT'] ?? '');
    $proto  = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    $https  = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
           || $port === '443'
           || $proto === 'https';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) SESI_IDLE_DETIK);
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '5');

    session_name('MAPELNOTESID');
    session_set_cookie_params([
        'lifetime' => 0,          // sesi berakhir saat browser ditutup
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);

    session_start();
}

/** Penangan galat terakhir: pesan rapi, detail hanya ke log. */
function tangani_galat(Throwable $galat): void
{
    error_log('[MapelNote] ' . $galat->getMessage() . ' @ ' . $galat->getFile() . ':' . $galat->getLine());

    if (sedang_di_api()) {
        jawab_json(false, 'Terjadi kesalahan pada server. Coba lagi.', [], 500);
    }

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="id"><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Terjadi kesalahan</title>'
       . '<div style="font-family:system-ui,sans-serif;max-width:420px;margin:18vh auto;padding:24px;text-align:center">'
       . '<h1 style="font-size:20px">Terjadi kesalahan</h1>'
       . '<p style="color:#5B6270">Silakan muat ulang halaman. Bila berulang, periksa koneksi database.</p>'
       . '<p><a href="index.php" style="color:#4F46E5">Kembali ke beranda</a></p></div>';
    exit;
}

/* =====================================================================
   PENGATURAN (tabel pengaturan)
   ===================================================================== */

/** Ambil satu nilai pengaturan, null bila tidak ada. */
function pengaturan_ambil(string $kunci): ?string
{
    $st = db()->prepare('SELECT nilai FROM pengaturan WHERE kunci = ? LIMIT 1');
    $st->execute([$kunci]);
    $nilai = $st->fetchColumn();

    return $nilai === false ? null : (string) $nilai;
}

/** Simpan/ubah satu nilai pengaturan (update dulu, insert bila belum ada). */
function pengaturan_simpan(string $kunci, string $nilai): void
{
    $pdo = db();

    $st = $pdo->prepare('UPDATE pengaturan SET nilai = ? WHERE kunci = ?');
    $st->execute([$nilai, $kunci]);

    $st = $pdo->prepare('SELECT COUNT(*) FROM pengaturan WHERE kunci = ?');
    $st->execute([$kunci]);
    if ((int) $st->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?)');
        $st->execute([$kunci, $nilai]);
    }
}

/** Hash PIN yang tersimpan (null bila PIN belum dibuat). */
function pin_hash(): ?string
{
    $hash = pengaturan_ambil('pin_hash');
    return ($hash === null || $hash === '') ? null : $hash;
}

/** Apakah PIN pertama sudah dibuat? */
function pin_sudah_ada(): bool
{
    return pin_hash() !== null;
}

/** Panjang PIN yang dipakai (4–6), default 4. */
function panjang_pin(): int
{
    $panjang = (int) (pengaturan_ambil('pin_panjang') ?? 4);
    return max(4, min(6, $panjang));
}

/** Simpan PIN baru sebagai hash + panjangnya. */
function simpan_pin(string $pin): void
{
    pengaturan_simpan('pin_hash', password_hash($pin, PASSWORD_DEFAULT));
    pengaturan_simpan('pin_panjang', (string) strlen($pin));
}

/* =====================================================================
   RATE LIMIT PIN
   ===================================================================== */

/** IP pengunjung (hanya REMOTE_ADDR, header proxy tidak dipercaya). */
function ip_klien(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return substr($ip !== '' ? $ip : '0.0.0.0', 0, 45);
}

/** Catat satu percobaan PIN gagal. */
function catat_gagal_pin(): void
{
    $pdo     = db();
    $sekarang = date('Y-m-d H:i:s');

    $st = $pdo->prepare('INSERT INTO percobaan_pin (ip, waktu) VALUES (?, ?)');
    $st->execute([ip_klien(), $sekarang]);

    // Bersihkan catatan lama (lebih dari 1 hari) agar tabel tidak menumpuk.
    $st = $pdo->prepare('DELETE FROM percobaan_pin WHERE waktu < ?');
    $st->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

/** Hapus catatan gagal setelah berhasil masuk. */
function hapus_percobaan_pin(): void
{
    $st = db()->prepare('DELETE FROM percobaan_pin WHERE ip = ?');
    $st->execute([ip_klien()]);
}

/**
 * Status kunci untuk IP saat ini.
 * ['terkunci' => bool, 'sisa_detik' => int, 'menit' => int, 'percobaan' => int]
 */
function status_kunci(): array
{
    $batas = date('Y-m-d H:i:s', time() - PIN_JENDELA_DETIK);
    $st    = db()->prepare(
        'SELECT COUNT(*) AS jumlah, MIN(waktu) AS terlama
           FROM percobaan_pin
          WHERE ip = ? AND waktu > ?'
    );
    $st->execute([ip_klien(), $batas]);
    $baris = $st->fetch() ?: ['jumlah' => 0, 'terlama' => null];

    $jumlah = (int) $baris['jumlah'];
    $sisa   = 0;
    if ($jumlah >= PIN_MAKS_SALAH && !empty($baris['terlama'])) {
        $sisa = max(0, (int) strtotime((string) $baris['terlama']) + PIN_JENDELA_DETIK - time());
    }

    return [
        'percobaan'  => $jumlah,
        'terkunci'   => $sisa > 0,
        'sisa_detik' => $sisa,
        'menit'      => (int) ceil($sisa / 60),
    ];
}

/* =====================================================================
   MASUK / KELUAR
   ===================================================================== */

/** Apakah sesi sekarang sudah terbuka? */
function sudah_masuk(): bool
{
    return ($_SESSION['masuk'] ?? false) === true;
}

/** Perbarui & periksa batas idle 30 menit. */
function cek_aktif(): bool
{
    $terakhir = (int) ($_SESSION['terakhir'] ?? 0);
    if ($terakhir > 0 && (time() - $terakhir) > SESI_IDLE_DETIK) {
        return false;
    }
    $_SESSION['terakhir'] = time();
    return true;
}

/**
 * Proses percobaan masuk dengan PIN.
 * Mengembalikan array: ok, pesan, dan info sisa percobaan/kunci.
 */
function proses_masuk(string $pin): array
{
    if (!pin_sudah_ada()) {
        return ['ok' => false, 'pesan' => 'PIN belum dibuat. Buka setup.php.'];
    }

    $kunci = status_kunci();
    if ($kunci['terkunci']) {
        return pesan_terkunci($kunci);
    }

    if (!preg_match('/^[0-9]{4,6}$/', $pin)) {
        catat_gagal_pin();
        return pesan_gagal();
    }

    $hash = (string) pin_hash();
    if (password_verify($pin, $hash)) {
        // Perbarui hash bila algoritma default PHP berubah.
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            simpan_pin($pin);
        }
        hapus_percobaan_pin();
        session_regenerate_id(true); // cegah session fixation
        $_SESSION['masuk']      = true;
        $_SESSION['masuk_pada'] = time();
        $_SESSION['terakhir']   = time();

        return ['ok' => true, 'pesan' => 'Berhasil masuk.'];
    }

    catat_gagal_pin();
    return pesan_gagal();
}

/** Pesan saat PIN salah + sisa percobaan. */
function pesan_gagal(): array
{
    $kunci = status_kunci();
    if ($kunci['terkunci']) {
        return pesan_terkunci($kunci);
    }
    $sisa = max(0, PIN_MAKS_SALAH - $kunci['percobaan']);

    return [
        'ok'      => false,
        'sisa'    => $sisa,
        'pesan'   => 'PIN salah.' . ($sisa > 0 ? ' Sisa ' . $sisa . ' percobaan.' : ''),
        'terkunci' => false,
    ];
}

/** Pesan saat IP sedang dikunci. */
function pesan_terkunci(array $kunci): array
{
    $menit = max(1, (int) $kunci['menit']);
    return [
        'ok'         => false,
        'terkunci'   => true,
        'sisa_detik' => (int) $kunci['sisa_detik'],
        'pesan'      => 'Terlalu banyak percobaan. Coba lagi dalam ' . $menit . ' menit.',
    ];
}

/** Hapus sesi & cookie sesi. */
function keluar(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];
    if ((bool) ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'] ?: '/',
            'domain'   => $p['domain'] ?? '',
            'secure'   => (bool) ($p['secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
    session_destroy();
    $_SESSION = [];
}

/* =====================================================================
   PELINDUNG HALAMAN & API
   ===================================================================== */

/** Halaman biasa: wajib sudah membuat PIN dan sudah masuk. */
function wajib_masuk(): void
{
    if (!pin_sudah_ada()) {
        redirect('setup.php');
    }
    if (!sudah_masuk()) {
        redirect('pin.php');
    }
    if (!cek_aktif()) {
        keluar();
        redirect('pin.php?timeout=1');
    }
}

/** Endpoint API: balas JSON 401/409 bila belum berhak. */
function wajib_masuk_api(): void
{
    if (!pin_sudah_ada()) {
        jawab_json(false, 'PIN belum dibuat. Buka setup.php lebih dulu.', ['masuk' => false], 409);
    }
    if (!sudah_masuk()) {
        jawab_json(false, 'Sesi sudah berakhir. Masukkan PIN lagi.', ['masuk' => false], 401);
    }
    if (!cek_aktif()) {
        keluar();
        jawab_json(false, 'Sesi berakhir karena tidak ada aktivitas 30 menit.', ['masuk' => false], 401);
    }
}

/* =====================================================================
   GANTI PIN
   ===================================================================== */

/**
 * Ubah PIN: wajib PIN lama benar, PIN baru 4–6 digit, konfirmasi sama.
 * Dipakai halaman ganti_pin.php dan endpoint api/ganti_pin.php.
 */
function proses_ganti_pin(string $lama, string $baru, string $ulangi): array
{
    if (!sudah_masuk()) {
        return ['ok' => false, 'pesan' => 'Sesi berakhir. Masukkan PIN lagi.', 'masuk' => false];
    }

    $kunci = status_kunci();
    if ($kunci['terkunci']) {
        return pesan_terkunci($kunci);
    }

    if (!preg_match('/^[0-9]{4,6}$/', $lama)) {
        catat_gagal_pin();
        return ['ok' => false, 'pesan' => 'PIN lama tidak sesuai.'];
    }
    if (!password_verify($lama, (string) pin_hash())) {
        catat_gagal_pin();
        return ['ok' => false, 'pesan' => 'PIN lama tidak sesuai.'];
    }
    if (!preg_match('/^[0-9]{4,6}$/', $baru)) {
        return ['ok' => false, 'pesan' => 'PIN baru harus 4–6 digit angka.'];
    }
    if ($baru !== $ulangi) {
        return ['ok' => false, 'pesan' => 'Konfirmasi PIN baru tidak sama.'];
    }
    if (password_verify($baru, (string) pin_hash())) {
        return ['ok' => false, 'pesan' => 'PIN baru harus berbeda dari PIN lama.'];
    }

    simpan_pin($baru);
    session_regenerate_id(true);
    $_SESSION['terakhir'] = time();

    return ['ok' => true, 'pesan' => 'PIN berhasil diganti.'];
}
