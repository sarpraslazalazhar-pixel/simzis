<?php if (isset($pager) && $pager->getPageCount() > 1): ?>
    <nav class="pagination-wrap" aria-label="Navigasi halaman">
        <?= $pager->links() ?>
    </nav>
<?php endif; ?>
