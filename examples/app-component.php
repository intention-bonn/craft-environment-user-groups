<?php

// Merge this component definition into config/app.php AFTER installing the
// Composer package. Do not replace the rest of the application's config.
// The explicit opt-in keeps existing behavior unless the env flag is true.

use craft\helpers\App;
use intention\environmentusergroups\services\EnvironmentProjectConfig;

return [
    'components' => [
        'projectConfig' => function() {
            $config = App::projectConfigConfig();
            if (App::env('PRESERVE_ENVIRONMENT_USER_GROUPS') === true) {
                $config['class'] = EnvironmentProjectConfig::class;
            }

            return Craft::createObject($config);
        },
    ],
];
