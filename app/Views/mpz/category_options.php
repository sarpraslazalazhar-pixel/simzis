<?php foreach ($categories as $category): ?>
    <?php
    $group = (string) ($category['entity_group'] ?? '');
    $pm    = mpz_primary_category_meta((string) ($category['code'] ?? ''), $group);
    ?>
    <option value="<?= (int) $category['id'] ?>"
        <?php if ($withProfileDefaults ?? false): ?>
            data-leader-title="<?= esc((string) ($category['default_leader_title'] ?? 'Pimpinan Lembaga')) ?>"
            data-entity-group="<?= esc($group) ?>"
            data-primary-group="<?= esc($pm['group']) ?>"
            data-name-label="<?= esc($pm['name_label']) ?>"
            data-name-placeholder="<?= esc($pm['name_placeholder']) ?>"
            data-code="<?= esc((string) ($category['code'] ?? '')) ?>"
        <?php endif; ?>
        <?= (int) $category['id'] === (int) $selectedCategoryId ? 'selected' : '' ?>
    ><?= esc((string) $category['name']) ?></option>
<?php endforeach; ?>
