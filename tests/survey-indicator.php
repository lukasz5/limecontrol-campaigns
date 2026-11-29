<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// php tests/survey-indicator.php /path/to/limesurvey/vendor/yiisoft/yii/framework/yii.php
if (empty($argv[1]) || !is_file($argv[1])) {
    fwrite(STDERR, "Pass the Yii bootstrap supplied with LimeSurvey.\n");
    exit(2);
}
require $argv[1];
require __DIR__ . '/../LimeControlCampaigns/src/SurveyIndicator.php';

function App() { return Yii::app(); }
Yii::createConsoleApplication(['basePath' => __DIR__, 'components' => [
    'db' => ['class' => 'CDbConnection', 'connectionString' => 'sqlite::memory:', 'tablePrefix' => 'test_'],
]]);

/** Small LS model adapters, real Yii SQLite tables and real aggregate query. */
class Survey extends CActiveRecord
{
    public static function model($name = __CLASS__) { return parent::model($name); }
    public function tableName() { return '{{surveys}}'; }
    public function getResponsesTableName() { return '{{survey_' . $this->sid . '}}'; }
}
class Question extends CActiveRecord
{
    public static $ce7 = false;
    public static function model($name = __CLASS__) { return parent::model($name); }
    public function tableName() { return '{{questions}}'; }
    public function getBasicFieldName() { return self::$ce7 ? 'Q' . $this->qid : $this->sid . 'X' . $this->gid . 'X' . $this->qid; }
}
class Permission
{
    public static $grants = [11 => ['surveycontent' => true, 'responses' => true]];
    public static function model() { return new self(); }
    public function hasSurveyPermission($sid, $name, $action, $uid)
    {
        return $sid === 101 && $action === 'read' && !empty(self::$grants[$uid][$name]);
    }
}
function expectValue($expected, $actual)
{
    if ($actual !== $expected) {
        throw new RuntimeException('Expected ' . json_encode($expected) . ', received ' . json_encode($actual));
    }
}
function totals($n, $d, $m, $u)
{
    return ['state' => 'ok', 'numerator' => $n, 'denominator' => $d, 'missing' => $m, 'unknown' => $u, 'source_id' => 101];
}
function noMetric($state)
{
    return ['state' => $state, 'numerator' => null, 'denominator' => null, 'missing' => null, 'unknown' => null];
}

$db = App()->db;
$db->createCommand()->createTable('{{surveys}}', ['sid' => 'pk', 'active' => 'varchar(1)']);
$db->createCommand()->createTable('{{questions}}', ['qid' => 'pk', 'sid' => 'integer', 'gid' => 'integer',
    'title' => 'varchar(20)', 'type' => 'varchar(1)', 'parent_qid' => 'integer DEFAULT 0', 'encrypted' => 'varchar(1)']);
$db->createCommand()->createTable('{{answers}}', ['qid' => 'integer', 'scale_id' => 'integer DEFAULT 0', 'code' => 'varchar(5)']);
$db->createCommand()->insert('{{surveys}}', ['sid' => 101, 'active' => 'Y']);
$responseColumns = ['submitdate' => 'datetime'];
foreach ([1 => ['ELIG', 'Y', []], 2 => ['PLACE', 'L', ['A2', 'A1', 'DK']],
    3 => ['HOURS', '!', ['H3', 'H1', 'DK']], 4 => ['RATING', '5', []]] as $qid => [$title, $type, $codes]) {
    $db->createCommand()->insert('{{questions}}', ['qid' => $qid, 'sid' => 101, 'gid' => 9,
        'type' => $type, 'title' => $title, 'encrypted' => 'N']);
    foreach ($codes as $code) {
        $db->createCommand()->insert('{{answers}}', ['qid' => $qid, 'code' => $code]);
    }
    $responseColumns['101X9X' . $qid] = 'varchar(5)';
    $responseColumns['Q' . $qid] = 'varchar(5)';
}
$db->createCommand()->createTable('{{survey_101}}', $responseColumns);
$key = ['q1' => 'PLACE', 'a1' => 'A2', 'q2' => 'HOURS', 'a2' => 'H3', 'filter_q' => 'ELIG', 'filter_a' => 'Y'];
$metric = static function ($k) { return LccSurveyIndicator::calculate(11, 101, $k); };
expectValue(totals(0, 0, 0, 0), $metric($key));
// Fixed placeholders for submitdate also occur in anonymous completed surveys.
$complete = '1980-01-01 00:00:00';
foreach ([
    [$complete, 'Y', 'A2', 'H3'], [$complete, 'Y', 'A1', 'H1'], [$complete, 'Y', 'DK', null],
    [$complete, 'Y', null, 'DK'], [$complete, 'Y', 'DK', 'DK'], [$complete, 'Y', null, ''],
    [$complete, 'N', 'A2', 'H3'], [null, 'Y', 'A2', 'H3'], [$complete, null, 'A2', 'H3'],
] as [$submit, $eligible, $place, $hours]) {
    $db->createCommand()->insert('{{survey_101}}', ['submitdate' => $submit, '101X9X1' => $eligible,
        '101X9X2' => $place, '101X9X3' => $hours, '101X9X4' => '4']);
}
expectValue(totals(1, 6, 3, 3), $metric($key));
Question::$ce7 = true;
expectValue(totals(0, 0, 0, 0), $metric($key));
$db->createCommand()->update('{{survey_101}}', ['Q1' => 'Y', 'Q2' => 'A2', 'Q3' => 'H3']);
expectValue(totals(8, 8, 0, 0), $metric($key));
Question::$ce7 = false;
expectValue(totals(1, 6, 3, 0), $metric($key + ['dk' => '']));
expectValue(totals(8, 8, 0, 0), $metric(['q1' => 'RATING', 'a1' => '4']));
expectValue(totals(0, 8, 0, 0), $metric(['q1' => 'RATING', 'a1' => '5']));
expectValue(noMetric('unconfigured'), $metric([]));
expectValue(noMetric('mapping'), $metric(['q1' => 'RATING', 'a1' => '9']));
expectValue(noMetric('mapping'), $metric(array_replace($key, ['q2' => 'UNRELATED'])));
expectValue(noMetric('mapping'), $metric(array_replace($key, ['filter_a' => ''])));
expectValue(noMetric('unlinked'), LccSurveyIndicator::calculate(11, null, $key));
foreach (['responses', 'surveycontent'] as $right) {
    Permission::$grants[11][$right] = false;
    expectValue(noMetric('forbidden'), $metric($key));
    Permission::$grants[11][$right] = true;
}
$db->createCommand()->update('{{questions}}', ['encrypted' => 'Y'], 'qid=2');
expectValue(noMetric('mapping'), $metric($key));
$db->createCommand()->update('{{surveys}}', ['active' => 'N'], 'sid=101');
expectValue(noMetric('inactive'), $metric($key));
echo "PASS survey aggregates, response access, incomplete cases, DK overlap and zero denominator\n";
