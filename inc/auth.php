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

const ADMIN_MAKS_SALAH   = 5;    // maksimal login admin gagal per IP
const ADMIN_JENDELA_DETIK = 900; // kunci 15 menit setelah 5 kali gagal
const ADMIN_IDLE_DETIK   = 900;  // sesi admin berakhir setelah 15 menit diam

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
   ADMIN — username + sandi (pengganti halaman Ganti PIN)
   ===================================================================== */

/** Username admin tersimpan (null bila belum dibuat). */
function admin_user(): ?string
{
    $user = pengaturan_ambil('admin_user');
    $user = $user === null ? '' : trim($user);

    return $user === '' ? null : $user;
}

/** Hash sandi admin (null bila belum dibuat). */
function admin_sandi_hash(): ?string
{
    $hash = pengaturan_ambil('admin_sandi');
    return ($hash === null || $hash === '') ? null : $hash;
}

/** Apakah akun admin sudah dibuat? */
function admin_sudah_ada(): bool
{
    return admin_user() !== null && admin_sandi_hash() !== null;
}

/** Simpan username + sandi admin (sandi di-hash). */
function simpan_admin(string $user, string $sandi): void
{
    pengaturan_simpan('admin_user', huruf_kecil(trim($user)));
    pengaturan_simpan('admin_sandi', password_hash($sandi, PASSWORD_DEFAULT));
}

/** IP pengunjung untuk rate limit admin. */
function catat_gagal_admin(): void
{
    $pdo = db();
    $st  = $pdo->prepare('INSERT INTO percobaan_admin (ip, waktu) VALUES (?, ?)');
    $st->execute([ip_klien(), date('Y-m-d H:i:s')]);

    // Bersihkan catatan lama (lebih dari 1 hari).
    $st = $pdo->prepare('DELETE FROM percobaan_admin WHERE waktu < ?');
    $st->execute([date('Y-m-d H:i:s', time() - 86400)]);
}

/** Hapus catatan gagal setelah berhasil masuk. */
function hapus_percobaan_admin(): void
{
    $st = db()->prepare('DELETE FROM percobaan_admin WHERE ip = ?');
    $st->execute([ip_klien()]);
}

/** Status kunci login admin untuk IP saat ini. */
function status_kunci_admin(): array
{
    $batas = date('Y-m-d H:i:s', time() - ADMIN_JENDELA_DETIK);
    $st    = db()->prepare(
        'SELECT COUNT(*) AS jumlah, MIN(waktu) AS terlama
           FROM percobaan_admin
          WHERE ip = ? AND waktu > ?'
    );
    $st->execute([ip_klien(), $batas]);
    $baris = $st->fetch() ?: ['jumlah' => 0, 'terlama' => null];

    $jumlah = (int) $baris['jumlah'];
    $sisa   = 0;
    if ($jumlah >= ADMIN_MAKS_SALAH && !empty($baris['terlama'])) {
        $sisa = max(0, (int) strtotime((string) $baris['terlama']) + ADMIN_JENDELA_DETIK - time());
    }

    return [
        'percobaan'  => $jumlah,
        'terkunci'   => $sisa > 0,
        'sisa_detik' => $sisa,
        'menit'      => (int) ceil($sisa / 60),
    ];
}

/** Pesan saat username/sandi admin salah. */
function pesan_gagal_admin(): array
{
    $kunci = status_kunci_admin();
    if ($kunci['terkunci']) {
        return pesan_terkunci_admin($kunci);
    }

    $sisa = max(0, ADMIN_MAKS_SALAH - $kunci['percobaan']);
    return [
        'ok'     => false,
        'sisa'   => $sisa,
        'pesan'  => 'Username atau sandi admin salah.' . ($sisa > 0 ? ' Sisa ' . $sisa . ' percobaan.' : ''),
    ];
}

/** Pesan saat login admin terkunci. */
function pesan_terkunci_admin(array $kunci): array
{
    $menit = max(1, (int) $kunci['menit']);
    return [
        'ok'         => false,
        'terkunci'   => true,
        'sisa_detik' => (int) $kunci['sisa_detik'],
        'pesan'      => 'Terlalu banyak percobaan login admin. Coba lagi dalam ' . $menit . ' menit.',
    ];
}

/** Validasi username & sandi admin baru. Mengembalikan pesan galat ('' = valid). */
function validasi_kredensial_admin(string $user, string $sandi, string $ulangi): string
{
    if (!preg_match('/^[A-Za-z0-9._-]{3,32}$/', trim($user))) {
        return 'Username 3–32 karakter: huruf, angka, titik, garis bawah, atau strip.';
    }
    if (strlen($sandi) < 6) {
        return 'Sandi minimal 6 karakter.';
    }
    if (strlen($sandi) > 72) {
        return 'Sandi maksimal 72 karakter.';
    }
    if ($sandi !== $ulangi) {
        return 'Konfirmasi sandi tidak sama.';
    }
    if (in_array(huruf_kecil($sandi), ['admin', '123456', 'password', 'sandirahasia', 'qwerty'], true)) {
        return 'Sandi terlalu mudah ditebak. Gunakan kombinasi lain.';
    }

    return '';
}

/** Apakah sesi admin sedang terbuka? */
function admin_sudah_masuk(): bool
{
    return ($_SESSION['admin'] ?? false) === true;
}

/** Perbarui & periksa batas idle sesi admin (15 menit). */
function admin_cek_aktif(): bool
{
    $terakhir = (int) ($_SESSION['admin_terakhir'] ?? 0);
    if ($terakhir > 0 && (time() - $terakhir) > ADMIN_IDLE_DETIK) {
        return false;
    }
    if (admin_sudah_masuk()) {
        $_SESSION['admin_terakhir'] = time();
    }
    return true;
}

/** Tutup sesi admin saja (sesi PIN aplikasi tidak diganggu). */
function admin_keluar(): void
{
    unset($_SESSION['admin'], $_SESSION['admin_terakhir']);
}

/**
 * Buat akun admin pertama. Wajib tahu PIN aplikasi agar hanya pemilik
 * yang bisa mendaftarkan akun.
 */
function proses_buat_admin(string $pin, string $user, string $sandi, string $ulangi): array
{
    if (admin_sudah_ada()) {
        return ['ok' => false, 'pesan' => 'Akun admin sudah ada. Silakan masuk.'];
    }
    if (!pin_sudah_ada()) {
        return ['ok' => false, 'pesan' => 'Buat PIN aplikasi dulu lewat setup.php.'];
    }

    $kunci = status_kunci();
    if ($kunci['terkunci']) {
        return pesan_terkunci($kunci);
    }
    if (!preg_match('/^[0-9]{4,6}$/', $pin) || !password_verify($pin, (string) pin_hash())) {
        catat_gagal_pin();
        return ['ok' => false, 'pesan' => 'PIN aplikasi tidak sesuai.'];
    }

    $galat = validasi_kredensial_admin($user, $sandi, $ulangi);
    if ($galat !== '') {
        return ['ok' => false, 'pesan' => $galat];
    }

    simpan_admin($user, $sandi);
    hapus_percobaan_pin();
    hapus_percobaan_admin();

    session_regenerate_id(true);
    $_SESSION['admin']          = true;
    $_SESSION['admin_terakhir'] = time();

    return ['ok' => true, 'pesan' => 'Akun admin dibuat.'];
}

/** Masuk sebagai admin dengan username + sandi. */
function proses_masuk_admin(string $user, string $sandi): array
{
    if (!admin_sudah_ada()) {
        return ['ok' => false, 'pesan' => 'Akun admin belum dibuat.'];
    }

    $kunci = status_kunci_admin();
    if ($kunci['terkunci']) {
        return pesan_terkunci_admin($kunci);
    }

    $userBenar  = (string) admin_user();
    $hash       = (string) admin_sandi_hash();
    $cocokUser  = hash_equals(huruf_kecil($userBenar), huruf_kecil(trim($user)));
    $cocokSandi = password_verify($sandi, $hash);

    if ($cocokUser && $cocokSandi) {
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            simpan_admin($userBenar, $sandi);
        }
        hapus_percobaan_admin();
        session_regenerate_id(true);
        $_SESSION['admin']          = true;
        $_SESSION['admin_terakhir'] = time();

        return ['ok' => true, 'pesan' => 'Berhasil masuk sebagai admin.'];
    }

    catat_gagal_admin();
    return pesan_gagal_admin();
}

/** Ganti username & sandi admin (wajib sandi admin sekarang). */
function proses_ganti_kredensial_admin(string $sandiSekarang, string $user, string $sandi, string $ulangi): array
{
    if (!admin_sudah_masuk()) {
        return ['ok' => false, 'pesan' => 'Masuk sebagai admin dulu.', 'masuk' => false];
    }
    if (!password_verify($sandiSekarang, (string) admin_sandi_hash())) {
        return ['ok' => false, 'pesan' => 'Sandi admin sekarang tidak sesuai.'];
    }

    $galat = validasi_kredensial_admin($user, $sandi, $ulangi);
    if ($galat !== '') {
        return ['ok' => false, 'pesan' => $galat];
    }

    simpan_admin($user, $sandi);
    session_regenerate_id(true);
    $_SESSION['admin']          = true;
    $_SESSION['admin_terakhir'] = time();

    return ['ok' => true, 'pesan' => 'Username & sandi admin diperbarui.'];
}

/** Ganti PIN aplikasi dari panel admin (tanpa PIN lama). */
function proses_ganti_pin_admin(string $baru, string $ulangi): array
{
    if (!admin_sudah_masuk()) {
        return ['ok' => false, 'pesan' => 'Masuk sebagai admin dulu.', 'masuk' => false];
    }
    if (!pin_sudah_ada()) {
        return ['ok' => false, 'pesan' => 'PIN aplikasi belum dibuat.'];
    }
    if (!preg_match('/^[0-9]{4,6}$/', $baru)) {
        return ['ok' => false, 'pesan' => 'PIN baru harus 4–6 digit angka.'];
    }
    if ($baru !== $ulangi) {
        return ['ok' => false, 'pesan' => 'Konfirmasi PIN baru tidak sama.'];
    }
    if (in_array($baru, ['1234', '12345', '123456', '0000', '1111'], true)) {
        return ['ok' => false, 'pesan' => 'PIN terlalu mudah ditebak. Gunakan angka lain.'];
    }
    if (password_verify($baru, (string) pin_hash())) {
        return ['ok' => false, 'pesan' => 'PIN baru harus berbeda dari PIN sekarang.'];
    }

    simpan_pin($baru);
    hapus_percobaan_pin();
    if (sudah_masuk()) {
        $_SESSION['terakhir'] = time();
    }

    return ['ok' => true, 'pesan' => 'PIN aplikasi berhasil diganti.'];
}

/** Halaman admin: wajib sudah masuk sebagai admin. */
function wajib_admin(): void
{
    if (!admin_sudah_masuk()) {
        redirect('admin.php');
    }
    if (!admin_cek_aktif()) {
        admin_keluar();
        redirect('admin.php?timeout=1');
    }
}
