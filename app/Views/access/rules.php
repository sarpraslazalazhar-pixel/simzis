<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$inputTw = 'w-full min-h-11 rounded-[10px] border border-slate-300 bg-white px-3.5 py-2 text-sm text-midnight placeholder:text-slate-500 hover:border-slate-400 focus:border-royal-blue focus:outline-none focus:ring-3 focus:ring-royal-blue/15 transition-colors';

$scopeBadgeClass = static fn (string $scope): string => match ($scope) {
    'REGIONAL' => 'bg-emerald-100 text-emerald-900',
    'UNIT'     => 'bg-sky-100 text-sky-900',
    default    => 'bg-violet-100 text-violet-900',
};

$renderMatrix = static function (string $prefix, array $modules, string $scopeMode = 'GLOBAL', array $initialModes = []): void {
    $lastGroup = '';
    ?>
    <div class="overflow-hidden rounded-xl border border-cool-gray bg-white" data-rules-matrix="<?= esc($prefix) ?>">
        <div class="hidden grid-cols-[minmax(0,1fr)_auto] items-center gap-3 border-b border-cool-gray bg-table-head px-3.5 py-2 text-[0.72rem] font-bold uppercase tracking-wide text-slate-600 sm:grid">
            <span>Modul / Menu</span>
            <span class="grid w-[14.25rem] grid-cols-3 text-center">
                <span>Tidak Ada</span>
                <span>Baca</span>
                <span>Kelola</span>
            </span>
        </div>
        <div class="divide-y divide-cool-gray/70">
            <?php foreach ($modules as $mod): ?>
                <?php
                $key        = (string) $mod['key'];
                $group      = (string) $mod['group'];
                $hasRead    = ! empty($mod['read_perms']);
                $hasManage  = ! empty($mod['manage_perms']);
                $superOnly  = ! empty($mod['superadmin_only']);
                $koordOk    = ! empty($mod['koord_allowed']);
                $unitOk     = ! empty($mod['unit_allowed']);
                $curMode    = (string) ($initialModes[$key] ?? 'none');
                if ($superOnly) {
                    $curMode = 'none';
                }
                ?>
                <?php if ($group !== $lastGroup): ?>
                    <?php $lastGroup = $group; ?>
                    <div class="bg-slate-50 px-3.5 py-1.5 text-[0.7rem] font-bold uppercase tracking-wider text-slate-600"><?= esc($group) ?></div>
                <?php endif; ?>
                <div
                    class="grid grid-cols-1 items-center gap-2 px-3.5 py-2.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-3"
                    data-rule-row="1"
                    data-super-only="<?= $superOnly ? '1' : '0' ?>"
                    data-koord-ok="<?= $koordOk ? '1' : '0' ?>"
                    data-unit-ok="<?= $unitOk ? '1' : '0' ?>"
                    data-has-read="<?= $hasRead ? '1' : '0' ?>"
                    data-has-manage="<?= $hasManage ? '1' : '0' ?>"
                >
                    <div class="flex min-w-0 items-center gap-2">
                        <span class="ms-icon ms-icon-sm shrink-0 text-slate-500" aria-hidden="true"><?= esc($mod['icon']) ?></span>
                        <div class="min-w-0">
                            <span class="block truncate text-sm font-medium text-midnight"><?= esc($mod['label']) ?></span>
                            <?php if ($superOnly): ?>
                                <span class="block text-[0.7rem] text-slate-500">Khusus Superadmin</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="grid w-full grid-cols-3 gap-1 sm:w-[14.25rem]" role="radiogroup" aria-label="<?= esc($mod['label']) ?>">
                        <?php foreach (['none' => 'Tidak Ada', 'read' => 'Baca', 'manage' => 'Kelola'] as $mKey => $mLabel): ?>
                            <?php
                            $disabled = $superOnly
                                || ($mKey === 'read' && ! $hasRead)
                                || ($mKey === 'manage' && ! $hasManage)
                                || ($scopeMode === 'REGIONAL' && (! $koordOk || $mKey === 'manage'))
                                || ($scopeMode === 'UNIT' && ! $unitOk && $mKey !== 'none');
                            $checked = $curMode === $mKey || ($disabled && $mKey === 'none' && $superOnly);
                            ?>
                            <label class="rule-mode-pill flex min-h-9 cursor-pointer items-center justify-center rounded-lg border border-slate-200 bg-white px-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-soft-blue has-[input:checked]:border-royal-blue has-[input:checked]:bg-royal-blue has-[input:checked]:text-white has-[input:disabled]:cursor-not-allowed has-[input:disabled]:opacity-40">
                                <input
                                    type="radio"
                                    class="sr-only"
                                    name="menu_modes[<?= esc($key) ?>]"
                                    value="<?= esc($mKey) ?>"
                                    data-rule-mode="<?= esc($mKey) ?>"
                                    <?= $checked ? 'checked' : '' ?>
                                    <?= $disabled ? 'disabled' : '' ?>
                                >
                                <span><?= esc($mLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
};
?>
<div class="mx-auto max-w-7xl space-y-5">
    <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-midnight sm:text-[1.75rem]">Data Rules &amp; Role</h1>
            <p class="mt-0.5 text-sm text-slate-600">Atur matriks izin default untuk Superadmin, Koordinator Pusat, Koordinator Regional, User MPZ, serta rule kustom.</p>
        </div>
        <button
            type="button"
            data-dialog-open="add-rule-dialog"
            class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border-0 bg-royal-blue px-4 text-sm font-semibold text-white shadow-card transition-colors hover:bg-royal-blue-hover focus-visible:outline-2 focus-visible:outline-royal-blue"
        >
            <span class="ms-icon ms-icon-sm" aria-hidden="true">add_moderator</span>
            <span>Tambah Rule Kustom</span>
        </button>
    </header>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4" aria-label="Ringkasan rules">
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Total Rules</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) ($stats['total'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Role Inti</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-royal-blue"><?= (int) ($stats['core'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Rule Kustom</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-emerald-700"><?= (int) ($stats['custom'] ?? 0) ?></p>
        </article>
        <article class="rounded-2xl border border-cool-gray bg-white p-4 shadow-card">
            <p class="text-xs font-semibold text-slate-600">Rules Aktif</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-midnight"><?= (int) ($stats['active'] ?? 0) ?></p>
        </article>
    </section>

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-2" aria-label="Daftar rules">
        <?php foreach ($roles as $r): ?>
            <?php
            $rid      = (int) $r['id'];
            $code     = (string) $r['code'];
            $isSys    = (int) ($r['is_system'] ?? 0) === 1;
            $isSuper  = $code === 'super_admin';
            $isActive = (int) ($r['is_active'] ?? 0) === 1;
            $scope    = (string) ($r['scope_mode'] ?? 'GLOBAL');
            $summary  = is_array($r['access_summary'] ?? null) ? $r['access_summary'] : [];
            $modes    = is_array($r['menu_modes'] ?? null) ? $r['menu_modes'] : [];
            ?>
            <article class="flex flex-col justify-between gap-4 rounded-2xl border border-cool-gray bg-white p-5 shadow-card">
                <div class="space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base font-bold text-midnight"><?= esc($r['name']) ?></h2>
                                <span class="rounded-full px-2.5 py-0.5 text-[0.7rem] font-bold <?= esc($scopeBadgeClass($scope)) ?>"><?= esc($scopeLabels[$scope] ?? $scope) ?></span>
                                <?php if ($isSys): ?>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[0.68rem] font-semibold text-slate-700">Inti</span>
                                <?php else: ?>
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[0.68rem] font-semibold text-amber-900">Kustom</span>
                                <?php endif; ?>
                                <?php if (! $isActive): ?>
                                    <span class="rounded-full bg-err-bg px-2 py-0.5 text-[0.68rem] font-semibold text-err-ink">Nonaktif</span>
                                <?php endif; ?>
                            </div>
                            <p class="mt-1 font-mono text-xs text-slate-500"><?= esc($code) ?> · <span class="font-sans font-semibold text-slate-700"><?= (int) $r['user_count'] ?> pengguna aktif</span></p>
                        </div>
                    </div>

                    <?php if (! empty($r['description'])): ?>
                        <p class="text-sm text-slate-600"><?= esc($r['description']) ?></p>
                    <?php endif; ?>

                    <div class="flex flex-wrap gap-1.5">
                        <?php if ($summary === []): ?>
                            <span class="rounded-md bg-slate-100 px-2 py-1 text-xs text-slate-500">Belum ada modul diaktifkan</span>
                        <?php else: ?>
                            <?php foreach ($summary as $chip): ?>
                                <span class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium <?= $chip['mode'] === 'manage' ? 'bg-soft-blue text-royal-blue' : 'bg-slate-100 text-slate-700' ?>">
                                    <span><?= esc($chip['label']) ?></span>
                                    <span class="opacity-70">· <?= $chip['mode'] === 'manage' ? 'Kelola' : 'Baca' ?></span>
                                </span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 border-t border-cool-gray/70 pt-3">
                    <?php if ($isSuper): ?>
                        <span class="inline-flex items-center gap-1.5 rounded-lg bg-violet-50 px-3 py-2 text-xs font-semibold text-violet-900">
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">lock</span>
                            <span>Terkunci Penuh (Anti-Lockout)</span>
                        </span>
                    <?php else: ?>
                        <button
                            type="button"
                            class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-[10px] border-0 bg-soft-blue px-3.5 text-xs font-semibold text-royal-blue hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-royal-blue"
                            data-dialog-open="edit-rule-dialog-<?= $rid ?>"
                        >
                            <span class="ms-icon ms-icon-sm" aria-hidden="true">tune</span>
                            <span>Atur Izin</span>
                        </button>
                        <?php if (! $isSys): ?>
                            <form method="post" action="<?= site_url('akses/rules/' . $rid . '/toggle') ?>" class="inline">
                                <?= csrf_field() ?>
                                <button type="submit" class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded-[10px] border border-slate-300 bg-white px-3 text-xs font-semibold text-midnight hover:bg-slate-50">
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true"><?= $isActive ? 'pause_circle' : 'play_circle' ?></span>
                                    <span><?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?></span>
                                </button>
                            </form>
                            <form method="post" action="<?= site_url('akses/rules/' . $rid . '/hapus') ?>" class="inline" data-confirm="<?= esc('Hapus rule kustom ' . $r['name'] . '?') ?>" data-confirm-btn="Ya, Hapus">
                                <?= csrf_field() ?>
                                <button type="submit" class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded-[10px] border-0 bg-err-bg px-3 text-xs font-semibold text-err-ink hover:bg-red-200">
                                    <span class="ms-icon ms-icon-sm" aria-hidden="true">delete</span>
                                    <span>Hapus</span>
                                </button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </article>

            <?php if (! $isSuper): ?>
                <dialog id="edit-rule-dialog-<?= $rid ?>" class="app-dialog mpz-quick-dialog w-[min(96vw,48rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="edit-rule-title-<?= $rid ?>">
                    <div class="flex shrink-0 items-center justify-between gap-4 rounded-t-2xl border-b border-cool-gray px-5 py-4">
                        <div>
                            <h2 id="edit-rule-title-<?= $rid ?>" class="text-base font-bold text-midnight">Atur Rule: <?= esc($r['name']) ?></h2>
                            <p class="mt-0.5 text-xs text-slate-600">Cakupan: <strong><?= esc($scopeLabels[$scope] ?? $scope) ?></strong> · Kode: <span class="font-mono"><?= esc($code) ?></span></p>
                        </div>
                        <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
                            <span class="ms-icon" aria-hidden="true">close</span>
                        </button>
                    </div>
                    <form method="post" action="<?= site_url('akses/rules/' . $rid . '/update') ?>" class="flex min-h-0 flex-1 flex-col">
                        <?= csrf_field() ?>
                        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="rule_name_<?= $rid ?>" class="mb-1 block text-sm font-semibold text-midnight">Nama Rule *</label>
                                    <input type="text" id="rule_name_<?= $rid ?>" name="name" class="<?= $inputTw ?>" value="<?= esc($r['name']) ?>" maxlength="120" required>
                                </div>
                                <div>
                                    <label for="rule_desc_<?= $rid ?>" class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                                    <input type="text" id="rule_desc_<?= $rid ?>" name="description" class="<?= $inputTw ?>" value="<?= esc((string) ($r['description'] ?? '')) ?>" maxlength="300">
                                </div>
                            </div>

                            <?php $renderMatrix('edit_' . $rid, $menuModules, $scope, $modes); ?>

                            <?php if ($code !== 'mpz'): ?>
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs text-amber-950">
                                    <input type="checkbox" name="reset_user_overrides" value="1" class="mt-0.5 h-4 w-4 accent-royal-blue">
                                    <span><strong>Terapkan ulang ke semua pengguna role ini</strong> (menghapus pengaturan khusus per akun sehingga seluruhnya mengikuti rule default ini).</span>
                                </label>
                            <?php endif; ?>
                        </div>
                        <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
                            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
                            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Rule</button>
                        </div>
                    </form>
                </dialog>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>
</div>

<!-- Add Custom Rule Dialog -->
<dialog id="add-rule-dialog" class="app-dialog mpz-quick-dialog w-[min(96vw,48rem)] rounded-2xl border-0 bg-white p-0 shadow-dialog" aria-labelledby="add-rule-title">
    <div class="flex shrink-0 items-center justify-between gap-4 rounded-t-2xl border-b border-cool-gray px-5 py-4">
        <div>
            <h2 id="add-rule-title" class="text-base font-bold text-midnight">Tambah Rule Kustom</h2>
            <p class="mt-0.5 text-xs text-slate-600">Buat peran tambahan (misalnya Staff Verifikasi atau Auditor Regional) dengan batas cakupan tegas.</p>
        </div>
        <button type="button" class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-[10px] border-0 bg-transparent text-slate-600 hover:bg-slate-100" data-dialog-close="1" aria-label="Tutup dialog">
            <span class="ms-icon" aria-hidden="true">close</span>
        </button>
    </div>
    <form method="post" action="<?= site_url('akses/rules') ?>" class="flex min-h-0 flex-1 flex-col">
        <?= csrf_field() ?>
        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                    <label for="new_rule_code" class="mb-1 block text-sm font-semibold text-midnight">Kode Unik *</label>
                    <input type="text" id="new_rule_code" name="code" class="<?= $inputTw ?> font-mono" pattern="[a-z0-9_]{3,50}" placeholder="mis. staf_keuangan" required>
                </div>
                <div>
                    <label for="new_rule_name" class="mb-1 block text-sm font-semibold text-midnight">Nama Rule *</label>
                    <input type="text" id="new_rule_name" name="name" class="<?= $inputTw ?>" maxlength="120" placeholder="Staf Keuangan" required>
                </div>
                <div>
                    <label for="new_rule_scope" class="mb-1 block text-sm font-semibold text-midnight">Cakupan Data *</label>
                    <select id="new_rule_scope" name="scope_mode" class="<?= $inputTw ?>" data-rule-scope-select="add_custom" required>
                        <option value="GLOBAL">Global (Pusat)</option>
                        <option value="REGIONAL">Per Regional (Read-only)</option>
                        <option value="UNIT">Unit MPZ Sendiri</option>
                    </select>
                </div>
                <div class="sm:col-span-3">
                    <label for="new_rule_desc" class="mb-1 block text-sm font-semibold text-midnight">Deskripsi</label>
                    <input type="text" id="new_rule_desc" name="description" class="<?= $inputTw ?>" maxlength="300" placeholder="Ringkasan tugas dan batas akses rule ini">
                </div>
            </div>

            <?php $renderMatrix('add_custom', $menuModules, 'GLOBAL', ['beranda' => 'read']); ?>
        </div>
        <div class="flex shrink-0 items-center justify-end gap-2 rounded-b-2xl border-t border-cool-gray bg-cloud-white px-5 py-3.5">
            <button type="button" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border border-slate-300 bg-white px-4 text-sm font-semibold text-midnight hover:bg-soft-blue" data-dialog-close="1">Batal</button>
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-[10px] border-0 bg-royal-blue px-5 text-sm font-semibold text-white hover:bg-royal-blue-hover">Simpan Rule</button>
        </div>
    </form>
</dialog>
<?= $this->endSection() ?>
