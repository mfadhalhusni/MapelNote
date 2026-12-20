<?php
/**
 * footer.php — penutup semua halaman: dialog konfirmasi, toast, dan skrip.
 */
?>
</main>

<!-- Dialog konfirmasi (dipakai untuk hapus materi/mapel) -->
<dialog class="dialog" id="dialog-konfirmasi" aria-labelledby="dialog-judul">
    <form method="dialog">
        <h2 class="dialog-judul" id="dialog-judul">Hapus data?</h2>
        <p class="dialog-pesan" id="dialog-pesan">Tindakan ini tidak bisa dibatalkan.</p>
        <div class="dialog-aksi">
            <button class="btn btn--abu" value="batal" type="submit">Batal</button>
            <button class="btn btn--merah" value="ya" type="submit" data-dialog-ya>Hapus</button>
        </div>
    </form>
</dialog>

<!-- Toast (mis. "Link disalin") -->
<div class="toast" id="toast" role="status" aria-live="polite" hidden></div>

<script src="assets/js/app.js?v=<?= e(versi_aset('assets/js/app.js')) ?>" defer></script>
</body>
</html>
