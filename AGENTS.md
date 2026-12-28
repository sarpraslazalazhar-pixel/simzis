# Repository Guidelines

Dokumen ini panduan kerja untuk kontributor dan AI assistant di **Sistem Layanan MPZ** (Portal Kemitraan MPZ LAZWAF Al Azhar). Fokus: struktur nyata, konvensi kode, perintah, dan aturan pencatatan perubahan.

## Project Overview

Aplikasi web CodeIgniter 4 untuk operasional kemitraan MPZ LAZWAF Al Azhar: autentikasi dan RBAC, onboarding mitra, undangan akun, master data MPZ (kategori, yayasan, wilayah, grup/kampus, layanan, periode, akad), profil unit MPZ, rekening terenkripsi, audit, dan dashboard. UI berbahasa Indonesia; kode dan nama teknis berbahasa Inggris. Belum ada modul transaksi penghimpunan/ledger keuangan; yang ada baru aturan akad dan `FinancialCalculator`.

## Architecture & Data Flow

- **Request flow:** `public/index.php` → `app/Config/Routes.php` → global filters (`csrf` sebelum; `secureheaders`, `htmxcsrf` sesudah) → route filters (`auth`, `guest`, `permission:<perm>` OR semantics) → controller → model/query builder atau library → view.
- **Controller:** turunkan dari `app/Controllers/BaseController.php`. Controller memakai `renderView()` yang menyuntikkan `currentUser`, `navGroups` sesuai permission, dan `activeMenu`. Untuk unit-scoped, panggil `canAccessUnit()`; gagal → `forbiddenResponse()` (audit `ACCESS_DENIED` + 403).
- **Service libraries:** `app/Libraries/AuthService.php` (login username/email, lockout, idle, RBAC, scope), `InvitationService.php` (token undangan single-use, hash SHA-256, aktivasi), `AuditService.php` (audit append-only, redaksi key sensitif), `BankAccountCrypto.php` (AES via `Services::encrypter()`), `FinancialCalculator.php` (basis poin integer, half-up).
- **Data:** model CI4 (`returnType = 'array'`, `allowedFields` eksplisit) untuk CRUD sederhana; query builder untuk laporan/join. Operasi multi-tulis memakai `transBegin/Commit/Rollback`. Soft delete hanya di `UserModel` dan `MpzUnitModel`; query builder wajib menambahkan `deleted_at IS NULL` manual.
- **HTMX:** layout memakai `hx-boost` ke `#app-main`; filter memakai `hx-get` + `hx-select` fragmen (mis. `#mpz-results`, `#regions-results`). Handler server membaca `HX-Target` untuk membedakan fragmen. POST HTMX memakai `csrf_field()`/meta token; `HtmxCsrfFilter` mengirim `X-CSRF-TOKEN` hasil rotasi dan `app.js` menyinkronkannya. Untuk sesi habis pada HTMX, `AuthFilter`/`GuestFilter` mengembalikan 200 + `HX-Redirect`, bukan 302.
- **Dropdown master inline:** `MpzCategoryController::store` / `MpzFoundationController::store` menerima request `HX-Target` `category-add-feedback` / `foundation-add-feedback`, balas teks error atau `204` + header `HX-Trigger: mpz-option-created`; `app.js` menambah `<option>` ke select yang tepat lalu memilihnya.

## Key Directories

| Path | Isi |
| --- | --- |
| `app/Config/` | `Routes.php`, `Filters.php`, `Security.php`, `Database.php`, `Encryption.php`, `App.php`, `Routing.php` |
| `app/Controllers/` | `AuthController`, `DashboardController`, `MpzUnitController`, `MpzBankAccountController`, `MpzCategoryController`, `MpzFoundationController`, `RegionController`, `MpzGroupController`, `ProgramController`, `OnboardingController`, `InvitationController`, `UserAccessController`, `AuditController`, `BaseController`, `Home` |
| `app/Libraries/` | `AuthService`, `InvitationService`, `AuditService`, `BankAccountCrypto`, `FinancialCalculator` |
| `app/Filters/` | `AuthFilter`, `GuestFilter`, `PermissionFilter`, `HtmxCsrfFilter` |
| `app/Models/` | 17 model domain (user/role, MPZ, wilayah, grup, rekening, periode/akad, onboarding, invitation, audit) |
| `app/Helpers/mpz_helper.php` | Label status/kelompok/region, badge HTML, format tanggal, ikon |
| `app/Views/` | `layouts/{app,auth}`, `partials/{flash,pagination,seg_tabs}`, `mpz/{index,form,show,category_options}`, `master/*`, `auth/*`, `access/*`, `onboarding/*`, `dashboard/*`, `audit/*`, `errors/html/error_403` |
| `app/Database/Migrations/` | 7 migrasi skema (identity/RBAC, master MPZ, assignment/onboarding/program, foundation regions, username, foundation units, master yayasan) |
| `app/Database/Seeds/CoreSeeder.php` | Seed idempoten role, kategori, wilayah, layanan, periode/akad, dan akun bootstrap khusus `development`/`testing` |
| `public/assets/{css,js,img}/` | `app.css` (mengimpor `tokens.css` + `base.css`), `app.js`, `htmx.min.js`, logo/ilustrasi |
| `tests/feature/` | `CoreSystemTest.php`, `HtmxUxTest.php` |
| `docs/` | `DEVELOPMENT_LOG.md` (catatan pengembangan) dan `CHANGELOG.md` (ringkasan perubahan terlihat pengguna) |
| `writable/` | Cache, log, session, upload; harus dapat ditulis runtime |

## Development Commands

Jalankan dari root `Sistem-layanan-MPZ` (PHP CLI ≥ 8.2, Composer):

```bash
composer install
php spark serve                # default baseURL http://localhost:8080/
php spark migrate
php spark db:seed CoreSeeder   # akun bootstrap hanya dibuat di development/testing
php spark migrate:status
```

- Web root harus `public/`; jangan arahkan server ke root proyek.
- Database lokal default MySQLi (`sistem_mpz`); kredensial dan `encryption.key` ada di `.env` (gitignored) — jangan pernah mencetak, menyalin, atau meng-commit nilainya.
- `app/Config/Encryption.php` memiliki key kosong; produksi wajib mengisi `encryption.key` di `.env`, jika tidak fitur rekening terenkripsi gagal.
- Tidak ada build pipeline asset. Edit langsung CSS/JS di `public/assets/` dan naikkan query cache-bust (`?v=`) pada view layout/error yang memuatnya.
- `php builds [release|development|next]` adalah skrip CLI CI4 yang mengubah `composer.json`/config/phpunit; jangan dijalankan kecuali sengaja mengganti stabilitas framework.

## Code Conventions & Common Patterns

- **Bahasa & penamaan:** route slug Indonesia (`beranda`, `master/kategori`, `master/yayasan`, `akses/pengguna`, `aktivasi/{token}`); nama class/method/field Inggris; enum DB UPPERCASE (`ACTIVE`, `SUBMITTED`, `VERIFIED`, `DRAFT`, `OPEN`, `CABANG`). Kode unik di-uppercase + `alpha_dash`.
- **Validasi:** rule CI4 (`required`, `permit_empty`, `max_length`, `is_unique`, `is_not_unique`, `in_list`, `valid_email`). Kumpulkan error dengan `implode(' ', $this->validator->getErrors())`, flash `error` + `redirect()->back()->withInput()`. Sukses → flash `success`.
- **Keamanan:** setiap form POST wajib `csrf_field()`; route terproteksi wajib `auth` dan `permission:<perm>` (argumen dipisah koma = OR via `hasAnyPermission`). Jangan bypass filter. Jangan kembalikan `password_hash`/sandi ke view. Data sensitif hanya lewat `AuditService` yang meredaksi key yang namanya cocok pola sensitif.
- **Scope & otorisasi:** `AuthService::accessibleUnitIds()` mengembalikan `null` untuk scope GLOBAL, atau daftar ID unit (termasuk unit di region yang diizinkan). Terapkan `whereIn('mpz_units.id', $allowed ?: [0])` atau `canAccessUnit()`. Jangan cache permission lintas request; assignment dibaca ulang tiap request agar pencabutan langsung berlaku.
- **SoD rekening:** pencatat rekening tidak boleh memverifikasi rekening sendiri (`MpzBankAccountController::verify`).
- **Tanggal/waktu:** `gmdate('Y-m-d H:i:s')` untuk audit/login/lock/invitation (UTC); `date('Y-m-d')` untuk `valid_from`/`active_from`; zona aplikasi `Asia/Jakarta`; format tampilan lewat `mpz_format_date()`.
- **Angka/finansial:** basis poin integer (`10000 bps = 100%`), pembulatan half-up `FinancialCalculator::roundHalfUp()`, tampilan `mpz_bps_label()` dengan koma desimal Indonesia.
- **Views:** `extend('layouts/app')` / `layouts/auth`; `section('content')`; escape `esc()` (kecuali `mpz_badge_html()` yang escape sendiri); gunakan partial `partials/flash`, `partials/pagination`, `partials/seg_tabs`; dialog `<dialog>` dengan `data-dialog-open` dan fokus/escape dikelola `app.js`; dropdown kustom hanya di `@supports (appearance: base-select)` dengan fallback native.
- **HTMX & form:** target ID stabil; partial harus menyertakan elemen target. Form login/aktivasi/logout memakai `hx-boost="false"`. Gunakan `data-inline-option` untuk dialog tambah opsi yang POST via HTMX (jangan ditutup otomatis oleh `htmx:beforeRequest`).
- **Error:** library melempar `RuntimeException`/`InvalidArgumentException`; controller menangkap dan flash pesan. Pesan UI bahasa Indonesia, kalimat langsung, tanpa ekspos detail internal.
- **Migrasi & seed:** file migrasi bernama `Y-m-d-His_<PascalCase>.php`, `up()`/`down()` reversible, `createTable(..., true)`; seeder idempoten (lookup dulu, insert jika belum ada) dan hanya buat akun contoh di `development`/`testing`.

## Important Files

- `app/Config/Routes.php` — seluruh route eksplisit + permission.
- `app/Config/Filters.php`, `Security.php`, `Encryption.php`, `Database.php`, `Routing.php`.
- `app/Controllers/BaseController.php` — nav permission-filtered, `renderView()`, `forbiddenResponse()`.
- `app/Libraries/AuthService.php` — login username/email, lockout, idle, RBAC/scope.
- `app/Views/layouts/app.php` — shell sidebar/HTMX/logo; `layouts/auth.php` — shell login.
- `app/Views/mpz/{index,form,show}.php` + `app/Controllers/MpzUnitController.php` — modul Data MPZ.
- `app/Database/Migrations/*` dan `app/Database/Seeds/CoreSeeder.php`.
- `public/assets/js/app.js`, `public/assets/css/{tokens,base,app}.css`.
- `DESIGN.md` — arah visual/palet/komponen.
- `docs/DEVELOPMENT_LOG.md` — log pekerjaan; `CHANGELOG.md` — ringkasan perubahan.

## Runtime/Tooling Preferences

- **Wajib:** PHP 8.2+ (lokal 8.3), ekstensi `intl`, `mbstring`, `mysqli`/`mysqlnd` (DB), `sqlite3` (test), `openssl`; Composer. Node hanya opsional untuk `node --check public/assets/js/app.js`; tidak ada dependency npm.
- **Framework:** CodeIgniter 4.7, PHPUnit 10.5. Dev-only: Faker, vfsStream.
- **Lingkungan:** `.env` lokal `development`; `phpunit.dist.xml` memaksa test DB SQLite `:memory:` prefix `db_`, `app.baseURL=http://example.com/`, dan key enkripsi test. Jangan pakai database produksi untuk test.
- **UI:** Plus Jakarta Sans + Material Symbols Rounded + JetBrains Mono via Google Fonts; palet mengikuti `DESIGN.md`/`tokens.css`; aksesibilitas WCAG AA, target sentuh ≥44px, dukung `prefers-reduced-motion` dan `forced-colors`.

## Testing & QA

- Framework: PHPUnit 10.5 (`phpunit.dist.xml`, suite `App` memindai `./tests`). `failOnRisky`/`failOnWarning` aktif — test tidak boleh mencetak output.
- Feature test memakai `DatabaseTestTrait` + `FeatureTestTrait`, `$migrate=true`, `$refresh=true`, `$seed=CoreSeeder::class`, `$namespace='App'`; DB SQLite in-memory.
- Autentikasi feature test: `withSession(['user_id' => $id, 'last_activity_ts' => time()])`; POST menyertakan `csrf_token() => csrf_hash()`; request HTMX memakai header `HX-Request: true` dan `HX-Target`.
- Perintah:

```bash
composer test
vendor\bin\phpunit                                     # Windows cmd/PowerShell, seluruh suite
php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml  # jika shell tidak bisa menjalankan launcher vendor/bin
php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml tests/feature/CoreSystemTest.php
php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --filter testLoginAcceptsUsernameOrEmail
php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml tests/unit/HealthTest.php
php vendor/phpunit/phpunit/phpunit -c phpunit.dist.xml --no-coverage --no-logging --do-not-cache-result
```

- Cakupan saat ini: kalkulator finansial, enkripsi/rekening + SoD, redaksi audit, login username/email + lockout + pencabutan akses, undangan single-use, onboarding, tidak ada ekspos sandi, wilayah/grup, filter & CRUD MPZ, fondasi/yayasan, dropdown kategori inline, HTMX CSRF rotation, scope unit.
- Belum ada E2E browser di repo. Verifikasi UI manual/otomatis memakai browser terhadap server lokal; jangan mengubah data produksi. Tidak ada ambang coverage wajib; laporan coverage ke `build/logs/` (butuh Xdebug/pcov).

## Development Documentation Rule

Setiap perubahan pekerjaan wajib dicatat:

1. **`docs/DEVELOPMENT_LOG.md`** — append-only, entri terbaru di atas dengan format `## YYYY-MM-DD — <ringkasan>`, bullet perubahan + path file, baris `Verifikasi:` (perintah/tes yang dijalankan dan hasilnya), dan `Catatan:` untuk batas/risiko yang diketahui.
2. **`CHANGELOG.md`** — format Keep a Changelog, bagian `[Unreleased]` dengan kategori `Added`/`Changed`/`Fixed`/`Removed`; tulis dampak yang terlihat pengguna, bukan detail implementasi.
3. Jangan mencatat rahasia, kredensial, isi `.env`, atau data pribadi nyata di dokumen/log.

## Known Caveats

- Repo ini tidak memiliki metadata `.git`; riwayat perubahan harus dirawat lewat dokumen di atas.
- CSP dinonaktifkan di `Config\App`; keamanan produksi bergantung pada `SecureHeaders`, HTTPS, filter permission per route, dan validasi server.
- `AuditService` meredaksi berdasarkan nama key; jangan menaruh rahasia di `reason` atau key yang tidak dikenali pola redaksi.
- File `app/Database/Seeds/CoreSeeder.php.php` adalah sisa file rusak dan bukan bagian aplikasi; jangan dipakai.
