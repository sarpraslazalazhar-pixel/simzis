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
    $routes->post('sekolah-al-azhar', 'InternalSchoolController::store', ['filter' => 'permission:schools.manage']);
    $routes->post('sekolah-al-azhar/jadikan-mitra-massal', 'InternalSchoolController::partnerBulk', ['filter' => 'permission:schools.manage']);
    $routes->post('sekolah-al-azhar/(:num)/update', 'InternalSchoolController::update/$1', ['filter' => 'permission:schools.manage']);
    $routes->post('sekolah-al-azhar/(:num)/hapus', 'InternalSchoolController::delete/$1', ['filter' => 'permission:schools.manage']);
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

    $routes->get('program/katalog-qurban', 'AkadController::catalogRedirect', ['filter' => 'permission:akad.read']);

    $routes->get('master/regional', 'RegionController::index', ['filter' => 'permission:regions.read']);
    $routes->post('master/regional', 'RegionController::store', ['filter' => 'permission:regions.manage']);
    $routes->post('master/regional/(:num)/update', 'RegionController::update/$1', ['filter' => 'permission:regions.manage']);
    $routes->post('master/regional/(:num)/mpz', 'RegionController::syncUnits/$1', ['filter' => 'permission:regions.manage']);
    $routes->post('master/regional/(:num)/toggle', 'RegionController::toggle/$1', ['filter' => 'permission:regions.manage']);
    $routes->post('master/regional/(:num)/hapus', 'RegionController::delete/$1', ['filter' => 'permission:regions.manage']);

    $routes->get('master/kanal', 'ChannelController::index', ['filter' => 'permission:channels.read']);
    $routes->post('master/kanal', 'ChannelController::store', ['filter' => 'permission:channels.manage']);
    $routes->post('master/kanal/(:num)/update', 'ChannelController::update/$1', ['filter' => 'permission:channels.manage']);
    $routes->post('master/kanal/(:num)/toggle', 'ChannelController::toggle/$1', ['filter' => 'permission:channels.manage']);
    $routes->post('master/kanal/(:num)/hapus', 'ChannelController::delete/$1', ['filter' => 'permission:channels.manage']);

    $routes->get('master/kategori', 'MpzCategoryController::index', ['filter' => 'permission:categories.read']);
    $routes->post('master/kategori', 'MpzCategoryController::store', ['filter' => 'permission:categories.manage']);
    $routes->post('master/kategori/(:num)/update', 'MpzCategoryController::update/$1', ['filter' => 'permission:categories.manage']);
    $routes->post('master/kategori/(:num)/toggle', 'MpzCategoryController::toggle/$1', ['filter' => 'permission:categories.manage']);
    $routes->post('master/kategori/(:num)/hapus', 'MpzCategoryController::delete/$1', ['filter' => 'permission:categories.manage']);

    $routes->get('master/layanan', 'ServiceController::index', ['filter' => 'permission:services.read']);
    $routes->post('master/layanan', 'ServiceController::store', ['filter' => 'permission:services.manage']);
    $routes->post('master/layanan/(:num)/update', 'ServiceController::update/$1', ['filter' => 'permission:services.manage']);
    $routes->post('master/layanan/(:num)/akad', 'ServiceController::syncAkads/$1', ['filter' => 'permission:services.manage']);
    $routes->post('master/layanan/(:num)/toggle', 'ServiceController::toggle/$1', ['filter' => 'permission:services.manage']);
    $routes->post('master/layanan/(:num)/hapus', 'ServiceController::delete/$1', ['filter' => 'permission:services.manage']);

    $routes->get('master/akad', 'AkadController::index', ['filter' => 'permission:akad.read']);
    $routes->post('master/akad', 'AkadController::store', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/layanan/(:num)/toggle', 'AkadController::toggleService/$1', ['filter' => 'permission:services.manage,akad.manage']);
    $routes->post('master/akad/katalog-qurban', 'AkadController::saveCatalogItem', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/katalog-qurban/(:num)', 'AkadController::saveCatalogItem/$1', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/hijri', 'AkadController::saveHijriOverride', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/hijri/(:num)/hapus', 'AkadController::deleteHijriOverride/$1', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/(:num)/update', 'AkadController::update/$1', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/(:num)/toggle', 'AkadController::toggle/$1', ['filter' => 'permission:akad.manage']);
    $routes->post('master/akad/(:num)/hapus', 'AkadController::delete/$1', ['filter' => 'permission:akad.manage']);

    $routes->get('master/campaign', 'CampaignController::index', ['filter' => 'permission:campaigns.read']);
    $routes->post('master/campaign', 'CampaignController::store', ['filter' => 'permission:campaigns.manage']);
    $routes->post('master/campaign/sinkronkan', 'CampaignController::syncPortal', ['filter' => 'permission:campaigns.manage']);
    $routes->post('master/campaign/(:num)/update', 'CampaignController::update/$1', ['filter' => 'permission:campaigns.manage']);
    $routes->post('master/campaign/(:num)/status', 'CampaignController::updateStatus/$1', ['filter' => 'permission:campaigns.manage']);
    $routes->post('master/campaign/(:num)/hapus', 'CampaignController::delete/$1', ['filter' => 'permission:campaigns.manage']);

    $routes->get('akses/onboarding', 'OnboardingController::index', ['filter' => 'permission:onboarding.review']);
    $routes->post('akses/onboarding/pengaturan', 'OnboardingController::togglePublicForm', ['filter' => 'permission:onboarding.review']);
    $routes->post('akses/onboarding/(:num)/putusan', 'OnboardingController::decide/$1', ['filter' => 'permission:onboarding.review']);

    $routes->get('akses/rules', 'RoleRulesController::index', ['filter' => 'permission:rules.manage']);
    $routes->post('akses/rules', 'RoleRulesController::store', ['filter' => 'permission:rules.manage']);
    $routes->post('akses/rules/(:num)/update', 'RoleRulesController::update/$1', ['filter' => 'permission:rules.manage']);
    $routes->post('akses/rules/(:num)/toggle', 'RoleRulesController::toggle/$1', ['filter' => 'permission:rules.manage']);
    $routes->post('akses/rules/(:num)/hapus', 'RoleRulesController::delete/$1', ['filter' => 'permission:rules.manage']);

    $routes->get('akses/pengguna', 'UserAccessController::users', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna', 'UserAccessController::storeUser', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/update', 'UserAccessController::updateUser/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/kirim-ulang', 'UserAccessController::resetAndResendEmail/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/status', 'UserAccessController::updateUserStatus/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);
    $routes->post('akses/pengguna/(:num)/unlock', 'UserAccessController::unlockUser/$1', ['filter' => 'permission:users.manage,mpz_users.manage']);

    $routes->get('audit', 'AuditController::index', ['filter' => 'permission:audit.read']);
});
