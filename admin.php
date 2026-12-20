<?php
/**
 * admin.php — halaman admin (pengganti halaman "Ganti PIN").
 *
 * Alamat: /admin  (lihat aturan rewrite di .htaccess; /admin.php juga bisa)
 *
 * Alur:
 *   1. Pertama kali: buat akun admin (username + sandi) dengan memasukkan PIN aplikasi.
 *   2. Berikutnya: masuk dengan username + sandi admin.
 *   3. Di dalam: ganti PIN aplikasi, ganti username/sandi admin, atau keluar.
 *
 * Semua form memakai POST + token CSRF dan pola redirect-setelah-POST.
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();

$galat        = '';
$pesanSukses  = '';
$info         = '';

$ringkasSukses = [
    'masuk'      => 'Berhasil masuk sebagai admin.',
    'buat'       => 'Akun admin berhasil dibuat. Simpan username & sandi Anda baik-baik.',
    'kredensial' => 'Username & sandi admin berhasil diperbarui.',
    'pin'        => 'PIN aplikasi berhasil diganti.',
];

if (isset($_GET['ok']) && isset($ringkasSukses[(string) $_GET['ok']])) {
    $pesanSukses = $ringkasSukses[(string) $_GET['ok']];
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $galat = '';
}

$aksi = (string) ($_POST['aksi'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_valid()) {
        $galat = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        if ($aksi === 'keluar') {
            admin_keluar();
            redirect('admin.php');
        }

        if ($aksi === 'masuk') {
            $hasil = proses_masuk_admin(
                (string) ($_POST['username'] ?? ''),
                (string) ($_POST['sandi'] ?? '')
            );
            if ($hasil['ok']) {
                redirect('admin.php?ok=masuk');
            }
            $galat = (string) $hasil['pesan'];
        } elseif ($aksi === 'buat') {
            $hasil = proses_buat_admin(
                trim((string) ($_POST['pin'] ?? '')),
                (string) ($_POST['username'] ?? ''),
                (string) ($_POST['sandi'] ?? ''),
                (string) ($_POST['ulangi'] ?? '')
            );
            if ($hasil['ok']) {
                redirect('admin.php?ok=buat');
            }
            $galat = (string) $hasil['pesan'];
        } elseif ($aksi === 'kredensial') {
            $hasil = proses_ganti_kredensial_admin(
                (string) ($_POST['sandi_sekarang'] ?? ''),
                (string) ($_POST['username'] ?? ''),
                (string) ($_POST['sandi'] ?? ''),
                (string) ($_POST['ulangi'] ?? '')
            );
            if ($hasil['ok']) {
                redirect('admin.php?ok=kredensial');
            }
            $galat = (string) $hasil['pesan'];
        } elseif ($aksi === 'pin') {
            $hasil = proses_ganti_pin_admin(
                trim((string) ($_POST['pin_baru'] ?? '')),
                trim((string) ($_POST['pin_ulangi'] ?? ''))
            );
            if ($hasil['ok']) {
                redirect('admin.php?ok=pin');
            }
            $galat = (string) $hasil['pesan'];
        }
    }
}

$adaAdmin   = admin_sudah_ada();
$masukAdmin = $adaAdmin && admin_sudah_masuk() && admin_cek_aktif();

if (isset($_GET['timeout'])) {
    $info = 'Sesi admin berakhir karena tidak ada aktivitas 15 menit. Silakan masuk lagi.';
}

// Data ringkas untuk panel.
$statistik = ['mapel' => 0, 'materi' => 0, 'tautan' => 0];
if ($masukAdmin) {
    $statistik['mapel']  = (int) db()->query('SELECT COUNT(*) FROM mapel')->fetchColumn();
    $statistik['materi'] = (int) db()->query('SELECT COUNT(*) FROM materi')->fetchColumn();
    $statistik['tautan'] = (int) db()->query('SELECT COUNT(*) FROM tautan')->fetchColumn();
}

$judul_halaman  = 'Admin';
$tanpa_topbar   = !$masukAdmin;
$kelas_body     = $masukAdmin ? 'layar-admin' : 'layar-setup';
$tautan_kembali = $masukAdmin ? 'index.php' : '';
$judul_header   = 'Admin';
require __DIR__ . '/inc/header.php';
?>

<?php if (!$masukAdmin): ?>
    <section class="setup">
        <div class="setup-logo"><?= ikon('gembok') ?></div>

        <?php if (!$adaAdmin): ?>
            <h1 class="pin-judul">Buat akun admin</h1>
            <p class="pin-sub">
                Akun ini dipakai untuk membuka <strong>/admin</strong>: mengganti PIN aplikasi
                dan mengganti username/sandi admin. Membuatnya perlu PIN aplikasi.
            </p>
        <?php else: ?>
            <h1 class="pin-judul">Masuk admin</h1>
            <p class="pin-sub">Halaman pengaturan aplikasi. Masukkan username dan sandi admin.</p>
        <?php endif; ?>

        <?php if ($galat !== ''): ?>
            <p class="pesan-galat" role="alert"><?= e($galat) ?></p>
        <?php endif; ?>
        <?php if ($info !== ''): ?>
            <p class="catatan-kotak" role="status"><?= e($info) ?></p>
        <?php endif; ?>

        <?php if (!$adaAdmin): ?>
            <form class="form form--kartu" method="post" action="admin.php" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="buat">

                <label class="label" for="admin-pin">
                    PIN aplikasi <span class="tanda tanda--wajib">wajib</span>
                </label>
                <input class="input" id="admin-pin" name="pin" type="password" inputmode="numeric"
                       pattern="[0-9]{4,6}" maxlength="6" required
                       placeholder="PIN yang dipakai masuk aplikasi" autocomplete="current-password">

                <label class="label" for="admin-user">
                    Username admin <span class="tanda tanda--wajib">wajib</span>
                </label>
                <input class="input" id="admin-user" name="username" type="text" maxlength="32" required
                       placeholder="3–32 karakter, mis. admin" autocomplete="username"
                       autocapitalize="none" spellcheck="false">

                <label class="label" for="admin-sandi">
                    Sandi admin <span class="tanda tanda--wajib">wajib</span>
                </label>
                <input class="input" id="admin-sandi" name="sandi" type="password" minlength="6" maxlength="72"
                       required placeholder="Minimal 6 karakter" autocomplete="new-password">

                <label class="label" for="admin-sandi-ulangi">
                    Ulangi sandi <span class="tanda tanda--wajib">wajib</span>
                </label>
                <input class="input" id="admin-sandi-ulangi" name="ulangi" type="password" minlength="6"
                       maxlength="72" required placeholder="Ulangi sandi admin" autocomplete="new-password">

                <button class="btn btn--indigo btn--blok" type="submit">Buat akun admin</button>
            </form>

            <p class="catatan-kecil">
                Setelah akun dibuat, halaman ini hanya bisa dibuka dengan username &amp; sandi admin.
            </p>
        <?php else: ?>
            <form class="form form--kartu" method="post" action="admin.php" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="masuk">

                <label class="label" for="admin-user">Username</label>
                <input class="input" id="admin-user" name="username" type="text" maxlength="32" required
                       autofocus placeholder="Username admin" autocomplete="username"
                       autocapitalize="none" spellcheck="false">

                <label class="label" for="admin-sandi">Sandi</label>
                <input class="input" id="admin-sandi" name="sandi" type="password" maxlength="72" required
                       placeholder="Sandi admin" autocomplete="current-password">

                <button class="btn btn--indigo btn--blok" type="submit">Masuk</button>
            </form>

            <p class="catatan-kecil">
                Lupa sandi admin? Hapus baris <code>admin_user</code> dan <code>admin_sandi</code>
                pada tabel <code>pengaturan</code> lewat phpMyAdmin, lalu buat akun admin baru di halaman ini.
            </p>
        <?php endif; ?>
    </section>

<?php else: ?>
    <div class="kepala-materi">
        <h1 class="judul-mapel">Admin</h1>
        <p class="sub-judul">
            Masuk sebagai <strong><?= e((string) admin_user()) ?></strong> ·
            <?= (int) $statistik['mapel'] ?> mapel · <?= (int) $statistik['materi'] ?> materi ·
            <?= (int) $statistik['tautan'] ?> tautan
        </p>
    </div>

    <?php if ($pesanSukses !== ''): ?>
        <div class="catatan-kotak catatan-kotak--sukses" role="status"><?= e($pesanSukses) ?></div>
    <?php endif; ?>
    <?php if ($galat !== ''): ?>
        <p class="pesan-galat" role="alert"><?= e($galat) ?></p>
    <?php endif; ?>

    <section class="bagian">
        <h2 class="bagian-judul">PIN aplikasi</h2>
        <p class="bantuan">
            PIN dipakai untuk membuka aplikasi. Saat ini panjangnya
            <strong><?= (int) panjang_pin() ?> digit</strong>. PIN lama tidak diperlukan di sini
            karena Anda sudah masuk sebagai admin.
        </p>

        <form class="form form--kartu" method="post" action="admin.php" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="pin">

            <label class="label" for="pin-baru">
                PIN baru <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="pin-baru" name="pin_baru" type="password" inputmode="numeric"
                   pattern="[0-9]{4,6}" maxlength="6" required placeholder="4–6 digit angka"
                   autocomplete="new-password">

            <label class="label" for="pin-ulangi">
                Ulangi PIN baru <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="pin-ulangi" name="pin_ulangi" type="password" inputmode="numeric"
                   pattern="[0-9]{4,6}" maxlength="6" required placeholder="Ulangi PIN baru"
                   autocomplete="new-password">

            <button class="btn btn--indigo btn--blok" type="submit">Simpan PIN baru</button>
        </form>
        <p class="catatan-kecil">
            Perangkat lain yang sedang terbuka tetap memakai sesinya sampai ditutup atau dikunci.
        </p>
    </section>

    <section class="bagian">
        <h2 class="bagian-judul">Akun admin</h2>
        <p class="bantuan">Username dan sandi untuk membuka <code>/admin</code>.</p>

        <form class="form form--kartu" method="post" action="admin.php" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="kredensial">

            <label class="label" for="admin-user-baru">
                Username baru <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="admin-user-baru" name="username" type="text" maxlength="32" required
                   value="<?= e((string) admin_user()) ?>" autocomplete="username"
                   autocapitalize="none" spellcheck="false">

            <label class="label" for="admin-sandi-baru">
                Sandi baru <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="admin-sandi-baru" name="sandi" type="password" minlength="6" maxlength="72"
                   required placeholder="Minimal 6 karakter" autocomplete="new-password">

            <label class="label" for="admin-sandi-ulangi">
                Ulangi sandi baru <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="admin-sandi-ulangi" name="ulangi" type="password" minlength="6"
                   maxlength="72" required placeholder="Ulangi sandi baru" autocomplete="new-password">

            <label class="label" for="admin-sandi-sekarang">
                Sandi admin sekarang <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="admin-sandi-sekarang" name="sandi_sekarang" type="password" maxlength="72"
                   required placeholder="Untuk konfirmasi perubahan" autocomplete="current-password">

            <button class="btn btn--indigo btn--blok" type="submit">Simpan akun admin</button>
        </form>
    </section>

    <section class="bagian">
        <h2 class="bagian-judul">Sesi admin</h2>
        <form method="post" action="admin.php">
            <?= csrf_field() ?>
            <input type="hidden" name="aksi" value="keluar">
            <button class="btn btn--abu btn--blok" type="submit">Keluar dari admin</button>
        </form>
        <p class="catatan-kecil">
            Sesi admin berakhir otomatis setelah 15 menit tanpa aktivitas.
            Link cepat: <a href="index.php">buka aplikasi</a>.
        </p>
    </section>
<?php endif; ?>

<?php require __DIR__ . '/inc/footer.php'; ?>
