/* =====================================================================
   Skapsya Note
   assets/js/app.js — JavaScript vanilla, tanpa library.

   Isi:
   1. Utilitas (toast, fetch JSON, konfirmasi, salin)
   2. Keypad PIN
   3. Bottom sheet
   4. Form (mapel, materi, ganti PIN) + baris link yang bisa ditambah
   5. Aksi item materi (buka, salin, urutan, ubah, hapus)
   6. Pencarian instan di beranda
   7. Kunci otomatis (2 menit tanpa interaksi, tab baru, tombol gembok)
   8. Service worker
   ===================================================================== */
(function () {
    'use strict';

    var doc = document;
    var body = doc.body;
    var CSRF = (doc.querySelector('meta[name="csrf-token"]') || {}).content || '';

    /* -----------------------------------------------------------------
       1. Utilitas
       ----------------------------------------------------------------- */

    var elemenToast = doc.getElementById('toast');
    var timerToast = null;

    /** Tampilkan pesan singkat di bawah layar. */
    function toast(pesan) {
        if (!elemenToast || !pesan) { return; }
        elemenToast.textContent = pesan;
        elemenToast.hidden = false;
        // Paksa reflow agar transisi berjalan saat dipanggil berulang.
        void elemenToast.offsetWidth;
        elemenToast.classList.add('tampil');

        window.clearTimeout(timerToast);
        timerToast = window.setTimeout(function () {
            elemenToast.classList.remove('tampil');
            window.setTimeout(function () { elemenToast.hidden = true; }, 220);
        }, 2200);
    }

    /**
     * Kirim POST ke endpoint API dan kembalikan JSON {ok, pesan, data}.
     * Menolak (reject) bila ok bukan true.
     */
    function api(endpoint, data) {
        var fd;

        if (data instanceof FormData) {
            // FormData dikirim apa adanya agar kunci berulang (tautan[]) tetap utuh.
            fd = data;
            if (!fd.has('csrf')) { fd.append('csrf', CSRF); }
        } else {
            fd = new FormData();
            fd.append('csrf', CSRF);
            Object.keys(data || {}).forEach(function (kunci) {
                var nilai = data[kunci];
                fd.append(kunci, nilai === null || nilai === undefined ? '' : nilai);
            });
        }

        return fetch(endpoint, {
            method: 'POST',
            body: fd,
            credentials: 'same-origin',
            headers: {
                'X-CSRF-Token': CSRF,
                'X-Requested-With': 'fetch',
                'Accept': 'application/json'
            }
        }).then(function (respons) {
            // Sesi habis -> kembali ke halaman PIN (kecuali memang di halaman PIN).
            if (respons.status === 401 && !body.classList.contains('layar-pin')) {
                window.location.href = 'pin.php?timeout=1';
                throw new Error('Sesi berakhir.');
            }
            return respons.json().catch(function () {
                throw new Error('Respons server tidak valid.');
            });
        }).then(function (json) {
            if (!json || json.ok !== true) {
                var galat = new Error((json && json.pesan) || 'Terjadi kesalahan. Silakan coba lagi.');
                galat.data = (json && json.data) || {};
                galat.status = 0;
                throw galat;
            }
            return json;
        });
    }

    /** Dialog konfirmasi (memakai <dialog>; fallback ke confirm()). */
    function konfirmasi(opsi) {
        var dialog = doc.getElementById('dialog-konfirmasi');
        if (!dialog || typeof dialog.showModal !== 'function') {
            return Promise.resolve(window.confirm(opsi.pesan || 'Lanjutkan?'));
        }

        var judulEl = dialog.querySelector('#dialog-judul');
        var pesanEl = dialog.querySelector('#dialog-pesan');
        var tombolYa = dialog.querySelector('[data-dialog-ya]');

        if (judulEl) { judulEl.textContent = opsi.judul || 'Hapus data?'; }
        if (pesanEl) { pesanEl.textContent = opsi.pesan || 'Tindakan ini tidak bisa dibatalkan.'; }
        if (tombolYa) { tombolYa.textContent = opsi.tombol || 'Hapus'; }

        dialog.returnValue = '';
        dialog.showModal();

        return new Promise(function (selesai) {
            function saatTutup() {
                dialog.removeEventListener('close', saatTutup);
                selesai(dialog.returnValue === 'ya');
            }
            dialog.addEventListener('close', saatTutup);
        });
    }

    /** Salin teks ke clipboard; mengembalikan Promise<boolean>. */
    function salinTeks(teks) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(teks).then(function () { return true; })
                .catch(function () { return salinCaraLama(teks); });
        }
        return Promise.resolve(salinCaraLama(teks));
    }

    function salinCaraLama(teks) {
        try {
            var area = doc.createElement('textarea');
            area.value = teks;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.top = '-1000px';
            doc.body.appendChild(area);
            area.select();
            var hasil = doc.execCommand('copy');
            doc.body.removeChild(area);
            return hasil;
        } catch (galat) {
            return false;
        }
    }

    function fokusPertama(wadah) {
        var kandidat = wadah.querySelectorAll(
            'input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), select:not([disabled])'
        );
        if (!kandidat.length) {
            kandidat = wadah.querySelectorAll('button:not([disabled])');
        }
        for (var i = 0; i < kandidat.length; i++) {
            if (kandidat[i].offsetParent !== null) { return kandidat[i]; }
        }
        return null;
    }

    /* -----------------------------------------------------------------
       2. Keypad PIN
       ----------------------------------------------------------------- */
    var formPin = doc.getElementById('form-pin');

    if (formPin) {
        var panjangPin = parseInt(formPin.getAttribute('data-panjang'), 10) || 4;
        var sisaKunci = parseInt(formPin.getAttribute('data-terkunci'), 10) || 0;
        var titikWrap = doc.getElementById('pin-titik');
        var daftarTitik = titikWrap ? Array.prototype.slice.call(titikWrap.children) : [];
        var pesanPin = doc.getElementById('pin-pesan');
        var inputPin = doc.getElementById('pin-nilai');
        var keypad = doc.getElementById('keypad');
        var nilaiPin = '';
        var sedangKirim = false;
        var kunciSampai = sisaKunci > 0 ? Date.now() + sisaKunci * 1000 : 0;
        var timerKunci = null;

        function gambarTitik() {
            daftarTitik.forEach(function (titik, indeks) {
                titik.classList.toggle('terisi', indeks < nilaiPin.length);
            });
            if (inputPin) { inputPin.value = nilaiPin; }
        }

        function getar() {
            if (!titikWrap) { return; }
            titikWrap.classList.remove('getar');
            void titikWrap.offsetWidth;
            titikWrap.classList.add('getar');
            window.setTimeout(function () { titikWrap.classList.remove('getar'); }, 460);
        }

        function aturKeypad(nonaktif) {
            if (!keypad) { return; }
            Array.prototype.forEach.call(keypad.querySelectorAll('button'), function (tombol) {
                tombol.disabled = nonaktif;
            });
        }

        function formatSisa(detik) {
            var menit = Math.floor(detik / 60);
            var sisa = detik % 60;
            return menit + ':' + (sisa < 10 ? '0' + sisa : sisa);
        }

        function perbaruiKunci() {
            if (!kunciSampai) {
                aturKeypad(false);
                window.clearInterval(timerKunci);
                timerKunci = null;
                return;
            }
            var sisa = Math.ceil((kunciSampai - Date.now()) / 1000);
            if (sisa <= 0) {
                kunciSampai = 0;
                aturKeypad(false);
                window.clearInterval(timerKunci);
                timerKunci = null;
                if (pesanPin && /percobaan/i.test(pesanPin.textContent)) { pesanPin.textContent = ''; }
                return;
            }
            aturKeypad(true);
            if (pesanPin) {
                pesanPin.textContent = 'Terlalu banyak percobaan. Coba lagi dalam ' + formatSisa(sisa) + '.';
            }
        }

        function mulaiKunci(detik) {
            kunciSampai = Date.now() + detik * 1000;
            window.clearInterval(timerKunci);
            perbaruiKunci();
            timerKunci = window.setInterval(perbaruiKunci, 1000);
        }

        function tekanAngka(angka) {
            if (kunciSampai || sedangKirim) { return; }
            if (nilaiPin.length >= panjangPin) { return; }
            nilaiPin += angka;
            gambarTitik();
            if (nilaiPin.length === panjangPin) {
                window.setTimeout(kirimPin, 130);
            }
        }

        function hapusAngka() {
            if (kunciSampai || sedangKirim || nilaiPin.length === 0) { return; }
            nilaiPin = nilaiPin.slice(0, -1);
            gambarTitik();
            if (pesanPin) { pesanPin.textContent = ''; }
        }

        function kirimPin() {
            if (sedangKirim || !nilaiPin) { return; }
            if (nilaiPin.length !== panjangPin) {
                if (pesanPin) { pesanPin.textContent = 'PIN harus ' + panjangPin + ' digit.'; }
                getar();
                return;
            }

            sedangKirim = true;
            aturKeypad(true);

            api('api/pin_cek.php', { pin: nilaiPin }).then(function () {
                tandaiTab();
                window.location.href = 'index.php';
            }).catch(function (galat) {
                sedangKirim = false;
                nilaiPin = '';
                gambarTitik();
                aturKeypad(false);
                getar();
                if (pesanPin) { pesanPin.textContent = galat.message || 'PIN salah.'; }

                var info = galat.data || {};
                if (info.terkunci) {
                    mulaiKunci(parseInt(info.sisa_detik, 10) || 900);
                }
            });
        }

        // Keypad sentuh
        if (keypad) {
            keypad.addEventListener('click', function (ev) {
                var tombol = ev.target.closest('button');
                if (!tombol || tombol.disabled) { return; }

                if (tombol.hasAttribute('data-angka')) {
                    ev.preventDefault();
                    tekanAngka(tombol.getAttribute('data-angka'));
                } else if (tombol.hasAttribute('data-hapus')) {
                    ev.preventDefault();
                    hapusAngka();
                }
            });
        }

        // Keyboard fisik
        doc.addEventListener('keydown', function (ev) {
            if (ev.ctrlKey || ev.metaKey || ev.altKey) { return; }

            if (/^[0-9]$/.test(ev.key)) {
                ev.preventDefault();
                tekanAngka(ev.key);
            } else if (ev.key === 'Backspace') {
                ev.preventDefault();
                hapusAngka();
            } else if (ev.key === 'Enter') {
                ev.preventDefault();
                kirimPin();
            }
        });

        // Form tetap bisa dikirim dengan tombol Masuk / tanpa JS.
        formPin.addEventListener('submit', function (ev) {
            ev.preventDefault();
            kirimPin();
        });

        gambarTitik();
        if (kunciSampai) { mulaiKunci(Math.max(1, Math.round((kunciSampai - Date.now()) / 1000))); }
    }

    /* -----------------------------------------------------------------
       3. Bottom sheet
       ----------------------------------------------------------------- */
    var tirai = doc.querySelector('[data-tirai]');
    var sheetAktif = null;
    var fokusSebelum = null;

    function siapkanSheet(sheet, pemicu) {
        var aksi = pemicu ? pemicu.getAttribute('data-aksi') : '';
        var form = sheet.querySelector('form');

        if (sheet.id === 'sheet-mapel') {
            var judulMapel = sheet.querySelector('.sheet-judul');
            if (aksi === 'tambah') {
                if (form) {
                    form.reset();
                    if (form.elements.id) { form.elements.id.value = '0'; }
                    var warna = form.querySelector('input[name="warna"]');
                    if (warna) { warna.checked = true; }
                    var ikonBuku = form.querySelector('input[name="ikon"][value="buku"]');
                    if (ikonBuku) { ikonBuku.checked = true; }
                }
                if (judulMapel) { judulMapel.textContent = 'Tambah mapel'; }
            } else if (judulMapel) {
                judulMapel.textContent = 'Ubah mapel';
            }
        }

        if (sheet.id === 'sheet-materi') {
            var judulMateri = sheet.querySelector('.sheet-judul');
            if (form && aksi === 'tambah') {
                form.reset();
                if (form.elements.id) { form.elements.id.value = ''; }
                var fieldJudul = form.elements.judul;
                if (fieldJudul) {
                    fieldJudul.value = fieldJudul.getAttribute('data-judul-otomatis') || '';
                }
                isiTautan([]);
                if (judulMateri) { judulMateri.textContent = 'Tambah materi'; }
            }
            perbaruiHitungDeskripsi();
        }
    }

    function bukaSheet(id, pemicu) {
        var sheet = doc.getElementById(id);
        if (!sheet) { return; }

        if (sheetAktif && sheetAktif !== sheet) { tutupSheet(); }

        sheetAktif = sheet;
        fokusSebelum = doc.activeElement;

        siapkanSheet(sheet, pemicu);

        sheet.hidden = false;
        if (tirai) { tirai.hidden = false; }
        doc.body.style.overflow = 'hidden';

        window.requestAnimationFrame(function () {
            sheet.classList.add('buka');
            if (tirai) { tirai.classList.add('tampil'); }
        });

        var target = fokusPertama(sheet);
        window.setTimeout(function () {
            if (target && typeof target.focus === 'function') {
                target.focus({ preventScroll: true });
            }
        }, 230);
    }

    function tutupSheet() {
        if (!sheetAktif) { return; }
        var sheet = sheetAktif;
        sheetAktif = null;

        sheet.classList.remove('buka');
        if (tirai) { tirai.classList.remove('tampil'); }
        doc.body.style.overflow = '';

        window.setTimeout(function () {
            sheet.hidden = true;
            if (tirai && !sheetAktif) { tirai.hidden = true; }
            if (fokusSebelum && typeof fokusSebelum.focus === 'function') {
                fokusSebelum.focus({ preventScroll: true });
            }
        }, 230);
    }

    doc.addEventListener('click', function (ev) {
        var pemicu = ev.target.closest('[data-buka-sheet]');
        if (pemicu) {
            ev.preventDefault();
            bukaSheet(pemicu.getAttribute('data-buka-sheet'), pemicu);
            return;
        }

        if (ev.target.closest('[data-tutup]')) {
            ev.preventDefault();
            tutupSheet();
            return;
        }

        if (tirai && ev.target === tirai) {
            tutupSheet();
        }
    });

    doc.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && sheetAktif) {
            ev.preventDefault();
            tutupSheet();
        }
    });

    /* -----------------------------------------------------------------
       4. Baris link (bisa ditambah / dihapus bebas)
       ----------------------------------------------------------------- */
    var wadahTautan = doc.getElementById('tautan-edit');
    var tplTautan = doc.getElementById('tpl-tautan');

    function barisTautan() {
        if (!wadahTautan) { return []; }
        return Array.prototype.slice.call(wadahTautan.querySelectorAll('.tautan-edit-baris'));
    }

    /** Perbarui label aksesibilitas + kunci tombol hapus bila hanya tersisa satu baris. */
    function segarkanTautan() {
        var baris = barisTautan();
        baris.forEach(function (el, indeks) {
            var input = el.querySelector('input[name="tautan[]"]');
            if (input) { input.setAttribute('aria-label', 'Link ' + (indeks + 1)); }

            var hapus = el.querySelector('[data-hapus-tautan]');
            if (hapus) {
                hapus.setAttribute('aria-label', 'Hapus link ' + (indeks + 1));
                hapus.disabled = baris.length === 1;
            }
        });
    }

    /** Tambah satu baris input link. */
    function tambahTautan(nilai, fokus) {
        if (!wadahTautan) { return; }

        var baris = null;
        if (tplTautan && tplTautan.content && tplTautan.content.firstElementChild) {
            baris = tplTautan.content.firstElementChild.cloneNode(true);
        }
        if (!baris) {
            baris = doc.createElement('div');
            baris.className = 'tautan-edit-baris';
            var buatan = doc.createElement('input');
            buatan.className = 'input';
            buatan.type = 'url';
            buatan.name = 'tautan[]';
            buatan.maxLength = 500;
            buatan.placeholder = 'https://drive.google.com/...';
            buatan.setAttribute('inputmode', 'url');
            baris.appendChild(buatan);
        }

        var input = baris.querySelector('input[name="tautan[]"]');
        if (input) {
            input.value = nilai || '';
            input.classList.remove('input--galat');
        }
        wadahTautan.appendChild(baris);
        segarkanTautan();

        if (fokus && input) { input.focus(); }
        return input;
    }

    /** Isi ulang seluruh baris link (dipakai saat menambah / mengubah materi). */
    function isiTautan(daftar) {
        if (!wadahTautan) { return; }
        wadahTautan.innerHTML = '';
        var url = Array.isArray(daftar) ? daftar.slice() : [];
        if (!url.length) { url = ['']; }
        url.forEach(function (satu) { tambahTautan(satu, false); });
        segarkanTautan();
    }

    if (wadahTautan) {
        doc.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-tambah-tautan]')) {
                ev.preventDefault();
                tambahTautan('', true);
                return;
            }

            var hapus = ev.target.closest('[data-hapus-tautan]');
            if (hapus && wadahTautan.contains(hapus)) {
                ev.preventDefault();
                if (barisTautan().length === 1) { return; }
                var baris = hapus.closest('.tautan-edit-baris');
                if (baris) { baris.parentNode.removeChild(baris); }
                segarkanTautan();
            }
        });
    }

    /** Apakah teks berupa URL http/https yang sah? */
    function urlSah(nilai) {
        try {
            var u = new URL(nilai);
            return u.protocol === 'http:' || u.protocol === 'https:';
        } catch (galat) {
            return false;
        }
    }

    /**
     * Periksa input link sebelum form dikirim.
     * Baris kosong diabaikan, tetapi minimal satu link wajib valid.
     */
    function periksaTautan(form) {
        var input = Array.prototype.slice.call(form.querySelectorAll('input[name="tautan[]"]'));
        var pertamaGalat = null;
        var jumlah = 0;

        input.forEach(function (el) {
            var nilai = el.value.trim();
            el.classList.remove('input--galat');
            if (!nilai) { return; }

            if (!urlSah(nilai)) {
                el.classList.add('input--galat');
                if (!pertamaGalat) { pertamaGalat = el; }
                return;
            }
            jumlah++;
        });

        if (pertamaGalat) {
            pertamaGalat.focus({ preventScroll: true });
            toast('Link harus diawali http:// atau https:// dan berupa alamat lengkap.');
            return false;
        }

        if (jumlah === 0) {
            var kosong = input[0];
            if (kosong) {
                kosong.classList.add('input--galat');
                kosong.focus({ preventScroll: true });
            }
            toast('Isi minimal satu link materi.');
            return false;
        }

        return true;
    }

    /* -----------------------------------------------------------------
       5. Pengiriman form
       ----------------------------------------------------------------- */
    function perbaruiHitungDeskripsi() {
        var area = doc.getElementById('materi-deskripsi');
        var hitung = doc.getElementById('hitung-deskripsi');
        if (area && hitung) {
            hitung.textContent = area.value.length + '/500';
        }
    }

    var areaDeskripsi = doc.getElementById('materi-deskripsi');
    if (areaDeskripsi) {
        areaDeskripsi.addEventListener('input', perbaruiHitungDeskripsi);
        perbaruiHitungDeskripsi();
    }

    function kirimForm(form, endpoint) {
        var tombol = form.querySelector('button[type="submit"]');
        var isiAsli = tombol ? tombol.innerHTML : null;
        var data = new FormData(form);

        if (tombol) {
            tombol.disabled = true;
            tombol.innerHTML = '<span class="spinner"></span>';
        }

        api(endpoint, data).then(function (hasil) {
            toast(hasil.pesan || 'Tersimpan.');
            var setelah = form.getAttribute('data-setelah') || 'muat-ulang';

            if (setelah === 'muat-ulang') {
                // Setelah menambah materi, langsung lompat ke kartunya.
                var tujuan = window.location.pathname + window.location.search;
                var idBaru = hasil.data && hasil.data.id;
                if (form.id === 'form-materi' && idBaru) {
                    tujuan += '#materi-' + idBaru;
                }
                window.setTimeout(function () { window.location.href = tujuan; }, 350);
            } else if (setelah === 'ke-beranda') {
                window.setTimeout(function () { window.location.href = 'index.php'; }, 700);
            } else {
                tutupSheet();
            }
        }).catch(function (galat) {
            if (galat.message !== 'Sesi berakhir.') {
                toast(galat.message);
                form.classList.remove('getar');
                void form.offsetWidth;
                form.classList.add('getar');
                window.setTimeout(function () { form.classList.remove('getar'); }, 460);
            }
        }).finally(function () {
            if (tombol) {
                tombol.disabled = false;
                if (isiAsli !== null) { tombol.innerHTML = isiAsli; }
            }
        });
    }

    doc.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.getAttribute) { return; }

        var endpoint = form.getAttribute('data-endpoint');
        if (!endpoint) { return; }

        ev.preventDefault();

        if (form.id === 'form-materi' && !periksaTautan(form)) {
            form.classList.remove('getar');
            void form.offsetWidth;
            form.classList.add('getar');
            return;
        }

        kirimForm(form, endpoint);
    });

    /* -----------------------------------------------------------------
       5. Aksi item materi
       ----------------------------------------------------------------- */
    var daftarMateri = doc.getElementById('daftar-materi');

    function nomorUlang() {
        if (!daftarMateri) { return; }
        var item = Array.prototype.slice.call(daftarMateri.querySelectorAll('.item-materi'));

        item.forEach(function (el, indeks) {
            var nomor = el.querySelector('.item-nomor');
            if (nomor) { nomor.textContent = String(indeks + 1); }
            el.setAttribute('data-urutan', String(indeks + 1));

            var naik = el.querySelector('[data-naik]');
            var turun = el.querySelector('[data-turun]');
            if (naik) { naik.disabled = indeks === 0; }
            if (turun) { turun.disabled = indeks === item.length - 1; }
        });
    }

    if (daftarMateri) {
        daftarMateri.addEventListener('click', function (ev) {
            var item = ev.target.closest('.item-materi');
            if (!item) { return; }
            var id = item.getAttribute('data-id');

            // Salin link
            var tombolSalin = ev.target.closest('[data-salin]');
            if (tombolSalin) {
                ev.preventDefault();
                salinTeks(tombolSalin.getAttribute('data-salin')).then(function (berhasil) {
                    toast(berhasil ? 'Link disalin' : 'Gagal menyalin link');
                });
                return;
            }

            // Ubah materi
            var tombolUbah = ev.target.closest('[data-edit]');
            if (tombolUbah) {
                ev.preventDefault();
                var data = {};
                try { data = JSON.parse(item.getAttribute('data-json') || '{}'); } catch (galat) { data = {}; }

                var sheet = doc.getElementById('sheet-materi');
                if (!sheet) { return; }
                var form = sheet.querySelector('form');
                if (form) {
                    form.reset();
                    if (form.elements.id) { form.elements.id.value = id; }
                    if (form.elements.judul) { form.elements.judul.value = data.judul || ''; }
                    if (form.elements.deskripsi) { form.elements.deskripsi.value = data.deskripsi || ''; }
                    isiTautan(data.tautan || []);
                }
                var judulSheet = sheet.querySelector('.sheet-judul');
                if (judulSheet) { judulSheet.textContent = 'Ubah materi'; }
                perbaruiHitungDeskripsi();
                bukaSheet('sheet-materi', null);
                return;
            }

            // Hapus materi
            var tombolHapus = ev.target.closest('[data-hapus-item]');
            if (tombolHapus) {
                ev.preventDefault();
                var judulHapus = tombolHapus.getAttribute('data-judul') || 'materi ini';
                konfirmasi({
                    judul: 'Hapus materi?',
                    pesan: '“' + judulHapus + '” akan dihapus permanen.',
                    tombol: 'Hapus'
                }).then(function (ya) {
                    if (!ya) { return; }
                    api('api/materi_hapus.php', { id: id }).then(function (hasil) {
                        toast(hasil.pesan || 'Materi dihapus.');
                        window.setTimeout(function () { window.location.reload(); }, 400);
                    }).catch(function (galat) { toast(galat.message); });
                });
                return;
            }

            // Naik / turun
            var tombolArah = ev.target.closest('[data-naik], [data-turun]');
            if (tombolArah) {
                ev.preventDefault();
                var arah = tombolArah.hasAttribute('data-naik') ? 'naik' : 'turun';
                tombolArah.disabled = true;

                api('api/materi_urutan.php', { id: id, arah: arah }).then(function (hasil) {
                    if (arah === 'naik') {
                        var sebelumnya = item.previousElementSibling;
                        if (sebelumnya) { daftarMateri.insertBefore(item, sebelumnya); }
                    } else {
                        var berikutnya = item.nextElementSibling;
                        if (berikutnya) { daftarMateri.insertBefore(berikutnya, item); }
                    }
                    nomorUlang();
                    if (hasil.pesan && /urutan (teratas|terbawah)/i.test(hasil.pesan)) {
                        toast(hasil.pesan);
                    }
                }).catch(function (galat) {
                    toast(galat.message);
                    nomorUlang();
                });
            }
        });
    }

    /* -----------------------------------------------------------------
       6. Pencarian instan di beranda
       ----------------------------------------------------------------- */
    var kolomCari = doc.getElementById('cari');

    if (kolomCari) {
        var kartuMapel = Array.prototype.slice.call(doc.querySelectorAll('.card-mapel'));
        var pesanKosong = doc.getElementById('kosong-cari');
        var kartuTambah = doc.querySelector('.card-tambah');

        function saring() {
            var kata = kolomCari.value.trim().toLowerCase();
            var jumlahTampil = 0;

            kartuMapel.forEach(function (kartu) {
                var nama = (kartu.getAttribute('data-nama') || '').toLowerCase();
                var materi = (kartu.getAttribute('data-materi') || '').toLowerCase();
                var cocokNama = nama.indexOf(kata) !== -1;
                var cocokMateri = kata !== '' && materi.indexOf(kata) !== -1;
                var tampil = kata === '' || cocokNama || cocokMateri;

                kartu.hidden = !tampil;
                if (tampil) { jumlahTampil++; }

                var label = kartu.querySelector('.card-cocok');
                if (!label) { return; }

                if (tampil && !cocokNama && cocokMateri) {
                    var judulCocok = '';
                    var asli = (kartu.getAttribute('data-materi') || '').split(' · ');
                    for (var i = 0; i < asli.length; i++) {
                        if (asli[i].toLowerCase().indexOf(kata) !== -1) { judulCocok = asli[i]; break; }
                    }
                    label.textContent = judulCocok ? 'Cocok: ' + judulCocok : 'Materi cocok';
                    label.hidden = false;
                } else {
                    label.textContent = '';
                    label.hidden = true;
                }
            });

            if (pesanKosong) { pesanKosong.hidden = !(kata !== '' && jumlahTampil === 0); }
            if (kartuTambah) { kartuTambah.hidden = kata !== ''; }
        }

        kolomCari.addEventListener('input', saring);

        // Pintasan: tekan "/" untuk langsung ke kolom cari.
        doc.addEventListener('keydown', function (ev) {
            if (ev.key === '/' && doc.activeElement !== kolomCari && !sheetAktif) {
                ev.preventDefault();
                kolomCari.focus();
            }
        });
    }

    /* -----------------------------------------------------------------
       7. Kunci otomatis: 2 menit tanpa interaksi, tab baru, tombol gembok
       ----------------------------------------------------------------- */

    var BATAS_IDLE  = 2 * 60 * 1000; // 2 menit tanpa interaksi
    var KUNCI_TOKEN = 'skapsya-tab'; // penanda bahwa tab ini sudah dibuka

    var halamanKunci = body.classList.contains('layar-pin')
        || body.classList.contains('layar-setup')
        || body.classList.contains('layar-admin');

    /**
     * Simpan penanda tab: muat ulang di tab yang sama tidak mengunci, sedangkan
     * tab baru (tanpa penanda) dikunci oleh skrip penjaga di inc/header.php.
     */
    function tandaiTab() {
        try { window.sessionStorage.setItem(KUNCI_TOKEN, '1'); } catch (e) { /* mode privat */ }
    }

    /** Buka halaman PIN; sesi dihancurkan server sehingga PIN wajib dimasukkan lagi. */
    function kunciSekarang() {
        if (halamanKunci) { return; }
        window.location.replace('pin.php?keluar=1');
    }

    if (!halamanKunci) {
        var aktivitasTerakhir = Date.now();
        var sudahDikunci = false;

        /** Catat interaksi terakhir (sentuh, ketik, geser, gulir, fokus). */
        function catatAktivitas() { aktivitasTerakhir = Date.now(); }

        ['pointerdown', 'pointermove', 'keydown', 'wheel', 'scroll', 'input', 'focus', 'touchstart', 'touchmove']
            .forEach(function (nama) {
                doc.addEventListener(nama, catatAktivitas, { passive: true, capture: true });
            });

        /** Kunci bila sudah lewat BATAS_IDLE sejak interaksi terakhir. */
        function periksaIdle() {
            if (sudahDikunci) { return; }
            if (Date.now() - aktivitasTerakhir >= BATAS_IDLE) {
                sudahDikunci = true;
                kunciSekarang();
            }
        }

        // Diperiksa berkala supaya tab yang tersembunyi pun ikut terkunci.
        window.setInterval(periksaIdle, 5000);

        // Begitu tab terlihat lagi (mis. balik dari aplikasi lain), periksa langsung.
        doc.addEventListener('visibilitychange', function () {
            if (doc.visibilityState === 'hidden') { return; }
            periksaIdle();
        });

        // Tombol gembok di topbar.
        Array.prototype.forEach.call(doc.querySelectorAll('[data-kunci]'), function (tombol) {
            tombol.addEventListener('click', function (ev) {
                ev.preventDefault();
                kunciSekarang();
            });
        });
    }

    // Hapus mapel
    Array.prototype.forEach.call(doc.querySelectorAll('[data-hapus-mapel]'), function (tombol) {
        tombol.addEventListener('click', function (ev) {
            ev.preventDefault();
            var id = tombol.getAttribute('data-hapus-mapel');
            var nama = tombol.getAttribute('data-nama') || 'mapel ini';

            konfirmasi({
                judul: 'Hapus mapel?',
                pesan: '“' + nama + '” beserta seluruh materi di dalamnya akan dihapus permanen.',
                tombol: 'Hapus mapel'
            }).then(function (ya) {
                if (!ya) { return; }
                api('api/mapel_hapus.php', { id: id }).then(function (hasil) {
                    toast(hasil.pesan || 'Mapel dihapus.');
                    window.setTimeout(function () { window.location.href = 'index.php'; }, 500);
                }).catch(function (galat) { toast(galat.message); });
            });
        });
    });

    /* -----------------------------------------------------------------
       8. Service worker (hanya aset statis yang di-cache)
       ----------------------------------------------------------------- */
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('sw.js').catch(function () {
                /* Pendaftaran gagal bukan masalah fatal untuk aplikasi. */
            });
        });
    }
})();
