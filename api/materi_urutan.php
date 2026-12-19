<?php
/**
 * api/materi_urutan.php — naikkan / turunkan urutan materi satu langkah
 * di dalam kelas + semester yang sama.
 * POST: id, arah (naik|turun)
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_masuk_api();
wajib_csrf();

$id   = (int) ($_POST['id'] ?? 0);
$arah = trim((string) ($_POST['arah'] ?? ''));

if (!in_array($arah, ['naik', 'turun'], true)) {
    jawab_json(false, 'Arah tidak valid.', [], 422);
}

$st = db()->prepare('SELECT id, mapel_id, kelas, semester FROM materi WHERE id = ? LIMIT 1');
$st->execute([$id]);
$materi = $st->fetch();

if ($materi === false) {
    jawab_json(false, 'Materi tidak ditemukan.', [], 404);
}

$mapelId  = (int) $materi['mapel_id'];
$kelas    = (string) $materi['kelas'];
$semester = (string) $materi['semester'];

// Daftar id terurut sesuai tampilan.
$st = db()->prepare(
    'SELECT id FROM materi
      WHERE mapel_id = ? AND kelas = ? AND semester = ?
      ORDER BY urutan ASC, id ASC'
);
$st->execute([$mapelId, $kelas, $semester]);
$daftarId = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

$posisi = array_search($id, $daftarId, true);
if ($posisi === false) {
    jawab_json(false, 'Materi tidak ditemukan pada daftar.', [], 404);
}

$tujuan = $arah === 'naik' ? $posisi - 1 : $posisi + 1;

// Sudah di ujung: bukan kesalahan, cukup beri tahu.
if ($tujuan < 0 || $tujuan >= count($daftarId)) {
    jawab_json(true, $arah === 'naik' ? 'Sudah di urutan teratas.' : 'Sudah di urutan terbawah.', [
        'id'     => $id,
        'urutan' => $posisi + 1,
    ]);
}

// Tukar posisi lalu tulis ulang urutan 1..N dalam satu transaksi.
$tetangga          = $daftarId[$tujuan];
$daftarId[$tujuan] = $id;
$daftarId[$posisi] = $tetangga;

$pdo = db();
$pdo->beginTransaction();
try {
    $perbarui = $pdo->prepare('UPDATE materi SET urutan = ? WHERE id = ?');
    foreach ($daftarId as $indeks => $idMateri) {
        $perbarui->execute([$indeks + 1, $idMateri]);
    }
    $pdo->commit();
} catch (Throwable $galat) {
    $pdo->rollBack();
    throw $galat;
}

jawab_json(true, 'Urutan diperbarui.', [
    'id'      => $id,
    'urutan'  => $tujuan + 1,
    'tetangga' => $tetangga,
]);
