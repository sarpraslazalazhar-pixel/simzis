# SIMZIS — Sistem Layanan Terpadu Kemitraan MPZ LAZWAF Al Azhar

Portal operasional internal dan mitra untuk pengelolaan kemitraan **MPZ (Mitra Pengelola Zakat) LAZWAF Al Azhar**, dibangun dengan **CodeIgniter 4**, **Tailwind CSS v4**, **HTMX**, dan **ApexCharts**.

## Fitur Utama

- **Dashboard Overview Real-Time (`/beranda`)**
  - Kartu KPI **Total Penghimpunan**, **Partisipan Aktif**, **Penghimpunan Tertinggi**, **Qurban Kambing/Sapi (Melalui LAZ)**, **Total & Persentase Dana Dikelola LAZ**, serta **Dana Dikembalikan** (*Sudah vs Belum*).
  - Grafik interaktif **ApexCharts v8.10.2** (offline/lokal): **Trend Penghimpunan (Harian/Bulanan)** dengan zoom & ekspor PNG/SVG/CSV, **Komposisi Layanan** (*donut chart*), **Top 3 Penghimpunan** / **Rincian per Jenis Akad**, **Sebaran Penghimpunan per Kategori**, serta panel **Kategori Keaktifan MPZ (`Loyal` / `Momentum` / `Prospek`)**.
  - Menyesuaikan otomatis berdasarkan peran (`Superadmin` / `Admin LAZ`, `Koordinator Regional`, dan `Mitra MPZ`).
- **Alur Transaksi 3 Tahap**
  1. **Penghimpunan (`/penghimpunan/riwayat`)** — popup **`Input Ziswaf`** dengan baris akad dinamis (`ZISWAF`, `Amaliyah Ramadan`, `Amaliyah Qurban`), pemisah titik ribuan otomatis, tanpa input `% LAZ`, serta kompresi otomatis bukti transfer gambar (`JPG`/`PNG`/`WebP`) ke **WebP** (maks. `1600px`).
  2. **Verifikasi Setoran (`/penghimpunan/verifikasi`)** — pratinjau langsung bukti transfer (*inline preview* + *lightbox* gambar / *iframe* PDF), keputusan ringkas **Setuju / Tolak** (tunggal maupun massal).
  3. **Pengembalian Dana (`/pengembalian-dana`)** — antrean dikelompokkan per 1 Unit MPZ, *default* tarif PRD yang fleksibel untuk diubah (*override* + label `Custom`), pencatatan transfer & bukti terenkripsi/terproteksi, serta penguncian transaksi untuk mencegah *double refund*.
- **Manajemen MPZ & Sekolah Al Azhar**
  - **Database MPZ (`/mpz`)**: profil lengkap internal/eksternal, lokasi berjenjang Indonesia (Provinsi → Kota → Kecamatan → Kelurahan offline), ekspor CSV, dan penyimpanan **Rekening Pengembalian** terenkripsi AES (tampil 4 digit terakhir, input angka-saja).
  - **Sekolah Al Azhar (`/sekolah-al-azhar`)**: direktori 235 sekolah jaringan Al Azhar dengan filter, deteksi duplikat otomatis, aksi **Jadikan Mitra** tunggal/massal, dan tautan sumber.
  - **Maps Sebaran MPZ (`/maps`)**: peta interaktif **Leaflet + OpenStreetMap** dengan penanda per kategori/afiliasi dan *highlight* batas provinsi.
- **Autentikasi, RBAC & Tata Kelola Akses**
  - Login username/email, *lockout*, *idle timeout*, wajib ganti kata sandi sementara, dan audit log *append-only* dengan redaksi otomatis field sensitif.
  - 4 peran kanonis (`Superadmin`, `Admin LAZ`, `Koordinator Regional`, `Mitra MPZ`) dengan pengaturan hak akses menu per akun (`Tidak Ada` / `Baca` / `Kelola`) dan pemilih langsung MPZ binaan di **Manajemen Pengguna (`/akses/pengguna`)**.
  - Formulir publik **Gabung MPZ (`/ajukan-akses`)** yang dapat diaktifkan/dinonaktifkan dari **Antrean Onboarding (`/akses/onboarding`)**.
- **Pengalaman Pengguna**
  - Sidebar *collapsible* (mode ikon `72px`, pintasan `Ctrl+B`), navigasi cepat **HTMX**, dropdown pencarian **Tom Select**, dialog konfirmasi **SweetAlert2**, serta **pengingat (badge)** otomatis di sidebar **Data MPZ** (rekening belum diisi) dan **Verifikasi Setoran** (antrean belum diperiksa).

## Kebutuhan Sistem

- **PHP 8.2+** (direkomendasikan PHP 8.3) dengan ekstensi:
  - `intl`, `mbstring`, `json`, `openssl`, `gd` (dengan dukungan WebP untuk kompresi bukti transfer), `mysqli`/`mysqlnd` (database aplikasi), dan `sqlite3` (pengujian PHPUnit).
- **Composer**
- **MySQL / MariaDB** (lokal default: `sistem_mpz`)
- **Node.js & npm** *(opsional, hanya untuk membangun ulang CSS Tailwind v4)*

## Instalasi & Menjalankan Lokal

```bash
# 1. Pasang dependency PHP
composer install

# 2. Siapkan konfigurasi lingkungan
cp env .env
```

Sesuaikan `.env` minimal pada bagian:
- `app.baseURL` (mis. `http://localhost:8080/`)
- `database.default.*` (kredensial MySQL lokal)
- `encryption.key` (wajib diisi agar enkripsi rekening bank berfungsi — jangan pernah commit `.env`)

```bash
# 3. Jalankan migrasi & seeder
php spark migrate
php spark db:seed CoreSeeder
php spark db:seed InternalSchoolSeeder

# 4. Jalankan server lokal (web root otomatis ke folder public/)
php spark serve
```

> **Web root produksi:** arahkan *document root* web server (Nginx/Apache) ke folder **`public/`**, bukan ke root proyek.

### Akun Contoh (Khusus `development` / `testing`)

`CoreSeeder` hanya membuat akun contoh di lingkungan `development` dan `testing` (tidak dibuat di produksi):

| Username | Email | Kata Sandi | Peran |
| --- | --- | --- | --- |
| `superadmin` | `superadmin@lazwaf-alazhar.local` | `password` | Superadmin |
| `admin.laz` | `admin.laz@lazwaf-alazhar.local` | `password` | Admin LAZ |
| `keuangan` | `keuangan@lazwaf-alazhar.local` | `password` | Admin LAZ (Keuangan) |

> **Penting:** segera ganti kata sandi dan jangan gunakan akun contoh di lingkungan produksi.

## Build CSS (Tailwind v4)

Tidak ada *build pipeline* JS — pustaka frontend (`HTMX`, `Tom Select`, `SweetAlert2`, `Leaflet`, `ApexCharts`) disimpan lokal di `public/assets/vendor/`.

```bash
npm install
npm run build:css   # kompilasi resources/css/app.css -> public/assets/css/tailwind.css
```

## Pengujian

Pengujian menggunakan **PHPUnit 10.5** dengan SQLite `:memory:` (tidak menyentuh database lokal/produksi):

```bash
composer test
# atau langsung:
php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result
```

Pemeriksaan sintaks JS:

```bash
node --check public/assets/js/app.js
node --check public/assets/js/collections.js
node --check public/assets/js/dashboard.js
```

## Keamanan Ringkas

- Seluruh form `POST` dilindungi token CSRF (`csrf_field()` + rotasi header `X-CSRF-TOKEN` untuk HTMX).
- Folder `writable/uploads/` tidak dipublikasikan; semua unduhan dan pratinjau bukti transfer melewati controller terotorisasi (`?inline=1` dengan *whitelist* MIME & `X-Content-Type-Options: nosniff`).
- Nomor rekening bank terenkripsi AES via `Services::encrypter()` dan hanya menampilkan 4 digit terakhir.
- File `.env`, `vendor/`, `node_modules/`, log, sesi, dan berkas unggahan dikecualikan dari Git melalui `.gitignore`.

## Dokumentasi Terkait

- [`AGENTS.md`](AGENTS.md) — panduan arsitektur, konvensi kode, dan perintah pengembangan.
- [`DESIGN.md`](DESIGN.md) — arah visual, palet warna, dan komponen UI.
- [`docs/DEVELOPMENT_LOG.md`](docs/DEVELOPMENT_LOG.md) — log kronologis pengembangan.
- [`CHANGELOG.md`](CHANGELOG.md) — ringkasan perubahan yang terlihat pengguna.
- [`PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md`](PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md) — dokumen kebutuhan produk.
