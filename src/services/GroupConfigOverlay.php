<?php

namespace intention\environmentusergroups\services;

use UnexpectedValueException;

/**
 * Only users.groups is environment-owned. No file or database operations.
 */
final class GroupConfigOverlay
{
    public static function merge(array $incoming, array $environment): array
    {
        foreach ([$incoming, $environment] as $config) {
            if (array_key_exists('users', $config) && !is_array($config['users'])) {
                throw new UnexpectedValueException('Invalid users config; refusing to change it.');
            }
            if (isset($config['users']['groups']) && !is_array($config['users']['groups'])) {
                throw new UnexpectedValueException('Invalid users.groups config; refusing to change it.');
            }
        }

        // Replace the entire collection, rather than merging UUIDs. This also
        // preserves intentional deletions and an environment with zero groups.
        if (array_key_exists('groups', $environment['users'] ?? [])) {
            $incoming['users']['groups'] = $environment['users']['groups'];
        } else {
            unset($incoming['users']['groups']);
        }

        // Do not silently modify another setting to accommodate a staging-only
        // group. Fail before apply instead, so the operator can resolve it.
        $defaultGroup = $incoming['users']['defaultGroup'] ?? null;
        if ($defaultGroup && !isset($incoming['users']['groups'][$defaultGroup])) {
            throw new UnexpectedValueException(
                'users.defaultGroup refers to a group absent on this environment. '
                . 'Resolve that reference before applying config; no fallback was selected.',
            );
        }

        $requiredGroups = $incoming['users']['require2fa'] ?? null;
        if (is_array($requiredGroups)) {
            foreach ($requiredGroups as $uid) {
                if ($uid === 'admins') {
                    continue;
                }
                if (!is_string($uid) || !isset($incoming['users']['groups'][$uid])) {
                    throw new UnexpectedValueException(
                        'users.require2fa refers to a group absent on this environment. '
                        . 'Resolve that reference before applying config.',
                    );
                }
            }
        }

        return $incoming;
    }
}
