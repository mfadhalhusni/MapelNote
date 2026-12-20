/* =====================================================================
   Skapsya Note — service worker
   HANYA men-cache aset statis (CSS, JS, ikon, manifest, offline.html).
   Halaman PHP dan data materi TIDAK PERNAH di-cache agar data tetap
   terlindungi PIN.

   Setiap kali aset statis diubah, naikkan versi CACHE di bawah.
   ===================================================================== */

const CACHE = 'skapsya-note-v3';
const DASAR = self.registration.scope;

// Hanya berkas statis. Jangan menambahkan .php ke daftar ini.
const ASET = [
    'offline.html',
    'manifest.json',
    'assets/css/app.css',
    'assets/js/app.js',
    'assets/icons/icon-192.png',
    'assets/icons/icon-512.png',
    'assets/icons/offline.svg'
];

const JALUR_ASET = ASET.map(function (jalur) { return new URL(jalur, DASAR).pathname; });

self.addEventListener('install', function (event) {
    event.waitUntil(
        caches.open(CACHE)
            .then(function (cache) {
                return cache.addAll(ASET.map(function (jalur) {
                    return new URL(jalur, DASAR).href;
                }));
            })
            .then(function () { return self.skipWaiting(); })
    );
});

self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys()
            .then(function (daftar) {
                return Promise.all(daftar.map(function (nama) {
                    return nama === CACHE ? null : caches.delete(nama);
                }));
            })
            .then(function () { return self.clients.claim(); })
    );
});

/** Cache-first + perbarui di latar belakang (stale-while-revalidate). */
function cacheDulu(permintaan) {
    return caches.open(CACHE).then(function (cache) {
        return cache.match(permintaan).then(function (tersimpan) {
            const dariJaringan = fetch(permintaan).then(function (respons) {
                if (respons && (respons.ok || respons.type === 'opaque')) {
                    cache.put(permintaan, respons.clone());
                }
                return respons;
            }).catch(function () { return null; });

            if (tersimpan) { return tersimpan; }

            return dariJaringan.then(function (respons) {
                return respons || new Response('Aset tidak tersedia offline.', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain; charset=utf-8' }
                });
            });
        });
    });
}

/** Jaringan dulu; bila gagal (offline) tampilkan offline.html. */
function jaringanAtauOffline(permintaan) {
    return fetch(permintaan).catch(function () {
        return caches.open(CACHE).then(function (cache) {
            return cache.match(new URL('offline.html', DASAR).href).then(function (halaman) {
                return halaman || new Response('Tidak ada koneksi internet.', {
                    status: 503,
                    headers: { 'Content-Type': 'text/plain; charset=utf-8' }
                });
            });
        });
    });
}

self.addEventListener('fetch', function (event) {
    const permintaan = event.request;

    // Hanya permintaan GET yang ditangani.
    if (permintaan.method !== 'GET') { return; }

    const url = new URL(permintaan.url);

    // Lintas asal: hanya font Google yang di-cache.
    if (url.origin !== self.location.origin) {
        if (url.hostname === 'fonts.googleapis.com' || url.hostname === 'fonts.gstatic.com') {
            event.respondWith(cacheDulu(permintaan));
        }
        return;
    }

    // PENTING: halaman PHP dan data materi tidak boleh masuk cache.
    if (url.pathname.endsWith('.php') || url.pathname.endsWith('/')) {
        if (permintaan.mode === 'navigate') {
            event.respondWith(jaringanAtauOffline(permintaan));
        }
        return;
    }

    if (JALUR_ASET.indexOf(url.pathname) !== -1) {
        event.respondWith(cacheDulu(permintaan));
        return;
    }

    if (permintaan.mode === 'navigate') {
        event.respondWith(jaringanAtauOffline(permintaan));
    }
});
