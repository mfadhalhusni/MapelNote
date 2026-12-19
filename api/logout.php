<?php
/**
 * api/logout.php — kunci sekarang: hancurkan sesi lalu kembali ke halaman PIN.
 * Dipakai tombol gembok dan pemantau visibilitychange (>5 menit tersembunyi).
 */

require_once __DIR__ . '/../inc/auth.php';
mulai_sesi();
hanya_post();

if (!csrf_valid()) {
    jawab_json(false, 'Sesi kedaluwarsa. Muat ulang halaman.', [], 419);
}

keluar();

jawab_json(true, 'Aplikasi dikunci.', ['redirect' => 'pin.php?keluar=1']);
