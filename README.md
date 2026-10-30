# Environment User Groups

Related issue: KLM-140. Tested against the installed Craft CMS 5.11.4 source.

Native user groups and their permissions belong to each existing environment.
Deployment still owns all other Project Config paths. Version 0.3.2 provides a
permission-controlled Control Panel section for native groups, including environments
where `allowAdminChanges=false`. This does not unlock Craft's Settings screens.

## How preservation works

`EnvironmentProjectConfig` extends Craft's Project Config service and overlays
only `users.groups` when Craft reads incoming configuration. It takes that
subtree from the target environment's internal Project Config, not from files
that a deployment may already have replaced. It replaces the whole collection:

- Production-only groups and their permissions survive deployment.
- Staging-only groups are excluded from an existing production environment.
- A group deliberately deleted on production is not restored by deployment.
- Group permissions changed on production are not overwritten by staging.
- An empty local collection remains empty.

No SQL is issued by the plugin and no YAML files are edited by the overlay.
Craft's existing diff, config listeners, persistence and authorization remain
responsible for normal processing. User memberships remain in Craft's native
tables; the overlay does not re-create groups or reassign users. Native Craft
operations can still write YAML as usual; this is not a promise that a native
`project-config/write` or `rebuild` leaves files byte-for-byte unchanged.

The override of `applyConfigChanges()` enforces the same policy for explicit
array imports. A new Craft installation uses incoming groups as initial seed
data because it has no existing environment state to preserve.

## Boundary: only users.groups

The overlay does not preserve or rewrite `users.defaultGroup`, `users.require2fa`,
user field layouts, registration settings, fields, sections, sites, plugin
settings, schema versions, timestamps or metadata. They remain deployment-owned.
If an incoming default group or group-specific 2FA policy references a group
absent on the target, the overlay throws before applying that input instead of
silently modifying another setting. The special `admins` 2FA value is supported.
Other third-party configuration can also reference native groups; that requires
a project-specific integration review before activation.

`allowAdminChanges` and `writeYamlAutomatically` keep their original values.
The group actions open a narrowly scoped write capability for one group UUID
and its permissions. The native Project Config `readOnly` flag is restored in
`finally` after each write, including failures. Public writes to other config
paths are rejected inside that scope. Craft still updates its group-name
metadata and timestamp as part of a normal group save.

## Manage groups when Settings is read-only

Log in as an admin or a user granted **Manage environment user groups**, then use the plugin's **User Groups** item in the
Control Panel sidebar, or open `/admin/environment-user-groups` (adjust the
`admin` prefix if your project uses another CP trigger).

Create/edit groups and select native Craft and plugin permissions on this
screen. Memberships are still managed in Craft's existing Users screens.
Group mutations require CP requests, POST, native CSRF validation and an
elevated session; the screen uses Craft's existing password confirmation UI.
Deletion has a separate confirmation screen. Groups referenced by the default
group or group-specific 2FA policy cannot be deleted here until those references
are resolved. The plugin does not rewrite those settings automatically.

Craft Pro and the bootstrap preservation component are required. Users without
`environmentUserGroups:manage` cannot access these actions, even if they have
access to the plugin. Craft admins retain access through normal native checks.
Native `Settings → Users → User Groups` stays read-only when admin changes are
disabled. Do not enable admin changes globally for this workflow.

For an existing installation, release/publish version 0.3.2 from this
repository and update the consuming project's Composer requirement to 0.3.2.
The existing `config/app.php` component and environment variable remain valid;
no new schema migration or plugin reinstallation is required. Deploy the update,
then use the new plugin screen rather than the native Settings screen.

## Delegate management to a client

As an admin, open **Users → the client → Permissions**. Grant normal Control
Panel access, access to the **Environment User Groups** plugin, and check
**Environment User Groups → Manage environment user groups**. The new permission
controls creation, editing and deletion together. It may be granted directly to
a user or through a role by an administrator. It does not make the user an admin
and does not unlock Settings. No existing user is granted it automatically.

Delegated managers can assign only permissions they already hold. Both the
picker and server-side save validation enforce this. They can see/edit/delete
only groups whose current permissions they can manage, including their own
management role. This does not depend on who created the group. Groups with
higher permissions remain protected from delegated changes. Managers who hold
`environmentUserGroups:manage` can grant it to another group through the picker,
just like their other permissions. This permits further delegation. Craft's
separate native user-management permissions still govern assignments through
the Users screens. Editing or deleting one's own role can remove one's access,
just as with ordinary native permission changes.

## Assignment rights for a new group's creator

When a non-admin creates a group through this plugin and already has native
**View users** and **Edit users**, the plugin automatically grants that creator
the direct native permission `assignUserGroup:<new group UUID>`. They can then
assign users through Craft's Users screens and see this permission in the group
permission picker. Existing rights and memberships remain unchanged.

The new grant belongs to the creator individually. The checkbox on the group's
own permission form determines whether **all members** receive the same right;
it is not checked automatically. The creator can check it after creation to
delegate that assignment capability through the group if desired.

Only one native permission link is added, using Craft's native permission
records in a transaction. No inherited role permissions are copied into direct
grants, no new group membership is assigned, and no user-editing rights are
added. An admin creator already has access and needs no extra grant. If native
View/Edit users permissions are missing, the group is saved and a notice
explains the prerequisite rather than silently granting broader access.

This applies to newly created groups, not edits of existing groups. Native
groups do not record their creator, so existing groups are not backfilled.
For those groups, an admin can grant the intended user the corresponding
**Assign users to …** permission once from the user's Permissions tab.

## Try on a disposable copy

1. Add a Composer path repository for `plugins/environment-user-groups` and
   require `intention/craft-environment-user-groups:0.3.2` in the test project.
2. Merge the `projectConfig` component definition from
   `examples/app-component.php` into that project's existing `config/app.php`.
   Keep any existing component customization; do not overwrite it wholesale.
   The component must be configured at bootstrap, before Craft registers config
   listeners. Installing the plugin alone does not activate preservation.
3. Set `PRESERVE_ENVIRONMENT_USER_GROUPS=true` on each environment that should
   preserve its own groups, for both web and CLI processes.
4. Install the plugin on that copy:

   ```sh
   php craft plugin/install environment-user-groups
   php craft environment-user-groups/config/preview
   php craft project-config/diff
   ```

5. On the disposable copy only, after inspecting the diff, use Craft's normal
   `php craft project-config/apply`. Also test `--force` and `project-config/rebuild`
   there before production activation. Repeat with a deleted group and zero
   groups. Verify native group IDs, user memberships and a non-admin user's
   effective permissions before and after deployment.

Once configured, the existing `project-config/apply` entry point uses the
preservation component; a special replacement apply command is unnecessary.
Database restores are outside this protection and can overwrite groups.

## Run isolated checks

From this standalone repository, using an existing Craft project's dependencies:

```sh
CRAFT_TEST_VENDOR_PATH=/absolute/path/to/craft-project/vendor php tests/run.php
```

For a standalone checkout set `CRAFT_TEST_VENDOR_PATH` to a directory containing
installed Craft dependencies. The tests do not bootstrap the host application,
load `.env`, connect to its database, or write to its `config/project` directory.
They use temporary YAML fixtures, an in-memory internal config source, and the
actual installed Craft YAML loader, diff engine and config event processing.
Creator grants are tested with native Craft permission records in an isolated
in-memory SQLite database, including rollback and the native save event.
The full Craft/MySQL deployment and browser workflow still require staging tests.

## Remaining before client use

Automated checks cover config preservation, delegated permission policy, the
bounded group write scope, native authorization checks and rendered form
controls. They do not replace a real browser/DB test of group creation,
permission changes, membership and deletion on staging. Include a non-admin
with the management permission, one without it, and a tampered POST attempting
to grant higher permissions in the staging acceptance test.

Before activation, review references to group UUIDs in other settings and
plugins, test a full deployment on an isolated DB copy, and decide which initial
groups to seed for a fresh environment. Explicitly keep preservation enabled
during imports; do not mix guarded and unguarded apply processes. Removing the
component or disabling the flag restores native Craft behavior, so inspect the
incoming diff before doing so. Craft compatibility is deliberately constrained
to 5.11.x until other versions have been tested.
