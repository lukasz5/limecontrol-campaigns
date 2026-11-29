<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Calculate stage totals directly in the active LimeSurvey response table. */
final class LccSurveyIndicator
{
    private static function noResult($state)
    {
        return ['state' => $state, 'numerator' => null, 'denominator' => null, 'missing' => null, 'unknown' => null];
    }

    public static function calculate($uid, $sid, array $definition)
    {
        if (!$sid) {
            return self::noResult('unlinked');
        }
        $sid = filter_var($sid, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$sid || (int) $uid < 1) {
            return self::noResult('forbidden');
        }
        try {
            $permissions = Permission::model();
            if (!$permissions->hasSurveyPermission($sid, 'surveycontent', 'read', $uid)
                || !$permissions->hasSurveyPermission($sid, 'responses', 'read', $uid)) {
                return self::noResult('forbidden');
            }

            $rule = [];
            foreach (['q1', 'a1', 'q2', 'a2', 'filter_q', 'filter_a', 'dk'] as $key) {
                $value = $definition[$key] ?? ($key === 'dk' ? 'DK' : '');
                if (!is_string($value)) {
                    return self::noResult('mapping');
                }
                $rule[$key] = trim($value);
            }
            if ($rule['q1'] === '' && $rule['a1'] === '') {
                return self::noResult('unconfigured');
            }
            if ($rule['q1'] === '' || $rule['a1'] === ''
                || (($rule['q2'] === '') !== ($rule['a2'] === ''))
                || (($rule['filter_q'] === '') !== ($rule['filter_a'] === ''))) {
                return self::noResult('mapping');
            }
            $survey = Survey::model()->findByPk($sid);
            if (!$survey) {
                return self::noResult('unavailable');
            }
            if ($survey->active !== 'Y') {
                return self::noResult('inactive');
            }
            $db = App()->db;
            $table = $survey->getResponsesTableName();
            $schema = $db->schema->getTable($table);
            if (!$schema || !isset($schema->columns['submitdate'])) {
                return self::noResult('unavailable');
            }

            $required = [[$rule['q1'], $rule['a1']]];
            if ($rule['q2'] !== '') {
                $required[] = [$rule['q2'], $rule['a2']];
            }
            $success = [];
            $missing = [];
            $unknown = [];
            $params = [];
            $used = [];
            foreach ($required as $i => [$code, $answer]) {
                $field = self::resolveField($db, $schema, $sid, $code, $answer);
                if (!$field || isset($used[$code]) || $answer === $rule['dk']) {
                    return self::noResult('mapping');
                }
                $used[$code] = true;
                $column = $field['column'];
                $success[] = "$column = :answer$i";
                $params[":answer$i"] = $answer;
                $missing[] = "($column IS NULL OR $column = '')";
                if ($rule['dk'] !== '' && in_array($rule['dk'], $field['options'], true)) {
                    $unknown[] = "$column = :unknown$i";
                    $params[":unknown$i"] = $rule['dk'];
                }
            }
            $where = 'submitdate IS NOT NULL';
            if ($rule['filter_q'] !== '') {
                $filter = self::resolveField($db, $schema, $sid, $rule['filter_q'], $rule['filter_a']);
                if (!$filter || isset($used[$rule['filter_q']])) {
                    return self::noResult('mapping');
                }
                $where .= ' AND ' . $filter['column'] . ' = :eligible';
                $params[':eligible'] = $rule['filter_a'];
            }

            $select = [
                'COUNT(*) AS n_eligible',
                'COUNT(CASE WHEN ' . implode(' AND ', $success) . ' THEN 1 END) AS n_success',
                'COUNT(CASE WHEN ' . implode(' OR ', $missing) . ' THEN 1 END) AS n_missing',
                $unknown ? 'COUNT(CASE WHEN ' . implode(' OR ', $unknown) . ' THEN 1 END) AS n_unknown' : 'COUNT(CASE WHEN 1 = 0 THEN 1 END) AS n_unknown',
            ];
            $row = $db->createCommand()->select($select)->from($table)->where($where)->queryRow(true, $params);
            return ['state' => 'ok', 'numerator' => (int) $row['n_success'], 'denominator' => (int) $row['n_eligible'],
                'missing' => (int) $row['n_missing'], 'unknown' => (int) $row['n_unknown'], 'source_id' => $sid];
        } catch (CDbException $e) {
            // Survey deactivation/deletion can drop or rename the response table between reads.
            return self::noResult('unavailable');
        }
    }

    private static function resolveField($db, $schema, $sid, $code, $answer)
    {
        $questions = Question::model()->findAllByAttributes(['sid' => $sid, 'parent_qid' => 0, 'title' => $code]);
        if (count($questions) !== 1) {
            return null;
        }
        $question = $questions[0];
        if ($question->title !== $code || $question->encrypted === 'Y') {
            return null;
        }
        switch ($question->type) {
            case 'L': // list (radio)
            case '!': // list (dropdown)
                $options = $db->createCommand()->select('code')->from('{{answers}}')
                    ->where('qid = :qid AND scale_id = 0', [':qid' => (int) $question->qid])->queryColumn();
                $options = array_map('strval', $options);
                break;
            case 'Y':
                $options = ['Y', 'N'];
                break;
            case '5':
                $options = ['1', '2', '3', '4', '5'];
                break;
            default:
                return null;
        }
        $name = $question->getBasicFieldName();
        // CE6 uses SID-X-GID-X-QID and CE7 uses Q followed by the question ID.
        if (!in_array($answer, $options, true) || !preg_match('/^(?:[0-9]+X[0-9]+X[0-9]+|Q[0-9]+)$/D', $name)
            || !isset($schema->columns[$name])) {
            return null;
        }
        $column = $db->quoteColumnName($name);
        // Answer codes are identifiers. MySQL defaults to case-insensitive comparisons.
        if ($db->getDriverName() === 'mysql') {
            $column = 'BINARY ' . $column;
        }
        return ['column' => $column, 'options' => $options];
    }
}
