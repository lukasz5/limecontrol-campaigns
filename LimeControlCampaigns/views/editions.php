<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$label = static function ($key) use ($t, $h) { return $h($t($key)); };
$group = ['en' => ',', 'de' => '.', 'pl' => ' '][$lang];
$decimal = $lang === 'en' ? '.' : ',';
$number = static function ($value) use ($decimal, $group) {
    return rtrim(rtrim(number_format($value, 2, $decimal, $group), '0'), $decimal);
};
$money = static function ($value, $currency) use ($decimal, $group) {
    [$whole, $cents] = explode('.', $value);
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', $group, $whole) . $decimal . $cents . ' ' . $currency;
};
$plannerUrl = LccPlannerController::url(['campaign' => $cid]);
$editionSides = ['previous' => 'edition_source', 'current' => 'edition_current'];
$metrics = ['survey' => 'edition_survey', 'register' => 'register_rate',
    'activities' => 'activities', 'planned' => 'planned_total', 'actual' => 'actual_total'];
?>
<!doctype html>
<html lang="<?= $h($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $h($campaign['name']) ?> · <?= $label('edition_title') ?> · LimeControl Campaigns</title>
    <link rel="stylesheet" href="<?= $h($assets . '/planner.css') ?>">
    <link rel="stylesheet" href="<?= $h($assets . '/editions.css') ?>">
</head>
<body class="lc-campaigns lc-editions">
<a class="lc-skip" href="#content"><?= $label('skip') ?></a>
<header class="lc-header"><div class="lc-shell lc-bar">
    <a href="<?= $h(LccPlannerController::url()) ?>" class="lc-brand">LimeControl <strong>Campaigns</strong></a>
    <a id="edition-planner" href="<?= $h($plannerUrl) ?>"><?= $label('back_planner') ?></a>
</div></header>
<main class="lc-shell" id="content" tabindex="-1">
    <h1><?= $label('edition_title') ?> · <?= $h($campaign['name']) ?></h1>
    <?php if ($notice): ?><p class="lc-alert" role="status"><?= $h($notice) ?></p><?php endif; ?>
    <nav class="lc-nav" aria-label="<?= $label('nav') ?>">
        <a id="series-link" href="<?= $h(LccSeriesController::url($cid)) ?>"><?= $label('series_title') ?></a>
        <?php if ($comparison): ?><a href="#comparison"><?= $label('edition_comparison') ?></a><?php endif; ?>
        <?php if ($following): ?><a href="#following"><?= $label('edition_following') ?></a><?php endif; ?>
        <a href="#repeat"><?= $label('edition_repeat') ?></a>
    </nav>
    <?php if ($comparison): ?>
    <section id="comparison" aria-labelledby="edition-comparison-title">
        <h2 id="edition-comparison-title"><?= $label('edition_comparison') ?></h2>
        <div class="lc-grid">
            <?php foreach ($editionSides as $side => $sideLabel): $edition = $comparison[$side]; ?>
            <div class="lc-card">
                <small><?= $label($sideLabel) ?></small>
                <strong><?= $h($edition['name']) ?></strong>
                <?php if ($comparison[$side . '_metric'] !== ''): ?>
                <p><?= $label('edition_survey') ?> · <?= $h($comparison[$side . '_metric']) ?></p>
                <?php endif; ?>
                <p><a href="<?= $h(LccReportController::url((int) $edition['id'])) ?>"><?= $label('edition_results_link') ?> · <?= $h($edition['name']) ?></a></p>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="lc-hint"><?= $label('edition_basis') ?></p>
        <?php if (!$comparison['same_rule']): ?><p class="lc-alert"><?= $label('edition_rule_changed') ?></p><?php endif; ?>
        <?php foreach ($comparison['stages'] as $stage => $data): ?>
        <section class="lc-section" data-stage="<?= $h($stage) ?>" aria-labelledby="phase-<?= $h($stage) ?>">
            <h3 id="phase-<?= $h($stage) ?>"><?= $label($stage) ?></h3>
            <?php if ($data['survey_reused']): ?><p class="lc-alert"><?= $label('edition_same_survey') ?></p><?php endif; ?>
            <table class="table lc-edition-table" aria-labelledby="phase-<?= $h($stage) ?>">
                <thead><tr><th scope="col"><?= $label('edition_measure') ?></th>
                <?php foreach ($editionSides as $side => $sideLabel): ?><th scope="col"><?= $h($comparison[$side]['name']) ?></th><?php endforeach; ?>
                <th scope="col"><?= $label('edition_change') ?></th></tr></thead>
                <tbody>
                <?php foreach ($metrics as $metric => $metricLabel): ?>
                <tr data-metric="<?= $h($metric) ?>"><th scope="row"><?= $label($metricLabel) ?></th>
                    <?php foreach ($editionSides as $side => $sideLabel):
                        $row = $data[$side];
                        $value = null; $text = '—'; $note = ''; $state = 'ok';
                        if ($metric === 'survey' || $metric === 'register') {
                            $measure = $row[$metric];
                            $state = $measure['state'];
                            $value = $measure['value'];
                            if ($value !== null) {
                                $text = $number($value) . ($metric === 'survey' ? ' %' : '');
                                $note = $t($metric === 'survey' ? 'survey_fraction' : 'register_fraction') . ' · '
                                    . $measure['numerator'] . ' / ' . $measure['denominator'];
                            }
                            if ($state !== 'ok') {
                                $note = trim($note . ' ' . $t($metric . '_state_' . $state));
                            } elseif ($value === null && $metric === 'survey') {
                                $note = $t('no_sample');
                            }
                        } elseif (!$row['dated']) {
                            $state = 'no_period';
                            $note = $t('no_period');
                        } elseif ($metric === 'activities') {
                            $value = $row['activities'];
                            $text = (string) $value;
                        } else {
                            $budget = $row['budget'];
                            $value = $budget[$metric];
                            $text = $money($value, $comparison[$side]['currency']);
                            if ($metric === 'actual' && $budget['unknown']) {
                                $state = 'partial';
                                $note = $t('unknown_costs') . ' · ' . $budget['unknown'];
                                if ($budget['unknown'] === $row['activities']) {
                                    $value = null;
                                    $text = $t('no_cost');
                                    $state = 'pending';
                                }
                            }
                        }
                        ?>
                    <td data-edition="<?= $h($side) ?>" data-state="<?= $h($state) ?>" data-label="<?= $h($comparison[$side]['name']) ?>"
                        <?php if ($value !== null): ?>data-value="<?= $h($value) ?>"<?php endif; ?>>
                        <strong><?= $h($text) ?></strong><?php if ($note !== ''): ?><small><?= $h($note) ?></small><?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                    <?php
                    $delta = null;
                    $unit = '';
                    if ($metric === 'survey' || $metric === 'register') {
                        $delta = $data[$metric . '_delta'];
                        $unit = $metric === 'survey' ? $t('unit_pp') : $t('unit_per_day');
                    } elseif ($data['previous']['dated'] && $data['current']['dated']) {
                        if ($metric === 'activities') {
                            $delta = $data['current']['activities'] - $data['previous']['activities'];
                        } elseif ($comparison['previous']['currency'] === $comparison['current']['currency']
                            && ($metric === 'planned' || (!$data['previous']['budget']['unknown'] && !$data['current']['budget']['unknown']))) {
                            $cents = (int) str_replace('.', '', $data['current']['budget'][$metric])
                                - (int) str_replace('.', '', $data['previous']['budget'][$metric]);
                            $delta = ($cents < 0 ? '-' : '') . intdiv(abs($cents), 100) . '.' . str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
                        }
                    }
                    $isAmount = in_array($metric, ['planned', 'actual'], true);
                    ?>
                    <td data-edition="delta" data-label="<?= $label('edition_change') ?>" <?php if ($delta !== null): ?>data-value="<?= $h($delta) ?>"<?php endif; ?>>
                        <?php if ($delta !== null): ?>
                        <?= $delta > 0 ? '+' : '' ?><?= $h($isAmount ? $money($delta, $comparison['current']['currency']) : $number($delta)) ?> <?= $h($unit) ?>
                        <?php else: ?>
                        <span aria-label="<?= $label('edition_data_needed') ?>">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php endforeach; ?>
        <section class="lc-section" aria-labelledby="edition-totals">
            <h3 id="edition-totals"><?= $label('edition_totals') ?></h3>
            <p class="lc-hint"><?= $label('edition_totals_help') ?></p>
            <div class="lc-grid">
            <?php foreach ($editionSides as $side => $sideLabel): $budget = $comparison[$side . '_total']; ?>
                <div class="lc-card">
                    <h4><?= $h($comparison[$side]['name']) ?></h4>
                    <dl>
                    <?php foreach (['planned' => 'planned_total', 'actual' => 'actual_total'] as $key => $amountLabel): ?>
                        <dt><?= $label($amountLabel) ?></dt><dd><?= $h($money($budget[$key], $comparison[$side]['currency'])) ?></dd>
                    <?php endforeach; ?>
                    <dt><?= $label('unknown_costs') ?></dt><dd><?= (int) $budget['unknown'] ?></dd></dl>
                </div>
            <?php endforeach; ?>
            </div>
        </section>
    </section>
    <?php endif; ?>
    <?php if ($following): ?>
    <section id="following" class="lc-section" aria-labelledby="edition-following">
        <h2 id="edition-following"><?= $label('edition_following') ?></h2>
        <ul class="lc-list">
        <?php foreach ($following as $child): ?>
            <li><a href="<?= $h(LccEditionsController::url((int) $child['id']) . '#comparison') ?>"><?= $h($child['name']) ?></a></li>
        <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>
    <section id="repeat" class="lc-section lc-card" aria-labelledby="edition-repeat-title">
        <h2 id="edition-repeat-title"><?= $label('edition_repeat') ?></h2>
        <p><?= $label('edition_copy_plan') ?></p><p><?= $label('edition_fresh_evidence') ?></p>
        <?php if ($error !== ''): ?><p class="lc-alert lc-alert-error" role="alert"><?= $h($error) ?></p><?php endif; ?>
        <form method="post" action="<?= $h(LccEditionsController::url($cid)) ?>#repeat">
            <input type="hidden" name="<?= $h($csrfName) ?>" value="<?= $h($csrfValue) ?>">
            <input type="hidden" name="action" value="repeatCampaign">
            <input type="hidden" name="request_key" value="<?= $h($values['request_key']) ?>">
            <div class="lc-grid">
                <label class="lc-field"><span><?= $label('edition_name') ?></span>
                    <input class="input" type="text" name="name" maxlength="180" required value="<?= $h($values['name']) ?>"></label>
                <label class="lc-field"><span><?= $label('edition_start') ?></span>
                    <input class="input" type="date" aria-describedby="edition-date-help" name="start_date" value="<?= $h($values['start_date']) ?>"></label>
            </div>
            <p class="lc-hint" id="edition-date-help"><?= $label('edition_date_help') ?></p>
            <button class="btn btn-primary" type="submit"><?= $label('edition_repeat') ?></button>
        </form>
    </section>
</main>
</body>
</html>
