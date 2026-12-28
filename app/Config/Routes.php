<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'Home::index');

$routes->get('login', 'AuthController::loginForm', ['filter' => 'guest']);
$routes->post('login', 'AuthController::login', ['filter' => 'guest']);
$routes->post('logout', 'AuthController::logout', ['filter' => 'auth']);

$routes->get('ajukan-akses', 'OnboardingController::publicForm');
$routes->post('ajukan-akses', 'OnboardingController::submitPublic');
$routes->get('ajukan-akses/wilayah/kota', 'IndonesiaRegionController::regencies');
$routes->get('ajukan-akses/wilayah/kecamatan', 'IndonesiaRegionController::districts');
$routes->get('ajukan-akses/wilayah/kelurahan', 'IndonesiaRegionController::villages');

$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes) {
    $routes->get('ganti-password', 'AuthController::changePasswordForm');
    $routes->post('ganti-password', 'AuthController::changePassword');
    $routes->get('beranda', 'DashboardController::index');

    $routes->get('referensi/wilayah/kota', 'IndonesiaRegionController::regencies');
    $routes->get('referensi/wilayah/kecamatan', 'IndonesiaRegionController::districts');
    $routes->get('referensi/wilayah/kelurahan', 'IndonesiaRegionController::villages');

    $routes->get('mpz', 'MpzUnitController::index', ['filter' => 'permission:mpz.read']);
    $routes->get('mpz/ekspor', 'MpzUnitController::exportCsv', ['filter' => 'permission:mpz.read']);
    $routes->get('mpz/tambah', 'MpzUnitController::create', ['filter' => 'permission:mpz.manage']);
    $routes->post('mpz', 'MpzUnitController::store', ['filter' => 'permission:mpz.manage']);
    $routes->get('mpz/(:num)', 'MpzUnitController::show/$1', ['filter' => 'permission:mpz.read']);
    $routes->get('mpz/(:num)/edit', 'MpzUnitController::edit/$1', ['filter' => 'permission:mpz.manage']);
    $routes->post('mpz/(:num)/update', 'MpzUnitController::update/$1', ['filter' => 'permission:mpz.manage']);
    $routes->post('mpz/(:num)/status', 'MpzUnitController::updateStatus/$1', ['filter' => 'permission:mpz.manage']);
    $routes->post('mpz/(:num)/hapus', 'MpzUnitController::delete/$1', ['filter' => 'permission:mpz.manage']);
    $routes->post('mpz/(:num)/pic/(:num)/cabut', 'MpzPicController::revokeAssignment/$1/$2', ['filter' => 'permission:mpz.manage,users.manage,mpz_users.manage']);
    $routes->post('mpz/(:num)/rekening', 'MpzBankAccountController::store/$1', ['filter' => 'permission:bank_accounts.manage']);
    $routes->post('mpz/(:num)/rekening/(:num)/verifikasi', 'MpzBankAccountController::verify/$1/$2', ['filter' => 'permission:bank_accounts.verify']);

    $routes->get('maps', 'MapsController::index', ['filter' => 'permission:maps.read']);

    $routes->get('sekolah-al-azhar', 'InternalSchoolController::index', ['filter' => 'permission:schools.read']);
    $routes->post('sekolah-al-azhar/jadikan-mitra-massal', 'InternalSchoolController::partnerBulk', ['filter' => 'permission:schools.manage']);
    $routes->post('sekolah-al-azhar/(:num)/jadikan-mitra', 'InternalSchoolController::partner/$1', ['filter' => 'permission:schools.manage']);
    $routes->post('sekolah-al-azhar/(:num)/lepas-tautan', 'InternalSchoolController::unlink/$1', ['filter' => 'permission:schools.manage']);

    $routes->get('penghimpunan/input', 'DepositController::form', ['filter' => 'permission:collections.submit']);
    $routes->get('penghimpunan/ketentuan', 'DepositController::terms', ['filter' => 'permission:collections.submit']);
    $routes->post('penghimpunan/input', 'DepositController::save', ['filter' => 'permission:collections.submit']);
    $routes->get('penghimpunan/riwayat', 'DepositController::history', ['filter' => 'permission:collections.read,collections.submit']);
    $routes->get('penghimpunan/verifikasi', 'DepositController::queue', ['filter' => 'permission:collections.verify']);
    $routes->post('penghimpunan/verifikasi/massal', 'DepositController::verifyBulk', ['filter' => 'permission:collections.verify']);
    $routes->get('penghimpunan/(:num)', 'DepositController::detail/$1', ['filter' => 'permission:collections.read']);
    $routes->get('penghimpunan/(:num)/bukti', 'DepositController::proof/$1', ['filter' => 'permission:collections.read']);
    $routes->get('penghimpunan/(:num)/edit', 'DepositController::form/$1', ['filter' => 'permission:collections.submit']);
    $routes->post('penghimpunan/(:num)/edit', 'DepositController::save/$1', ['filter' => 'permission:collections.submit']);
    $routes->post('penghimpunan/(:num)/batal', 'DepositController::cancel/$1', ['filter' => 'permission:collections.submit']);
    $routes->post('penghimpunan/(:num)/verifikasi', 'DepositController::verify/$1', ['filter' => 'permission:collections.verify']);

    $routes->get('pengembalian-dana', 'RefundController::index', ['filter' => 'permission:refunds.read']);
    $routes->get('pengembalian-dana/mpz/(:num)', 'RefundController::unit/$1', ['filter' => 'permission:refunds.read']);
    $routes->post('pengembalian-dana/mpz/(:num)/proses', 'RefundController::process/$1', ['filter' => 'permission:refunds.manage']);
    $routes->get('pengembalian-dana/batch/(:num)', 'RefundController::batchDetail/$1', ['filter' => 'permission:refunds.read,collections.read']);
    $routes->get('pengembalian-dana/batch/(:num)/bukti', 'RefundController::proof/$1', ['filter' => 'permission:refunds.read,collections.read']);

    $routes->get('program', 'ProgramController::index', ['filter' => 'permission:programs.read']);
    $routes->get('program/layanan', 'ProgramController::showProgram/ziswaf', ['filter' => 'permission:programs.read']);
    $routes->get('program/perjanjian', 'ProgramSettingsController::agreements', ['filter' => 'permission:programs.read']);
    $routes->post('program/perjanjian', 'ProgramSettingsController::saveAgreement', ['filter' => 'permission:programs.manage']);
    $routes->get('program/katalog-qurban', 'ProgramSettingsController::catalog', ['filter' => 'permission:programs.read']);
    $routes->post('program/katalog-qurban', 'ProgramSettingsController::saveItem', ['filter' => 'permission:programs.manage']);
    $routes->post('program/katalog-qurban/(:num)', 'ProgramSettingsController::saveItem/$1', ['filter' => 'permission:programs.manage']);
    $routes->get('program/(:segment)', 'ProgramController::showProgram/$1', ['filter' => 'permission:programs.read']);

    $routes->get('master/layanan', 'ProgramController::services', ['filter' => 'permission:programs.read']);
    $routes->post('master/layanan', 'ProgramController::storeService', ['filter' => 'permission:programs.manage']);
    $routes->post('master/layanan/(:num)/update', 'ProgramController::updateService/$1', ['filter' => 'permission:programs.manage']);
    $routes->post('master/layanan/(:num)/toggle', 'ProgramController::toggleService/$1', ['filter' => 'permission:programs.manage']);

    $routes->get('master/periode', 'ProgramController::periods', ['filter' => 'permission:programs.read']);
    $routes->post('master/periode', 'ProgramController::storePeriod', ['filter' => 'permission:programs.manage']);
    $routes->post('master/periode/(:num)/update', 'ProgramController::updatePeriod/$1', ['filter' => 'permission:programs.manage']);
    $routes->post('master/periode/(:num)/status', 'ProgramController::updatePeriodStatus/$1', ['filter' => 'permission:programs.manage,programs.approve']);

    $routes->get('master/periode/(:num)/akad', 'ProgramController::akads/$1', ['filter' => 'permission:programs.read']);
    $routes->post('master/periode/(:num)/akad', 'ProgramController::storeAkad/$1', ['filter' => 'permission:programs.manage']);
    $routes->post('master/akad/(:num)/update', 'ProgramController::updateAkad/$1', ['filter' => 'permission:programs.manage']);
    $routes->post('master/akad/(:num)/status', 'ProgramController::updateAkadStatus/$1', ['filter' => 'permission:programs.approve,programs.manage']);

    $routes->get('akses/onboarding', 'OnboardingController::index', ['filter' => 'permission:onboarding.review']);
    $routes->post('akses/onboarding/pengaturan', 'OnboardingController::togglePublicForm', ['filter' => 'permission:onboarding.review']);
    $routes->post('akses/onboarding/(:num)/putusan', 'OnboardingController::decide/$1', ['filter' => 'permission:onboarding.review']);

    $routes->get('akses/pengguna', 'UserAccessController::users', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna', 'UserAccessController::storeUser', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/update', 'UserAccessController::updateUser/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/kirim-ulang', 'UserAccessController::resetAndResendEmail/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/status', 'UserAccessController::updateUserStatus/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/unlock', 'UserAccessController::unlockUser/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);

    $routes->get('audit', 'AuditController::index', ['filter' => 'permission:audit.read']);
});
