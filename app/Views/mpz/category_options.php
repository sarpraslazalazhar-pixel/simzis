<?php
$categoryGroups = [];
foreach ($categories as $category) {
    $categoryGroups[$category['entity_group']][] = $category;
}
?>
<?php foreach ($categoryGroups as $group => $options): ?>
    <optgroup label="<?= esc(mpz_entity_group_label($group)) ?>" data-entity-group="<?= esc($group) ?>">
        <?php foreach ($options as $category): ?>
            <?php
            $pm = mpz_primary_category_meta((string) $category['code'], (string) $group);
            $codeLabel = match (strtoupper((string) $category['code'])) {
                'SEKOLAH' => 'Sekolah',
                'TKIA'    => 'TK',
                'SDIA'    => 'SD',
                'SMPIA'   => 'SMP',
                'SMAIA'   => 'SMA',
                default   => null,
            };
            $optionLabel = $codeLabel !== null ? $codeLabel . ' · ' . $category['code'] : $category['name'] . ' · ' . $category['code'];
            ?>
            <option value="<?= (int) $category['id'] ?>"
                <?php if ($withProfileDefaults ?? false): ?>
                    data-leader-title="<?= esc($category['default_leader_title']) ?>"
                    data-entity-group="<?= esc($group) ?>"
                    data-primary-group="<?= esc($pm['group']) ?>"
                    data-name-label="<?= esc($pm['name_label']) ?>"
                    data-name-placeholder="<?= esc($pm['name_placeholder']) ?>"
                    data-code="<?= esc((string) $category['code']) ?>"
                <?php endif; ?>
                <?= (int) $category['id'] === (int) $selectedCategoryId ? 'selected' : '' ?>
            ><?= esc($optionLabel) ?></option>
        <?php endforeach; ?>
    </optgroup>
<?php endforeach; ?>
