<?php
/**
 * csrf.php — proteksi CSRF.
 * Semua form memuat csrf_field(); endpoint POST memanggil wajib_csrf().
 */

require_once __DIR__ . '/helpers.php';

/** Token CSRF milik sesi ini (dibuat sekali per sesi). */
function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Input hidden siap pakai di dalam <form>. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Ambil token dari body POST atau header X-CSRF-Token. */
function csrf_dari_permintaan(): string
{
    if (isset($_POST['csrf']) && is_string($_POST['csrf'])) {
        return $_POST['csrf'];
    }
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        return $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    return '';
}

/** Bandingkan token dengan aman (timing-safe). */
function csrf_valid(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    $sesi  = $_SESSION['csrf'] ?? '';
    $kirim = csrf_dari_permintaan();

    return is_string($sesi) && $sesi !== '' && $kirim !== '' && hash_equals($sesi, $kirim);
}

/** Hentikan request API bila token tidak valid. */
function wajib_csrf(): void
{
    if (!csrf_valid()) {
        jawab_json(false, 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.', [], 419);
    }
}
