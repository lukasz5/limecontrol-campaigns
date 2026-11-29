<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) {
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$label = static function ($key) use ($h, $t) { return $h($t($key)); };
$decimal = $lang === 'en' ? '.' : ',';
$group = ['en' => ',', 'de' => '.', 'pl' => ' '][$lang] ?? ',';
$number = static function ($value, $places = 2) use ($decimal, $group) {
    if ($value === null) { return '—'; }
    $text = number_format($value, $places, $decimal, $group);
    return $places > 0 ? rtrim(rtrim($text, '0'), $decimal) : $text;
};
$delta = static function ($value) use ($number) {
    return ($value > 0 ? '+' : '') . $number($value);
};
$money = static function ($value) use ($decimal, $group, $campaign) {
    [$whole, $cents] = explode('.', $value);
    return preg_replace('/\B(?=(\d{3})+(?!\d))/', $group, $whole) . $decimal . $cents . ' ' . $campaign['currency'];
};
$dateFormat = ['en' => 'd M Y', 'pl' => 'd.m.Y', 'de' => 'd.m.Y'][$lang] ?? 'Y-m-d';
$date = static function ($iso) use ($dateFormat) {
    return $iso ? (new DateTimeImmutable($iso))->format($dateFormat) : '—';
};
$form = static function ($action) use ($h, $csrfName, $csrfValue) {
    echo '<input type="hidden" name="' . $h($csrfName) . '" value="' . $h($csrfValue) . '">';
    echo '<input type="hidden" name="action" value="' . $h($action) . '">';
};
$input = static function ($key, $title, $required = false) use ($rule, $h, $label) {
    echo '<label class="lc-field"><span>' . $label($title) . '</span><input class="input" type="text" name="' .
        $h($key) . '" value="' . $h($rule[$key] ?? '') . '" maxlength="' . ($key === 'name' ? 180 : 64) . '"' .
        ($required ? ' required' : '') . '></label>';
};
$activities = static function (array $entries) use ($h, $t, $label, $date, $money) {
    if (!$entries) { echo '<p class="lc-hint">' . $label('no_activities') . '</p>'; return; }
    echo '<ul class="lc-report-entries">';
    foreach ($entries as $item) {
        $when = $item['kind'] === 'task' ? $item['due_date'] : $item['start_date'];
        $cost = $item['actual_cost'] !== null ? $money($item['actual_cost']) : $t('no_cost');
        echo '<li><div><strong>' . $h($item['title']) . '</strong><small>' . $label($item['kind']) . ' · ' .
            $h($date($when)) . ' · ' . $label($item['status']);
        if ($item['owner_name'] !== '') { echo ' · ' . $h($item['owner_name']); }
        echo '</small></div><small>' . $label('planned_cost') . ' ' . $h($money($item['planned_cost'])) .
            '<br>' . $label('actual_cost') . ' ' . $h($cost) . '</small></li>';
    }
    echo '</ul>';
};
$budgetSummary = static function ($budget) use ($label, $h, $money) {
    echo '<dl class="lc-totals">';
    foreach (['planned' => 'planned_total', 'actual' => 'actual_total', 'difference' => 'difference'] as $key => $title) {
        $value = $key === 'difference' && $budget['unknown'] ? '—' : $money($budget[$key]);
        echo '<div><dt>' . $label($title) . '</dt><dd>' . $h($value) . '</dd></div>';
    }
    echo '</dl>';
    if ($budget['unknown']) { echo '<p>' . $label('unknown_costs') . ' · ' . (int) $budget['unknown'] . '</p>'; }
};
$download = LccReportController::url((int) $campaign['id'], ['download' => 'csv']);
$metricName = $data['rule']['name'] ?: $t('survey');
?>
<!doctype html>
<html lang="<?= $h($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $h($campaign['name']) ?> · <?= $label('campaign_report') ?> · LimeControl Campaigns</title>
    <link rel="stylesheet" href="<?= $h($assets . '/planner.css') ?>">
    <link rel="stylesheet" href="<?= $h($assets . '/report.css') ?>">
    <script src="<?= $h($assets . '/report.js') ?>" defer></script>
</head>
<body class="lc-campaigns lc-report">
<a class="lc-skip" href="#results"><?= $label('skip') ?></a>
<header class="lc-header"><div class="lc-shell lc-bar">
    <strong class="lc-brand">LimeControl Campaigns</strong>
    <a class="lc-screen" href="<?= $h($plannerUrl) ?>"><?= $label('back_planner') ?></a>
</div></header>
<main class="lc-shell">
    <h1><?= $label('campaign_report') ?> · <?= $h($campaign['name']) ?></h1>
    <?php if (!empty($campaign['organisation'])): ?><p class="lc-org"><?= $h($campaign['organisation']) ?></p><?php endif; ?>
    <?php if (!empty($campaign['goal'])): ?><p class="lc-text"><?= $label('goal') ?> · <?= $h($campaign['goal']) ?></p><?php endif; ?>
    <?php if (!empty($data['generated_utc'])): ?><p class="lc-hint"><?= $label('generated_utc') ?> · <?= $h($data['generated_utc']) ?></p><?php endif; ?>
    <div class="lc-actions lc-screen">
        <a href="<?= $h($download) ?>" download><?= $label('export_report') ?></a>
        <button id="lc-report-print" class="btn" type="button" hidden><?= $label('print_report') ?></button>
        <a href="#metric-settings"><?= $label('rule_setup') ?></a>
        <a href="#register-settings"><?= $label('csv_setup') ?></a>
    </div>
    <?php if ($notice): ?><p class="lc-alert lc-screen" role="status"><?= $h($notice) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="lc-alert lc-alert-error lc-screen" role="alert"><?= $h($error) ?></p><?php endif; ?>

    <section id="results" class="lc-section" aria-labelledby="comparison-title">
        <h2 id="comparison-title"><?= $label('comparison') ?></h2>
        <?php if (!$data['datesValid']): ?><p class="lc-alert lc-alert-error"><?= $label('periods_invalid') ?></p><?php endif; ?>
        <table class="table lc-compare" aria-labelledby="comparison-title">
            <thead><tr><?php foreach ([$t('stage'), $metricName, $t('register_rate'), $t('activities'), $t('budget')] as $heading): ?>
                <th scope="col"><?= $h($heading) ?></th>
            <?php endforeach; ?></tr></thead>
            <tbody><?php foreach ($data['stages'] as $stage => $row):
                $m = $row['survey']; $r = $row['register']; $b = $row['budget'];
                $done = count(array_keys(array_column($row['entries'], 'status'), 'done', true)); ?>
                <tr data-stage="<?= $h($stage) ?>">
                    <th scope="row"><a href="#report-<?= $h($stage) ?>"><?= $label($stage) ?></a>
                        <?php if ($row['to']): ?>
                            <small><?= $row['from'] ? $h($date($row['from']) . ' – ' . $date($row['to'])) : $h(sprintf($t('period_until'), $date($row['to']))) ?></small>
                        <?php else: ?><small><?= $label('no_period') ?></small><?php endif; ?>
                    </th>
                    <td data-metric="survey" data-label="<?= $h($metricName) ?>" data-state="<?= $h($m['state']) ?>"
                        <?php if ($m['state'] === 'ok'): ?>data-numerator="<?= (int) $m['numerator'] ?>" data-denominator="<?= (int) $m['denominator'] ?>" data-missing="<?= (int) $m['missing'] ?>" data-unknown="<?= (int) $m['unknown'] ?>"<?php endif; ?>>
                        <?php if ($m['state'] === 'ok'): ?>
                            <strong><?= $m['value'] === null ? $label('no_sample') : $h($number($m['value']) . '%') ?></strong>
                            <small>LimeSurvey #<?= (int) $m['source_id'] ?></small>
                            <small><?= $label('survey_fraction') ?> · <?= (int) $m['numerator'] ?> / <?= (int) $m['denominator'] ?></small>
                            <?php foreach (['missing' => 'missing_label', 'unknown' => 'dk_label'] as $key => $caption): ?>
                                <small><?= $label($caption) ?> · <?= (int) $m[$key] ?><?= $m['denominator'] ? $h(' (' . $number(100 * $m[$key] / $m['denominator']) . '%)') : '' ?></small>
                            <?php endforeach; ?>
                            <?php if ($m['delta'] !== null): ?><small class="lc-delta"><?= $label('from_baseline') ?> · <?= $h($delta($m['delta'])) ?> <?= $label('unit_pp') ?></small><?php endif; ?>
                        <?php else: ?><?= $label('survey_state_' . $m['state']) ?><?php endif; ?>
                    </td>
                    <td data-metric="register" data-label="<?= $label('register_rate') ?>" data-state="<?= $h($r['state']) ?>"
                        <?php if ($r['rows']): ?>data-numerator="<?= (int) $r['numerator'] ?>" data-denominator="<?= (int) $r['denominator'] ?>"<?php endif; ?>>
                        <?php if ($r['value'] !== null): ?><strong><?= $h($number($r['value'])) ?> <?= $label('unit_per_day') ?></strong><?php endif; ?>
                        <?php if ($r['state'] !== 'ok'): ?><span><?= $label('register_state_' . $r['state']) ?></span><?php endif; ?>
                        <?php if ($r['rows']): ?>
                            <small><?= $label('register_fraction') ?> · <?= (int) $r['numerator'] ?> / <?= (int) $r['denominator'] ?></small>
                            <small><?= $label('observed_weeks') ?> · <?= (int) $r['rows'] ?><br><?= $h($date($r['first']) . ' – ' . $date($r['last'])) ?></small>
                            <?php if ($r['incomplete']): ?><small><?= $label('incomplete_rows') ?> · <?= (int) $r['incomplete'] ?></small><?php endif; ?>
                            <?php if ($r['delta'] !== null): ?><small class="lc-delta"><?= $label('from_baseline') ?> · <?= $h($delta($r['delta'])) ?> <?= $label('unit_per_day') ?></small><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td data-metric="activities" data-label="<?= $label('activities') ?>">
                        <strong><?= $done ?> / <?= count($row['entries']) ?></strong><small><?= $label('done') ?></small>
                    </td>
                    <td data-metric="budget" data-label="<?= $label('budget') ?>" data-planned="<?= $h($b['planned']) ?>"
                        data-actual="<?= $h($b['actual']) ?>" data-unknown="<?= (int) $b['unknown'] ?>">
                        <small><?= $label('planned_total') ?></small><strong><?= $h($money($b['planned'])) ?></strong>
                        <small><?= $label('actual_total') ?></small><strong><?= $h($money($b['actual'])) ?></strong>
                        <?php if ($b['unknown']): ?><small><?= $label('unknown_costs') ?> · <?= (int) $b['unknown'] ?></small><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?></tbody>
        </table>
        <?php if ($data['rule']['revision']): $active = $data['rule']; ?>
            <div class="lc-method">
                <strong><?= $label('rule_setup') ?> · <?= $label('rule_revision') ?> <?= (int) $active['revision'] ?></strong>
                <dl class="lc-evidence">
                    <div><dt><?= $label('rule_conditions') ?></dt>
                        <dd><code><?= $h($active['q1']) ?> = <?= $h($active['a1']) ?></code>
                        <?php if ($active['q2'] !== ''): ?><br><code><?= $h($active['q2']) ?> = <?= $h($active['a2']) ?></code><?php endif; ?></dd></div>
                    <div><dt><?= $label('rule_eligibility') ?></dt><dd><?php if ($active['filter_q'] === ''): ?><?= $label('all_completed') ?>
                        <?php else: ?><code><?= $h($active['filter_q']) ?> = <?= $h($active['filter_a']) ?></code><?php endif; ?></dd></div>
                    <?php if ($active['dk'] !== ''): ?><div><dt><?= $label('rule_dk') ?></dt><dd><code><?= $h($active['dk']) ?></code></dd></div><?php endif; ?>
                </dl>
            </div>
        <?php endif; ?>
        <p class="lc-hint"><?= $label('interpretation_hint') ?></p>
    </section>

    <section class="lc-section" aria-labelledby="cost-total">
        <h2 id="cost-total"><?= $label('total_campaign') ?></h2>
        <?php $budgetSummary($data['budget']); ?>
    </section>
    <section class="lc-section" aria-labelledby="work-title">
        <h2 id="work-title"><?= $label('work_details') ?></h2>
        <?php foreach ($data['stages'] as $stage => $row): $card = $row['card']; ?>
            <section id="report-<?= $h($stage) ?>" class="lc-card lc-report-stage" aria-labelledby="heading-<?= $h($stage) ?>">
                <h3 id="heading-<?= $h($stage) ?>"><?= $label($stage) ?></h3>
                <dl class="lc-evidence">
                <?php foreach (['question', 'indicator', 'baseline', 'target', 'source', 'finding', 'decision'] as $key): ?>
                    <?php if (isset($card[$key]) && $card[$key] !== ''): ?><div><dt><?= $label($key) ?></dt><dd><?= $h($card[$key]) ?></dd></div><?php endif; ?>
                <?php endforeach; ?>
                <?php if (!empty($card['criteria'])): ?><div><dt><?= $label('criteria') ?></dt><dd><?= $h(implode(', ', array_map($t, $card['criteria']))) ?></dd></div><?php endif; ?>
                </dl>
                <?php $activities($row['entries']); ?>
            </section>
        <?php endforeach; ?>
        <?php if ($data['unassigned']): ?>
            <section class="lc-card lc-report-stage"><h3><?= $label('unassigned') ?></h3>
                <?php $activities($data['unassigned']); $budgetSummary($data['outsideBudget']); ?>
            </section>
        <?php endif; ?>
    </section>

    <details id="metric-settings" class="lc-card lc-screen lc-report-config"<?= $error && isset($ruleInput['q1']) ? ' open' : '' ?>>
        <summary><?= $label('rule_setup') ?></summary>
        <p><?= $label('rule_help') ?></p><p class="lc-hint"><?= $label('rule_example') ?></p>
        <form method="post" action="<?= $h($url) ?>">
            <?php $form('saveMetric'); ?>
            <input type="hidden" name="revision" value="<?= (int) $data['rule']['revision'] ?>">
            <?php $input('name', 'metric_name', true); ?>
            <?php foreach ([['q1', 'a1'], ['q2', 'a2'], ['filter_q', 'filter_a']] as [$q, $a]): ?>
                <div class="lc-grid"><?php $input($q, $q, $q === 'q1'); $input($a, $a, $a === 'a1'); ?></div>
            <?php endforeach; ?>
            <?php $input('dk', 'dk'); ?>
            <div class="lc-actions"><button class="btn btn-primary" type="submit"><?= $label('save') ?></button>
                <?php if ($data['rule']['revision']): ?><span><?= $label('rule_revision') ?> <?= (int) $data['rule']['revision'] ?></span><?php endif; ?>
            </div>
        </form>
    </details>
    <details id="register-settings" class="lc-card lc-screen lc-report-config"<?= $error && empty($ruleInput) && !$pending ? ' open' : '' ?>>
        <summary><?= $label('csv_setup') ?></summary>
        <p><?= $label('csv_help') ?></p><p><a href="<?= $h($assets . '/register-template.csv') ?>" download><?= $label('csv_template') ?></a></p>
        <form method="post" action="<?= $h($url) ?>" enctype="multipart/form-data">
            <?php $form('previewCsv'); ?>
            <label class="lc-field"><span><?= $label('csv_file') ?></span><input class="file-input" type="file" name="register_file" accept=".csv,text/csv" required></label>
            <button class="btn" type="submit"><?= $label('csv_preview') ?></button>
        </form>
    </details>
    <?php if ($pending): ?>
    <section id="preview" class="lc-card lc-screen" aria-labelledby="preview-title">
        <h2 id="preview-title"><?= $label('csv_preview') ?></h2>
        <p><?php foreach (['new', 'changed', 'same'] as $i => $change): ?><?= $i ? ' · ' : '' ?><?= $label('csv_' . $change) ?> <?= (int) $pending['plan'][$change] ?><?php endforeach; ?></p>
        <div class="lc-preview-scroll" tabindex="0" role="region" aria-labelledby="preview-title">
            <table class="table lc-preview" aria-labelledby="preview-title"><thead><tr>
                <?php foreach (['csv_site', 'csv_week', 'stage', 'csv_days', 'csv_uses', 'notes', 'csv_change'] as $heading): ?><th scope="col"><?= $label($heading) ?></th><?php endforeach; ?>
            </tr></thead><tbody>
            <?php foreach ($pending['rows'] as $i => $record): ?>
                <tr><td><?= $h($record['site_id']) ?></td><td><?= $h($date($record['week_start'])) ?></td><td><?= $label($record['stage']) ?></td>
                    <td><?= $h($record['days_open'] ?? '—') ?></td><td><?= $h($record['service_uses'] ?? '—') ?></td>
                    <td><?= $h($record['notes']) ?></td><td><?= $label('csv_' . $pending['plan']['changes'][$i]) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <form method="post" action="<?= $h($url) ?>">
            <?php $form('confirmCsv'); ?>
            <input type="hidden" name="token" value="<?= $h($pending['token']) ?>">
            <input type="hidden" name="payload" value="<?= $h($pending['payload'] ?? '') ?>">
            <button class="btn btn-primary" type="submit"><?= $label('csv_confirm') ?></button>
        </form>
    </section>
    <?php endif; ?>
</main>
</body>
</html>
