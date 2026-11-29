<?php
/** Synthetic staff for the disposable CE integration test only. */
class PlannerAccountsCommand extends CConsoleCommand
{
    public function run($args)
    {
        $password = (string) getenv('LCC_STAFF_PASSWORD');
        if (App()->db->tablePrefix !== 'lcc_test_' || strlen($password) < 20) {
            throw new RuntimeException('This command requires a disposable planner test database.');
        }
        if (count($args) === 2 && in_array($args[0], ['revoke', 'responses', 'revoke_responses'], true) && ctype_digit($args[1])) {
            $uid = User::model()->findByAttributes(['users_name' => 'lcc_coord_a'])->uid;
            if ($args[0] === 'responses') {
                $this->grant($uid, 'survey', (int) $args[1], 'responses', 'read');
            } else {
                Permission::model()->deleteAllByAttributes([
                    'uid' => $uid, 'entity' => 'survey', 'entity_id' => (int) $args[1],
                    'permission' => $args[0] === 'revoke' ? 'surveycontent' : 'responses',
                ]);
            }
            return;
        }
        if (count($args) === 3 && $args[0] === 'sample' && ctype_digit($args[1]) && ctype_digit($args[2])) {
            $this->sample((int) $args[1], (int) $args[2]);
            return;
        }
        if (count($args) === 1 && ctype_digit($args[0])) {
            $uid = User::model()->findByAttributes(['users_name' => 'lcc_coord_a'])->uid;
            $this->grant($uid, 'survey', (int) $args[0], 'surveycontent', 'read');
            return;
        }
        if ($args) {
            throw new InvalidArgumentException('Pass a numeric survey ID or leave arguments empty.');
        }
        foreach (['lcc_coord_a', 'lcc_coord_b', 'lcc_observer'] as $login) {
            $uid = User::insertUser($login, $password, 'Planner test staff', 1, $login . '@example.invalid');
            if (!$uid) {
                throw new RuntimeException('Could not create synthetic staff.');
            }
            $this->grant($uid, 'global', 0, 'auth_db', 'read');
            if ($login !== 'lcc_observer') {
                $this->grant($uid, 'global', 0, 'lcc_planner', 'create');
            }
        }
    }

    /** Seed the actual response table created by native activation, using the native CE version’s response column names. */
    private function sample($sid, $correct)
    {
        $survey = Survey::model()->findByPk($sid);
        if (!$survey || $survey->active !== 'Y' || $correct > 97) {
            throw new RuntimeException('Invalid synthetic survey or sample size.');
        }
        $columns = [];
        foreach (Question::model()->findAllByAttributes(['sid' => $sid, 'parent_qid' => 0]) as $q) {
            $columns[$q->title] = $q->getBasicFieldName();
        }
        foreach (['ELIG', 'PLACE', 'HOURS'] as $code) {
            if (!isset($columns[$code])) {
                throw new RuntimeException('Missing pilot question ' . $code);
            }
        }
        $date = '2026-10-01 10:00:00';
        $records = array_merge(array_fill(0, $correct, ['Y', 'A2', 'H3', $date]),
            array_fill(0, 97 - $correct, ['Y', 'A1', 'H1', $date]), [
                ['Y', 'DK', 'DK', $date], ['Y', 'A2', null, $date], ['Y', null, 'DK', $date],
                ['N', 'A2', 'H3', $date], ['REF', null, null, $date], ['Y', 'A2', 'H3', null],
            ]);
        // The 100 eligible completions include partially answered questionnaires and two overlapping DKs.
        $tx = App()->db->beginTransaction();
        foreach ($records as [$elig, $place, $hours, $submitted]) {
            App()->db->createCommand()->insert($survey->responsesTableName, [
                'startlanguage' => $survey->language, 'submitdate' => $submitted,
                $columns['ELIG'] => $elig, $columns['PLACE'] => $place, $columns['HOURS'] => $hours,
            ]);
        }
        $tx->commit();
    }

    private function grant($uid, $entity, $id, $name, $action)
    {
        $permission = new Permission();
        $permission->setAttributes([
            'uid' => $uid, 'entity' => $entity, 'entity_id' => $id, 'permission' => $name,
            'create_p' => (int) ($action === 'create'), 'read_p' => (int) ($action === 'read'),
            'update_p' => 0, 'delete_p' => 0, 'import_p' => 0, 'export_p' => 0,
        ], false);
        if (!$permission->save()) {
            throw new RuntimeException('Could not grant synthetic staff permission.');
        }
    }
}
