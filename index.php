<?php
/**
 * index.php — beranda: daftar mata pelajaran (grid card) + pencarian instan.
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();
wajib_masuk();

// Semua mapel beserta jumlah materi (total dua semester).
$daftarMapel = db()->query(
    'SELECT m.id, m.nama, m.warna, m.ikon, m.urutan,
            (SELECT COUNT(*) FROM materi x WHERE x.mapel_id = m.id) AS jumlah
       FROM mapel m
      ORDER BY m.urutan ASC, m.id ASC'
)->fetchAll();

// Judul materi untuk pencarian (pencocokan dilakukan di sisi klien).
$petaMateri = [];
$st = db()->query('SELECT mapel_id, judul FROM materi ORDER BY mapel_id ASC, semester ASC, urutan ASC, id ASC');
foreach ($st->fetchAll() as $baris) {
    $petaMateri[(int) $baris['mapel_id']][] = (string) $baris['judul'];
}

$judul_halaman = 'Mapel Saya';
$tanpa_topbar  = true;
$wadah_kelas   = 'wadah--lebar';
$kelas_body    = 'halaman-beranda';
require __DIR__ . '/inc/header.php';
?>

<div class="judul-baris">
    <div>
        <h1 class="judul-besar">Mapel Saya</h1>
        <p class="sub-judul"><?= count($daftarMapel) ?> mata pelajaran tersimpan</p>
    </div>
    <button class="btn-ikon btn-ikon--kunci" type="button" data-kunci aria-label="Kunci sekarang">
        <?= ikon('gembok') ?>
    </button>
</div>

<div class="cari">
    <span class="cari-ikon" aria-hidden="true"><?= ikon('cari') ?></span>
    <input class="cari-input" id="cari" type="search" placeholder="Cari mapel atau materi…"
           aria-label="Cari mapel atau judul materi" autocomplete="off" enterkeyhint="search">
</div>

<?php if (!$daftarMapel): ?>
    <div class="state-kosong">
        <?= ikon('kosong', 'ikon-besar') ?>
        <p>Belum ada mapel. Ketuk “Tambah mapel” untuk mulai.</p>
    </div>
<?php endif; ?>

<div class="grid-mapel" id="grid-mapel">
    <?php foreach ($daftarMapel as $m): ?>
        <?php
        $warna     = info_warna($m['warna']);
        $kunciId   = (int) $m['id'];
        $teksCari  = implode(' · ', $petaMateri[$kunciId] ?? []);
        ?>
        <a class="card-mapel"
           href="mapel.php?id=<?= $kunciId ?>"
           style="--card-latar:<?= e($warna['latar']) ?>;--card-teks:<?= e($warna['teks']) ?>"
           data-nama="<?= e($m['nama']) ?>"
           data-materi="<?= e($teksCari) ?>">
            <span class="card-ikon"><?= ikon_mapel($m['ikon']) ?></span>
            <span class="card-isi">
                <span class="card-nama"><?= e($m['nama']) ?></span>
                <span class="card-jumlah"><?= (int) $m['jumlah'] ?> materi</span>
            </span>
            <span class="card-cocok" hidden></span>
        </a>
    <?php endforeach; ?>

    <button class="card-tambah" type="button" data-buka-sheet="sheet-mapel" data-aksi="tambah">
        <span class="card-tambah-ikon"><?= ikon('tambah') ?></span>
        <span>Tambah mapel</span>
    </button>
</div>

<p class="kosong-cari" id="kosong-cari" hidden>Tidak ada hasil. Coba kata kunci lain.</p>

<div class="tautan-bawah">
    <a class="tautan-kecil" href="ganti_pin.php"><?= ikon('gembok') ?> Ganti PIN</a>
</div>

<div class="tirai" data-tirai hidden></div>
<?php sheet_mapel(null); ?>

<?php require __DIR__ . '/inc/footer.php'; ?>
