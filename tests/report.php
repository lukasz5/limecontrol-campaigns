<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the Yii bootstrap from a LimeSurvey installation.\n");
    exit(2);
}
require $argv[1];
foreach (['PlannerStore','PlannerController','CampaignRegister','CampaignReport','SurveyIndicator'] as $class) {
    require __DIR__ . '/../LimeControlCampaigns/src/' . $class . '.php';
}

function check($expected, $actual)
{
    if ($expected !== $actual) {
        throw new RuntimeException(var_export([$expected, $actual], true));
    }
}
function fails($class, $message, callable $run)
{
    try { $run(); } catch (Throwable $error) {
        check($class, get_class($error));
        check($message, $error->getMessage());
        return;
    }
    throw new RuntimeException('Expected ' . $class);
}

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'ls_';
$planner = new LccPlannerStore($db);
$planner->install();
$cid = $planner->createCampaign(10, ['name'=>'Service']);
$planner->saveEntry(10, $cid, 0, ['kind'=>'event','title'=>'Two-day event','start_date'=>'2026-08-30','due_date'=>'2026-08-31','planned_cost'=>'70','actual_cost'=>'50.20']);
$planner->saveEntry(10, $cid, 0, ['kind'=>'task','title'=>'Unsettled task','start_date'=>'2026-08-29','due_date'=>'2026-08-31','planned_cost'=>'30']);
$planner->saveEntry(10, $cid, 0, ['kind'=>'event','title'=>'Later event','start_date'=>'2026-10-01','actual_cost'=>'0']);
$report = new LccCampaignReport($db);
$report->install();
$report->install();
$rule = ['name'=>'Address and hours', 'q1'=>'PLACE','a1'=>'A2','q2'=>'HOURS','a2'=>'H3','filter_q'=>'ELIG','filter_a'=>'Y','dk'=>'DK'];
$report->saveDefinition(10, $cid, $rule, 0);
$report->saveDefinition(10, $cid, $rule, 0);
check(1, $report->definition(10,$cid)['revision']);
$revised = ['a1'=>'A1'] + $rule;
$report->saveDefinition(10,$cid,$revised,1);
fails(InvalidArgumentException::class,'stale_rule',function () use ($report,$cid,$rule) {$report->saveDefinition(10,$cid,$rule,1);});
fails(InvalidArgumentException::class,'bad_rule',function () use ($report,$cid,$rule) {$report->saveDefinition(10,$cid,['filter_q'=>'PLACE']+$rule,2);});
fails(OutOfBoundsException::class,'campaign',function () use ($report,$cid) {$report->definition(55,$cid);});
$report->saveDefinition(10,$cid,$rule,2);
check(3, $report->definition(10,$cid)['revision']);
$planner->saveStage(10,$cid,'ex_ante',['stage_date'=>'2026-08-30']);
$planner->saveStage(10,$cid,'ex_post',['stage_date'=>'2026-09-30']);
$register = new LccCampaignRegister($db);
$rows = $register->parse(file_get_contents(__DIR__.'/../examples/pl/elektroodpady/rejestr-przyklad.csv'));
$register->import(10,$cid,$rows);
$view = $report->build(10,$cid);
check(true,$view['datesValid']);
check('unlinked',$view['stages']['mid_term']['survey']['state']);
check('empty',$view['stages']['mid_term']['register']['state']);
check(null,$view['stages']['mid_term']['register']['value']);
check('2026-08-31',$view['stages']['ex_post']['from']);
check('50.20',$view['stages']['ex_ante']['budget']['actual']);
check(1,$view['stages']['ex_post']['budget']['unknown']);
check('Later event',$view['unassigned'][0]['title']);
check(0.6,round($view['stages']['ex_post']['register']['delta'],2));
$planner->saveStage(10,$cid,'mid_term',['stage_date'=>'2026-08-30']);
$view = $report->build(10,$cid);
check(false,$view['datesValid']);
check(3,count($view['unassigned']));
check($view['budget'],$view['outsideBudget']);
echo "PASS versioned rule, upgrade, ownership, optional stage cutoffs, grouped costs and baseline change.\n";
