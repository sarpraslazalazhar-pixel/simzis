<?php
$isEdit      = ! empty($isEdit);
$bankNameVal = (string) ($bankNameVal ?? '');
$holderVal   = (string) ($holderVal ?? '');
$primaryBank = is_array($primaryBank ?? null) ? $primaryBank : null;
$compact     = ! empty($compact);
$inputTw     = (string) ($inputTw ?? 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors');
$boxTw       = $compact
    ? 'rounded-2xl border border-cool-gray bg-white p-4 sm:p-5 shadow-card'
    : 'rounded-2xl border border-cool-gray bg-white p-5 sm:p-6 shadow-card';
$hasSavedBank = $isEdit && $primaryBank !== null && ! empty($primaryBank['account_number_last4']);
$savedLabel   = $hasSavedBank
    ? trim((string) ($primaryBank['bank_name'] ?? '')) . ' · ****' . (string) ($primaryBank['account_number_last4'] ?? '')
    : '';
?>
<section class="<?= $boxTw ?>" aria-labelledby="<?= esc($prefix) ?>_sec_bank">
    <header class="mb-3.5 flex items-center gap-2 border-b border-cool-gray/80 pb-2.5 text-royal-blue">
        <span class="ms-icon ms-icon-sm" aria-hidden="true">account_balance_wallet</span>
        <h3 id="<?= esc($prefix) ?>_sec_bank" class="text-sm font-bold text-midnight">Rekening Pengembalian (Opsional)</h3>
    </header>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div>
            <label for="<?= esc($prefix) ?>_bank_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Bank</label>
            <input
                type="text"
                id="<?= esc($prefix) ?>_bank_name"
                name="bank_name"
                class="<?= $inputTw ?>"
                maxlength="100"
                value="<?= esc($bankNameVal) ?>"
                placeholder="Contoh: BSI / Mandiri"
            >
        </div>

        <div>
            <label for="<?= esc($prefix) ?>_account_number" class="mb-1 block text-sm font-semibold text-midnight">Nomer Rekening</label>
            <input
                type="text"
                id="<?= esc($prefix) ?>_account_number"
                name="account_number"
                class="<?= $inputTw ?> tabular-nums font-mono"
                inputmode="numeric"
                pattern="[0-9]*"
                data-digits-only="1"
                maxlength="30"
                autocomplete="off"
                placeholder="6–30 digit angka"
            >
        </div>

        <div>
            <label for="<?= esc($prefix) ?>_account_holder" class="mb-1 block text-sm font-semibold text-midnight">Nama Pemilik Rekening</label>
            <input
                type="text"
                id="<?= esc($prefix) ?>_account_holder"
                name="account_holder"
                class="<?= $inputTw ?>"
                maxlength="150"
                value="<?= esc($holderVal) ?>"
                placeholder="Sesuai buku rekening"
            >
        </div>
    </div>

    <p class="mt-2.5 text-xs text-slate-600">
        <?= $isEdit
            ? 'Kosongkan ketiga kolom bila tidak ingin menambahkan rekening baru. Nomor rekening disimpan terenkripsi dan hanya menampilkan 4 digit terakhir.'
            : 'Isi ketiga kolom jika ingin mencatat rekening pengembalian sekarang. Nomor rekening disimpan terenkripsi dan hanya menampilkan 4 digit terakhir.' ?>
    </p>

    <?php if ($isEdit): ?>
        <p class="mt-2 rounded-lg border border-info-bg bg-soft-blue px-3 py-2 text-xs text-info-ink" data-mpz-edit-bank-note="1" <?= $hasSavedBank ? '' : 'hidden' ?>>
            Rekening utama tersimpan: <strong class="font-mono font-semibold" data-mpz-edit-bank-label="1"><?= esc($savedLabel) ?></strong>. Mengisi kolom di atas akan menambahkan rekening utama baru.
        </p>
    <?php endif; ?>
</section>
