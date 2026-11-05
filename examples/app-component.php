<?php

// Merge this component definition into config/app.php AFTER installing the
// Composer package. Do not replace the rest of the application's config.
// The component follows the plugin's installed/enabled Project Config state.

use craft\helpers\App;
use intention\environmentusergroups\services\EnvironmentProjectConfig;

return [
    'components' => [
        'projectConfig' => function() {
            $config = App::projectConfigConfig();
            // Remain usable even after the Composer package is removed.
            if (class_exists(EnvironmentProjectConfig::class)) {
                $config['class'] = EnvironmentProjectConfig::class;
            }

            return Craft::createObject($config);
        },
    ],
];
