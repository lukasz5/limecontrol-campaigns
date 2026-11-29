<?php
// SPDX-License-Identifier: GPL-2.0-or-later

final class LccCampaignReport
{
    const METRIC = '{{lcc_survey_metric}}';
    const RULE_FIELDS = ['name', 'q1', 'a1', 'q2', 'a2', 'filter_q', 'filter_a', 'dk'];
    const EMPTY_RULE = ['name'=>'', 'q1'=>'', 'a1'=>'', 'q2'=>'', 'a2'=>'', 'filter_q'=>'', 'filter_a'=>'', 'dk'=>'DK'];

    private $db;
    private $planner;
    private $register;

    public function __construct($db)
    {
        $this->db = $db;
        $this->planner = new LccPlannerStore($db);
        $this->register = new LccCampaignRegister($db);
    }

    public function install()
    {
        $this->register->install();
        if (!$this->db->schema->getTable(self::METRIC)) {
            try {
                $this->db->createCommand()->createTable(self::METRIC, [
                    'campaign_id'=>'integer NOT NULL', 'revision'=>'integer NOT NULL',
                    'rules'=>'text NOT NULL', 'updated_utc'=>'varchar(20) NOT NULL',
                    'PRIMARY KEY (campaign_id, revision)',
                ]);
            } catch (CDbException $error) {
                if (!$this->db->schema->getTable(self::METRIC, true)) {
                    throw $error;
                }
            }
        }
    }

    public function definition($uid, $cid)
    {
        if (!$this->planner->campaign($uid, $cid)) {
            throw new OutOfBoundsException('campaign');
        }
        $row = $this->db->createCommand()->select('revision,rules,updated_utc')->from(self::METRIC)
            ->where('campaign_id=:c', [':c'=>$cid])->order('revision DESC')->limit(1)->queryRow();
        if (!$row) {
            return self::EMPTY_RULE + ['revision'=>0, 'updated_utc'=>null];
        }
        return json_decode($row['rules'], true, 8, JSON_THROW_ON_ERROR) +
            ['revision'=>(int) $row['revision'], 'updated_utc'=>$row['updated_utc']];
    }

    public function saveDefinition($uid, $cid, array $fields, $expected)
    {
        $current = $this->definition($uid, $cid);
        $rule = [];
        foreach (self::RULE_FIELDS as $key) {
            if (!is_string($fields[$key] ?? null)) {
                throw new InvalidArgumentException('bad_rule');
            }
            $rule[$key] = trim($fields[$key]);
            $v = $rule[$key];
            if (!mb_check_encoding($v, 'UTF-8') || preg_match('/[[:cntrl:]]/', $v)
                || mb_strlen($v, 'UTF-8') > ($key === 'name' ? 180 : 64)) {
                throw new InvalidArgumentException('bad_rule');
            }
        }
        if ($rule['name'] === '' || $rule['q1'] === '' || $rule['a1'] === ''
            || (($rule['q2'] === '') !== ($rule['a2'] === ''))
            || (($rule['filter_q'] === '') !== ($rule['filter_a'] === ''))
            || ($rule['q2'] !== '' && $rule['q1'] === $rule['q2'])
            || ($rule['filter_q'] !== '' && in_array($rule['filter_q'], [$rule['q1'], $rule['q2']], true))
            || ($rule['dk'] !== '' && in_array($rule['dk'], [$rule['a1'], $rule['a2']], true))) {
            throw new InvalidArgumentException('bad_rule');
        }
        foreach (['q1','q2','filter_q'] as $key) {
            if ($rule[$key] !== '' && !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $rule[$key])) {
                throw new InvalidArgumentException('bad_rule');
            }
        }
        if ($rule === array_intersect_key($current, $rule)) {
            return;
        }
        if ($expected !== $current['revision']) {
            throw new InvalidArgumentException('stale_rule');
        }
        try {
            $this->db->createCommand()->insert(self::METRIC, [
                'campaign_id'=>$cid, 'revision'=>$expected + 1, 'rules'=>json_encode($rule, JSON_THROW_ON_ERROR),
                'updated_utc'=>gmdate('Y-m-d H:i:s'),
            ]);
        } catch (CDbException $error) {
            if ($this->definition($uid, $cid)['revision'] !== $expected) {
                throw new InvalidArgumentException('stale_rule');
            }
            throw $error;
        }
    }

    /** The date on a stage card closes its activity period. Allocate each entry and its costs once. */
    public static function periods(array $cards, array $entries)
    {
        $groups = array_fill_keys(array_merge(LccPlannerStore::STAGES, ['unassigned']), []);
        $ends = [];
        $valid = true;
        $previous = null;
        foreach (LccPlannerStore::STAGES as $key) {
            $end = $cards[$key]['stage_date'] ?? null;
            if (!$end) {
                continue;
            }
            if ($previous !== null && $previous >= $end) {
                $valid = false;
            }
            $ends[$key] = $end;
            $previous = $end;
        }
        foreach ($entries as $entry) {
            $date = $entry['kind'] === 'task' ? $entry['due_date'] : $entry['start_date'];
            $bucket = 'unassigned';
            if ($valid) {
                foreach ($ends as $key => $end) {
                    if ($date && $date <= $end) {
                        $bucket = $key;
                        break;
                    }
                }
            }
            $groups[$bucket][] = $entry;
        }
        return ['valid'=>$valid, 'ends'=>$ends, 'groups'=>$groups];
    }

    public function build($uid, $cid)
    {
        $cards = $this->planner->stages($uid, $cid);
        $entries = $this->planner->entries($uid, $cid);
        $rule = $this->definition($uid, $cid);
        $register = $this->register->summary($uid, $cid);
        $periods = self::periods($cards, $entries);
        $sids = array_count_values(array_map('intval', array_column($cards, 'survey_id')));
        $report = [];
        $previousEnd = null;
        foreach (LccPlannerStore::STAGES as $stage) {
            $card = $cards[$stage];
            $sid = (int) $card['survey_id'];
            $survey = LccSurveyIndicator::calculate($uid, $sid, $rule);
            if ($survey['state'] === 'ok' && $sids[$sid] > 1) {
                // Anonymous surveys may lack reliable response dates. One survey cannot represent two waves.
                $survey = ['state'=>'reused','numerator'=>null,'denominator'=>null,'missing'=>null,'unknown'=>null];
            }
            $survey['value'] = $survey['state'] === 'ok' && $survey['denominator'] > 0
                ? 100 * $survey['numerator'] / $survey['denominator'] : null;
            $log = $register[$stage];
            $log['state'] = !$log['rows'] ? 'empty' : ($log['denominator'] === 0 ? 'no_denominator' : ($log['incomplete'] ? 'partial' : 'ok'));
            $log['value'] = $log['denominator'] > 0 ? $log['numerator'] / $log['denominator'] : null;
            $baselineSurvey = $report['ex_ante']['survey']['value'] ?? null;
            $baselineRegister = $report['ex_ante']['register']['value'] ?? null;
            $survey['delta'] = $survey['value'] !== null && $baselineSurvey !== null ? $survey['value'] - $baselineSurvey : null;
            $log['delta'] = $log['value'] !== null && $baselineRegister !== null ? $log['value'] - $baselineRegister : null;
            $items = $periods['groups'][$stage];
            $end = $periods['valid'] ? ($periods['ends'][$stage] ?? null) : null;
            $from = $end && $previousEnd ? (new DateTimeImmutable($previousEnd))->modify('+1 day')->format('Y-m-d') : null;
            if ($end) {
                $previousEnd = $end;
            }
            $report[$stage] = ['card'=>$card, 'survey'=>$survey, 'register'=>$log, 'entries'=>$items,
                'budget'=>LccPlannerController::budget($items), 'from'=>$from, 'to'=>$end];
        }
        $outside = $periods['groups']['unassigned'];
        return ['generated_utc'=>gmdate('Y-m-d\TH:i:s\Z'), 'stages'=>$report, 'rule'=>$rule, 'datesValid'=>$periods['valid'], 'unassigned'=>$outside,
            'outsideBudget'=>LccPlannerController::budget($outside), 'budget'=>LccPlannerController::budget($entries)];
    }
}
