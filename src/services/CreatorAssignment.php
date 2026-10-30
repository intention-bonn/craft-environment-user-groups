<?php

namespace intention\environmentusergroups\services;

use craft\db\Table;
use craft\elements\User;
use craft\models\UserGroup;
use craft\records\UserPermission;
use craft\records\UserPermission_User;
use craft\events\UserPermissionsEvent;
use craft\services\UserPermissions;
use RuntimeException;
use yii\db\Connection;
use yii\db\Query;

/** Grants the new group's creator one direct, native assignment permission. */
final class CreatorAssignment
{
    public function __construct(private UserPermissions $permissions, private Connection $db)
    {
    }

    public function grant(User $creator, UserGroup $group): bool
    {
        if ($creator->admin) {
            return true;
        }
        if ($creator->id === null || $group->id === null || $group->uid === null) {
            throw new RuntimeException('Creator assignment requires a saved user and group.');
        }

        // Assignment is nested under these native permissions. Do not grant
        // unrelated user editing rights implicitly or save an orphaned child.
        if (!$creator->can('viewUsers') || !$creator->can('editUsers')) {
            return false;
        }

        // The registry may have been built before the new group existed.
        $this->permissions->reset();
        $permission = strtolower('assignUserGroup:' . $group->uid);

        try {
            $changed = $this->db->transaction(function() use ($creator, $permission): bool {
                // Add one native permission link rather than rewriting the user's
                // full list. Native saveUserPermissions() expands nested parent
                // rights, which could make inherited View/Edit users permanent.
                $record = UserPermission::findOne(['name' => $permission]);
                if ($record === null) {
                    $record = new UserPermission(['name' => $permission]);
                    if (!$record->save()) {
                        throw new RuntimeException('Could not create the group assignment permission.');
                    }
                }
                if (UserPermission_User::findOne(['userId' => $creator->id, 'permissionId' => $record->id]) !== null) {
                    return false;
                }
                $link = new UserPermission_User(['userId' => $creator->id, 'permissionId' => $record->id]);
                if (!$link->save()) {
                    throw new RuntimeException('Could not grant assignment access to the group creator.');
                }
                return true;
            });
        } finally {
            $this->permissions->reset();
        }

        if ($changed) {
            $direct = (new Query())
                ->select(['p.name'])
                ->from(['p' => Table::USERPERMISSIONS])
                ->innerJoin(['pu' => Table::USERPERMISSIONS_USERS], '[[pu.permissionId]] = [[p.id]]')
                ->where(['pu.userId' => $creator->id])
                ->column($this->db);
            $this->permissions->trigger(UserPermissions::EVENT_AFTER_SAVE_USER_PERMISSIONS, new UserPermissionsEvent([
                'userId' => $creator->id,
                'permissions' => $direct,
            ]));
        }
        return true;
    }
}
