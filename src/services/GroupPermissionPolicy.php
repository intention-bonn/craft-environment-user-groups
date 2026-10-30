<?php

namespace intention\environmentusergroups\services;

/** Limits delegated group managers to their own permissions. */
final class GroupPermissionPolicy
{
    public const MANAGE_PERMISSION = 'environmentUserGroups:manage';

    public static function canAssign(string $permission, bool $isAdmin, callable $hasPermission): bool
    {
        if ($isAdmin) {
            return true;
        }

        // Only admins may delegate management itself, including through groups.
        return strcasecmp($permission, self::MANAGE_PERMISSION) !== 0
            && $hasPermission($permission);
    }

    public static function canManageGroup(array $permissions, bool $isAdmin, callable $hasPermission): bool
    {
        foreach ($permissions as $permission) {
            if (!is_string($permission) || !self::canAssign($permission, $isAdmin, $hasPermission)) {
                return false;
            }
        }
        return true;
    }

    public static function filterPermissionGroups(array $groups, bool $isAdmin, callable $hasPermission): array
    {
        $filtered = [];
        foreach ($groups as $group) {
            $group['permissions'] = self::filterPermissions($group['permissions'], $isAdmin, $hasPermission);
            if ($group['permissions'] !== []) {
                $filtered[] = $group;
            }
        }
        return $filtered;
    }

    private static function filterPermissions(array $permissions, bool $isAdmin, callable $hasPermission): array
    {
        $filtered = [];
        foreach ($permissions as $name => $properties) {
            if (!self::canAssign($name, $isAdmin, $hasPermission)) {
                continue;
            }
            if (isset($properties['nested'])) {
                $properties['nested'] = self::filterPermissions($properties['nested'], $isAdmin, $hasPermission);
            }
            $filtered[$name] = $properties;
        }
        return $filtered;
    }
}
