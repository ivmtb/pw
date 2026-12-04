# UserAdmin

User management for the apps. Only superusers use the ProcessWire admin, so administrators
(and anyone else with `user-admin`) manage users in Office through this module's API. Office:
**Users** screens, `office/src/features/users/` + `office/src/routes/_app/users/`.

Installed by `site/RockMigrations/afterData.php`, next to Framework: every P3 project has it.
No schema of its own: it uses ProcessWire's user template, the Framework profile fields
(`first_name`, `last_name`, `phone`) and the `user-admin` system permission.

## Endpoints (`/api/user-admin/`)

| Method | Path | What |
|---|---|---|
| GET | `users/` | Users the current user may see. `q` (name, email, first/last name), `role`, `status` (`all`, `active`, `inactive`), `sort` (`name`, `email`, `first_name`, `last_name`, `created`, `modified`, `-` = descending), `start`, `limit` (≤ 100) |
| POST | `users/` | Create. `email`, `password` required; `name` optional (made from the email: `anna.smith`, `anna.smith-2`); `first_name`, `last_name`, `phone`, `roles` (names), `active` (default true). 201 |
| GET | `users/{id}/` | One user + `assignableRoles` |
| PATCH | `users/{id}/` | Only the keys sent. `roles` replaces the roles the current user may give; others stay. Empty or missing `password` keeps it |
| DELETE | `users/{id}/` | Delete for good (users have no trash) |
| GET | `roles/` | Roles that may be given to a new user (`items`: names) |
| GET | `users/{id}/connections/` | Their AI apps connected with OAuth (`apps`, from `Oauth::connections()`; `oauth: false` without the Oauth module) and `apiKey: { available, active }` |
| DELETE | `users/{id}/connections/{connection}/` | Disconnect one of their apps (`Oauth::disconnect($id, $user)`) |
| POST | `users/{id}/api-key/` | New personal API key, replacing theirs; `{ key }` returned once. 409 when the `api_key` field isn't on the user template |
| DELETE | `users/{id}/api-key/` | Revoke their API key |

A user: `id`, `name`, `email`, `fields` (profile fields the user template has), `active`,
`roles` (without `guest`), `created`, `modified`, `isSelf`, `access: { edit, roles, delete }`.
`access.roles` covers roles, status and password (false for your own account). Connected apps and API keys need edit access to the user (your own included). Details in
`api/_openapi.php`. Errors: 403 without `user-admin` or edit access to that user, 404 for
guest, unknown ids and (for non-superusers) superusers, 422 per field.

## Rules (enforced in `UserAdmin.module.php`)

- **Permission:** `user-admin`. Administrators have it (Framework `syncAdministrator()`);
  withhold it in Framework's settings to take user management away from them.
- **ProcessWire's rules**, as in `PagePermissions::userEditable()` and
  `ProcessUser::getEditableRoles()`: when `user-admin-all` / `user-admin-[role]` permissions
  are installed, they limit which users and roles someone may manage. A role with
  `user-admin` (e.g. `administrator`) may be given only by someone with `user-admin-all`, or
  to a user who already has such a role. Without `user-admin-all` in the installation,
  administrators can't make new administrators (a developer does, in the admin).
- **Superusers** are not listed or changed by non-superusers; the `superuser` role is never
  offered or changed here, `guest` is implicit.
- **Own account:** name, email and profile fields only. Roles, `active` and `password` → 422;
  deleting yourself → 403.
- **Inactive = unpublished.** ProcessWire refuses the login and ends open sessions; Auth
  (API keys) and Oauth (tokens) refuse unpublished users.
- **Passwords:** at least 8 characters with a letter and a digit (`passwordMinLength`).
- User names: `[a-z0-9][a-z0-9._-]*`, unique; emails unique (any status).

## PHP API

```php
/** @var UserAdmin $userAdmin */
$userAdmin = $modules->get('UserAdmin');
$userAdmin->canManage();               // current user has user-admin
$userAdmin->viewable($user);           // listed for the current user
$userAdmin->editable($user);           // may be changed by the current user
$userAdmin->deleteable($user);         // editable and not themselves
$userAdmin->assignableRoles($user);    // Role[] keyed by name (null = for a new user)
$userAdmin->find(['q' => 'anna', 'status' => 'active']);   // ['items', 'total', 'start', 'limit']
$userAdmin->create($data);             // $data validated with $userAdmin->rules(true)
$userAdmin->update($user, $data);      // $data validated with $userAdmin->rules(false, $user)
$userAdmin->toArray($user, true);      // API shape (+ assignableRoles)
```

All checks are for the current user; endpoints stay thin.

## Office

- Sidebar entry *Administration → Users* (`src/data/sidebar.json`, `access: { permission: "user-admin" }`),
  route guard in `routes/_app/users/route.tsx`.
- Screens: list `/users` (search, status and role filters), add `/users/new`, and the user's
  screen `/users/{id}` with tabs in the URL (`?tab=details|roles|apps`): **Details**
  (`user-form.tsx`), **Roles** (`user-roles-form.tsx`: checkboxes with labels and hints from
  `features/users/roles.json`; roles not listed show their name, so add a project role there
  when you add it in `site/RockMigrations/roles/`), **Connected apps**
  (`user-connections.tsx`: OAuth apps with Disconnect, API key with Generate/Revoke).
  Adding a user lands on their Roles tab; the list's Roles cell links there too.
- Deactivate/activate and delete confirmations: `user-status-dialogs.tsx`.

## Not included yet

- Invitations (email with a set-password link; Mailer has a `user-invite` template).
- The Cms `websites` field for website roles (set it in the admin for now).
