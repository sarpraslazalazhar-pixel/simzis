# DESIGN.md: Portal Kemitraan MPZ Al Azhar

## 1. Arah Desain
- **Gaya:** Clean & minimalist, selaras dengan pola visual 10 gambar sistem di dalam `PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md` (`#02`–`#10`), dengan penyempurnaan pada keterbacaan tabel, filter responsif, dan penghapusan header modal biru berat maupun eksposur kata sandi.
- **Palet Warna:**
  - Sidebar: Navy gelap `#0B192C`, kartu pengguna `#11243D`, highlight aktif `#1D5F8A`.
  - Workspace: Kanvas terang `#F8FAFC`, kartu putih `#FFFFFF`, border halus `#E2E8F0`.
  - Aksen: Venice Blue `#16587B`, Sky `#38BDF8` (KPI kartu 2), Amber `#F59E0B` (KPI kartu 3), Info strip `#EFF8FF` / `#0C4A6E`.
  - Login page (`/login`): Tetap menggunakan scene penuh ilustrasi WebP (`login-illustration.webp`), logo resmi `logo-laz-alazhar.png` di kiri atas, dan kartu Navy `#01193F` berbingkai emas `#D4B454` (halaman mobile & tablet tanpa banner terpotong).

## 2. Komponen Minimalis Utama
- **Sidebar Resmi:** Logo `logo-laz-alazhar.png` dalam pill putih bersih + kotak `Masuk Sebagai` + menu bergrup ikon `18px` + `Keluar Akun`.
- **Tab Segmen (`.seg-tabs` / `.seg-tab`):** Track `#EEF2F6` dengan tab aktif putih; dipakai untuk filter status di `/mpz` dan perpindahan cepat sub-modul (`Master Data`, `Program`, `Tata Kelola Akses`) via HTMX tanpa full reload.
- **Info Strip (`.info-strip`):** Banner biru es lembut berikon `info` untuk catatan kontekstual (enkripsi/SoD rekening, basis poin akad, alur verifikasi tanpa password terbuka).
- **KPI Kartu Beraksen Kiri:** 1 kartu hero Venice Blue + 2 kartu putih bertepi kiri `#38BDF8` dan `#F59E0B` dengan `.dotted-list` dan `.kpi-progress-track`.
- **Sub-panel Formulir (`.form-subpanel`) & Grid Spesifikasi (`.meta-spec-grid`):** Memisahkan blok input dan menampilkan detail profil lembaga secara rapi.
- **Status Badge Pill:** Pill rounded penuh dengan titik indikator kecil `::before` agar status tidak hanya dibedakan lewat warna.
- **Tabel:** Header uppercase `0.7rem` (`#526277`) di atas `#F8FAFC`, kartu tumpuk rapi di `< 960px` tanpa scrollbar horizontal.

## 3. Keamanan & HTMX yang Dijaga
- Zero plaintext password dan rotasi CSRF session (`HtmxCsrfFilter` -> `X-CSRF-TOKEN`) pada setiap POST.
- Transisi shell auth (`/login`, `/logout`, `/aktivasi/*`, `/ajukan-akses`) memakai `hx-boost="false"`.
- Filter `Reset` menarget `#app-main` eksplisit; shortcut `/` memfokuskan pencarian pada frame berikutnya.
