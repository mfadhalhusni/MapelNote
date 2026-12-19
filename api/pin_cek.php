<?php
/**
 * api/pin_cek.php — periksa PIN (dipanggil keypad lewat JavaScript).
 * POST: pin
 * Maksimal 5 percobaan salah per IP, lalu dikunci 15 menit.
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_csrf();

if (!pin_sudah_ada()) {
    jawab_json(false, 'PIN belum dibuat. Buka setup.php lebih dulu.', ['masuk' => false], 409);
}

$pin   = (string) ($_POST['pin'] ?? '');
$hasil = proses_masuk($pin);

if ($hasil['ok']) {
    jawab_json(true, 'Berhasil masuk.', ['masuk' => true, 'redirect' => 'index.php']);
}

$data = ['masuk' => false];
if (!empty($hasil['terkunci'])) {
    $data['terkunci']   = true;
    $data['sisa_detik'] = (int) ($hasil['sisa_detik'] ?? 0);
} elseif (isset($hasil['sisa'])) {
    $data['sisa'] = (int) $hasil['sisa'];
}

jawab_json(false, (string) $hasil['pesan'], $data, 401);
