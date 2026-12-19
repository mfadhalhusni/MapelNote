<?php
/**
 * api/ganti_pin.php — ganti PIN (wajib PIN lama benar).
 * POST: lama, baru, ulangi
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();
wajib_masuk_api();
wajib_csrf();

$hasil = proses_ganti_pin(
    (string) ($_POST['lama'] ?? ''),
    (string) ($_POST['baru'] ?? ''),
    (string) ($_POST['ulangi'] ?? '')
);

if ($hasil['ok']) {
    jawab_json(true, (string) $hasil['pesan'], ['redirect' => 'index.php']);
}

$kode = isset($hasil['masuk']) ? 401 : (isset($hasil['terkunci']) ? 429 : 422);
$data = [];
if (isset($hasil['sisa_detik'])) {
    $data['terkunci']   = true;
    $data['sisa_detik'] = (int) $hasil['sisa_detik'];
}

jawab_json(false, (string) $hasil['pesan'], $data, $kode);
