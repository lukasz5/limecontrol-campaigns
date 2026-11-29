<?php
// SPDX-License-Identifier: GPL-2.0-or-later
$h = static function ($value) {
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$label = static function ($key) use ($t, $h) {
    return $h($t($key));
};
$location = static function (array $parameters = [], $anchor = '') use ($url) {
    $query = $parameters ? (strpos($url, '?') === false ? '?' : '&') . http_build_query($parameters) : '';
    return $url . $query . ($anchor === '' ? '' : '#' . $anchor);
};
$currency = $campaign['currency'] ?? '';
$baseLanguage = strtolower(substr($lang, 0, 2));
$money = static function ($amount) use ($baseLanguage, $currency) {
    $parts = explode('.', (string) $amount, 2);
    $separator = ['pl' => ' ', 'de' => '.'][$baseLanguage] ?? ',';
    $decimal = $baseLanguage === 'en' ? '.' : ',';
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', $separator, $parts[0]);
    return $whole . $decimal . str_pad($parts[1] ?? '', 2, '0') . ' ' . $currency;
};
$dateLabel = static function ($date) use ($baseLanguage) {
    $value = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date);
    return $value ? $value->format($baseLanguage === 'en' ? 'd M Y' : 'd.m.Y') : (string) $date;
};
$campaignId = (int) ($campaign['id'] ?? 0);
$values = is_array($values ?? null) ? $values : [];
$formAction = $values['action'] ?? '';
$hidden = static function ($name, $value) use ($h) {
    echo '<input type="hidden" name="' . $h($name) . '" value="' . $h($value) . '">';
};
$form = static function ($action, $fields = []) use ($hidden, $csrfName, $csrfValue) {
    $hidden($csrfName, $csrfValue);
    $hidden('action', $action);
    foreach ($fields as $name => $value) {
        $hidden($name, $value);
    }
};
$requestKey = static function ($action) use ($values, $formAction) {
    $key = $values['request_key'] ?? null;
    return $formAction === $action && is_string($key) && preg_match('/^[0-9a-f]{32}$/D', $key) ? $key : bin2hex(random_bytes(16));
};
$field = static function ($name, $data, $type = 'text', $limit = 0, $required = false) use ($h, $label) {
    $value = $data[$name] ?? '';
    $attrs = ($limit ? ' maxlength="' . (int) $limit . '"' : '') . ($required ? ' required' : '');
    $caption = $label($name) . ($required ? ' <span aria-hidden="true">*</span>' : '');
    echo '<label class="lc-field"><span>' . $caption . '</span>';
    if ($type === 'textarea') {
        echo '<textarea class="textarea" rows="2" name="' . $h($name) . '"' . $attrs . '>' . $h($value) . '</textarea>';
    } else {
        if ($type === 'money') {
            $attrs .= ' inputmode="decimal"';
            $type = 'text';
        }
        echo '<input class="input" type="' . $h($type) . '" name="' . $h($name) . '" value="' . $h($value) . '"' . $attrs . '>';
    }
    echo '</label>';
};
$select = static function ($name, $data, $choices, $translate = true) use ($h, $label) {
    echo '<label class="lc-field"><span>' . $label($name) . '</span><select class="select" name="' . $h($name) . '">';
    foreach ($choices as $choice) {
        echo '<option value="' . $h($choice) . '"' . (($data[$name] ?? null) === $choice ? ' selected' : '') . '>';
        echo $translate ? $label($choice) : $h($choice);
        echo '</option>';
    }
    echo '</select></label>';
};
$entry = [];
foreach ($entries as $row) {
    if ((int) $row['id'] === (int) $editing) {
        $entry = $row;
        break;
    }
}
if ($formAction === 'saveEntry') {
    $entry = array_merge($entry, $values);
    $entry['id'] = (int) ($values['entry'] ?? 0);
}
$editId = (int) ($entry['id'] ?? 0);
$entry += ['kind' => 'event', 'status' => 'planned'];
$currencies = ['PLN', 'EUR', 'GBP', 'USD', 'CHF'];
$criteria = ['effectiveness', 'efficiency', 'relevance', 'coherence', 'eu_added_value'];
?>
<!doctype html>
<html lang="<?= $h($lang) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= $h($campaign['name'] ?? $t('campaigns')) ?> · LimeControl Campaigns</title>
    <link href="<?= $h($cssUrl) ?>" rel="stylesheet">
</head>
<body class="lc-campaigns">
<a class="lc-skip" href="#content"><?= $label('skip') ?></a>
<header class="lc-header"><div class="lc-shell lc-bar">
    <a href="<?= $h($url) ?>" class="lc-brand">LimeControl <strong>Campaigns</strong></a>
    <?php if (!empty($adminUrl)): ?><a href="<?= $h($adminUrl) ?>"><?= $label('back_admin') ?></a><?php endif; ?>
</div></header>
<main class="lc-shell" id="content" tabindex="-1">
<?php if ($error !== ''): ?><p class="lc-alert lc-alert-error" role="alert"><?= $h($error) ?></p><?php endif; ?>
<?php if ($notice !== ''): ?><p class="lc-alert" role="status"><?= $h($notice) ?></p><?php endif; ?>
<?php if (!$campaign): ?>
    <h1><?= $label('campaigns') ?></h1>
    <div class="lc-home">
        <section aria-label="<?= $label('campaigns') ?>" class="lc-card">
            <?php if (!$campaigns): ?><p><?= $label('empty_campaigns') ?></p><?php else: ?>
                <ul class="lc-list">
                    <?php foreach ($campaigns as $row): ?>
                    <li><a href="<?= $h($location(['campaign' => (int) $row['id']])) ?>"><strong><?= $h($row['name']) ?></strong></a>
                        <?php if (!empty($row['organisation'])): ?><small><?= $h($row['organisation']) ?></small><?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
        <?php if ($canCreate ?? true): ?>
        <section class="lc-card" aria-labelledby="new-campaign"><h2 id="new-campaign"><?= $label('create_title') ?></h2>
            <p><?= $label('new_hint') ?></p>
            <form method="post" action="<?= $h($url) ?>">
                <?php $form('createCampaign', ['request_key' => $requestKey('createCampaign')]);
                $new = $formAction === 'createCampaign' ? $values : ['currency' => $baseLanguage === 'pl' ? 'PLN' : 'EUR'];
                $field('name', $new, 'text', 180, true);
                $field('organisation', $new, 'text', 180);
                $field('goal', $new, 'textarea', 4000);
                $select('currency', $new, $currencies, false); ?>
                <button class="btn btn-primary" type="submit"><?= $label('create') ?></button>
            </form>
        </section>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="lc-heading"><a href="<?= $h($url) ?>"><?= $label('campaigns') ?></a>
        <h1><?= $h($campaign['name']) ?></h1>
        <?php if (!empty($campaign['organisation'])): ?><p class="lc-org"><?= $h($campaign['organisation']) ?></p><?php endif; ?>
        <?php if (!empty($campaign['goal'])): ?><p class="lc-text"><?= $h($campaign['goal']) ?></p><?php endif; ?>
    </div>
    <nav class="lc-nav" aria-label="<?= $label('nav') ?>">
        <a href="<?= $h(LccReportController::url($campaignId)) ?>"><?= $label('campaign_report') ?></a>
        <a href="<?= $h(LccEditionsController::url($campaignId)) ?>"><?= $label('edition_nav') ?></a>
        <a id="series-link" href="<?= $h(LccSeriesController::url($campaignId)) ?>"><?= $label('series_title') ?></a>
        <?php foreach (['agenda', 'budget', 'evaluation'] as $section): ?><a href="#<?= $h($section) ?>"><?= $label($section) ?></a><?php endforeach; ?>
    </nav>
    <details class="lc-card lc-settings" <?= $formAction === 'updateCampaign' ? 'open' : '' ?>>
        <summary><?= $label('campaign_settings') ?></summary>
        <form method="post" action="<?= $h($url) ?>">
            <?php $form('updateCampaign', ['campaign' => $campaignId]);
            $details = $formAction === 'updateCampaign' ? $values : $campaign; ?>
            <div class="lc-grid"><?php $field('name', $details, 'text', 180, true); $field('organisation', $details, 'text', 180); ?></div>
            <?php $field('goal', $details, 'textarea', 4000); ?>
            <p><?= $label('currency') ?> · <strong><?= $h($currency) ?></strong></p>
            <button type="submit" class="btn btn-primary"><?= $label('save') ?></button>
        </form>
    </details>
    <section id="agenda" class="lc-section" aria-labelledby="agenda-title">
        <div class="lc-section-head"><h2 id="agenda-title"><?= $label('agenda') ?></h2>
            <a href="<?= $h($location(['campaign' => $campaignId], 'entry')) ?>"><?= $label('add_entry') ?></a>
        </div>
        <?php require __DIR__ . '/calendar.php'; ?>
        <?php if (!$entries): ?><p class="lc-card"><?= $label('agenda_empty') ?></p>
        <?php else: ?>
        <ol class="lc-agenda">
            <?php foreach ($entries as $item):
                $date = $item['kind'] === 'event' ? $item['start_date'] : $item['due_date'];
                $editingUrl = $location(['campaign' => $campaignId, 'edit' => (int) $item['id']], 'entry'); ?>
                <li class="lc-card lc-entry" id="entry-<?= (int) $item['id'] ?>">
                    <div><time datetime="<?= $h($date) ?>"><?= $h($dateLabel($date)) ?></time>
                        <?php if (!empty($item['event_time'])): ?><time datetime="<?= $h($item['event_time']) ?>"><?= $h($item['event_time']) ?></time><?php endif; ?>
                        <small><?= $label($item['kind']) ?></small></div>
                    <div><h3><?= $h($item['title']) ?></h3>
                        <p><?= $label($item['status']) ?><?php if (($item['owner_name'] ?? '') !== ''): ?> · <?= $h($item['owner_name']) ?><?php endif; ?></p>
                        <?php if (!empty($item['location'])): ?><small><?= $h($item['location']) ?></small><?php endif; ?>
                        <?php if (!empty($item['start_date']) && !empty($item['due_date']) && $item['start_date'] !== $item['due_date']): ?>
                            <small><?= $h($dateLabel($item['start_date'])) ?> – <?= $h($dateLabel($item['due_date'])) ?></small>
                        <?php endif; ?>
                        <?php if (($item['notes'] ?? '') !== ''): ?><p class="lc-text"><?= $h($item['notes']) ?></p><?php endif; ?>
                    </div>
                    <div class="lc-entry-cost">
                        <small><?= $label('planned_cost') ?> · <?= $h($money($item['planned_cost'])) ?></small>
                        <small><?= $label('actual_cost') ?> · <?= $item['actual_cost'] === null || $item['actual_cost'] === '' ? $label('no_cost') : $h($money($item['actual_cost'])) ?></small>
                        <a href="<?= $h($editingUrl) ?>"><?= $label('edit') ?><span class="lc-sr"> <?= $h($item['title']) ?></span></a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
        <article id="entry" class="lc-card lc-edit" aria-labelledby="entry-title">
            <h3 id="entry-title"><?= $label($editId ? 'edit_entry' : 'add_entry') ?></h3>
            <form method="post" action="<?= $h($url) ?>">
                <?php $form('saveEntry', ['campaign' => $campaignId, 'entry' => $editId]);
                if (!$editId) { $hidden('request_key', $requestKey('saveEntry')); } ?>
                <div class="lc-grid"><?php $select('kind', $entry, ['event', 'task']); $field('title', $entry, 'text', 180, true); ?></div>
                <div class="lc-grid"><?php $field('owner_name', $entry, 'text', 180); $select('status', $entry, ['planned', 'in_progress', 'done', 'cancelled']); ?></div>
                <p class="lc-hint"><?= $label('date_hint') ?></p>
                <div class="lc-grid"><?php $field('start_date', $entry, 'date'); $field('due_date', $entry, 'date'); ?></div>
                <div class="lc-grid"><?php $field('event_time', $entry, 'time'); $field('location', $entry, 'text', 180); ?></div>
                <div class="lc-grid"><?php $field('planned_cost', $entry, 'money'); $field('actual_cost', $entry, 'money'); ?></div>
                <p class="lc-hint"><?= $label('currency') ?> · <?= $h($currency) ?>. <?= $label('cost_hint') ?></p>
                <?php $field('notes', $entry, 'textarea', 4000); ?>
                <div class="lc-actions"><button type="submit" class="btn btn-primary"><?= $label('save') ?></button>
                    <?php if ($editId): ?><a href="<?= $h($location(['campaign' => $campaignId], 'agenda')) ?>"><?= $label('cancel_edit') ?></a><?php endif; ?>
                </div>
            </form>
            <?php if ($editId): ?>
            <details class="lc-danger"><summary><?= $label('remove') ?></summary><p><?= $label('remove_hint') ?></p>
                <form method="post" action="<?= $h($url) ?>">
                    <?php $form('removeEntry', ['campaign' => $campaignId, 'entry' => $editId]); ?>
                    <button class="btn" type="submit"><?= $label('confirm_remove') ?></button>
                </form>
            </details>
            <?php endif; ?>
        </article>
    </section>
    <section class="lc-section" id="budget" aria-labelledby="budget-title">
        <h2 id="budget-title"><?= $label('budget') ?></h2>
        <dl class="lc-totals">
        <?php foreach (['planned' => 'planned_total', 'actual' => 'actual_total', 'difference' => 'difference'] as $key => $title): ?>
            <div><dt><?= $label($title) ?></dt><dd><?= $key === 'difference' && $totals['unknown'] > 0 ? '—' : $h($money($totals[$key])) ?></dd></div>
        <?php endforeach; ?>
        </dl>
        <p class="lc-hint"><?= $label('unknown') ?> · <strong><?= (int) $totals['unknown'] ?></strong></p>
    </section>
    <section class="lc-section" id="evaluation" aria-labelledby="evaluation-title">
        <h2 id="evaluation-title"><?= $label('evaluation') ?></h2><p><?= $label('eval_hint') ?></p>
        <p class="lc-hint"><?= $label('eu_guide') ?> <a href="https://commission.europa.eu/law/law-making-process/better-regulation/better-regulation-guidelines-and-toolbox/better-regulation-toolbox_en" rel="external"><?= $label('toolbox') ?></a></p>
        <?php foreach (['ex_ante', 'mid_term', 'ex_post'] as $stage):
            $record = $stages[$stage] ?? [];
            $failed = ($values['stage'] ?? '') === $stage;
            $data = $failed && $formAction === 'saveStage' ? $values : $record;
            $linkedId = (int) ($record['survey_id'] ?? 0); ?>
            <details class="lc-card lc-stage" id="stage-<?= $h($stage) ?>" <?= $failed || ($openStage ?? '') === $stage ? 'open' : '' ?>>
                <summary><?= $label($stage) ?></summary>
                <p class="lc-guide"><?= $label('guide_' . $stage) ?></p>
                <form method="post" action="<?= $h($url) ?>">
                    <?php $form('saveStage', ['campaign' => $campaignId, 'stage' => $stage]);
                    $field('stage_date', $data, 'date');
                    $field('question', $data, 'textarea', 4000);
                    $field('indicator', $data, 'text', 4000); ?>
                    <div class="lc-grid"><?php $field('baseline', $data, 'text', 4000); $field('target', $data, 'text', 4000); ?></div>
                    <?php $field('source', $data, 'textarea', 4000); ?>
                    <fieldset class="lc-criteria"><legend><?= $label('criteria') ?></legend>
                        <p class="lc-hint"><?= $label('optional_criteria') ?></p>
                        <div><?php foreach ($criteria as $criterion): ?>
                            <label><input type="checkbox" name="criteria[]" value="<?= $h($criterion) ?>" <?= is_array($data['criteria'] ?? null) && in_array($criterion, $data['criteria'], true) ? 'checked' : '' ?>> <?= $label($criterion) ?></label>
                        <?php endforeach; ?></div>
                    </fieldset>
                    <div class="lc-grid"><?php $field('finding', $data, 'textarea', 4000); $field('decision', $data, 'textarea', 4000); ?></div>
                    <button class="btn btn-primary" type="submit"><?= $label('save_stage') ?></button>
                </form>
                <div class="lc-survey"><h3><?= $label('survey') ?></h3>
                    <?php if ($linkedId && isset($surveys[$linkedId])): ?>
                        <p><?= $label('linked') ?> · <?php if (!empty($surveyUrls[$linkedId])): ?><a href="<?= $h($surveyUrls[$linkedId]) ?>"><?= $h($surveys[$linkedId]) ?></a><?php else: ?><?= $h($surveys[$linkedId]) ?><?php endif; ?></p>
                    <?php elseif ($linkedId): ?><p><?= $label('restricted_link') ?></p>
                    <?php else: ?><p><?= $label('none') ?></p><?php endif; ?>
                    <?php if ($surveys): ?>
                    <form method="post" action="<?= $h($url) ?>">
                        <?php $form('linkSurvey', ['campaign' => $campaignId, 'stage' => $stage]); ?>
                        <label class="lc-field"><span><?= $label('select_survey') ?></span>
                            <select class="select" name="survey_id" required>
                                <option value=""><?= $label('select_survey') ?></option>
                                <?php foreach ($surveys as $sid => $surveyName): ?>
                                    <option value="<?= (int) $sid ?>" <?= $linkedId === (int) $sid ? 'selected' : '' ?>><?= $h($surveyName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit" class="btn"><?= $label($linkedId ? 'change_link' : 'link_survey') ?></button>
                    </form>
                    <?php else: ?><p class="lc-hint"><?= $label('no_surveys') ?></p><?php endif; ?>
                    <?php if ($linkedId): ?>
                    <form method="post" action="<?= $h($url) ?>">
                        <?php $form('linkSurvey', ['campaign' => $campaignId, 'stage' => $stage, 'survey_id' => '']); ?>
                        <button class="btn" type="submit"><?= $label('detach') ?></button>
                    </form>
                    <?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</main>
</body>
</html>
