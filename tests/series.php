<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the Yii bootstrap from a LimeSurvey installation.\n");
    exit(2);
}
require $argv[1];
foreach (['PlannerStore', 'PlannerController', 'CampaignRegister', 'CampaignReport', 'CampaignEditions', 'CampaignSeries'] as $class) {
    require __DIR__ . '/../LimeControlCampaigns/src/' . $class . '.php';
}

// Native permission and response aggregation are covered by tests/survey-indicator.php and the CE integration suite.
class LccSurveyIndicator
{
    public static $answers = [];
    public static $calls = [];

    public static function calculate($uid, $sid, array $rule)
    {
        self::$calls[] = $sid;
        $counts = self::$answers[$sid] ?? null;
        return ['state' => $counts === null ? ($sid ? 'forbidden' : 'unlinked') : 'ok',
            'numerator' => $counts[0] ?? null, 'denominator' => $counts[1] ?? null, 'unknown' => null, 'missing' => null];
    }
}

function same($expected, $actual)
{
    if ($expected !== $actual) {
        throw new RuntimeException(var_export([$expected, $actual], true));
    }
}
function denied(callable $operation, $type = OutOfBoundsException::class)
{
    try { $operation(); } catch (Throwable $error) {
        same($type, get_class($error));
        return;
    }
    throw new RuntimeException('Expected access or input rejection');
}
function cell(array $series, $cid, $stage, $metric)
{
    foreach ($series['rows'] as $row) {
        if ($row['id'] === $cid && $row['stage'] === $stage && $row['metric'] === $metric) {
            return [$row['value'], $row['state'], $row['delta'], $row['delta_state'], $row['previous_year']];
        }
    }
    throw new RuntimeException("Missing $cid $stage $metric");
}

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'ls_';
$uid = 7;
$planner = new LccPlannerStore($db);
$planner->install();
$editions = new LccCampaignEditions($db);
$editions->install();
$series = new LccCampaignSeries($db);
$reports = new LccCampaignReport($db);
$register = new LccCampaignRegister($db);
$rule = ['name' => 'Knows the centre', 'q1' => 'OPEN', 'a1' => 'Y'] + LccCampaignReport::EMPTY_RULE;
$other = $planner->createCampaign(11, ['name' => 'Same name']);
$unrelated = $planner->createCampaign($uid, ['name' => 'Same name']);
$root = $planner->createCampaign($uid, ['name' => 'Same name', 'currency' => 'EUR']);
$undated = $editions->repeat($uid, $root, ['name' => '2001', 'request_key' => str_repeat('a', 32)]);
$planner->saveStage($uid, $root, 'ex_ante', ['stage_date' => '2026-04-10']);
$planner->saveStage($uid, $root, 'ex_post', ['stage_date' => '2026-12-10']);
$entry = ['kind' => 'event', 'title' => 'Awareness day', 'start_date' => '2026-02-01', 'planned_cost' => '10.08'];
$planner->saveEntry($uid, $root, 0, $entry);
$reports->saveDefinition($uid, $root, $rule, 0);
$repeat = function ($from, $year) use ($uid, $editions) {
    return $editions->repeat($uid, $from, ['name' => 'Same name', 'start_date' => "$year-02-01", 'request_key' => bin2hex(random_bytes(16))]);
};
$y25 = $repeat($root, 2025);
$y27 = $repeat($y25, 2027);
$y24 = $repeat($root, 2024);
$y30 = $repeat($root, 2030);
// A backend must not connect campaigns through an edge pointing at a campaign belonging to another owner.
$db->createCommand()->insert(LccCampaignEditions::TABLE, ['campaign_id' => $other, 'source_id' => $root, 'owner_uid' => 11,
    'request_key' => str_repeat('f', 32), 'request_digest' => str_repeat('0', 64)]);
foreach ([$y24 => [2024, 45, 4, '11.00'], $y25 => [2025, 50, 5, '9.90'], $root => [2026, 55, 8, '0.00'], $y27 => [2027, 60, 9, null]] as $id => [$year, $pct, $uses, $cost]) {
    LccSurveyIndicator::$answers[$year] = [$pct, 100];
    $planner->linkSurvey($uid, $id, 'ex_post', $year);
    $monday = (new DateTimeImmutable("first Monday of December $year"))->format('Y-m-d');
    $register->import($uid, $id, $register->parse("site_id,week_start,period,days_open,service_uses,notes\nA,$monday,ex_post,2,$uses,\n"));
    $saved = $planner->entries($uid, $id)[0];
    $planner->saveEntry($uid, $id, $saved['id'], ['actual_cost' => $cost, 'planned_cost' => $year === 2024 ? '10.10' : '10.08'] + $saved);
}
$data = $series->build($uid, $y25);
same([$y24, $y25, $root, $y27, $y30, $undated], array_column($data['editions'], 'id'));
same([2024, 2025, 2026, 2027, 2030, null], array_column($data['family'], 'year'));
same(84, count($data['rows']));
same([45, 'ok', null, 'first', null], cell($data, $y24, 'ex_post', 'survey'));
same([55, 'ok', 5, 'ok', 2025], cell($data, $root, 'ex_post', 'survey'));
same([4, 'ok', 1.5, 'ok', 2025], cell($data, $root, 'ex_post', 'register'));
same(['10.08', 'ok', '-0.02', 'ok', 2024], cell($data, $y25, 'ex_ante', 'planned'));
same(['0.00', 'ok', '-9.90', 'ok', 2025], cell($data, $root, 'total', 'actual'));
same([null, 'pending', null, 'unavailable', 2026], cell($data, $y27, 'total', 'actual'));
same([null, 'no_period', null, 'unavailable', 2025], cell($data, $root, 'mid_term', 'actual'));
same([null, 'unlinked', null, 'year_gap', null], cell($data, $y30, 'ex_post', 'survey'));
same([null, 'unlinked', null, 'undated', null], cell($data, $undated, 'ex_post', 'survey'));

$parallel = $repeat($root, 2025);
$data = $series->build($uid, $root);
same([50, 'ok', null, 'ambiguous_year', null], cell($data, $y25, 'ex_post', 'survey'));
same([55, 'ok', null, 'ambiguous_year', null], cell($data, $root, 'ex_post', 'survey'));
$subset = [$y27, $y25, (string) $root, $root];
LccSurveyIndicator::$calls = [];
$data = $series->build($uid, $y24, $subset);
same([$y25, $root, $y27], array_column($data['editions'], 'id'));
same(false, in_array(2024, LccSurveyIndicator::$calls, true));
same([55, 'ok', 5, 'ok', 2025], cell($data, $root, 'ex_post', 'survey'));
same([], $series->build($uid, $root, [])['rows']);
same([$unrelated], array_column($series->build($uid, $unrelated)['editions'], 'id'));
denied(fn() => $series->build($uid, $other));
denied(fn() => $series->build($uid, $root, [$other]));
denied(fn() => $series->build($uid, $root, [$unrelated]));
denied(fn() => $series->build($uid, $root, [999]));
denied(fn() => $series->build($uid, $root, [[1]]), InvalidArgumentException::class);
same([$other], array_column($series->build(11, $other)['editions'], 'id'));

// Changing only the presentation label preserves the comparison. Different operative rules suppress it.
$reports->saveDefinition($uid, $root, ['name' => 'Now aware'] + $rule, 1);
same([55, 'ok', 5, 'ok', 2025], cell($series->build($uid, $root, $subset), $root, 'ex_post', 'survey'));
$reports->saveDefinition($uid, $root, ['a1' => 'N'] + $rule, 2);
same([55, 'ok', null, 'rule_changed', 2025], cell($series->build($uid, $root, $subset), $root, 'ex_post', 'survey'));
$reports->saveDefinition($uid, $root, $rule, 3);
$planner->linkSurvey($uid, $y27, 'mid_term', 2025);
same([55, 'ok', null, 'survey_reused', 2025], cell($series->build($uid, $root, $subset), $root, 'ex_post', 'survey'));
unset(LccSurveyIndicator::$answers[2025]);
$data = $series->build($uid, $root, $subset);
same([null, 'forbidden', null, 'first', null], cell($data, $y25, 'ex_post', 'survey'));
same([55, 'ok', null, 'unavailable', 2025], cell($data, $root, 'ex_post', 'survey'));
LccSurveyIndicator::$answers[2026] = [0, 0];
same([null, 'no_sample', null, 'unavailable', 2025], cell($series->build($uid, $root, $subset), $root, 'ex_post', 'survey'));

$register->import($uid, $root, $register->parse("site_id,week_start,period,days_open,service_uses,notes\nB,2026-12-07,ex_post,,3,\n"));
$data = $series->build($uid, $root, $subset);
same('partial', cell($data, $root, 'ex_post', 'register')[1]);
same(null, cell($data, $root, 'ex_post', 'register')[2]);
$db->createCommand()->update(LccPlannerStore::CAMPAIGN, ['currency' => 'GBP'], 'id=:id', [':id' => $root]);
$data = $series->build($uid, $root, $subset);
same(['0.00', 'ok', null, 'currency_mismatch', 2025], cell($data, $root, 'total', 'actual'));
// An entry after the last stage still belongs in campaign totals; unknown expense is not a zero settlement.
$planner->saveEntry($uid, $root, 0, ['kind' => 'task', 'title' => 'Invoice', 'due_date' => '2026-12-31', 'planned_cost' => '0.12']);
$data = $series->build($uid, $root, $subset);
same(['10.20', 'ok', null, 'currency_mismatch', 2025], cell($data, $root, 'total', 'planned'));
same(['0.00', 'partial', null, 'unavailable', 2025], cell($data, $root, 'total', 'actual'));

// A campaign spanning New Year is labelled by its first plan date, including the start of a task before its due date.
$planner->saveEntry($uid, $undated, 0, ['kind' => 'task', 'title' => 'Prepare', 'start_date' => '2020-12-31', 'due_date' => '2021-01-03']);
same(2020, $series->build($uid, $root, [$undated])['editions'][0]['year']);
echo "PASS annual series ownership, selection, branches, dates, gaps, conditions, precise costs and independent indicators.\n";
