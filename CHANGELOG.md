# Changelog

## 0.2.0

- Add an admin-only Control Panel section for native user groups on environments
  with `allowAdminChanges=false`.
- Reuse Craft's permissions UI and native group/permission services.
- Require CP access, POST, CSRF protection and elevated sessions for mutations.
- Restrict scoped writes to one group UUID and its permission list; keep other
  settings protected and restore the read-only flag after errors.
- Add deletion confirmation and reject deletion of groups referenced by default
  group or group-specific 2FA settings.
- Keep environment-specific deployment preservation from 0.1.0.
