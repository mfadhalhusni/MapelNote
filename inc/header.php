<?php
/**
 * header.php — kerangka atas semua halaman.
 *
 * Variabel opsional yang bisa diisi sebelum include:
 *   $judul_halaman  string  judul tab browser
 *   $tanpa_topbar   bool    true untuk halaman PIN & setup (tanpa topbar)
 *   $tautan_kembali string  URL tombol kembali (kosong = tidak ditampilkan)
 *   $judul_header   string  judul kecil di tengah topbar
 *   $wadah_kelas    string  kelas tambahan untuk <main>
 *   $kelas_body     string  kelas tambahan untuk <body>
 */

header_keamanan();

$judul_halaman  = $judul_halaman ?? 'Mapel Saya';
$tanpa_topbar   = $tanpa_topbar ?? false;
$tautan_kembali = $tautan_kembali ?? '';
$judul_header   = $judul_header ?? '';
$wadah_kelas    = $wadah_kelas ?? '';
$kelas_body     = $kelas_body ?? '';
$nama_aplikasi  = konfigurasi()['nama_aplikasi'] ?? 'Skapsya Note';
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($judul_halaman) ?> — <?= e($nama_aplikasi) ?></title>
    <meta name="description" content="Penyimpanan link materi ajar milik guru: mapel, semester, dan pertemuan.">
    <meta name="theme-color" content="#4F46E5">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">

<?php
// Halaman terkunci (PIN, setup, login admin) tidak perlu penjaga tab.
$layar_kunci = str_contains($kelas_body, 'layar-pin')
    || str_contains($kelas_body, 'layar-setup')
    || str_contains($kelas_body, 'layar-admin');
?>
<?php if (!$layar_kunci): ?>
    <script nonce="<?= e(nonce_skrip()) ?>">
        /* Tab baru (tanpa penanda sessionStorage) langsung dikunci ke halaman PIN. */
        (function () {
            var baru = false;
            try { baru = !window.sessionStorage.getItem('skapsya-tab'); } catch (e) { return; }
            if (!baru) { return; }
            // Tandai tab ini sekali saja. Kuncinya tetap di server (sesi dihancurkan),
            // jadi setelah PIN benar tab ini tidak terkunci berulang.
            try { window.sessionStorage.setItem('skapsya-tab', '1'); } catch (e) { /* abaikan */ }
            window.location.replace('pin.php?keluar=1');
        })();
    </script>
<?php endif; ?>

    <!-- PWA -->
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/png" sizes="192x192" href="assets/icons/icon-192.png">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="<?= e($nama_aplikasi) ?>">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">

    <!-- Font -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
          rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="<?= e($kelas_body) ?>">
<a class="lewati" href="#konten">Lewati ke konten</a>

<?php if (!$tanpa_topbar): ?>
<header class="topbar">
    <div class="topbar-isi">
        <?php if ($tautan_kembali !== ''): ?>
            <a class="btn-ikon" href="<?= e($tautan_kembali) ?>" aria-label="Kembali"><?= ikon('panah-kiri') ?></a>
        <?php else: ?>
            <span class="btn-ikon btn-ikon--kosong" aria-hidden="true"></span>
        <?php endif; ?>

        <span class="topbar-judul"><?= e($judul_header) ?></span>

        <button class="btn-ikon" type="button" data-kunci aria-label="Kunci sekarang">
            <?= ikon('gembok') ?>
        </button>
    </div>
</header>
<?php endif; ?>

<main class="wadah <?= e($wadah_kelas) ?>" id="konten">
