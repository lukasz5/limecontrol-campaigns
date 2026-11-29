<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** A new edition owns its plan, surveys, register and results. Only its parent link is shared. */
final class LccCampaignEditions
{
    const TABLE = '{{lcc_edition}}';
    private $db;
    private $planner;
    private $reports;

    public function __construct(CDbConnection $db)
    {
        $this->db = $db;
        $this->planner = new LccPlannerStore($db);
        $this->reports = new LccCampaignReport($db);
    }

    public function install()
    {
        $this->reports->install();
        if (!$this->db->schema->getTable(self::TABLE)) {
            try {
                $this->db->createCommand()->createTable(self::TABLE, [
                    'campaign_id' => 'integer NOT NULL PRIMARY KEY', 'source_id' => 'integer NOT NULL',
                    'owner_uid' => 'integer NOT NULL', 'request_key' => 'char(32) NOT NULL',
                    'request_digest' => 'char(64) NOT NULL', 'UNIQUE (owner_uid, request_key)',
                ]);
            } catch (CDbException $failure) {
                if (!$this->db->schema->getTable(self::TABLE, true)) {
                    throw $failure;
                }
            }
        }
    }

    private function owned($uid, $cid)
    {
        $campaign = $this->planner->campaign($uid, $cid);
        if ($campaign === null) {
            throw new OutOfBoundsException('campaign');
        }
        return $campaign;
    }

    private function existingRequest($uid, $key, $digest)
    {
        $row = $this->db->createCommand()->select('campaign_id, request_digest')->from(self::TABLE)
            ->where('owner_uid=:uid AND request_key=:rk', [':uid' => $uid, ':rk' => $key])->queryRow();
        if (!$row) {
            return null;
        }
        if (!hash_equals($row['request_digest'], $digest)) {
            throw new InvalidArgumentException('request_key');
        }
        $this->owned($uid, $row['campaign_id']);
        return (int) $row['campaign_id'];
    }

    public function repeat($uid, $sourceId, array $input)
    {
        $source = $this->owned($uid, $sourceId);
        $key = $input['request_key'] ?? '';
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/D', $key)) {
            throw new InvalidArgumentException('request_key');
        }
        $name = $input['name'] ?? null;
        if (!is_string($name) || !mb_check_encoding($name, 'UTF-8') || strpos($name, "\0") !== false
            || trim($name) === '' || mb_strlen(trim($name), 'UTF-8') > 180) {
            throw new InvalidArgumentException('name');
        }
        $name = trim($name);
        $start = $input['start_date'] ?? '';
        if (!is_string($start) || ($start !== '' && (!preg_match('/^([1-9]\d{3})-(\d\d)-(\d\d)$/D', $start, $match)
            || !checkdate((int) $match[2], (int) $match[3], (int) $match[1])))) {
            throw new InvalidArgumentException('start_date');
        }
        $digest = hash('sha256', json_encode([(int) $sourceId, $name, $start], JSON_THROW_ON_ERROR));
        $transaction = $this->db->beginTransaction();
        try {
            // Lock before the first read in the transaction, including on SQLite (deferred transaction).
            $this->db->createCommand()->update(LccPlannerStore::CAMPAIGN, ['owner_uid' => new CDbExpression('owner_uid')],
                'id = :source AND owner_uid = :uid', [':source' => $source['id'], ':uid' => $uid]);
            $cid = $this->existingRequest($uid, $key, $digest);
            if ($cid === null) {
                $source = $this->owned($uid, $sourceId);
                $cards = $this->planner->stages($uid, $sourceId);
                $entries = $this->planner->entries($uid, $sourceId);
                $offset = $this->offset($start, $cards, $entries);
                $cid = $this->planner->createCampaign($uid, ['name' => $name] + $source);
                foreach ($cards as $stage => $card) {
                    $this->planner->saveStage($uid, $cid, $stage, [
                        'stage_date' => $this->shift($card['stage_date'], $offset),
                        'criteria' => $card['criteria'], 'question' => $card['question'],
                        'indicator' => $card['indicator'], 'target' => $card['target'],
                    ]);
                }
                foreach ($entries as $entry) {
                    $this->planner->saveEntry($uid, $cid, 0, [
                        'kind' => $entry['kind'], 'title' => $entry['title'], 'owner_name' => $entry['owner_name'],
                        'location' => $entry['location'], 'event_time' => $entry['event_time'],
                        'start_date' => $this->shift($entry['start_date'], $offset),
                        'due_date' => $this->shift($entry['due_date'], $offset), 'planned_cost' => $entry['planned_cost'],
                    ]);
                }
                $rule = $this->reports->definition($uid, $sourceId);
                if ($rule['revision'] > 0) {
                    $this->reports->saveDefinition($uid, $cid, $rule, 0);
                }
                $this->db->createCommand()->insert(self::TABLE, [
                    'campaign_id' => $cid, 'source_id' => $sourceId, 'owner_uid' => $uid,
                    'request_key' => $key, 'request_digest' => $digest,
                ]);
            }
            $transaction->commit();
            return $cid;
        } catch (Throwable $failure) {
            if ($transaction->active) {
                $transaction->rollback();
            }
            // Handle a concurrent commit for the same owner and submission key.
            if ($failure instanceof CDbException) {
                $cid = $this->existingRequest($uid, $key, $digest);
                if ($cid !== null) {
                    return $cid;
                }
            }
            throw $failure;
        }
    }

    private function offset($start, array $cards, array $entries)
    {
        if ($start === '') {
            return 0;
        }
        $dates = array_filter(array_merge(array_column($cards, 'stage_date'),
            array_column($entries, 'start_date'), array_column($entries, 'due_date')));
        if (!$dates) {
            throw new InvalidArgumentException('edition_no_dates');
        }
        $utc = new DateTimeZone('UTC');
        return (int) (new DateTimeImmutable(min($dates), $utc))->diff(new DateTimeImmutable($start, $utc))->format('%r%a');
    }

    private function shift($date, $offset)
    {
        if (!$date || !$offset) {
            return $date;
        }
        $shifted = (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
        if (strlen($shifted) !== 10 || $shifted < '1000-01-01') {
            throw new InvalidArgumentException('start_date');
        }
        return $shifted;
    }

    public function previous($uid, $cid)
    {
        $this->owned($uid, $cid);
        $previous = $this->db->createCommand()->select('source_id')->from(self::TABLE)
            ->where('campaign_id=:cid AND owner_uid=:uid', [':cid' => $cid, ':uid' => $uid])->queryScalar();
        return $previous === false ? null : $this->owned($uid, $previous);
    }

    public function following($uid, $cid)
    {
        $this->owned($uid, $cid);
        return $this->db->createCommand()->select('c.id, c.name')->from(self::TABLE . ' e')
            ->join(LccPlannerStore::CAMPAIGN . ' c', 'c.id = e.campaign_id AND c.owner_uid = e.owner_uid')
            ->where('e.owner_uid=:uid AND e.source_id=:cid', [':uid' => $uid, ':cid' => $cid])
            ->order('c.name, c.id')->queryAll();
    }

    public function comparison($uid, $cid)
    {
        $previous = $this->previous($uid, $cid);
        if ($previous === null) {
            return null;
        }
        $current = $this->owned($uid, $cid);
        $old = $this->reports->build($uid, $previous['id']);
        $new = $this->reports->build($uid, $cid);
        $sameRule = self::sameRule($old['rule'], $new['rule']);
        // Use only sources visible in this request under the user's native survey permissions.
        $oldSurveys = array_map([__CLASS__, 'readableSource'], $old['stages']);
        $newSurveys = array_map([__CLASS__, 'readableSource'], $new['stages']);
        $shared = array_intersect(array_filter($oldSurveys), array_filter($newSurveys));
        $stages = [];
        foreach (LccPlannerStore::STAGES as $stage) {
            $a = $this->side($old['stages'][$stage]);
            $b = $this->side($new['stages'][$stage]);
            $reused = in_array($oldSurveys[$stage], $shared, true) || in_array($newSurveys[$stage], $shared, true);
            $stages[$stage] = [
                'previous' => $a, 'current' => $b, 'survey_reused' => $reused,
                'survey_delta' => $sameRule && !$reused && $a['survey']['value'] !== null && $b['survey']['value'] !== null
                    ? $b['survey']['value'] - $a['survey']['value'] : null,
                'register_delta' => $a['register']['state'] === 'ok' && $b['register']['state'] === 'ok'
                    ? $b['register']['value'] - $a['register']['value'] : null,
            ];
        }
        return ['previous' => $previous, 'current' => $current, 'same_rule' => $sameRule,
            'previous_metric' => $old['rule']['name'], 'current_metric' => $new['rule']['name'],
            'previous_total' => $old['budget'], 'current_total' => $new['budget'], 'stages' => $stages];
    }

    public static function sameRule(array $first, array $second)
    {
        $fields = array_flip(array_diff(LccCampaignReport::RULE_FIELDS, ['name']));
        return $first['revision'] > 0 && $second['revision'] > 0
            && array_intersect_key($first, $fields) === array_intersect_key($second, $fields);
    }

    public static function readableSource(array $row)
    {
        // 'reused' is set only after the native survey read succeeded, then the report omits its ID.
        return in_array($row['survey']['state'], ['ok', 'reused'], true) ? (int) $row['card']['survey_id'] : null;
    }

    private function side(array $row)
    {
        return ['survey' => $row['survey'], 'register' => $row['register'], 'budget' => $row['budget'],
            'activities' => count($row['entries']), 'dated' => $row['to'] !== null];
    }
}
