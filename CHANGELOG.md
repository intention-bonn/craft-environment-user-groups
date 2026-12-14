# Changelog

## 1.0.3 - 2026-12-14

- Expand Craft CMS compatibility from 5.11.x to Craft 5.8.23 and later within 5.x.
- Verify the existing 34-test suite against Craft 5.8.23, 5.10.14, 5.11.5.1 and 5.12.6.
- Update the documented Craft version requirement; no runtime behavior changes.

## 1.0.2 - 2026-12-08

- Replace the plugin icon with the final intention design.

## 1.0.1 - 2026-12-03

- Add the Craft license and company metadata.
- Simplify installation documentation and move detailed guidance to a separate guide.
- Add public GitHub source and documentation links and a support email.
- Add the plugin icon representing environment-specific user groups.

## 1.0.0

- First stable release of environment-specific native user group management.
- Includes the functionality from 0.3.3 without additional runtime changes.

## 0.3.3

- Remove the ENV activation switch. Preservation now follows the plugin's
  enabled Project Config registration, including install/enable/disable/remove
  transitions during the same deployment. Safe mode and `disabledPlugins` are
  respected without loading the plugin service during bootstrap.
- Keep group management unavailable when the plugin is inactive.
- Update the required `config/app.php` factory to tolerate Composer removal.
  Existing projects must replace their old ENV-conditional factory; see README.
- Add lifecycle tests using native Craft YAML loading and config application.

## 0.3.2

- Give a non-admin creator with native View users / Edit users permissions the
  direct `assignUserGroup:<new UUID>` permission for a newly created group.
- Preserve existing direct permissions without copying inherited role rights
  into permanent individual grants. Other users and groups are unchanged.
- Refresh Craft's permission registry after creating a group, before saving
  group permissions or granting the creator's assignment access.
- Keep native user-editing prerequisites; show a notice when they are missing.

## 0.3.1

- Let delegated managers see/edit their own management role and other groups
  whose permissions they already hold, regardless of who created the group.
- Include the management permission in their permission picker and allow it to
  be granted to another group when the acting user already holds it.
- Continue rejecting higher permissions and edits/deletions of groups containing
  rights the manager does not hold. No existing user receives new permissions.

## 0.3.0

- Register `environmentUserGroups:manage` (Manage environment user groups) for
  delegated group management without making clients Craft admins.
- Require this permission in the CP navigation, all group actions and templates.
- Limit delegated managers to assigning permissions they already hold, and to
  editing/deleting groups whose permissions they can manage.
- Protect roles containing the management permission from delegated changes;
  management itself can only be granted through this screen by admins.
- Filter the native permissions picker for delegated managers. Preserve admin
  access, elevated-session checks and the existing Project Config write boundary.

## 0.2.2

- Render explicit Delete and Save submit buttons inside group forms, rather
  than depending on the CP layout's default header action.
- Add rendered-form checks for submit controls, POST actions and CSRF inputs.

## 0.2.1

- Add an admin-only Control Panel section for native user groups on environments
  with `allowAdminChanges=false`.
- Reuse Craft's permissions UI and native group/permission services.
- Require CP access, POST, CSRF protection and elevated sessions for mutations.
- Restrict scoped writes to one group UUID and its permission list; keep other
  settings protected and restore the read-only flag after errors.
- Add deletion confirmation and reject deletion of groups referenced by default
  group or group-specific 2FA settings.
- Keep environment-specific deployment preservation from 0.1.0.
