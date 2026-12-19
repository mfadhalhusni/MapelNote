<?php
/**
 * api/mapel_hapus.php — hapus mapel beserta seluruh materi dan tautannya.
 * Tabel punya ON DELETE CASCADE, namun penghapusan anak dilakukan eksplisit
 * agar tetap aman pada server yang mematikan foreign key.
 * POST: id
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_masuk_api();
wajib_csrf();

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0 || ambil_mapel($id) === null) {
    jawab_json(false, 'Mapel tidak ditemukan.', [], 404);
}

$pdo = db();
$pdo->beginTransaction();
try {
    // tautan -> materi -> mapel (dari anak ke induk).
    $st = $pdo->prepare('DELETE FROM tautan WHERE materi_id IN (SELECT id FROM materi WHERE mapel_id = ?)');
    $st->execute([$id]);

    $st = $pdo->prepare('DELETE FROM materi WHERE mapel_id = ?');
    $st->execute([$id]);

    $st = $pdo->prepare('DELETE FROM mapel WHERE id = ?');
    $st->execute([$id]);

    $pdo->commit();
} catch (Throwable $galat) {
    $pdo->rollBack();
    throw $galat;
}

jawab_json(true, 'Mapel dihapus.', ['id' => $id]);
