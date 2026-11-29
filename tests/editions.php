<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the Yii bootstrap from a LimeSurvey installation.\n");
    exit(2);
}
require $argv[1];
foreach (['PlannerStore', 'PlannerController', 'CampaignRegister', 'CampaignReport', 'CampaignEditions'] as $class) {
    require __DIR__ . '/../LimeControlCampaigns/src/' . $class . '.php';
}

// The native survey permission and aggregation paths have separate database and browser tests.
class LccSurveyIndicator
{
    public static $readable = [101 => 40, 102 => 50, 103 => 55];
    public static function calculate($uid, $sid, $rule)
    {
        if (!$sid || !isset(self::$readable[$sid])) {
            return ['state' => $sid ? 'forbidden' : 'unlinked', 'numerator' => null, 'denominator' => null,
                'missing' => null, 'unknown' => null];
        }
        return ['state' => 'ok', 'numerator' => self::$readable[$sid], 'denominator' => 100,
            'missing' => 0, 'unknown' => 0, 'source_id' => $sid];
    }
}

function check($expected, $actual)
{
    if ($expected !== $actual) {
        throw new RuntimeException(var_export([$expected, $actual], true));
    }
}
function rejects($class, $reason, callable $operation)
{
    try { $operation(); } catch (Throwable $error) {
        check($class, get_class($error));
        if ($reason !== null) { check($reason, $error->getMessage()); }
        return;
    }
    throw new RuntimeException('Expected ' . $class);
}

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'ls_';
$planner = new LccPlannerStore($db);
$planner->install();
$uid = 5;
$old = $planner->createCampaign($uid, ['name' => '2028', 'goal' => 'Visits', 'organisation' => 'Library', 'currency' => 'EUR']);
$eid = $planner->saveEntry($uid, $old, 0, ['kind' => 'event', 'title' => 'Meet', 'location' => 'Square', 'owner_name' => 'Sam',
    'start_date' => '2028-02-28', 'due_date' => '2028-02-29', 'event_time' => '12:30', 'planned_cost' => '123.50',
    'actual_cost' => '22.50', 'status' => 'done', 'notes' => 'Actual headcount 74']);
$planner->saveEntry($uid, $old, 0, ['kind' => 'task', 'title' => 'Call', 'due_date' => '2028-03-03', 'status' => 'cancelled']);
$card = ['stage_date' => '2028-02-22', 'criteria' => ['efficiency'], 'question' => 'Usage?', 'indicator' => 'Visits',
    'target' => '5', 'baseline' => '2', 'source' => 'Last survey', 'finding' => '2.3', 'decision' => 'Outreach'];
$planner->saveStage($uid, $old, 'ex_ante', $card);
$planner->saveStage($uid, $old, 'ex_post', ['stage_date' => '2028-03-20']);
$planner->linkSurvey($uid, $old, 'ex_ante', 101);
$planner->linkSurvey($uid, $old, 'ex_post', 102);

$editions = new LccCampaignEditions($db);
$editions->install();
$editions->install();
$report = new LccCampaignReport($db);
$rule = ['name' => 'Awareness', 'q1' => 'OPEN', 'a1' => 'Y'] + LccCampaignReport::EMPTY_RULE;
$report->saveDefinition($uid, $old, $rule, 0);
$register = new LccCampaignRegister($db);
$header = "site_id,week_start,period,days_open,service_uses,notes\n";
$register->import($uid, $old, $register->parse($header . "001,2028-03-06,ex_post,2,4,\n"));
check(null, $editions->comparison($uid, $old));
check([], $editions->following($uid, $old));

$form = ['name' => '2029', 'start_date' => '2029-02-22', 'request_key' => str_repeat('a', 32)];
$new = $editions->repeat($uid, $old, $form);
check($old, (int) $editions->previous($uid, $new)['id']);
check([$new], array_map('intval', array_column($editions->following($uid, $old), 'id')));
check('2029', $planner->campaign($uid, $new)['name']);
check('Library', $planner->campaign($uid, $new)['organisation']);
check('Visits', $planner->campaign($uid, $new)['goal']);
check('EUR', $planner->campaign($uid, $new)['currency']);
check($rule, array_intersect_key($report->definition($uid, $new), $rule));
[$event, $task] = $planner->entries($uid, $new);
check(['Meet', 'Sam', 'Square', '12:30', '2029-02-28', '2029-03-01', '123.50', null, 'planned', ''],
    array_map(fn($field) => $event[$field], ['title','owner_name','location','event_time','start_date','due_date','planned_cost','actual_cost','status','notes']));
check('2029-03-04', $task['due_date']);
check('planned', $task['status']);
$baseline = $planner->stages($uid, $new)['ex_ante'];
check(['efficiency'], $baseline['criteria']);
foreach (['question','indicator','target'] as $field) { check($card[$field], $baseline[$field]); }
foreach (['baseline','finding','decision','source'] as $field) { check('', $baseline[$field]); }
check(null, $baseline['survey_id']);
check('2029-02-22', $baseline['stage_date']);
check(0, $register->summary($uid, $new)['ex_post']['rows']);
check('22.50', $planner->entries($uid, $old)[0]['actual_cost']);
check(101, (int) $planner->stages($uid, $old)['ex_ante']['survey_id']);
check('Outreach', $planner->stages($uid, $old)['ex_ante']['decision']);
check('Awareness', $editions->comparison($uid, $new)['current_metric']);
check(null, $editions->comparison($uid, $new)['stages']['ex_post']['survey_delta']);
check(null, $editions->comparison($uid, $new)['stages']['ex_post']['register_delta']);
check(2, $editions->comparison($uid, $new)['current_total']['unknown']);

$register->import($uid, $new, $register->parse($header . "001,2029-03-05,ex_post,2,7,\n"));
$planner->linkSurvey($uid, $new, 'ex_post', 103);
$view = $editions->comparison($uid, $new);
check(true, $view['same_rule']);
check(5.0, (float) $view['stages']['ex_post']['survey_delta']);
check(1.5, $view['stages']['ex_post']['register_delta']);
check(false, $view['stages']['mid_term']['previous']['dated']);
$register->import($uid, $new, $register->parse($header . "002,2029-03-05,ex_post,,3,\n"));
check('partial', $editions->comparison($uid, $new)['stages']['ex_post']['current']['register']['state']);
check(null, $editions->comparison($uid, $new)['stages']['ex_post']['register_delta']);

$report->saveDefinition($uid, $new, ['name' => 'Local label'] + $rule, 1);
check(true, $editions->comparison($uid, $new)['same_rule']);
$report->saveDefinition($uid, $new, ['a1' => 'N'] + $rule, 2);
check(false, $editions->comparison($uid, $new)['same_rule']);
check(null, $editions->comparison($uid, $new)['stages']['ex_post']['survey_delta']);
$report->saveDefinition($uid, $new, $rule, 3);
$planner->linkSurvey($uid, $new, 'ex_post', 101);
check(true, $editions->comparison($uid, $new)['stages']['ex_post']['survey_reused']);
check(null, $editions->comparison($uid, $new)['stages']['ex_post']['survey_delta']);
$planner->linkSurvey($uid, $old, 'mid_term', 101);
$view = $editions->comparison($uid, $new);
check('reused', $view['stages']['ex_ante']['previous']['survey']['state']);
check(true, $view['stages']['ex_post']['survey_reused']);
check(null, $view['stages']['ex_post']['survey_delta']);
unset(LccSurveyIndicator::$readable[101]);
$view = $editions->comparison($uid, $new);
check(false, $view['stages']['ex_post']['survey_reused']);
check('forbidden', $view['stages']['ex_post']['current']['survey']['state']);
check(null, $view['stages']['ex_post']['survey_delta']);
check(false, isset($view['stages']['ex_post']['current']['survey']['source_id']));

$planner->removeEntry($uid, $old, $eid);
check($new, $editions->repeat($uid, $old, $form));
check(2, count($planner->entries($uid, $new)));
rejects(InvalidArgumentException::class, 'request_key', fn() => $editions->repeat($uid, $old, ['name' => 'Other'] + $form));
rejects(InvalidArgumentException::class, 'request_key', fn() => $editions->repeat($uid, $new, $form));
rejects(OutOfBoundsException::class, 'campaign', fn() => $editions->repeat(8, $old, $form));
rejects(OutOfBoundsException::class, 'campaign', fn() => $editions->comparison(8, $new));
rejects(OutOfBoundsException::class, 'campaign', fn() => $editions->following(8, $old));
rejects(InvalidArgumentException::class, 'start_date', fn() => $editions->repeat($uid, $old, ['start_date' => '2029-02-29'] + $form));
rejects(InvalidArgumentException::class, 'name', fn() => $editions->repeat($uid, $old, ['name' => '  '] + $form));
$next = $editions->repeat($uid, $new, ['name' => 'Next', 'request_key' => str_repeat('b', 32)]);
check('2029-02-28', $planner->entries($uid, $next)[0]['start_date']);
check($new, (int) $editions->previous($uid, $next)['id']);
check('unlinked', $editions->comparison($uid, $next)['stages']['ex_post']['current']['survey']['state']);

$empty = $planner->createCampaign($uid, ['name' => 'No dates yet']);
rejects(InvalidArgumentException::class, 'edition_no_dates',
    fn() => $editions->repeat($uid, $empty, ['request_key' => str_repeat('c', 32)] + $form));
$count = count($planner->campaigns($uid));
rejects(InvalidArgumentException::class, 'start_date',
    fn() => $editions->repeat($uid, $new, ['request_key' => str_repeat('d', 32), 'start_date' => '9999-12-30'] + $form));
check($count, count($planner->campaigns($uid)));
$db->createCommand("CREATE TRIGGER deny_link BEFORE INSERT ON ls_lcc_edition BEGIN SELECT RAISE(ABORT,'synthetic edition link failure'); END;")->execute();
rejects(CDbException::class, null, fn() => $editions->repeat($uid, $new, ['request_key' => str_repeat('e', 32)] + $form));
check($count, count($planner->campaigns($uid)));
check(1, count($editions->following($uid, $new)));

echo "PASS edition upgrade, shifted and retained calendars, reset results, independent live indicators, incomplete data, permissions, lineage, idempotency and atomic rollback.\n";
