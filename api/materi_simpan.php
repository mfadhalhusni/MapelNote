<?php
/**
 * api/materi_simpan.php — tambah / ubah materi (pertemuan).
 * POST: id (0 untuk baru), mapel_id, kelas (X|XI|XII), semester,
 *       judul, deskripsi (opsional), tautan[] (satu atau lebih URL)
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_masuk_api();
wajib_csrf();

$id        = (int) ($_POST['id'] ?? 0);
$mapelId   = (int) ($_POST['mapel_id'] ?? 0);
$kelas     = strtoupper(trim((string) ($_POST['kelas'] ?? '')));
$semester  = trim((string) ($_POST['semester'] ?? ''));
$judul     = bersihkan_teks($_POST['judul'] ?? '');
$deskripsi = bersihkan_teks($_POST['deskripsi'] ?? '');

// --- Validasi sisi server ---
if (ambil_mapel($mapelId) === null) {
    jawab_json(false, 'Mapel tidak ditemukan.', [], 404);
}
if (!kelas_valid($kelas)) {
    jawab_json(false, 'Kelas tidak valid. Pilih X, XI, atau XII.', [], 422);
}
if (!in_array($semester, ['ganjil', 'genap'], true)) {
    jawab_json(false, 'Semester tidak valid.', [], 422);
}
if ($judul === '') {
    jawab_json(false, 'Judul materi wajib diisi.', [], 422);
}
if (pjg($judul) > 120) {
    jawab_json(false, 'Judul maksimal 120 karakter.', [], 422);
}
if ($deskripsi !== '' && pjg($deskripsi) > 500) {
    jawab_json(false, 'Deskripsi maksimal 500 karakter.', [], 422);
}

// --- Kumpulkan tautan: baris kosong diabaikan, minimal satu harus terisi ---
$masukan = $_POST['tautan'] ?? [];
if (!is_array($masukan)) {
    $masukan = [$masukan];
}

$daftarUrl = [];
foreach ($masukan as $baris) {
    $url = trim((string) $baris);
    if ($url === '') {
        continue; // baris tambahan yang dibiarkan kosong tidak dipersoalkan
    }
    if (!url_valid($url)) {
        jawab_json(false, 'Link "'
            . potong($url, 60)
            . '" tidak valid. Gunakan alamat lengkap yang diawali http:// atau https://.', [], 422);
    }
    $daftarUrl[] = $url;
}

if (!$daftarUrl) {
    jawab_json(false, 'Isi minimal satu link materi.', [], 422);
}

// Deskripsi kosong disimpan sebagai NULL (kolom boleh kosong).
$deskripsiNilai = ($deskripsi === '') ? null : $deskripsi;
$sekarang       = date('Y-m-d H:i:s');

// --- Ubah materi ---
if ($id > 0) {
    $st = db()->prepare('SELECT id FROM materi WHERE id = ? AND mapel_id = ? LIMIT 1');
    $st->execute([$id, $mapelId]);
    if ($st->fetchColumn() === false) {
        jawab_json(false, 'Materi tidak ditemukan pada mapel ini.', [], 404);
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'UPDATE materi SET judul = ?, deskripsi = ?, kelas = ?, diubah_pada = ? WHERE id = ?'
        );
        $st->execute([$judul, $deskripsiNilai, $kelas, $sekarang, $id]);

        simpan_tautan($id, $daftarUrl);
        $pdo->commit();
    } catch (Throwable $galat) {
        $pdo->rollBack();
        throw $galat;
    }

    jawab_json(true, 'Materi diperbarui.', ['id' => $id, 'jumlah_tautan' => count($daftarUrl)]);
}

// --- Tambah materi: urutan = jumlah materi kelas + semester itu + 1 ---
$st = db()->prepare(
    'SELECT COALESCE(MAX(urutan), 0) + 1 FROM materi WHERE mapel_id = ? AND kelas = ? AND semester = ?'
);
$st->execute([$mapelId, $kelas, $semester]);
$urutan = (int) $st->fetchColumn();

$pdo = db();
$pdo->beginTransaction();
try {
    $st = $pdo->prepare(
        'INSERT INTO materi (mapel_id, kelas, semester, judul, deskripsi, urutan, dibuat_pada, diubah_pada)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([$mapelId, $kelas, $semester, $judul, $deskripsiNilai, $urutan, $sekarang, $sekarang]);

    $baru = (int) $pdo->lastInsertId();
    simpan_tautan($baru, $daftarUrl);
    $pdo->commit();
} catch (Throwable $galat) {
    $pdo->rollBack();
    throw $galat;
}

jawab_json(true, 'Materi ditambahkan.', ['id' => $baru, 'jumlah_tautan' => count($daftarUrl)]);
