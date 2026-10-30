# Environment User Groups

Related issue: KLM-140. Tested against the installed Craft CMS 5.11.4 source.

Native user groups and their permissions belong to each existing environment.
Deployment still owns all other Project Config paths. Version 0.2.0 also adds an
admin-only Control Panel section for native groups, including environments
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

Log in as a Craft **admin**, then use the plugin's **User Groups** item in the
Control Panel sidebar, or open `/admin/environment-user-groups` (adjust the
`admin` prefix if your project uses another CP trigger).

Create/edit groups and select native Craft and plugin permissions on this
screen. Memberships are still managed in Craft's existing Users screens.
Group mutations require CP requests, POST, native CSRF validation and an
elevated session; the screen uses Craft's existing password confirmation UI.
Deletion has a separate confirmation screen. Groups referenced by the default
group or group-specific 2FA policy cannot be deleted here until those references
are resolved. The plugin does not rewrite those settings automatically.

Craft Pro and the bootstrap preservation component are required. Non-admin
accounts cannot access these actions, even if they have access to the plugin.
Native `Settings → Users → User Groups` stays read-only when admin changes are
disabled. Do not enable admin changes globally for this workflow.

For an existing 0.1.0 installation, release/publish version 0.2.0 from this
repository and update the consuming project's Composer requirement to 0.2.0.
The existing `config/app.php` component and environment variable remain valid;
no new schema migration or plugin reinstallation is required. Deploy the update,
then use the new plugin screen rather than the native Settings screen.

## Try on a disposable copy

1. Add a Composer path repository for `plugins/environment-user-groups` and
   require `intention/craft-environment-user-groups:0.2.0` in the test project.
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
Persistence and native service/database side effects are not integration-tested.

## Remaining before client use

The plugin supports admin group managers. Delegating management to non-admin
client accounts would require an additional explicit permission and rules for
which permissions that account may grant. This version does not provide that
delegation. Automated checks cover config preservation, the bounded group write
scope and native Twig compilation; they do not replace a real browser/DB test
of group creation, permission changes, membership and deletion on staging.

Before activation, review references to group UUIDs in other settings and
plugins, test a full deployment on an isolated DB copy, and decide which initial
groups to seed for a fresh environment. Explicitly keep preservation enabled
during imports; do not mix guarded and unguarded apply processes. Removing the
component or disabling the flag restores native Craft behavior, so inspect the
incoming diff before doing so. Craft compatibility is deliberately constrained
to 5.11.x until other versions have been tested.
