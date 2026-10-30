# Changelog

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
