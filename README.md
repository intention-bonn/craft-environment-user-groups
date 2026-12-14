# Environment User Groups

Manage native Craft user groups independently on each environment. Deployments
preserve the target environment's groups and permissions while applying other
Project Config changes normally.

Clients can manage groups without enabling all administrative settings, including
when `allowAdminChanges=false`.

## Requirements

- Craft CMS **Pro 5.8.23 or later within Craft 5.x** (`^5.8.23`).
- PHP **8.2 or later within PHP 8.x** (`^8.2`).

## Installation

Set up the plugin in your local Craft project before deploying it.
**All three steps are required**, including the configuration in step 2.

### 1. Install the Composer package

Until the public release is available, your project needs an existing Composer
source for this package. Public installation will be available after publication.

```sh
composer require intention/craft-environment-user-groups:^1.0
```

With DDEV, use `ddev composer` instead of `composer` and `ddev craft` instead of
`php craft` in the commands below.

### 2. Configure `config/app.php`

Merge the following into your existing `config/app.php`, keeping your existing
application ID, modules and other components. If you already customize
`projectConfig`, combine the configurations instead of replacing it wholesale.

```php
<?php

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
```

Use `config/app.php` so the configuration applies to both web and CLI requests.
The component must be configured before Craft loads its Project Config listeners;
installing the plugin alone is insufficient. No ENV switch is needed.

### 3. Install and verify the plugin in Craft

```sh
php craft plugin/install environment-user-groups
php craft environment-user-groups/config/preview
php craft project-config/diff
```

The preview command checks preservation without applying changes. Zero preserved
groups is valid if the environment has no groups. Review the diff before deployment.

Commit your project's `composer.json`, `composer.lock`, `config/app.php` and the
plugin registration in `config/project/`. On deployment, the Composer package and
component configuration must be available **before `project-config/apply` runs**,
and the incoming Project Config must register the plugin as enabled. Use your
normal deployment workflow and [test it on staging](docs/guide.md#test-a-deployment-on-staging).

## First steps

Open **User Groups** in the Control Panel sidebar to create or edit groups.
Assign users through Craft's existing **Users** screens.

For non-admin users, grant:

- **Access the control panel**.
- **Access Environment User Groups**.
- **Environment User Groups → Manage environment user groups**.
- **View users**, **Edit users** and the relevant group assignment permissions
  if they need to assign users to groups.

Managers can only assign permissions they already hold. See the
[detailed permissions guide](docs/guide.md#granting-a-client-access).

## Deployment behavior

- Existing environments keep their own groups and group permissions.
- Other Project Config settings continue to deploy normally.
- Fresh Craft installations use incoming groups as initial seed data.
- Group YAML files still appear in Git; the plugin changes how they are applied.
- Disabling or uninstalling the plugin restores native group handling on later
  config applies. Database restores can overwrite groups and memberships.

See the [detailed guide](docs/guide.md) for deployment behavior, updates,
troubleshooting and development, or the [changelog](CHANGELOG.md) for releases.

## License

Copyright © intention Werbeagentur GmbH. Licensed under the
[Craft License](LICENSE.md).
