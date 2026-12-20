<?php
/**
 * helpers.php — fungsi bantu umum:
 * escape output, validasi, deteksi jenis link, ikon SVG, dan potongan HTML
 * yang dipakai berulang di beberapa halaman.
 */

require_once __DIR__ . '/db.php';

/* =====================================================================
   1. OUTPUT & RESPONS
   ===================================================================== */

/** Escape semua teks sebelum dicetak ke HTML. */
function e($nilai): string
{
    return htmlspecialchars((string) $nilai, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Versi aset statis (detik ubah berkas). Dipakai sebagai ?v= pada <link>/<script>
 * agar browser & service worker tidak memakai berkas lama setelah upload.
 */
function versi_aset(string $jalur): string
{
    $penuh = dirname(__DIR__) . '/' . ltrim($jalur, '/');
    $waktu = @filemtime($penuh);

    return $waktu ? (string) $waktu : '1';
}

/** Kirim header keamanan dasar (aman dipanggil berkali-kali). */
function header_keamanan(): void
{
    static $sudah = false;
    if ($sudah || headers_sent()) {
        return;
    }
    $sudah = true;

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), interest-cohort=()');
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "img-src 'self' data:; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com data:; "
        . "script-src 'self'; worker-src 'self'; "
        . "connect-src 'self'; manifest-src 'self'; "
        . "base-uri 'none'; form-action 'self'; frame-ancestors 'none'"
    );
}

/** Alihkan lalu hentikan skrip. */
function redirect(string $tujuan): void
{
    if (!headers_sent()) {
        header('Location: ' . $tujuan, true, 302);
        exit;
    }
    // Cadangan bila header sudah terkirim.
    echo '<meta http-equiv="refresh" content="0;url=' . e($tujuan) . '">';
    exit;
}

/**
 * Kirim respons JSON standar: {ok: bool, pesan: string, data?: array}
 */
function jawab_json(bool $ok, string $pesan, array $data = [], int $kode = 200): void
{
    if (!headers_sent()) {
        http_response_code($kode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
    }
    $keluaran = ['ok' => $ok, 'pesan' => $pesan];
    if ($data !== []) {
        $keluaran['data'] = $data;
    }
    echo json_encode($keluaran, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Pastikan endpoint hanya menerima POST. */
function hanya_post(): void
{
    $metode = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($metode !== 'POST') {
        header('Allow: POST');
        jawab_json(false, 'Metode tidak diizinkan. Gunakan POST.', [], 405);
    }
}

/** Benar bila request saat ini berasal dari folder /api/. */
function sedang_di_api(): bool
{
    return strpos((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/api/') !== false;
}

/* =====================================================================
   2. VALIDASI & SANITASI
   ===================================================================== */

/** Panjang string dengan dukungan UTF-8. */
function pjg($teks): int
{
    $teks = (string) $teks;
    return function_exists('mb_strlen') ? (int) mb_strlen($teks, 'UTF-8') : strlen($teks);
}

/** Huruf kecil dengan dukungan UTF-8. */
function huruf_kecil($teks): string
{
    $teks = (string) $teks;
    return function_exists('mb_strtolower') ? mb_strtolower($teks, 'UTF-8') : strtolower($teks);
}

/** Bersihkan masukan teks: buang karakter kontrol, rapikan baris baru. */
function bersihkan_teks($nilai): string
{
    $teks = (string) $nilai;
    $teks = str_replace(["\r\n", "\r"], "\n", $teks);
    $teks = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $teks);
    return trim($teks);
}

/** Validasi URL: wajib http/https dan punya host. */
function url_valid($url): bool
{
    $url = trim((string) $url);
    if ($url === '' || strlen($url) > 500) {
        return false;
    }
    // Tolak spasi/karakter kontrol di dalam URL.
    if (preg_match('/[\s\x00-\x1F]/', $url)) {
        return false;
    }

    $bagian = parse_url($url);
    if (!is_array($bagian) || empty($bagian['scheme']) || empty($bagian['host'])) {
        return false;
    }
    if (!in_array(strtolower($bagian['scheme']), ['http', 'https'], true)) {
        return false;
    }

    return filter_var($url, FILTER_VALIDATE_URL) !== false;
}

/**
 * Deteksi jenis link dari domain.
 * Mengembalikan ['kode' => 'drive', 'label' => 'Google Drive'].
 */
function deteksi_jenis_link(string $url): array
{
    $host = huruf_kecil((string) (parse_url($url, PHP_URL_HOST) ?: ''));
    $host = (string) preg_replace('/^www\./', '', $host);
    $jalur = huruf_kecil((string) (parse_url($url, PHP_URL_PATH) ?: ''));

    if ($host === 'drive.google.com') {
        return ['kode' => 'drive', 'label' => 'Google Drive'];
    }
    if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtu.be', 'music.youtube.com'], true)) {
        return ['kode' => 'youtube', 'label' => 'YouTube'];
    }
    if (in_array($host, ['canva.com', 'canva.link', 'canva.site'], true)) {
        return ['kode' => 'canva', 'label' => 'Canva'];
    }
    if (in_array($host, ['slides.google.com', 'sheets.google.com', 'forms.google.com', 'forms.gle'], true)) {
        return ['kode' => 'gdocs', 'label' => 'Google Docs/Slides'];
    }
    if ($host === 'docs.google.com') {
        if (strpos($jalur, '/drive') === 0) {
            return ['kode' => 'drive', 'label' => 'Google Drive'];
        }
        return ['kode' => 'gdocs', 'label' => 'Google Docs/Slides'];
    }

    return ['kode' => 'lainnya', 'label' => 'Lainnya'];
}

/* =====================================================================
   3. PALET WARNA & IKON
   ===================================================================== */

/** Enam palet pastel: latar terang + teks gelap yang kontras. */
function palet_warna(): array
{
    return [
        'indigo' => ['nama' => 'Biru indigo', 'latar' => '#E0E7FF', 'teks' => '#3730A3'],
        'mint'   => ['nama' => 'Mint',        'latar' => '#D1FAE5', 'teks' => '#065F46'],
        'kuning' => ['nama' => 'Kuning',      'latar' => '#FEF3C7', 'teks' => '#92400E'],
        'pink'   => ['nama' => 'Pink',        'latar' => '#FCE7F3', 'teks' => '#9D174D'],
        'sky'    => ['nama' => 'Biru langit', 'latar' => '#E0F2FE', 'teks' => '#075985'],
        'ungu'   => ['nama' => 'Ungu',        'latar' => '#EDE9FE', 'teks' => '#5B21B6'],
    ];
}

/** Info palet berdasarkan kode hex latar; jatuh ke indigo bila tidak dikenal. */
function info_warna(?string $hex): array
{
    $hex = strtoupper(trim((string) $hex));
    foreach (palet_warna() as $p) {
        if (strtoupper($p['latar']) === $hex) {
            return $p;
        }
    }
    return palet_warna()['indigo'];
}

/** Apakah kode hex termasuk palet yang diizinkan? */
function warna_valid(?string $hex): bool
{
    $hex = strtoupper(trim((string) $hex));
    foreach (palet_warna() as $p) {
        if (strtoupper($p['latar']) === $hex) {
            return true;
        }
    }
    return false;
}

/** Daftar ikon mapel yang tersedia. */
function ikon_tersedia(): array
{
    return ['palet', 'storyboard', 'pentool', 'play', 'kamera', 'buku'];
}

/** Apakah nama ikon termasuk daftar yang diizinkan? */
function ikon_valid(?string $kode): bool
{
    return in_array((string) $kode, ikon_tersedia(), true);
}

/**
 * Ambil isi SVG dari assets/icons/ lalu tanam sebagai inline SVG
 * agar warna mengikuti currentColor dan tidak butuh request tambahan.
 */
function ikon(string $nama, string $kelas = ''): string
{
    static $cache = [];

    if (!preg_match('/^[a-z0-9-]+$/', $nama)) {
        return '';
    }
    if (!isset($cache[$nama])) {
        $berkas     = dirname(__DIR__) . '/assets/icons/' . $nama . '.svg';
        $cache[$nama] = is_file($berkas) ? (string) file_get_contents($berkas) : '';
    }
    $svg = $cache[$nama];
    if ($svg === '') {
        return '';
    }

    $kelasAtribut = 'ikon' . ($kelas !== '' ? ' ' . $kelas : '');
    return (string) preg_replace(
        '/<svg\b/',
        '<svg class="' . e($kelasAtribut) . '" aria-hidden="true" focusable="false"',
        $svg,
        1
    );
}

/** Ikon mapel dengan fallback ke buku. */
function ikon_mapel(?string $kode): string
{
    return ikon(ikon_valid($kode) ? (string) $kode : 'buku');
}

/** Tingkat kelas yang tersedia. */
function kelas_tersedia(): array
{
    return ['X', 'XI', 'XII'];
}

/** Apakah kode kelas termasuk X / XI / XII? */
function kelas_valid(?string $kelas): bool
{
    return in_array((string) $kelas, kelas_tersedia(), true);
}

/* =====================================================================
   4. TANGGAL
   ===================================================================== */

/** "baru saja", "5 menit lalu", "3 hari lalu", atau "12 Des 2025". */
function waktu_relatif(?string $waktu): string
{
    if (!$waktu) {
        return '';
    }
    $t = strtotime($waktu);
    if ($t === false) {
        return '';
    }

    $selisih = time() - $t;
    if ($selisih < 60) {
        return 'baru saja';
    }
    if ($selisih < 3600) {
        return ((int) floor($selisih / 60)) . ' menit lalu';
    }
    if ($selisih < 86400) {
        return ((int) floor($selisih / 3600)) . ' jam lalu';
    }
    if ($selisih < 7 * 86400) {
        return ((int) floor($selisih / 86400)) . ' hari lalu';
    }

    return tanggal_indonesia($t);
}

/** Potong teks aman untuk UTF-8. */
function potong($teks, int $maks): string
{
    $teks = (string) $teks;
    if (pjg($teks) <= $maks) {
        return $teks;
    }
    $hasil = function_exists('mb_substr') ? mb_substr($teks, 0, $maks, 'UTF-8') : substr($teks, 0, $maks);
    return rtrim($hasil) . '…';
}

/**
 * Teks pendek untuk ditampilkan di samping chip jenis link,
 * misal "drive.google.com/file/d/1Contoh…".
 */
function teks_tautan(string $url): string
{
    $bagian = parse_url($url);
    if (!is_array($bagian)) {
        return potong($url, 40);
    }

    $host  = (string) preg_replace('/^www\./i', '', (string) ($bagian['host'] ?? ''));
    $jalur = trim((string) ($bagian['path'] ?? ''), '/');

    if ($jalur === '') {
        return $host !== '' ? $host : potong($url, 40);
    }

    return ($host !== '' ? $host . '/' : '') . potong($jalur, 26);
}

/** Format tanggal ringkas Bahasa Indonesia, misal "12 Des 2025". */
function tanggal_indonesia(int $t): string
{
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
}

/* =====================================================================
   5. DATA
   ===================================================================== */

/** Ambil satu mapel berdasarkan id, atau null bila tidak ada. */
function ambil_mapel(int $id): ?array
{
    if ($id <= 0) {
        return null;
    }
    $st = db()->prepare('SELECT id, nama, warna, ikon, urutan, dibuat_pada FROM mapel WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $baris = $st->fetch();

    return $baris === false ? null : $baris;
}

/* =====================================================================
   6. POTONGAN HTML BERSAMA
   ===================================================================== */

/**
 * Bottom sheet form tambah/ubah mapel.
 * Dipakai di index.php (tambah) dan mapel.php (ubah).
 */
function sheet_mapel(?array $mapel = null): void
{
    $sunting    = $mapel !== null;
    $id         = $sunting ? (int) $mapel['id'] : 0;
    $nama       = $sunting ? (string) $mapel['nama'] : '';
    $warna      = $sunting ? (string) $mapel['warna'] : '#E0E7FF';
    $ikonAktif  = $sunting ? (string) $mapel['ikon'] : 'buku';
    $judulSheet = $sunting ? 'Ubah mapel' : 'Tambah mapel';
    ?>
    <section class="sheet" id="sheet-mapel" role="dialog" aria-modal="true"
             aria-labelledby="sheet-mapel-judul" hidden>
        <div class="sheet-handle" aria-hidden="true"></div>
        <div class="sheet-kepala">
            <h2 class="sheet-judul" id="sheet-mapel-judul"><?= e($judulSheet) ?></h2>
            <button class="btn-ikon" type="button" data-tutup aria-label="Tutup formulir">
                <?= ikon('silang') ?>
            </button>
        </div>

        <form class="form" data-endpoint="api/mapel_simpan.php" data-setelah="muat-ulang">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">

            <label class="label" for="mapel-nama">
                Nama mapel <span class="tanda tanda--wajib">wajib</span>
            </label>
            <input class="input" id="mapel-nama" name="nama" type="text" maxlength="60" required
                   value="<?= e($nama) ?>" placeholder="Contoh: Seni Budaya" autocomplete="off">

            <span class="label" id="label-warna">Warna</span>
            <div class="pilih-warna" role="radiogroup" aria-labelledby="label-warna">
                <?php foreach (palet_warna() as $p): ?>
                    <label class="warna-opsi" style="--warna:<?= e($p['latar']) ?>;--warna-teks:<?= e($p['teks']) ?>">
                        <input type="radio" name="warna" value="<?= e($p['latar']) ?>"
                            <?= strcasecmp($p['latar'], $warna) === 0 ? 'checked' : '' ?>>
                        <span class="warna-lingkar" aria-hidden="true"></span>
                        <span class="sr-only"><?= e($p['nama']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <span class="label" id="label-ikon">Ikon</span>
            <div class="pilih-ikon" role="radiogroup" aria-labelledby="label-ikon">
                <?php foreach (ikon_tersedia() as $kode): ?>
                    <label class="ikon-opsi">
                        <input type="radio" name="ikon" value="<?= e($kode) ?>"
                            <?= $kode === $ikonAktif ? 'checked' : '' ?>>
                        <span class="ikon-kotak"><?= ikon($kode) ?></span>
                        <span class="sr-only"><?= e($kode) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="sheet-aksi">
                <button class="btn btn--abu" type="button" data-tutup>Batal</button>
                <button class="btn btn--indigo" type="submit">Simpan</button>
            </div>
        </form>
    </section>
    <?php
}

/**
 * Rapikan ulang nomor urut materi (1..N) pada satu mapel + kelas + semester.
 * Dipakai setelah menghapus atau memindahkan urutan.
 */
function rapikan_urutan_materi(int $mapelId, string $kelas, string $semester): void
{
    $st = db()->prepare(
        'SELECT id FROM materi
          WHERE mapel_id = ? AND kelas = ? AND semester = ?
          ORDER BY urutan ASC, id ASC'
    );
    $st->execute([$mapelId, $kelas, $semester]);
    $daftarId = $st->fetchAll(PDO::FETCH_COLUMN);

    $perbarui = db()->prepare('UPDATE materi SET urutan = ? WHERE id = ?');
    foreach ($daftarId as $posisi => $idMateri) {
        $perbarui->execute([$posisi + 1, (int) $idMateri]);
    }
}

/**
 * Ganti seluruh tautan satu materi dengan daftar URL baru (urutan 1..N).
 * Dipakai saat menyimpan materi: jumlah link bebas, sesuai keinginan guru.
 */
function simpan_tautan(int $materiId, array $daftarUrl): void
{
    $pdo = db();

    $st = $pdo->prepare('DELETE FROM tautan WHERE materi_id = ?');
    $st->execute([$materiId]);

    $masuk = $pdo->prepare('INSERT INTO tautan (materi_id, url, urutan) VALUES (?, ?, ?)');
    $urutan = 0;
    foreach ($daftarUrl as $url) {
        $urutan++;
        $masuk->execute([$materiId, (string) $url, $urutan]);
    }
}

