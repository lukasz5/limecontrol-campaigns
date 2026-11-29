<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the Yii bootstrap from LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlCampaigns/src/PlannerStore.php';
require __DIR__ . '/../LimeControlCampaigns/src/CampaignRegister.php';

function eqReg($expected, $actual)
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
function rejectsReg($exception, $message, callable $operation)
{
    try {
        $operation();
    } catch (Throwable $e) {
        if ($e instanceof $exception && ($message === null || $e->getMessage() === $message)) {
            return;
        }
        throw $e;
    }
    throw new RuntimeException('Expected ' . $exception . ' ' . $message);
}
$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'lcc_test_';
$plans = new LccPlannerStore($db);
$plans->install();
$register = new LccCampaignRegister($db);
$register->install();
$register->install();

foreach (['pl/elektroodpady/rejestr-przyklad.csv', 'en/e-waste/log-example.csv',
    'de/elektroaltgeraete/register-beispiel.csv'] as $example) {
    $cid = $plans->createCampaign(4, ['name' => $example]);
    $rows = $register->parse(file_get_contents(__DIR__ . '/../examples/' . $example));
    $preview = $register->preview(4, $cid, $rows);
    eqReg(9, $preview['new']);
    eqReg(0, $register->summary(4, $cid)['ex_ante']['rows']);
    $applied = $register->import(4, $cid, $rows, $preview['signature']);
    eqReg($preview, $applied);
    eqReg(9, $register->import(4, $cid, $rows, $preview['signature'])['same']);
    $summary = $register->summary(4, $cid);
    eqReg(24, $summary['ex_ante']['numerator']);
    eqReg(12, $summary['ex_ante']['denominator']);
    eqReg(2.6, $summary['ex_post']['rate']);
    eqReg('2026-08-30', $summary['ex_ante']['last']);
    eqReg('2026-09-07', $summary['ex_post']['first']);
    eqReg('2026-10-11', $summary['ex_post']['last']);
    eqReg(null, $summary['mid_term']['rate']);
}

$header = "site_id,week_start,period,days_open,service_uses,notes\n";
$csv = $header . "HALL,2026-08-31,mid_term,2,6,\"Event, with two\nlines and \"\"quotes\"\"\"\n"
    . "SITE,2026-08-31,during,7,,No count\nHall,2026-08-31,mid-term,,2,Unknown days\n"
    . "hall,2026-08-31,w_trakcie,0,0,Closed\n";
$cid = $plans->createCampaign(7, ['name' => 'Completeness']);
$rows = $register->parse($csv);
eqReg("Event, with two\nlines and \"quotes\"", $rows[0]['notes']);
eqReg(4, $register->import(7, $cid, $rows)['new']);
$summary = $register->summary(7, $cid)['mid_term'];
eqReg(2, $summary['incomplete']);
eqReg(6, $summary['numerator']);
eqReg(2, $summary['denominator']);
eqReg(4, $summary['rows']);
eqReg(3, (int) $summary['rate']);
foreach ([
    function () use ($register,$cid,$rows) { $register->import(5, $cid, $rows); },
    function () use ($register,$cid,$rows) { $register->preview(5, $cid, $rows); },
    function () use ($register,$cid) { $register->summary(5, $cid); },
] as $action) {
    rejectsReg(OutOfBoundsException::class, 'campaign', $action);
}

$correction = $rows;
$correction[0]['service_uses'] = 8;
$correction[0]['stage'] = 'ex_post';
$pre = $register->preview(7, $cid, $correction);
eqReg(['changed', 'same', 'same', 'same'], $pre['changes']);
$otherEdit = $rows[0];
$otherEdit['notes'] = 'Revised evidence';
$register->import(7, $cid, [$otherEdit]);
rejectsReg(InvalidArgumentException::class, 'csv_stale', function () use ($register, $cid, $correction, $pre) {
    $register->import(7, $cid, $correction, $pre['signature']);
});
$register->import(7, $cid, $correction, $register->preview(7, $cid, $correction)['signature']);
$summary = $register->summary(7, $cid);
eqReg(4, (int) $summary['ex_post']['rate']);
eqReg(null, $summary['mid_term']['rate']); // a known closure plus incomplete rows
eqReg(3, $summary['mid_term']['rows']);
$validLine = "X,2026-08-31,mid_term,3,4,note";
foreach ([
    [$header, 'csv_empty'], ["unrecognised,header\n", 'csv_header'],
    [$header . $validLine . "\n" . $validLine, 'csv_duplicate:3'],
    [$header . "X,2026-08-31,ex_ante,0,1,n", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,8,2,n", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,1,2.2,n", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,1,-1,n", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,7,1000000000,n", 'csv_row:2'],
    [$header . "X,2026-08-32,mid_term,1,2,n", 'csv_row:2'],
    [$header . "X,2026-09-01,mid_term,1,2,n", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,1,2,\"bad\nquote", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,1,2,bad\"quote", 'csv_row:2'],
    [$header . "X,2026-08-31,mid_term,1,2,\xFF", 'csv_encoding'],
    [$header . str_repeat('X', LccCampaignRegister::MAX_BYTES), 'csv_size'],
    [$header . str_repeat("$validLine\n", LccCampaignRegister::MAX_ROWS + 1), 'csv_limit'],
] as [$input, $expected]) {
    rejectsReg(InvalidArgumentException::class, $expected, function () use ($register, $input) { $register->parse($input); });
}

$db->createCommand("CREATE TRIGGER stop_register BEFORE INSERT ON lcc_test_lcc_register WHEN NEW.site_id='FAIL'
    BEGIN SELECT RAISE(ABORT, 'synthetic'); END")->execute();
$batch = $register->parse($header . "OK,2026-08-31,ex_ante,1,2,n\nFAIL,2026-08-31,ex_ante,1,2,n\n");
rejectsReg(CDbException::class, null, function () use ($register, $cid, $batch) { $register->import(7, $cid, $batch); });
eqReg(2, $register->preview(7, $cid, $batch)['new']);
echo "PASS three pilot CSVs, phase corrections, stale previews, concurrent edit protection, validation, isolation and rollback\n";
