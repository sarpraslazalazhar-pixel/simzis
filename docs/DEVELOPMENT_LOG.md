# Log Pengembangan

Catatan kronologis pekerjaan pada Sistem Layanan MPZ. Entri terbaru di atas. Setiap perubahan wajib menambah entri dengan format: ringkasan, file yang disentuh, verifikasi yang dijalankan, dan catatan risiko/batas.

## 2026-12-30 — Tambah runner migrasi sementara `public/run.php`

- Menambahkan script mandiri `public/run.php` untuk memeriksa status dan menjalankan migrasi CodeIgniter 4 (`MigrationRunner::latest()`) lewat browser (untuk hosting tanpa SSH) maupun CLI (`php public/run.php [status|migrate|delete]`).
- Dilengkapi proteksi kunci akses (`MIGRATE_RUNNER_KEY` di `.env` atau kunci acak bawaan di dalam file), redirect setelah `?key=`, sesi cookie `HttpOnly` + `SameSite=Strict`, CSRF token per sesi, header `noindex, nofollow` & `no-store`, serta tombol/perintah **Hapus File `run.php`** (`unlink(__FILE__)`).
- Script ini tidak dirujuk oleh route, layout, maupun file aplikasi mana pun sehingga aman dihapus kapan saja setelah migrasi selesai.
- Verifikasi: `php -l public/run.php` (0 error) dan `php public/run.php status` (`Environment: development`, `Database: sistem_mpz (MySQLi)`, `Sudah jalan: 26 | Pending: 0`, exit 0).
- Catatan: kunci akses tidak dicatat di dokumen ini. Segera hapus `public/run.php` setelah migrasi di server selesai.

## 2026-12-30 — Perbaikan penghapusan Data Regional & tampilan kolom Sekolah

- **Akar masalah:** 8 dari 9 regional di `/master/regional` tidak bisa dihapus meski sebagian besar menampilkan `0 Unit MPZ` dan `0 Koordinator`:
  - `WIL-0001` & `WIL-0002` tertahan oleh unit MPZ yang sudah di-*soft-delete* (`mpz_units.deleted_at IS NOT NULL`) dan riwayat `region_memberships` yang sudah ditutup (`valid_to` terisi, FK `RESTRICT`).
  - `REG-PUSAT`, `REG-DIY`, `REG-JATIM`, `REG-SUMBAR`, `REG-SULSEL` tertahan oleh `internal_schools.region_id` (FK `ON DELETE SET NULL`) sementara jumlah sekolah tidak tampil di tabel.
  - `invitations.scope_region_id` (FK `RESTRICT`) belum diperiksa sebelum hapus sehingga berisiko memicu error FK 500.
- **Perbaikan backend (`app/Controllers/RegionController.php`):**
  - `index()` menambahkan hitungan `school_count` per regional via query terkelompok (aman dari perkalian silang JOIN) dan meneruskan flag `canReadSchools`.
  - `delete()` hanya memblokir hapus bila masih ada **unit MPZ aktif**, **keanggotaan `region_memberships` aktif** (`valid_to IS NULL` atau `> hari ini` pada unit non-deleted), **penugasan koordinator** (`user_role_assignments`, aktif maupun riwayat), atau **undangan koordinator** (`invitations`, aktif maupun riwayat), serta menyusun pesan error spesifik berisi jenis dan jumlah relasi penghambat.
  - Untuk regional tanpa penghambat di atas, `delete()` berjalan dalam transaksi (`transBegin/Commit/Rollback`): melepas `internal_schools.region_id`, `mpz_units.region_id` (unit soft-deleted), `mpz_groups.region_id`, dan `onboarding_requests.proposed_region_id` menjadi `NULL`, menghapus sisa `region_memberships` yang sudah tertutup/milik unit terhapus, lalu mencatat ringkasan jumlah relasi yang dilepas/dibersihkan di `audit_events` (`REGION_DELETE`).
- **Perbaikan UI (`app/Views/master/regions.php`):**
  - Menambahkan kolom **`Sekolah`** (tautan ke `/sekolah-al-azhar?region_id={id}` bagi pengguna berizin `schools.read`) di antara `Unit MPZ` dan `Koordinator`.
  - Memperbarui dialog konfirmasi hapus (`data-confirm`) untuk memperingatkan jumlah data sekolah yang akan dilepas dari regional saat `school_count > 0`.
- **Pengujian (`tests/feature/CoreMasterCrudTest.php`):**
  - Menambahkan `testDeleteRegionAllowsArchivedMembershipsAndDetachesSchoolsButBlocksCoordinatorAndInvitation()`.
- Verifikasi:
  - `php -l` pada `RegionController.php`, `regions.php`, dan `CoreMasterCrudTest.php` (`0 error`).
  - Uji kelas CSS Tailwind (`bg-slate-100`, `hover:bg-blue-100`, `hover:text-royal-blue` tersedia di `public/assets/css/tailwind.css`).
  - Uji baca & simulasi transaksi *rollback* MySQL terhadap seluruh 9 regional (`WIL-0001`, `WIL-0002`, dan 5 regional bersekolah dapat dihapus tanpa error FK; `REG-JATENG` tetap diblokir karena `1 penugasan koordinator aktif`).
- Catatan: PHPUnit belum dapat dijalankan secara lokal karena `vendor/` masih `--no-dev`. Tidak ada perubahan pada file JS/CSS sehingga versi aset tidak berubah.

## 2026-12-30 — Master Data Layanan dinamis, relasi many-to-many Akad, sinkronisasi Campaign Al Azhar Peduli & pilihan Campaign per baris akad

- **Migrasi, Model & Seeder (`app/Database/Migrations/2026-12-30-000026_CreateDynamicServicesAndCampaignSync.php`, `app/Models/{ServiceModel,CampaignModel}.php`, `app/Database/Seeds/CoreSeeder.php`):**
  - Memperluas tabel `services` dengan `segment_type` (`REGULAR` | `MOMENTUM`) dan `is_system` (`1` untuk 3 layanan inti `ZISWAF`, `RAMADAN`, `QURBAN`; menstandarkan nama `ZISWAF`).
  - Menambahkan tabel pivot *many-to-many* **`service_akad_items`** (`service_id`, `akad_item_id`) dengan backfill otomatis dari `akad_items.service_code` (18 tautan awal: 7 `ZISWAF`, 9 `RAMADAN`, 2 `QURBAN`).
  - Memperluas tabel `campaigns` dengan metadata sinkronisasi portal (`source`, `external_id`, `external_slug`, `external_url`, `external_category`, `last_synced_at`), menambahkan `deposit_lines.campaign_id` (FK `SET NULL`), membersihkan 3 campaign dummy lama yang belum terpakai (`CMP-ZISWAF-2026`, `CMP-RAMADAN-1447`, `CMP-KEMANUSIAAN`), serta menambahkan izin `services.read` & `services.manage` pada peran `super_admin` dan `admin_laz`.
- **Modul Terpisah `Data Layanan` (`/master/layanan`) & Perapihan `Data Akad` (`/master/akad`):**
  - Menambahkan `app/Controllers/ServiceController.php`, `app/Views/master/services.php`, route `master/layanan*` (`app/Config/Routes.php`), modul permission `layanan` (`app/Libraries/PermissionCatalog.php`), dan item menu sidebar **`Data Layanan`** di atas **`Data Akad`** (`app/Controllers/BaseController.php`).
  - Mendukung CRUD penuh layanan (Tambah, Edit, Aktifkan/Nonaktifkan, Hapus dengan *delete guard* layanan inti/terpakai), pengaturan `Kelompok Layanan` (`Reguler (Loyal)` vs `Momentum (Musiman)`), dan dialog **`Kelola Akad`** (*checklist* searchable dengan guardrail `ZAKAT_FITRAH` khusus `RAMADAN`).
  - Memperbarui `app/Controllers/AkadController.php` & `app/Views/master/akad.php` menjadi **`Data Akad`** dengan tab filter layanan dinamis dari tabel `services` dan *checkbox* multi-layanan per akad (tetap mempertahankan tab **Katalog Qurban**, **Kalender Hijriah**, dan pengingat H-7 **Sidang Isbat**).
  - Memperbarui `app/Libraries/CollectionPolicy.php` (`allServices()`, `serviceLabels()`, `serviceLabel()`, `serviceSegmentMap()`, `items()`, `itemsGrouped()`) serta `app/Libraries/HijriCalendar.php` agar 3 layanan inti tetap mengikuti aturan musim Hijriah Kemenag RI sedangkan layanan tambahan baru aktif sepanjang tahun selama berstatus Aktif.
- **Sinkronisasi `Data Campaign` dari `donasi.alazharpeduli.or.id` (`app/Libraries/AlAzharPeduliCampaignSyncService.php`, `app/Controllers/CampaignController.php`, `app/Views/master/campaigns.php`):**
  - Menambahkan `AlAzharPeduliCampaignSyncService` dan route `POST master/campaign/sinkronkan` untuk menarik campaign aktif dari endpoint JSON publik `/api/public/donasi/?page={n}&kategori=0` dengan *upsert* aman (`external_id`/`external_slug`), *auto-suggest* awal `service_code`/`akad_group`, tanpa menimpa pengaturan lokal admin saat sinkronisasi ulang, serta tetap mendukung campaign manual lokal.
  - Merapikan kartu **Data Campaign** agar fokus pada daftar master campaign (sumber/link portal, dropdown tunggal **Khusus Layanan** dinamis dari tabel `services`, pilar/akad, status, dan **Realisasi MPZ** yang dihitung per baris akad `deposit_lines.campaign_id`).
- **Pilihan Campaign Per Baris Akad & Dashboard Dinamis (`app/Controllers/{DepositController,RefundController,DashboardController}.php`, `app/Libraries/DepositService.php`, `app/Views/collections/{_form_fields,history,detail}.php`, `app/Views/refunds/{unit,batch_detail}.php`, `app/Views/dashboard/index.php`, `public/assets/js/{collections,dashboard,app}.js`):**
  - Menghapus dropdown duplikat Campaign di header form setoran dan mengganti kotak ketik bebas `Campaign (Opsional)` di tiap baris akad menjadi dropdown Campaign yang otomatis tersaring sesuai Layanan terpilih + validasi server di `DepositService::save()`.
  - Menampilkan badge Campaign per baris akad pada Detail Setoran, Riwayat Transaksi (termasuk filter `campaign_id` berbasis baris), dan Pengembalian Dana.
  - Menjadikan filter Layanan, kartu **Dana Dikelola LAZ**, grafik **Komposisi Layanan**, dan segmentasi **Keaktifan MPZ (`Loyal` / `Momentum` / `Prospek`)** di Dashboard dinamis membaca tabel `services` dan `segment_type`.
- **Aset & Pengujian (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `tests/feature/CoreMasterCrudTest.php`, `tests/unit/CampaignSyncTest.php`):**
  - Sinkronisasi versi aset `tailwind.css?v=4.15`, `app.js?v=9.15`, `collections.js?v=7`, `dashboard.js?v=4`, `data-asset-ver`/`APP_ASSET_VERSION = '4.15-9.15-7-4'`.
  - Memperbarui `CoreMasterCrudTest` dan menambahkan `CampaignSyncTest`.
- Verifikasi:
  - `php spark migrate` (`2026-12-30-000026_CreateDynamicServicesAndCampaignSync` exit 0) & `php spark db:seed CoreSeeder` (exit 0).
  - `npm run build:css` (Tailwind v4.3.5, 1s, 0 error), `node --check` (`collections.js`, `dashboard.js`, `app.js` — 0 error), `php -l` pada seluruh 31 file PHP diubah/dibuat (`0 error`), dan `php spark routes`.
  - Smoke test CLI `CollectionPolicy`, `HijriCalendar` (layanan baru diizinkan sepanjang tahun, `RAMADAN`/`QURBAN` tetap terkunci musim), uji sinkronisasi langsung ke `https://donasi.alazharpeduli.or.id` (`11` campaign aktif berhasil ditarik, uji sinkronisasi ulang ke-2 idempoten dan mempertahankan perubahan `service_code` lokal), serta perbaikan & verifikasi query subquery `EXISTS`/`NOT EXISTS` (`deposits.id` → alias `d.id`) pada `CampaignController::index()` dan `DepositController::listing()`.
- Catatan: PHPUnit belum dapat dijalankan secara lokal karena `vendor/` masih `--no-dev`. Silakan lakukan *hard refresh* (`Ctrl + Shift + R`) di browser agar aset `v4.15 / collections.js?v=7 / dashboard.js?v=4` termuat.

## 2026-12-30 — Pengingat otomatis H-7 Sidang Isbat & pembatasan khusus 3 bulan Isbat

- **Helper Pengingat Sidang Isbat (`app/Libraries/HijriCalendar.php`):**
  - Menambahkan konstanta `ISBAT_MONTHS = [9, 10, 12]` (Ramadan, Syawal, Dzulhijjah) serta `upcomingIsbatReminder(?string $isoDate = null, int $daysAhead = 7)` yang mendeteksi bulan Sidang Isbat terdekat pada jendela **H-7 s.d. H+1** bila belum dikonfirmasi di tabel `hijri_overrides`.
- **Pembatasan 3 bulan Sidang Isbat (`app/Controllers/AkadController.php`, `app/Views/master/akad.php`):**
  - Membatasi validasi `saveHijriOverride()` dan dropdown **Bulan Sidang Isbat** pada dialog `add-hijri-dialog` khusus ke **Ramadan (9)**, **Syawal (10)**, dan **Dzulhijjah (12)**, dengan prefill otomatis tahun, bulan, dan tanggal perkiraan MABIMS dari pengingat aktif.
- **Banner Pengingat H-7 (`app/Controllers/DashboardController.php`, `app/Views/dashboard/index.php`, `app/Views/master/akad.php`):**
  - Menampilkan banner peringatan kuning **`Menjelang Sidang Isbat 1 <Bulan> <Tahun> H`** beserta tanggal perkiraan MABIMS dan tombol **`Konfirmasi Tanggal`** di Dashboard (khusus pengguna berizin `akad.manage`) serta halaman `Data Akad` / tab `Kalender Hijriah`. Pengingat otomatis hilang begitu Admin menyimpan konfirmasi tanggal resmi.
- **Pengujian (`tests/unit/HijriCalendarTest.php`):**
  - Menambahkan `testUpcomingIsbatReminderWindowAndConfirmation()` (uji H-8, H-7 Ramadan, konfirmasi DB menghilangkan banner, Syawal, Dzulhijjah, dan Dzulqa'dah non-Isbat).
- Verifikasi:
  - `php -l` pada 6 file PHP diubah (`LINT_ERRORS=0`).
  - Smoke test CLI `HijriCalendar::upcomingIsbatReminder()` (H-8=`null`, H-7 Ramadan=`1 Ramadan 1448 H`, pasca konfirmasi=`null`, Syawal=`1 Syawal 1448 H`, Dzulqa'dah=`null`, Dzulhijjah=`1 Dzulhijjah 1448 H`, hari ini `2026-12-30`=`null`).
- Catatan: PHPUnit belum dapat dijalankan secara lokal karena `vendor/` masih `--no-dev`.

## 2026-12-30 — Upgrade engine Kalender Hijriah ke MABIMS (1300–1630 H) & Koreksi Sidang Isbat berbasis DB

- **Migrasi & Model (`app/Database/Migrations/2026-12-30-000025_CreateHijriOverridesTable.php`, `app/Models/HijriOverrideModel.php`):**
  - Menambahkan tabel `hijri_overrides` (`hijri_year`, `hijri_month`, `start_date`, `source_note`, `updated_by`, timestamps, unique key `(hijri_year, hijri_month)`) untuk menyimpan koreksi tanggal 1 bulan Hijriah dari hasil Sidang Isbat tanpa mengubah kode.
- **Engine MABIMS Offline PHP & JS (`app/Libraries/HijriCalendar.php`, `public/assets/js/collections.js`):**
  - Mengganti fallback *Umm al-Qura* dengan bitmask hisab kriteria **MABIMS Kemenag RI** (993 karakter hex untuk 3.971 bulan / 1300–1630 H / 1882–2203 M) yang dipakai SIHAT Kemenag, memakai indeks hari integer UTC (`BASE_DAY = -31825` untuk `1882-11-13`) agar identik antara PHP dan JavaScript tanpa selisih zona waktu/DST.
  - Menanamkan riwayat Sidang Isbat resmi `1436–1446 H` serta Kalender Hijriah Indonesia resmi `1447–1448 H` (mengoreksi `1 Dzulqa'dah 1449 H` dari `2028-03-27` menjadi `2028-03-28`).
  - Memasang pengaman clamp `±2 hari` terhadap hisab MABIMS dan propagasi maju/mundur agar panjang setiap bulan selalu 29 atau 30 hari; lapisan prioritas override: `ISBAT_HISTORY` < `KEMENAG_OFFICIAL` < `hijri_overrides` (DB).
  - Menambahkan helper `baseStartDate()`, `monthStartDate()`, `monthLength()`, `yearSeasonSummary()`, `dbOverrides()`, `setOverrides()`, dan `resetCache()`.
- **UI & CRUD Koreksi Sidang Isbat (`app/Config/Routes.php`, `app/Controllers/AkadController.php`, `app/Views/master/akad.php`):**
  - Menambahkan route `POST master/akad/hijri` (`saveHijriOverride`) dan `POST master/akad/hijri/(:num)/hapus` (`deleteHijriOverride`) dengan filter `permission:akad.manage` serta audit event `HIJRI_OVERRIDE_SAVE` / `HIJRI_OVERRIDE_DELETE`.
  - Menambahkan tab **`Kalender Hijriah`** (`/master/akad?tab=hijri`) menampilkan ringkasan jadwal musim layanan per tahun Hijriah (tahun kini ± sekitar + 10 tahun ke depan), daftar koreksi DB, serta modal tambah/perbarui koreksi Sidang Isbat.
- **Aset & Pengujian (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`, `tests/unit/HijriCalendarTest.php`):**
  - Menyinkronkan versi aset ke `tailwind.css?v=4.14`, `collections.js?v=6`, `data-asset-ver`/`APP_ASSET_VERSION = '4.14-9.14-6-3'`.
  - Memperluas `HijriCalendarTest` untuk menguji basis `1300-1`, tanggal resmi `1447–1448 H`, koreksi `1449-11` (`2028-03-28`), proyeksi 10 tahun ke depan `1458-9` (`2036-10-21`), pergeseran override dinamis, dan batas clamp `±2 hari`.
- Verifikasi:
  - `php spark migrate` (berhasil menjalankan `2026-12-30-000025_CreateHijriOverridesTable`).
  - `php spark routes | Select-String 'master/akad'` (route `hijri` aktif dengan `csrf auth permission:akad.manage`).
  - `npm run build:css` (Tailwind v4.3.5, 1s, 0 error).
  - `node --check public/assets/js/collections.js` & `app.js` (0 error).
  - `php -l` pada 10 file PHP yang dibuat/diubah (`LINT_ERRORS=0`).
  - Uji silang PHP vs JS engine MABIMS pada 19 tanggal (1882–2036) + uji override & clamp (`BASE_DAY_CHECK=OK`, `HEX_LEN=993`, `OV_SHIFT=2028-01-29 | len8=30 | len9=29 | src=db`, `OV_CLAMP=2028-01-28`, seluruh hasil PHP dan JS identik).
- Catatan: PHPUnit belum dapat dijalankan secara lokal karena `vendor/` masih `--no-dev`.

## 2026-12-29 — Pemisahan Akad ZISWAF vs Amaliyah Ramadan & sinkronisasi Kalender Hijriah Kemenag RI

- **Kalender Hijriah Pemerintah (`app/Libraries/HijriCalendar.php`):**
  - Menambahkan library tunggal penentu tanggal Hijriah dan musim layanan berdasarkan ketetapan resmi Kemenag RI (Sidang Isbat / Kalender Hijriah Indonesia 1446–1449 H / 2025–2028) dengan fallback `IntlCalendar` (`id_ID@calendar=islamic-umalqura`, zona `Asia/Jakarta`, via `setTime()` millisecond) dan fallback tabular bila `ext-intl` tidak tersedia.
  - Aturan musim layanan: bulan **Ramadan** (9) → `RAMADAN` (`allowed`: `RAMADAN`, `ZISWAF`), bulan **Dzulqa'dah–Dzulhijjah** (11–12) → `QURBAN` (`allowed`: `QURBAN`, `ZISWAF`), bulan lainnya → `ZISWAF` saja (tanpa `Zakat Fitrah` & `Fidyah`).
- **Master Data Akad / Layanan (`app/Controllers/AkadController.php`, `app/Views/master/akad.php`):**
  - Memperjelas label cakupan layanan (`ZISWAF & Amaliyah Ramadan`, `Khusus ZISWAF`, `Khusus Amaliyah Ramadan`, `Khusus Amaliyah Qurban`).
  - Menambahkan banner **Kalender Hijriah Pemerintah** hari ini dan badge `Bulan Ini` beserta jendela Hijriah pada 3 kartu **Status Layanan Aktif**.
  - Menambahkan tab tampilan **`Semua Akad`**, **`ZISWAF`** (tanpa Zakat Fitrah & Fidyah), **`Amaliyah Ramadan`** (termasuk Zakat Fitrah & Fidyah), **`Amaliyah Qurban`**, dan **`Katalog Qurban`**, plus badge warna per cakupan layanan dan catatan pemisah yang jelas.
  - Guardrail server di `store()` & `update()`: menolak memindahkan `ZAKAT_FITRAH` ke luar layanan `RAMADAN`.
- **Penghimpunan / Input Setoran (`app/Controllers/DepositController.php`, `app/Libraries/DepositService.php`, `app/Views/collections/_form_fields.php`, `public/assets/js/collections.js`):**
  - **Perbaikan bug:** memulihkan definisi `$scope = $this->auth->accessibleUnitIds($queue ? 'collections.verify' : 'collections.read');` yang sempat hilang pada `DepositController::listing()`.
  - Menampilkan badge live tanggal Hijriah tepat di bawah **`Tanggal Setor *`**, mengunci opsi layanan di luar musim Hijriah bagi pengguna non-admin, dan otomatis mengganti layanan + merender ulang pilihan akad saat `Tanggal Setor` berubah.
  - Menambahkan opsi **`Override layanan manual (khusus Admin)`** bagi pengguna berizin `collections.manage`; validasi server di `DepositService::save()` menolak setoran di luar musim Hijriah tanpa override dan mencatat `manual_service_override` + `hijri_label` pada audit event saat override dipakai. Edit setoran lama dengan tanggal & layanan yang tidak berubah tetap diperbolehkan.
- **Aset & Pengujian (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`, `tests/unit/HijriCalendarTest.php`, `tests/feature/CollectionsTest.php`):**
  - Sinkronisasi versi aset: `tailwind.css?v=4.13`, `collections.js?v=5`, `data-asset-ver`/`APP_ASSET_VERSION = '4.13-9.14-5-3'`.
  - Menambahkan `HijriCalendarTest` serta `testHijriSeasonEnforcementAndAdminOverride()` dan menyesuaikan tanggal setoran uji `QURBAN` di `CollectionsTest` ke `2026-05-20` (3 Dzulhijjah 1447 H).
- Verifikasi:
  - `npm run build:css` (Tailwind v4.3.5, 567ms, 0 error).
  - `node --check public/assets/js/collections.js` & `node --check public/assets/js/app.js` (0 error).
  - `php -l` pada 11 file PHP yang dibuat/diubah (`LINT_ERRORS=0`).
  - Smoke test CLI `HijriCalendar::seasonForDate()` & `isServiceAllowed()` (menangkap dan memperbaiki bug `IntlCalendar::set()` yang sempat menginterpretasikan tanggal Masehi sebagai Hijriah; setelah perbaikan ke `setTime()`, seluruh 21 tanggal batas 2025–2028 dan uji silang `Intl.DateTimeFormat` di Node cocok tepat hari).
- Catatan: PHPUnit belum dapat dijalankan secara lokal karena `vendor/` masih `--no-dev`.

## 2026-12-29 — Pemindahan penetapan Regional ke Master Data Regional & pemulihan tombol Internal/Eksternal

- **Penetapan MPZ per Regional dipindah ke `Master Data → Data Regional` (`app/Config/Routes.php`, `app/Controllers/RegionController.php`, `app/Views/master/regions.php`):**
  - Menambahkan route `POST master/regional/(:num)/mpz` (`RegionController::syncUnits()`, filter `permission:regions.manage`) dan helper transaksional `syncRegionUnits()` yang memperbarui `mpz_units.region_id` serta riwayat `region_memberships` secara atomik + mencatat audit `REGION_UNITS_SYNC`.
  - Menambahkan tombol **`Kelola MPZ`** (dan pill jumlah **`Unit MPZ`** yang bisa diklik) pada setiap baris regional untuk membuka dialog checklist **`Kelola MPZ — <Nama Regional>`** lengkap dengan pencarian cepat, counter pilihan, serta penanda unit yang berpindah dari regional lain. Form **Tambah Regional** juga mendukung pilihan awal `unit_ids[]` opsional.
- **Form `Tambah / Edit Data MPZ`, `Jadikan Mitra`, & `Antrean Onboarding` (`app/Views/mpz/mitra_fields.php`, `app/Views/schools/index.php`, `app/Views/onboarding/index.php`, `public/assets/js/app.js`):**
  - Menghapus dropdown **`Regional`** dari `Tambah / Edit Data MPZ` (`mitra_fields.php`), dialog **`Jadikan Mitra`** (`schools/index.php`), dan persetujuan **`Antrean Onboarding`** (`onboarding/index.php`). Saat edit unit MPZ, nilai `region_id` yang sudah ada tetap dipertahankan utuh.
  - Mengembalikan tampilan tombol **`Afiliasi: Internal / Eksternal`** dan **`Status Internal: Mitra / Cabang`** (`.mpz-seg-radio`) yang tetap terhubung dinamis ke tabel `channels` lewat input hidden `channel_id` (dan menampilkan panel tombol `Kanal Eksternal` otomatis bila terdapat lebih dari 1 kanal eksternal aktif; kategori `Yayasan` & `Komunitas` tetap otomatis `Eksternal`).
  - Menambahkan pencarian & counter klien untuk `[data-region-units-form]` di `public/assets/js/app.js` serta menyinkronkan versi aset `tailwind.css?v=4.12`, `app.js?v=9.14`, `data-asset-ver`/`APP_ASSET_VERSION = '4.12-9.14-4-3'` (`layouts/{app,auth}.php`, `errors/html/error_403.php`, `public/assets/js/app.js`).
- **Pengujian:** menambahkan `testAssignMpzUnitsFromMasterRegionalAndMpzFormOmitsRegional()` pada `tests/feature/CoreMasterCrudTest.php`.
- Verifikasi:
  - `npm run build:css` (0 error).
  - `node --check public/assets/js/app.js` (0 error).
  - `php -l` pada 10 file PHP diubah (`LINT_ERRORS=0`).
  - `php spark routes | Select-String 'master/regional'` (memastikan `POST master/regional/([0-9]+)/mpz` aktif dengan filter `permission:regions.manage`).
- Catatan: PHPUnit belum dapat dijalankan karena `vendor/` lokal masih `--no-dev`.

## 2026-12-29 — Penyederhanaan Master Data Kategori MPZ & 4 kategori default

- **Migrasi & Seeder (`app/Database/Migrations/2026-12-29-000024_SimplifyMpzCategoriesToFourDefaults.php`, `app/Database/Seeds/CoreSeeder.php`):**
  - Menstandarkan isi awal `mpz_categories` menjadi 4 kategori: **`Yayasan`** (`YAYASAN`), **`Sekolah`** (`SEKOLAH`), **`Komunitas`** (`KOMUNITAS`), dan **`Masjid`** (`MASJID`).
  - Memetakan ulang FK `mpz_units.category_id` dan `onboarding_requests.proposed_category_id` dari 7 kode lama (`TKIA`/`SDIA`/`SMPIA`/`SMAIA` → `SEKOLAH`, `LEMBAGA_SOSIAL`/`KORPORASI` → `YAYASAN`, `MAJELIS_TAKLIM` → `MASJID`) sebelum menghapus baris lama yang sudah tidak terpakai.
- **CRUD & UI Kategori MPZ disederhanakan (`app/Controllers/MpzCategoryController.php`, `app/Views/master/categories.php`, `app/Views/mpz/category_options.php`, `app/Controllers/InternalSchoolController.php`):**
  - Form Tambah/Edit di `/master/kategori` kini hanya meminta **Nama Kategori \*** dan **Deskripsi (Opsional)**; `code`, `entity_group`, `default_leader_title`, dan `sort_order` dibuat otomatis di server bila tidak dikirim (tetap mendukung payload penuh untuk kompatibilitas).
  - Halaman `/master/kategori` disederhanakan tanpa 3 kartu KPI dan tanpa filter `Kelompok Entitas`: kolom `No`, `Nama Kategori`, `Unit MPZ`, `Status`, `Aksi` (`Edit`, `Aktifkan/Nonaktifkan`, `Hapus`).
  - Dropdown kategori (`app/Views/mpz/category_options.php`) menjadi daftar datar bersih menampilkan nama kategori saja tanpa `<optgroup>` maupun kode berulang.
  - `InternalSchoolController::createUnitFromSchool()` memilih `SEKOLAH` langsung sebagai kategori default unit sekolah.
- **Pengujian:** memperbarui referensi kategori `'SDIA'` → `'SEKOLAH'` di `tests/feature/{CoreMasterCrudTest,InternalSchoolTest,MpzCrudAndPicLoginTest}.php` serta menambahkan uji CRUD sederhana (`name` saja) dan jumlah default 4 kategori.
- Verifikasi:
  - `php spark migrate` (sukses menjalankan `2026-12-29-000024_SimplifyMpzCategoriesToFourDefaults`).
  - `php spark db:table mpz_categories` & `mpz_units` (terkonfirmasi 4 baris kategori dan unit sekolah lama sudah ter-remap ke `SEKOLAH`).
  - `npm run build:css` (0 error).
  - `php -l` pada seluruh file PHP yang dibuat/diubah (`LINT_ERRORS=0`).
- Catatan: PHPUnit belum dapat dijalankan karena `vendor/` lokal masih `--no-dev`.

## 2026-12-29 — Konsolidasi keterhubungan Master Data & pembersihan fitur tidak terpakai

- **Form `Tambah / Edit Data MPZ`, `Data Sekolah`, & `Antrean Onboarding` 100% dinamis dari DB:**
  - `app/Views/mpz/mitra_fields.php`, `app/Views/mpz/{form,quick_dialog,index}.php`, `app/Controllers/MpzUnitController.php`, `public/assets/js/app.js`: menghapus 4 kartu *hardcoded* Kategori MPZ serta tombol 2+2 statis `affiliation_type`/`internal_type`, menggantinya dengan dropdown searchable Tom Select langsung dari `mpz_categories`, `channels` (`Internal`/`Eksternal`), dan `regions` (auto-suggest unik dari Provinsi), ditambah pemilih opsional **Ambil dari Master Data Sekolah** (auto-fill data + menautkan `internal_schools.mpz_unit_id` saat simpan).
  - `app/Views/mpz/index.php`: menaikkan filter **Regional** & **Kanal** ke bar filter utama (memindahkan `Akun PIC` & `Provinsi` ke `<details>`), menampilkan `channels.name` + `regions.name` pada kolom **KANAL & REGIONAL**, serta menyertakan `data-channel-id` pada tombol Quick Edit.
  - `app/Controllers/InternalSchoolController.php`, `app/Views/schools/index.php`: dialog *Jadikan Mitra* (tunggal & massal) kini memilih **`channel_id`** dinamis dari Master Data Kanal dan menyertakan penyesuaian **Regional** opsional.
  - `app/Controllers/OnboardingController.php`, `app/Views/onboarding/index.php`: persetujuan onboarding unit baru kini menetapkan **`channel_id`** & **`region_id`** dinamis dari Master Data.
- **Upgrade `Akad / Layanan` & keterhubungan Campaign di transaksi:**
  - `app/Libraries/CollectionPolicy.php`: menambah `itemsGrouped()` per pilar akad (`Zakat`, `Infak`, `Wakaf`, `Kemanusiaan`, `Qurban`).
  - `app/Controllers/AkadController.php`, `app/Views/master/akad.php`: menggabungkan toggle **Status Layanan Aktif** (`ZISWAF`, `Amaliyah Ramadan`, `Amaliyah Qurban`) di tab `Jenis Akad` dan memindahkan **Katalog Qurban** sebagai tab ke-2 (`?tab=qurban`); `GET /program/katalog-qurban` diarahkan ke `/master/akad?tab=qurban`.
  - `app/Controllers/DepositController.php`, `app/Views/collections/_form_fields.php`, `public/assets/js/collections.js`: mengelompokkan dropdown **Jenis Akad** per pilar (`<optgroup>`), menyelaraskan otomatis layanan & prasetel akad utama saat memilih **Campaign**, serta menghapus listener usang `#agreement-filter` / `[data-rate]`.
- **Maps & perampingan modul/kode usang (tanpa `DROP TABLE`):**
  - `app/Controllers/MapsController.php`, `app/Views/maps/index.php`: menambah filter **Regional** (`region_id`) & badge regional pada daftar titik lokasi.
  - Menghapus 15 file tidak terpakai: `app/Controllers/{ProgramController,ProgramSettingsController}.php`, `app/Views/collections/{agreements,services,catalog}.php`, `app/Views/master/{program,services,periods,akads}.php`, `app/Models/{PeriodModel,AkadRuleModel,MpzFoundationModel,MpzGroupModel,MpzGroupMemberModel}.php`, dan file rusak `app/Database/Seeds/CoreSeeder.php.php`.
  - Menghapus referensi `MpzFoundationModel` & `MpzGroupMemberModel` dari controller aktif (menggunakan query builder `$db->tableExists('mpz_group_members')` pada soft delete unit).
  - Membersihkan route usang & duplikat `master/akad/(:num)/update` di `app/Config/Routes.php`, merampingkan sidebar `app/Controllers/BaseController.php`, mengganti pemeriksaan `programs.read` di `app/Controllers/DashboardController.php`, menghapus baris duplikat `program` di `app/Libraries/PermissionCatalog.php`, dan menyinkronkan versi aset `tailwind.css?v=4.11`, `app.js?v=9.13`, `collections.js?v=4`, `data-asset-ver`/`APP_ASSET_VERSION = '4.11-9.13-4-3'` (`layouts/{app,auth}.php`, `errors/html/error_403.php`, `public/assets/js/app.js`).
- **Pengujian:** memperbarui `tests/feature/{CoreSystemTest,MpzCrudAndPicLoginTest,CollectionsTest,HtmxUxTest,RbacAndRegionalCoordinatorTest,CoreMasterCrudTest}.php` (menghapus referensi model/route lama dan menambah uji keterhubungan dinamis + 404 route usang).
- Verifikasi:
  - `npm run build:css` (`≈ tailwindcss v4.3.5`, `561ms`).
  - `node --check public/assets/js/app.js` & `node --check public/assets/js/collections.js` (0 error).
  - `php -l` pada 29 file PHP diubah (`LINT_ERRORS=0`).
  - `php spark routes` (exit 0; seluruh route aktif berfilter `csrf`, `auth`, `permission:*`; tanpa duplikat `master/akad/(:num)/update` atau controller usang).
  - Pemeriksaan referensi mati across `app/` & `tests/`: tersisa hanya 2 assertion `404` yang disengaja di `tests/feature/CoreMasterCrudTest.php`.
- Catatan: **`vendor/phpunit/phpunit/phpunit` tidak tersedia** (`PHPUNIT_EXISTS=False` karena `vendor/` lokal terpasang `--no-dev` untuk deployment cPanel), sehingga PHPUnit belum dapat dijalankan sampai dev dependencies dipasang kembali.

## 2026-12-29 — Urutan grup sidebar (`Operasional MPZ` → `Master Data` → `Tata Kelola Akses`)

- Memindahkan grup **`Master Data`** di `app/Controllers/BaseController.php` agar berada di bawah **`Operasional MPZ`** dan di atas **`Tata Kelola Akses`**.
- Verifikasi: `php -l app/Controllers/BaseController.php` (0 error).

## 2026-12-29 — Core System SIMZIS (Master Data CRUD, Data Rules, Relasi Regional/Kanal/Akad/Campaign)

- **Skema & Seeder (`app/Database/Migrations/2026-12-29-000022_CreateCoreMasterTables.php`, `2026-12-29-000023_AlignCoreRolesAndRules.php`, `app/Database/Seeds/CoreSeeder.php`, `app/Models/{ChannelModel,AkadItemModel,CampaignModel,MpzUnitModel,InternalSchoolModel,RoleModel}.php`)**:
  - Menambah tabel master **`channels`** (`Internal — Mitra`, `Internal — Cabang`, `Eksternal`), **`akad_items`** (11 akad di bawah 5 pilar: `Zakat`, `Infak`, `Wakaf`, `Kemanusiaan`, `Qurban` lengkap dengan `default_laz_bps`), dan **`campaigns`** (`code`, `name`, `akad_group`, `akad_item_id`, `service_code`, `target_amount_rp`, `starts_at`, `ends_at`, `status`).
  - Menambah relasi FK nullable: `mpz_units.channel_id` (backfill otomatis dari `affiliation_type`/`internal_type`), `internal_schools.region_id` (backfill otomatis bila provinsi cocok unik), `deposits.campaign_id`, dan `deposit_lines.akad_item_id` (backfill otomatis dari `item_code`).
  - Menambah kolom `roles.scope_mode` (`GLOBAL` | `REGIONAL` | `UNIT`), menyelaraskan label 4 role inti (`Superadmin`, `Koordinator Pusat`, `Koordinator Regional`, `User MPZ`), dan menyegarkan `permissions_json` (`regions.*`, `channels.*`, `categories.*`, `akad.*`, `campaigns.*`, `rules.*`).
- **RBAC, Data Rules & Penugasan Regional (`app/Libraries/{PermissionCatalog,AuthService}.php`, `app/Controllers/{RoleRulesController,UserAccessController}.php`, `app/Views/access/{rules,users}.php`, `public/assets/js/app.js`)**:
  - Membuat modul **`Data Rules`** (`/akses/rules`, khusus `Superadmin`): edit matriks izin 4 role inti (`super_admin` terkunci anti-lockout), tambah/edit/toggle/hapus custom rule dengan batas `scope_mode` ketat, dan opsi reset override pengguna.
  - Memperbarui **`Data Pengguna`** (`/akses/pengguna`): `Koordinator Regional` (dan custom role ber-scope `REGIONAL`) kini memilih **Regional Binaan** (`scope_type = 'REGION'`, `scope_region_id`) sehingga MPZ baru di regional tersebut otomatis masuk cakupannya; tetap mempertahankan fallback pemilihan unit manual opsional. `roleDefaultModes` kini membaca default langsung dari tabel `roles`.
- **Master Data CRUD (`app/Controllers/{RegionController,ChannelController,MpzCategoryController,AkadController,CampaignController,InternalSchoolController}.php`, `app/Views/master/{regions,channels,categories,akad,campaigns}.php`, `app/Views/schools/index.php`)**:
  - CRUD lengkap + audit log + *delete guard* untuk **Data Regional**, **Data Kanal**, **Data Kategori MPZ** (mendukung HTMX inline option), **Data Akad / Layanan**, dan **Data Campaign** (dengan progress realisasi terverifikasi vs target).
  - Melengkapi **Data Sekolah** dengan Tambah, Edit, Hapus, relasi `region_id`, dan pewarisan `region_id` saat aksi *Jadikan Mitra MPZ*.
- **Integrasi Data MPZ, Transaksi, Sidebar & Dashboard (`app/Controllers/{MpzUnitController,DepositController,DashboardController,BaseController}.php`, `app/Libraries/{CollectionPolicy,DepositService}.php`, `app/Views/mpz/{mitra_fields,form,quick_dialog,index,show}.php`, `app/Views/collections/{_form_fields,history,detail}.php`, `app/Views/dashboard/index.php`, `app/Config/Routes.php`)**:
  - Menampilkan pemilih **Regional** di form/edit MPZ, filter **Regional & Kanal** di `/mpz` dan `/beranda`, serta kolom **Regional & Kanal** pada detail & ekspor CSV MPZ.
  - `CollectionPolicy::items()` dan `defaultBps()` membaca dinamis dari tabel `akad_items` aktif (fallback aman bila belum tersedia); `DepositService` menyimpan `campaign_id` dan `akad_item_id`.
  - Menata ulang sidebar menjadi 4 grup (`Utama`, `Master Data`, `Operasional MPZ`, `Tata Kelola Akses`).
  - Sinkronisasi aset `tailwind.css?v=4.10`, `app.js?v=9.12`, `data-asset-ver` / `APP_ASSET_VERSION = '4.10-9.12-3-3'` (`layouts/{app,auth}.php`, `public/assets/js/app.js`).
- **Pengujian baru**: `tests/feature/CoreMasterCrudTest.php`.
- Verifikasi:
  - `npm run build:css` (`≈ tailwindcss v4.3.5`, `695ms`).
  - `node --check public/assets/js/app.js` (0 error).
  - `php spark migrate` (`CreateCoreMasterTables` & `AlignCoreRolesAndRules` sukses).
  - `php spark db:seed CoreSeeder` (sukses idempoten).
  - `php -l` pada **46 file PHP** (`Lint errors: 0`).
  - `php spark routes` (seluruh route `master/*`, `akses/rules`, dan `sekolah-al-azhar` terdaftar dengan filter `csrf`, `auth`, dan `permission:*`).
- Catatan: **`vendor/` saat ini terpasang dengan `--no-dev`** (dibuat saat menyiapkan `vendor.zip` untuk cPanel), sehingga `vendor/phpunit/phpunit/phpunit` belum tersedia dan **PHPUnit belum dapat dijalankan** sampai dev dependencies dipasang kembali (`composer install`).

## 2026-12-28 — Panel `Kategori Keaktifan MPZ` (Loyal / Momentum / Prospek) & perbaikan label grafik Dashboard

- **Segmentasi otomatis seluruh MPZ aktif (`app/Controllers/DashboardController.php`, `app/Views/dashboard/index.php`)**:
  - Menambahkan `buildMpzSegments()` yang mengelompokkan **seluruh unit MPZ aktif** (internal maupun eksternal, lintas kategori) secara real-time berdasarkan setoran `APPROVED` pada periode/filter (`year`, `category_id`, `from`, `until`):
    - **`Loyal`** (`#22c55e`): memiliki setoran `ZISWAF` reguler di luar mandatori.
    - **`Momentum`** (`#f59e0b`): hanya berdonasi pada layanan `Amaliyah Ramadan` / `Amaliyah Qurban`.
    - **`Prospek`** (`#ef4444`): belum memiliki setoran disetujui pada periode terpilih.
  - Ditampilkan dalam 1 panel penuh tepat di bawah baris `Top 3 Penghimpunan` & `Sebaran Penghimpunan per Kategori` (khusus Admin, Superadmin, dan Koordinator Regional sesuai scope binaan; tersembunyi untuk Mitra MPZ): berisi *column bar chart*, *donut chart* persentase + total unit, tautan **Total MPZ Aktif**, dan 3 kartu keterangan ringkas.
- **Perbaikan visual grafik ApexCharts (`public/assets/js/dashboard.js?v=3`)**:
  - Menambahkan `mountMpzSegmentCharts()` (`dash-segment-bar` dan `dash-segment-donut`).
  - Memperbaiki label **`Rp 1jt`** yang menempel di batang gelap pada `Top 3 Penghimpunan` & `Sebaran Penghimpunan per Kategori` dengan memberi ruang kanan `xaxis.max = ceil(max * 1.32)` + `offsetX: 10`, serta merampingkan tinggi batang tunggal.
  - Mengubah **`Trend Penghimpunan Harian`** saat baru ada 1 tanggal menjadi *rounded vertical bar* lengkap dengan label nominal di atas batang agar tidak tampak seperti titik tunggal sepi.
- **Sinkronisasi aset**: `tailwind.css?v=4.9`, `dashboard.js?v=3`, `data-asset-ver` / `APP_ASSET_VERSION = '4.9-9.11-3-3'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- **Pengujian**: menambah `testMpzActivitySegmentsClassifyLoyalMomentumAndProspek()` di `tests/feature/DashboardAnalyticsTest.php` (`33,3%` untuk `1 Loyal`, `1 Momentum`, `1 Prospek`, dan tersembunyi bagi `Mitra MPZ`).
- Verifikasi: `npm run build:css` (`1s`), `node --check` (`dashboard.js`, `app.js`), `php -l` (6 file PHP), dan PHPUnit `DashboardAnalyticsTest` + `RbacAndRegionalCoordinatorTest` (`OK (6 tests, 185 assertions, 9.686s)`).
- Catatan: silakan *hard refresh* (`Ctrl + Shift + R`) di browser agar `tailwind.css?v=4.9` dan `dashboard.js?v=3` langsung termuat.

## 2026-12-28 — Perbaikan layout & ukuran kolase halaman login (mengisi penuh area kiri, sejajar tengah kartu)

- Mengubah `.login-bg-stage` di `public/assets/css/app.css` menjadi area *flex* terukur di antara tepi kiri, bawah logo `Al Azhar`, dan sisi kiri kartu masuk (`top: clamp(86px, 12dvh, 130px); right: calc(clamp(390px, 36.5vw, 500px) + clamp(28px, 6.7vw, 110px) + clamp(16px, 2.5vw, 44px))`), sehingga `.login-bg-stage img` otomatis membesar optimal (`max-width: 1120px`, `object-position: center center`) dan sejajar secara vertikal dengan kartu login tanpa pernah menabrak logo atau kartu di layar laptop maupun monitor lebar.
- Menaikkan versi CSS/HTMX guard ke `tailwind.css?v=4.8` dan `data-asset-ver` / `APP_ASSET_VERSION = '4.8-9.11-3-2'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- Verifikasi: `npm run build:css` dan `node --check public/assets/js/app.js` (0 error).

## 2026-12-28 — Sesuaikan ukuran kolase halaman login ke proporsi tengah (`50vw / 730px`)

- Menyetel `.login-bg-stage img` di `public/assets/css/app.css` ke titik tengah antara ukuran awal (`820px`) dan versi kecil (`620px`): `width: min(50vw, 730px); max-height: min(76dvh, 660px); left: clamp(20px, 3.2vw, 58px); bottom: clamp(18px, 5.5dvh, 56px)`.
- Menaikkan versi CSS/HTMX guard ke `tailwind.css?v=4.7` dan `data-asset-ver` / `APP_ASSET_VERSION = '4.7-9.11-3-2'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- Verifikasi: `npm run build:css` dan `node --check public/assets/js/app.js` (0 error).

## 2026-12-28 — Perkecil ukuran gambar kolase halaman login

- Memperkecil `.login-bg-stage img` di `public/assets/css/app.css` dari `width: min(56vw, 820px); max-height: calc(100dvh - 120px)` menjadi `width: min(44vw, 620px); max-height: min(64dvh, 520px)` dengan margin kiri/bawah lebih lega (`left: clamp(24px, 4vw, 68px); bottom: clamp(24px, 7dvh, 72px)`).
- Menaikkan versi CSS/HTMX guard ke `tailwind.css?v=4.6` dan `data-asset-ver` / `APP_ASSET_VERSION = '4.6-9.11-3-2'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- Verifikasi: `npm run build:css` dan `node --check public/assets/js/app.js` (0 error).
- Catatan: silakan *hard refresh* (`Ctrl + Shift + R`) di `/login`.

## 2026-12-28 — Penggantian ilustrasi halaman login dengan foto kolase penerima manfaat LAZ Al Azhar

- Mengolah gambar kolase WebP yang diunggah (`2000×1992` dengan ruang kosong transparan besar) memakai PHP GD: memangkas tepat ke batas visual (`1878×1272`), memperkecil ke `1400×948` (`221 KB`), membersihkan *alpha* noise tipis (`>= 122`) sambil menjaga *soft feathered edges* tetap mulus di atas latar terang halaman masuk, lalu menyimpannya ke `public/assets/img/login-illustration.webp`.
- Memperbarui `app/Views/auth/login.php` (`login-illustration.webp?v=2`, `width="1400" height="948"`) dan `.login-bg-stage img` di `public/assets/css/app.css` agar kolase tampil proporsional di kiri bawah tanpa terpotong *mask* atas/kanan dan tidak menabrak kartu login.
- Menaikkan versi CSS/HTMX guard ke `tailwind.css?v=4.5`, `data-asset-ver` / `APP_ASSET_VERSION = '4.5-9.11-3-2'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- Verifikasi: inspeksi visual pratinjau di atas latar terang `#f6f9fd`, `npm run build:css`, `node --check public/assets/js/app.js`, `php -l` (4 file PHP, 0 error), dan `CoreSystemTest::testLoginAcceptsUsernameOrEmailWithoutFlashingPassword`.
- Catatan: silakan *hard refresh* (`Ctrl + Shift + R`) di `/login` agar gambar `login-illustration.webp?v=2` dan `tailwind.css?v=4.5` langsung termuat.

## 2026-12-28 — Pengalihan setelah input setoran baru selalu tetap di halaman `Penghimpunan`

- Memperbarui `DepositController::save()` (`app/Controllers/DepositController.php`) agar setiap input setoran baru (baik lewat popup **`Input Ziswaf`**, halaman `/penghimpunan/input`, maupun pengiriman ganda dengan `submission_key` sama) selalu mengarahkan kembali ke `/penghimpunan/riwayat` (tetap di modul **Penghimpunan**). Edit setoran yang sudah ada tetap kembali ke halaman detailnya.
- Menyelaraskan asersi redirect di `tests/feature/CollectionsTest.php`.
- Verifikasi: `php -l` (2 file PHP, 0 error) dan `CollectionsTest.php`.
- Catatan: tidak ada perubahan skema DB atau aset CSS/JS.

## 2026-12-28 — Badge pengingat (reminder) di sidebar `Data MPZ` & `Verifikasi Setoran` + banner rekening kosong

- **Hitungan pengingat terisolasi scope (`app/Controllers/BaseController.php`)**: menambahkan `buildNavReminders()` yang menghitung:
  - `mpz` (`amber`): jumlah unit MPZ aktif dalam cakupan `mpz.read` yang belum memiliki nomor rekening aktif (untuk `Mitra MPZ` satu unit tampil **`!`** dengan tooltip `"Nomor rekening pengembalian belum diisi"`).
  - `review` (`rose`): jumlah setoran berstatus `SUBMITTED`/`REVISION` dalam cakupan `collections.verify` yang perlu diverifikasi.
- **Tampilan badge sidebar & sinkronisasi HTMX (`app/Views/layouts/app.php`, `public/assets/css/app.css`, `public/assets/js/app.js`)**:
  - Merender `.nav-badge` (pil angka di mode sidebar penuh, titik `9px` di pojok kanan atas ikon saat sidebar diperkecil `72px`) beserta `data-sidebar-tip` yang memuat pesan pengingat.
  - Menambahkan `data-nav-badges` JSON pada `<main id="app-main">` dan fungsi `syncSidebarBadges()` pada `htmx:afterSwap`/`htmx:afterSettle` agar angka pengingat langsung berubah setelah user menambah rekening atau memverifikasi setoran.
- **Banner pengingat dalam halaman**:
  - `app/Views/mpz/show.php`: banner kuning **`Nomor rekening belum diisi.`** + tombol **`Isi Rekening`** (membuka `#add-bank-dialog`) bila unit belum memiliki rekening.
  - `app/Views/dashboard/index.php`: banner kuning **`Nomor rekening belum diisi`** untuk **Mitra MPZ** yang belum mengisi rekening, dan kartu pintasan **`Belum Isi Rekening`** (menuju `/mpz?quick=no_bank`) bagi **Admin/Superadmin**.
- **Sinkronisasi aset**: `tailwind.css?v=4.4`, `app.js?v=9.11`, `data-asset-ver` / `APP_ASSET_VERSION = '4.4-9.11-3-2'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- **Pengujian**: memperluas `tests/feature/DashboardAnalyticsTest.php` memverifikasi badge Admin (`mpz` & `review`), kartu `Belum Isi Rekening`, tidak adanya badge pada `Mitra MPZ` yang sudah punya rekening, serta munculnya badge `!` dan banner pengingat pada `Mitra MPZ` yang belum mengisi rekening.

Verifikasi:
- `npm run build:css` (`452ms`), `node --check public/assets/js/app.js`, `php -l` (7 file PHP): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **`OK (57 tests, 1392 assertions, 30.010s)`**.

Catatan:
- Silakan lakukan *hard refresh* (`Ctrl + Shift + R`) di browser agar `tailwind.css?v=4.4` dan `app.js?v=9.11` langsung termuat.

## 2026-12-28 — Upgrade visual Dashboard Overview dengan ApexCharts 8.10.2 (offline vendor)

- **Pustaka grafik lokal (`public/assets/vendor/apexcharts/apexcharts.min.js` *baru*)**: mengunduh bundle resmi **ApexCharts v8.10.2** (`1.0 MB`, tanpa CDN eksternal dan tanpa build step tambahan) sesuai konvensi vendor lokal repo (`leaflet`, `sweetalert2`, `tom-select`), dirujuk berdasarkan dokumentasi Context7 (`/websites/apexcharts`).
- **Controller (`app/Controllers/DashboardController.php`)**: menambahkan data `service_totals` (komposisi `H` per layanan), `monthly_trend` (agregasi bulanan `YYYY-MM`), `category_totals` (sebaran `H` per kategori MPZ), dan `recent_deposits` (5 setoran terbaru khusus dashboard Mitra MPZ), seluruhnya tetap terisolasi `$allowed`.
- **Grafik interaktif (`public/assets/js/dashboard.js?v=2`)**:
  - **Trend Penghimpunan** (*smooth spline gradient area* **Harian** ↔ *gradient bar* **Bulanan**): toolbar bawaan ApexCharts (zoom area, zoom in/out, pan, reset, **ekspor PNG/SVG/CSV**), *dark tooltip* Rupiah, serta pembersihan instance pada `htmx:beforeCleanupElement`.
  - **Komposisi Layanan** (*donut chart* modern dengan `borderRadius: 6` & `spacing: 3`, label total tengah dinamis).
  - **Top 3 Penghimpunan** / **Rincian per Jenis Akad** / **Sebaran Penghimpunan per Kategori** (*distributed horizontal rounded bar chart* dengan label nominal langsung di ujung batang; klik batang Top 3 langsung membuka profil MPZ).
- **Penyempurnaan estetika executive (`app/Views/dashboard/index.php`)**: kartu hero gradien **Deep Navy → Royal Blue** selaras sidebar, permukaan putih matte bersih (mengurangi bayangan berat & garis aksen dekoratif), indikator hijau hidup pada jam `WIB`, proporsi mini *stacked bar* di kartu **Dana Dikelola LAZ**, kotak ringkasan `Sudah` vs `Belum` di kartu **Dana Dikembalikan**, grid 8/4 untuk grafik utama, grid 6/6 untuk grafik sekunder, tautan cepat `#1/#2/#3` di bawah Top 3, serta daftar **Setoran Terbaru Unit Anda** khusus Mitra MPZ.
- **Sinkronisasi aset**: `tailwind.css?v=4.3`, `apexcharts.min.js?v=8.10.2`, `dashboard.js?v=2`, `data-asset-ver` / `APP_ASSET_VERSION = '4.3-9.10-3-2'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- **Pengujian**: memperluas asersi container grafik baru di `tests/feature/DashboardAnalyticsTest.php`.

Verifikasi:
- `npm run build:css` (`476ms`), `node --check public/assets/js/dashboard.js`, `node --check public/assets/js/app.js`, `php -l` (6 file PHP): **0 error**.
- PHPUnit (`DashboardAnalyticsTest`, `RbacAndRegionalCoordinatorTest`, `HtmxUxTest`, `MpzCrudAndPicLoginTest`): **`OK (22 tests, 646 assertions, 13.550s)`**.

Catatan:
- Disarankan melakukan *hard refresh* (`Ctrl + Shift + R`) agar `apexcharts.min.js`, `tailwind.css?v=4.3`, dan `dashboard.js?v=2` langsung termuat di browser.

## 2026-12-28 — Desain ulang `Dashboard Overview` real-time (Admin, Koordinator Regional, & Mitra MPZ)

- **Analitik real-time terisolasi cakupan unit (`app/Controllers/DashboardController.php`)**:
  - Menambahkan filter GET (`year`, `service`, `category_id`, `from`, `until`) serta `buildAnalytics()` yang menghitung data asli dari `deposits` (`status = 'APPROVED'`), `deposit_lines`, dan `refund_batches` sesuai cakupan `$allowed` unit (`u.deleted_at IS NULL`).
  - Menghitung **Total Penghimpunan (`H`)**, **Partisipan Aktif + rincian kategori**, **Penghimpunan Tertinggi**, **Kambing/Domba & Sapi (Melalui LAZ)**, **Total & Persentase Dana Dikelola LAZ (`L`)** per layanan (`Amaliyah Ramadan`, `Amaliyah Qurban`, `ZISWAF`), **Dana Dikembalikan (`Sudah` vs `Belum` + persentase progres)**, **Trend Penghimpunan Harian**, **Top 3 Penghimpunan** (Admin/Koordinator), dan **Rincian per Jenis Akad** (khusus Mitra MPZ).
  - Setoran `APPROVED` + `PENDING_REFUND` memakai estimasi tarif default PRD agar `L + K = H` selalu konsisten (dilengkapi catatan bila mencakup estimasi antrean); setoran `SUBMITTED` belum dimasukkan ke total.
  - Memperbaiki nilai default `$dashFilters` saat `dashboardDisabled` aktif agar tidak memicu `Undefined array key "year"`.
- **Tampilan baru sesuai referensi (`app/Views/dashboard/index.php`)**:
  - Header dengan pil jam & tanggal Indonesia langsung (`#dash-live-clock`), bar filter terpadu, 3 kartu KPI (hero gradien biru, kartu aksen biru kiri, kartu aksen amber kiri dengan progres bar), serta 2 kartu grafik.
  - **Admin / Superadmin**: menampilkan `Dashboard Overview`, `Top 3 Penghimpunan`, dan strip pintasan operasional.
  - **Koordinator Regional**: seluruh angka & grafik otomatis terfilter ke MPZ binaan (read-only), tetap menampilkan ringkasan `MPZ Binaan`/`MPZ Aktif`/`Provinsi` dan kartu daftar MPZ binaan.
  - **Mitra MPZ**: seluruh angka & grafik terfilter ke unitnya sendiri, mengganti `Top 3 Penghimpunan` menjadi `Rincian per Jenis Akad`, menampilkan `Setoran Disetujui` & `Rekening Tersimpan`, tombol `Input ZISWAF`, serta kartu profil unit.
- **Grafik area SVG offline interaktif (`public/assets/js/dashboard.js` *baru*)**: tanpa CDN eksternal, label sumbu Y dinamis (`rb`/`jt`/`M`), hover/klik *tooltip* nominal, **scroll untuk zoom** & tombol **Reset Zoom**, serta pembaruan jam `Asia/Jakarta` tiap detik; kompatibel penuh dengan navigasi HTMX.
- **Sinkronisasi aset**: `tailwind.css?v=4.2`, `dashboard.js?v=1`, `data-asset-ver` / `APP_ASSET_VERSION = '4.2-9.10-3-1'` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- **Pengujian**: menambah `tests/feature/DashboardAnalyticsTest.php` *(baru)*.

Verifikasi:
- `npm run build:css` (`508ms`), `node --check public/assets/js/dashboard.js`, `node --check public/assets/js/app.js`, `php -l`: **0 error**.
- PHPUnit: **56/56 tes lama lulus** (`task-891`, `1344 assertions`) + `DashboardAnalyticsTest.php` lulus (`OK`).

Catatan:
- Disarankan melakukan *hard refresh* (`Ctrl + Shift + R`) agar `tailwind.css?v=4.2` dan `dashboard.js?v=1` langsung termuat di browser.

## 2026-12-28 — Sederhanakan `Rekening Pengembalian`: hapus tampilan status & verifikasi manual rekening

- **UI tabel `Rekening Pengembalian` (`app/Views/mpz/show.php`)**: menghapus kolom `STATUS`, `PENCATAT / PENGESAH`, `AKSI`, serta dialog verifikasi manual sehingga tabel ringkas menampilkan `BANK`, `NOMOR (TERMASKING)`, dan `PEMILIK REKENING`.
- **Teks panduan & dashboard**: menyederhanakan catatan di `app/Views/mpz/bank_fields.php`, label rekening di `app/Views/refunds/unit.php`, dan ringkasan di `app/Views/dashboard/index.php` (`rekening tersimpan`).
- **Rekening langsung aktif saat disimpan**:
  - `app/Database/Migrations/2026-12-28-000021_ActivatePendingBankAccounts.php` *(baru, batch 18)* mengubah rekening `PENDING` lama menjadi `VERIFIED` tanpa menghapus kolom skema.
  - `app/Controllers/MpzBankAccountController.php`, `app/Controllers/MpzUnitController.php`, dan `app/Controllers/OnboardingController.php` langsung menyimpan rekening baru sebagai `VERIFIED` (enkripsi AES, masking 4 digit terakhir, dan audit tetap aktif).
  - `app/Controllers/RefundController.php` (`Policy::accounts($unitId, false)`) dan `app/Libraries/RefundService.php` (`DepositService::account($unitId, $accountId, true, false)`) menerima semua rekening aktif milik unit MPZ tersebut.
- **Pengujian**: memperbarui `tests/feature/{CoreSystemTest,MpzCrudAndPicLoginTest,CollectionsTest}.php`. Endpoint internal verifikasi SoD tetap aman dan teruji untuk kompatibilitas mundur.

Verifikasi:
- `php spark migrate` (batch 18 — `ActivatePendingBankAccounts`) & `php spark migrate:status`: berhasil.
- `php -l` (13 file PHP): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **`OK (56 tests, 1344 assertions, 29.813s)`**.

Catatan:
- Enkripsi AES, masking 4 digit terakhir, audit `BANK_ACCOUNT_CREATE`, filter CSRF, dan pembatasan akses per unit tetap aktif penuh.

## 2026-12-28 — Perjelas status aksi `Rekening Pengembalian` & batasi nomor rekening hanya angka

- **Kejelasan status aksi (`app/Views/mpz/show.php`)**:
  - Memperbaiki bug di mana baris rekening berstatus `Menunggu Verifikasi` ikut menampilkan **`Selesai`** bila pengguna tidak punya izin `bank_accounts.verify` (mis. akun `Mitra MPZ`).
  - Kini untuk status `PENDING`, kolom `AKSI` menampilkan tombol **`Verifikasi`** (untuk Admin LAZ/Superadmin berbeda dari pencatat), **`Menunggu admin lain`** (bila dibuka pencatat sendiri sesuai pemisahan tugas), atau **`Menunggu verifikasi Admin LAZ`** (untuk pengguna tanpa izin verifikasi). Teks **`Selesai`** hanya muncul setelah rekening diverifikasi/ditolak.
  - Memperjelas banner panduan rekening agar langsung menyebut verifikasi oleh Admin LAZ sebelum rekening dipakai pengembalian dana.
- **Pembatasan nomor rekening hanya angka**:
  - Frontend (`public/assets/js/app.js`, `app/Views/mpz/bank_fields.php`, `app/Views/mpz/show.php`): menambah filter input langsung untuk semua `input[name="account_number"]` / `[data-digits-only="1"]` sehingga huruf/simbol langsung terbuang saat mengetik maupun menempel, dengan `pattern="[0-9]*"` dan `maxlength="30"` (otomatis berlaku juga pada form **Gabung MPZ** publik karena memakai `bank_fields.php`).
  - Backend (`app/Libraries/BankAccountCrypto.php`): `normalize()` kini **menolak** huruf/simbol selain angka, spasi, dan `-` dengan pesan `'Nomor rekening hanya boleh berisi angka (tanpa huruf atau simbol).'` (sebelumnya hanya menghapus karakter non-angka diam-diam).
  - Menaikkan versi aset ke `app.js?v=9.10` dan `data-asset-ver` / `APP_ASSET_VERSION = '4.1-9.10-3'` (`app/Views/layouts/{app,auth}.php`).
- Menambahkan uji penolakan huruf pada `BankAccountCrypto::encrypt('ABC123456789')` di `tests/feature/CoreSystemTest.php`.
- Verifikasi: `node --check public/assets/js/app.js`, `php -l` (6 file PHP, 0 error), dan PHPUnit `CoreSystemTest` + `MpzCrudAndPicLoginTest` (`OK (25 tests, 773 assertions)`).
- Catatan: akun `ambajr` pada DB lokal memang berperan `Mitra MPZ` (tanpa izin `bank_accounts.verify`); untuk memverifikasi kedua rekening `PENDING` tersebut, masuk memakai akun `Admin LAZ` (`admin.laz`) atau `Superadmin` (`superadmin` khusus rekening yang dicatat orang lain).

## 2026-12-28 — Sederhanakan keputusan Verifikasi Setoran menjadi Setuju & Tolak saja

- Menghapus opsi **Minta Revisi (`REVISION`)** dari dropdown keputusan tunggal `select#ver_status` (`app/Views/collections/detail.php`) dan dropdown verifikasi massal (`app/Views/collections/history.php`), serta memperbarui label catatan menjadi **`Catatan (wajib utk Tolak)`**.
- Membatasi validasi server `DepositController::verifyBulk()` dan `DepositController::decide()` (`app/Controllers/DepositController.php`) hanya menerima `APPROVED` atau `REJECTED` (selain `CANCELLED` lewat endpoint batal); status `REVISION` tetap dipertahankan di `CollectionPolicy::STATUS` agar catatan historis lama tetap tampil utuh.
- Memperbarui `tests/feature/CollectionsTest.php` untuk memastikan UI tidak menampilkan `Minta Revisi` dan endpoint menolak keputusan `REVISION` baru.
- Verifikasi: `php -l` (4 file PHP, 0 error) dan `CollectionsTest.php` (`OK (8 tests, 226 assertions)`).
- Catatan: setoran yang ditolak (`REJECTED`) tetap bisa diperbaiki/dikirim ulang atau dibatalkan oleh pengaju.

## 2026-12-28 — Perbaikan tombol `Kirim Setoran` di dalam popup dialog (SweetAlert2 top-layer & Tom Select required)

- **Akar masalah**:
  1. Form `#deposit-form` di dalam `<dialog id="deposit-create-dialog" open>` memakai `data-confirm`; `Swal.fire()` merender `.swal2-container` di `document.body` sehingga tertutup di belakang *top layer* `<dialog>` bawaan browser dan tampak tidak merespons saat tombol **Kirim Setoran** diklik.
  2. Dropdown tunggal `select[data-tom-select="1"][required]` (`#dep_unit_id`) menyisakan atribut `required` pada `<select class="ts-hidden-accessible">` sehingga browser dapat memblokir submit secara diam-diam bila belum dipilih.
- **Perbaikan (`public/assets/js/app.js`, `app/Views/layouts/{app,auth}.php`)**:
  - Mengarahkan `target` SweetAlert2 ke `form.closest('dialog[open]') || document.body` dengan `heightAuto: !hostDialog` pada handler `data-confirm`, peringatan validasi, dan dialog aktifkan/nonaktifkan MPZ.
  - Memindahkan validasi `required` pada semua `select[data-tom-select="1"]` (tunggal maupun multi) ke `data-mpz-required="1"` dengan pesan label dinamis (fokus ke control Tom Select + popup peringatan bila tidak ada elemen error inline).
  - Menaikkan versi aset ke `app.js?v=9.9` dan `data-asset-ver` / `APP_ASSET_VERSION = '4.1-9.9-3'`.
- Verifikasi: `node --check public/assets/js/app.js`, `php -l app/Views/layouts/{app,auth}.php`, dan PHPUnit `HtmxUxTest` + `CollectionsTest` (`OK (13 tests, 236 assertions)`).
- Catatan: silakan *hard refresh* (`Ctrl + Shift + R`) di browser lokal lalu uji klik **Kirim Setoran** pada popup `Input Ziswaf`.

## 2026-12-28 — Pratinjau langsung (inline preview & lightbox) bukti transfer saat verifikasi

- Menambahkan `ProofStorage::serve()` (`app/Libraries/ProofStorage.php`) untuk menyajikan bukti transfer baik sebagai unduhan (`attachment`) maupun pratinjau langsung (`?inline=1`, `Content-Disposition: inline`, MIME whitelist `image/jpeg`, `image/png`, `image/webp`, `application/pdf`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, max-age=300`) tetap lewat controller terotorisasi tanpa membuka folder `writable/uploads/` ke publik.
- Menghubungkan `DepositController::proof()` dan `RefundController::proof()` ke `ProofStorage::serve()`.
- **Halaman Detail & Verifikasi Setoran** (`app/Views/collections/detail.php`): menampilkan panel **Pratinjau Bukti Transfer** berdampingan dengan form **Verifikasi Setoran (Tahap 2)** di desktop (`<img>` yang dapat diperbesar melalui `<dialog id="proof-lightbox-dialog">` untuk gambar, atau `<iframe>` `SAMEORIGIN` untuk PDF), lengkap dengan tombol **Perbesar**, **Tab Baru**, dan **Unduh**.
- **Antrean Verifikasi & Riwayat Penghimpunan** (`app/Views/collections/history.php`): menambahkan tombol ikon **Lihat bukti transfer** (`?inline=1`, tab baru) di setiap baris.
- **Detail Batch Pengembalian Dana** (`app/Views/refunds/batch_detail.php`): menambahkan panel **Pratinjau Bukti Transfer Pengembalian**.
- Menaikkan versi CSS/HTMX guard ke `tailwind.css?v=4.1`, `data-asset-ver` / `APP_ASSET_VERSION` `4.1-9.8-3` (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`).
- Memperluas uji di `tests/feature/CollectionsTest.php` (header `inline` WebP + `nosniff`, HTML pratinjau & lightbox di `/penghimpunan/{id}`, tombol ikon di `/penghimpunan/verifikasi`, serta penolakan `403` untuk user di luar scope unit).
- Verifikasi: `npm run build:css` (`536ms`), `node --check public/assets/js/app.js`, `php -l` (10 file PHP, 0 error), dan `CollectionsTest.php` (`OK (8 tests, 214 assertions)`).
- Catatan: *iframe* PDF mengandalkan header bawaan `X-Frame-Options: SAMEORIGIN` dari `SecureHeaders`; pratinjau tetap memiliki tombol fallback **Tab Baru** dan **Unduh**.

## 2026-12-28 — Kompresi otomatis bukti transfer gambar ke WebP

- Menambahkan `app/Libraries/ProofStorage.php` *(baru)* menggunakan PHP GD (`imagewebp`, sudah tersedia di PHP 8.3 lokal) untuk mengompres semua bukti transfer gambar (`JPG`/`PNG`/`WebP`) menjadi `.webp` (kualitas `75`, sisi terpanjang maksimal `1600px`, auto-rotasi EXIF untuk foto HP, latar belakang putih untuk PNG transparan, batas keamanan sisi `10000px`/40 MP, dan menghapus berkas asli sementara setelah berhasil). Berkas `PDF` tetap disimpan apa adanya agar teks struk/dokumen tetap tajam.
- Mengintegrasikan `ProofStorage::store()` ke `app/Libraries/DepositService.php` (bukti setoran) dan `app/Libraries/RefundService.php` (bukti transfer pengembalian).
- Memperbarui validasi upload & regex unduhan di `app/Controllers/DepositController.php` dan `app/Controllers/RefundController.php` agar menerima & menyajikan `.webp` (`jpg|png|webp|pdf`, tetap kompatibel dengan file lama), serta memperbarui teks panduan/attribute `accept` di `app/Views/collections/_form_fields.php` dan `app/Views/refunds/unit.php`.
- Menambahkan uji kompresi nyata `testImageProofIsCompressedToWebpAndResizedAndServed` di `tests/feature/CollectionsTest.php`.
- Verifikasi: cek ekstensi GD (`WebP Support: true`), `php -l` (8 file PHP, 0 error), dan `CollectionsTest.php` (`OK (8 tests, 202 assertions)`).
- Catatan: server produksi perlu mengaktifkan dukungan WebP pada ekstensi PHP `gd`; bila tidak tersedia, `ProofStorage` otomatis fallback menyimpan gambar asli tanpa menggagalkan upload.

## 2026-12-28 — Pemisah ribuan titik otomatis pada input nominal setoran & harga Qurban

- Menambahkan `formatThousands()` dan `applyThousandsInput()` di `public/assets/js/collections.js` untuk memberi pemisah titik otomatis (mis. `100.000`, `1.500.000`) saat mengetik maupun saat memuat nilai awal (edit/validasi ulang) pada kolom **Nominal Setoran (Rp)** dan **Harga per Ekor (Rp)**, sekaligus menjaga posisi kursor dan memangkas nol di depan.
- Menaikkan versi aset agar cache browser segar & sinkron HTMX: `collections.js?v=3`, `data-asset-ver="4.0-9.8-3"` (`app/Views/layouts/app.php`), dan `APP_ASSET_VERSION = '4.0-9.8-3'` (`public/assets/js/app.js`).
- Mengubah input uji di `tests/feature/CollectionsTest.php` ke format bertitik (`1.000.000`, `500.000`) untuk memastikan parsing server `CollectionPolicy::amount()` akurat.
- Verifikasi: `node --check public/assets/js/collections.js`, `node --check public/assets/js/app.js`, `php -l app/Views/layouts/app.php`, dan `CollectionsTest.php` (`testStageOneRepeatableRowsSaveWithoutRatesOrAgreement`).
- Catatan: lakukan *hard refresh* (`Ctrl + Shift + R`) bila browser masih menyimpan cache `collections.js?v=2`.

## 2026-12-28 — Sembunyikan kode internal MPZ & tampilkan lokasi pada dropdown/antrean transaksi

- Menambahkan helper `mpz_unit_location()` dan `mpz_unit_label()` (`app/Helpers/mpz_helper.php`) untuk menampilkan format `Nama Unit · Kota, Provinsi` (atau hanya nama unit bila lokasi kosong) tanpa kode internal acak seperti `MPZ-5EE9A4AF80FF3BC5`.
- Menerapkan label lokasi menggantikan kode unit pada:
  - Dropdown & label unit tunggal di form/popup `Input Ziswaf` (`app/Controllers/DepositController.php`, `app/Views/collections/_form_fields.php`).
  - Antrean & workspace `Pengembalian Dana` (`app/Controllers/RefundController.php`, `app/Views/refunds/{index,unit}.php`).
  - Dropdown `Perjanjian & Tarif MPZ` (`app/Controllers/ProgramSettingsController.php`, `app/Views/collections/agreements.php`).
- Menambahkan asersi `mpz_unit_label()` dan `assertDontSee('TEST-A')` di `tests/feature/CollectionsTest.php`.
- Verifikasi: `php -l` (8 file PHP, 0 error) dan `CollectionsTest.php` (`OK (7 tests, 191 assertions)`).
- Catatan: kolom `mpz_units.code` tetap tersimpan di database untuk kebutuhan internal/referensi unik; tidak mengubah skema DB.

## 2026-12-28 — Alur transaksi 3 tahap: Penghimpunan (popup kartu baris), Verifikasi Setoran, & Pengembalian Dana

- **Skema database (migrasi batch 17)**: `app/Database/Migrations/2026-12-28-000020_AddThreeStageRefundFlow.php` *(baru)* membuat tabel `refund_batches` (FK MySQLi, kompatibel SQLite), menambah `deposits.refund_status` (`NOT_READY` default) & `deposits.refund_batch_id`, menambah `deposit_lines.description` & `deposit_lines.default_bps`, serta melakukan *backfill* setoran `APPROVED` lama (`LAZ` → `NO_REFUND`, selainnya → `PENDING_REFUND`).
- **Tahap 1 — `Penghimpunan` (`/penghimpunan/riwayat` + popup `Input Ziswaf`)**:
  - `app/Libraries/CollectionPolicy.php` & `app/Libraries/DepositService.php`: memisahkan penuh input dari persentase LAZ, prasyarat perjanjian, dan rekening tujuan (`account_id`, `agreement_id`, `laz_rp`, `return_rp`, `bps` tetap `NULL` pada Tahap 1); mendukung format baris dinamis (`items[i][code|catalog_id|amount|price|qty|description]`) sekaligus format *map* lama agar kompatibel; membuka Qurban jalur `MPZ` tanpa syarat perjanjian; menambahkan `DEFAULT_BPS`, `defaultBps()`, `parsePercentToBps()`, dan `estimate()`.
  - `app/Views/collections/{_form_fields,form,history}.php` & `public/assets/js/collections.js`: menggabungkan riwayat dengan tombol **`Input Ziswaf`** yang membuka popup modal `#deposit-create-dialog` (membuka ulang otomatis bila validasi gagal lewat flash `reopen_deposit_dialog`); kartu rincian baris dinamis (`Baris #1`, `+ Tambah Baris`, hapus baris saat >1) dengan kolom `Uraian / Keterangan (Opsional)`, `Jenis Akad *` (7 ZISWAF / 9 Ramadan / Qurban LAZ & MPZ), dan `Nominal Setoran (Rp) *` + strip ringkasan `Total Setoran: Rp 0`.
- **Tahap 2 — `Verifikasi Setoran` (`/penghimpunan/verifikasi`)**:
  - `app/Controllers/DepositController.php`, `app/Config/Routes.php`, `app/Views/collections/detail.php`: verifikasi tunggal maupun massal (`POST penghimpunan/verifikasi/massal`) tanpa kewajiban tarif/rekening; `APPROVED` pada Qurban `LAZ` otomatis selesai (`refund_status = NO_REFUND`, `10000 bps` terkunci), sedangkan layanan lain otomatis masuk antrean `PENDING_REFUND`.
- **Tahap 3 — `Pengembalian Dana` (`/pengembalian-dana`)**:
  - `app/Libraries/RefundService.php`, `app/Controllers/RefundController.php`, `app/Views/refunds/{index,unit,batch_detail}.php` *(baru)*: antrean dikelompokkan per 1 Unit MPZ; workspace `/pengembalian-dana/mpz/{unitId}` menampilkan preset **default PRD lama** (`ZAKAT_FITRAH 0%`, `ZAKAT_MAAL 12,5%`, `INFAQ 20%`, `INFAQ_KHUSUS 0%`, `FIDYAH/WAKAF/KEBENCANAAN 100%`, `QURBAN MPZ 10%`) dengan *override* `% Dikelola LAZ` fleksibel (`0–100`, maks. 2 desimal, kalkulasi `BigInt` half-up & badge `Custom`); menolak batch lintas unit / transaksi belum terverifikasi / *double refund* via *optimistic lock*; mewajibkan rekening terverifikasi + tanggal + bukti transfer (`writable/uploads/refunds/`) hanya bila total pengembalian > `Rp0`; menyediakan tab `Riwayat Pengembalian`, detail batch, dan unduh bukti berotorisasi (`refunds.read` atau `collections.read` sesuai unit).
- **Navigasi, helper & sinkronisasi aset**:
  - `app/Controllers/BaseController.php`: menu grup `Penghimpunan` menjadi `Penghimpunan`, `Verifikasi Setoran`, dan `Pengembalian Dana`.
  - `app/Helpers/mpz_helper.php` & `public/assets/css/collections.css`: menambah `mpz_refund_status()` dan gaya badge `.col-refunded`, `.col-pending_refund`, `.col-no_refund`, `.col-not_ready`, `.col-cancelled`.
  - `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`: menyinkronkan versi aset ke `tailwind.css?v=4.0`, `collections.css?v=2`, `collections.js?v=2`, `app.js?v=9.8`, dan `data-asset-ver` / `APP_ASSET_VERSION` `4.0-9.8-2` (mencegah *hard reload* HTMX saat navigasi).
- **Pengujian**: menulis ulang `tests/feature/CollectionsTest.php` mencakup alur lengkap 3 tahap (Tahap 1 baris dinamis tanpa %/perjanjian + popup, Tahap 2 verifikasi tunggal & massal + Qurban `LAZ` `NO_REFUND`, Tahap 3 batch per 1 MPZ, default PRD + *custom override* + badge `Custom`, wajib rekening/bukti bila `K > 0` dan bebas rekening/bukti bila `K = 0`, blokir lintas unit & *double refund*, audit `REFUND_BATCH_CREATE`, unduh bukti `DownloadResponse`, serta isolasi `Mitra MPZ` & `Koordinator Regional` *read-only*).

Verifikasi:
- `php spark migrate` (batch 17 — `AddThreeStageRefundFlow`), `php spark migrate:status`, `php spark db:table refund_batches`: berhasil pada MySQLi lokal `sistem_mpz`.
- `npm run build:css` (`408ms`), `node --check public/assets/js/collections.js`, `node --check public/assets/js/app.js`, `php -l` (19 file PHP): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **`OK (55 tests, 1305 assertions, 25.991s)`**.

Catatan:
- `Koordinator Regional` tetap *read-only* sesuai konfirmasi sebelumnya (hanya memantau riwayat setoran dan pengembalian dana unit binaannya).
- Disarankan cek visual interaksi popup `Input Ziswaf`, tambah/hapus baris dinamis, serta kalkulasi langsung `% LAZ ↔ % Kembali MPZ` di halaman `/pengembalian-dana/mpz/{unitId}` pada browser lokal (`Ctrl + Shift + R` untuk memuat aset versi `4.0-9.8-2`).

## 2026-12-28 — Sidebar collapsible/minimizable (mode ikon) dengan tooltip & scroll independen

- **Minimize / Expand Sidebar (`>=960px`)** (`public/assets/css/{tokens,app}.css`, `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`):
  - Menambah token `--sidebar-w-collapsed: 72px` dan tombol toggle mengambang `#sidebarCollapseBtn` di tepi kanan sidebar (dengan rotasi ikon `chevron_left` 180°, `aria-expanded`, dan pintasan keyboard `Ctrl+B` / `Cmd+B`).
  - Menyimpan preferensi pengguna di `localStorage` (`mpz_sidebar_collapsed`) lengkap dengan skrip inline kecil di `<head>` agar tidak terjadi kedipan lebar saat muat ulang.
  - Di mode ringkas (`html.sidebar-collapsed`), lebar sidebar menyusut ke `72px`, konten utama melebar halus (`padding-left`), teks label disembunyikan secara visual namun tetap ramah *screen reader*, pemisah antar grup menjadi garis halus, dan tooltip mengambang `#sidebarTooltip` muncul otomatis saat *hover*/*focus* tanpa terpotong `overflow`.
  - `.sidebar-nav` kini memiliki *scroll* independen dengan *scrollbar* tipis gelap sehingga header logo serta footer (`Ganti Password` / `Keluar Akun`) selalu tersemat di tempat.
  - Memicu `resize` setelah transisi agar peta `/maps` otomatis mengisi ruang baru; menghormati `prefers-reduced-motion`; *drawer* mobile (`<960px`) tetap tampil penuh.
  - Versi aset dinaikkan ke `tailwind.css?v=3.9`, `app.js?v=9.8`, `data-asset-ver="3.9-9.8-1"`.
- Verifikasi: `npm run build:css`, `node --check public/assets/js/app.js`, `php -l`, dan PHPUnit `HtmxUxTest` + `UserManagementTest`.
- Catatan: silakan cek visual animasi minimize/tooltip di browser lokal pada layar desktop dan mobile.

## 2026-12-28 — Penyeragaman dropdown Tom Select di Manajemen Pengguna

- Mengubah seluruh dropdown yang masih native pada `app/Views/access/users.php` (`#usr_role_code`, `#usr_status`, `#add_usr_role`, `#edit_usr_role`, `#add_koord_prov_quick`, `#edit_koord_prov_quick`) agar memakai `tw-select` + `data-tom-select="1"` seragam dengan dropdown `Provinsi` pada form Data MPZ.
- Memperbarui `public/assets/js/app.js?v=9.7` (`data-asset-ver="3.8-9.7-1"` di `app/Views/layouts/{app,auth}.php`): `getRoleCode()` membaca `<option>` aman lintas Tom Select/native, reset provinsi memakai `tomselect.clear(true)`, serta `[data-user-edit-open]` menyinkronkan nilai & status `disable()`/`enable()` pada `role_id` melalui API Tom Select saat mengedit akun (termasuk proteksi *self-superadmin*).
- Verifikasi: `npm run build:css`, `node --check public/assets/js/app.js`, `php -l`, serta PHPUnit `UserManagementTest` + `RbacAndRegionalCoordinatorTest`.
- Catatan: cek manual interaksi klik/ketik Tom Select di dalam modal Tambah/Edit Admin pada browser lokal.

## 2026-12-28 — Modul Sekolah Internal (Sekolah Al Azhar, 235 sekolah) & perbaikan kontras hover tombol hak akses

- **Perbaikan bug kontras hover pada matriks `Hak Akses Menu` (`app/Views/access/users.php`)**:
  - Menambahkan varian `peer-checked:hover:*` dan `peer-disabled:hover:*` pada pil radio `Tidak Ada` (`slate-800`), `Baca` (`sky-800`), dan `Kelola` (`royal-blue-hover`) agar teks putih tetap kontras saat kursor berada di atas opsi yang sudah terpilih.
- **Modul Direktori `Sekolah Al Azhar` (`/sekolah-al-azhar`)**:
  - Mengekstrak 235 baris sekolah dari sheet `Kontak` file Excel yang diunggah (`Kontak_Sekolah_Al_Azhar_YPI.xlsx`) ke `app/Data/al_azhar_schools.json` *(baru)* dengan angka nol di depan tetap utuh pada telepon/NPSN serta tautan Google Maps dan profil sumber yang divalidasi (`https://`). Rincian terverifikasi: `61` `YPI Al Azhar`, `171` `Indikasi mitra`, `3` `Perlu konfirmasi`; `67` `TK`, `74` `SD`, `62` `SMP`, `32` `SMA`; `20` provinsi; `7` NPSN kosong.
  - Migrasi batch 16 (`app/Database/Migrations/2026-12-28-000019_CreateInternalSchoolsTable.php` *baru*): membuat tabel `internal_schools` (`mpz_unit_id` dan `partnered_by` bertipe `BIGINT(20) UNSIGNED NULL` sesuai `mpz_units.id`, FK `ON DELETE SET NULL` khusus MySQLi, kompatibel SQLite), mengisi 235 sekolah awal sebagai `Belum Mitra`, serta memperbarui preset `roles.permissions_json` agar `super_admin` dan `admin_laz` memperoleh izin `schools.read` / `schools.manage`.
  - `app/Database/Seeds/InternalSchoolSeeder.php` & `app/Models/InternalSchoolModel.php` *(baru)*: seeder idempoten (cocok berdasarkan `npsn`, lalu `name + level`) yang tidak menimpa `mpz_unit_id` maupun status kemitraan yang sudah ada.
  - `app/Libraries/PermissionCatalog.php`, `app/Controllers/BaseController.php`, `app/Config/Routes.php`: menambahkan menu `Sekolah Al Azhar` di grup `Manajemen MPZ` (ikon `school`, izin `schools.read` / `schools.manage`, *default* aktif untuk `Superadmin` & `Admin LAZ`, terkunci nonaktif untuk `Koordinator Regional` dan `Mitra MPZ`).
  - `app/Controllers/InternalSchoolController.php` & `app/Views/schools/index.php` *(baru)*:
    - Strip KPI ringkasan, pencarian & filter HTMX (`q`, `level`, `source_group`, `province`, `partner_status`, `per_page`), tabel desktop + kartu mobile, dialog **Detail Kontak & Sumber** (termasuk email rujukan & catatan).
    - Deteksi duplikat otomatis terhadap `mpz_units` aktif (berdasarkan `npsn`/`legacy_ref` atau nama ternormalisasi) dengan opsi **Tautkan ke MPZ yang sudah ada** vs buat unit baru.
    - Aksi tunggal **Jadikan Mitra** (`INTERNAL` [`Mitra`/`Cabang`] disarankan untuk `YPI Al Azhar`, pilihan eksplisit wajib untuk kelompok lain; email `Rujukan` tidak pernah disalin ke `mpz_units.email`; `foundation_name` otomatis `YPI Al Azhar` bila tersedia di master), **Jadikan Mitra Massal** untuk banyak sekolah sekaligus, dan **Lepas Tautan** tanpa menghapus data unit MPZ. Akun login tidak dibuat otomatis agar tetap terpusat di daftar *Unit MPZ Belum Punya Akun*.
  - `public/assets/js/app.js?v=9.6`, `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`: menambah handler dialog detail/partner, toggle kanal internal, seleksi massal, dan menaikkan versi aset ke `tailwind.css?v=3.8`, `app.js?v=9.6`, `data-asset-ver="3.8-9.6-1"`.
- **Pengujian**:
  - Menambah `tests/feature/InternalSchoolTest.php` *(baru)*: 235 sekolah & idempotensi seeder, RBAC & sidebar, filter, partnering tunggal/duplikat/link/bulk, pencegahan salin email rujukan, lepas tautan, serta kelas hover kontras tombol hak akses.

Verifikasi:
- `php spark migrate` (batch 16 — `CreateInternalSchoolsTable`) & `php spark db:seed InternalSchoolSeeder`: berhasil pada database lokal `sistem_mpz` (kolom FK `BIGINT UNSIGNED` selaras `mpz_units.id`).
- `npm run build:css` (`454ms`), `node --check public/assets/js/app.js`, `php -l` (12 file PHP), verifikasi output `peer-checked\:hover` di `public/assets/css/tailwind.css`: **0 error**.
- PHPUnit: **49/49 tes lama lulus** (run penuh sebelum perbaikan 3 setup line pada test baru) + `InternalSchoolTest` **`OK (4 tests, 63 assertions)`**. Total: **53 tes lulus**.

Catatan:
- Belum ada fitur unggah ulang Excel langsung dari UI (impor ulang saat ini melalui `InternalSchoolSeeder` dengan JSON terbarui); fitur upload `.xlsx` bisa ditambahkan bila dibutuhkan.
- Pastikan memeriksa tampilan modal Tambah/Edit Admin (hover pil hak akses) dan halaman `/sekolah-al-azhar` secara visual di browser lokal.

## 2026-12-28 — Penyederhanaan RBAC: hak akses menu per akun & MPZ binaan Koordinator terpadu di Manajemen Pengguna

- **Penyatuan ke `Manajemen Pengguna` (`/akses/pengguna`)**:
  - Menghapus halaman/menu terpisah `Hak Akses Modul` (`/akses/hak-akses`) dan `Grup / Regional MPZ` (`/akses/grup-mpz`) beserta route lama `akses/pengguna/(:num)/penugasan` dan `akses/penugasan/(:num)/cabut` (`app/Config/Routes.php`, `app/Controllers/BaseController.php`).
  - Menghapus `app/Controllers/{RoleAccessController,MpzGroupController}.php` dan `app/Views/access/{roles,groups}.php`. Tabel DB `mpz_groups`, `mpz_group_members`, dan kolom `user_role_assignments.scope_group_id` tetap dipertahankan demi kompatibilitas historis.
- **Hak akses menu per akun (`Tidak Ada` / `Baca` / `Kelola`)**:
  - Migrasi batch 15 (`app/Database/Migrations/2026-12-28-000018_AddCustomPermissionsToUsers.php` *baru*): menambah kolom nullable `users.custom_permissions_json` dan menyegarkan `roles.permissions_json` untuk 4 peran aktif (termasuk izin terpisah `maps.read`).
  - `app/Libraries/PermissionCatalog.php`: menyederhanakan matriks menjadi 12 baris menu sidebar (`Tidak Ada` / `Baca` / `Kelola`) dengan peran sebagai *default preset*, `users.manage`/`roles.manage` terkunci khusus `super_admin`, dan `koordinator_regional` terkunci *read-only* tanpa `audit.read` serta mendukung cakupan langsung `UNIT` (tetap *fail closed* bila `GLOBAL`).
  - `app/Models/UserModel.php`, `app/Libraries/AuthService.php`, `app/Controllers/MapsController.php`: membaca `custom_permissions_json` per akun untuk `admin_laz` dan `koordinator_regional` (selalu disanitasi ulang via `sanitizeRuntimePermissions()`), serta memisahkan route `maps` ke izin `maps.read`.
- **Modal Tambah/Edit Admin terpadu & pilih cepat MPZ binaan per provinsi**:
  - `app/Controllers/UserAccessController.php` & `app/Views/access/users.php`: menyatukan 1 peran utama + matriks 12 menu (`menu_modes[]`) + pemilih langsung unit MPZ binaan (`scope_unit_ids[]` + tombol bantu pilih cepat per Provinsi) di dalam modal **Tambah / Edit Admin**, menghapus modal `Kelola Role` terpisah, menampilkan ringkasan badge akses menu & jumlah MPZ binaan di tabel/kartu mobile, dan menjaga proteksi *anti-lockout* (`super_admin` tidak dapat menurunkan peran diri sendiri atau menonaktifkan `super_admin` aktif terakhir). Tab `Pengguna MPZ` tetap ringkas tanpa matriks modul.
  - `public/assets/js/app.js?v=9.5`, `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`: mengganti handler `data-perm-group-toggle`/`data-add-role-scope` dengan `[data-role-access-form]`, `[data-reset-role-modes]`, `[data-province-quick-add]`, dan pengisian otomatis saat Edit Admin; menaikkan versi aset ke `tailwind.css?v=3.7` / `app.js?v=9.5` / `data-asset-ver="3.7-9.5-1"`; memperbaiki pengecekan submit `data-mpz-required="1"` agar mengabaikan select tersembunyi/nonaktif.
- **Dashboard Koordinator & PRD**:
  - `app/Controllers/DashboardController.php` & `app/Views/dashboard/index.php`: mengganti kartu KPI `Grup Binaan` / `Wilayah Binaan` menjadi `MPZ Binaan`, `MPZ Aktif`, dan `Provinsi` (dihitung murni dari `$assignedUnits`), serta menyelaraskan tombol `Buka Maps` dengan `maps.read`.
  - `PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md`: menyelaraskan deskripsi pengaturan hak akses (§2, §4.2, §5.2, §6.10.1, §7.5, §9, §10.2) ke alur terpadu per akun di `Manajemen Pengguna` tanpa mengubah isi baru (`Koordinator Pusat`, `Data Sekolah`, `Dashboard Regional/User`, `Regional` otomatis/manual, dan 9 gambar base64).
- **Pengujian**:
  - Menulis ulang `tests/feature/RbacAndRegionalCoordinatorTest.php` untuk menguji penghapusan `/akses/hak-akses` & `/akses/grup-mpz` (`404`), isolasi `menu_modes` antar akun `admin_laz`, perlindungan *tamper* DB & *anti-lockout* `super_admin`, isolasi *read-only* `koordinator_regional` berbasis `scope_unit_ids[]`, dan `HX-Redirect`.
  - Menyelaraskan `tests/feature/UserManagementTest.php` dan `tests/feature/MpzCrudAndPicLoginTest.php` ke alur unified Edit pengguna serta izin `maps.read` (`mpz` → `403`, `koordinator_regional` dengan `maps.read` → hanya unit binaannya).

Verifikasi:
- `php spark migrate` (batch 15 — `AddCustomPermissionsToUsers`) & `php spark migrate:status`: berhasil.
- `npm run build:css` (`426ms`), `node --check public/assets/js/app.js`, `php -l` (14 file PHP): **0 error**.
- Pemeriksaan panjang 9 gambar base64 di `PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md`: identik (`40564,38708,104568,28956,37404,51924,26156,78092,36324`).
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **OK (49 tests, 1.136 assertions, 26.1s)**.

Catatan:
- Ditemukan perbedaan antara keputusan konfirmasi sebelumnya (`koordinator_regional` *read-only* & nama `Admin LAZ`) dengan pembaruan paralel pada PRD (`Koordinator Pusat` & `Koordinator Regional` dapat menginput setoran). Perubahan PRD kali ini sengaja dibatasi pada mekanisme hak akses agar tidak menimpa spesifikasi baru tersebut; perlu konfirmasi sebelum membangun modul transaksi 3 tahap.
- Belum dilakukan uji interaksi browser visual pada modal Tambah/Edit Admin (Tom Select multi-unit + pilih cepat per provinsi); disarankan dicek manual lewat server lokal.

## 2026-12-28 — PRD: Koordinator Pusat, tiga dashboard, direktori sekolah, dan regional otomatis/manual

- Memperbarui `PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md` (§1, §2, §4.2, §5.2, §6.10, §7.5, §8–§12):
  - Peran `Admin LAZ` berganti nama menjadi `Koordinator Pusat`; `Koordinator Regional` dapat menginput setoran untuk MPZ di regionalnya.
  - Menambah Dashboard Umum, Regional, dan User; direktori 235 sekolah dengan aksi `Jadikan Mitra`; regional otomatis dari provinsi dengan pilihan manual; campaign opsional; `Kanal` sebagai pengganti nama `Afiliasi`.
  - Verifikasi Setoran tetap menu terpisah. Layanan Ramadan, Qurban, dan ZISWAF tetap dipakai. `Fidyah` ditetapkan tersendiri, di luar kelompok Zakat/Infak/Wakaf/Kemanusiaan. `Koordinator Pusat` (Admin LAZ) boleh memverifikasi setoran yang ia input sendiri; `Koordinator Regional` tidak boleh memverifikasi setoran apa pun.
- Verifikasi: bagian `[As-Is]` dibandingkan baris per baris dengan versi sebelumnya. Tidak ada tes aplikasi karena kode tidak diubah.
- Catatan: kode saat ini belum mengikuti PRD baru (peran masih `admin_laz`, `koordinator_regional` masih *read-only*, regional dan grup masih terpisah). Keputusan terbuka tercatat di PRD §12.

## 2026-12-28 — Implementasi RBAC 4 peran, matriks hak akses per grup modul, Grup/Regional MPZ, dan penguatan autentikasi CI 4.7

- **Katalog izin & 4 peran sistem (`app/Libraries/PermissionCatalog.php` *baru*, `app/Database/Migrations/2026-12-28-000017_AlignFourRolesModuleMatrixAndGroupScope.php` *baru*, `app/Database/Seeds/CoreSeeder.php`, `app/Models/{RoleModel,UserRoleAssignmentModel}.php`)**:
  - Menetapkan 4 peran aktif sesuai PRD §4.2: `super_admin` (`GLOBAL`, seluruh izin terkunci aktif / *anti-lockout*), `admin_laz` (`GLOBAL`, default operasional PRD dengan `roles.manage` terkunci nonaktif), `koordinator_regional` (wajib *read-only*, terkunci cakupan `GROUP`/`REGION` binaan), dan `mpz` (terkunci cakupan `UNIT`).
  - Mengelompokkan izin ke dalam 7 Grup Modul PRD §5.2 (`utama`, `manajemen_mpz`, `penghimpunan`, `verifikasi`, `pengembalian`, `program_laporan`, `tata_kelola`).
  - Migrasi batch 14 menambah `roles.is_active` dan `user_role_assignments.scope_group_id` (FK ke `mpz_groups.id` khusus MySQLi, kompatibel SQLite untuk tes), mengarsipkan peran lama (`manajemen`, `verifikator`, `keuangan_pencatat`, `keuangan_pengesah` → `is_active = 0`) tanpa menghapus baris FK historis, serta memigrasikan penugasan aktif peran lama ke `admin_laz` agar pengguna tidak terkunci.
- **Penguatan Autentikasi, Sesi, dan Filter (terverifikasi dokumentasi resmi CodeIgniter `v4.7.6` via Context7)**:
  - `app/Config/Session.php`: mengaktifkan `$regenerateDestroy = true` agar data sesi lama langsung dimusnahkan saat rotasi ID sesi.
  - `app/Libraries/AuthService.php`: menambah proteksi timing-equalization saat user tidak ditemukan (`TIMING_DUMMY_HASH`), `password_needs_rehash()` otomatis saat login, filter `r.is_active = 1`, sanitasi runtime per peran (mencegah `roles.manage` di luar `super_admin`, mencegah izin tulis pada `koordinator_regional`, *fail closed* bila `scope_type` di DB melanggar peran), serta resolusi cakupan `GROUP` (`mpz_group_members` aktif) dan `REGION` (`mpz_units.region_id` + `region_memberships` aktif). Menambah `accessibleGroupIds()` dan `accessibleRegionIds()`.
  - `app/Controllers/AuthController.php`: memanggil `session()->regenerate(true)` setelah penggantian kata sandi.
  - `app/Filters/PermissionFilter.php`: menyamakan penanganan sesi habis HTMX (`200` + `HX-Redirect`), pengecekan `must_change_password`, serta pembacaan path `IncomingRequest::getPath()`.
  - `app/Controllers/{MpzBankAccountController,MpzUnitController}.php`: memperketat `canAccessUnit()` pada mutasi agar memakai izin spesifik (`bank_accounts.manage`, `bank_accounts.verify`, `mpz.manage`).
- **Halaman Hak Akses Modul (Superadmin) & Grup/Regional MPZ**:
  - `app/Controllers/RoleAccessController.php` & `app/Views/access/roles.php` *(baru)*: matriks izin per peran yang dikelompokkan per grup modul lengkap dengan checkbox grup induk (`indeterminate`), tombol *Reset Default PRD*, kunci *anti-lockout* untuk `super_admin`, pembatasan *read-only* untuk `koordinator_regional`, dan audit `ROLE_PERMISSIONS_UPDATE`/`ROLE_PERMISSIONS_RESET`.
  - `app/Controllers/MpzGroupController.php` & `app/Views/access/groups.php` *(baru)*: CRUD `Grup / Regional MPZ`, sinkronisasi anggota MPZ berbasis riwayat (`valid_from`/`valid_to`), penugasan `Koordinator Regional` (`users.manage`), serta tampilan *read-only* terisolasi bagi `koordinator_regional`.
  - `app/Controllers/UserAccessController.php` & `app/Views/access/users.php`: menyaring `roles` aktif, mendukung cakupan `GROUP` & multi-select `Grup/Regional` atau `Wilayah` untuk `koordinator_regional`, memvalidasi kesesuaian peran-cakupan di server, dan melindungi akun `super_admin` aktif terakhir dari penonaktifan/pencabutan.
  - `app/Controllers/{BaseController,DashboardController}.php`, `app/Views/dashboard/index.php`, `app/Config/Routes.php`: menambah menu `Grup / Regional MPZ` & `Hak Akses Modul`, tampilan khusus `Beranda Koordinator Regional` (tanpa bocoran angka global), penanganan aman bila `dashboard.view` dinonaktifkan (`dashboardDisabled => false` eksplisit mencegah kebocoran `saveData` CI4), serta memperbarui `public/assets/js/app.js?v=9.4` dan `tailwind.css?v=3.6` (`data-asset-ver="3.6-9.4-1"`).
- **Penyelarasan PRD & Pengujian**:
  - Memperketat tabel §5.2 pada `PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md` agar `Input Setoran` terkunci *read-only* bagi `Koordinator Regional`.
  - Menambah `tests/feature/RbacAndRegionalCoordinatorTest.php` *(baru)* dan menyelaraskan `tests/feature/{CollectionsTest,CoreSystemTest,HtmxUxTest,UserManagementTest}.php` dengan default hak akses 4 peran PRD.

Verifikasi:
- Context7 (`npx ctx7@latest library/docs /codeigniter4/userguide/v4.7.6`): memverifikasi API sesi (`regenerate`, `destroy`, cookie `HttpOnly`/`SameSite`) dan filter rute berargumen.
- `npm run build:css` (`492ms`), `node --check public/assets/js/app.js`, dan `php -l` (26 file PHP terkait): **0 error**.
- `php spark migrate` (batch 14 — `AlignFourRolesModuleMatrixAndGroupScope`) & `php spark migrate:status` pada database lokal `sistem_mpz`: lulus; peran lama terarsip (`is_active = 0`), akun `keuangan` termigrasi mulus ke `admin_laz`, dan akun MPZ tetap utuh.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **OK (49 tests, 1.118 assertions, 21.5s)**.

Catatan:
- Alur 3 tahap transaksi (`Input Setoran` tanpa persen → `Modul Verifikasi` → `Modul Pengembalian Dana` batch per MPZ dengan default PRD lama & custom persen) dijadwalkan pada tahap implementasi berikutnya; izin `refunds.read` & `refunds.manage` sudah disiapkan di `PermissionCatalog`.
- `CoreSeeder` kini menyertakan akun bootstrap `koordinator` (`REG-JATENG`, sandi `password`) khusus `development`/`testing`; seeder tidak dijalankan ulang otomatis pada DB lokal agar kata sandi akun dev yang sudah diubah tidak tertimpa.

## 2026-12-28 — Revisi spesifikasi PRD: alur 3 tahap transaksi, Modul Pengembalian Dana (default PRD lama & custom persen, batch per MPZ), serta tata kelola 4 peran & grup modul

- **Pembaruan spesifikasi produk (`PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md`)**:
  - **§1–§2 (Tujuan & Ruang Lingkup)**: menyelaraskan panduan pembacaan `[As-Is]` vs `[To-Be]` dan merumuskan cakupan alur transaksi 3 tahap beserta 4 peran target.
  - **§4.2 & §5.2 (Tata Kelola 4 Peran, Pengaturan Hak Akses Modul, & Grup Regional)**:
    - Menetapkan 4 peran target: `Superadmin` (akses global penuh ke seluruh modul, *anti-lockout*), `Admin LAZ` (akses modul operasional sesuai matriks izin), `Koordinator Regional` (pemantauan *read-only* terhadap MPZ dalam grup/regional binaannya), dan `MPZ` (terkunci pada unit miliknya sendiri).
    - Menambahkan spesifikasi **Pengaturan Hak Akses Modul** di Superadmin yang dikelompokkan berdasarkan 7 **Grup Menu/Modul**, serta **Pengelompokan MPZ ke Grup/Regional** untuk penugasan Koordinator Regional.
  - **§6.4, §6.6, §6.7, & §6.10 (Spesifikasi Fungsional 3 Tahap)**:
    - **Tahap 1 — Input Setoran (§6.10.2)**: MPZ atau Admin LAZ/Superadmin menginput rincian nominal per akad/item Qurban dan unggah bukti TF ke LAZ **tanpa** kolom/perhitungan persentase LAZ maupun prasyarat perjanjian tarif.
    - **Tahap 2 — Modul Verifikasi Setoran (§6.10.3)**: modul terpisah bagi Admin LAZ/Superadmin untuk memvalidasi bukti TF dan nominal setoran masuk (`Disetujui`, `Revisi`, `Ditolak` tunggal/bulk) tanpa input persen LAZ maupun bukti pengembalian; transaksi `Disetujui` otomatis masuk ke antrean `Modul Pengembalian Dana` (kecuali `Qurban Melalui LAZ` yang 100% katalog LAZ).
    - **Tahap 3 — Modul Pengembalian Dana (§6.10.4)**: modul baru tempat Admin LAZ memilih 1 atau beberapa transaksi sekaligus (grup/batch milik 1 MPZ yang sama), memuat tarif **default PRD lama** (`Fitrah 0%`, `Maal 12,5%`, `Infaq 20%`, `Infaq Khusus 0%`, `Fidyah/Wakaf/Kebencanaan 100%`, `Qurban Melalui MPZ 10%`) yang **dapat di-custom** per rincian saat pencairan, lalu mencatat Rekening Tujuan MPZ terverifikasi, Tanggal Transfer, dan Bukti TF Pengembalian (atau konfirmasi tanpa bukti bila `K = Rp0`).
    - **§6.10.5 (Filter, Estimasi Kewajiban, & Dashboard)**: menetapkan penggunaan estimasi berbasis tarif default PRD lama untuk setoran terverifikasi yang masih `Menunggu Pengembalian`, serta angka final setelah diproses di `Pengembalian Dana`.
  - **§7.5, §8, §9, §10.2, & §11**: menambahkan diagram alur Mermaid 3 tahap `[To-Be]`, memperbarui kamus data (`refund_batch`, status pengembalian terpisah, matriks grup modul, grup regional), pengamanan RBAC sisi server, 10 skenario kriteria penerimaan baru, dan ringkasan perubahan arsitektur dari aplikasi acuan.

Verifikasi:
- Pemeriksaan struktur dokumen (`quick_outline`): seluruh heading `§1`–`§11` (`653` baris) dan 2 blok diagram `mermaid` tertutup valid.
- Pemeriksaan integritas PowerShell pada `PRD-Sistem-Layanan-Terpadu-Kemitraan-MPZ-Al-Azhar.md`: **9/9** gambar base64 `[As-Is]` utuh dengan panjang byte identik (`40740, 38893, 104761, 29124, 37583, 52092, 26306, 78266, 36462`), dan **0** sisa frasa kontrak lama yang bertentangan.

Catatan:
- Tahap ini khusus memfinalkan dokumen spesifikasi PRD sesuai kesepakatan dengan pengguna; implementasi migrasi skema, RBAC 4 peran + matriks modul, perombakan `Input Setoran`/`Verifikasi`, dan pembuatan `Modul Pengembalian Dana` pada kode aplikasi CI4 dilakukan pada tahap pekerjaan berikutnya (saat `CHANGELOG.md` juga ikut diperbarui).

## 2026-12-24 — Input ZISWAF, verifikasi pengajuan dan perjanjian MPZ

- Migrasi `app/Database/Migrations/2026-12-24-000016_CreateCollections.php` menambah perjanjian, tarif, katalog, setoran, rincian dan riwayat keputusan. Izin peran diselaraskan di `app/Database/Seeds/CoreSeeder.php`. `app/Libraries/AuthService.php` membatasi unit menurut izin dari penugasan yang sama.
- Navigasi dan dashboard memisahkan Penghimpunan dari Program di `app/Config/Routes.php`, `app/Controllers/{BaseController,DashboardController,ProgramController,ProgramSettingsController}.php` dan `app/Views/{dashboard/index,master/program,master/services}.php`. Periode dan persentase umum lama tidak digunakan untuk setoran baru.
- `app/Controllers/DepositController.php` dan `app/Libraries/{CollectionPolicy,DepositService}.php` menangani pengajuan, validasi tarif sesuai tanggal setor, dua jalur Qurban, transaksi database, pemeriksaan versi, audit dan bukti privat di `writable/uploads/deposits/`. Pembagian memakai rupiah bulat dan pembulatan per rincian. Tarif kosong menunda persetujuan.
- Antarmuka responsif di `app/Views/collections/`, `app/Helpers/mpz_helper.php`, `app/Views/layouts/{app,auth}.php`, `public/assets/css/collections.css` dan `public/assets/js/{app,collections}.js`. Riwayat dapat disaring menurut tanggal, layanan, afiliasi, status, nama dan keterangan.
- Tes di `tests/feature/{CollectionsTest,MpzCrudAndPicLoginTest}.php` mencakup batas akses, input ulang, revisi, pembatalan, rekening terverifikasi, tarif kosong, perubahan perjanjian dan penguncian setelah disetujui.

Verifikasi: `php spark migrate` dan `php spark migrate:status` berhasil pada development (batch 13). `php -l` untuk file PHP terkait serta `node --check` untuk kedua berkas JS berhasil. `php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result` lulus 45 tes dan 1.007 asersi. Chrome dengan SQLite terpisah menguji desktop dan ponsel, peran admin dan mitra, input tiga layanan, dua jalur Qurban, pergantian layanan, validasi dan unduh bukti, permintaan revisi, kirim ulang, persetujuan, serta pengaturan tarif dan katalog.

Catatan: Satu unit aktif per pengajuan. Admin mengisi tarif dan katalog resmi. Pengajuan ZISWAF boleh dikirim tanpa rekening, Ramadan dan Qurban melalui MPZ memerlukan rekening saat input. Jika ada hak MPZ, rekening terverifikasi wajib sebelum persetujuan. Pencatatan transfer, saldo pengembalian dan gabungan unit belum termasuk. Rute master lama dipertahankan untuk kompatibilitas.

## 2026-12-24 — Grup menu Program dipisah menjadi ZISWAF, Amaliyah Ramadhan, dan Amaliyah Qurban dengan layanan menyesuaikan program

- **Helper konversi persen → bps (`app/Libraries/FinancialCalculator.php`)**: tambah `formatBpsInput(int $bps)` dan `parsePercentToBps(string $raw)` (integer murni tanpa floating-point, menerima koma/titik desimal Indonesia `12,5` / `12.5` hingga 2 desimal, rentang `0–100%`).
- **Route, navigasi, & controller (`app/Config/Routes.php`, `app/Controllers/BaseController.php`, `app/Controllers/ProgramController.php`, `app/Views/dashboard/index.php`)**:
  - Sidebar grup **Program** kini menampilkan 3 menu: **ZISWAF** (`/program/ziswaf`), **Amaliyah Ramadhan** (`/program/ramadan`, menerima alias `/program/ramadhan`), dan **Amaliyah Qurban** (`/program/qurban`).
  - Tambah route `GET program`, `GET program/(:segment)`, `POST master/layanan/(:num)/update`, `POST master/periode/(:num)/update`, dan `POST master/akad/(:num)/update` sambil mempertahankan seluruh route `master/layanan`, `master/periode`, dan `master/akad` (kompatibel mundur termasuk `HtmxUxTest`).
  - `GET /master/periode` diarahkan ke `/program/ziswaf` dan `GET /master/periode/{id}/akad` diarahkan ke `/program/{slug}?period={id}` agar seluruh manajemen Program memakai satu antarmuka terpadu.
  - `storeAkad()` & `updateAkad()` menerima input persen `default_laz_percent` (fallback ke `default_laz_bps` pada `storeAkad()` bila persen tidak dikirim), dan `updateService()`/`updatePeriod()`/`updateAkad()` mencatat audit log (`SERVICE_UPDATE`, `PERIOD_UPDATE`, `AKAD_RULE_UPDATE`).
  - Tautan dashboard diarahkan ke `program/ziswaf`.
- **Tampilan Tailwind v4 & preview persen live (`app/Views/master/program.php` *baru*, `app/Views/master/services.php`, `public/assets/js/app.js?v=9.2`)**:
  - Halaman terpadu `master/program.php` dengan tab switcher `ZISWAF` / `Amaliyah Ramadhan` / `Amaliyah Qurban` (+ program kustom bila ditambah), 3 kartu ringkasan, pemilih periode + modal tambah/edit/ubah status periode, serta tabel/kartu mobile layanan dengan visual bar split `Porsi LAZ / Kembali`, badge rekening kembali, modal tambah/edit layanan berbasis input **Porsi LAZ (%)**, serta konfirmasi SweetAlert2 (`hx-boost="false"`) untuk `Sahkan` dan `Cabut`.
  - Halaman **Kelola Program** (`master/services.php`) diperbarui ke Tailwind v4 lengkap dengan modal Tambah/Edit Program, toggle status dengan konfirmasi, dan tautan langsung `Buka`.
  - `app.js?v=9.2` menambahkan preview live `Kembali ke Mitra: X% · Y bps` pada `[data-percent-bps-form]`; Tailwind CSS di-rebuild (`tailwind.css?v=3.5`, `data-asset-ver="3.5-9.2"` di `layouts/{app,auth}.php` dan `errors/html/error_403.php`).
- **Pengujian (`tests/feature/CoreSystemTest.php`)**: tambah `testProgramPagesShowMatchingServicesAndAcceptPercentInput()` (kasus batas `parsePercentToBps`, pemisahan layanan per program, alias `/program/ramadhan`, redirect legacy `master/periode`, input/edit persen `15,25%` → `1525 bps`, penolakan `150%`, edit periode/program, serta pembatasan `403` untuk `keuangan`).

Verifikasi:
- `npm run build:css` (`828ms`), `node --check public/assets/js/app.js`, dan `php -l` (9 file PHP): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **OK (40 tests, 923 assertions, 17.535s)**.
- Browser langsung (read-only, **0 error konsol**, **0 request ≥ 400**):
  - Sesi `superadmin`: `/program/ziswaf` (8 layanan tanpa `Zakat Fitrah`/`Qurban`), `/program/ramadan` (9 layanan termasuk `Zakat Fitrah`), `/program/qurban` (2 layanan khusus Qurban), dan `/master/layanan` (3 program Tailwind v4); tombol mutasi tersembunyi sesuai permission `superadmin` (`programs.read` saja).
  - Sesi `admin.laz` di `/program/ziswaf`: tombol `Tambah Periode`, `Tambah Layanan` (header & tabel), `Edit Periode`, 8 tombol `Edit`, dan 8 tombol `Cabut` tampil normal; modal `#add-akad-dialog` dengan input `15,5` memperbarui preview menjadi `Kembali ke Mitra: 84,5% · 1.550 bps`; modal **Edit Zakat Maal** terisi `12,5` dengan preview `Kembali ke Mitra: 87,5% · 1.250 bps`.

## 2026-12-24 — Validasi kata sandi kosong di form login & kosongkan password saja saat gagal

- **Validasi sisi klien (`public/assets/js/app.js?v=9.1`)**:
  - Form `#loginForm` kini memvalidasi input sebelum submit (meski memakai `novalidate`): jika username/email kosong → cegah submit, tampilkan alert `Masukkan username atau email dan kata sandi Anda.` / `Masukkan username atau email Anda.`, dan fokus ke `#identifier`; jika kata sandi kosong/spasi → cegah submit tanpa request ke server, kosongkan `#password`, tampilkan alert `Masukkan kata sandi Anda.`, tandai `aria-invalid="true"`, dan fokus ke `#password`.
  - Alert validasi klien dan `aria-invalid` otomatis hilang saat pengguna mengetik ulang.
  - Saat halaman `/login` tampil ulang dengan `.alert-error` dari server (mis. login salah), `#password` dipastikan kosong dan difokuskan otomatis bila `#identifier` terisi, sementara nilai username/email tetap dipertahankan.
  - Cache-bust dinaikkan ke `app.js?v=9.1` (`data-asset-ver="3.4-9.1"`) di `app/Views/layouts/app.php`, `app/Views/layouts/auth.php`, dan `APP_ASSET_VERSION` di `public/assets/js/app.js`.
- **Fallback sisi server (`app/Controllers/AuthController.php`)**:
  - `login()` kini tetap mengembalikan `login_identifier` dan pesan `Masukkan kata sandi Anda.` bila username/email terisi namun password kosong/spasi (sebelumnya `login_identifier` tidak ikut dipertahankan saat validasi awal gagal).
- **Pengujian (`tests/feature/CoreSystemTest.php`)**: `testLoginAcceptsUsernameOrEmailWithoutFlashingPassword()` diperluas untuk memeriksa submit password kosong (mempertahankan `login_identifier`, tidak meng-flash `_ci_old_input`) dan render ulang halaman `/login` setelah gagal (username tetap terisi, password tidak pernah dikembalikan).

Verifikasi:
- `php -l` (4 file PHP) & `node --check public/assets/js/app.js`: **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **OK (39 tests, 866 assertions, 25.425s)**.
- Browser langsung (`/login`, `app.js?v=9.1`, **0 error konsol**, **0 request ≥ 400**):
  - Submit `#identifier = uji.login` dengan `#password` kosong: **0** request baru (`50 → 50`), alert `Masukkan kata sandi Anda.`, `#identifier` tetap `uji.login`, `#password` fokus + `aria-invalid="true"`; mengetik di `#password` langsung menghapus alert & `aria-invalid`.
  - Submit `#identifier = superadmin` dengan password salah (1 percobaan): kembali ke `/login` dengan alert `Username/email atau kata sandi tidak valid.`, `#identifier` tetap `superadmin`, `#password` kosong & fokus.

## 2026-12-24 — Persetujuan onboarding tidak langsung membuat akun login (menunggu dibuat di Manajemen Pengguna)

- **Alur persetujuan** (`app/Controllers/OnboardingController.php`):
  - `decide()` kini hanya membuat unit **Data MPZ** (beserta penentuan afiliasi oleh LAZ, lokasi, kontak, keanggotaan wilayah opsional, dan rekening terenkripsi berstatus `PENDING` bila ada), lalu menandai permohonan `APPROVED` tanpa membuat atau menautkan akun di `users`/`user_role_assignments`, tanpa mengirim email login, dan tanpa meng-flash `account_credentials_notice`.
  - Menghapus import/dependensi yang tidak lagi dipakai (`AccountNotificationService`, `MpzPicAccessService`, `RoleModel`, `UserModel`).
  - `ONBOARDING_APPROVED` mencatat `account_created: false`; pesan sukses mengarahkan admin ke **Manajemen Pengguna** (centang kirim email saat siap).
- **Status & pintasan akun di Antrean Onboarding** (`app/Controllers/OnboardingController.php`, `app/Views/onboarding/index.php`):
  - `index()` mengecek unit yang sudah disetujui terhadap `user_role_assignments` + `roles` (`mpz`) + `users` (`deleted_at IS NULL`, `status = 'ACTIVE'`) secara portabel MySQL/SQLite, serta mengirim `unitsWithAccount` dan `canCreateAccount` (`users.manage` / `mpz_users.manage`).
  - Label opsi `APPROVED` diperbarui menjadi **Setujui & buat unit Data MPZ (akun dibuat menyusul)**.
  - Baris/kartu/dialog berstatus `Disetujui` kini menampilkan badge **`Menunggu akun`** + tombol **`Buat Akun`** (mengarah ke `/akses/pengguna?tab=mpz&create_unit={unitId}`) bila belum punya akun aktif, atau badge **`Akun aktif`** bila akun sudah dibuat.
- **Pengujian** (`tests/feature/CoreSystemTest.php`): `testPublicOnboardingSubmissionAndAdminApprovalFlow()` diperbarui untuk memverifikasi persetujuan tidak membuat baris `users`, tidak meng-flash `account_credentials_notice`, tidak mencatat audit `ACCOUNT_EMAIL_*`, menampilkan `Menunggu akun` + `create_unit={id}`, lalu berubah menjadi `Akun aktif` setelah akun dibuat manual lewat `POST akses/pengguna` dengan `send_email = 1`.

Verifikasi:
- `php -l` (3 file PHP): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **OK (39 tests, 856 assertions, 34.386s)**.
- Browser langsung (read-only pada `http://localhost:8080/akses/onboarding`): **HTTP 200**, **0 error konsol**, **0 request >= 400** (17 request); baris `ONB-20261224-A6EE` (`yayasan slam merdeka`, sudah berstatus `Disetujui` dari alur sebelumnya) tampil dengan badge `Akun aktif` di daftar dan di modal detail `#onb-dialog-1`. *(Tidak ada baris `Diajukan` maupun `Disetujui` tanpa akun di DB lokal sehingga opsi `akun dibuat menyusul`, badge `Menunggu akun`, dan tautan `Buat Akun` diverifikasi lewat PHPUnit.)*

## 2026-12-24 — Perbaiki bug `change from:select` HTMX yang menutup dialog & hapus opsi `Minta revisi` di Antrean Onboarding

- **Penyebab**: `hx-trigger="submit, change from:select, keyup changed delay:300ms from:input[type=search]"` bersifat global di seluruh dokumen pada HTMX (bukan terbatas di dalam `<form>`). Saat admin mengubah dropdown **`Keputusan *`** (`#decision-1`), `Afiliasi`, atau `Status Internal` di dalam dialog **Detail & Proses**, form filter langsung menjalankan `GET /akses/onboarding` dan mengganti `#onboarding-results` sehingga dialog tertutup dan terlihat seolah langsung tersimpan. Pola serupa juga ada di `users.php`, `mpz/index.php`, `audit/index.php`, dan `maps/index.php`.
- **Perbaikan**:
  - Ganti seluruh `from:select` / `from:input[type=search]` menjadi ID kontrol filter eksplisit di 5 view: `app/Views/onboarding/index.php`, `app/Views/access/users.php`, `app/Views/mpz/index.php`, `app/Views/audit/index.php`, dan `app/Views/maps/index.php`.
  - Hapus opsi **`Minta revisi`** / **`Perlu Revisi`** (`REVISION_REQUESTED`) dari `app/Views/onboarding/index.php` (tab status, filter, dan dropdown keputusan) serta tolak nilai `REVISION_REQUESTED` pada `OnboardingController::decide()`. Catatan alasan tetap wajib saat menolak (`REJECTED`).
  - Perluas `testPublicOnboardingSubmissionAndAdminApprovalFlow()` di `tests/feature/CoreSystemTest.php` untuk memastikan `from:select`, `Minta revisi`, dan `Perlu Revisi` tidak muncul serta `REVISION_REQUESTED` ditolak server.

Verifikasi:
- `php -l` (7 file PHP), pemindaian `from:select|from:input[type=search]` di `app/Views` (**0** sisa), PHPUnit penuh (**39 tests, 855 assertions — OK**, `30.615s`).
- Browser langsung (`/akses/onboarding`, `#onb-dialog-1` / `ONB-20261224-A6EE`, **0 error konsol**, **0 request baru**): tab & filter tanpa `Perlu Revisi`, `#decision-1` hanya memiliki 2 opsi (`Setujui, buat unit Data MPZ & akun MPZ` dan `Tolak permohonan`), mengubah `APPROVED` → `REJECTED` → `APPROVED` mempertahankan modal tetap terbuka, menampilkan/menyembunyikan kotak `Penentuan Afiliasi oleh Pihak LAZ` dengan benar, dan memicu `0` request jaringan (`47 → 47`).

## 2026-12-24 — Toggle aktif/nonaktif Gabung MPZ & penentuan afiliasi oleh Pihak LAZ

- **Toggle Aktif/Nonaktif Gabung MPZ**:
  - `app/Database/Migrations/2026-12-24-000015_CreateAppSettingsTable.php` *(baru, batch 12)* & `app/Models/AppSettingModel.php` *(baru)*: tabel key-value `app_settings` dengan default idempoten `onboarding_public_enabled = '1'`.
  - `app/Config/Routes.php`: tambah `POST akses/onboarding/pengaturan` (`permission:onboarding.review`).
  - `app/Controllers/OnboardingController.php` (`togglePublicForm()`, `publicForm()`, `submitPublic()`, `index()`) & `app/Controllers/AuthController.php`: saat nonaktif, tautan `Gabung MPZ` disembunyikan di `app/Views/auth/login.php`, `GET /ajukan-akses` menampilkan kartu *Pendaftaran Gabung MPZ Ditutup Sementara*, dan `POST /ajukan-akses` menolak pengajuan baru. Perubahan status dicatat ke audit `ONBOARDING_PUBLIC_TOGGLE`.
  - `app/Views/onboarding/index.php`: tambah kartu **Formulir Publik Gabung MPZ** (badge `Aktif`/`Nonaktif` + tombol konfirmasi SweetAlert2 `Nonaktifkan Gabung MPZ` / `Aktifkan Gabung MPZ`, `hx-boost="false"`).
- **Afiliasi ditentukan oleh Pihak LAZ**:
  - `app/Views/mpz/mitra_fields.php` & `app/Views/onboarding/public_form.php`: tambah prop opsional `showAffiliation` (`false` di form publik, eksplisit `true` di `app/Views/mpz/form.php` & `quick_dialog.php`); sembunyikan pilihan `Afiliasi` (`Internal`/`Eksternal`) dan `Status Internal` (`Mitra`/`Cabang`) dari form publik dan ganti dengan catatan informasi bahwa afiliasi ditentukan LAZ saat verifikasi.
  - `app/Controllers/OnboardingController.php`: `submitPublic()` mengabaikan input afiliasi dari publik dan menyimpan `affiliation_type`/`internal_type` sebagai `NULL`; `decide()` membaca dan memvalidasi pilihan afiliasi dari POST admin saat menyetujui unit baru (memaksa `EXTERNAL` untuk `Yayasan`/`Komunitas`, mewajibkan `Mitra`/`Cabang` bila `Sekolah`/`Masjid` dipilih `INTERNAL`) lalu menyimpan hasilnya ke `mpz_units` dan `onboarding_requests`.
  - `app/Views/onboarding/index.php` & `public/assets/js/app.js?v=9.0`: tampilkan badge `Afiliasi: Ditentukan LAZ` sebelum diputuskan dan panel **Penentuan Afiliasi oleh Pihak LAZ** di dalam modal keputusan (otomatis tersembunyi saat memilih *Minta revisi* atau *Tolak*).
  - Cache-bust dinaikkan ke `tailwind.css?v=3.4` dan `app.js?v=9.0` (`data-asset-ver="3.4-9.0"`) di `app/Views/layouts/{app,auth}.php` dan `app/Views/errors/html/error_403.php`.
- **Pengujian** (`tests/feature/CoreSystemTest.php`): tambah `testPublicOnboardingToggleHidesLinkAndBlocksPublicSubmission()` dan perluas `testPublicOnboardingSubmissionAndAdminApprovalFlow()` untuk menguji pengabaian afiliasi publik, validasi `Mitra`/`Cabang` saat admin menyetujui `Sekolah`, dan pemaksaan `EXTERNAL` untuk `Yayasan`.

Verifikasi:
- `php spark migrate` (Batch 12 — `CreateAppSettingsTable`): lulus tanpa error.
- `php -l` (13 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`838ms`): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **39 tests, 850 assertions — OK** (`19.203s`).
- Browser langsung (read-only, **0 error konsol**, **0 request POST**):
  - `/akses/onboarding`: `tailwind.css?v=3.4`, `app.js?v=9.0`, kartu `Formulir Publik Gabung MPZ` tampil dengan badge `Aktif`, klik `Nonaktifkan Gabung MPZ` membuka popup SweetAlert2 (`Ya, Nonaktifkan` merah `#dc2626` / `Batal`) dengan `0` POST sebelum maupun setelah `Batal`.
  - `/ajukan-akses`: tanpa radio `Afiliasi` maupun `Status Internal`, hanya 4 kartu `Kategori MPZ *` + catatan bahwa afiliasi ditentukan LAZ saat verifikasi.

## 2026-12-24 — Selaraskan form publik Gabung MPZ (`/ajukan-akses`) & Antrean Onboarding MPZ (`/akses/onboarding`) dengan Data MPZ

- **Database & Model** (`app/Database/Migrations/2026-12-24-000014_AlignOnboardingRequestsWithMpzForm.php` *baru, batch 11*, `app/Models/OnboardingRequestModel.php`):
  - Tambah 12 kolom opsional pada `onboarding_requests`: `affiliation_type`, `internal_type`, `address`, `postal_code`, `province`, `city`, `district`, `subdistrict`, `bank_name`, `bank_account_number_enc`, `bank_account_last4`, dan `bank_account_holder`; ubah `applicant_title` menjadi nullable agar kompatibel dengan form Data MPZ.
- **Helper bersama & rute wilayah publik** (`app/Helpers/mpz_helper.php`, `app/Config/Routes.php`, `app/Controllers/MpzUnitController.php`):
  - Ekstrak `mpz_build_category_form_meta()` dan `mpz_resolve_affiliation_input()` ke `mpz_helper.php` dan delegasikan `MpzUnitController` ke helper tersebut agar satu sumber logika untuk Data MPZ dan Gabung MPZ.
  - Tambah rute GET publik `ajukan-akses/wilayah/{kota,kecamatan,kelurahan}` ke `IndonesiaRegionController` tanpa membuka proteksi `auth` pada `referensi/wilayah/*`.
- **Controller & keamanan** (`app/Controllers/OnboardingController.php`):
  - `publicForm()` memuat 4 kartu kategori Data MPZ dan 38 provinsi tanpa mengekspos daftar `mpz_units` maupun `regions` internal ke tamu publik.
  - `submitPublic()` memvalidasi seluruh field Data MPZ (`category_id*`, `name*`, afiliasi, `address*`, `postal_code`, wilayah 4 tingkat, `pic_name*`, `phone`, `email*`, serta rekening opsional yang langsung dienkripsi via `BankAccountCrypto::encrypt()` dan tidak pernah di-flash ke `_ci_old_input` maupun dicatat ke audit log).
  - `index()` menampilkan ringkasan hitungan per status, pencarian mencakup kota/provinsi, dan query eksplisit tanpa `bank_account_number_enc`.
  - `decide()` menyalin seluruh field afiliasi, lokasi 6 kolom, kontak, serta rekening terenkripsi (`PENDING`) ke `mpz_units` & `mpz_bank_accounts` saat disetujui.
- **UI & isolasi `saveData`** (`app/Views/mpz/{mitra_fields,form,quick_dialog}.php`, `app/Views/onboarding/{public_form,index}.php`, `app/Views/layouts/{auth,app}.php`, `app/Views/auth/login.php`, `app/Views/errors/html/error_403.php`, `public/assets/js/app.js`):
  - `mitra_fields.php` ditambah prop opsional `wilayahBaseUrl` dan `requireContact`; seluruh pemanggilan `view('mpz/mitra_fields', ..., ['saveData' => false])` diisolasi agar tidak terjadi kebocoran `$wilayahBaseUrl`/`$requireContact` lintas render CI4 (bug tertangkap `MpzCrudAndPicLoginTest` dan sudah diperbaiki).
  - `layouts/auth.php` memuat Tom Select secara kondisional saat `$loadTomSelect` aktif.
  - `onboarding/public_form.php` diubah menjadi halaman **Gabung MPZ** Tailwind v4 yang langsung memakai ulang `mpz/mitra_fields` + `mpz/bank_fields`; tautan di `auth/login.php` diubah menjadi `Gabung MPZ`.
  - `onboarding/index.php` dirancang ulang dengan gaya Tailwind v4 Modern Corporate: pill tab status (`Semua`/`Diajukan`/`Perlu Revisi`/`Disetujui`/`Ditolak`), filter HTMX, tabel desktop & kartu mobile, serta modal `Detail & Proses` (`hx-boost="false"`) berisi ringkasan lengkap Data MPZ dan rekening termasking.
  - Cache-bust dinaikkan ke `tailwind.css?v=3.3` (`data-asset-ver="3.3-8.9"`).
- **Pengujian** (`tests/feature/CoreSystemTest.php`): perluas `testPublicOnboardingSubmissionAndAdminApprovalFlow()` untuk menguji privasi `mpz_units` di form publik, akses publik `ajukan-akses/wilayah/kota`, penolakan rekening parsial tanpa flash nomor rekening, pemaksaan `EXTERNAL` untuk Yayasan, tampilan masked bank di `/akses/onboarding`, serta penyalinan penuh ke `mpz_units` dan `mpz_bank_accounts` saat disetujui.

Verifikasi:
- `php spark migrate` (Batch 11 — `AlignOnboardingRequestsWithMpzForm`): lulus tanpa error.
- `php -l` (14 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`758ms`): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **38 tests, 795 assertions — OK** (`23.639s`).
- Browser langsung (read-only, **0 error konsol**, **0 overflow horizontal** di `390×844`):
  - `GET /ajukan-akses` tanpa login: tetap di `/ajukan-akses` (`HTTP 200`), 4 kartu kategori tampil, `Yayasan` mengunci ke `Eksternal`, `Sekolah` memunculkan `Internal`/`Eksternal`, dropdown `Provinsi → Kota → Kecamatan` bekerja via `ajukan-akses/wilayah/{kota,kecamatan}` (`HTTP 200`, 31 kecamatan di Kota Bandung), tanpa `onboarding_unit_id`.
  - `GET /akses/onboarding` (login): `HTTP 200`, `tailwind.css?v=3.3`, pill tab status + filter bar + tombol `Lihat Form Gabung MPZ` tampil rapi.

## 2026-12-24 — Perbaiki bug popup `data-confirm` langsung terkirim karena race dengan `hx-boost`

- **Penyebab**: `<main id="app-main" hx-boost="true">` menangani event `submit` pada elemen anak **sebelum** listener `document.addEventListener('submit', ...)` fase bubble di `app.js`, sehingga tombol aksi **Reset & Kirim Email**, **Nonaktifkan/Aktifkan**, dan **Cabut** langsung mengirim `POST` sebelum konfirmasi SweetAlert2 ditekan (dan hal yang sama dapat melewati validasi `data-mpz-required="1"`).
- **Perbaikan**:
  - `public/assets/js/app.js?v=8.9` (`APP_ASSET_VERSION = '3.2-8.9'`): ubah listener `submit` menjadi **capture phase** (`true`) dan panggil `event.preventDefault()`, `event.stopPropagation()`, serta `event.stopImmediatePropagation()` saat dibatalkan oleh `data-mpz-required="1"` maupun `data-confirm`; tambah dukungan atribut opsional `data-confirm-btn` dan `data-confirm-color`, serta konsistensi fallback `window.confirm()`.
  - `app/Views/access/users.php`: tambahkan `hx-boost="false"` pada form aksi `kirim-ulang`, `status`, `cabut`, `#add-user-form`, dan `#edit-user-form`, serta label/warna tombol konfirmasi sesuai aksi (`Ya, Reset & Kirim` biru, `Ya, Nonaktifkan` merah, `Ya, Aktifkan` hijau, `Ya, Cabut` merah).
  - `app/Views/mpz/show.php`: tambahkan `hx-boost="false"` + `data-confirm-btn="Ya, Cabut"` pada form cabut PIC.
  - `app/Views/layouts/{app,auth}.php`: naikkan cache-bust `app.js?v=8.9` dan `data-asset-ver="3.2-8.9"`.

Verifikasi:
- `php -l` (4 file view), `node --check public/assets/js/app.js`: **0 error**.
- Verifikasi langsung browser (`http://localhost:8080/akses/pengguna?tab=mpz`, `app.js?v=8.9`, **0 error konsol**, **0 request POST**):
  - Klik **Reset & Kirim Email** pada `Mis amba` membuka popup SweetAlert2 (`Ya, Reset & Kirim` biru `#2563eb` / `Batal`) dengan `0` request POST sebelum maupun sesudah menekan **Batal**.
  - Klik **Nonaktifkan** pada `Mis amba` membuka popup SweetAlert2 (`Ya, Nonaktifkan` merah `#dc2626` / `Batal`) dengan `0` request POST sebelum maupun sesudah menekan **Batal**, dan status akun tetap `Aktif`.

## 2026-12-24 — Perbaiki styling kolom multi-select Unit MPZ & auto-sync aset `hx-boost`

- **Penyebab**: tab browser yang sudah terbuka sebelum update memuat `#app-main` baru via `hx-boost` sementara `<head>` masih memakai `tailwind.css?v=3.0` dan `app.js?v=8.6` (sehingga `.ts-wrapper.multi`, plugin `remove_button`, dan auto-fill `data-unit-ids` saat Edit tidak aktif); selain itu selector `.ts-wrapper.multi.has-items .ts-control` dan `.ts-wrapper.plugin-remove_button:not(.rtl) .item` di `tom-select.min.css` punya spesifisitas lebih tinggi.
- **Perbaikan**:
  - `resources/css/app.css`: tambah override spesifisitas penuh untuk `.ts-wrapper.multi.has-items .ts-control`, `.ts-wrapper.plugin-remove_button.multi:not(.rtl) .ts-control > div.item`, tombol hapus `.remove`, padding `<input>`, dan chevron kanan agar seragam dengan kolom input/dropdown lain (`border-radius: 10px`, `border: 1px solid #cbd5e1`, `min-height: 44px`, chip Soft Blue pill dengan `×`).
  - `public/assets/js/app.js?v=8.8` & `app/Views/layouts/app.php`: tambah `data-asset-ver="3.2-8.8"` pada `#app-main` + reload otomatis bila `hx-boost` menerima versi aset baru; fokus awal modal Edit diarahkan ke `#edit_usr_name` agar dropdown multi-select tidak menutupi form saat dibuka.
  - `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=3.2` dan `app.js?v=8.8`.

Verifikasi:
- `php -l` (3 view layout/error), `node --check public/assets/js/app.js`, `npm run build:css` (`1s`): **0 error**.
- Verifikasi langsung browser (`http://localhost:8080/akses/pengguna?tab=mpz`, login `superadmin`, `tailwind.css?v=3.2`, `app.js?v=8.8`, **0 error konsol**):
  - Modal **Edit** pada `Mis amba` otomatis mengisi chip `SDIA Siliwangi` lengkap dengan tombol `×` (`19.7×19.7px`).
  - Kolom `Unit MPZ *` memiliki `border-radius: 10px`, `border: 1px solid #cbd5e1`, tinggi `44px` (`568×44px` Edit, `600×44px` Tambah) seragam dengan `#edit_usr_name` / `#add_usr_name` (`44px`).
  - Dropdown menampilkan `SDIA Siliwangi` · `SDIA · Kota Bandung` · badge hijau `1 akun`.

## 2026-12-24 — Penyederhanaan Manajemen Pengguna (MPZ & Admin), multi-select pencarian Unit MPZ, dan penyamaan password akun demo

- **Seeder akun demo (`development`/`testing`)** (`app/Database/Seeds/CoreSeeder.php`):
  - Samakan password 3 akun bootstrap (`superadmin`, `admin.laz`, `keuangan`) menjadi `password`.
  - Saat dijalankan ulang di lingkungan `development`/`testing`, `CoreSeeder` otomatis mereset akun bootstrap yang sudah ada ke status `ACTIVE`, `must_change_password = 0`, `failed_login_attempts = 0`, `locked_until = null`, dan `deleted_at = null`.
- **Penyederhanaan controller & alur notifikasi** (`app/Controllers/UserAccessController.php`, `app/Libraries/AccountNotificationService.php`, `app/Views/partials/flash.php`):
  - Default kotak centang `send_email` diubah menjadi tidak tercentang (`false`). Bila tidak dicentang, akun disimpan dengan toast sukses saja tanpa mengirim email dan tanpa mem-flash `account_credentials_notice`. Bila dicentang, email dikirim (dan kartu salin manual tetap muncul bila SMTP belum aktif/gagal).
  - Akun baru maupun hasil edit password dari modal Tambah/Edit langsung aktif (`must_change_password = 0`) tanpa memaksa ganti password saat login pertama; tombol cepat 1-klik **Reset & Kirim Email** tetap mengacak password sementara dengan `must_change_password = 1`.
  - Tambah dukungan multi-unit (`scope_unit_ids[]`) langsung di `storeUser()` dan sinkronisasi penugasan unit MPZ (`USER_UNITS_SYNC`) di `updateUser()` dalam satu transaksi database. Pertahankan kompatibilitas `scope_unit_id` tunggal dan biarkan `phone` lama tidak terhapus bila field tidak dikirim.
  - Jadikan `assigned_reason` opsional pada `assignRole()` (default `'Penugasan role dari Manajemen Pengguna'`).
  - Sesuaikan label teks `AccountNotificationService` & `partials/flash.php` (`Password` vs `Password Sementara`) berdasarkan flag `must_change_password`.
- **UI & pencarian Unit MPZ** (`app/Views/access/users.php`, `public/assets/js/app.js?v=8.7`, `resources/css/app.css`, `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`):
  - Ringkas form **Tambah Pengguna MPZ** & **Tambah Admin**: hapus kolom `Nomor Telepon` dan `Catatan / Alasan`, ubah label `Password Sementara` → `Password`, default checkbox `Kirim info akun ke email pengguna` tidak tercentang.
  - Gabungkan edit profil, pemilihan multi-unit MPZ, dan reset password di satu modal **`Edit Akun & Unit MPZ`**, serta hapus modal terpisah **`Kelola Unit`** di tab Pengguna MPZ (tetap pertahankan tombol cepat **`Reset & Kirim Email`** di tiap baris, dan modal `Kelola Role` khusus tab Pengguna Admin).
  - Tingkatkan dropdown `Unit MPZ` (filter, modal Tambah, modal Edit, dan scope Unit di `Kelola Role`) menjadi Tom Select searchable (multi-select dengan plugin `remove_button` pada Tambah & Edit) yang mencari berdasarkan nama unit, kode, kategori, kota, provinsi, kecamatan, PIC, dan email (hingga 1.000 opsi), menampilkan metadata `Kategori · Kota` serta status `Belum ada akun` / `N akun`, ditambah validasi inline jika belum ada unit dipilih.
  - Ubah panel **Unit MPZ Belum Punya Akun** menjadi `<details class="mpz-collapse">` buka-tutup yang tertutup secara default.
  - Tambah styling unlayered `.ts-wrapper.multi`, `.mpz-opt-*`, dan `.mpz-collapse` di `resources/css/app.css`; naikkan cache-bust ke `tailwind.css?v=3.1` dan `app.js?v=8.7`.
- **Pengujian** (`tests/feature/CoreSystemTest.php`, `tests/feature/UserManagementTest.php`):
  - Perbarui test login demo ke password `password` dan tambah `testCoreSeederResetsExistingBootstrapAccountsToPassword`.
  - Perbarui test `UserManagementTest` untuk verifikasi panel buka-tutup default tertutup, form ringkas tanpa `phone`/`reason`, default `send_email` mati tanpa credentials flash, multi-unit create & edit sync, `must_change_password = 0` untuk create/edit langsung, serta tetap menjaga alur wajib ganti password untuk tombol cepat `Reset & Kirim Email`.

Verifikasi:
- `php spark db:seed CoreSeeder` (DB lokal `CI_ENV=development`): berhasil; verifikasi `superadmin`, `admin.laz`, `keuangan` seluruhnya `ACTIVE`, `must_change=0`, `attempts=0`, `locked=null`, `pw_ok=YES`.
- `php -l` (10 file PHP diubah), `node --check public/assets/js/app.js`, `npm run build:css` (`741ms`): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **38 tests, 728 assertions — OK** (`17.799s`).

Catatan:
- Password demo `password` khusus lingkungan `development`/`testing` (dibatasi `in_array(ENVIRONMENT, ['development', 'testing'], true)` di `CoreSeeder`).
- Verifikasi visual interaktif di browser belum dijalankan karena tidak ada sesi browser terbuka dalam tugas ini.

## 2026-12-23 — Penyelarasan API CodeIgniter 4 via Context7 (`v4.7.6` / lokal `v4.7.7`)

- Memverifikasi API terhadap dokumentasi resmi Context7 `/codeigniter4/userguide/v4.7.6` serta source `vendor/codeigniter4/framework/system` (`v4.7.7`):
  - `app/Filters/AuthFilter.php`: ganti pembacaan path dari `$request->getUri()->getPath()` ke `IncomingRequest::getPath()` (relatif terhadap `baseURL`) agar pembatasan wajib ganti kata sandi tetap akurat bila aplikasi dipasang di subfolder shared hosting.
  - `app/Libraries/AccountNotificationService.php`: perbaiki `isEmailConfigured()` agar mendukung protokol `smtp` (wajib `SMTPHost`), `sendmail` (wajib `mailPath`), dan `mail` (cukup `fromEmail` terisi), sembari tetap aman melewati pengiriman ketika `fromEmail` kosong. Seluruh signature `Services::email($emailCfg, false)`, `clear(true)`, `setFrom()`, `setTo()`, `setSubject()`, `setMailType('html')`, `setMessage()`, `setAltMessage()`, dan `send(false)` terkonfirmasi sesuai API resmi.

Verifikasi:
- `php -l` (`app/Filters/AuthFilter.php`, `app/Libraries/AccountNotificationService.php`): **0 error**.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **37 tests, 671 assertions — OK** (`20.320s`).

## 2026-12-23 — Ganti alur undangan 72 jam ke info login email + ganti sandi wajib pertama kali & sentralisasi akun di Manajemen Pengguna

- **Database & layanan email/password**:
  - `app/Database/Migrations/2026-12-23-000013_AddMustChangePasswordToUsers.php` *(baru, batch 10)*: tambah kolom `must_change_password TINYINT(1) NOT NULL DEFAULT 0` pada `users` (reversible, akun lama tetap `0`). Tabel historis `invitations` tetap dipertahankan di DB (tidak di-DROP) demi keutuhan FK.
  - `app/Models/UserModel.php`: tambahkan `'must_change_password'` ke `$allowedFields`.
  - `app/Libraries/AccountNotificationService.php` *(baru)*: `sendLoginInfo()` & `buildCredentialsNotice()` untuk mengirim URL login, username, dan password sementara via `Config\Email` (dengan fallback aman bila SMTP belum dikonfigurasi, gagal kirim, atau penerima `@mpz.local` tanpa rollback akun). Password sementara tidak pernah ditulis ke `audit_events` atau database.
  - `app/Libraries/MpzPicAccessService.php`: tambah `must_change_password` (default `true`) di `createDirectPicAccount()`, tambah `generateTemporaryPassword(12)` (tanpa karakter ambigu `0/O/1/l/I`), tambah `syncPrimaryPicToUnit()` (sinkronisasi dua arah profil PIC → `mpz_units` khusus untuk PIC utama tunggal yang hanya mengelola 1 unit aktif), serta hapus URL `aktivasi/` yang tidak terpakai.
- **Autentikasi & wajib ganti sandi saat login pertama**:
  - `app/Libraries/AuthService.php`: sertakan `'must_change_password'` pada `currentUser()`.
  - `app/Filters/AuthFilter.php`: bila `must_change_password === true`, arahkan seluruh route (termasuk `HX-Redirect` untuk HTMX) ke `/ganti-password` kecuali `ganti-password` dan `logout`.
  - `app/Controllers/AuthController.php` & `app/Views/auth/change_password.php` *(baru)*: alur wajib ganti password (setelah login pertama / reset) di `layouts/auth` dan alur sukarela (wajib verifikasi kata sandi saat ini) di `layouts/app`; menolak penggunaan ulang kata sandi sebelumnya.
  - `app/Views/layouts/app.php`: tambah tautan **`Ganti Password`** (`lock_reset`) di footer sidebar di atas `Keluar Akun`; hapus menu **`Undangan Akun`** di `app/Controllers/BaseController.php`; naikkan cache-bust ke `tailwind.css?v=3.0` dan `app.js?v=8.6` (`layouts/{app,auth}.php`, `error_403.php`).
- **Sentralisasi akun di Manajemen Pengguna & hapus modul undangan**:
  - `app/Config/Routes.php`: tambah `GET/POST ganti-password` dan `POST akses/pengguna/(:num)/kirim-ulang`; hapus route `aktivasi/(:alphanum)`, `mpz/(:num)/pic`, `mpz/(:num)/pic/undangan/(:num)/cabut`, `akses/pengguna/undangan*`, dan `akses/undangan*`.
  - `app/Controllers/UserAccessController.php` & `app/Views/access/users.php`: hapus seluruh UI/handler undangan; tambah kartu **`Unit MPZ Belum Punya Akun`** dengan tombol 1-klik **`Buat Akun`**; auto-fill `Nama Lengkap`/`Email`/`Nomor Telepon` saat memilih `Unit MPZ` (`data-pic-name`/`data-email`/`data-phone`) serta dukungan auto-open `?create_unit={id}`; tambah checkbox `"Kirim info login ke email pengguna"` (default tercentang) pada tambah/edit akun; tambah tombol **`Reset & Kirim Email`** (`forward_to_inbox`) per baris non-self; tambah badge `Wajib ganti sandi`; serta integrasi `syncPrimaryPicToUnit()` saat edit PIC tunggal.
  - `app/Views/partials/flash.php`: ganti kartu `activation_link` menjadi kartu sekali tampil **`Info Login Sementara (Tampil Sekali)`** dengan status pengiriman email dan tombol **`Salin Info Login`**.
  - `public/assets/js/app.js?v=8.6`: hapus switcher `create_mode = invite`, tambah handler auto-fill `#add_usr_unit`, klik `data-user-add-unit`, dan auto-open `[data-auto-open-unit]`.
  - Hapus file usang: `app/Controllers/InvitationController.php`, `app/Views/access/invitations.php`, `app/Views/auth/activate.php`, dan `app/Views/mpz/pic_login_fields.php`.
- **Hapus pembuatan akun di Data MPZ (sesuai instruksi pengguna)**:
  - `app/Controllers/MpzUnitController.php` & `app/Controllers/MpzPicController.php`: hapus seluruh pembuatan/reset/invite akun login PIC dari `store()` dan `update()` (bahkan bila field `pic_password`/`pic_account_username` dikirim paksa di POST) serta hapus `MpzPicController::store()` dan `revokeInvitation()`; sisakan `revokeAssignment()` khusus untuk mencabut tautan PIC lama. Hapus tab cepat & filter `pending_invite` / `Menunggu Aktivasi`.
  - `app/Views/mpz/{quick_dialog,form,index,show}.php`: hapus kartu `Akun Login PIC (Opsional)` dan `#add-pic-dialog`; kolom `AKUN PIC` di `/mpz` dan tab `Akun PIC` di `/mpz/{id}` menampilkan status read-only serta tautan **`+ Buat akun`** (`/akses/pengguna?tab=mpz&create_unit={id}`) dan **`Kelola`** / **`Kelola di Manajemen Pengguna`** (`/akses/pengguna?tab=mpz&unit_id={id}`).
- **Onboarding, Dashboard, & Login**:
  - `app/Controllers/OnboardingController.php` & `app/Views/onboarding/{index,public_form}.php`: persetujuan onboarding langsung membuat akun MPZ aktif (`must_change_password = 1`, password sementara acak) atau menautkan akun email terdaftar, mengirim info login via `AccountNotificationService`, dan menampilkan kartu `account_credentials_notice`.
  - `app/Controllers/DashboardController.php` & `app/Views/dashboard/index.php`: ganti metrik `Undangan aktif` menjadi **`Belum punya akun MPZ`**.
  - `app/Views/auth/login.php`: perbarui teks dialog `Pemulihan Kata Sandi`.
- **Pengujian** (`tests/feature/CoreSystemTest.php`, `tests/feature/UserManagementTest.php`, `tests/feature/MpzCrudAndPicLoginTest.php`):
  - Perbarui seluruh skenario agar pembuatan akun PIC selalu melewati `akses/pengguna`, verifikasi `POST mpz` mengabaikan field kredensial, verifikasi `404` pada semua route undangan/aktivasi/`mpz/{id}/pic`, verifikasi fallback SMTP & tidak ada sandi di audit log, wajib ganti sandi pertama kali (termasuk `HX-Redirect`), sinkronisasi dua arah PIC tunggal vs multi-unit, serta `Reset & Kirim Email`.

Verifikasi:
- `php spark migrate` (Batch 10 — `AddMustChangePasswordToUsers`): lulus tanpa error.
- `php -l` (31 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`353ms`): lulus tanpa error.
- Pemindaian `Select-String` pada `app/`: **0** referensi tersisa ke `akses/undangan`, `aktivasi/`, `pic_login_fields`, `undangan/cabut`, `InvitationController`, `add-pic-dialog`, atau `pending_invite`.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **37 tests, 671 assertions — OK** (`13.023s`).
- Browser read-only (`http://localhost:8080/login`): sesi `admin.laz` sudah idle/kedaluwarsa sehingga diarahkan ke `/login`; teks dialog `Pemulihan Kata Sandi` baru terverifikasi tampil benar dengan **0 error konsol**. Pengecekan terautentikasi (`#1–#6`) menunggu pengguna login ulang di pane browser.

Catatan:
- `app/Config/Email.php` lokal belum mengisi `fromEmail` dan `SMTPHost`; pengiriman email otomatis aktif saat kredensial SMTP diisi di `.env` / `Config\Email`, sementara saat belum diisi sistem tetap membuat akun dan menampilkan kartu salin manual satu kali tampil.
- File library lama `app/Libraries/InvitationService.php` masih ada namun tidak lagi memiliki route atau UI aktif; tabel `invitations` tetap disimpan utuh.

## 2026-12-23 — Modul Manajemen Pengguna (Pengguna MPZ & Pengguna Admin) dengan RBAC ketat

- **RBAC & migrasi**:
  - `app/Database/Migrations/2026-12-23-000012_GrantMpzUsersManageToAdminLaz.php` *(baru, batch 9)* dan `app/Database/Seeds/CoreSeeder.php`: tambahkan izin granular `mpz_users.manage` pada role `admin_laz` agar Admin LAZ dapat mengelola **Pengguna MPZ** saja tanpa hak `users.manage` untuk akun Admin/Super Admin.
  - `app/Controllers/BaseController.php`: dukung daftar izin OR (`perms`) di `buildNavGroups()`, ubah label menu menjadi **`Manajemen Pengguna`** (ikon `manage_accounts`) yang tampil untuk `users.manage` atau `mpz_users.manage`.
  - `app/Config/Routes.php`: perbarui filter `akses/pengguna*` menjadi `permission:users.manage,mpz_users.manage`, tambah route `POST akses/pengguna`, `akses/pengguna/(:num)/update`, `akses/pengguna/(:num)/unlock`, `akses/pengguna/undangan`, dan `akses/pengguna/undangan/(:num)/cabut`. Route lama `akses/undangan` tetap terlindungi `invitations.manage`.
- **Backend** (`app/Controllers/UserAccessController.php`):
  - Pisahkan pengguna menjadi 2 tab: **`Pengguna MPZ`** (akun yang hanya memegang role `mpz` aktif) dan **`Pengguna Admin`** (akun dengan role non-`mpz` atau tanpa role aktif agar tidak hilang).
  - Enforsing batas akses di server (`403` + audit `ACCESS_DENIED`): `admin_laz` ditolak bila mengakses `?tab=admin`, membuat/mengubah/mengaktifkan/menonaktifkan/membuka kunci/mengundang akun non-`mpz`, atau menugaskan role selain `mpz` / cakupan selain `UNIT`.
  - Dukung 2 mode pembuatan akun: **buat langsung (aktif)** dengan `Password` di-hash (`password_hash`) dan **kirim tautan undangan aktivasi 72 jam** (`InvitationService` / `MpzPicAccessService`), plus edit profil & reset password opsional (yang sekaligus membuka kunci login), kelola penugasan unit/role, buka kunci akun terkunci, dan proteksi diri sendiri bagi Super Admin.
  - Fix penting dari pengujian: hanya sertakan `password_confirmation` ke `MpzPicAccessService::createDirectPicAccount()` bila field dikirim di POST (karena modal tambah hanya memakai satu kolom `password` + tombol `visibility`/`Acak`).
- **Frontend & UX** (`app/Views/access/users.php`, `app/Views/access/invitations.php`, `app/Views/onboarding/index.php`, `public/assets/js/app.js?v=8.5`):
  - Redesign penuh `akses/pengguna` selaras gaya Modern Corporate Tailwind CSS v4 (`/mpz` & `/maps`): header dengan tombol `Tambah Pengguna MPZ`/`Tambah Admin`, tab `Pengguna MPZ` & `Pengguna Admin` (hanya `super_admin`) dengan hitungan live (`min-h-11` / `44px`), filter bar HTMX (`Cari`, `Unit MPZ` Tom Select atau `Role`, `Status` termasuk `Terkunci`, `Reset`), tabel desktop + kartu mobile (`lg:hidden`), strip `Undangan Menunggu Aktivasi` dengan aksi `Cabut`, modal `#add-user-dialog` (switch mode Langsung / Undangan 72 jam + Tom Select + `Acak`/`visibility`), dan modal `#edit-user-dialog` tunggal yang dipakai ulang.
  - `public/assets/js/app.js?v=8.5`: handler sinkronisasi `action` `#add-user-form` sesuai mode `direct`/`invite` dan handler `data-user-edit-open` untuk mengisi modal edit/reset password.
  - Cache-bust dinaikkan ke `tailwind.css?v=2.9` dan `app.js?v=8.5` pada `app/Views/layouts/{app,auth}.php` serta `tailwind.css?v=2.9` pada `app/Views/errors/html/error_403.php`.
- **Pengujian** (`tests/feature/UserManagementTest.php` *baru*): 4 feature test (visibilitas sidebar/tab `admin_laz` vs `superadmin`, boundary RBAC `403` menyeluruh, siklus penuh `admin_laz` mengelola MPZ [buat langsung, kunci & reset sandi, suspend/reactivate, blokir akses MPZ ke `/akses/pengguna`, undangan 72 jam & cabut], dan siklus `superadmin` mengelola Admin + proteksi diri).

Verifikasi:
- `php spark migrate` (Batch 9), `php -l` (12 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`502ms`): lulus tanpa error.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **37 tests, 635 assertions — OK** (`17.339s`).
- Verifikasi langsung browser (`http://localhost:8080/mpz` → `/akses/pengguna`, sesi `admin.laz`, tanpa mutasi data, **0 error konsol**): sidebar `Tata Kelola Akses` menampilkan `Manajemen Pengguna`; tab `Pengguna Admin` tersembunyi; modal `#add-user-dialog` berpindah mode `Buat Langsung` ↔ `Kirim Undangan (72 Jam)` dan mengganti `action` ke `/akses/pengguna/undangan`; `GET /akses/pengguna?tab=admin` diblokir **HTTP 403**; mobile `390×844` **0 overflow horizontal** dan kontrol utama/filter `44px`.

Catatan:
- Pada produksi, `activation_link` tidak ditampilkan di flash banner (sudah dijaga `ENVIRONMENT !== 'production'`); integrasi kirim email/WA belum terpasang.
- Akun `admin_laz` hanya dapat mengelola akun MPZ yang **seluruh** role aktifnya adalah `mpz`. Tombol hamburger `Menu` global di topbar mobile masih `38px` (di luar cakupan perubahan ini).

## 2026-12-23 — Seragamkan ejaan UI Propinsi menjadi Provinsi

- Mengganti seluruh teks **Propinsi/propinsi** menjadi **Provinsi/provinsi** di:
  - `app/Controllers/MpzUnitController.php` (header ekspor CSV)
  - `app/Views/maps/index.php` (label filter, empty state, teks unmapped, strip ringkasan, catatan footer)
  - `app/Views/mpz/index.php` (label filter, placeholder, opsi kosong)
  - `app/Views/mpz/mitra_fields.php` (label, placeholder, opsi kosong)
  - `app/Views/mpz/show.php` (label detail unit)
  - `public/assets/js/app.js?v=8.4` (`Titik pusat Provinsi` di popup Maps) & cache-bust `app/Views/layouts/{app,auth}.php`
  - `tests/feature/MpzCrudAndPicLoginTest.php` (assertion CSV, form tambah, detail legacy)

Verifikasi:
- `Select-String` (`app/`, `tests/`, `public/assets/js/`, `resources/`): **0 sisa `propinsi`**.
- `php -l` (8 file PHP) dan `node --check public/assets/js/app.js`: lulus tanpa error.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **33 tests, 566 assertions — OK** (`30.603s`).

## 2026-12-23 — Perluas tinggi peta & kartu lokasi di layar tinggi (`1920×1080`) serta tambah strip ringkasan

- `app/Views/maps/index.php`:
  - Hapus batas atas `580px` dan pindahkan tinggi `lg:h-[max(380px,calc(100dvh-286px))] min-[1360px]:h-[max(440px,calc(100dvh-262px))]` ke kedua pembungkus luar (`<section>` peta dan `<aside>` daftar lokasi, dengan `#mpz-map` memakai `lg:h-auto lg:min-h-0 lg:flex-1`) agar tepi atas dan bawah kedua kartu sejajar `0px` serta menghilangkan ruang kosong besar di bawah peta pada monitor tinggi (`1920×1080`).
  - Tambah strip ringkasan data asli 3 kolom (**`Aktif | Propinsi | Kota`**) langsung di atas catatan footer di dalam panel `Daftar Titik Lokasi` (tanpa mengembalikan subtitle header yang dihapus pengguna).
- `public/assets/js/app.js?v=8.3`: pasang `ResizeObserver` pada `#mpz-map` untuk memanggil `map.invalidateSize()` otomatis saat ukuran tinggi/lebar berubah, dan bersihkan lewat `disconnect()` di `htmx:beforeCleanupElement`.
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=2.8` dan `app.js?v=8.3`.

Verifikasi:
- `php -l` (4 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`790ms`): lulus tanpa error.
- PHPUnit (`--filter testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404`): **1 test, 61 assertions — OK** (`1.345s`).
- Verifikasi langsung browser (`http://localhost:8080/maps`, `tailwind.css?v=2.8`, `app.js?v=8.3`, **0 error konsol**):
  - `1920×1080`: `scrollHeight 1080px`, `<section>` `1272×794` & `<aside>` `336×794` (`y: 226.28 → 1020.28`, selisih `0px`), ruang kosong bawah turun dari `257px` menjadi `59.7px`, **30/30** tile OSM penuh tanpa pita abu-abu, strip `Aktif 1 | Propinsi 1 | Kota 1` rapi.
  - `1440×820`: `<section>` & `<aside>` **`534px`** (`0px` diff), `0` overflow horizontal.
  - `1280×720`: `<section>` & `<aside>` **`434px`** (`0px` diff), `0` overflow horizontal.
  - `390×844`: `0` overflow horizontal, `#mpz-map` **`360px`**, strip `Aktif | Propinsi | Kota` sejajar 3 kolom tanpa pecah.

## 2026-12-23 — Penyesuaian proporsi layar penuh & responsivitas mobile halaman Maps

- `app/Views/maps/index.php`:
  - Selaraskan proporsi dengan acuan: `Cari MPZ / Lokasi` kini memakai ikon kaca pembesar di dalam sisi kanan input; tombol `Terapkan` berwarna Royal Blue solid dan `Reset` putih berbingkai; catatan atribusi/posisi titik dipindahkan ke footer dalam kartu `Daftar Titik Lokasi`; legenda diringkas menjadi 1 baris sejajar di desktop dengan pemisah vertikal tipis (`min-[1360px]:border-l`).
  - Reflow responsif 3 tahap (`390px` 2 kolom ringkas, `768px` 3 kolom, `1280px+` 1 baris) dan tinggi peta serta kartu kanan disamakan persis dengan `lg:h-[clamp(380px,calc(100dvh-328px),580px)]` (`h-[360px]` di ponsel, `sm:h-[420px]` di tablet).
  - Kunci seluruh `<select>` filter ke `h-11` (`44px`) dengan opsi kosong `Semua` agar tidak membungkus ke 2 baris (`58px`) maupun terpotong di mobile/laptop.
  - Perbaikan kontras WCAG AA (`contrast-check.py`): chip legenda **Masjid Eksternal** dinaikkan ke `#4d7c0f` (`4.99:1` terhadap putih) dan **Komunitas** ke `#0f766e` (`5.47:1` terhadap putih).
- `public/assets/js/app.js?v=8.2`: pada klik item `Daftar Titik Lokasi`, tunggu event `moveend` setelah `flyTo` sebelum `marker.openPopup()`, dan beri `autoPanPaddingTopLeft: [16, 60]` / `maxWidth: 225` di layar `<640px` agar popup tidak terpotong tepi atas peta.
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=2.7` dan `app.js?v=8.2`.

Verifikasi:
- `contrast-check.py`: seluruh pairing teks/chip legenda lulus WCAG AA (`4.76:1` hingga `9.11:1`).
- `php -l` (4 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`830ms`): lulus tanpa error.
- PHPUnit (`--filter testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404`, pada `tailwind.css?v=2.6`): **1 test, 61 assertions — OK** (`6.082s`).
- Browser langsung (`http://localhost:8080/maps`, `tailwind.css?v=2.7`, `app.js?v=8.2`, **0 error konsol**):
  - `1440×820`: `scrollHeight` **`820px`** (pas 1 layar), `#mpz-map` & `<aside>` **`492px`**, seluruh 7 kontrol filter **`44px`**, 0 overflow horizontal.
  - `1280×720`: `scrollHeight` **`722.89px`**, `#mpz-map` & `<aside>` **`392px`**, seluruh 7 kontrol filter **`44px`**, 0 overflow horizontal.
  - `768×1024` (diverifikasi sebelum polish `h-11`): reflow 3 kolom rapi, peta `420px` + list penuh, 0 overflow horizontal.
  - `390×844`: 0 overflow horizontal, seluruh 7 kontrol filter **`44px`**, tombol header 50/50 `>=44px`, popup `SDIA Siliwangi` 100% di dalam `#mpz-map` (`margin atas 60px`, `bawah 55px`), drawer menu mobile membuka & menutup normal.

## 2026-12-23 — Pembedaan visual Cabang, Mitra, dan Eksternal untuk Sekolah & Masjid pada Maps

- `app/Controllers/MapsController.php`: tambah filter `affiliation` (`INTERNAL`, `INTERNAL_CABANG`, `INTERNAL_MITRA`, `EXTERNAL`), agregat `stats.by_variant`, dan satu sumber gaya `resolveMarkerStyle()` yang memetakan warna pin, warna badge kontras WCAG, huruf dalam pin (`C` Cabang, `M` Mitra, `E` Eksternal, `I` Internal legacy, `–` Nonaktif), serta flag ring oranye `is_external`:
  - **Sekolah**: Internal Cabang `#1e40af` (`C`), Internal Mitra `#0ea5e9` (`M`), Eksternal `#4f46e5` (`E` + ring oranye).
  - **Masjid**: Internal Cabang `#14532d` (`C`), Internal Mitra `#22c55e` (`M`), Eksternal `#65a30d` (`E` + ring oranye).
  - **Yayasan** (`#7c3aed`) & **Komunitas** (`#0d9488`): `E` + ring oranye (selalu Eksternal); **Nonaktif**: `#64748b` (`–`).
- `app/Views/maps/index.php`: tambah dropdown **Afiliasi** (`#map_aff`) dalam satu baris filter desktop, perbarui legenda menjadi kelompok **Sekolah** / **Masjid** (`C`/`M`/`E`) + Yayasan/Komunitas/Nonaktif dengan hitungan live per varian, dan tampilkan ikon huruf + badge afiliasi pada `Daftar Titik Lokasi`.
- `public/assets/js/app.js?v=8.1` & `resources/css/app.css` (`tailwind.css?v=2.5`): render pin SVG `32×40` berhuruf `C`/`M`/`E`/`I`/`–` dengan ring oranye `#ea580c` khusus `is_external`, dan tampilkan badge afiliasi (`.mpz-map-popup-aff`) pada popup peta.
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=2.5` dan `app.js?v=8.1`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: perluas `testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404` untuk menguji keenam `marker_key` Sekolah/Masjid dan filter `?affiliation=INTERNAL_CABANG|INTERNAL_MITRA|EXTERNAL`.

Verifikasi:
- `php -l` (6 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`443ms`): lulus tanpa error.
- PHPUnit (`--filter testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404`): **1 test, 61 assertions — OK** (`3.752s`).
- Verifikasi langsung browser (`http://localhost:8080/maps`, `tailwind.css?v=2.5`, `app.js?v=8.1`): dropdown `#map_aff` rapi dalam 1 baris tanpa overflow, legenda lengkap dengan hitungan varian, pin `SDIA Siliwangi` tampil `#0ea5e9` berhuruf `M` tanpa ring oranye sesuai badge `Internal · Mitra` di list & popup, auto-filter HTMX `Eksternal` → `Semua Afiliasi` bekerja; **0 error konsol**.

## 2026-12-23 — Longgarkan batas zoom filter peta pada Maps Sebaran MPZ

- `public/assets/js/app.js` (`fitAll()` di `initMpzMaps`): longgarkan zoom default & filter agar tidak terlalu dekat ke level jalan — poligon propinsi terpilih memakai `padding: [72, 72], maxZoom: 9`, hasil 1 marker tanpa filter propinsi memakai zoom `7` (sebelumnya `12`), dan banyak marker memakai `padding: [72, 72], maxZoom: 8` (sebelumnya `padding: [40, 40], maxZoom: 13`). Klik item di `Daftar Titik Lokasi` tetap melakukan `flyTo` zoom `12` untuk melihat popup detail unit.
- `app/Views/layouts/{app,auth}.php`: naikkan cache-bust ke `app.js?v=8.0`.

Verifikasi:
- `node --check public/assets/js/app.js` dan `php -l` (`layouts/{app,auth}.php`): lulus tanpa error.
- Verifikasi langsung browser (`http://localhost:8080/maps`, `app.js?v=8.0`): default 1 unit zoom **`7`** (9/9 tile), `Jawa Barat` + `Terapkan` zoom **`8`** (12/12 tile, poligon kuning stabilo utuh dengan margin lega), `DKI Jakarta` + `Terapkan` zoom **`9`** (16/16 tile, konteks Jabodetabek penuh); **0 error konsol**.

## 2026-12-23 — Highlight stabilo batas wilayah propinsi pada Maps Sebaran MPZ

- **Dataset batas poligon offline 38 propinsi** (`app/Data/wilayah/provinces-geo.json`, 71.584 byte, minified): diambil dari `denyherianto/indonesia-geojson-topojson-maps-with-38-provinces` (CC BY 4.0, dicatat di `app/Data/wilayah/SOURCES.txt`). Kode `KODE_PROV` 4 propinsi pemekaran Papua diselaraskan ke kode Kepmendagri (`93` Papua Selatan, `94` Papua Tengah, `95` Papua Pegunungan, `96` Papua Barat Daya) dan kode `34` diselaraskan ke `"DI Yogyakarta"` agar 38/38 cocok 1-banding-1 dengan `provinces.json`.
- **Backend** (`app/Controllers/MapsController.php`): tambah `findProvinceGeoJson()` — hanya mengirimkan 1 Feature poligon propinsi terpilih ke view (0 byte tambahan saat filter propinsi kosong).
- **View & interaksi** (`app/Views/maps/index.php`, `public/assets/js/app.js?v=7.9`):
  - Form filter `/maps` diberi `hx-trigger="submit, change from:select"` agar memilih propinsi (maupun kategori/status) langsung memfilter dan menandai wilayah tanpa harus menekan `Terapkan`.
  - Layer `L.geoJSON` non-interaktif bergaya stabilo kuning (`fillColor: #facc15`, `fillOpacity: 0.30`, `color: #ca8a04`, `weight: 2.5`) dirender di bawah pin marker sehingga pin tetap mudah diklik; peta & `Reset Peta` otomatis melakukan zoom membingkai batas propinsi terpilih (termasuk bila unit MPZ di propinsi tersebut masih 0).
  - Badge `Area ditandai: <Propinsi>` ditampilkan di strip ringkasan saat filter propinsi aktif.
- **Cache-bust & CSS**: rebuild `npm run build:css` (`tailwind.css?v=2.4`) dan naikkan `app.js?v=7.9` pada `app/Views/layouts/{app,auth}.php` (serta `tailwind.css?v=2.4` pada `app/Views/errors/html/error_403.php`).
- **Pengujian** (`tests/feature/MpzCrudAndPicLoginTest.php`): perluas `testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404` untuk memastikan `mpz-map-province-geo` tidak ikut saat tanpa filter propinsi, menyematkan `"KODE_PROV":"32"` untuk `Jawa Barat`, dan menyematkan `"KODE_PROV":"93"` untuk `Papua Selatan` (0 unit).

Verifikasi:
- Validasi geometri 38 Feature GeoJSON (`node`): `features: 38, bad coords: 0`, `Diffs=0` terhadap `provinces.json`.
- `php -l` (5 file PHP), `node --check public/assets/js/app.js`, `npm run build:css` (`383ms`): lulus tanpa error.
- PHPUnit (`--filter testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404`): **1 test, 41 assertions — OK** (`0.676s`).
- Verifikasi langsung browser (`http://localhost:8080/maps`, `tailwind.css?v=2.4`, `app.js?v=7.9`): pilih `Jawa Barat` otomatis memfilter via HTMX, membingkai Jawa Barat dengan poligon stabilo kuning & badge `Area ditandai: Jawa Barat` di bawah pin `SDIA Siliwangi`; pilih `Papua Selatan` (0 unit) tetap menggambar poligon kuning stabilo dengan **9/9** tile OSM termuat; klik `Reset` menghapus badge & poligon; **0 error konsol**.

## 2026-12-23 — Hapus modul Kategori MPZ, Grup & Kampus, Yayasan Pengelola, Wilayah Kemitraan; ganti menjadi Maps gratis (Leaflet + OpenStreetMap)

- **Navigasi & route** (`app/Controllers/BaseController.php`, `app/Config/Routes.php`): di bawah grup sidebar `Data Mitra`, sisakan `Data MPZ` (`/mpz`) dan ganti 4 item lama (`Grup dan Kampus`, `Kategori MPZ`, `Yayasan Pengelola`, `Wilayah Kemitraan`) menjadi **`Maps`** (`/maps`, ikon `pin_drop`, permission `mpz.read`). Seluruh route `master/kategori/*`, `master/yayasan/*`, `master/grup/*`, dan `master/wilayah/*` dihapus sehingga mengembalikan `404`.
- **Pembersihan file modul lama** (tabel database `mpz_categories`, `mpz_foundations`, `mpz_groups`, `mpz_group_members`, `regions`, `region_memberships` **tetap utuh** demi integritas FK & keamanan data):
  - Dihapus 4 controller: `app/Controllers/{MpzCategoryController,MpzFoundationController,MpzGroupController,RegionController}.php`.
  - Dihapus 10 view: `app/Views/master/{categories,category_add_dialog,foundations,foundation_add_dialog,groups_form,groups_index,groups_show,regions,region_dialog,region_unit_picker}.php`.
  - Tautan mati dibersihkan: `app/Views/mpz/show.php` (nama grup dirender teks biasa) dan `app/Views/dashboard/index.php` (kartu `1. Kategori & Wilayah` diganti `1. Maps Sebaran MPZ` → `/maps`).
  - `app/Views/partials/seg_tabs.php` & `app/Controllers/IndonesiaRegionController.php` tetap dipertahankan karena masih dipakai modul Layanan/Periode/Akses dan lookup dropdown lokasi bertingkat (`referensi/wilayah/*`).
- **Modul Maps gratis (Leaflet 1.9.4 + OpenStreetMap)**:
  - Vendored `public/assets/vendor/leaflet/leaflet.{css,js}` (tanpa API key, dimuat global di `app/Views/layouts/app.php` agar navigasi HTMX langsung siap).
  - Dataset koordinat offline `app/Data/wilayah/centroids.json` (38 propinsi + 514 kota/kabupaten = 552 titik koordinat, diekstrak dari data Kepmendagri No 300.2.2-2138 Tahun 2025).
  - Migrasi `app/Database/Migrations/2026-12-23-000011_AddCoordinatesToMpzUnits.php` (kolom opsional nullable `latitude`, `longitude` pada `mpz_units`, batch 8).
  - `app/Controllers/MapsController.php` & `app/Views/maps/index.php`: peta sebaran berfilter (`q`, `category_group`, `province`, `status`), scope `accessibleUnitIds()`, resolusi koordinat exact → pusat kota → pusat propinsi dengan spiral offset deterministik bila bertumpuk, legenda & daftar titik lokasi yang bisa diklik (serta daftar unit yang belum memiliki lokasi untuk dilengkapi), dan tombol `Reset Peta`.
  - `resources/css/app.css` (build ke `public/assets/css/tailwind.css?v=2.3`) & `public/assets/js/app.js?v=7.8`: marker SVG teardrop berwarna per kategori (`YAYASAN` ungu, `SEKOLAH` biru, `KOMUNITAS` teal, `MASJID` hijau, nonaktif abu-abu), popup ter-escape aman, isolasi stacking context (`isolation: isolate; z-index: 0`), pembersihan instance map saat `htmx:beforeCleanupElement`, `referrerPolicy: 'strict-origin-when-cross-origin'` pada layer tile OpenStreetMap (mengatasi blokir 403 akibat header `Referrer-Policy: same-origin`), serta perbaikan `syncActiveSidebarLink()` agar class aktif Tailwind ikut ter-toggle saat navigasi HTMX.
- **Pengujian** (`tests/feature/{CoreSystemTest,HtmxUxTest,MpzCrudAndPicLoginTest}.php`): hapus test HTTP 4 modul lama, alihkan `testHtmxConsecutivePostsWorkWithRotatedCsrfHeader` ke `master/layanan`, dan tambah `testMapsRouteShowsMarkersRespectsScopeAndRemovedRoutesReturn404`.
- **Cache-bust aset**: `tailwind.css?v=2.3` dan `app.js?v=7.8` pada `app/Views/layouts/{app,auth}.php` (serta `tailwind.css?v=2.3` pada `error_403.php`).

Verifikasi:
- `php -l` (file PHP diubah/baru), `node --check public/assets/js/app.js`, `npm run build:css` (`391ms`), `php spark migrate` (Batch 8): lulus tanpa error.
- `Select-String` referensi modul lama di `app/`, `tests/`, `resources/`, `public/assets/js/`: tidak ada referensi aktif tersisa.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **33 tests, 539 assertions — OK** (`11.094s`).
- Verifikasi langsung browser (`http://localhost:8080/mpz` → klik HTMX ke `/maps`, `app.js?v=7.8`): sidebar `Data Mitra` hanya memuat `Data MPZ` dan `Maps` dengan satu highlight aktif; **12/12** tile `tile.openstreetmap.org` **HTTP 200** (`referrerpolicy="strict-origin-when-cross-origin"`) menampilkan peta Bandung dengan marker pin `SDIA Siliwangi` & popup detail; tombol `Reset Peta` bekerja; `/master/kategori` dan `/master/wilayah` mengembalikan **404**; **0 error konsol**.

Catatan:
- Titik lokasi default memakai pusat Kota/Kabupaten atau Propinsi data MPZ secara otomatis (tidak memerlukan API key berbayar); kolom `latitude`/`longitude` sudah siap di skema database jika kelak ingin menambahkan input pin koordinat presisi manual per unit.
- `tile.openstreetmap.org` gratis untuk penggunaan wajar dengan atribusi `© OpenStreetMap contributors` dan header `Referer` valid. Untuk trafik produksi sangat tinggi, pertimbangkan penyedia tile ber-SLA atau self-hosted.

## 2026-12-23 — Ganti filter Wilayah di Database MPZ menjadi Status Rekening

- `app/Controllers/MpzUnitController.php`: hapus query `$regions` yang tidak terpakai pada `index()`; tambah parameter `bank_status` (`verified`, `pending`, `none`, `rejected`) pada `readListFilters()`, `buildQuickFilterExpressions()`, `applyListFilterConditions()`, dan audit ekspor CSV (filter `?region_id=` tetap didukung secara internal untuk tautan lama).
- `app/Views/mpz/index.php`: ganti dropdown `Wilayah` (`#filter_region_id`) di dalam **Filter lainnya** menjadi **`Status rekening`** (`#filter_bank_status`: `Semua rekening`, `Terverifikasi`, `Menunggu verifikasi`, `Belum ada rekening`, `Ditolak`).
- `tests/feature/MpzCrudAndPicLoginTest.php`: tambah assertion `filter_bank_status` menggantikan `filter_region_id` serta uji filter `?bank_status=pending|verified|none`.

Verifikasi:
- `php -l` (3 file PHP) dan PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **39 tests, 600 assertions — OK** (lihat output terakhir).

## 2026-12-23 — Penyejajaran kolom Username dan Password pada kartu Akun Login PIC

- `app/Views/mpz/pic_login_fields.php`: samakan tinggi baris label `Username` dan `Password` (`sm:min-h-8 flex items-center`) serta tambahkan `sm:items-end` pada grid agar input `Username` dan `Password` (yang memiliki tombol `Acak`) sejajar persis secara vertikal di desktop/tablet.
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=2.2`.

Verifikasi:
- `php -l` (4 file PHP) dan `npm run build:css`: lulus tanpa error.

## 2026-12-23 — Koreksi aturan afiliasi: Yayasan & Komunitas otomatis Eksternal, Sekolah & Masjid fleksibel

- `app/Views/mpz/mitra_fields.php` & `public/assets/js/app.js`: balik logika afiliasi sesuai koreksi pengguna — **Yayasan** (`YAYASAN`) dan **Komunitas** (`KOMUNITAS`) otomatis terkunci ke **Eksternal** (`Internal` dan `Status Internal` disembunyikan/dinonaktifkan + catatan `"Kategori Yayasan dan Komunitas otomatis berstatus Eksternal."`), sedangkan **Sekolah** (`SEKOLAH`) dan **Masjid** (`MASJID`) menampilkan pilihan **Internal** (`Mitra` / `Cabang`) maupun **Eksternal**. Saat beralih dari `Yayasan`/`Komunitas` ke `Sekolah`/`Masjid`, pilihan otomatis kembali ke default **Internal**.
- `app/Controllers/MpzUnitController.php`: pada `resolveAffiliationInput()`, paksa `affiliation_type = 'EXTERNAL'` dan `internal_type = null` saat `affiliation_submitted === '1'` untuk kategori `YAYASAN`/`KOMUNITAS`, dan izinkan `INTERNAL` maupun `EXTERNAL` untuk `SEKOLAH`/`MASJID`.
- `app/Views/layouts/{app,auth}.php`: naikkan cache-bust ke `app.js?v=7.6`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: sesuaikan `$missingSub` memakai `SEKOLAH` dan ganti test menjadi `testYayasanKomunitasAlwaysExternalSekolahMasjidFlexibleAndInlineBankAccount`.

Verifikasi:
- `php -l` (5 file PHP) dan `node --check public/assets/js/app.js`: lulus tanpa error.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **39 tests, 595 assertions — OK**.
- Verifikasi langsung di `http://localhost:8080/mpz` (`app.js?v=7.6`, **0 error konsol**): `Yayasan` & `Komunitas` terkunci ke `Eksternal` (dengan catatan keterangan, `Internal`/`Status Internal` tersembunyi); `Sekolah` & `Masjid` menampilkan kedua opsi `Internal` dan `Eksternal` dengan `Status Internal` otomatis tersembunyi saat `Eksternal` dipilih.

## 2026-12-23 — Hapus Jenjang Sekolah, batasi Eksternal ke Yayasan/Komunitas, tambah Nomer Rekening di form Data MPZ

- `app/Views/mpz/mitra_fields.php`: hapus seluruh bagian **Jenjang Sekolah** (`TK / SD / SMP / SMA`) dari form Data Mitra (kategori legacy `TKIA`/`SDIA`/`SMPIA`/`SMAIA` tetap aman di DB). Batasi opsi radio **Eksternal** hanya tampil dan aktif ketika kategori **Yayasan** (`YAYASAN`) atau **Komunitas** (`KOMUNITAS`) dipilih (`data-mitra-external-option`, `data-mitra-aff-grid`).
- `app/Views/mpz/bank_fields.php` *(baru)*, `quick_dialog.php`, `form.php`, & `index.php`: tambahkan kartu **Rekening Pengembalian (Opsional)** berisi `Nama Bank`, **`Nomer Rekening`**, dan `Nama Pemilik Rekening` pada modal Tambah/Edit serta halaman `/mpz/tambah` dan `/mpz/{id}/edit`; pada mode Edit tampilkan ringkasan termasking (`****1234`) dari `primary_bank_name`/`primary_bank_last4`.
- `app/Controllers/MpzUnitController.php`:
  - `resolveAffiliationInput()` menolak `EXTERNAL` (saat `affiliation_submitted === '1'`) untuk kategori selain `YAYASAN` dan `KOMUNITAS`.
  - Tambah `saveOptionalBankAccount()` di dalam transaksi `store()` dan `update()`: bila ketiga kolom kosong maka dilewati; bila salah satu terisi maka wajib lengkap, nomor rekening dienkripsi via `BankAccountCrypto` (`mpz_bank_accounts`, `is_primary=1`, `verification_status='PENDING'`), dan dicatat di audit `BANK_ACCOUNT_CREATE` (hanya `last4`).
  - `safeStoreOldInput()` ikut menghapus `account_number` agar nomor rekening mentah tidak pernah masuk flash session.
  - `edit()` dan `buildFilteredUnitModel()` hanya mengambil `bank_name` & `account_number_last4` (tidak pernah ciphertext/plaintext).
- `public/assets/js/app.js` & cache-bust (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`): hapus logika sub-jenjang sekolah, sinkronkan tampil/sembunyi opsi `Eksternal` + grid `grid-cols-1`/`grid-cols-2` saat kategori berganti (otomatis kembali ke `Internal` bila berpindah ke `Sekolah`/`Masjid`), isi/bersihkan hint rekening termasking pada modal Edit & tombol `Clear`, serta naikkan aset ke `tailwind.css?v=2.1` dan `app.js?v=7.5`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: perbarui assertion `testSimpleFormPreservesLegacyDataAffiliationPillsAndDetailTabs` dan tambah `testExternalAffiliationOnlyForYayasanKomunitasAndInlineBankAccount` (tolak `EXTERNAL` pada `SEKOLAH`/`MASJID`, rollback + tidak flash `account_number` saat rekening tidak lengkap, simpan terenkripsi + tampil termasking `****8901`).

Verifikasi:
- `php -l` (10 file PHP), `npm run build:css` (`tailwindcss v4.3.5`, `436ms`), `node --check public/assets/js/app.js`: lulus tanpa error.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **39 tests, 581 assertions — OK**.
- Verifikasi langsung di `http://localhost:8080/mpz` (`tailwind.css?v=2.1`, `app.js?v=7.5`, **0 error konsol**): dropdown `Akun PIC` tetap `44px` saat dibuka/fokus (tidak lagi membungkus 2 baris); `Jenjang Sekolah` tidak ada; `Eksternal` tampil di `Yayasan` & `Komunitas` dan otomatis tersembunyi + kembali ke `Internal` saat memilih `Sekolah` atau `Masjid`; kartu `Rekening Pengembalian (Opsional)` menampilkan `Nama Bank`, `Nomer Rekening`, dan `Nama Pemilik Rekening`.

## 2026-12-23 — Tab pil operasional & filter Akun PIC pada Database MPZ

- `app/Controllers/MpzUnitController.php`:
  - Ganti `computeAffiliationCounts()` dengan `buildQuickFilterExpressions()` + `computeQuickCounts()` (1 query `SUM(CASE WHEN ...)` memakai `$db->prefixTable(...)` yang kompatibel SQLite3 & MySQLi) untuk menghitung `Semua`, `Belum Punya Akun` (`no_pic`: tanpa PIC aktif dan tanpa undangan menunggu), `Menunggu Aktivasi` (`pending_invite`), `Belum Ada Rekening` (`no_bank`: tanpa rekening aktif terverifikasi), `Data Belum Lengkap` (`incomplete`: propinsi/kota/kecamatan/kelurahan/telepon/email ada yang kosong), dan `Nonaktif` (`inactive`: `partnership_status <> 'ACTIVE'`).
  - Tambah parameter `quick` dan `pic_status` (`has_pic`, `no_pic`, `pending_invite`) di `readListFilters()` dan `applyListFilterConditions()` agar bisa dikombinasikan bebas (mis. `pic_status=has_pic&quick=no_bank`).
  - Tambah kolom `verified_bank_count` pada `buildFilteredUnitModel()` dan kolom `Rekening Terverifikasi` (`Ya`/`Belum`) serta audit `quick`/`pic_status` pada `exportCsv()`.
- `app/Views/mpz/index.php`:
  - Ganti tab pil `Semua / Internal / Eksternal` menjadi tab operasional (`Semua`, `Belum Punya Akun`, `Menunggu Aktivasi` bila >0, `Belum Ada Rekening`, `Data Belum Lengkap`, `Nonaktif`) dan tambahkan hidden `input[name="quick"]`.
  - Ganti dropdown `Afiliasi` di bar filter utama menjadi **`Akun PIC`** (`#filter_pic_status`); pindahkan **`Afiliasi`** (`#filter_affiliation`) ke dalam `<details>` **Filter lainnya** (`sm:grid-cols-2 lg:grid-cols-4`, otomatis terbuka saat URL memakai `?affiliation=...`).
  - Tambah tautan badge ringkas `Belum ada rekening` di bawah nama mitra (mengarah ke `/mpz/{id}#rekening-pengembalian`) bila `verified_bank_count === 0`.
- `public/assets/js/app.js`, `resources/css/app.css`, & cache-bust (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`):
  - Sinkronkan hidden `input[name="quick"]` dan tautan `#mpz-export-btn` saat HTMX swap `#mpz-results`.
  - Beri tint kuning lembut pada count alert `.mpz-aff-pill.has-alert:not(.is-active) .mpz-aff-count`.
  - Tambah `flex-wrap: nowrap` & `min-width: 0` pada `.ts-wrapper.single .ts-control` agar tinggi kontrol Tom Select tidak melebar menjadi 2 baris saat fokus pada kotak filter sempit.
  - Naikkan cache-bust ke `tailwind.css?v=2.0` dan `app.js?v=7.4`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: perbarui assertion tab di `testSimpleFormPreservesLegacyDataAffiliationPillsAndDetailTabs` dan tambah `testOperationalQuickTabsAndPicStatusFilterWorkWithBankAndScope`.

Verifikasi:
- `php -l` (6 file PHP), `npm run build:css` (`tailwindcss v4.3.5`, `455ms`), `node --check public/assets/js/app.js`: lulus tanpa error.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **38 tests, 556 assertions — OK**.
- Verifikasi langsung di `http://localhost:8080/mpz` (`tailwind.css?v=1.9`, `app.js?v=7.4`, **0 error konsol**): bar filter utama menampilkan `Search`, `Kategori`, `Akun PIC`, `Propinsi`, `Reset`; `Afiliasi` ada di dalam `Filter lainnya`; tab pil menampilkan angka live; klik `Belum Punya Akun` menyinkronkan URL (`?quick=no_pic`), hidden `input[name="quick"]`, dan `Export CSV` (`?quick=no_pic`); klik `Reset` mengembalikan halaman bersih.

Catatan: setelah penambahan `flex-wrap: nowrap` + `min-width: 0` pada `.ts-control`, jalankan ulang `npm run build:css` (selesai) dan muat ulang keras (`Ctrl+Shift+R`) untuk memuat `tailwind.css?v=2.0`.

## 2026-12-23 — Penggantian tombol Hapus Data MPZ menjadi Aktifkan / Nonaktifkan

- `app/Controllers/MpzUnitController.php`: pada `updateStatus()`, alasan perubahan status untuk `INACTIVE` dibuat opsional (hanya `SUSPENDED` yang tetap wajib mengisi alasan); tambahkan dukungan `return_to` aman yang dibatasi hanya ke path relatif `/mpz` (beserta query string) agar pengguna tetap di daftar terfilter saat menonaktifkan/mengaktifkan dari tabel; perbarui pesan flash Indonesia agar menjelaskan data dan akun PIC tetap tersimpan.
- `app/Views/mpz/index.php` & `app/Views/mpz/show.php`: ganti tombol **Hapus** (`delete`) dan dialog `delete-mpz-*` menjadi tombol **Nonaktifkan** (`block`, pastel merah saat `ACTIVE`) / **Aktifkan** (`check_circle`, pastel hijau saat non-`ACTIVE`) lengkap dengan fallback dialog `#toggle-mpz-status-dialog`. Data unit, riwayat, dan akun PIC tetap utuh agar mudah diaktifkan kembali. Route backend `POST mpz/(:num)/hapus` tetap dipertahankan sementara untuk kompatibilitas audit/test lama.
- `public/assets/js/app.js`: ganti handler `[data-mpz-delete-open]` menjadi `[data-mpz-toggle-status]` memakai SweetAlert2 (dengan input `Catatan (opsional)`, validasi maks. 500 karakter, dan pengiriman form POST ber-CSRF + `return_to`).
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=1.8` dan `app.js?v=7.3`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: tambah `testToggleActiveInactiveReplacesDeleteUiAndKeepsDataAndPicIntact` (verifikasi tidak ada tombol hapus di UI, `INACTIVE` tanpa alasan menyimpan `active_to` dan mempertahankan login PIC, `return_to` filter `/mpz?q=...`, penolakan redirect eksternal, reaktivasi membersihkan `active_to`, dan `SUSPENDED` tetap wajib alasan).

Verifikasi:
- `php -l` (7 file PHP), `npm run build:css` (`tailwindcss v4.3.5`, `393ms`), `node --check public/assets/js/app.js`: lulus tanpa error.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **37 tests, 522 assertions — OK**.
- Verifikasi browser langsung di `http://localhost:8080/mpz` dan `http://localhost:8080/mpz/4` (`tailwind.css?v=1.8`, `app.js?v=7.3`, **0 error konsol**): tombol Hapus sudah hilang di tabel dan detail; tombol **Nonaktifkan** tampil rapi, dialog konfirmasi SweetAlert2 (`Nonaktifkan Unit MPZ?`, `Catatan (opsional)`, `Batal`, `Ya, Nonaktifkan`) terbuka dan tertutup bersih saat `Batal` (0 request `POST /status`).

## 2026-12-23 — Penyesuaian tampilan dropdown Tom Select agar serasi dengan input (unlayered CSS)

- **Akar masalah:** `tom-select.min.css` dimuat tanpa `@layer`, sedangkan tema kustom Tom Select sebelumnya berada di dalam `@layer components` Tailwind CSS v4. Sesuai aturan CSS Cascade Layers, stylesheet *unlayered* selalu menang sehingga dropdown tetap tampil kotak (`border-radius: 3px`, border `#d0d0d0`, chevron segitiga lama, disabled `opacity: 0.5`).
- `resources/css/app.css`: pindahkan seluruh aturan tema kustom Tom Select (`.ts-wrapper`, `.ts-control`, chevron garis halus yang berputar `180deg` saat dibuka, focus ring Royal Blue, state disabled rapi `#f8fafc`/`#e2e8f0` `opacity: 1`, panel `.ts-dropdown` radius `12px`, opsi radius `8px`, dan `.wilayah-opt-meta`) ke CSS *unlayered* setelah `@layer utilities`.
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=1.7`.

Verifikasi:
- `npm run build:css` (`tailwindcss v4.3.5`, `541ms`) dan `php -l` untuk 3 view layout/error: lulus tanpa error.
- Verifikasi langsung di `http://localhost:8080/mpz` (`tailwind.css?v=1.7` HTTP 200, **0 error konsol**): `Kodepos`, `Propinsi`, `Kota`, `Kecamatan`, dan `Kelurahan` seluruhnya sejajar (`44px`), radius `10px`, border `#cbd5e1` (disabled `#f8fafc`/`#e2e8f0`), focus ring `#2563eb`, chevron garis halus berputar saat dropdown dibuka, dan panel dropdown `12px` melayang rapi di atas modal tanpa terpotong.

## 2026-12-23 — Perbaikan bug dropdown Tom Select setelah filter → Reset di Data MPZ

- **Akar masalah:** tombol **Reset** pada `/mpz` menukar `#app-main` via HTMX (`outerHTML`). Sebelumnya `initDynamicControls(document)` dipanggil di `htmx:afterSwap` sebelum fase *settle* HTMX selesai. Ketika *settle* memulihkan atribut HTML server (`class="tw-select w-full"`), kelas `tomselected ts-hidden-accessible` dan `tabindex="-1"` milik Tom Select ikut tertimpa sehingga `<select>` asli muncul ganda di samping wrapper Tom Select dan merusak dropdown bertingkat wilayah.
- `public/assets/js/app.js`: pindahkan pemanggilan `initDynamicControls(document)` dari `htmx:afterSwap` ke `htmx:afterSettle`, dan tambahkan *self-heal* agar `selectEl.tomselect` memastikan kelas `tomselected ts-hidden-accessible` serta `tabindex="-1"` tetap terpasang.
- `app/Views/layouts/app.php` & `app/Views/layouts/auth.php`: naikkan cache-bust skrip ke `app.js?v=7.2`.

Verifikasi:
- `node --check public/assets/js/app.js`, `php -l app/Views/layouts/app.php`, `php -l app/Views/layouts/auth.php`: lulus tanpa error.
- Verifikasi browser langsung di `http://localhost:8080/mpz` (`app.js?v=7.2`): alur **filter (`test`) → Reset → Tambah Data** lulus seluruhnya (0 error konsol, keempat `<select>` wilayah tersembunyi rapi tanpa duplikat native, `Kecamatan`/`Kelurahan` terkunci sampai induk dipilih, 0 `.ts-dropdown` nyangkut terbuka); `DKI Jakarta` → 6 kota → `Kota Administrasi Jakarta Selatan` → 10 kecamatan → `Kebayoran Baru` → 10 kelurahan (`Selong`, `Melawai`, dll.); tombol **Clear** mereset bersih dan mengetik `Bandung` langsung di `Kota` otomatis mengisi `Propinsi = Jawa Barat`.

## 2026-12-23 — Dropdown pencarian bertingkat Kota, Kecamatan, dan Kelurahan (offline)

- `app/Data/wilayah/` *(baru, 79 file, 2,74 MB)*: dataset wilayah administratif Indonesia resmi (Kepmendagri No 300.2.2-2138 Tahun 2025 dari `cahyadsn/wilayah`, lisensi MIT) dipecah per propinsi agar ringan di shared hosting dan berjalan 100% offline tanpa dependensi API eksternal (`provinces.json` 38 propinsi, `regencies.json` 514 kota/kabupaten, `districts/{prov}.json` 7.285 kecamatan, `villages/{prov}.json` 83.762 kelurahan/desa, `SOURCES.txt`). Nama kode `31` diselaraskan ke `DKI Jakarta` dan `34` ke `DI Yogyakarta` agar cocok 100% dengan `mpz_indonesian_provinces()`.
- `app/Controllers/IndonesiaRegionController.php` *(baru)* & `app/Config/Routes.php`: tambah endpoint JSON read-only berproteksi `auth` (`GET referensi/wilayah/kota`, `kecamatan`, `kelurahan`) dengan validasi regex ketat pada kode wilayah (HTTP 400 untuk kode tidak valid / path traversal), dukungan alias `DKI Jakarta` ↔ `Daerah Khusus Ibukota Jakarta` dan `DI Yogyakarta` ↔ `Daerah Istimewa Yogyakarta`, pencocokan nama kota pendek/legacy (`Jakarta Selatan` → `31.74`), serta header `Cache-Control: private, max-age=86400` dan `X-Content-Type-Options: nosniff`.
- `app/Views/mpz/mitra_fields.php`: ubah input `Kota`, `Kecamatan`, dan `Kelurahan` menjadi `<select>` Tom Select bertingkat (`data-wilayah-role="province|city|district|subdistrict"`, `data-wilayah-base`, `data-initial-value`) dan tambah hidden `location_submitted=1`.
- `app/Controllers/MpzUnitController.php`: hormati `location_submitted=1` pada `update()` agar saat pengguna mengosongkan `Kota` (yang menonaktifkan `Kecamatan`/`Kelurahan`), nilai lama `district`/`subdistrict` ikut terbersihkan menjadi `null`, sementara POST parsial lama tetap menjaga kolom tersimpan.
- `public/assets/js/app.js`: perluas konfigurasi Tom Select untuk `city` (`maxOptions: 600`, `searchField: ['text', 'province']`, label propinsi saat belum difilter) serta `district`/`subdistrict` (`maxOptions: 250`); tambah `container._hydrateWilayah()` dengan cache Promise in-flight, auto-isi `Propinsi` saat memilih `Kota` langsung, pencocokan nama legacy tanpa menimpa teks tersimpan, proteksi race condition (`seq`), serta reset pada tombol `Clear` dan modal Edit.
- `resources/css/app.css` & cache-bust (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`): tambah styling Tom Select disabled & `.wilayah-opt-meta`, kompilasi ulang `public/assets/css/tailwind.css`, dan naikkan query cache-bust ke `tailwind.css?v=1.6` dan `app.js?v=7.1`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: tambah `testIndonesiaRegionLookupEndpointsAndCascadingSelectMarkup` (cek auth guard, kesesuaian 38 propinsi helper vs JSON, 514 kota/kabupaten, alias DKI & DIY, lookup kode & nama pendek, 10 kelurahan Kebayoran Baru, HTTP 400 path traversal, markup `<select>`, serta clear `Kota` menghapus `district`/`subdistrict`).

Verifikasi:
- `php -l` pada 8 file PHP baru/diubah: 0 syntax error.
- `npm run build:css`: berhasil (`tailwindcss v4.3.5`, `763ms`).
- `node --check public/assets/js/app.js`: lulus (exit code 0).
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **36 tests, 497 assertions — OK** (0 failure, 0 error, 0 warning/risky).

Catatan: saat pengujian awal terdeteksi perbedaan nama kode `31` (`Daerah Khusus Ibukota Jakarta` di `wilayah.sql` vs `DKI Jakarta` di helper); sudah diselaraskan di `provinces.json`, `IndonesiaRegionController`, dan `app.js` serta dikunci dengan assertion diff 0 di PHPUnit. Lakukan muat ulang keras (`Ctrl+Shift+R`) di browser untuk memuat `tailwind.css?v=1.6` dan `app.js?v=7.1`.

## 2026-12-23 — Penyesuaian kolom Alamat Data MPZ menjadi 6 field

- `app/Database/Migrations/2026-12-23-000010_AddDistrictAndSubdistrictToMpzUnits.php` *(baru)*: tambah kolom nullable `district` (Kecamatan) dan `subdistrict` (Kelurahan) `VARCHAR(100)` pada tabel `mpz_units` secara idempoten (`fieldExists`) dan reversible (`down()`), kompatibel SQLite3 dan MySQLi tanpa klausa `after`.
- `app/Models/MpzUnitModel.php`: daftarkan `district` dan `subdistrict` pada `$allowedFields` sambil mempertahankan `regency` (non-destruktif).
- `app/Helpers/mpz_helper.php`: perbarui `mpz_format_location()` untuk memformat `subdistrict`, `district`, `city` (dengan fallback `regency` jika `city` kosong), `province`, dan `postal_code`.
- `app/Controllers/MpzUnitController.php`:
  - `store()` & `update()`: wajibkan `address` (`required|min_length[3]|max_length[1000]`, pesan `'Alamat wajib diisi.'`), validasi `district` & `subdistrict` (`permit_empty|max_length[100]`), perbarui pesan `postal_code` menjadi `'Kodepos harus terdiri dari 5 digit angka.'`, simpan `district`/`subdistrict`, dan jaga kolom `regency` lama agar tidak tertimpa saat tidak dikirim di POST.
  - `exportCsv()`: ubah header & nilai lokasi menjadi urutan `Alamat`, `Kodepos`, `Propinsi`, `Kota`, `Kecamatan`, `Kelurahan`.
  - `applyListFilterConditions()`: perluas pencarian `q` ke `district` dan `subdistrict`.
- `app/Views/mpz/mitra_fields.php`, `quick_dialog.php`, `form.php`, `index.php`, `show.php`:
  - Susun ulang kartu **Lokasi** pada modal & form halaman menjadi 6 field berurutan: `Alamat *` (wajib, penuh), `Kodepos` + `Propinsi` (Tom Select 38 provinsi), serta `Kota` + `Kecamatan` + `Kelurahan`; hapus input `Kabupaten` (`regency`) dari form.
  - Selaraskan filter bar `index.php` ke label `Propinsi` / `Semua Propinsi` dan teruskan `data-district` / `data-subdistrict` ke modal edit.
  - Tampilkan 6 baris eksplisit (`Alamat`, `Kodepos`, `Propinsi`, `Kota`, `Kecamatan`, `Kelurahan`) pada kartu **Data Mitra & Lokasi** di `show.php` dan tampilkan `Kabupaten (data tersimpan)` secara kondisional di **Informasi Tambahan** bila data lama berbeda dari `Kota`.
- `public/assets/js/app.js` & cache-bust (`app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`): isi `edit_mpz_district` & `edit_mpz_subdistrict` pada handler `[data-mpz-edit-open]`, kompilasi ulang `public/assets/css/tailwind.css`, dan naikkan query cache-bust ke `tailwind.css?v=1.5` dan `app.js?v=7.0`.
- `tests/feature/HtmxUxTest.php` & `tests/feature/MpzCrudAndPicLoginTest.php`: tambahkan `address` wajib pada seluruh payload uji simpan/update MPZ, uji validasi `Alamat` kosong, `Kodepos` invalid, simpan & pencarian `district`/`subdistrict`, header/isi CSV 6 kolom lokasi, pelestarian `regency` lama saat edit, serta tampilan 6 label lokasi di form & detail.

Verifikasi:
- `php -l` pada 14 file PHP baru & yang diubah: 0 syntax error.
- `php spark migrate` & `php spark migrate:status`: migrasi `2026-12-23-000010` berhasil dijalankan (Batch 7).
- `npm run build:css`: berhasil (`tailwindcss v4.3.5`, selesai dalam 596ms).
- `node --check public/assets/js/app.js`: lulus (exit code 0).
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **35 tests, 453 assertions — OK** (0 failure, 0 error, 0 warning/risky).

Catatan: `Propinsi` memakai dropdown searchable 38 provinsi Indonesia, sedangkan `Kodepos`, `Kota`, `Kecamatan`, dan `Kelurahan` berupa input teks ringan tanpa API eksternal (sesuai keputusan pengguna untuk lingkungan shared hosting). Lakukan muat ulang keras (`Ctrl+Shift+R`) di browser untuk memuat `tailwind.css?v=1.5` dan `app.js?v=7.0`.

## 2026-12-23 — Penyederhanaan & perbaikan UX/UI modul Data MPZ

- `app/Helpers/mpz_helper.php`: seragamkan label tampilan `EXTERNAL` menjadi **`Eksternal`** (enum DB `EXTERNAL` tetap tidak berubah) pada `mpz_badge_html()`, `mpz_affiliation_types()`, dan `mpz_affiliation_label()`.
- `app/Controllers/MpzUnitController.php`:
  - Tambah `computeAffiliationCounts()` + `applyListFilterConditions()` (memakai `select()` + `selectCount()` agar aman dengan prefix tabel `db_` di SQLite & MySQL) untuk menghitung jumlah `Semua`, `Internal`, dan `Eksternal` sesuai scope akses dan filter aktif selain `affiliation`.
  - Hapus query `unitOptions` dan `foundations` dari `index()`, `create()`, dan `edit()` (pertahankan dukungan query string `?unit_id=` di `buildFilteredUnitModel()` demi kompatibilitas tautan lama/test).
  - Pada `edit()`, kirim `primaryPicUsername` dan `activePicCount` ke form simpel; pada `store()`, samakan default `partnership_status = 'ACTIVE'`, `leader_title` dari kategori, deteksi otomatis `pic_access_mode = 'direct'` jika username/password diisi, dan izinkan `allow_fallback_identity` untuk form simpel (`index_modal` & `full_simple_form`).
  - Pada `update()`, periksa `array_key_exists` di POST agar seluruh kolom historis yang tidak tampil di form simpel (`foundation_name`, `region_id`, `leader_title`, `leader_name`, `pic_title`, `partnership_status`, `legacy_ref`, `is_kpw`, `sk_number`, `sk_valid_until`, `active_from`, `active_to`, `metadata_json`, `notes`) tetap terjaga di DB dan tidak tertimpa kosong; jalankan `syncPrimaryPicCredentials()` saat kredensial PIC hadir di POST dari modal maupun `/mpz/{id}/edit`.
  - Pada `show()`, teruskan `activeTab` dari flashdata `active_mpz_tab` (atau `pic` saat `reopen_dialog === 'add-pic-dialog'`).
- `app/Controllers/MpzPicController.php` & `app/Controllers/MpzBankAccountController.php`: tambahkan flashdata `active_mpz_tab` (`pic` / `rekening`) pada redirect ke `/mpz/{unitId}` tanpa mengubah URL redirect.
- `app/Views/mpz/pic_login_fields.php` *(baru)*, `mitra_fields.php`, `quick_dialog.php`, & `form.php`:
  - Satukan modal Tambah/Edit dan `/mpz/tambah` & `/mpz/{id}/edit` ke 1 struktur form simpel 4 kartu (`Data Mitra`, `Lokasi`, `Kontak`, dan `Akun Login PIC (Opsional)` reusable via `pic_login_fields.php`), lengkap dengan catatan multi-PIC bila unit punya >1 akun PIC aktif.
  - Hapus field ribet dari form (Kepala Sekolah/pimpinan, Jabatan PIC, Yayasan pengelola, Wilayah, Status, SK/Legalitas, KPW, Catatan, checkbox aktivasi) dan hapus tautan `Formulir lengkap`.
  - Ubah **Jenjang Sekolah** dari `<select>` menjadi 4 tombol radio segmented cepat (`TK`, `SD`, `SMP`, `SMA`) yang tersinkron ke input kategori tersembunyi; ubah label `External` menjadi `Eksternal`; perbaiki kontras border (`border-slate-300`) dan placeholder (`placeholder:text-slate-500`).
  - Ubah header modal Tambah/Edit menjadi putih bersih bergaris bawah halus dengan ikon badge lembut.
- `app/Views/mpz/index.php`:
  - Tambah **tab pil cepat afiliasi** (`Semua (N)` · `Internal (N)` · `Eksternal (N)`) via HTMX di bar atas `#mpz-results` beserta sinkronisasi dropdown `#filter_affiliation` dan tombol `Export CSV` (`#mpz-export-btn`).
  - Seragamkan filter bar menjadi 1 gaya kotak (`Search`, `Kategori`, `Afiliasi`, `Provinsi`, `Reset` + `<details>` Filter lainnya untuk `Wilayah`, `Status kemitraan`, dan `Baris per halaman`); hapus dropdown `Nama MPZ` (`#filter_unit_id`).
  - Rapikan tabel menjadi 7 kolom tanpa *nested scroll* (`KATEGORI`, `NAMA MITRA`, `AFILIASI`, `LOKASI`, `KONTAK`, **`AKUN PIC`** gabungan username + jumlah PIC + `Ubah sandi`/`+ Buat akun`, dan **`AKSI`** sejajar horizontal Edit & Hapus; hapus kolom `PASS` terpisah).
- `app/Views/mpz/show.php`: tata ulang halaman detail dengan Tab aksesibel (`Profil`, `Akun PIC`, `Rekening`, `Riwayat & Audit`) lengkap dengan counter badge dan dukungan anchor hash (`#mpz-pic-access-heading`, `#rekening-pengembalian`); tab `Profil` fokus pada Data Mitra & Lokasi + Kontak, dan kartu `Informasi Tambahan (Data Tersimpan)` hanya tampil bila ada data historis terisi. Header modal pendukung (`Ubah Status`, `Tambah PIC`, `Tambah Rekening`, `Verifikasi Rekening`) diseragamkan putih bersih.
- `resources/css/app.css`, `public/assets/js/app.js`, & cache-bust `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`: hapus aturan underline-only `#mpz-filter-form`, selaraskan breakpoint kartu mobile `@media (max-width: 1023px)` dengan `max-lg:`, tambah gaya `.mpz-aff-pill` dan `.mpz-tab-btn`, dukung radio segmented jenjang sekolah, sinkronisasi HTMX afiliasi/ekspor, handler tab Detail (klik + keyboard + hashchange), dan naikkan aset ke `tailwind.css?v=1.4` & `app.js?v=6.9`.
- `tests/feature/MpzCrudAndPicLoginTest.php` & `tests/feature/HtmxUxTest.php`: sesuaikan assertion tabel/form baru dan tambah `testSimpleFormPreservesLegacyDataAffiliationPillsAndDetailTabs` untuk memverifikasi pelestarian data historis, tab pil afiliasi & scope PIC, label `Eksternal`, serta tab Detail.

Verifikasi:
- `php -l` pada seluruh 15 file PHP yang diubah/ditambahkan: 0 error sintaks.
- `npm run build:css`: berhasil (`tailwindcss v4.3.5`, selesai dalam 1 s, menghasilkan `public/assets/css/tailwind.css`).
- `node --check public/assets/js/app.js`: lulus (exit code 0).
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): **35 tests, 419 assertions — OK** (0 failure, 0 error, 0 warning/risky).

Catatan: saat implementasi awal, `computeAffiliationCounts()` memicu error prefix tabel `db_` di SQLite karena `select(..., false)`; sudah diperbaiki memakai `select()` + `selectCount()` yang aman untuk SQLite dan MySQL. Pemeriksaan visual browser pada desktop, tablet (`980px`), dan mobile (`390px`) dapat dilakukan langsung di server lokal setelah muat ulang keras (`Ctrl+Shift+R`).

## 2026-12-23 — Tata letak modal cepat Tambah/Edit MPZ sesuai gambar acuan

- `app/Views/mpz/quick_dialog.php`, `app/Views/mpz/mitra_fields.php`, & `public/assets/css/app.css`:
  - Lebar modal cepat diperbesar menjadi `min(62rem, calc(100vw - 2rem))` (`~992px`) dengan area isi berlatar lembut (`bg-cloud-white/60`) dan 3 kartu putih terpisah (`Data Mitra`, `Lokasi`, `Kontak`) ber-shadow tipis (`shadow-card`).
  - `Data Mitra`: 4 tombol kategori sejajar (`Yayasan`, `Sekolah`, `Komunitas`, `Masjid`), tautan `Kategori spesifik lainnya / tambah kategori baru`, tautan kanan **`Formulir lengkap`** sejajar label `Nama Mitra` (mempertahankan `#edit_mpz_detail_link` pada modal Edit), serta baris 2 kolom untuk `Afiliasi` (`Internal`/`External`) dan `Status Internal` (`Mitra`/`Cabang`).
  - `Lokasi`: 1 baris 4 kolom di desktop (`Provinsi` Tom Select, `Kota`, `Kabupaten`, `Kode Pos`) diikuti textarea `Alamat Lengkap` lebar penuh.
  - `Kontak`: 1 baris 3 kolom di desktop (`Nama Kontak (PIC)`, `Nomor Telepon`, `Email`).
  - Footer aksi (`Clear`, `Batal`, `Simpan Data`) tetap dipin di bawah dialog (`rounded-b-2xl`).
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: naikkan cache-bust ke `tailwind.css?v=1.3`.

Verifikasi:
- `npm run build:css`: berhasil (`tailwindcss v4.3.5`, 408 ms).
- `php -l` seluruh file PHP yang diubah dan cek `#edit_mpz_detail_link` di `public/assets/js/app.js`: lulus.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): 34 tes dan 359 assertion lulus.
- QA browser terisolasi (`http://127.0.0.1:8089`, `tailwind.css?v=1.3` & `app.js?v=6.5`): seluruh aset HTTP 200 dengan 0 error konsol; `/mpz` menampilkan pil kategori pastel tanpa border (`SDIA`), header tabel `#EEF2F7`, tombol Edit/Hapus pastel tanpa border, dropdown single-border, area tabel `982px` di `1280×800`; modal `#add-mpz-dialog` selebar `992px` menampilkan 3 kartu putih (`Data Mitra`, `Lokasi` 4 kolom sejajar, `Kontak` 3 kolom sejajar), tautan `Formulir lengkap` kanan label `Nama Mitra *`, `Internal` Soft Blue + border Royal Blue, `Sekolah` aktif Royal Blue ikon/teks putih, dropdown Tom Select `Provinsi` auto-flip ke atas tanpa terpotong, footer `Clear`/`Batal`/`Simpan Data` tetap terlihat tanpa scroll, serta mobile `390×844` tanpa horizontal overflow.

Catatan: jalankan `npm run build:css` bila mengubah utility Tailwind atau `resources/css/app.css`.

## 2026-12-23 — Penyempurnaan visual Modern Corporate dengan pendekatan Material 3

- `public/assets/css/tokens.css`, `public/assets/css/app.css`, & `resources/css/app.css`:
  - Lebar area konten utama diperbesar dari `1240px` ke `1680px` (`--content-max: 1680px`) dengan padding desktop lebih ringkas (`24px`) agar ruang kosong kiri/kanan berkurang pada layar lebar.
  - Radius diseragamkan `10px` untuk input/dropdown/tombol (`--radius-sm`/`--radius-md`/`--radius-input`) dan `16px` untuk card/dialog (`--radius-lg`/`--radius-xl`/`--radius-card`).
  - Shadow ditipiskan (`--shadow-card: 0 1px 2px rgba(15, 27, 53, 0.04)`, `--shadow-dialog: 0 12px 32px rgba(15, 27, 53, 0.14)`).
  - Double border pada seluruh dropdown (Tom Select `.ts-wrapper`/`.ts-control`/`.ts-control > input` maupun `.form-select:focus-visible`) dihilangkan lewat reset `border: 0; outline: none; box-shadow: none` pada wrapper & input dalam serta fokus tunggal ring halus `rgba(37,99,235,0.12)`.
  - Tambah token tabel header abu-abu kebiruan (`--color-table-head: #eef2f7`) dan hover baris lembut (`--color-row-hover: #f4f7fc`), termasuk untuk `.data-table`.
  - Tombol aksi ikon Data Wilayah (`.region-action-btn.{is-edit,is-danger,is-activate}`) dibuat tonal pastel tanpa border (`border: 0; border-radius: 10px`).
- `app/Helpers/mpz_helper.php`: tambah `mpz_category_badge_class()` yang memetakan kode kategori/grup ke pil pastel Material 3 dengan teks gelap kontras tinggi (`TKIA`, `SDIA`, `SMPIA`, `SMAIA`, `SEKOLAH`, `YAYASAN`, `MASJID`, `KOMUNITAS`, `KORPORASI`, fallback slate).
- `app/Views/layouts/{app,auth}.php`, `app/Views/errors/html/error_403.php`, & `app/Views/mpz/{index,mitra_fields,quick_dialog,form,show}.php`: naikkan aset ke `tailwind.css?v=1.2`; tegaskan `font-sans` (**Plus Jakarta Sans**) dan ikon putih eksplisit pada menu aktif biru di sidebar navy; terapkan `mpz_category_badge_class()`, header `bg-table-head` + hover `bg-row-hover`, tombol Edit/Hapus/Cabut pastel tanpa border (`border-0 rounded-[10px]`), form lengkap diperlebar (`max-w-4xl` → `max-w-6xl`), serta seluruh input/card/shadow diselaraskan (`rounded-[10px]`, `rounded-2xl`, `shadow-card`, `shadow-dialog`).

Verifikasi:
- `npm run build:css`: berhasil (`tailwindcss v4.3.5`, 235 ms); seluruh token baru (`bg-table-head`, `hover:bg-row-hover`, `shadow-card`, `shadow-dialog`, warna pastel kategori, `--content-max:1680px`, `#eef2f7`, `#f4f7fc`) terkonfirmasi ada di `public/assets/css/tailwind.css`.
- `php -l` seluruh 9 file PHP yang disentuh dan `node --check public/assets/js/app.js`: lulus.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): 34 tes dan 359 assertion lulus.

Catatan: verifikasi visual otomatis di browser untuk `tailwind.css?v=1.2` belum dijalankan ulang karena percakapan belum terbuka di jendela Hub pasca-restart sebelumnya; muat ulang keras halaman di browser untuk memeriksa tampilan `v1.2`.

## 2026-12-23 — Migrasi Tailwind CSS v4, palet warna resmi, dan perbaikan modal Data MPZ

- `package.json` & `resources/css/app.css`: pasang `@tailwindcss/cli` (`tailwindcss v4.3.5`) dengan skrip `npm run build:css` dan `npm run watch:css` yang mengompilasi ke `public/assets/css/tailwind.css`. Token `@theme` mengikuti palet resmi: Deep Navy `#0F1B35`, Royal Blue `#2563EB`, Soft Blue `#EFF6FF`, Cloud White `#F6F8FC`, White `#FFFFFF`, Cool Gray `#E2E8F0`, Midnight `#0F172A`, Slate `#64748B`, Aktif/Internal `#15803D`/`#DCFCE7`, Info/Cabang `#1D4ED8`/`#DBEAFE`, Edit/Pending `#B45309`/`#FEF3C7`, Hapus/Nonaktif `#DC2626`/`#FEE2E2`, dan Eksternal `#7C3AED`/`#EDE9FE`. CSS lama dilapis via `layer(base)` (`base.css`) dan `layer(components)` (`app.css`) agar modul lama tetap utuh.
- `public/assets/css/tokens.css`, `public/assets/css/app.css`, & `app/Helpers/mpz_helper.php`: sinkronkan variabel warna ke palet resmi, hapus `@import` ganda di `app.css`, tambahkan `.status-external`, dan arahkan badge `EXTERNAL` ke kelas `external`.
- `app/Views/layouts/{app,auth}.php` & `app/Views/errors/html/error_403.php`: ganti stylesheet ke `tailwind.css?v=1.1` dan `app.js?v=6.5`, rapikan shell sidebar Deep Navy (`#0F1B35`), menu aktif Royal Blue (`#2563EB`), topbar mobile putih, dan latar Cloud White (`#F6F8FC`).
- `app/Views/mpz/{mitra_fields,quick_dialog,index,form,show}.php`: migrasikan seluruh antarmuka Data MPZ ke utility class Tailwind CSS v4 (termasuk badge `External` ungu `bg-ext-bg text-ext-ink`, `Cabang` biru `bg-info-bg text-info-ink`, `Mitra` hijau `bg-ok-bg text-ok-ink`, tombol Edit kuning & Hapus merah, tabel responsif mobile 2 kolom, dan pemisahan footer aksi agar selalu terlihat).
- Perbaikan pasca-QA browser:
  - `resources/css/app.css`: pindahkan `.mpz-cat-card.is-selected`, `.mpz-seg-radio.is-selected`, dan `.mpz-mode-card.is-selected` ke `@layer utilities` agar tidak tertimpa `bg-white`/`border-cool-gray`/`text-midnight` (ikon kartu aktif kembali putih di atas Royal Blue); tambahkan `.mpz-quick-dialog { overflow: visible; }`, `.app-dialog .ts-dropdown { position: fixed; z-index: 950; }`, dan aturan error `select[aria-invalid="true"] + .mpz-select-error`.
  - `public/assets/js/app.js`: posisi dropdown Tom Select di dalam `<dialog>` kini memakai `position: fixed` terhadap viewport dengan auto-flip ke atas bila ruang bawah sempit dan sinkron saat scroll/resize.
  - `app/Views/mpz/quick_dialog.php` & `app/Views/mpz/show.php`: lepas `overflow-hidden` pada dialog, pakai `rounded-t-2xl`/`rounded-b-2xl`, serta pin footer (`Clear`/`Batal`/`Simpan Data` dan `Batal`/`Simpan Akses PIC`) di luar container `overflow-y-auto`.

Verifikasi:
- `npm run build:css`: berhasil (`tailwindcss v4.3.5`, `public/assets/css/tailwind.css` ter-minify tanpa error); seluruh hex palet resmi dan aturan utility perbaikan (`.mpz-cat-card.is-selected`, `.mpz-seg-radio.is-selected`, `.mpz-mode-card.is-selected`, `.mpz-quick-dialog{overflow:visible}`, `.app-dialog .ts-dropdown{position:fixed}`) terkonfirmasi ada di hasil build.
- `php -l` pada seluruh helper/layout/error/view MPZ yang diubah dan `node --check public/assets/js/app.js`: lulus.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): 34 tes dan 359 assertion lulus.
- QA browser pada `tailwind.css?v=1.0` (`127.0.0.1:8089`, `1280×800` & `390×844`): `/mpz`, `/mpz/tambah`, `/mpz/1`, `/beranda`, dan `/master/wilayah` HTTP 200 tanpa error konsol, border tunggal Tom Select (`offset 0 px`), nol overflow desktop maupun mobile `390×844`, drawer sidebar berfungsi; 3 kekurangan modal ditemukan lalu diperbaiki pada `tailwind.css?v=1.1` dan `app.js?v=6.5`.

Catatan: jalankan `npm run build:css` setiap kali mengubah `resources/css/app.css` atau menambah utility Tailwind baru pada view/helper/JS. Verifikasi ulang visual di browser untuk `tailwind.css?v=1.1` / `app.js?v=6.5` serta badge ungu `External` perlu dilakukan saat percakapan terbuka di jendela Hub (browser subagent tidak tersedia setelah restart server karena error `conversation is not open in any Hub window`).

## 2026-12-22 — Struktur Data MPZ (Data Mitra, Lokasi, Kontak) & UX ringan Tom Select + SweetAlert2

- Migrasi `app/Database/Migrations/2026-12-22-000009_AddMitraAffiliationAndLocationToMpzUnits.php` & `app/Database/Seeds/CoreSeeder.php`: tambah kolom `affiliation_type` (default `INTERNAL`), `internal_type`, `province`, `regency`, dan `postal_code` beserta indeks pada `affiliation_type`/`province`; tambah kategori `SEKOLAH` secara idempoten.
- `app/Models/MpzUnitModel.php` & `app/Helpers/mpz_helper.php`: tambah kolom baru ke `$allowedFields`; tambah helper `mpz_affiliation_types()`, `mpz_internal_types()`, `mpz_affiliation_label()`, `mpz_indonesian_provinces()` (38 provinsi), `mpz_primary_category_meta()`, `mpz_format_location()`, serta badge `INTERNAL`/`EXTERNAL`.
- Aset vendor self-hosted lokal (tanpa jQuery): `public/assets/vendor/tom-select/` (Tom Select v2.7.0) dan `public/assets/vendor/sweetalert2/sweetalert2.all.min.js` (SweetAlert2 v11), dimuat di `app/Views/layouts/app.php` bersama versi `app.css?v=7.2` dan `app.js?v=6.4` (juga di `layouts/auth.php` dan `error_403.php`).
- `app/Config/Routes.php` & `app/Controllers/MpzUnitController.php`: tambah route & endpoint `GET /mpz/ekspor` (`exportCsv()` UTF-8 BOM, sanitasi anti formula-injection, hormati filter dan scope akses PIC, tanpa kata sandi/hash); refactor query filter/sort (`buildFilteredUnitModel()` + `readListFilters()`) untuk filter `affiliation`, `province`, sort kolom server-side (`name`, `category`, `affiliation`, `province`, `created_at`), dan `per_page`; validasi `internal_type` (`MITRA`/`CABANG` wajib bila `INTERNAL` dari form baru, dipaksa `null` bila `EXTERNAL`) dan `postal_code` (5 digit angka).
- `app/Views/mpz/{mitra_fields,quick_dialog,form,index,show,category_options}.php`, `app/Views/partials/flash.php`, `public/assets/js/app.js`, & `public/assets/css/app.css`: struktur 3 bagian **Data Mitra** (4 pilihan kategori `Yayasan`/`Sekolah` + sub-jenjang opsional `TKIA`/`SDIA`/`SMPIA`/`SMAIA`/`SEKOLAH`/`Komunitas`/`Masjid`, label `Nama <Kategori>` dinamis, pilihan `Internal [Mitra/Cabang]` vs `External`), **Lokasi** (Provinsi Tom Select 38 provinsi, Kota, Kabupaten, Kode Pos, Alamat Lengkap), **Kontak** (Nama Kontak, Nomor Telepon, Email) + akun login PIC; toast & konfirmasi hapus/cabut memakai SweetAlert2 (dengan `inputValidator` alasan minimal 3 karakter dan fallback HTML bila JS mati); tema Tom Select selaras `tokens.css` (border tunggal 44 px).
- `tests/feature/MpzCrudAndPicLoginTest.php`: tambah `testMitraCategoriesAffiliationLocationValidationAndCsvExport` dan sesuaikan assertion kolom tabel baru.

Verifikasi:
- `php -l` pada seluruh file PHP baru/diubah dan `node --check public/assets/js/app.js`: lulus.
- Migrasi SQLite sementara (`verify_mpz.sqlite`, 9 migrasi penuh) + `CoreSeeder`: lulus.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): 34 tes dan 359 assertion lulus.
- Browser lokal terisolasi (`127.0.0.1:8089`, `1280×800` & `390×844`): seluruh aset lokal HTTP 200, 4 kategori + label dinamis + sub-jenjang sekolah, toggle Internal/External, pencarian Tom Select Provinsi, SweetAlert2 toast & `inputValidator` hapus aman, sort kolom HTMX, filter afiliasi, unduh Export CSV, form `/mpz/tambah`, border tunggal `.ts-wrapper.form-select` (`182.78×44` exact alignment), serta zero overflow di `390 px` — lulus tanpa error konsol.

Catatan: jalankan `php spark migrate` pada database lokal Anda agar 5 kolom baru (`affiliation_type`, `internal_type`, `province`, `regency`, `postal_code`) dan kategori `SEKOLAH` tersedia. Tidak ada perubahan pada database operasional selama pengujian.

## 2026-12-22 — Tabel 9 kolom Database MPZ dan modal cepat Tambah/Edit MPZ sesuai acuan

- `app/Views/mpz/index.php` dan `app/Views/mpz/quick_dialog.php`: merombak halaman `/mpz` menjadi judul **Database MPZ**, filter bar 1 baris (`Kategori`, `Nama MPZ`, `Search` + tombol kaca pembesar, `Reset`, plus `Filter lanjutan` lipat), tabel 9 kolom (`KATEGORI` pil biru, `NAMA MPZ`, `KEPALA SEKOLAH`, `PIC`, `TELP`, `EMAIL`, `USER` username PIC, `PASS` termasking `••••••••` + tombol `Ubah`, `EDIT DATA` ikon kotak edit & hapus bertumpuk), serta modal cepat berkepala biru **Tambah MPZ** dan **Edit MPZ** (`Username`, `Password`, `Kategori`, `Nama MPZ`, `Telp`, `Kepala Sekolah`, `PIC`, `Email`, pengaturan tambahan lipat, dan tombol `Clear`, `Batal`, `Simpan Data`).
- `app/Libraries/MpzPicAccessService.php` dan `app/Controllers/MpzUnitController.php`: menyesuaikan kebijakan kata sandi PIC menjadi minimal 8 karakter (tetap di-hash aman via `password_hash`, tanpa pernah disimpan/ditampilkan teks terbuka), mendukung pembuatan akun PIC berbasis username walau email kosong (fallback email internal `{username}@mpz.local`) atau email dipisah koma, menambahkan `syncPrimaryPicCredentials()` untuk ubah username/reset sandi PIC dari modal Edit MPZ, dan memuat `primary_pic_username` di query daftar `/mpz`.
- `app/Views/mpz/{form,show}.php`, `public/assets/js/app.js`, `public/assets/css/app.css`, serta versi aset (`app.css?v=7.0`, `app.js?v=6.3`) di kedua layout dan `error_403.php`: handler modal cepat (`data-mpz-edit-open`, `data-focus-password`, `data-mpz-modal-clear`, sinkron label pimpinan mengikuti kategori), dukungan tambah kategori/yayasan inline di dalam modal, dan proporsi tabel/modal yang muat utuh di `1280×800` maupun kartu responsif `390 px`.
- `tests/feature/MpzCrudAndPicLoginTest.php`: tambah `testQuickModalCreateAndEditMpzWithEightCharPasswordAndMaskedPassColumn` untuk memverifikasi modal cepat Tambah/Edit MPZ, sandi 8 karakter, kolom `PASS` termasking (tidak pernah mengekspos sandi terbuka), serta login PIC dengan username/sandi baru.

Verifikasi:
- `php -l` seluruh file PHP terkait dan `node --check public/assets/js/app.js`: lulus.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): 33 tes dan 324 assertion lulus.
- Browser lokal terisolasi (`127.0.0.1:8089`, SQLite sementara): filter bar, modal `Tambah MPZ`, tombol `Clear`, tambah 2 unit MPZ + PIC (`ZISAA36`/`desisuci`, `SDIA37B`/`SDIA37B1`), tabel 9 kolom utuh tanpa scroll horizontal di `1280×800`, tombol footer modal tidak terpotong, klik `Ubah` di kolom `PASS` memfokuskan field Password dan mereset sandi ke `desibaru`, login PIC dengan sandi baru berhasil ke **Beranda Mitra MPZ**, layout mobile `390 px` tanpa overflow, serta hapus aman dari tombol sampah — seluruhnya lulus tanpa error konsol.

Catatan: kata sandi PIC tidak pernah disimpan atau ditampilkan dalam bentuk teks terbuka; kolom `PASS` selalu menampilkan `••••••••` disertai aksi cepat `Ubah` yang membuka modal Edit langsung pada kolom Password. Route penuh `/mpz/tambah` dan `/mpz/{id}` tetap tersedia untuk input legalitas, rekening, dan multi-PIC.

## 2026-12-22 — CRUD Data MPZ lengkap (soft delete aman) dan integrasi login Multi-PIC

- `app/Libraries/MpzPicAccessService.php`: service terpusat untuk pembuatan akun PIC langsung (validasi sandi minimal 10 karakter huruf besar/kecil/angka, generator username unik dengan cek `withDeleted()`), penerbitan tautan aktivasi 72 jam via `InvitationService`, penugasan akun terdaftar lintas unit MPZ, pencabutan akses/undangan terkunci khusus role `mpz` cakupan `UNIT`, serta pencabutan massal saat unit MPZ dihapus.
- `app/Config/Routes.php`, `app/Controllers/MpzUnitController.php`, dan `app/Controllers/MpzPicController.php`: tambah route & handler hapus aman `POST /mpz/{id}/hapus` (soft delete + tutup `region_memberships`/`mpz_group_members` aktif + cabut seluruh assignment & undangan `SENT` unit terkait + audit `MPZ_UNIT_DELETE`), integrasi pilihan akses login PIC (`none`/`direct`/`invite`) pada `MpzUnitController::store()` dengan proteksi `safeStoreOldInput()` agar sandi tidak pernah di-flash ke session, hitung status akun PIC/undangan per unit pada `index()` memakai `$db->prefixTable()`, dan manajemen Multi-PIC (`POST /mpz/{id}/pic`, cabut penugasan, cabut undangan) pada detail unit.
- `app/Controllers/DashboardController.php`, `app/Controllers/UserAccessController.php`, `app/Views/dashboard/index.php`, dan `app/Views/access/users.php`: beranda khusus **Beranda Mitra MPZ** untuk PIC bercakupan unit (menampilkan kartu unit miliknya, ringkasan rekening, tautan profil & rekening tanpa tautan 403/statistik global), guard izin `programs.read` pada tautan `Atur Periode`, serta tampilan `username` di halaman Pengguna dan Role.
- `app/Views/mpz/{form,show,index}.php`, `public/assets/js/app.js`, `public/assets/css/app.css`, dan versi aset (`app.css?v=6.8`, `app.js?v=6.2`) di kedua layout serta `error_403.php`: section **Akses login PIC** pada form Tambah MPZ (sinkron otomatis Nama & Email PIC), panel **Akun Login PIC** + dialog **Tambah PIC** (3 mode) + dialog **Hapus Unit MPZ** pada detail, indikator akun PIC + aksi Edit/Hapus dengan dialog pakai ulang (`hx-boost="false"`) pada daftar Data MPZ.
- `tests/feature/MpzCrudAndPicLoginTest.php`: 6 feature test baru mencakup tambah MPZ + PIC langsung/undangan → login PIC + isolasi cakupan unit + rekening, multi-PIC & penugasan lintas unit + pencabutan, validasi sandi tanpa ekspos flashdata, soft delete aman + pemutusan login PIC, serta guard least-privilege.

Verifikasi:
- `php -l` pada seluruh file PHP baru/diubah dan `node --check public/assets/js/app.js`: lulus.
- PHPUnit penuh (`php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result`): 32 tes dan 303 assertion lulus.
- Browser lokal (database SQLite sementara terisolasi di `127.0.0.1:8089`): tambah MPZ + PIC langsung, tambah PIC via tautan aktivasi, login sebagai PIC (`Beranda Mitra MPZ`, profil, tambah rekening), layout mobile 390 px tanpa overflow horizontal, hapus dari daftar maupun detail MPZ, serta verifikasi login PIC langsung ditolak setelah unit dihapus — lulus tanpa error konsol.

Catatan: tidak ada perubahan skema/migrasi database. Akun PIC yang mengelola lebih dari satu unit MPZ tetap dapat mengakses unit aktifnya yang lain ketika salah satu unit dihapus; akun PIC khusus unit yang dihapus otomatis terputus pada permintaan berikutnya.

## 2026-12-22 — Tabel dan dialog Data Wilayah sesuai acuan

- `app/Views/master/regions.php` dan `public/assets/css/app.css`: tabel desktop lima kolom, blok warna per wilayah, kepala tabel tetap saat digulir, dan filter di bawah tabel. Kartu ponsel dan pengaman aksi tetap berlaku.
- `app/Views/master/{region_dialog,region_unit_picker}.php`, `app/Controllers/RegionController.php`, dan `public/assets/js/app.js`: Tambah dan Edit memakai dropdown nama wilayah dan status, menampilkan kategori meski belum ada MPZ, dan menyimpan pengaturan wilayah di panel yang dapat dibuka. Versi aset diperbarui di kedua layout dan halaman 403.
- `tests/feature/CoreSystemTest.php`: periksa judul kolom, pengelompokan baris, dan kategori master saat belum ada unit.

Verifikasi:
- `php -l` pada controller dan view terkait serta `node --check public/assets/js/app.js`: lulus.
- PHPUnit `testRegion` di `CoreSystemTest.php` dan `testHtmx` di `HtmxUxTest.php`: 8 tes dan 60 assertion lulus.
- Browser dengan SQLite dan sesi terpisah: kepala tabel tetap, baris Cabang/Mitra tergabung, filter berfungsi, kategori kosong memberi petunjuk, Tambah/Edit menyimpan data, draf kembali saat gagal, peran baca tanpa aksi, serta tampilan desktop dan ponsel 390 px lulus.

Catatan: tidak ada impor data acuan atau perubahan skema. Entri `Wilayah Picker Uji` dari verifikasi terdahulu terkonfirmasi di database lokal karena konfigurasi saat itu tidak terisolasi. Entri tersebut tidak dihapus. Verifikasi akhir dipastikan menggunakan SQLite sementara.

## 2026-12-22 — Pemilih unit menurut kategori di Data Wilayah

- `app/Controllers/RegionController.php` dan `app/Views/master/{regions,region_unit_picker}.php`: dialog Tambah dan Edit memakai katalog unit Sistem MPZ, menampilkan wilayah asal sebelum perpindahan, dan memulihkan draf jika simpan gagal.
- `public/assets/js/app.js` dan `public/assets/css/app.css`: pilihan unit mengikuti kategori tanpa memuat ulang hasil filter; daftar bisa ditambah atau dikurangi sebelum simpan. Versi aset diperbarui di kedua layout dan halaman 403.
- `tests/feature/CoreSystemTest.php`: pastikan perpindahan unit mengakhiri keanggotaan lama dan menyisakan satu keanggotaan aktif di wilayah baru.

Verifikasi:
- `php -l` pada controller dan view terkait serta `node --check public/assets/js/app.js`: lulus.
- PHPUnit `--filter testRegion tests/feature/CoreSystemTest.php`: 3 tes dan 41 assertion lulus. `--filter testHtmx tests/feature/HtmxUxTest.php`: 4 tes dan 18 assertion lulus.
- Browser lokal dengan SQLite sementara: tambah, batal, pindah, lepas anggota terakhir, pemulihan draf Tambah/Edit, filter, akses hanya baca, serta keyboard dan label panjang pada lebar 390 px lulus.

Catatan: tidak ada perubahan skema, data operasional, atau data aplikasi acuan.

## 2026-12-22 — Perbaikan validasi form Data Wilayah

- `app/Controllers/RegionController.php`: tambah pesan validasi berbahasa Indonesia untuk `name` (wajib, minimal 2, maksimal 120), `foundation_name` (harus dari Master Yayasan), dan `relationship_type` (Cabang/Mitra) pada `store()` dan `update()`; update kini memakai `withInput()`.
- `app/Views/master/regions.php`: input nama wilayah memakai `minlength="2" maxlength="120"` di dialog Tambah dan Edit agar validasi klien sesuai aturan server.
- `public/assets/js/app.js`: input wajib dalam dialog kini menandai `aria-invalid` saat submit gagal, tidak hanya select MPZ, dan menghapus tanda error saat isian valid.
- `public/assets/css/app.css`: `scroll-margin-block` untuk field dialog agar pesan/field error tidak tertutup.
- `app/Views/layouts/{app,auth}.php`: naikkan versi JS `app.js?v=5.7`.
- `tests/feature/CoreSystemTest.php`: tambah `testRegionFormValidationMessagesAreIndonesian`.

Verifikasi:
- `php -l` pada RegionController/regions.php dan `node --check public/assets/js/app.js` — lulus.
- PHPUnit `--filter 'testRegion|HtmxUxTest'` — 11 tes lulus.
- Browser lokal: simpan wilayah valid berhasil; nama kosong/spasi/1 karakter ditolak dengan pesan berbahasa Indonesia; yayasan tak terdaftar ditolak.

Catatan: validasi klien (`required`/`minlength`) menghentikan submit sebelum request; pesan server tetap tersedia untuk kasus yang lolos dari klien.

## 2026-12-22 — Data Wilayah selaras acuan dan dukungan yayasan luar YPI

- `app/Controllers/RegionController.php`: yayasan pengelola memakai master `mpz_foundations` (validasi `is_not_unique`), kode wilayah dibuat otomatis (`WIL-0001` dst.), nama wilayah bisa dipilih dari daftar acuan atau diketik bebas, pencarian tetap mencakup yayasan/unit, ditambah aksi hapus aman (`delete`) yang menolak wilayah dengan riwayat `region_memberships`/unit.
- `app/Views/master/regions.php`: dropdown Yayasan pengelola (YPI Al Azhar dan yayasan luar YPI dari Master Yayasan), field kode wilayah dihapus, status Cabang/Mitra dengan Cabang default, dialog Tambah/Edit memakai checklist unit per kategori, tombol hapus hanya muncul untuk wilayah tanpa riwayat anggota.
- `app/Config/Routes.php`: tambah route `master/wilayah/{id}/hapus`.
- `app/Database/Migrations/2026-12-21-000007_CreateMpzFoundations.php`: backfill yayasan juga dari tabel `regions` + `YPI Al Azhar`.
- `app/Database/Migrations/2026-12-21-000008_SyncRegionFoundations.php`: migrasi baru — menyinkronkan yayasan wilayah ke master, menormalkan `Yayasan Pesantren Islam Al Azhar` menjadi `YPI Al Azhar` pada wilayah/unit, hapus duplikat yayasan lama bila tidak terpakai.
- `app/Database/Seeds/CoreSeeder.php`: seed wilayah YPI memakai `YPI Al Azhar`.
- `app/Views/layouts/app.php`: naikkan versi CSS `app.css?v=6.2`.
- `public/assets/css/app.css`: field dalam `.app-dialog` diberi tinggi minimum 3rem agar target sentuh ≥44px di ponsel.
- `tests/feature/CoreSystemTest.php`: tambah `testRegionSupportsYpiAndExternalFoundationsAndSafeDelete`; sesuaikan fixture `testRegionFoundationGroupedRowspanAndUnitMapping` (kode wilayah otomatis, yayasan luar YPI terdaftar di master).

Verifikasi:
- `php -l` pada seluruh file PHP terkait.
- PHPUnit `--filter 'testRegion|HtmxUxTest|testDatabaseMpzStoresAndFindsYpiAndExternalFoundations'` — 10 tes, 104 assertion lulus.
- Browser lokal (database SQLite terisolasi): tambah wilayah YPI Cabang `Jateng` dengan unit, tambah wilayah luar YPI Mitra `Jateng` dengan unit (baris terpisah), edit nama/lepas anggota, tambah wilayah tanpa yayasan, filter status Mitra, hapus wilayah kosong dengan konfirmasi, modal ponsel 390 px tanpa overflow, serta tampilan kartu mobile 390 px.

Catatan: yayasan luar YPI harus terdaftar dulu di **Master → Yayasan Pengelola** sebelum dipakai wilayah/unit. Pengelompokan baris memakai kunci yayasan+nama wilayah agar YPI dan yayasan lain tidak tercampur. Kolom kode wilayah tidak tampil di form tetapi tetap dibuat otomatis dan unik.

## 2026-12-22 — Sidebar ringkas dan edit/hapus master Kategori/Yayasan

- Menghapus kartu pengguna `Masuk Sebagai` dari sidebar (`app/Views/layouts/app.php`) beserta CSS `.sidebar-user-*` yang tidak terpakai (`public/assets/css/app.css`).
- `app/Controllers/MpzCategoryController.php`: tambah aksi hapus (`delete`), hitung jumlah unit (termasuk soft-deleted) dan pengajuan onboarding; hapus ditolak jika masih dipakai.
- `app/Controllers/MpzFoundationController.php`: tambah aksi ubah nama (`update`) yang ikut memperbarui `mpz_units.foundation_name` dan `regions.foundation_name` dalam transaksi, serta hapus (`delete`) yang ditolak jika masih dipakai unit MPZ atau wilayah.
- `app/Config/Routes.php`: tambah route `master/kategori/{id}/hapus`, `master/yayasan/{id}/update`, dan `master/yayasan/{id}/hapus` dengan filter `master.manage`.
- `app/Views/master/categories.php` dan `app/Views/master/foundations.php`: tabel master dengan jumlah pemakaian, dialog edit, dan tombol Hapus hanya untuk opsi yang tidak terpakai; kategori menampilkan field urutan tampil.
- `app/Views/layouts/app.php`: naikkan versi CSS `app.css?v=5.9`.
- `tests/feature/HtmxUxTest.php`: tes regresi edit/hapus aman untuk kategori dan yayasan.

Verifikasi:
- `php -l` pada seluruh file PHP yang berubah.
- PHPUnit `HtmxUxTest` terfilter (`testMasterCategoryAndFoundationEditDeleteSafety`, `testMastersCanBeAddedFromMpzDropdown`, `testDatabaseMpzStoresAndFindsYpiAndExternalFoundations`) — lulus setelah penyesuaian assertion.

Catatan: penghapusan memakai hard delete untuk master yang tidak direferensikan; opsi yang masih dipakai hanya dapat dinonaktifkan atau harus dilepas relasinya lebih dulu. Yayasan diubah dengan me-rename string referensi di unit/wilayah, belum memakai FK `foundation_id`.

## 2026-12-22 — Logo sidebar bulat dan dokumentasi pengembangan

- Mengganti logo sidebar dengan gambar yang diberikan pengguna, disimpan sebagai `public/assets/img/logo-mpz.png`, ditampilkan bulat 44×44 px di samping teks **Sistem Layanan Terpadu** (`app/Views/layouts/app.php`, `public/assets/css/app.css`).
- Menambahkan `AGENTS.md`, `CHANGELOG.md`, dan `docs/DEVELOPMENT_LOG.md` sebagai dokumentasi pengembangan dan aturan pencatatan perubahan.

Verifikasi:
- Cek sintaks PHP/JS dan PHPUnit terfilter (`testLoginAcceptsUsernameOrEmailWithoutFlashingPassword`, `HtmxUxTest`) — 7 tes lulus.
- Browser lokal: logo termuat, ukuran 44×44 px, radius 50%, teks tampil utuh di sidebar desktop dan drawer ponsel 390 px.

Catatan: logo topbar ponsel dan halaman login tetap memakai `logo-laz-alazhar.png`.

## 2026-12-22 — Dropdown Data MPZ dirapikan

- `app/Views/mpz/category_options.php`: opsi kategori dikelompokkan `<optgroup>` per `entity_group`, label `Nama · KODE`; dipakai form tambah/edit dan filter kategori.
- `app/Views/mpz/{form,index,show}.php`, `app/Views/master/category_add_dialog.php`: `<button><selectedcontent>` untuk customizable select; validasi kategori baru muncul setelah submit; pesan error inline.
- `app/Controllers/MpzCategoryController.php`: payload `HX-Trigger` menyertakan `groupLabel`; opsi baru masuk ke grup yang sesuai.
- `public/assets/js/app.js`: sinkronisasi `selectedcontent`, penanganan validasi MPZ, insert opsi ke `optgroup` yang ada atau grup baru.
- `public/assets/css/app.css`: styling picker kustom, elipsis label terpilih, mode `forced-colors` kembali ke picker native.
- `app/Views/layouts/app.php`: versi asset `app.css?v=5.8`, `app.js?v=5.6`.

Verifikasi:
- `php -l` pada view/controller terkait, `node --check public/assets/js/app.js`.
- PHPUnit filter `HtmxUxTest|testExtensibleCategoryYayasanGroupAndBankAccountSod|testRegionFoundationGroupedRowspanAndUnitMapping` — 9 tes lulus.
- Browser lokal (Chromium) lebar 320–1366 px: keyboard/Escape, pilih opsi panjang, tambah kategori ke kelompok baru, tambah yayasan, filter via dropdown tanpa reload, dialog keputusan rekening, mode kontras tinggi.

Catatan: tampilan kustom hanya aktif pada browser dengan `appearance: base-select`; browser lain memakai dropdown native.

## 2026-12-22 — UI Data MPZ dirapikan

- `app/Views/mpz/index.php`: pencarian + pilihan Nama MPZ selalu terlihat, filter lanjutan dalam `<details>`, ringkasan jumlah hasil, empty state dengan aksi reset, kolom kontak langsung di daftar, status KPW di kolom nama.
- `app/Views/mpz/form.php`: form dibagi bagian (identitas/wilayah, pimpinan & kontak, legalitas, catatan), breadcrumb, label wajib, hint kontekstual.
- `app/Views/mpz/show.php`: panel identitas, kontak (tautan `tel:`/`mailto:`), legalitas, grup/riwayat wilayah, rekening; breadcrumb dan label status.
- `public/assets/css/app.css`: styling `.mpz-*` (toolbar, tabel responsif, form, panel detail, tombol sticky desktop).
- `app/Views/layouts/app.php`: versi asset dinaikkan.

Verifikasi:
- Cek sintaks + PHPUnit filter terkait — lulus.
- Browser lokal 320–1366 px: pencarian, filter gabungan + paginasi, tambah/edit, validasi fokus, empty state, tautan kontak, mode loading/galat.

## 2026-12-22 — Master yayasan, kategori dari dropdown, kode unit otomatis

- Migrasi `2026-12-21-000006_AddFoundationToMpzUnits.php` (kolom `foundation_name`) dan `2026-12-21-000007_CreateMpzFoundations.php` (tabel `mpz_foundations`, backfill dari unit + `YPI Al Azhar`).
- `app/Controllers/MpzFoundationController.php`, `app/Models/MpzFoundationModel.php`, `app/Views/master/{foundations,foundation_add_dialog}.php`, route `/master/yayasan` dan item sidebar.
- `app/Controllers/MpzUnitController.php`: kode unit dibuat otomatis (`MPZ-<hex>`), kode tidak lagi diminta/ditampilkan; `foundation_name` wajib ada di master; filter `unit_id`; pencarian mencakup yayasan/telepon/email.
- `app/Controllers/MpzCategoryController.php` + `app/Views/master/category_add_dialog.php`: tambah kategori inline via HTMX (`204` + `HX-Trigger`), validasi duplikat case-insensitive.
- `app/Views/mpz/form.php`: dropdown kategori & yayasan dengan opsi `+ Tambah`, dialog inline, sinkronisasi sebutan pimpinan dari kategori.
- `public/assets/js/app.js`: event `mpz-option-created`, pencegahan tutup dialog inline, tombol `/` pencarian, pengumuman hasil filter.

Verifikasi:
- Migrasi lokal diterapkan; tes fitur MPZ/dropdown lulus; browser lokal menguji tambah/edit unit yayasan YPI dan luar YPI, batal dialog mempertahankan pilihan, filter nama + status.

## 2026-12-22 — Login username atau email

- Migrasi `2026-12-21-000005_AddUsernameToUsers.php`: kolom unik `username`, backfill akun bootstrap dan `user-{id}`.
- `app/Libraries/AuthService.php`: `attemptLogin()` memilih kolom berdasarkan ada/tidaknya `@`; pesan error netral; identitas pengguna memuat `username`.
- `app/Controllers/AuthController.php`, `app/Views/auth/login.php`, `app/Views/layouts/app.php`, `public/assets/js/app.js`: field `identifier` (username/email), ingat pengenal, username tampil di sidebar.
- `app/Controllers/InvitationController.php`, `app/Libraries/InvitationService.php`: aktivasi membuat username `user-{id}` dan mengarahkan kembali ke login dengan username terisi.
- `app/Database/Seeds/CoreSeeder.php`: akun bootstrap diberi username (`admin.laz`, `superadmin`, `keuangan`), akun `admin.laz` memakai kata sandi `Password`; seeder hanya membuat akun contoh di development/testing.
- `tests/feature/CoreSystemTest.php`: tes login kedua pengenal, lockout, aktivasi undangan.

Verifikasi:
- PHPUnit terfilter lulus; browser lokal login `admin.laz`/`Password`, logout, ingat saya.
- Database lokal sebelumnya kosong: `php spark db:seed CoreSeeder` dijalankan agar akun bootstrap tersedia.

## 2026-12-21 — Fondasi aplikasi (dari inspeksi source)

- Skema awal (7 migrasi): `roles`, `users`, `audit_events`, `mpz_categories`, `regions`, `mpz_units`, `region_memberships`, `mpz_bank_accounts`, `mpz_groups`, `mpz_group_members`, `user_role_assignments`, `invitations`, `onboarding_requests`, `services`, `periods`, `akad_rules`.
- Modul: autentikasi + RBAC scope GLOBAL/REGION/UNIT, onboarding publik dan antrean review, undangan single-use, master wilayah/kategori/grup/layanan/periode/akad, profil unit MPZ, rekening terenkripsi + SoD, audit, dashboard.
- Dukungan HTMX (`hx-boost`, fragmen filter, rotasi CSRF), desain login dan token visual (`DESIGN.md`), modul wilayah berbasis yayasan (`2026-12-21-000004_AddFoundationToRegions.php`).

Verifikasi: `tests/feature/CoreSystemTest.php`, `tests/feature/HtmxUxTest.php`, `tests/unit/HealthTest.php`; tidak ada E2E browser di repo.
