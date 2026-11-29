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
        if (count($args) === 2 && $args[0] === 'revoke' && ctype_digit($args[1])) {
            $uid = User::model()->findByAttributes(['users_name' => 'lcc_coord_a'])->uid;
            Permission::model()->deleteAllByAttributes([
                'uid' => $uid, 'entity' => 'survey', 'entity_id' => (int) $args[1], 'permission' => 'surveycontent',
            ]);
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
