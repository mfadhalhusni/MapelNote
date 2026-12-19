<?php
/**
 * materi.php — daftar pertemuan (materi) satu mapel, satu kelas, satu semester.
 * Setiap pertemuan boleh memiliki banyak tautan.
 */

require_once __DIR__ . '/inc/auth.php';
mulai_sesi();
wajib_masuk();

$mapelId = (int) ($_GET['mapel'] ?? 0);
$mapel   = ambil_mapel($mapelId);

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

$smt = (string) ($_GET['smt'] ?? 'ganjil');
if (!in_array($smt, ['ganjil', 'genap'], true)) {
    $smt = 'ganjil';
}

$kelas = strtoupper(trim((string) ($_GET['kelas'] ?? '')));
if (!kelas_valid($kelas)) {
    $kelas = 'X';
}

// Jumlah pertemuan kedua semester pada kelas ini.
$jumlah = ['ganjil' => 0, 'genap' => 0];
$st     = db()->prepare('SELECT semester, COUNT(*) AS j FROM materi WHERE mapel_id = ? AND kelas = ? GROUP BY semester');
$st->execute([$mapelId, $kelas]);
foreach ($st->fetchAll() as $baris) {
    $kunci = (string) $baris['semester'];
    if (isset($jumlah[$kunci])) {
        $jumlah[$kunci] = (int) $baris['j'];
    }
}

// Daftar materi sesuai kelas + semester yang dipilih.
$st = db()->prepare(
    'SELECT id, judul, deskripsi, urutan
       FROM materi
      WHERE mapel_id = ? AND kelas = ? AND semester = ?
      ORDER BY urutan ASC, id ASC'
);
$st->execute([$mapelId, $kelas, $smt]);
$daftarMateri = $st->fetchAll();

// Semua tautan untuk daftar di atas (satu query, tanpa N+1).
$tautanMateri = [];
if ($daftarMateri) {
    $st = db()->prepare(
        'SELECT t.materi_id, t.url
           FROM tautan t
           JOIN materi m ON m.id = t.materi_id
          WHERE m.mapel_id = ? AND m.kelas = ? AND m.semester = ?
          ORDER BY t.urutan ASC, t.id ASC'
    );
    $st->execute([$mapelId, $kelas, $smt]);
    foreach ($st->fetchAll() as $baris) {
        $tautanMateri[(int) $baris['materi_id']][] = (string) $baris['url'];
    }
}

$warnaMapel = info_warna($mapel['warna']);
$jumlahBaru = count($daftarMateri) + 1;

$judul_halaman  = (string) $mapel['nama'];
$tautan_kembali = 'mapel.php?id=' . $mapelId . '&kelas=' . rawurlencode($kelas);
$judul_header   = (string) $mapel['nama'];
require __DIR__ . '/inc/header.php';
?>

<div class="kepala-materi">
    <h1 class="judul-mapel"><?= e($mapel['nama']) ?></h1>
    <p class="sub-judul">Kelas <?= e($kelas) ?> · Semester <?= e(ucfirst($smt)) ?> · <?= $jumlah[$smt] ?> pertemuan</p>
</div>

<nav class="segmen" aria-label="Pilih semester">
    <a class="segmen-tab <?= $smt === 'ganjil' ? 'aktif' : '' ?>"
       href="materi.php?mapel=<?= $mapelId ?>&amp;kelas=<?= e($kelas) ?>&amp;smt=ganjil"
       <?= $smt === 'ganjil' ? 'aria-current="page"' : '' ?>>Ganjil</a>
    <a class="segmen-tab <?= $smt === 'genap' ? 'aktif' : '' ?>"
       href="materi.php?mapel=<?= $mapelId ?>&amp;kelas=<?= e($kelas) ?>&amp;smt=genap"
       <?= $smt === 'genap' ? 'aria-current="page"' : '' ?>>Genap</a>
</nav>

<?php if (!$daftarMateri): ?>
    <div class="state-kosong" id="state-kosong-materi">
        <?= ikon('kosong', 'ikon-besar') ?>
        <p>Belum ada materi. Ketuk + Tambah untuk mulai.</p>
    </div>
<?php endif; ?>

<div class="daftar-materi" id="daftar-materi">
    <?php foreach ($daftarMateri as $i => $materi): ?>
        <?php
        $nomor    = $i + 1;
        $adaDesk  = trim((string) $materi['deskripsi']) !== '';
        $tautan   = $tautanMateri[(int) $materi['id']] ?? [];
        $dataJson = json_encode([
            'judul'     => (string) $materi['judul'],
            'deskripsi' => (string) $materi['deskripsi'],
            'tautan'    => $tautan,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        ?>
        <article class="item-materi" id="materi-<?= (int) $materi['id'] ?>"
                 data-id="<?= (int) $materi['id'] ?>"
                 data-urutan="<?= $nomor ?>"
                 data-json="<?= e($dataJson) ?>">
            <div class="item-atas">
                <span class="item-nomor"
                      style="--card-latar:<?= e($warnaMapel['latar']) ?>;--card-teks:<?= e($warnaMapel['teks']) ?>">
                    <?= $nomor ?>
                </span>
                <div class="item-isi">
                    <h2 class="item-judul"><?= e($materi['judul']) ?></h2>
                    <?php if ($adaDesk): ?>
                        <p class="item-deskripsi"><?= nl2br(e($materi['deskripsi'])) ?></p>
                    <?php endif; ?>
                    <span class="item-meta"><?= count($tautan) ?> link</span>
                </div>
            </div>

            <?php if ($tautan): ?>
                <div class="tautan-daftar">
                    <?php foreach ($tautan as $indeks => $url): ?>
                        <?php $jenis = deteksi_jenis_link($url); ?>
                        <div class="tautan-baris">
                            <span class="chip chip--<?= e($jenis['kode']) ?>"><?= e($jenis['label']) ?></span>
                            <span class="tautan-teks" title="<?= e($url) ?>"><?= e(teks_tautan($url)) ?></span>
                            <a class="btn-ikon btn-ikon--kecil btn-ikon--utama"
                               href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer"
                               aria-label="Buka link <?= $indeks + 1 ?> dari <?= count($tautan) ?>: <?= e($materi['judul']) ?>">
                                <?= ikon('buka') ?>
                            </a>
                            <button class="btn-ikon btn-ikon--kecil" type="button"
                                    data-salin="<?= e($url) ?>"
                                    aria-label="Salin link <?= $indeks + 1 ?> dari <?= count($tautan) ?>: <?= e($materi['judul']) ?>">
                                <?= ikon('salin') ?>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="item-aksi">
                <button class="btn-ikon btn-ikon--kecil" type="button" data-naik
                        aria-label="Naikkan urutan: <?= e($materi['judul']) ?>"
                        <?= $i === 0 ? 'disabled' : '' ?>>
                    <?= ikon('naik') ?>
                </button>
                <button class="btn-ikon btn-ikon--kecil" type="button" data-turun
                        aria-label="Turunkan urutan: <?= e($materi['judul']) ?>"
                        <?= $i === count($daftarMateri) - 1 ? 'disabled' : '' ?>>
                    <?= ikon('turun') ?>
                </button>
                <button class="btn-ikon btn-ikon--kecil" type="button" data-edit
                        aria-label="Ubah materi: <?= e($materi['judul']) ?>">
                    <?= ikon('edit') ?>
                </button>
                <button class="btn-ikon btn-ikon--kecil btn-ikon--bahaya" type="button" data-hapus-item
                        data-id="<?= (int) $materi['id'] ?>"
                        data-judul="<?= e($materi['judul']) ?>"
                        aria-label="Hapus materi: <?= e($materi['judul']) ?>">
                    <?= ikon('hapus') ?>
                </button>
            </div>
        </article>
    <?php endforeach; ?>
</div>

<button class="fab" type="button" data-buka-sheet="sheet-materi" data-aksi="tambah">
    <?= ikon('tambah') ?>
    <span>Tambah</span>
</button>

<div class="tirai" data-tirai hidden></div>

<!-- Bottom sheet tambah/ubah materi -->
<section class="sheet" id="sheet-materi" role="dialog" aria-modal="true"
         aria-labelledby="sheet-materi-judul" hidden>
    <div class="sheet-handle" aria-hidden="true"></div>
    <div class="sheet-kepala">
        <h2 class="sheet-judul" id="sheet-materi-judul">Tambah materi</h2>
        <button class="btn-ikon" type="button" data-tutup aria-label="Tutup formulir">
            <?= ikon('silang') ?>
        </button>
    </div>

    <form class="form" id="form-materi" data-endpoint="api/materi_simpan.php" data-setelah="muat-ulang">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="mapel_id" value="<?= $mapelId ?>">
        <input type="hidden" name="kelas" value="<?= e($kelas) ?>">
        <input type="hidden" name="semester" value="<?= e($smt) ?>">

        <label class="label" for="materi-judul">
            Judul <span class="tanda tanda--wajib">wajib</span>
        </label>
        <input class="input" id="materi-judul" name="judul" type="text" maxlength="120" required
               placeholder="Pertemuan <?= $jumlahBaru ?>" autocomplete="off" data-judul-otomatis="Pertemuan <?= $jumlahBaru ?>">

        <label class="label" for="materi-deskripsi">
            Deskripsi <span class="tanda tanda--opsional">opsional</span>
        </label>
        <textarea class="input input--area" id="materi-deskripsi" name="deskripsi" rows="3"
                  maxlength="500" placeholder="Ringkasan singkat materi (boleh dikosongkan)"></textarea>
        <p class="hitung" id="hitung-deskripsi" aria-live="polite">0/500</p>

        <span class="label" id="label-tautan">
            Link <span class="tanda tanda--wajib">wajib</span>
        </span>
        <p class="bantuan" id="bantuan-tautan">
            Boleh lebih dari satu link (misal rekaman, slide, dan lembar kerja). Hanya http/https.
        </p>

        <div class="tautan-edit" id="tautan-edit" role="group" aria-labelledby="label-tautan"></div>

        <button class="btn btn--abu btn--blok btn--kecil" type="button" data-tambah-tautan>
            <?= ikon('tambah') ?> Tambah link
        </button>

        <div class="sheet-aksi">
            <button class="btn btn--abu" type="button" data-tutup>Batal</button>
            <button class="btn btn--indigo" type="submit">Simpan</button>
        </div>
    </form>

    <!-- Cetakan satu baris tautan -->
    <template id="tpl-tautan">
        <div class="tautan-edit-baris">
            <input class="input" name="tautan[]" type="url" maxlength="500"
                   placeholder="https://drive.google.com/..." inputmode="url"
                   autocomplete="off">
            <button class="btn-ikon btn-ikon--kecil btn-ikon--bahaya" type="button"
                    data-hapus-tautan aria-label="Hapus link ini">
                <?= ikon('silang') ?>
            </button>
        </div>
    </template>
</section>

<?php require __DIR__ . '/inc/footer.php'; ?>
