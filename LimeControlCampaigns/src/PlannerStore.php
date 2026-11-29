<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Campaign data belongs to an individual coordinator on the current LimeSurvey instance. */
final class LccPlannerStore
{
    const CAMPAIGN = '{{lcc_campaign}}';
    const ENTRY = '{{lcc_entry}}';
    const STAGE = '{{lcc_stage}}';
    const STAGES = ['ex_ante', 'mid_term', 'ex_post'];
    const CURRENCIES = ['PLN', 'EUR', 'GBP', 'USD', 'CHF'];
    const CRITERIA = ['effectiveness', 'efficiency', 'relevance', 'coherence', 'eu_added_value'];
    const STAGE_TEXT = ['question', 'indicator', 'baseline', 'target', 'source', 'finding', 'decision'];

    private $db;

    public function __construct(CDbConnection $db)
    {
        $this->db = $db;
    }

    public function install()
    {
        $stages = [
            'campaign_id' => 'integer NOT NULL', 'stage' => 'varchar(12) NOT NULL',
            'survey_id' => 'integer', 'stage_date' => 'date', 'criteria' => 'varchar(100)',
        ];
        foreach (self::STAGE_TEXT as $field) {
            $stages[$field] = 'text';
        }
        $stages[] = 'PRIMARY KEY (campaign_id, stage)';
        $tables = [
            self::CAMPAIGN => [
                'id' => 'pk', 'owner_uid' => 'integer NOT NULL', 'name' => 'varchar(180) NOT NULL',
                'organisation' => 'varchar(180)', 'goal' => 'text', 'currency' => 'char(3) NOT NULL',
                'request_key' => 'char(32) NOT NULL', 'request_digest' => 'char(64) NOT NULL',
                'UNIQUE (owner_uid, request_key)',
            ],
            self::ENTRY => [
                'id' => 'pk', 'campaign_id' => 'integer NOT NULL', 'kind' => 'varchar(8) NOT NULL',
                'title' => 'varchar(180) NOT NULL', 'location' => 'varchar(180)', 'event_time' => 'varchar(5)',
                'owner_name' => 'varchar(180)', 'start_date' => 'date',
                'due_date' => 'date', 'status' => 'varchar(12) NOT NULL', 'notes' => 'text',
                'planned_minor' => 'bigint NOT NULL', 'actual_minor' => 'bigint',
                'request_key' => 'char(32) NOT NULL', 'request_digest' => 'char(64) NOT NULL',
                'UNIQUE (campaign_id, request_key)',
            ],
            self::STAGE => $stages,
        ];
        foreach ($tables as $table => $columns) {
            if ($this->db->schema->getTable($table)) {
                continue;
            }
            try {
                $this->db->createCommand()->createTable($table, $columns);
            } catch (CDbException $failure) {
                // Another activation may have created this table between the check and the DDL.
                if (!$this->db->schema->getTable($table, true)) {
                    throw $failure;
                }
            }
        }
    }

    public function campaigns($uid)
    {
        return $this->db->createCommand()->select('id, owner_uid, name, organisation, goal, currency')->from(self::CAMPAIGN)
            ->where('owner_uid=:u', [':u' => $this->positiveId($uid, 'owner_uid')])
            ->order('name, id')->queryAll();
    }

    public function campaign($uid, $id)
    {
        $row = $this->db->createCommand()->select('id, owner_uid, name, organisation, goal, currency')->from(self::CAMPAIGN)
            ->where('id=:c AND owner_uid=:u', [
                ':c' => $this->positiveId($id, 'campaign'), ':u' => $this->positiveId($uid, 'owner_uid'),
            ])->queryRow();
        return $row === false ? null : $row;
    }

    private function requireCampaign($uid, $id)
    {
        $row = $this->campaign($uid, $id);
        if ($row === null) {
            throw new OutOfBoundsException('campaign');
        }
        return $row;
    }

    public function createCampaign($uid, array $input)
    {
        $campaign = $this->campaignDetails($input);
        $campaign['owner_uid'] = $this->positiveId($uid, 'owner_uid');
        $campaign['currency'] = $this->oneOf($input['currency'] ?? 'PLN', self::CURRENCIES, 'currency');
        return $this->createOnce(self::CAMPAIGN, 'owner_uid', $campaign, $input['request_key'] ?? null);
    }

    private function campaignDetails(array $input)
    {
        return [
            'name' => $this->text($input, 'name', 180, true),
            'organisation' => $this->text($input, 'organisation', 180),
            'goal' => $this->text($input, 'goal', 4000),
        ];
    }

    public function updateCampaign($uid, $id, array $input)
    {
        $campaign = $this->requireCampaign($uid, $id);
        if (isset($input['currency']) && $input['currency'] !== $campaign['currency']) {
            throw new InvalidArgumentException('currency');
        }
        $this->db->createCommand()->update(self::CAMPAIGN, $this->campaignDetails($input),
            'id=:c AND owner_uid=:u', [':c' => $id, ':u' => $uid]);
    }

    /** One browser submission can be retried. Separate fresh forms with the same title are legitimate. */
    private function createOnce($table, $scope, array $values, $requestKey)
    {
        if ($requestKey === null) {
            $requestKey = bin2hex(random_bytes(16));
        }
        if (!is_string($requestKey) || !preg_match('/^[a-f0-9]{32}$/D', $requestKey)) {
            throw new InvalidArgumentException('request_key');
        }
        $digest = hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
        $values['request_key'] = $requestKey;
        $values['request_digest'] = $digest;
        $schema = $this->db->schema->getTable($table);
        // Repeating a campaign writes the plan and its edition link in one enclosing transaction.
        $tx = $this->db->getCurrentTransaction() === null ? $this->db->beginTransaction() : null;
        try {
            $this->db->createCommand()->insert($table, $values);
            $id = $this->positiveId($this->db->getLastInsertID($schema->sequenceName), 'id');
            if ($table === self::CAMPAIGN) {
                // Pre-created rows let concurrent linking and note updates touch disjoint columns.
                foreach (self::STAGES as $stage) {
                    $this->db->createCommand()->insert(self::STAGE, ['campaign_id' => $id, 'stage' => $stage]);
                }
            }
            if ($tx) {
                $tx->commit();
            }
            return $id;
        } catch (Throwable $failure) {
            if (!$tx) {
                throw $failure; // The caller owns rollback and retry of the whole operation.
            }
            if ($tx->active) {
                $tx->rollback();
            }
            if (!($failure instanceof CDbException)) {
                throw $failure;
            }
            $previous = $this->db->createCommand()->select('id, request_digest')->from($table)
                ->where($scope . '=:scope AND request_key=:rk', [':scope' => $values[$scope], ':rk' => $requestKey])
                ->queryRow();
            if (!$previous) {
                throw $failure;
            }
            if (!hash_equals($previous['request_digest'], $digest)) {
                throw new InvalidArgumentException('request_key');
            }
            return (int) $previous['id'];
        }
    }

    public function entries($uid, $id)
    {
        $this->requireCampaign($uid, $id);
        $rows = $this->db->createCommand()->select('*')->from(self::ENTRY)
            ->where('campaign_id=:c', [':c' => $id])
            ->order("CASE WHEN kind='task' THEN due_date ELSE start_date END, COALESCE(event_time, ''), id")->queryAll();
        foreach ($rows as &$row) {
            $row['planned_cost'] = $this->decimal($row['planned_minor']);
            $row['actual_cost'] = $row['actual_minor'] === null ? null : $this->decimal($row['actual_minor']);
            unset($row['planned_minor'], $row['actual_minor'], $row['request_key'], $row['request_digest']);
        }
        unset($row);
        return $rows;
    }

    public function saveEntry($uid, $id, $entryId, array $input)
    {
        $this->requireCampaign($uid, $id);
        $kind = $this->oneOf($input['kind'] ?? '', ['event', 'task'], 'kind');
        $start = $this->date($input, 'start_date', $kind === 'event');
        $due = $this->date($input, 'due_date', $kind === 'task');
        if ($start !== null && $due !== null && $due < $start) {
            throw new InvalidArgumentException('due_date');
        }
        $time = $this->text($input, 'event_time', 5);
        if ($time !== '' && ($kind !== 'event' || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time))) {
            throw new InvalidArgumentException('event_time');
        }
        $fields = [
            'kind' => $kind, 'location' => $this->text($input, 'location', 180),
            'event_time' => $time === '' ? null : $time,
            'title' => $this->text($input, 'title', 180, true),
            'owner_name' => $this->text($input, 'owner_name', 180),
            'start_date' => $start, 'due_date' => $due,
            'status' => $this->oneOf($input['status'] ?? 'planned', ['planned', 'in_progress', 'done', 'cancelled'], 'status'),
            'planned_minor' => $this->minorUnits($input, 'planned_cost') ?? 0,
            'actual_minor' => $this->minorUnits($input, 'actual_cost'),
            'notes' => $this->text($input, 'notes', 4000),
        ];
        if ($entryId === 0 || $entryId === '0') {
            return $this->createOnce(self::ENTRY, 'campaign_id', ['campaign_id' => (int) $id] + $fields, $input['request_key'] ?? null);
        }
        $entryId = $this->positiveId($entryId, 'entry');
        $where = 'campaign_id=:c AND id=:e';
        $params = [':c' => $id, ':e' => $entryId];
        $affected = $this->db->createCommand()->update(self::ENTRY, $fields, $where, $params);
        // MySQL reports zero affected rows after an identical update. A repeat save is valid.
        if (!$affected && $this->db->createCommand()->select('id')->from(self::ENTRY)->where($where, $params)->queryScalar() === false) {
            throw new OutOfBoundsException('entry');
        }
        return $entryId;
    }

    public function removeEntry($uid, $id, $entryId)
    {
        $this->requireCampaign($uid, $id);
        $affected = $this->db->createCommand()->delete(self::ENTRY, 'campaign_id=:c AND id=:e', [
            ':c' => $id, ':e' => $this->positiveId($entryId, 'entry'),
        ]);
        if (!$affected) {
            throw new OutOfBoundsException('entry');
        }
    }

    public function stages($uid, $id)
    {
        $this->requireCampaign($uid, $id);
        $rows = $this->db->createCommand()->select('*')->from(self::STAGE)
            ->where('campaign_id=:c', [':c' => $id])->queryAll();
        $stages = array_fill_keys(self::STAGES, null);
        foreach ($rows as $row) {
            $row['criteria'] = ($row['criteria'] === null || $row['criteria'] === '') ? [] : explode(',', $row['criteria']);
            $stages[$row['stage']] = $row;
        }
        return $stages;
    }

    public function saveStage($uid, $id, $stage, array $input)
    {
        $this->requireCampaign($uid, $id);
        $this->oneOf($stage, self::STAGES, 'stage');
        $fields = ['stage_date' => $this->date($input, 'stage_date')];
        foreach (self::STAGE_TEXT as $key) {
            $fields[$key] = $this->text($input, $key, 4000);
        }
        $criteria = $input['criteria'] ?? [];
        if (!is_array($criteria)) {
            throw new InvalidArgumentException('criteria');
        }
        foreach ($criteria as $criterion) {
            $this->oneOf($criterion, self::CRITERIA, 'criteria');
        }
        $fields['criteria'] = implode(',', array_intersect(self::CRITERIA, $criteria));
        $this->db->createCommand()->update(self::STAGE, $fields, 'campaign_id=:c AND stage=:s', [':c' => $id, ':s' => $stage]);
    }

    /** The controller checks native survey access before attaching. */
    public function linkSurvey($uid, $id, $stage, $sid)
    {
        $this->requireCampaign($uid, $id);
        $this->oneOf($stage, self::STAGES, 'stage');
        $sid = $sid === null ? null : $this->positiveId($sid, 'survey_id');
        $this->db->createCommand()->update(self::STAGE, ['survey_id' => $sid],
            'campaign_id=:c AND stage=:s', [':c' => $id, ':s' => $stage]);
    }

    /** Called only by the native survey-deletion event. */
    public function unlinkDeletedSurvey($sid)
    {
        $this->db->createCommand()->update(self::STAGE, ['survey_id' => null],
            'survey_id=:s', [':s' => $this->positiveId($sid, 'survey_id')]);
    }

    private function text(array $input, $field, $maxLength, $required = false)
    {
        $value = $input[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || strpos($value, "\0") !== false) {
            throw new InvalidArgumentException($field);
        }
        $value = trim($value);
        if (mb_strlen($value, 'UTF-8') > $maxLength || ($required && $value === '')) {
            throw new InvalidArgumentException($field);
        }
        return $value;
    }

    private function date(array $input, $field, $required = false)
    {
        $value = $this->text($input, $field, 10, $required);
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $value, $date)
            || (int) $date[1] < 1000 || !checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            throw new InvalidArgumentException($field);
        }
        return $value;
    }

    private function positiveId($value, $field)
    {
        if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value)
            || (int) $value < 1 || (int) $value > 2147483647) {
            throw new InvalidArgumentException($field);
        }
        return (int) $value;
    }

    private function oneOf($value, array $allowed, $field)
    {
        if (!in_array($value, $allowed, true)) {
            throw new InvalidArgumentException($field);
        }
        return $value;
    }

    private function minorUnits(array $input, $field)
    {
        $value = $input[$field] ?? '';
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException($field);
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (!preg_match('/^([0-9]{1,9})(?:[.,]([0-9]{1,2}))?$/D', $value, $match)) {
            throw new InvalidArgumentException($field);
        }
        return (int) ($match[1] . str_pad($match[2] ?? '', 2, '0'));
    }

    private function decimal($minor)
    {
        $digits = str_pad((string) $minor, 3, '0', STR_PAD_LEFT);
        return substr($digits, 0, -2) . '.' . substr($digits, -2);
    }
}
