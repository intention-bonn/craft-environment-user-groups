# Environment User Groups — detailed guide

[Back to installation and quick start](../README.md)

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

| Permission                                               | Purpose                                              |
| -------------------------------------------------------- | ---------------------------------------------------- |
| Access the control panel                                 | Log in to the CP.                                    |
| Access Environment User Groups                           | Open the plugin.                                     |
| Environment User Groups → Manage environment user groups | Create, edit and delete environment groups.          |
| View users and Edit users                                | Use Craft's user-management screens to assign users. |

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

| Scenario on an existing target environment          | Result                                     |
| --------------------------------------------------- | ------------------------------------------ |
| A local-only group is included in the deployed YAML | It is not added to staging/production.     |
| A group exists only on production                   | It remains on production after deployment. |
| Someone changes a group's permissions on production | Production keeps its permissions.          |
| Someone deliberately deletes a group on production  | Deployment does not restore it.            |
| The target has zero groups                          | It keeps zero groups.                      |
| A field, section or other setting changes in Git    | The normal Craft deployment applies it.    |

The existing `project-config/apply` command uses this component; no replacement
apply command is required. Explicit array imports through `applyConfigChanges()`
use the same group-preservation rule.

**Fresh installations are different:** an uninstalled Craft application uses
the incoming groups as initial seed data because there is no environment state
to preserve yet.

### Plugin lifecycle

- Installing and enabling the plugin activates management and preservation.
- During config imports, the **incoming** plugin registration determines whether
  groups are preserved. Installing/re-enabling protects existing target groups
  immediately; disabling/removing the registration uses native group handling
  in that same apply. Other plugin registrations remain deployment-owned.
- Disabling or uninstalling the plugin does not itself delete native user
  groups. Subsequent config applies can update or remove them as normal.
- Craft safe mode and `disabledPlugins` also turn off preservation.
- The bootstrap wrapper can remain configured after uninstall; it passes
  configuration through normally. If the package is removed too, the factory's
  `class_exists()` check falls back to Craft's original component.
- An enabled registration deployed again can reinstall/re-enable the plugin,
  as with other Craft plugins. Keep the repository registration in sync with
  the intended lifecycle state.

### Groups still appear in Git diffs

This is expected. Native Craft still writes group YAML files, group-name
metadata and timestamps when groups are saved. The plugin changes how incoming
group configuration is applied; it does not exclude group files from Git or
stop native YAML generation.

A group appearing in the repository therefore does not mean it will be created
on an existing protected target. The target must have the bootstrap component
configured, and the incoming Project Config must register the plugin as enabled.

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
does not protect against replacing the target database. Disabling or
uninstalling the plugin, or removing the component, restores native Craft
behavior, so inspect the incoming diff before doing so.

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

After the required version has been published to your configured package source:

```sh
composer update intention/craft-environment-user-groups -w
```

Use the `ddev` prefix when running Composer inside DDEV. Commit the updated
project `composer.json` and `composer.lock`, then deploy through the existing
workflow. When upgrading from the ENV-based setup, replace the old `app.php`
factory with [the current component example](../examples/app-component.php) and remove `PRESERVE_ENVIRONMENT_USER_GROUPS`
from environment configuration. Leaving the old conditional factory in place
would still make activation depend on that variable. No reinstall or new schema
migration is required.

When releasing this standalone plugin repository, commit the intended changes
and version first, then create the release tag **on that commit**. A tag pointing
to older code can publish an old implementation under a new package version.

## Troubleshooting

| Symptom                                           | Check                                                                                                                                                  |
| ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Plugin URL returns 404                            | Confirm the installed package contains the CP routes and that the published tag points to the intended source commit.                                  |
| Preview reports preservation is not configured    | Check `config/app.php`, the component class and the enabled plugin registration.                                                                       |
| Native Settings says changes are not permitted    | Use the plugin's User Groups screen; keep `allowAdminChanges=false`.                                                                                   |
| A client cannot see the menu or gets 403          | Check CP access, plugin access and `environmentUserGroups:manage`.                                                                                     |
| A manager cannot see a particular group           | Its current permissions may exceed the manager's rights. The list is not filtered by creator.                                                          |
| A new group's assignment right is missing         | Check View users / Edit users and whether it was created through the plugin after installing 0.3.3. Older groups need a one-time manual grant.         |
| A deployed group unexpectedly appears on a target | Verify the bootstrap component and incoming enabled plugin registration; also check whether this was a fresh Craft installation or a database restore. |

## Development and automated checks

### Craft compatibility

Starting with plugin 1.0.3, the supported Composer constraint is `^5.8.23`
(Craft Pro 5.8.23 or later within 5.x). Earlier plugin releases retain their
original version constraints.

The 34-test isolated suite passed against the installed Craft code and
dependencies for versions 5.8.23, 5.10.14, 5.11.5.1 and 5.12.6, using PHP 8.4.4.
This verifies the config overlay, plugin lifecycle, scoped writes, permission
policies, creator assignment and rendered form checks. It does not replace a
full browser and staging deployment test on the consuming project.

Craft 5.5.8 fails the creator-assignment tests because it does not provide
`UserPermissions::reset()`. Versions below 5.8.23 and Craft 6 are not declared
compatible. The minimum reflects the oldest passing test environment, rather
than a claim that every earlier Craft release is incompatible.

### Running the suite

For local plugin development, a Composer `path` repository can point to this
checkout. This is optional; consuming projects install the published
package through Composer. Do not commit a developer-specific absolute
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
