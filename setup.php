<?php
/**
 * setup.php — pembuat PIN pertama. SEKALI PAKAI.
 * Setelah PIN tersimpan, halaman ini otomatis menolak akses.
 * HAPUS berkas ini dari server setelah PIN berhasil dibuat.
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();

$galat   = '';
$sukses  = false;
$pinBaru = '';

if (!pin_sudah_ada() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_valid()) {
        $galat = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        $pinBaru = trim((string) ($_POST['pin'] ?? ''));
        $ulangi  = trim((string) ($_POST['ulangi'] ?? ''));

        if (!preg_match('/^[0-9]{4,6}$/', $pinBaru)) {
            $galat = 'PIN harus 4–6 digit angka.';
        } elseif ($pinBaru !== $ulangi) {
            $galat = 'Konfirmasi PIN tidak sama.';
        } elseif (in_array($pinBaru, ['1234', '12345', '123456', '0000', '1111'], true)) {
            $galat = 'PIN terlalu mudah ditebak. Gunakan angka lain.';
        } else {
            simpan_pin($pinBaru);
            $sukses = true;
            hapus_percobaan_pin();
        }
    }
}

$sudahAda = pin_sudah_ada();

$judul_halaman = 'Buat PIN';
$tanpa_topbar  = true;
$kelas_body    = 'layar-setup';

// Halaman sudah dipakai -> tolak.
if ($sudahAda && !$sukses) {
    http_response_code(403);
    require __DIR__ . '/inc/header.php';
    ?>
    <section class="setup">
        <div class="setup-logo"><?= ikon('gembok') ?></div>
        <h1 class="pin-judul">Setup sudah selesai</h1>
        <p class="pin-sub">PIN untuk aplikasi ini sudah dibuat. Halaman setup tidak bisa dipakai lagi.</p>
        <p class="catatan-kotak">
            Demi keamanan, <strong>hapus berkas <code>setup.php</code></strong> dari server
            lewat File Manager cPanel.
        </p>
        <a class="btn btn--indigo btn--blok" href="pin.php">Buka halaman PIN</a>
    </section>
    <?php
    require __DIR__ . '/inc/footer.php';
    exit;
}

require __DIR__ . '/inc/header.php';
?>

<section class="setup">
    <?php if ($sukses): ?>
        <div class="setup-logo setup-logo--sukses"><?= ikon('centang') ?></div>
        <h1 class="pin-judul">PIN berhasil dibuat</h1>
        <p class="pin-sub">Sekarang masuk dengan PIN <?= e($pinBaru) ?>.</p>

        <p class="catatan-kotak catatan-kotak--peringatan">
            <strong>Penting:</strong> hapus berkas <code>setup.php</code> dari server
            (File Manager cPanel → <em>Delete</em>). Selama berkas itu ada, orang lain
            tidak bisa membuat PIN baru, tetapi menghapusnya tetap langkah wajib.
        </p>

        <a class="btn btn--indigo btn--blok" href="pin.php">Buka halaman PIN</a>

    <?php else: ?>
        <div class="setup-logo"><?= ikon('gembok') ?></div>
        <h1 class="pin-judul">Buat PIN</h1>
        <p class="pin-sub">PIN ini dipakai semua pengunjung untuk membuka materi.</p>

        <?php if ($galat !== ''): ?>
            <p class="pesan-galat" role="alert"><?= e($galat) ?></p>
        <?php endif; ?>

        <form class="form form--kartu" method="post" action="setup.php" autocomplete="off">
            <?= csrf_field() ?>

            <label class="label" for="setup-pin">
                PIN baru <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="setup-pin" name="pin" type="password" inputmode="numeric"
                   pattern="[0-9]{4,6}" maxlength="6" required placeholder="4–6 digit angka"
                   autocomplete="new-password">

            <label class="label" for="setup-ulangi">
                Ulangi PIN <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="setup-ulangi" name="ulangi" type="password" inputmode="numeric"
                   pattern="[0-9]{4,6}" maxlength="6" required placeholder="Ulangi PIN yang sama"
                   autocomplete="new-password">

            <button class="btn btn--indigo btn--blok" type="submit">Simpan PIN</button>
        </form>

        <p class="pin-catatan">
            PIN disimpan sebagai hash (password_hash), bukan teks biasa.
            Setelah tersimpan, hapus berkas <code>setup.php</code>.
        </p>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
