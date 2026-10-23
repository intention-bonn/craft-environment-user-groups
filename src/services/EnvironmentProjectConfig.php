<?php

namespace intention\environmentusergroups\services;

use Craft;
use craft\models\ReadOnlyProjectConfigData;
use craft\services\ProjectConfig;

/**
 * Opt-in bootstrap component. Everything except the incoming users.groups
 * subtree is handled by the original Craft implementation.
 */
class EnvironmentProjectConfig extends ProjectConfig
{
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
