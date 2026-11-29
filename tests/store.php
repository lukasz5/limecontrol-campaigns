<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Run: php tests/store.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the path to the Yii bootstrap supplied with LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlCampaigns/src/PlannerStore.php';

function same($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' (' . var_export($actual, true) . ')');
    }
}

function rejects($exception, callable $operation)
{
    try {
        $operation();
    } catch (Throwable $error) {
        if (!$error instanceof $exception) {
            throw $error;
        }
        return;
    }
    throw new RuntimeException('Expected ' . $exception);
}

$db = new CDbConnection('sqlite::memory:');
$db->tablePrefix = 'site_';
$db->active = true;
$store = new LccPlannerStore($db);
$store->install();
$store->install();

$owner = 5;
$other = 6;
$campaign = ['name' => 'Zbiórka', 'currency' => 'EUR', 'request_key' => str_repeat('a', 32)];
$id = $store->createCampaign($owner, $campaign);
same($id, $store->createCampaign($owner, $campaign), 'Repeated creation');
$foreign = $store->createCampaign($other, $campaign);
same(1, count($store->campaigns($owner)), 'Owner sees only their campaign');
same(null, $store->campaign($other, $id), 'Other owner cannot read campaign');
same(['ex_ante', 'mid_term', 'ex_post'], array_keys($store->stages($owner, $id)), 'Stages exist without surveys');
same(null, $store->stages($owner, $id)['ex_ante']['survey_id'], 'No survey needed');
rejects(InvalidArgumentException::class, function () use ($store, $owner, $campaign) {
    $store->createCampaign($owner, array_merge($campaign, ['name' => 'A different request']));
});
rejects(InvalidArgumentException::class, function () use ($store, $owner, $id) {
    $store->updateCampaign($owner, $id, ['name' => 'New name', 'currency' => 'PLN']);
});
$store->updateCampaign($owner, $id, ['name' => 'Kampania', 'organisation' => 'Miasto', 'goal' => 'Wiedza']);
same('Kampania', $store->campaign($owner, $id)['name'], 'Update details');
same('EUR', $store->campaign($owner, $id)['currency'], 'Currency survives updates');
same($id, $store->createCampaign($owner, $campaign), 'Original submission still idempotent after edit');
$event = ['kind' => 'event', 'start_date' => '2028-02-29', 'event_time' => '09:15', 'location' => 'Stary Rynek 2', 'title' => 'Dyżur', 'planned_cost' => '29,01',
    'request_key' => str_repeat('b', 32)];
$eid = $store->saveEntry($owner, $id, 0, $event);
same($eid, $store->saveEntry($owner, $id, 0, $event), 'Repeated event');
$otherEvent = $store->saveEntry($other, $foreign, 0, $event);
$task = ['kind' => 'task', 'due_date' => '2028-02-20', 'title' => 'Przygotować materiały', 'owner_name' => 'Anna',
    'status' => 'in_progress', 'planned_cost' => '0', 'actual_cost' => '0.00'];
$tid = $store->saveEntry($owner, $id, 0, $task);
$entries = $store->entries($owner, $id);
same([$tid, $eid], array_map('intval', array_column($entries, 'id')), 'Calendar order combines task deadlines with event starts');
same(null, $entries[1]['actual_cost'], 'Unknown spending');
same('0.00', $entries[0]['actual_cost'], 'Actual zero stays zero');
same('29.01', $entries[1]['planned_cost'], 'Integer cents roundtrip');
same('09:15', $entries[1]['event_time'], 'Local event time');
same('Stary Rynek 2', $entries[1]['location'], 'Event location');
$agendaTask = $store->saveEntry($owner, $id, 0, array_merge($task, ['start_date' => '2028-02-01', 'due_date' => '2028-03-01']));
$earlyEvent = $store->saveEntry($owner, $id, 0, array_merge($event, ['request_key' => str_repeat('c', 32), 'event_time' => '08:30']));
same([$tid, $earlyEvent, $eid, $agendaTask], array_map('intval', array_column($store->entries($owner, $id), 'id')), 'Agenda uses task deadline then event time');
$store->removeEntry($owner, $id, $earlyEvent);
$store->removeEntry($owner, $id, $agendaTask);
$store->saveEntry($owner, $id, $eid, array_merge($event, ['actual_cost' => '28.1']));
same('28.10', $store->entries($owner, $id)[1]['actual_cost'], 'Record actual cost');
same($eid, $store->saveEntry($owner, $id, 0, $event), 'Repeated form preserves edited budget');
same(2, count($store->entries($owner, $id)), 'No duplicate budget items');
rejects(InvalidArgumentException::class, function () use ($store, $owner, $id, $event) {
    $store->saveEntry($owner, $id, 0, array_merge($event, ['planned_cost' => '30']));
});
foreach ([
    ['due_date' => '2028-01-01'], ['start_date' => '2027-02-29'], ['start_date' => '2028-02-01T12:00'], ['event_time' => '24:00'], ['event_time' => '12:60'],
    ['planned_cost' => '-0.01'], ['planned_cost' => '0.001'], ['planned_cost' => '12e5'],
    ['planned_cost' => '1000000000.00'], ['status' => 'other'],
] as $changes) {
    rejects(InvalidArgumentException::class, function () use ($store, $owner, $id, $eid, $event, $changes) {
        $store->saveEntry($owner, $id, $eid, array_merge($event, $changes));
    });
}
rejects(InvalidArgumentException::class, function () use ($store, $owner, $id) {
    $store->saveEntry($owner, $id, 0, ['kind' => 'task', 'title' => 'Missing deadline']);
});
foreach ([
    function () use ($store, $other, $id) { $store->entries($other, $id); },
    function () use ($store, $other, $id) { $store->stages($other, $id); },
    function () use ($store, $owner, $id, $otherEvent, $event) { $store->saveEntry($owner, $id, $otherEvent, $event); },
    function () use ($store, $owner, $id, $otherEvent) { $store->removeEntry($owner, $id, $otherEvent); },
    function () use ($store, $other, $id) { $store->linkSurvey($other, $id, 'mid_term', 789); },
    function () use ($store, $other, $id) { $store->saveStage($other, $id, 'ex_ante', []); },
] as $operation) {
    rejects(OutOfBoundsException::class, $operation);
}

$stage = ['question' => 'Czy punkt jest znany?', 'stage_date' => '2028-03-01', 'indicator' => 'Odsetek odpowiedzi',
    'baseline' => '42%', 'target' => '60%', 'source' => 'Ankieta', 'criteria' => ['relevance', 'effectiveness', 'relevance']];
$store->linkSurvey($owner, $id, 'ex_ante', 777);
$store->saveStage($owner, $id, 'ex_ante', $stage);
$baseline = $store->stages($owner, $id)['ex_ante'];
same(['effectiveness', 'relevance'], $baseline['criteria'], 'Known criteria only, ordered and unique');
same(777, (int) $baseline['survey_id'], 'Editing stage preserves link');
$store->linkSurvey($owner, $id, 'ex_ante', null);
same('42%', $store->stages($owner, $id)['ex_ante']['baseline'], 'Detaching preserves assessment');
rejects(InvalidArgumentException::class, function () use ($store, $owner, $id) {
    $store->saveStage($owner, $id, 'mid_term', ['criteria' => ['other']]);
});
rejects(InvalidArgumentException::class, function () use ($store, $owner, $id) {
    $store->linkSurvey($owner, $id, 'other', 999);
});
$store->linkSurvey($owner, $id, 'ex_ante', 777);
$store->linkSurvey($other, $foreign, 'mid_term', 777);
$store->linkSurvey($owner, $id, 'ex_post', 888);
$store->unlinkDeletedSurvey(777);
same(null, $store->stages($owner, $id)['ex_ante']['survey_id'], 'Native removal clears link');
same(null, $store->stages($other, $foreign)['mid_term']['survey_id'], 'Also clears links in other campaigns');
same(888, (int) $store->stages($owner, $id)['ex_post']['survey_id'], 'Unrelated survey retained');
same('42%', $store->stages($owner, $id)['ex_ante']['baseline'], 'Native deletion preserves baseline');
same(2, count($store->entries($owner, $id)), 'Native deletion preserves calendar and budget');
$store->removeEntry($owner, $id, $tid);
same(1, count($store->entries($owner, $id)), 'Remove own entry');

$db->createCommand("CREATE TRIGGER reject_midterm BEFORE INSERT ON site_lcc_stage WHEN NEW.stage='mid_term'
    BEGIN SELECT RAISE(ABORT, 'synthetic stage failure'); END;")->execute();
rejects(CDbException::class, function () use ($store, $owner) {
    $store->createCampaign($owner, ['name' => 'Rollback test']);
});
same(1, count($store->campaigns($owner)), 'Failure while creating stages rolls back campaign');
echo "PASS planner storage, ownership, retries, evaluation stages, survey lifecycle and rollback\n";
