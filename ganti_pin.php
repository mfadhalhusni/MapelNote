<?php
/**
 * ganti_pin.php — halaman ganti PIN. Wajib memasukkan PIN lama.
 * Form dikirim ke api/ganti_pin.php lewat JavaScript;
 * tanpa JavaScript, halaman ini memproses POST sendiri.
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();
wajib_masuk();

$galat  = '';
$sukses = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_valid()) {
        $galat = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        $hasil = proses_ganti_pin(
            (string) ($_POST['lama'] ?? ''),
            (string) ($_POST['baru'] ?? ''),
            (string) ($_POST['ulangi'] ?? '')
        );
        if ($hasil['ok']) {
            $sukses = true;
        } else {
            $galat = (string) $hasil['pesan'];
        }
    }
}

$judul_halaman  = 'Ganti PIN';
$tautan_kembali = 'index.php';
$judul_header   = 'Ganti PIN';
require __DIR__ . '/inc/header.php';
?>

<div class="kepala-materi">
    <h1 class="judul-mapel">Ganti PIN</h1>
    <p class="sub-judul">Masukkan PIN lama untuk membuat PIN baru.</p>
</div>

<?php if ($sukses): ?>
    <div class="catatan-kotak catatan-kotak--sukses">
        <strong>PIN berhasil diganti.</strong> Gunakan PIN baru saat masuk berikutnya.
    </div>
    <a class="btn btn--indigo btn--blok" href="index.php">Kembali ke Mapel Saya</a>
<?php else: ?>
    <?php if ($galat !== ''): ?>
        <p class="pesan-galat" role="alert"><?= e($galat) ?></p>
    <?php endif; ?>

    <form class="form form--kartu" id="form-ganti-pin" method="post" action="ganti_pin.php"
          autocomplete="off" data-endpoint="api/ganti_pin.php" data-setelah="ke-beranda">
        <?= csrf_field() ?>

        <label class="label" for="pin-lama">
            PIN lama <span class="tanda tanda--wajib">wajib</span>
        </label>
        <input class="input" id="pin-lama" name="lama" type="password" inputmode="numeric"
               pattern="[0-9]{4,6}" maxlength="6" required placeholder="PIN yang sekarang"
               autocomplete="current-password">

        <label class="label" for="pin-baru">
            PIN baru <span class="tanda tanda--wajib">wajib</span>
        </label>
        <input class="input" id="pin-baru" name="baru" type="password" inputmode="numeric"
               pattern="[0-9]{4,6}" maxlength="6" required placeholder="4–6 digit angka"
               autocomplete="new-password">

        <label class="label" for="pin-ulangi">
            Ulangi PIN baru <span class="tanda tanda--wajib">wajib</span>
        </label>
        <input class="input" id="pin-ulangi" name="ulangi" type="password" inputmode="numeric"
               pattern="[0-9]{4,6}" maxlength="6" required placeholder="Ulangi PIN baru"
               autocomplete="new-password">

        <button class="btn btn--indigo btn--blok" type="submit">Simpan PIN baru</button>
    </form>

    <p class="catatan-kecil">
        Setelah PIN diganti, semua perangkat lain tetap memakai sesi yang sedang aktif
        sampai ditutup atau dikunci.
    </p>
<?php endif; ?>

<?php require __DIR__ . '/inc/footer.php'; ?>
