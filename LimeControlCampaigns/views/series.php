<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$label = static function ($key) use ($h, $t) { return $h($t($key)); };
$tables = [];
foreach ($series['rows'] as $row) {
    $tables[$row['stage']][$row['metric']][] = $row;
}
$selected = array_fill_keys($selectedIds, true);
?>
<!doctype html>
<html lang="<?= $h($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $label('series_title') ?> · <?= $h($campaign['name']) ?> · LimeControl Campaigns</title>
    <link rel="stylesheet" href="<?= $h($assets . '/planner.css') ?>">
    <link rel="stylesheet" href="<?= $h($assets . '/series.css') ?>">
</head>
<body class="lc-campaigns lc-series">
<a class="lc-skip" href="#content"><?= $label('skip') ?></a>
<header class="lc-header"><div class="lc-shell lc-bar">
    <a href="<?= $h(LccPlannerController::url()) ?>" class="lc-brand">LimeControl <strong>Campaigns</strong></a>
    <a href="<?= $h(LccPlannerController::url(['campaign' => $cid])) ?>"><?= $label('back_planner') ?></a>
</div></header>
<main id="content" class="lc-shell" tabindex="-1">
    <h1><?= $label('series_title') ?></h1>
    <p class="lc-org"><?= $h($campaign['name']) ?></p>
    <form class="lc-card lc-series-filter" id="series-filter" method="get" action="<?= $h($filterUrl) ?>">
        <?php foreach ($filterHidden as $key => $value): ?>
            <input type="hidden" name="<?= $h($key) ?>" value="<?= $h($value) ?>">
        <?php endforeach; ?>
        <input type="hidden" name="filtered" value="1">
        <fieldset class="fieldset" aria-describedby="series-year-help">
            <legend class="fieldset-legend"><?= $label('series_select') ?></legend>
            <p class="lc-hint" id="series-year-help"><?= $label('series_year_help') ?></p>
            <div class="lc-series-options">
                <?php foreach ($series['family'] as $edition): ?>
                <label><input type="checkbox" class="checkbox" name="edition[]" value="<?= (int) $edition['id'] ?>"
                    <?= isset($selected[$edition['id']]) ? 'checked' : '' ?>>
                    <span><strong><?= $h($edition['year'] ?? $t('series_year_unknown')) ?></strong> · <?= $h($edition['name']) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <button class="btn btn-primary" type="submit"><?= $label('series_apply') ?></button>
    </form>
    <?php if (!$series['editions']): ?>
        <p class="lc-alert" role="status"><?= $label('series_empty') ?></p>
    <?php else: ?>
        <p class="lc-hint"><?= $label('series_delta_help') ?></p>
        <?php if (count($series['family']) === 1): ?>
            <p><?= $label('series_single_help') ?> <a href="<?= $h(LccEditionsController::url($cid) . '#repeat') ?>"><?= $label('edition_repeat') ?></a></p>
        <?php endif; ?>
        <div class="lc-actions">
            <a class="btn" id="series-pdf" href="<?= $h($pdfUrl) ?>"><?= $label('series_pdf') ?></a>
            <a class="btn" id="series-csv" href="<?= $h($csvUrl) ?>"><?= $label('series_csv') ?></a>
        </div>
        <nav class="lc-nav" aria-label="<?= $label('nav') ?>">
            <?php foreach (array_keys($tables) as $stage): ?>
                <a href="#series-<?= $h($stage) ?>"><?= $h(LccSeriesLabels::stage($stage, $t)) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php foreach ($tables as $stage => $metrics): ?>
            <section class="lc-section" aria-labelledby="series-<?= $h($stage) ?>">
                <h2 id="series-<?= $h($stage) ?>"><?= $h(LccSeriesLabels::stage($stage, $t)) ?></h2>
                <?php if ($stage === 'total'): ?><p class="lc-hint"><?= $label('edition_totals_help') ?></p><?php endif; ?>
                <?php foreach ($metrics as $metric => $rows): ?>
                <div class="lc-series-table">
                    <table class="table" role="table">
                        <caption><?= $h(LccSeriesLabels::metric($metric, $t)) ?></caption>
                        <thead role="rowgroup"><tr role="row">
                            <th scope="col" role="columnheader"><?= $label('series_edition') ?></th>
                            <th scope="col" role="columnheader"><?= $label('series_value') ?></th>
                            <th scope="col" role="columnheader"><?= $label('series_delta') ?></th>
                        </tr></thead>
                        <tbody role="rowgroup">
                        <?php foreach ($rows as $row): ?>
                            <tr role="row" data-stage="<?= $h($stage) ?>" data-metric="<?= $h($metric) ?>" data-edition="<?= (int) $row['id'] ?>">
                                <th scope="row" role="rowheader"><strong><?= $h($row['year'] ?? $t('series_year_unknown')) ?></strong> · <?= $h($row['name']) ?>
                                    <?php if ($row['indicator'] !== ''): ?><small><?= $h($row['indicator']) ?></small><?php endif; ?>
                                </th>
                                <?php foreach (['value' => 'state', 'delta' => 'delta_state'] as $field => $status): ?>
                                    <td role="cell" data-field="<?= $h($field) ?>" data-state="<?= $h($row[$status]) ?>"
                                        <?php if ($row[$field] !== null): ?>data-value="<?= $h($row[$field]) ?>"<?php endif; ?>>
                                        <span class="lc-column-label" aria-hidden="true"><?= $label($field === 'value' ? 'series_value' : 'series_delta') ?></span>
                                        <strong><?= $h(LccSeriesLabels::value($row[$field], $row['unit'], $lang, $t, $field === 'delta')) ?></strong>
                                        <?php if ($row[$status] !== 'ok'): ?><small><?= $h(LccSeriesLabels::state($row[$status], $t)) ?></small><?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</main>
</body>
</html>
