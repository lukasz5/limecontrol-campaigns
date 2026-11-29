<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Compare annual editions using their live reports and the coordinator's current survey permissions. */
final class LccCampaignSeries
{
    private $db;

    public function __construct(CDbConnection $db)
    {
        $this->db = $db;
    }

    public function build($uid, $cid, ?array $selectedIds = null)
    {
        $family = $this->family($uid, $cid);
        $selected = $family;
        if ($selectedIds !== null) {
            $selected = [];
            foreach ($selectedIds as $raw) {
                if ((!is_string($raw) && !is_int($raw)) || !ctype_digit((string) $raw) || (int) $raw < 1) {
                    throw new InvalidArgumentException('edition_selection');
                }
                if (!isset($family[$raw])) {
                    throw new OutOfBoundsException('campaign');
                }
                $selected[$raw] = true;
            }
            $selected = array_intersect_key($family, $selected);
        }

        $report = new LccCampaignReport($this->db);
        $byYear = [];
        $surveys = [];
        $measures = [];
        $rules = [];
        foreach ($selected as $id => $edition) {
            $data = $report->build($uid, $id);
            $rules[$id] = $data['rule'];
            $totalItems = count($data['unassigned']);
            foreach ($data['stages'] as $stage => $row) {
                $items = count($row['entries']);
                $totalItems += $items;
                $measures[$id][$stage] = $this->costs($row['budget'], $items, $row['to'] !== null);
                foreach (['survey', 'register'] as $metric) {
                    $measure = $row[$metric];
                    $state = $measure['state'];
                    if ($metric === 'survey' && $state === 'ok' && $measure['value'] === null) {
                        $state = 'no_sample';
                    }
                    $measures[$id][$stage][$metric] = ['value' => $measure['value'], 'state' => $state];
                }
                $sid = LccCampaignEditions::readableSource($row);
                if ($sid !== null) {
                    $surveys[$sid][$id] = true;
                    $measures[$id][$stage]['survey']['source'] = $sid;
                }
            }
            $measures[$id]['total'] = $this->costs($data['budget'], $totalItems, true);
            if ($edition['year'] !== null) {
                $byYear[$edition['year']][] = $id;
            }
        }
        $rows = [];
        foreach (array_merge(['total'], LccPlannerStore::STAGES) as $stage) {
            $metrics = $stage === 'total' ? ['planned', 'actual'] : ['survey', 'register', 'planned', 'actual'];
            foreach ($metrics as $metric) {
                foreach ($selected as $id => $edition) {
                    $cell = $measures[$id][$stage][$metric];
                    [$priorId, $reason] = $this->priorEdition($edition['year'], $byYear);
                    $delta = null;
                    if ($priorId !== null) {
                        $prior = $measures[$priorId][$stage][$metric];
                        $reason = $this->differenceState($metric, $cell, $prior, $surveys, $rules[$id], $rules[$priorId],
                            $edition['currency'], $selected[$priorId]['currency']);
                        if ($reason === 'ok') {
                            $delta = in_array($metric, ['planned', 'actual'], true)
                                ? $this->moneyDifference($cell['value'], $prior['value']) : $cell['value'] - $prior['value'];
                        }
                    }
                    $rows[] = [
                        'id' => $id, 'name' => $edition['name'], 'year' => $edition['year'], 'stage' => $stage,
                        'metric' => $metric, 'indicator' => $metric === 'survey' ? $rules[$id]['name'] : '',
                        'unit' => ['survey' => 'percent', 'register' => 'per_day'][$metric] ?? $edition['currency'],
                        'value' => $cell['value'], 'state' => $cell['state'], 'delta' => $delta, 'delta_state' => $reason,
                        'previous_year' => $priorId === null ? null : $selected[$priorId]['year'],
                    ];
                }
            }
        }
        return ['family' => array_values($family), 'editions' => array_values($selected), 'rows' => $rows];
    }

    /** Include siblings as well as ancestors and descendants. Never follow a link outside the owner's campaigns. */
    private function family($uid, $cid)
    {
        $campaigns = $this->db->createCommand()->select('c.id, c.name, c.currency, e.source_id')
            ->from(LccPlannerStore::CAMPAIGN . ' c')->leftJoin(LccCampaignEditions::TABLE . ' e',
                'e.campaign_id=c.id AND e.owner_uid=c.owner_uid')->where('c.owner_uid=:uid', [':uid' => $uid])->queryAll();
        $owned = array_column($campaigns, null, 'id');
        if (!isset($owned[$cid])) {
            throw new OutOfBoundsException('campaign');
        }
        $neighbours = [];
        foreach ($campaigns as $campaign) {
            $source = $campaign['source_id'];
            if ($source !== null && isset($owned[$source])) {
                $neighbours[$campaign['id']][] = $source;
                $neighbours[$source][] = $campaign['id'];
            }
        }
        $family = [];
        $queue = [$cid];
        while ($queue) {
            $id = (int) array_pop($queue);
            if (isset($family[$id])) {
                continue;
            }
            $family[$id] = ['id' => $id, 'name' => $owned[$id]['name'], 'currency' => $owned[$id]['currency'],
                'start_date' => null, 'year' => null];
            foreach ($neighbours[$id] ?? [] as $next) {
                $queue[] = $next;
            }
        }
        // Same date basis as repeat(): the first stage, start or due date in the complete plan.
        $ids = array_keys($family);
        $sources = [LccPlannerStore::STAGE => ['stage_date'], LccPlannerStore::ENTRY => ['start_date', 'due_date']];
        foreach ($sources as $table => $fields) {
            $select = ['campaign_id'];
            foreach ($fields as $field) {
                $select[] = "MIN($field) AS $field";
            }
            $dates = $this->db->createCommand()->select($select)->from($table)
                ->where(['in', 'campaign_id', $ids])->group('campaign_id')->queryAll();
            foreach ($dates as $row) {
                $id = $row['campaign_id'];
                foreach ($fields as $field) {
                    if ($row[$field] !== null && ($family[$id]['start_date'] === null || $row[$field] < $family[$id]['start_date'])) {
                        $family[$id]['start_date'] = $row[$field];
                        $family[$id]['year'] = (int) substr($row[$field], 0, 4);
                    }
                }
            }
        }
        uasort($family, static function ($a, $b) {
            return [$a['start_date'] === null, $a['start_date'], $a['id']] <=> [$b['start_date'] === null, $b['start_date'], $b['id']];
        });
        return $family;
    }

    private function costs(array $budget, $items, $dated)
    {
        if (!$dated) {
            $missing = ['value' => null, 'state' => 'no_period'];
            return ['planned' => $missing, 'actual' => $missing];
        }
        $unknown = $budget['unknown'];
        $pending = $unknown > 0 && $unknown === $items;
        return [
            'planned' => ['value' => $budget['planned'], 'state' => 'ok'],
            'actual' => ['value' => $pending ? null : $budget['actual'], 'state' => $pending ? 'pending' : ($unknown ? 'partial' : 'ok')],
        ];
    }

    private function priorEdition($year, array $byYear)
    {
        if ($year === null) {
            return [null, 'undated'];
        }
        $prior = $byYear[$year - 1] ?? [];
        if (count($byYear[$year]) !== 1 || count($prior) > 1) {
            return [null, 'ambiguous_year'];
        }
        if (!$prior) {
            return [null, $year === array_key_first($byYear) ? 'first' : 'year_gap'];
        }
        return [$prior[0], 'ok'];
    }

    private function differenceState($metric, array $cell, array $prior, array $surveys, array $rule, array $priorRule, $currency, $priorCurrency)
    {
        if ($metric === 'survey' && ($cell['state'] === 'reused' || $prior['state'] === 'reused')) {
            return 'survey_reused';
        }
        if ($cell['state'] !== 'ok' || $prior['state'] !== 'ok') {
            return 'unavailable';
        }
        if ($metric === 'survey') {
            foreach ([$cell, $prior] as $reading) {
                if (isset($reading['source']) && count($surveys[$reading['source']]) > 1) {
                    return 'survey_reused';
                }
            }
            if (!LccCampaignEditions::sameRule($rule, $priorRule)) {
                return 'rule_changed';
            }
        } elseif ($metric !== 'register' && $currency !== $priorCurrency) {
            return 'currency_mismatch';
        }
        return 'ok';
    }

    private function moneyDifference($amount, $prior)
    {
        $minor = (int) str_replace('.', '', $amount) - (int) str_replace('.', '', $prior);
        return ($minor < 0 ? '-' : '') . intdiv(abs($minor), 100) . '.' . str_pad((string) (abs($minor) % 100), 2, '0', STR_PAD_LEFT);
    }
}
