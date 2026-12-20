# Skapsya Note

Penyimpanan link materi ajar milik guru. Gaya sederhana seperti catatan Notion, tapi lebih hidup.
PHP 8 native + MySQL/MariaDB (PDO + prepared statement), CSS & JavaScript tanpa build step, siap di-install sebagai PWA.

- **Tanpa composer, tanpa npm.** Cukup unggah berkas ke cPanel.
- **Panel admin di `/admin`.** Ganti PIN aplikasi dan ganti username/sandi admin — tanpa perlu PIN lama.
- **Kelas X, XI, XII.** Setelah memilih mapel, pilih kelas dulu; setiap kelas punya semester Ganjil/Genap sendiri.
- **Link per pertemuan bebas.** Satu pertemuan boleh punya 1, 2, 5 link — tambah & hapus barisnya sesuka hati.
- **Satu PIN untuk semua pengunjung.** Disimpan sebagai `password_hash`, bukan teks biasa.
- **Kunci otomatis.** 2 menit tanpa interaksi (atau aplikasi ditutup) → PIN diminta lagi.
- **Anti tebak PIN.** Maksimal 5 kali salah per IP, lalu dikunci 15 menit.
- **Data aman dari cache.** Service worker hanya menyimpan aset statis, halaman PHP tidak pernah di-cache.

---

## 1. Pohon folder

```text
mapelnote/
├── .htaccess                  # header keamanan, blokir inc/ & sql/, cache aset
├── .gitignore                 # inc/config.php tidak ikut Git
├── README.md                  # berkas ini
├── index.php                  # beranda: grid mapel + pencarian
├── pin.php                    # halaman PIN (keypad 3x4 + keyboard fisik)
├── setup.php                  # SEKALI PAKAI: membuat PIN pertama (hapus setelah dipakai)
├── mapel.php                  # satu mapel: pilih Kelas X/XI/XII → card Ganjil & Genap
├── materi.php                 # daftar pertemuan per kelas+semester + bottom sheet tambah/ubah
├── admin.php                  # panel admin (/admin): buat akun, masuk, ganti PIN & kredensial
├── offline.html               # halaman ramah saat offline
├── manifest.json              # manifest PWA
├── sw.js                      # service worker (hanya aset statis)
│
├── api/                       # semua endpoint POST, balasan JSON {ok, pesan, data?}
│   ├── mapel_simpan.php       # tambah / ubah mapel
│   ├── mapel_hapus.php        # hapus mapel (materi ikut terhapus)
│   ├── materi_simpan.php      # tambah / ubah materi + seluruh tautannya (tautan[])
│   ├── materi_hapus.php       # hapus materi + tautan, rapikan nomor urut
│   ├── materi_urutan.php      # naik / turun satu langkah
│   ├── pin_cek.php            # periksa PIN (rate limit 5x / 15 menit)
│   └── logout.php             # kunci sekarang (hancurkan sesi)
│
├── inc/                       # di luar akses web (diblokir .htaccess)
│   ├── .htaccess              # Require all denied
│   ├── config.sample.php      # contoh konfigurasi database
│   ├── config.php             # (dibuat saat instalasi — tidak ada di repo)
│   ├── db.php                 # konfigurasi + koneksi PDO tunggal
│   ├── helpers.php            # escape, validasi, kelas, tautan, ikon, potongan HTML
│   ├── csrf.php               # token CSRF untuk semua form & endpoint
│   ├── auth.php               # sesi, PIN, akun admin, rate limit, pelindung halaman
│   ├── header.php             # kerangka atas halaman
│   └── footer.php             # dialog konfirmasi, toast, pemanggilan skrip
│
├── assets/
│   ├── css/
│   │   └── app.css            # seluruh desain (CSS variables, dark mode, mobile-first)
│   ├── js/
│   │   └── app.js             # keypad, bottom sheet, CRUD, pencarian, kunci otomatis, SW
│   └── icons/                 # ikon SVG garis + ikon PWA PNG
│       ├── icon-192.png
│       ├── icon-512.png
│       ├── palet.svg          storyboard.svg   pentool.svg
│       ├── play.svg           kamera.svg      buku.svg
│       ├── buku-logo.svg      gembok.svg       cari.svg
│       ├── tambah.svg         salin.svg        buka.svg
│       ├── edit.svg           hapus.svg        hapus-angka.svg
│       ├── naik.svg           turun.svg        panah-kiri.svg
│       ├── panah-kanan.svg    silang.svg       centang.svg
│       ├── kosong.svg         offline.svg
│
└── sql/
    ├── .htaccess              # Require all denied
    ├── schema.sql             # skema baru: 6 tabel + data contoh
    ├── upgrade-kelas-tautan.sql  # migrasi: kelas X/XI/XII + banyak tautan
    └── upgrade-admin.sql      # migrasi: tabel percobaan_admin (fitur /admin)
```

---

## 2. Kebutuhan server

| Kebutuhan | Keterangan |
|---|---|
| PHP | 8.0 atau lebih baru (diuji pada PHP 8.3) |
| Ekstensi PHP | `pdo_mysql`, `session`, `json`, `mbstring` (semua tersedia standar di cPanel) |
| Database | MySQL 5.7+ / MariaDB 10.2+ |
| Apache | `mod_headers` (opsional, header keamanan ganda) dan `mod_rewrite` (opsional) |
| HTTPS | Wajib untuk PWA (AutoSSL) dan tombol “Salin link” di iOS |

Semua fitur berjalan tanpa composer, npm, atau build step.

---

## 3. Instalasi di cPanel (langkah demi langkah)

### 3.1 Buat database dan user MySQL

1. Masuk cPanel → **MySQL® Databases**.
2. **Create New Database**: misal `mapelnote` → cPanel menambahkan awalan akun, jadi namanya menjadi `namacpanel_mapelnote`. Catat nama lengkapnya.
3. **Add New User**: user `mapel`, sandi kuat (gunakan generator cPanel). Catat user lengkapnya, misal `namacpanel_mapel`.
4. **Add User To Database** → pilih user dan database → **Add** → centang **ALL PRIVILEGES** → **Make Changes**.

### 3.2 Import `sql/schema.sql` lewat phpMyAdmin

1. cPanel → **phpMyAdmin** → pilih database `namacpanel_mapelnote` di panel kiri.
2. Tab **Import** → **Choose File** → pilih `sql/schema.sql` → **Go**.
3. Pastikan muncul pesan sukses dan **6 tabel** terbentuk: `mapel`, `materi`, `tautan`, `pengaturan`, `percobaan_pin`, `percobaan_admin`.
4. Data contoh otomatis terisi: 5 mapel + 7 materi Storyboard (kelas X ada 4 pertemuan, XI 2, XII 1) dan 11 tautan — Pertemuan 1 punya 2 link, Pertemuan 4 punya 3 link. Hapus/ubah bila tidak diperlukan.

> Ingin mulai kosong? Jalankan di tab **SQL**:
> ```sql
> DELETE FROM tautan; DELETE FROM materi; DELETE FROM mapel;
> ```

### 3.2b Sudah pernah memasang versi lama? (migrasi)

Versi lama hanya punya satu link per materi dan belum ada kelas. **Jangan** import ulang `schema.sql` — data akan hilang.

1. **Backup dulu**: phpMyAdmin → tab **Export** → **Go**, simpan berkas `.sql`.
2. Tab **SQL** → tempel isi `sql/upgrade-kelas-tautan.sql` → **Go**.
3. Skrip itu: menambah kolom `materi.kelas` (semua materi lama otomatis **Kelas X**), membuat tabel `tautan`, menyalin `materi.url` lama menjadi satu baris `tautan`, lalu menghapus kolom `materi.url`.
4. Pindahkan materi ke kelas lain bila perlu, misal:
   ```sql
   UPDATE materi SET kelas = 'XI' WHERE id IN (5, 6);
   ```
5. Unggah berkas aplikasi versi baru (PHP/CSS/JS). Fitur `/admin` butuh satu langkah tambahan: jalankan `sql/upgrade-admin.sql` (hanya membuat tabel `percobaan_admin`).
6. Hapus `ganti_pin.php` dan `api/ganti_pin.php` bila masih ada di server — keduanya sudah diganti halaman `/admin`.
7. Naikkan `CACHE` di `sw.js` bila CSS/JS ikut berubah.

### 3.3 Siapkan `inc/config.php`

1. Di komputer, duplikat `inc/config.sample.php` menjadi `inc/config.php`.
2. Isi kredensial dari langkah 3.1:

```php
return [
    'db_host'  => 'localhost',
    'db_port'  => 3306,
    'db_nama'  => 'namacpanel_mapelnote',
    'db_user'  => 'namacpanel_mapel',
    'db_sandi' => 'sandi-dari-cpanel',

    'nama_aplikasi' => 'Skapsya Note',
    'zona_waktu'    => 'Asia/Jakarta',
];
```

3. Jangan mengunggah `config.sample.php` ke folder `inc/` bila tidak perlu (berkas ini tidak berbahaya, tetapi lebih rapi bila hanya `config.php` yang ada). `config.php` **tidak pernah** masuk Git (lihat `.gitignore`).

### 3.4 Unggah berkas

1. cPanel → **File Manager** → masuk ke `public_html` (atau subfolder, misal `public_html/mapelnote`).
2. **Upload** arsip ZIP proyek, lalu **Extract**. Atau unggah semua berkas/folder sekaligus.
3. Pastikan struktur akhirnya:
   ```text
   public_html/index.php
   public_html/pin.php
   public_html/setup.php
   public_html/inc/config.php
   public_html/assets/css/app.css
   … dst.
   ```
4. Periksa permission: folder `755`, berkas `644`. Pastikan `.htaccess` benar-benar terunggah (File Manager → **Settings** → aktifkan *Show Hidden Files*).

### 3.5 Buat PIN aplikasi & akun admin

1. Buka `https://domain-anda.com/setup.php` (atau `https://domain-anda.com/mapelnote/setup.php`).
2. Masukkan PIN **4–6 digit** (PIN seperti `1234`, `1111`, `0000` ditolak karena terlalu mudah ditebak), lalu ulangi.
3. Setelah muncul “PIN berhasil dibuat”, **HAPUS `setup.php`**:
   File Manager → klik kanan `setup.php` → **Delete**.
   Jika tidak dihapus, halaman itu tetap menolak akses, tetapi menghapusnya adalah langkah wajib.
4. Buka `https://domain-anda.com/admin` → form **Buat akun admin**. Masukkan PIN aplikasi yang baru dibuat, tentukan **username admin** (3–32 karakter: huruf, angka, titik, garis bawah, atau strip) dan **sandi** (6–72 karakter; `admin`, `123456`, `password`, `sandi rahasia`, `qwerty` ditolak), lalu ulangi sandinya.
5. Setelah akun admin ada, `/admin` menampilkan panel: ganti **PIN aplikasi**, ganti **username & sandi admin**, dan **keluar**. Ganti PIN di sini tidak meminta PIN lama — cukup login admin.
6. Buka `https://domain-anda.com/pin.php`, masukkan PIN, dan mulai menambah mapel.

### 3.6 Aktifkan HTTPS (wajib untuk PWA)

1. cPanel → **SSL/TLS Status** → **Run AutoSSL** (atau aktifkan **AutoSSL** di bagian atas).
2. Tunggu status domain menjadi *Secured*.
3. cPanel → **Domains** → aktifkan **Force HTTPS Redirect** (atau tambahkan di `.htaccess`):
   ```apache
   <IfModule mod_rewrite.c>
       RewriteEngine On
       RewriteCond %{HTTPS} off
       RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   </IfModule>
   ```
4. Setelah HTTPS aktif, cookie sesi otomatis memakai flag `Secure`, dan PWA bisa dipasang (install).

### 3.7 Perbarui berkas (opsional)

Saat memperbarui CSS/JS: naikkan `CACHE = 'skapsya-note-v4'` di `sw.js` (mis. menjadi `skapsya-note-v5`), lalu unggah ulang. Tautan aset memakai `?v=` otomatis dari `versi_aset()`, jadi pengunjung langsung menerima berkas baru. Pengunjung akan menerima versi baru pada pembukaan berikutnya.

---

## 4. Cara pakai singkat

| Halaman | Fungsi |
|---|---|
| `pin.php` | Masuk dengan PIN. Keypad atau keyboard fisik. Terkunci 15 menit setelah 5 kali salah. |
| `index.php` | Beranda: grid mapel, tombol **+ Tambah mapel**, kolom cari (nama mapel **atau** judul materi), tombol gembok, tautan **Admin**. |
| `mapel.php?id=X` | Tiga kartu **Kelas X / XI / XII** (masing-masing dengan jumlah pertemuan), lalu dua card besar Semester Ganjil/Genap untuk kelas terpilih, bagian “Baru ditambahkan”, serta Ubah/Hapus mapel. |
| `materi.php?mapel=X&kelas=XI&smt=ganjil` | Daftar pertemuan pada kelas + semester itu, segmented control Ganjil/Genap, dan tombol mengambang **+ Tambah**. |
| `/admin` | Panel admin. Tanpa akun: form **Buat akun admin** (butuh PIN aplikasi). Sudah ada akun: form **Masuk admin** (username + sandi), lalu panel ganti PIN aplikasi / ganti kredensial admin / keluar. Terkunci 15 menit setelah 5 kali gagal login. |

**Alur:** beranda → pilih mapel → pilih **Kelas (X/XI/XII)** → pilih **Semester (Ganjil/Genap)** → daftar pertemuan. Setiap kelas punya daftar pertemuannya sendiri, jadi materi kelas X tidak tercampur dengan kelas XI.

**Banyak link per pertemuan:** di lembar **Tambah/Ubah materi** tekan **+ Tambah link** sebanyak yang diperlukan (misal rekaman Drive + slide Canva + lembar kerja Docs). Setiap baris punya tombol hapus; minimal satu link harus terisi dan semuanya harus `http://` atau `https://`. Baris tambahan yang dibiarkan kosong akan diabaikan.

**Urutan materi:** gunakan tombol panah naik/turun pada setiap kartu. Nomor urut selalu dirapikan otomatis (1..N) per kelas + semester setelah menambah, menghapus, atau memindahkan.

**Jenis link terdeteksi otomatis** dari domain: Google Drive, YouTube, Canva, Google Docs/Slides, atau Lainnya — ditampilkan sebagai chip di setiap baris link.

---

## 5. Checklist pengujian

Lakukan di HP (mode incognito agar bersih) dan di desktop.

### PIN & sesi
- [ ] Buka `index.php` tanpa masuk → dialihkan ke `pin.php`.
- [ ] Masukkan PIN **salah** → indikator bergetar, muncul “PIN salah. Sisa N percobaan.”
- [ ] Masukkan **5 kali** PIN salah → muncul “Terlalu banyak percobaan. Coba lagi dalam 15 menit.” dan keypad nonaktif (hitung mundur berjalan). PIN benar pun ditolak selama kunci aktif.
- [ ] Tunggu/bersihkan tabel `percobaan_pin` → PIN **benar** → masuk ke beranda.
- [ ] Ketik PIN dengan **keyboard fisik** → titik terisi dan otomatis submit saat digit lengkap.
- [ ] Tekan tombol **gembok** → kembali ke halaman PIN; tekan tombol *back* browser tidak membuka beranda.
- [ ] **Diamkan 2 menit** tanpa menyentuh layar (tanpa scroll, tanpa ketik) → aplikasi terkunci sendiri dan PIN diminta lagi (“Aplikasi terkunci. Masukkan PIN lagi.”).
- [ ] Pindah ke aplikasi lain **lebih dari 2 menit**, lalu kembali → langsung terkunci. Pindah sebentar (< 2 menit) lalu kembali → tetap terbuka.
- [ ] **Tutup browser/aplikasi** lalu buka lagi → PIN diminta lagi (cookie sesi tanpa masa berlaku).
- [ ] Biarkan tab tersembunyi lama sekali (mis. ganti perangkat/laptop sleep) lalu muat ulang → diminta PIN lagi (pesan “Sesi berakhir…”).
- [ ] Pindah ke aplikasi lain > 5 menit lalu kembali → otomatis terkunci.
- [ ] `setup.php` setelah PIN ada → halaman “Setup sudah selesai”. Hapus berkasnya dari server.

### Mapel
- [ ] Tambah mapel (nama wajib, maks 60 karakter) → card muncul dengan warna & ikon pilihan.
- [ ] Coba nama kosong / 61 karakter → ditolak dengan pesan jelas.
- [ ] Ubah nama/warna/ikon mapel → perubahan langsung terlihat.
- [ ] Hapus mapel → ada konfirmasi; materi dan semua tautan di dalamnya ikut terhapus.
- [ ] Kolom cari: mengetik nama mapel memfilter instan; mengetik judul materi menampilkan mapel terkait dengan label “Cocok: …”.
- [ ] Kata kunci yang tidak ada → “Tidak ada hasil…”.

### Kelas & semester
- [ ] Buka sebuah mapel → muncul **tiga kartu kelas** X, XI, XII dengan jumlah pertemuan masing-masing.
- [ ] Ketuk **XI** → kartu XI tersorot, badge Ganjil/Genap berubah sesuai data kelas XI.
- [ ] Card **Ganjil** membuka `materi.php?mapel=…&kelas=XI&smt=ganjil`; card **Genap** membuka `smt=genap`.
- [ ] Tambah materi di kelas XI → tidak muncul di daftar kelas X (dan sebaliknya).
- [ ] Naik/turun urutan di kelas XI → urutan kelas X tidak berubah.
- [ ] Muat ulang halaman → kelas yang terakhir dibuka tetap terpilih (lewat URL).

### Materi
- [ ] Tombol **+ Tambah** membuka bottom sheet; judul otomatis “Pertemuan N” (N = jumlah pertemuan kelas + semester itu + 1).
- [ ] Simpan dengan deskripsi **kosong** → tersimpan tanpa paragraf deskripsi (kolom `deskripsi` = NULL).
- [ ] Link `javascript:alert(1)`, `ftp://…`, atau `contoh.id/x` → ditolak “Link tidak valid…”.
- [ ] Link `https://…` → tersimpan; chip jenis link sesuai domain (Drive/YouTube/Canva/Docs).
- [ ] Tekan **+ Tambah link** beberapa kali → menambah baris kosong; tombol **×** menghapus baris, dan baris terakhir tidak bisa dihapus.
- [ ] Isi 1 pertemuan dengan **5 link** (Drive, YouTube, Canva, Docs, PDF sekolah) → semuanya tampil sebagai daftar, masing-masing dengan chip domain sendiri.
- [ ] Kosongkan semua baris link → muncul “Isi minimal satu link materi.” dan form tidak terkirim.
- [ ] Isi satu baris dengan teks sembarang → muncul peringatan link harus diawali `http://`/`https://`, baris itu ditandai merah.
- [ ] Biarkan satu baris tambahan kosong lalu simpan → hanya link yang terisi yang tersimpan.
- [ ] **Ubah** materi → semua link lama muncul di baris isian; hapus satu baris lalu simpan → link itu hilang, sisanya tetap berurutan.
- [ ] Tombol **Buka link** di setiap baris membuka tab baru (`rel="noopener noreferrer"`).
- [ ] Tombol **Salin link** di setiap baris → toast “Link disalin”.
- [ ] **Ubah** materi lalu kosongkan deskripsi → deskripsi hilang dari kartu.
- [ ] **Hapus** materi → konfirmasi dulu, lalu nomor urut dirapikan.
- [ ] Tombol **naik/turun** mengubah urutan; tombol nonaktif di posisi teratas/terbawah.
- [ ] Tampilan materi kosong menampilkan ilustrasi + “Belum ada materi. Ketuk + Tambah untuk mulai.”

### Keamanan & data
- [ ] Buka `inc/config.php` dan `sql/schema.sql` lewat browser → **403 Forbidden**.
- [ ] Kirim POST API tanpa token CSRF (mis. lewat DevTools/curl) → ditolak “Sesi kedaluwarsa…”.
- [ ] Kirim GET ke `api/mapel_hapus.php` → 405 “Metode tidak diizinkan”.
- [ ] `/admin` sebelum akun admin dibuat → form **Buat akun admin**; PIN aplikasi salah → ditolak; sandi terlalu pendek/terlalu mudah → ditolak; konfirmasi sandi beda → ditolak.
- [ ] Setelah akun dibuat → panel admin tampil; **ganti PIN** dari panel → PIN baru berlaku di `pin.php`, PIN lama tidak (tanpa diminta PIN lama).
- [ ] **Ganti kredensial admin** dengan sandi sekarang salah → ditolak; dengan benar → username/sandi baru berlaku, yang lama tidak.
- [ ] **Keluar** dari admin → form masuk tampil; salah sandi 5 kali → “Terlalu banyak percobaan login admin. Coba lagi dalam 15 menit.” dan sandi benar pun ditolak.
- [ ] `ganti_pin.php` (versi lama) sudah tidak ada di server → 404/403.
- [ ] Judul materi berisi `<script>` → tampil sebagai teks (tidak dieksekusi).

### PWA & offline
- [ ] Kunjungi lewat **HTTPS**, lalu menu browser → **Tambahkan ke layar utama** / **Install app**; ikon dan nama “Skapsya” / “Skapsya Note” benar.
- [ ] Buka aplikasi dari layar utama → tampil tanpa address bar (standalone), tetap meminta PIN.
- [ ] Di DevTools → **Application → Service Workers**: status *activated*.
- [ ] Di DevTools → **Application → Cache Storage**: hanya berisi `app.css`, `app.js`, ikon, `manifest.json`, `offline.html` — **tidak ada** berkas `.php`/data materi.
- [ ] Aktifkan **Offline** di DevTools lalu muat ulang halaman → muncul `offline.html` yang ramah, bukan halaman error browser.
- [ ] Kembalikan online → “Coba lagi” memuat beranda normal.

### Tampilan
- [ ] Uji lebar 320px, 390px, 768px, dan 1280px: tidak ada scroll horizontal, kartu mapel menjadi 3–4 kolom di desktop.
- [ ] Coba mode gelap sistem → warna tetap terbaca.
- [ ] Aktifkan *Reduce motion* di OS → animasi tidak mengganggu.
- [ ] Navigasi keyboard: Tab melewati kolom cari → kartu → tombol; fokus terlihat jelas.

---

## 6. Catatan teknis

### Struktur data
```text
mapel (1) ──< materi (banyak) ──< tautan (banyak)
                │
                └── kelas: X | XI | XII, semester: ganjil | genap, urutan: 1..N per kelas+semester
```
- `materi.kelas` bertipe `ENUM('X','XI','XII')`, default `X` agar data lama aman.
- `tautan` menyimpan URL (maks 500 karakter) + `urutan`; tidak ada batas jumlah per materi.
- Saat menyimpan materi, daftar link diganti seluruhnya (hapus lalu tulis ulang) di dalam satu transaksi, jadi urutannya selalu 1..N.
- Menghapus materi atau mapel juga menghapus turunannya (foreign key `ON DELETE CASCADE` + penghapusan eksplisit di API agar tetap aman bila foreign key dimatikan).

### Sesi dan PIN
- `session.cookie_lifetime = 0` (cookie sesi hilang saat browser ditutup), idle sesi server 30 menit (`SESI_IDLE_DETIK`).
- **Kunci otomatis di sisi klien:** 2 menit tanpa interaksi (sentuh, ketik, gulir, gerak kursor) → halaman diarahkan ke `pin.php?keluar=1` yang menghancurkan sesi. Timer berjalan juga saat tab tersembunyi, jadi kembali setelah >2 menit langsung terkunci.
- Halaman PIN, setup, dan panel admin dikecualikan dari kunci otomatis karena sudah punya kunci sendiri (panel admin: login + idle 15 menit).
- Membuka **tab baru** tidak mengunci apa pun selama sesi masih aktif; kunci murni ditentukan oleh 2 menit tanpa interaksi.
- Cookie `HttpOnly`, `SameSite=Strict`, dan `Secure` otomatis saat HTTPS.
- `session_regenerate_id(true)` setiap login PIN, login admin, dan ganti kredensial (mencegah session fixation).
- PIN disimpan di tabel `pengaturan` (`pin_hash` = hasil `password_hash`, `pin_panjang` = 4–6).
- Akun admin disimpan di tabel `pengaturan` (`admin_user` huruf kecil, `admin_sandi` = `password_hash`); perbandingan username memakai `hash_equals`, dan login admin punya kunci sendiri 5 kali salah / 15 menit di tabel `percobaan_admin`.
- Rate limit: tabel `percobaan_pin` menyimpan IP + waktu. 5 kegagalan dalam 15 menit → kunci 15 menit. Catatan lebih dari 1 hari dibersihkan otomatis.

### Keamanan
- Semua output di-escape dengan `htmlspecialchars(ENT_QUOTES)`.
- Semua query memakai PDO prepared statement; input divalidasi & dibatasi panjangnya di server.
- Hanya skema `http`/`https` yang diterima untuk link; atribut `target="_blank"` selalu berpasangan dengan `rel="noopener noreferrer"`.
- Header: `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, dan CSP (`script-src 'self'`, tanpa skrip inline).
- `inc/` dan `sql/` diblokir lewat `.htaccess` folder + aturan rewrite di root.

### Service worker
- Precache: `offline.html`, `manifest.json`, `app.css`, `app.js`, `icon-192.png`, `icon-512.png`, `offline.svg`.
- Strategi: *stale-while-revalidate* untuk aset statis, *network-only* untuk semua `.php`, dan `offline.html` sebagai cadangan navigasi.
- Font Google ikut di-cache saat pertama kali dimuat agar tampilan tetap rapi ketika offline.

### Kustomisasi cepat
| Ingin mengubah | Sunting |
|---|---|
| Warna aksen indigo/teal | `assets/css/app.css` bagian `:root` (`--indigo`, `--teal`) |
| Palet pastel mapel | fungsi `palet_warna()` di `inc/helpers.php` (6 entri hex) |
| Ikon mapel | tambah berkas SVG baru di `assets/icons/`, daftarkan di `ikon_tersedia()` |
| Daftar kelas (X/XI/XII) | fungsi `kelas_tersedia()` di `inc/helpers.php` **dan** `ENUM` di `sql/schema.sql` |
| Batas PIN salah / durasi kunci | konstanta `PIN_MAKS_SALAH`, `PIN_JENDELA_DETIK` di `inc/auth.php` |
| Batas login admin salah / sesi admin | konstanta `ADMIN_MAKS_SALAH`, `ADMIN_JENDELA_DETIK`, `ADMIN_IDLE_DETIK` di `inc/auth.php` |
| Batas idle sesi | konstanta `SESI_IDLE_DETIK` di `inc/auth.php` |
| Kunci otomatis 2 menit | konstanta `BATAS_IDLE` di `assets/js/app.js` (satuan milidetik) |
| Nama aplikasi | `nama_aplikasi` di `inc/config.php` **dan** `name`/`short_name` di `manifest.json`; judul tiap halaman diambil dari `inc/header.php` & `pin.php`, teks `offline.html` |

---

## 7. Pemecahan masalah

| Gejala | Penyebab & solusi |
|---|---|
| “Konfigurasi database belum ada.” | `inc/config.php` belum dibuat/diunggah. Salin dari `config.sample.php`. |
| “Tidak dapat terhubung ke database.” | Cek `db_nama`/`db_user` (harus lengkap dengan awalan akun cPanel), sandi, dan bahwa user sudah ditambahkan ke database dengan ALL PRIVILEGES. |
| Halaman putih tanpa pesan | Aktifkan `display_errors` sementara di `php.ini` cPanel, atau periksa **Errors** di cPanel. Detail error juga ditulis ke `error_log`. |
| PWA tidak bisa di-install | Pastikan HTTPS aktif (AutoSSL) dan `manifest.json` terbuka tanpa error 403/404. |
| Aset lama masih muncul setelah update | Naikkan versi `CACHE` di `sw.js`, lalu *hard reload*. Tautan `<link>`/`<script>` sekarang memakai `?v=<waktu ubah berkas>` (`versi_aset()`) sehingga versi baru langsung dipakai. |
| Kunci 2 menit tidak jalan | Browser masih memakai `app.js` lama. Buka **DevTools → Console**; kalau TIDAK muncul `[Skapsya Note] Kunci otomatis aktif: 120 detik tanpa interaksi.` berarti berkas `assets/js/app.js` belum terunggah/tertimpa. Pastikan juga Anda tidak sedang di halaman PIN atau panel `/admin` (keduanya memang tidak auto-kunci). |
| PIN lupa | Buka phpMyAdmin → tabel `pengaturan` → hapus baris `pin_hash` dan `pin_panjang` → unggah ulang `setup.php` → buat PIN baru → **hapus lagi** `setup.php`. |
| Terkunci 15 menit karena salah PIN | Tunggu 15 menit, atau hapus baris di tabel `percobaan_pin` lewat phpMyAdmin. |
| Lupa sandi admin | `/admin` tetap bisa dibuka. Buka phpMyAdmin → tabel `pengaturan` → hapus baris `admin_user` dan `admin_sandi` → `/admin` kembali menampilkan form **Buat akun admin** (butuh PIN aplikasi). |
| Terkunci karena salah login admin | Tunggu 15 menit, atau hapus baris di tabel `percobaan_admin`. |
| `/admin` tampil 404 | `mod_rewrite` tidak aktif atau `.htaccess` tidak terunggah. Buka langsung `admin.php` — hasilnya sama, atau aktifkan `mod_rewrite`. |
| `Table 'percobaan_admin' doesn't exist` | Server lama belum dimigrasi. Jalankan `sql/upgrade-admin.sql`. |
| `Duplicate column name 'kelas'` saat import | Skrip migrasi dijalankan dua kali. Cek phpMyAdmin: bila kolom `kelas` dan tabel `tautan` sudah ada, migrasi sudah selesai — tidak perlu dijalankan lagi. |
| `Unknown column 'url' in ...` setelah update | Data lama belum dimigrasi. Jalankan `sql/upgrade-kelas-tautan.sql` (setelah backup). |
| Daftar materi kosong padahal ada isinya | Materi lama masuk ke **Kelas X**. Pindahkan dengan `UPDATE materi SET kelas = 'XI' WHERE …;` atau buka kelas yang benar dari halaman mapel. |
