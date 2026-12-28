<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<header class="page-header">
    <div class="page-header-copy">
        <h1>Jejak Audit</h1>
        <p class="page-subtitle">Catatan append-only untuk login, perubahan akses, master MPZ, verifikasi rekening, dan aturan program. Data sensitif disamarkan otomatis.</p>
    </div>
</header>

<section class="filter-strip" aria-label="Filter jejak audit">
    <form
        method="get"
        action="<?= site_url('audit') ?>"
        hx-get="<?= site_url('audit') ?>"
        hx-target="#audit-results"
        hx-select="#audit-results"
        hx-swap="outerHTML"
        hx-push-url="true"
        hx-trigger="submit, change from:#audit_result, keyup changed delay:300ms from:#audit_q, keyup changed delay:300ms from:#audit_action"
        hx-indicator="#audit-indicator, #audit-results"
    >
        <div class="filter-strip-row is-audit">
            <div class="search-inline">
                <span class="ms-icon" aria-hidden="true">search</span>
                <label for="audit_q" class="sr-only">Cari email, ID, atau alasan</label>
                <input type="search" id="audit_q" name="q" class="form-input" value="<?= esc($filters['q']) ?>" placeholder="Cari email, ID, atau alasan" data-shortcut-search="1">
                <button type="button" class="search-inline-clear <?= $filters['q'] === '' ? 'is-hidden' : '' ?>" data-search-clear="1" aria-label="Hapus pencarian">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">close</span>
                </button>
            </div>
            <input type="search" id="audit_action" name="action" class="form-input" value="<?= esc($filters['action']) ?>" placeholder="Kode aksi (mis. MPZ_UNIT)" aria-label="Kode aksi">
            <select id="audit_result" name="result" class="form-select" aria-label="Hasil">
                <option value="">Semua Hasil</option>
                <option value="SUCCESS" <?= $filters['result'] === 'SUCCESS' ? 'selected' : '' ?>>Berhasil</option>
                <option value="FAILURE" <?= $filters['result'] === 'FAILURE' ? 'selected' : '' ?>>Gagal</option>
                <option value="DENIED" <?= $filters['result'] === 'DENIED' ? 'selected' : '' ?>>Ditolak Akses</option>
            </select>
            <div class="filter-strip-actions">
                <a class="btn btn-secondary btn-icon-sq" href="<?= site_url('audit') ?>" title="Reset filter" aria-label="Reset filter" hx-target="#app-main" hx-select="#app-main" hx-swap="outerHTML show:window:top" hx-push-url="true">
                    <span class="ms-icon ms-icon-sm" aria-hidden="true">close</span>
                </a>
                <button type="submit" class="btn btn-primary">Terapkan</button>
            </div>
        </div>
    </form>
    <div id="audit-indicator" class="inline-indicator mt-1" aria-live="polite">
        <span class="spinner-dot" aria-hidden="true"></span>
        <span>Memuat...</span>
    </div>
</section>

<div id="audit-results" class="results-region">
    <?php if (empty($events)): ?>
        <div class="empty-state">
            <div class="empty-state-icon" aria-hidden="true">
                <span class="ms-icon ms-icon-lg">history</span>
            </div>
            <h2>Tidak ada catatan audit</h2>
            <p>Belum ada aktivitas yang cocok dengan filter saat ini.</p>
        </div>
    <?php else: ?>
        <div class="data-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Waktu (UTC)</th>
                        <th>Pelaku</th>
                        <th>Aksi</th>
                        <th>Objek</th>
                        <th>Hasil</th>
                        <th>Alasan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td data-label="Waktu (UTC)"><?= esc(mpz_format_date($ev['occurred_at'], true)) ?></td>
                            <td data-label="Pelaku">
                                <div><?= esc($ev['actor_email'] ?? 'Sistem / Publik') ?></div>
                                <?php if (! empty($ev['effective_roles'])): ?>
                                    <div class="text-sm text-muted"><?= esc($ev['effective_roles']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td data-label="Aksi"><span class="code-tag"><?= esc($ev['action']) ?></span></td>
                            <td data-label="Objek"><?= esc($ev['entity_type']) ?><?= ! empty($ev['entity_id']) ? ' #' . esc($ev['entity_id']) : '' ?></td>
                            <td data-label="Hasil"><?= mpz_badge_html($ev['result']) ?></td>
                            <td data-label="Alasan"><?= esc($ev['reason'] ?: '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->include('partials/pagination') ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
