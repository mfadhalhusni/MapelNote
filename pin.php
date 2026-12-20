<?php
/**
 * pin.php — halaman PIN (satu-satunya pintu masuk).
 * Keypad bisa dipakai dengan sentuhan maupun keyboard fisik.
 * Form juga tetap bekerja tanpa JavaScript (fallback POST ke halaman ini).
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();

// PIN belum pernah dibuat -> arahkan ke setup sekali pakai.
if (!pin_sudah_ada()) {
    redirect('setup.php');
}

// Tombol gembok, tab baru, atau 2 menit tanpa interaksi -> kunci sekarang.
// Sesi lama dihancurkan, lalu sesi baru dimulai agar token CSRF halaman PIN sah
// (tanpa ini form PIN selalu ditolak dengan "Sesi kedaluwarsa").
if (isset($_GET['keluar'])) {
    keluar();
    mulai_sesi();
}

// Sudah terbuka dan sesi masih aktif -> langsung ke beranda.
if (sudah_masuk()) {
    if (cek_aktif()) {
        redirect('index.php');
    }
    keluar();
}

$pesan = '';

// Fallback tanpa JavaScript.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_valid()) {
        $pesan = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } else {
        $hasil = proses_masuk((string) ($_POST['pin'] ?? ''));
        if ($hasil['ok']) {
            redirect('index.php');
        }
        $pesan = (string) $hasil['pesan'];
    }
}

if ($pesan === '') {
    if (isset($_GET['timeout'])) {
        $pesan = 'Sesi berakhir. Masukkan PIN lagi.';
    } elseif (isset($_GET['keluar'])) {
        $pesan = 'Aplikasi terkunci. Masukkan PIN lagi.';
    }
}

$kunci = status_kunci();
if ($pesan === '' && $kunci['terkunci']) {
    $pesan = (string) pesan_terkunci($kunci)['pesan'];
}

$panjang       = panjang_pin();
$judul_halaman = 'Masuk';
$tanpa_topbar  = true;
$kelas_body    = 'layar-pin';
require __DIR__ . '/inc/header.php';
?>

<section class="pin">
    <div class="pin-logo"><?= ikon('buku-logo') ?></div>
    <h1 class="pin-judul">Skapsya Note</h1>
    <p class="pin-sub">Masukkan PIN untuk membuka</p>

    <form id="form-pin" class="pin-form" method="post" action="pin.php"
          autocomplete="off" novalidate
          data-panjang="<?= (int) $panjang ?>"
          data-terkunci="<?= (int) $kunci['sisa_detik'] ?>">
        <?= csrf_field() ?>

        <div class="pin-titik" id="pin-titik" aria-hidden="true">
            <?php for ($i = 0; $i < $panjang; $i++): ?>
                <span class="titik"></span>
            <?php endfor; ?>
        </div>

        <p class="pin-pesan" id="pin-pesan" role="alert"><?= e($pesan) ?></p>

        <!-- Nilai PIN tersembunyi; dipakai fallback tanpa JavaScript -->
        <input class="pin-nilai" id="pin-nilai" name="pin" type="password"
               inputmode="numeric" pattern="[0-9]*" maxlength="<?= (int) $panjang ?>"
               aria-label="PIN <?= (int) $panjang ?> digit" autocomplete="off">

        <div class="keypad" id="keypad">
            <?php for ($n = 1; $n <= 9; $n++): ?>
                <button class="tombol-angka" type="button" data-angka="<?= $n ?>"><?= $n ?></button>
            <?php endfor; ?>

            <button class="tombol-angka tombol-angka--aksi" type="button" data-hapus
                    aria-label="Hapus satu angka"><?= ikon('hapus-angka') ?></button>
            <button class="tombol-angka" type="button" data-angka="0">0</button>
            <button class="tombol-angka tombol-angka--masuk" type="submit" aria-label="Masuk">
                <?= ikon('centang') ?>
            </button>
        </div>

        <noscript>
            <button class="btn btn--indigo btn--blok" type="submit">Masuk</button>
        </noscript>
    </form>

    <p class="pin-catatan">PIN diminta lagi setiap 2 menit tanpa aktivitas, saat membuka tab baru,
        atau saat aplikasi ditutup.</p>
</section>

<noscript>
    <style>
        /* Tanpa JavaScript: sembunyikan keypad, tampilkan input biasa. */
        .keypad, .pin-titik { display: none !important; }
        .pin-nilai {
            position: static !important; opacity: 1 !important; pointer-events: auto !important;
            width: 100% !important; height: 52px !important; margin: 0 0 14px !important;
            clip: auto !important; clip-path: none !important; overflow: visible !important;
            padding: 0 10px !important; text-align: center !important; font-size: 22px !important;
            letter-spacing: .4em !important; border: 1.5px solid #E5E7EB !important;
            border-radius: 16px !important; background: #fff !important; color: #1F2430 !important;
        }
    </style>
</noscript>

<?php require __DIR__ . '/inc/footer.php'; ?>
