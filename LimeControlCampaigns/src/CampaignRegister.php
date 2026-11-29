<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Weekly site totals, keyed by the campaign, the site's stable code and its Monday. */
final class LccCampaignRegister
{
    const TABLE = '{{lcc_register}}';
    const MAX_BYTES = 262144;
    const MAX_ROWS = 1000;

    private const FIELDS = ['site_id', 'week_start', 'stage', 'days_open', 'service_uses', 'notes'];
    private const HEADERS = [
        ['site_id', 'week_start', 'period', 'days_open', 'service_uses', 'notes'],
        ['site_id', 'week_start', 'period', 'days_open', 'drop_offs', 'notes'],
        ['punkt_id', 'tydzien_od', 'okres', 'dni_otwarcia', 'liczba_przyjec', 'uwagi'],
        ['sammelstelle_id', 'wochenbeginn', 'zeitraum', 'oeffnungstage', 'anlieferungen', 'anmerkungen'],
    ];
    private const PERIODS = [
        'ex_ante' => 'ex_ante', 'before' => 'ex_ante', 'przed' => 'ex_ante', 'vorher' => 'ex_ante',
        'mid_term' => 'mid_term', 'mid-term' => 'mid_term', 'during' => 'mid_term',
        'w_trakcie' => 'mid_term', 'w trakcie' => 'mid_term', 'waehrend' => 'mid_term', 'während' => 'mid_term',
        'ex_post' => 'ex_post', 'after' => 'ex_post', 'po' => 'ex_post', 'nachher' => 'ex_post',
    ];

    private $db;
    private $planner;

    public function __construct(CDbConnection $db)
    {
        $this->db = $db;
        $this->planner = new LccPlannerStore($db);
    }

    public function install()
    {
        if ($this->db->schema->getTable(self::TABLE)) {
            return;
        }
        try {
            $this->db->createCommand()->createTable(self::TABLE, [
                'campaign_id' => 'integer NOT NULL',
                // Stable case-sensitive key regardless of the database's text collation.
                'row_key' => 'char(64) NOT NULL',
                'site_id' => 'varchar(80) NOT NULL', 'week_start' => 'date NOT NULL',
                'stage' => 'varchar(12) NOT NULL', 'days_open' => 'integer',
                'service_uses' => 'integer', 'notes' => 'text NOT NULL',
                'PRIMARY KEY (campaign_id, row_key)',
            ]);
        } catch (CDbException $e) {
            if (!$this->db->schema->getTable(self::TABLE, true)) {
                throw $e;
            }
        }
    }

    /** Parse the published PL/EN/DE templates and the neutral service-use register. */
    public function parse($bytes)
    {
        if (!is_string($bytes) || strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('csv_size');
        }
        if (!mb_check_encoding($bytes, 'UTF-8') || strpos($bytes, "\0") !== false) {
            throw new InvalidArgumentException('csv_encoding');
        }
        if (strncmp($bytes, "\xEF\xBB\xBF", 3) === 0) {
            $bytes = substr($bytes, 3);
        }
        $bytes = str_replace(["\r\n", "\r"], "\n", $bytes);
        $headerEnd = strcspn($bytes, "\n");
        $header = substr($bytes, 0, $headerEnd);
        $delimiter = strpos($header, ';') !== false ? ';' : ',';
        $field = '(?:"(?:[^"]++|"")*+"|[^"' . $delimiter . '\n]*+)';
        $recordPattern = $field . '(?:' . $delimiter . $field . ')*+';
        $fields = str_getcsv($header, $delimiter, '"', '');
        if (!preg_match('~\A' . $recordPattern . '\z~', $header) || !in_array($fields, self::HEADERS, true)) {
            throw new InvalidArgumentException('csv_header');
        }

        // PHP's CSV reader silently accepts an unclosed or misplaced quotation mark.
        // Match complete CSV records first, including quoted notes with embedded newlines.
        $pattern = '~\G' . $recordPattern . '(?:\n|\z)~';
        $rows = [];
        for ($pos = $headerEnd + 1, $end = strlen($bytes); $pos < $end;) {
            $number = count($rows) + 2;
            if (!preg_match($pattern, $bytes, $record, 0, $pos)) {
                throw new InvalidArgumentException('csv_row:' . $number);
            }
            $pos += strlen($record[0]);
            $line = rtrim($record[0], "\n");
            if ($line === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                throw new InvalidArgumentException('csv_limit');
            }
            $values = str_getcsv($line, $delimiter, '"', '');
            if (count($values) !== count(self::FIELDS)) {
                throw new InvalidArgumentException('csv_row:' . $number);
            }
            $rows[] = array_combine(self::FIELDS, $values);
        }
        return array_values($this->checkedRows($rows));
    }

    private function checkedRows(array $rows)
    {
        if (!$rows) {
            throw new InvalidArgumentException('csv_empty');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new InvalidArgumentException('csv_limit');
        }
        $checked = [];
        foreach ($rows as $row) {
            $number = count($checked) + 2;
            if (!is_array($row) || array_diff(self::FIELDS, array_keys($row))) {
                throw new InvalidArgumentException('csv_row:' . $number);
            }
            $clean = $this->checkRow($row, $number);
            $key = hash('sha256', $clean['site_id'] . "\0" . $clean['week_start']);
            if (isset($checked[$key])) {
                throw new InvalidArgumentException('csv_duplicate:' . $number);
            }
            $checked[$key] = $clean;
        }
        return $checked;
    }

    private function checkRow(array $row, $number)
    {
        $error = 'csv_row:' . $number;
        foreach (['site_id', 'week_start', 'stage', 'notes'] as $column) {
            if (!is_string($row[$column]) || !mb_check_encoding($row[$column], 'UTF-8')) {
                throw new InvalidArgumentException($error);
            }
            $row[$column] = trim($row[$column]);
        }
        if ($row['site_id'] === '' || mb_strlen($row['site_id'], 'UTF-8') > 80
            || preg_match('/[\x00-\x1F\x7F]/', $row['site_id'])
            || mb_strlen($row['notes'], 'UTF-8') > 1000 || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $row['notes'])) {
            throw new InvalidArgumentException($error);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $row['week_start'])) {
            throw new InvalidArgumentException($error);
        }
        $week = DateTimeImmutable::createFromFormat('!Y-m-d', $row['week_start'], new DateTimeZone('UTC'));
        if (!$week || $week->format('Y-m-d') !== $row['week_start'] || $week->format('N') !== '1'
            || $row['week_start'] < '1000-01-01' || $row['week_start'] > '9999-12-25') {
            throw new InvalidArgumentException($error);
        }
        $stage = self::PERIODS[mb_strtolower($row['stage'], 'UTF-8')] ?? null;
        if ($stage === null) {
            throw new InvalidArgumentException($error);
        }
        $days = $this->countValue($row['days_open'], 7, $error);
        $uses = $this->countValue($row['service_uses'], 999999999, $error);
        if ($days === 0 && $uses > 0) {
            throw new InvalidArgumentException($error);
        }
        return [
            'site_id' => $row['site_id'], 'week_start' => $row['week_start'], 'stage' => $stage,
            'days_open' => $days, 'service_uses' => $uses, 'notes' => $row['notes'],
        ];
    }

    private function countValue($value, $maximum, $error)
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === null || $value === '') {
            return null;
        }
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^[0-9]{1,9}$/D', (string) $value)
            || (int) $value > $maximum) {
            throw new InvalidArgumentException($error);
        }
        return (int) $value;
    }

    private function requireCampaign($uid, $cid)
    {
        if ($this->planner->campaign($uid, $cid) === null) {
            throw new OutOfBoundsException('campaign');
        }
    }

    public function preview($uid, $cid, array $rows)
    {
        $this->requireCampaign($uid, $cid);
        return $this->diff($cid, $this->checkedRows($rows));
    }

    private function diff($cid, array $rows)
    {
        $existing = [];
        foreach (array_chunk(array_keys($rows), 150) as $keys) {
            $found = $this->db->createCommand()->select('*')->from(self::TABLE)
                ->where('campaign_id=:cid', [':cid' => $cid])->andWhere(['in', 'row_key', $keys])->queryAll();
            foreach ($found as $record) {
                // PDO may return database integers as strings, depending on the driver.
                $existing[$record['row_key']] = [
                    'site_id' => $record['site_id'], 'week_start' => $record['week_start'], 'stage' => $record['stage'],
                    'days_open' => $record['days_open'] === null ? null : (int) $record['days_open'],
                    'service_uses' => $record['service_uses'] === null ? null : (int) $record['service_uses'],
                    'notes' => $record['notes'],
                ];
            }
        }

        $result = ['new' => 0, 'changed' => 0, 'same' => 0, 'changes' => []];
        $signature = hash_init('sha256');
        foreach ($rows as $key => $row) {
            $previous = $existing[$key] ?? null;
            $change = $previous === null ? 'new' : ($previous === $row ? 'same' : 'changed');
            ++$result[$change];
            $result['changes'][] = $change;
            hash_update($signature, json_encode([$key, $previous], JSON_THROW_ON_ERROR));
        }
        $result['signature'] = hash_final($signature);
        return $result;
    }

    public function import($uid, $cid, array $rows, $expectedSignature = null)
    {
        $this->requireCampaign($uid, $cid);
        $rows = $this->checkedRows($rows);
        $tx = $this->db->beginTransaction();
        try {
            // Serialize imports for this campaign on MySQL, PostgreSQL and SQLite.
            $this->db->createCommand()->update(LccPlannerStore::CAMPAIGN,
                ['owner_uid' => new CDbExpression('owner_uid')], 'id=:cid AND owner_uid=:uid', [':cid' => $cid, ':uid' => $uid]);
            $this->requireCampaign($uid, $cid);
            $changes = $this->diff($cid, $rows);
            if ($expectedSignature !== null && !hash_equals($changes['signature'], (string) $expectedSignature)
                && $changes['same'] !== count($rows)) {
                throw new InvalidArgumentException('csv_stale');
            }
            $i = 0;
            foreach ($rows as $key => $row) {
                $change = $changes['changes'][$i++];
                if ($change === 'new') {
                    $this->db->createCommand()->insert(self::TABLE, ['campaign_id' => $cid, 'row_key' => $key] + $row);
                } elseif ($change === 'changed') {
                    $this->db->createCommand()->update(self::TABLE, $row, 'campaign_id=:cid AND row_key=:rowkey',
                        [':cid' => $cid, ':rowkey' => $key]);
                }
            }
            $tx->commit();
            return $changes;
        } catch (Throwable $error) {
            if ($tx->active) {
                $tx->rollback();
            }
            throw $error;
        }
    }

    public function summary($uid, $cid)
    {
        $this->requireCampaign($uid, $cid);
        $empty = ['rows' => 0, 'incomplete' => 0, 'numerator' => 0, 'denominator' => 0,
            'first' => null, 'last' => null, 'rate' => null];
        $summary = array_fill_keys(LccPlannerStore::STAGES, $empty);
        $complete = 'days_open IS NOT NULL AND service_uses IS NOT NULL';
        $columns = [
            'stage', 'COUNT(*) AS total_rows', 'MIN(week_start) AS first_week', 'MAX(week_start) AS last_week',
            "SUM(CASE WHEN $complete THEN 0 ELSE 1 END) AS incomplete_rows",
            "SUM(CASE WHEN $complete THEN service_uses ELSE 0 END) AS uses_total",
            "SUM(CASE WHEN $complete THEN days_open ELSE 0 END) AS days_total",
        ];
        $totals = $this->db->createCommand()->select($columns)->from(self::TABLE)
            ->where('campaign_id=:cid', [':cid' => $cid])->group('stage')->queryAll();
        foreach ($totals as $period) {
            $days = (int) $period['days_total'];
            $uses = (int) $period['uses_total'];
            $sunday = (new DateTimeImmutable($period['last_week'], new DateTimeZone('UTC')))->modify('+6 days');
            $summary[$period['stage']] = [
                'rows' => (int) $period['total_rows'], 'incomplete' => (int) $period['incomplete_rows'],
                'numerator' => $uses, 'denominator' => $days, 'first' => $period['first_week'],
                'last' => $sunday->format('Y-m-d'), 'rate' => $days ? $uses / $days : null,
            ];
        }
        return $summary;
    }
}
