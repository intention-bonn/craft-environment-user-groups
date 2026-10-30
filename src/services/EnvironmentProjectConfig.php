<?php

namespace intention\environmentusergroups\services;

use Craft;
use craft\models\ReadOnlyProjectConfigData;
use craft\services\ProjectConfig;
use yii\base\NotSupportedException;

/**
 * Opt-in bootstrap component. Everything except the incoming users.groups
 * subtree is handled by the original Craft implementation.
 */
class EnvironmentProjectConfig extends ProjectConfig
{
    private bool $groupChangesAllowed = false;

    /**
     * Only the plugin's authorized group actions opt into this scope. The
     * general config flag and the native settings controllers stay untouched.
     */
    public function withGroupChanges(callable $callback): mixed
    {
        $previous = $this->groupChangesAllowed;
        $this->groupChangesAllowed = true;
        try {
            return $callback();
        } finally {
            $this->groupChangesAllowed = $previous;
        }
    }

    public function set(string $path, mixed $value, ?string $message = null, bool $updateTimestamp = true, bool $force = false): bool
    {
        if (!$this->groupChangesAllowed) {
            return parent::set($path, $value, $message, $updateTimestamp, $force);
        }

        // Native save/delete writes one UUID; permissions are a separate write.
        // Never permit users, users.groups, arbitrary children, or sibling paths.
        if (!preg_match('/^users\.groups\.[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}(?:\.permissions)?$/iD', $path)) {
            throw new NotSupportedException('Only an individual user group and its permissions may be changed in this scope.');
        }

        $readOnly = $this->readOnly;
        $this->readOnly = false;
        try {
            return parent::set($path, $value, $message, $updateTimestamp, $force);
        } finally {
            $this->readOnly = $readOnly;
        }
    }

    protected function getExternalConfig(): ReadOnlyProjectConfigData
    {
        $incoming = parent::getExternalConfig();

        // A brand-new installation has no environment state to preserve.
        if (!Craft::$app->getIsInstalled()) {
            return $incoming;
        }

        return new ReadOnlyProjectConfigData(
            GroupConfigOverlay::merge($incoming->export(), $this->getInternalConfig()->export()),
            $this,
        );
    }

    public function applyConfigChanges(array $configData): void
    {
        if (Craft::$app->getIsInstalled()) {
            $configData = GroupConfigOverlay::merge($configData, $this->getInternalConfig()->export());
        }

        parent::applyConfigChanges($configData);
    }
}
