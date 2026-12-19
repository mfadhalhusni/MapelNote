<?php
/**
 * api/mapel_simpan.php — tambah / ubah mapel.
 * POST: id (0 untuk baru), nama, warna, ikon
 * Balasan JSON: {ok, pesan, data:{id}}
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_masuk_api();
wajib_csrf();

$id    = (int) ($_POST['id'] ?? 0);
$nama  = bersihkan_teks($_POST['nama'] ?? '');
$warna = strtoupper(trim((string) ($_POST['warna'] ?? '')));
$ikon  = trim((string) ($_POST['ikon'] ?? ''));

// --- Validasi sisi server ---
if ($nama === '') {
    jawab_json(false, 'Nama mapel wajib diisi.', [], 422);
}
if (pjg($nama) > 60) {
    jawab_json(false, 'Nama mapel maksimal 60 karakter.', [], 422);
}
if (!warna_valid($warna)) {
    jawab_json(false, 'Warna tidak dikenal. Pilih salah satu dari 6 palet.', [], 422);
}
if (!ikon_valid($ikon)) {
    jawab_json(false, 'Ikon tidak dikenal. Pilih salah satu dari 6 ikon.', [], 422);
}

// --- Ubah mapel ---
if ($id > 0) {
    if (ambil_mapel($id) === null) {
        jawab_json(false, 'Mapel tidak ditemukan.', [], 404);
    }

    $st = db()->prepare('UPDATE mapel SET nama = ?, warna = ?, ikon = ? WHERE id = ?');
    $st->execute([$nama, $warna, $ikon, $id]);

    jawab_json(true, 'Mapel diperbarui.', ['id' => $id]);
}

// --- Tambah mapel ---
$urutan = (int) db()->query('SELECT COALESCE(MAX(urutan), 0) + 1 FROM mapel')->fetchColumn();

$st = db()->prepare(
    'INSERT INTO mapel (nama, warna, ikon, urutan, dibuat_pada) VALUES (?, ?, ?, ?, ?)'
);
$st->execute([$nama, $warna, $ikon, $urutan, date('Y-m-d H:i:s')]);

jawab_json(true, 'Mapel ditambahkan.', ['id' => (int) db()->lastInsertId()]);
