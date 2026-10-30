# Environment User Groups

Manage native Craft user groups separately on each environment. Clients can
create groups, configure their permissions and assign users without enabling
all administrative settings or deploying each group change.

On an existing environment, deployment preserves that environment's groups and
group permissions. The rest of Project Config continues to come from the
repository.

**Installation requires all three: the Composer package, the `projectConfig`
component in `config/app.php`, and `PRESERVE_ENVIRONMENT_USER_GROUPS=true`.**
Installing or enabling the plugin alone does not activate preservation.

## Requirements

- PHP 8.2 or later, within the package's `^8.2` constraint.
- Craft CMS Pro, version 5.11.4 or later within the 5.11.x series.
- Access to intention's private Composer registry.
- The preservation component and environment flag enabled for both web and CLI.

Other Craft versions are not currently supported by the Composer constraint.

## Installation

Run these steps in your Craft project, not in this standalone plugin repository.
Set up and verify the plugin locally before deploying it to staging or production.

### 1. Configure the Composer repository

If your project already uses intention's Composer registry, keep that
configuration. Otherwise, add this entry to the existing `repositories` array
in the project's `composer.json`:

```json
{
  "type": "composer",
  "url": "https://git.intention.de/api/v4/group/226/-/packages/composer/"
}
```

Use your existing GitLab/Composer authentication setup. Do not commit access
tokens to the project or this plugin repository.

### 2. Install the package

```sh
composer require intention/craft-environment-user-groups:0.3.2
```

With DDEV:

```sh
ddev composer require intention/craft-environment-user-groups:0.3.2
```

This installs the package and its autoloader. It does not replace the following
bootstrap configuration step.

### 3. Add the required component to `config/app.php`

**This step is mandatory.** The component must be configured at application
bootstrap, before Craft registers its Project Config listeners. The plugin
cannot safely register it later from its own `init()` method.

Merge the following into your existing `config/app.php`. Preserve your existing
application ID, modules and other components. If you already customize the
`projectConfig` component, combine those settings deliberately instead of
replacing that factory wholesale.

```php
<?php

use craft\helpers\App;
use intention\environmentusergroups\services\EnvironmentProjectConfig;

return [
    'id' => App::env('APP_ID') ?: 'CraftCMS',
    // Keep your other existing application configuration here.
    'components' => [
        // Keep your other existing components here.
        'projectConfig' => function() {
            $config = App::projectConfigConfig();

            if (App::env('PRESERVE_ENVIRONMENT_USER_GROUPS') === true) {
                $config['class'] = EnvironmentProjectConfig::class;
            }

            return Craft::createObject($config);
        },
    ],
];
```

The factory starts from Craft's own component configuration. It retains the
normal read-only and automatic YAML-writing settings and changes the component
class only when the flag is true. See also [the component example](examples/app-component.php).

Use `config/app.php`, rather than only `app.web.php`, so deployment commands
and Control Panel requests use the same preservation policy.

### 4. Enable preservation on each environment

Add this to the project's `.env` or equivalent environment configuration:

```dotenv
PRESERVE_ENVIRONMENT_USER_GROUPS=true
```

Set it independently on local, staging and production wherever groups should
remain environment-specific. The flag must be visible to **both PHP web requests
and the CLI process used by deployment**.

Leave your existing `allowAdminChanges` setting as it is. The plugin's group
screen works with `allowAdminChanges=false`; enabling all administrative changes
is unnecessary.

### 5. Register the plugin in Craft

On your local development environment:

```sh
php craft plugin/install environment-user-groups
```

With DDEV:

```sh
ddev craft plugin/install environment-user-groups
```

Craft adds its normal plugin registration to Project Config. Commit the project
changes needed for deployment: `composer.json`, `composer.lock`, `config/app.php`
and the generated plugin registration in `config/project/`. The environment
flag belongs in each environment's configuration, not in Git.

On existing target environments, use the project's normal plugin/dependency and
Project Config deployment workflow. The package and `app.php` configuration must
be available, and the flag enabled, **before `project-config/apply` runs**. Do not
unlock production settings just to run the local installation command there.

### 6. Verify the setup

```sh
php craft environment-user-groups/config/preview
php craft project-config/diff
```

With DDEV:

```sh
ddev craft environment-user-groups/config/preview
ddev craft project-config/diff
```

`preview` checks the configured component and reads the effective configuration;
it does not apply changes. A result of **0 environment groups preserved** is
valid when that environment has no groups. A successful preview alone does not
replace the deployment test below.

## Using the Control Panel

Open **User Groups** in the Control Panel sidebar, or visit:

```text
/admin/environment-user-groups
```

Replace `admin` if your project uses a different CP trigger. Use the plugin's
screen to create, edit and delete groups. Native
**Settings → Users → User Groups** stays read-only when `allowAdminChanges=false`.

The forms use native Craft and registered plugin permissions. Group changes
require authenticated CP requests, POST, native CSRF validation and an elevated
session; Craft may ask the user to confirm their password. Deletion has a
separate confirmation screen.

Memberships are managed through Craft's existing **Users** screens. Creating a
group does not automatically add its creator or any other user as a member.

## Granting a client access

As an admin, open **Users → the client → Permissions** and grant:

| Permission | Purpose |
| --- | --- |
| Access the control panel | Log in to the CP. |
| Access Environment User Groups | Open the plugin. |
| Environment User Groups → Manage environment user groups | Create, edit and delete environment groups. |
| View users and Edit users | Use Craft's user-management screens to assign users. |

The custom permission handle is `environmentUserGroups:manage`. It can be
assigned directly to a user or through a group. Admins retain their normal full
access. No existing non-admin user receives the new permission automatically.

Delegated managers can:

- Assign permissions they already hold, including the management permission.
- See, edit and delete groups whose permissions they can manage, including their
  own role and groups created by someone else.
- Delegate management by granting `environmentUserGroups:manage` to a group.

They cannot assign permissions they do not hold or change groups containing
higher permissions. Both the picker and server-side checks enforce this rule.
Editing or deleting one's own role can remove one's access, as with ordinary
native Craft permission changes.

### Automatic assignment rights for creators

When a non-admin creates a group through this plugin and already has **View
users** and **Edit users**, the creator automatically receives the direct native
permission `assignUserGroup:<new group UUID>`. They can then assign users to that
specific group and see its assignment permission in the picker.

This right belongs to the creator individually. The checkbox on the group's
permission form determines whether **all members of the group** also receive it;
that checkbox is not selected automatically. The creator can select it to
delegate the right through the group.

Only one native permission link is added in a transaction. Existing direct
permissions are preserved, inherited role permissions are not copied into
permanent direct grants, and other users and memberships remain unchanged.
Admin creators already have access and need no extra grant.

If View/Edit users permissions are missing, the group is saved and a notice
explains the prerequisite. Those broader permissions are not granted implicitly.

This applies to new groups, not edits of old ones. Native groups do not record
their creator, so existing groups are not backfilled. For an older group, an
admin can grant the intended user **Assign users to “group name”** once from
that user's Permissions tab.

## What happens during deployment?

The component overlays only **`users.groups`** in the incoming Project Config,
using the target environment's internal Project Config as the source. It
replaces the complete group collection rather than merging group UUIDs.

| Scenario on an existing target environment | Result |
| --- | --- |
| A local-only group is included in the deployed YAML | It is not added to staging/production. |
| A group exists only on production | It remains on production after deployment. |
| Someone changes a group's permissions on production | Production keeps its permissions. |
| Someone deliberately deletes a group on production | Deployment does not restore it. |
| The target has zero groups | It keeps zero groups. |
| A field, section or other setting changes in Git | The normal Craft deployment applies it. |

The existing `project-config/apply` command uses this component; no replacement
apply command is required. Explicit array imports through `applyConfigChanges()`
use the same group-preservation rule.

**Fresh installations are different:** an uninstalled Craft application uses
the incoming groups as initial seed data because there is no environment state
to preserve yet.

### Groups still appear in Git diffs

This is expected. Native Craft still writes group YAML files, group-name
metadata and timestamps when groups are saved. The plugin changes how incoming
group configuration is applied; it does not exclude group files from Git or
stop native YAML generation.

A group appearing in the repository therefore does not mean it will be created
on an existing protected target. The target must have the component and flag
configured before applying that repository's Project Config.

### What remains deployment-owned?

Everything outside `users.groups`, including user field layouts, registration
settings, `users.defaultGroup`, `users.require2fa`, fields, sections, sites, plugin
settings, schema versions and metadata. Normal group saves still update Craft's
own timestamp and group-name metadata.

If the incoming default group or group-specific 2FA policy refers to a group
absent on the target, the overlay rejects that input rather than silently
changing those settings. The special `admins` 2FA value is supported. The group
manager also rejects deleting a group referenced by either of these settings.
Third-party plugins may have their own group references that need review.

A complete database restore can overwrite groups and memberships; this plugin
does not protect against replacing the target database. Disabling the flag or
removing the component restores native Craft behavior, so inspect the incoming
diff before doing so.

## Test a deployment on staging

1. Run `environment-user-groups/config/preview` on staging using the same CLI
   environment as deployment.
2. Create a staging-only group through the plugin, grant limited permissions and
   assign a non-admin test user. Record its membership and effective access.
3. Locally create a differently named group. Prepare a harmless test change to
   another Project Config setting, such as the name of a test field.
4. Back up the staging database, then run the normal deployment, including
   Project Config apply.
5. Verify that the staging-only group, permissions and membership remain; the
   local-only group is absent; and the unrelated test-field change is applied.
6. Delete the staging-only group and deploy again. It must not reappear.
7. Test a delegated manager with and without the management permission. Confirm
   that higher permissions cannot be assigned and that a new group's creator
   receives the specific assignment right when native prerequisites are met.

A successful preview or isolated test suite does not by itself establish that
your project's complete deployment and browser workflow has passed these checks.

## Updating the plugin

After the required version has been published in intention's Composer registry:

```sh
composer require intention/craft-environment-user-groups:0.3.2
```

Use the `ddev` prefix when running Composer inside DDEV. Commit the updated
project `composer.json` and `composer.lock`, then deploy through the existing
workflow. With an existing installation, keep the `app.php` component and flag;
these releases do not require reinstalling the plugin or a new schema migration.

When releasing this standalone plugin repository, commit the intended changes
and version first, then create the release tag **on that commit**. A tag pointing
to older code can publish an old implementation under a new package version.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Plugin URL returns 404 | Confirm the installed package contains the CP routes and that the published tag points to the intended source commit. |
| Preview reports preservation is not configured | Check `config/app.php`, the component class and the flag in the CLI environment. |
| Native Settings says changes are not permitted | Use the plugin's User Groups screen; keep `allowAdminChanges=false`. |
| A client cannot see the menu or gets 403 | Check CP access, plugin access and `environmentUserGroups:manage`. |
| A manager cannot see a particular group | Its current permissions may exceed the manager's rights. The list is not filtered by creator. |
| A new group's assignment right is missing | Check View users / Edit users and whether it was created through the plugin after installing 0.3.2. Older groups need a one-time manual grant. |
| A deployed group unexpectedly appears on a target | Verify preservation was active before apply in that process; also check whether this was a fresh Craft installation or a database restore. |

## Development and automated checks

For local plugin development, a Composer `path` repository can point to this
checkout. This is optional; consuming projects normally install the published
package from intention's registry. Do not commit a developer-specific absolute
path into a shared project's Composer configuration.

Run the isolated suite from this standalone plugin repository using an existing
Craft project's dependencies:

```sh
CRAFT_TEST_VENDOR_PATH=/absolute/path/to/craft-project/vendor php tests/run.php
```

The test runtime needs PDO SQLite. Tests do not bootstrap the consuming Craft
application, load its `.env`, connect to its database or write its
`config/project` files. They use temporary YAML, an in-memory config source,
native Craft config processing, rendered-form checks and native permission
records in a separate in-memory SQLite database. Full browser/MySQL deployment
verification remains part of the staging checks above.
