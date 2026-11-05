<?php

namespace intention\environmentusergroups\console\controllers;

use Craft;
use craft\console\Controller;
use intention\environmentusergroups\services\EnvironmentProjectConfig;
use yii\console\ExitCode;

class ConfigController extends Controller
{
    public $defaultAction = 'preview';

    /**
     * Reads both config sources, without applying changes or writing YAML.
     */
    public function actionPreview(): int
    {
        $config = Craft::$app->getProjectConfig();
        if (!$config instanceof EnvironmentProjectConfig) {
            $this->stderr("Environment group preservation is not configured at bootstrap.\n");
            return ExitCode::CONFIG;
        }

        if (!$config->isPreservationEnabled()) {
            $this->stderr("Environment User Groups must be installed and enabled. No configuration was applied.\n");
            return ExitCode::CONFIG;
        }

        $local = $config->get();
        $effective = $config->get(null, true);
        $localGroups = $local['users']['groups'] ?? null;
        if (!$config->isPreservationEnabled($effective)
            || ($effective['users']['groups'] ?? null) !== $localGroups) {
            $this->stderr("Group preservation check failed. Check whether incoming Project Config disables or removes the plugin. Nothing was applied.\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }

        $this->stdout(sprintf(
            "Preview only: %d environment groups preserved; only users.groups is overlaid.\n"
            . "Other settings remain deployment-owned. No configuration was applied.\n",
            count($localGroups ?? []),
        ));
        return ExitCode::OK;
    }
}
