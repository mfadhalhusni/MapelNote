<?php
/**
 * mapel.php — halaman satu mata pelajaran.
 * Alur: pilih Kelas (X / XI / XII) → dua card besar Semester Ganjil & Genap.
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();
wajib_masuk();

$id    = (int) ($_GET['id'] ?? 0);
$mapel = ambil_mapel($id);

// Mapel tidak ada -> halaman 404 yang ramah.
if ($mapel === null) {
    http_response_code(404);
    $judul_halaman  = 'Mapel tidak ditemukan';
    $tautan_kembali = 'index.php';
    $judul_header   = 'Tidak ditemukan';
    require __DIR__ . '/inc/header.php';
    ?>
    <div class="state-kosong">
        <?= ikon('kosong', 'ikon-besar') ?>
        <p>Mapel ini tidak ada atau sudah dihapus.</p>
        <a class="btn btn--indigo" href="index.php">Kembali ke Mapel Saya</a>
    </div>
    <?php
    require __DIR__ . '/inc/footer.php';
    exit;
}

// Jumlah pertemuan per kelas dan per semester.
$jumlahKelas    = ['X' => 0, 'XI' => 0, 'XII' => 0];
$jumlahSemester = [
    'X'   => ['ganjil' => 0, 'genap' => 0],
    'XI'  => ['ganjil' => 0, 'genap' => 0],
    'XII' => ['ganjil' => 0, 'genap' => 0],
];
$st = db()->prepare('SELECT kelas, semester, COUNT(*) AS j FROM materi WHERE mapel_id = ? GROUP BY kelas, semester');
$st->execute([$id]);
foreach ($st->fetchAll() as $baris) {
    $k = (string) $baris['kelas'];
    $s = (string) $baris['semester'];
    if (!isset($jumlahKelas[$k])) {
        continue;
    }
    $jumlahSemester[$k][$s] = (int) $baris['j'];
    $jumlahKelas[$k] += (int) $baris['j'];
}

// Kelas yang sedang dibuka: dari URL, atau kelas pertama yang sudah berisi materi.
$kelas = strtoupper(trim((string) ($_GET['kelas'] ?? '')));
if (!kelas_valid($kelas)) {
    $kelas = 'X';
    foreach (kelas_tersedia() as $kandidat) {
        if ($jumlahKelas[$kandidat] > 0) {
            $kelas = $kandidat;
            break;
        }
    }
}

// Dua materi terakhir pada kelas yang dipilih (lintas semester).
$st = db()->prepare(
    'SELECT id, kelas, semester, judul, dibuat_pada
       FROM materi
      WHERE mapel_id = ? AND kelas = ?
      ORDER BY dibuat_pada DESC, id DESC
      LIMIT 2'
);
$st->execute([$id, $kelas]);
$terbaru = $st->fetchAll();

$judul_halaman  = (string) $mapel['nama'];
$tautan_kembali = 'index.php';
$judul_header   = (string) $mapel['nama'];
require __DIR__ . '/inc/header.php';
?>

<div class="kepala-mapel">
    <span class="kepala-ikon" style="--card-latar:<?= e(info_warna($mapel['warna'])['latar']) ?>;--card-teks:<?= e(info_warna($mapel['warna'])['teks']) ?>">
        <?= ikon_mapel($mapel['ikon']) ?>
    </span>
    <div>
        <h1 class="judul-mapel"><?= e($mapel['nama']) ?></h1>
        <p class="sub-judul"><?= $jumlahKelas['X'] + $jumlahKelas['XI'] + $jumlahKelas['XII'] ?> materi tersimpan</p>
    </div>
</div>

<!-- 1. Pilih kelas -->
<nav class="pilih-kelas" aria-label="Pilih kelas">
    <?php foreach (kelas_tersedia() as $k): ?>
        <a class="kelas-kartu<?= $k === $kelas ? ' aktif' : '' ?>"
           href="mapel.php?id=<?= $id ?>&amp;kelas=<?= e($k) ?>"
           <?= $k === $kelas ? 'aria-current="page"' : '' ?>>
            <span class="kelas-label">Kelas</span>
            <span class="kelas-nama"><?= e($k) ?></span>
            <span class="kelas-jumlah"><?= $jumlahKelas[$k] ?> pertemuan</span>
        </a>
    <?php endforeach; ?>
</nav>

<!-- 2. Pilih semester pada kelas tersebut -->
<div class="daftar-semester">
    <a class="card-semester card-semester--ganjil"
       href="materi.php?mapel=<?= $id ?>&amp;kelas=<?= e($kelas) ?>&amp;smt=ganjil">
        <span class="card-semester-label">Kelas <?= e($kelas) ?> · Semester</span>
        <span class="card-semester-judul">Ganjil</span>
        <span class="badge-pertemuan"><?= $jumlahSemester[$kelas]['ganjil'] ?> pertemuan</span>
        <span class="card-semester-panah"><?= ikon('panah-kanan') ?></span>
    </a>

    <a class="card-semester card-semester--genap"
       href="materi.php?mapel=<?= $id ?>&amp;kelas=<?= e($kelas) ?>&amp;smt=genap">
        <span class="card-semester-label">Kelas <?= e($kelas) ?> · Semester</span>
        <span class="card-semester-judul">Genap</span>
        <span class="badge-pertemuan"><?= $jumlahSemester[$kelas]['genap'] ?> pertemuan</span>
        <span class="card-semester-panah"><?= ikon('panah-kanan') ?></span>
    </a>
</div>

<?php if ($terbaru): ?>
    <section class="bagian">
        <h2 class="bagian-judul">Baru ditambahkan · Kelas <?= e($kelas) ?></h2>
        <div class="daftar-terbaru">
            <?php foreach ($terbaru as $t): ?>
                <a class="baris-terbaru"
                   href="materi.php?mapel=<?= $id ?>&amp;kelas=<?= e($t['kelas']) ?>&amp;smt=<?= e($t['semester']) ?>#materi-<?= (int) $t['id'] ?>">
                    <span class="baris-ikon"><?= ikon('buka') ?></span>
                    <span class="baris-isi">
                        <span class="baris-judul"><?= e($t['judul']) ?></span>
                        <span class="baris-meta">
                            Kelas <?= e($t['kelas']) ?> · Semester <?= e(ucfirst((string) $t['semester'])) ?>
                            · <?= e(waktu_relatif((string) $t['dibuat_pada'])) ?>
                        </span>
                    </span>
                    <span class="baris-panah"><?= ikon('panah-kanan') ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<section class="bagian">
    <h2 class="bagian-judul">Pengaturan mapel</h2>
    <div class="baris-tombol">
        <button class="btn btn--abu" type="button" data-buka-sheet="sheet-mapel" data-aksi="ubah">
            <?= ikon('edit') ?> Ubah mapel
        </button>
        <button class="btn btn--abu btn--bahaya" type="button"
                data-hapus-mapel="<?= $id ?>" data-nama="<?= e($mapel['nama']) ?>">
            <?= ikon('hapus') ?> Hapus mapel
        </button>
    </div>
    <p class="catatan-kecil">Menghapus mapel juga menghapus semua materi dan tautan di dalamnya.</p>
</section>

<div class="tirai" data-tirai hidden></div>
<?php sheet_mapel($mapel); ?>

<?php require __DIR__ . '/inc/footer.php'; ?>
