<?php if (! empty($tabs)): ?>
    <nav class="seg-tabs-wrap" aria-label="<?= esc($tabsLabel ?? 'Navigasi sub-modul') ?>">
        <div
            class="seg-tabs"
            hx-boost="true"
            hx-target="#app-main"
            hx-select="#app-main"
            hx-swap="outerHTML show:window:top"
            hx-indicator="#htmx-progress"
        >
            <?php foreach ($tabs as $tab): ?>
                <?php $tabActive = ! empty($tab['active']); ?>
                <a
                    href="<?= esc($tab['url']) ?>"
                    class="seg-tab <?= $tabActive ? 'is-active' : '' ?>"
                    <?= $tabActive ? 'aria-current="page"' : '' ?>
                >
                    <?= esc($tab['label']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>
<?php endif; ?>
