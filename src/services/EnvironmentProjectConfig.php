<?php

namespace intention\environmentusergroups\services;

use Craft;
use craft\models\ReadOnlyProjectConfigData;
use craft\services\ProjectConfig;
use yii\base\NotSupportedException;

/**
 * Bootstrap component activated by the plugin registration. Everything except
 * the incoming users.groups subtree uses the original Craft implementation.
 */
class EnvironmentProjectConfig extends ProjectConfig
{
    private const PLUGIN_HANDLE = 'environment-user-groups';

    private bool $groupChangesAllowed = false;

    /** Read config directly: loading the plugin service here would recurse. */
    public function isPreservationEnabled(?array $config = null): bool
    {
        if (!Craft::$app->getIsInstalled()) {
            return false;
        }

        $general = Craft::$app->getConfig()->getGeneral();
        $disabled = $general->disabledPlugins;
        if ($general->safeMode || $disabled === '*'
            || (is_array($disabled) && in_array(self::PLUGIN_HANDLE, $disabled, true))) {
            return false;
        }

        $config ??= $this->getCurrentWorkingConfig()->export();
        return ($config['plugins'][self::PLUGIN_HANDLE]['enabled'] ?? false) === true;
    }

    /**
     * Only the plugin's authorized group actions opt into this scope. The
     * general config flag and the native settings controllers stay untouched.
     */
    public function withGroupChanges(callable $callback): mixed
    {
        if (!$this->isPreservationEnabled()) {
            throw new NotSupportedException('Environment User Groups must be installed and enabled before managing groups.');
        }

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

        // Use the incoming registration so installation, disabling and removal
        // take effect during this same apply, regardless of event ordering.
        if (!$this->isPreservationEnabled($incoming->export())) {
            return $incoming;
        }

        return new ReadOnlyProjectConfigData(
            GroupConfigOverlay::merge($incoming->export(), $this->getInternalConfig()->export()),
            $this,
        );
    }

    public function applyConfigChanges(array $configData): void
    {
        if ($this->isPreservationEnabled($configData)) {
            $configData = GroupConfigOverlay::merge($configData, $this->getInternalConfig()->export());
        }

        parent::applyConfigChanges($configData);
    }
}
