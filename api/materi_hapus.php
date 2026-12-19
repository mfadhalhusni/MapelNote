<?php
/**
 * api/materi_hapus.php — hapus satu materi beserta tautannya,
 * lalu rapikan nomor urut pada kelas + semester tersebut.
 * POST: id
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_masuk_api();
wajib_csrf();

$id = (int) ($_POST['id'] ?? 0);

$st = db()->prepare('SELECT id, mapel_id, kelas, semester FROM materi WHERE id = ? LIMIT 1');
$st->execute([$id]);
$materi = $st->fetch();

if ($materi === false) {
    jawab_json(false, 'Materi tidak ditemukan.', [], 404);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $st = $pdo->prepare('DELETE FROM tautan WHERE materi_id = ?');
    $st->execute([$id]);

    $st = $pdo->prepare('DELETE FROM materi WHERE id = ?');
    $st->execute([$id]);

    rapikan_urutan_materi((int) $materi['mapel_id'], (string) $materi['kelas'], (string) $materi['semester']);
    $pdo->commit();
} catch (Throwable $galat) {
    $pdo->rollBack();
    throw $galat;
}

jawab_json(true, 'Materi dihapus.', ['id' => $id]);
