---
name: processwire-auth
description: Workflows for the headless ProcessWire Auth module (site/modules/Auth) and the APIs that authenticate through it (JsonApi, ApiRouter). Use when setting up roles, permissions or template access for a feature, testing login/session/CSRF flows, debugging 401/403/CORS errors from /api/ endpoints, adding a new API module that must authenticate through Auth, writing front-end code that logs in and reads /api/auth/me/, or choosing or debugging the language of an API response (?lang, multi-language, 400 Unknown language).
---

# ProcessWire Auth workflows

## Source of truth

Read these before changing auth behaviour. This skill covers workflows only and does not
repeat them:

- `site/modules/Auth/AGENTS.md`: endpoints, response shapes, settings, service methods
- `site/modules/JsonApi/AGENTS.md`, `site/modules/ApiRouter/AGENTS.md`: the API modules
- `site/modules/AgentTools/AGENTS.md`: CLI (`--at-eval`, `--at-stdin`) and migrations

If this skill and the module docs disagree, the module docs win. Update this skill.

## How the pieces fit

- All authentication lives in **Auth**. JsonApi and ApiRouter call
  `Auth::authorizeApiRequest('<ModuleName>')`, which runs, in order: CORS, then OPTIONS
  preflight (204), then API key (401), then login (401), then CSRF (403), then the request
  language (400 for an unknown `?lang`).
- **Language is per request:** `?lang={name}` (e.g. `es`), the default language without it.
  No headers, never the user's saved language (`user.language` in `/me/` is only that
  preference, for the front end to send back as `?lang`). Auth sets `$user->language` quietly
  (never saved), so every API module and endpoint just follows it. Details: "Request
  language" in `site/modules/Auth/AGENTS.md`; workflows in the `processwire-multilanguage` skill.
- Auth endpoints: `/api/auth/{login,logout,me,session,csrf}/`. ApiRouter's `/api/*` hook
  skips `Auth::urlPath`.
- What a user may do is ProcessWire's own ACL: roles, permissions and template access.
  Never add access checks in endpoint code when a role, permission or template setting
  can express it.
- Session cookies are `Secure; SameSite=None` (`$config->sessionCookieSameSite = 'None'`),
  so **test over HTTPS**. Over plain HTTP the browser and curl drop the cookie and every
  request looks logged out.
- ProcessWire **resets the CSRF token on login**. Use the token from the login response,
  not one fetched before login.

Run PHP and the CLI from the ProcessWire root. In a ddev project, prefix commands with
`ddev exec` (e.g. `ddev exec php index.php --at-status`). Get the site URL from
`ddev describe`.

---

## 1. Give a feature access control

Goal: a dashboard feature, such as "editors manage articles", enforced by ProcessWire's ACL
and visible to the front-end through `/api/auth/me/`.

1. **Design the access** before writing code: which roles, which templates, and which of
   view/edit/create/add/delete each role gets. Use a custom permission (e.g.
   `dashboard-reports`) only for features that are not about pages. Page access belongs on
   templates.
2. **Write an AgentTools migration** in `site/assets/at/migrations/`, named
   `YYYYMMDDhhmmss_description.php` and idempotent. Refer to roles, templates and
   permissions by name, never by ID:

   ```php
   <?php namespace ProcessWire;

   $name = wire('at')->migrations->getName(__FILE__);
   echo "# $name\n\n";

   // Role
   $role = $roles->get('editor');
   if(!$role->id) { $role = $roles->add('editor'); echo "- Created role: editor\n"; }

   // Role permissions (page-edit is required for any edit/create/add on templates)
   $role->of(false);
   foreach(['page-edit', 'page-delete'] as $p) $role->addPermission($p);
   $roles->save($role);

   // Optional custom permission for a non-page feature
   if(!$permissions->get('dashboard-reports')->id) {
       $perm = $permissions->add('dashboard-reports');
       $perm->of(false); $perm->title = 'View dashboard reports'; $perm->save();
   }

   // Template access: the template must define access (useRoles) for its rules to apply.
   // A role needs 'view' on a template before 'edit', 'create' or 'add' take effect.
   $t = $templates->get('article');
   $t->useRoles = 1;
   $t->addRole('editor', 'view');
   $t->addRole('editor', 'edit');
   $t->addRole('editor', 'create');  // create pages using this template
   $t->addRole('editor', 'add');     // add children under pages using this template
   $t->save();

   echo "- $name has been applied\n";
   ```

   To create pages, a role needs `create` on the child template **and** `add` on the
   parent's template. `create` and `add` only work together with `edit`.
3. **Apply and lint:** `php index.php --at-migrations-lint`, then `--at-migrations-apply`.
4. **Verify through the API** with workflow 2: `scripts/auth-smoke-test.sh <url> editor`.
   Check `access.roles`, `access.permissions` and `access.templates.<name>` in the
   `/api/auth/me/` output. A template without its own rules shows `inherited: true` with
   `null` actions. Its access comes from the parent pages, so check the per-page
   `access` object (`edit`, `delete`, …) in JsonApi page responses instead. Field-level access shows
   under `access.fields`.

## 2. Test the auth flow end to end

Use the bundled script. It creates a temporary user with the given role, logs in, prints
`/api/auth/me/`, checks that the CSRF rule is enforced (403 without a token, 200 with one)
and that guests get 401 from `me`. It deletes the user afterwards, even when a step fails.

```bash
.agents/skills/processwire-auth/scripts/auth-smoke-test.sh https://pw.ddev.site editor
# a role that doesn't exist yet fails clearly; 'guest' alone is always available
```

Set `PW_PHP` to the PHP command when it isn't `php` on the host, e.g.
`PW_PHP="ddev exec php"`. The script detects ddev automatically when `.ddev/` exists.

To call other endpoints as that user, reuse the same steps by hand: log in with a cookie jar
(`curl -c jar -b jar`), read `csrf.tokenValue` from the login response, and send it as
`X-CSRF-Token` on POST/PUT/DELETE. Never leave test users behind. Name them `zz-*` so
leftovers are easy to spot and delete.

## 3. Debug 401, 403 and CORS errors

Read the JSON `message` first. Then check the matching step:

| Symptom | Check |
|---|---|
| `401 Invalid or missing API key` | **Require API Key** is on (Admin → Modules → Auth). Is `Authorization: Bearer …` sent? Does the key exist in `$config->apiKeys`? Does Apache pass the header (see `.htaccess` in `Auth/README.md`)? |
| `401 Not authenticated` | Is login required for that API (**Require Login** checkboxes)? Is the session cookie sent? (Front-end needs `credentials: 'include'`; tests need HTTPS and a cookie jar.) |
| `403 Invalid or missing CSRF token` | POST/PUT/DELETE while logged in needs `X-CSRF-Token`. Was the token fetched **after** login? |
| `422 Validation failed` (JsonApi) | Not an auth problem: read `errors` (field path → message). |
| `403 Access denied` (JsonApi) | ACL, not Auth: role permissions or template access. Inspect with `/api/auth/me/` or workflow 1. |
| Browser: CORS error, request never arrives | Origin listed exactly (scheme + host + port) in **Allowed Origins**. With cookies: **Allow Credentials** on and no `*` origin. `X-CSRF-Token`/`Authorization` listed in **Allowed Headers**, method in **Allowed Methods**. |
| Logged in, but next request is a guest | Cookie not stored or sent: HTTPS on both sides, `sessionCookieSameSite = 'None'`, no `sessionCookieDomain`. Safari private mode blocks cross-site cookies entirely. |
| JSON followed by HTML | A URL hook didn't set `$event->return = true` (see workflow 4). |

To inspect server-side state without changing anything:

```bash
echo 'print_r($modules->getConfig("Auth"));' | php index.php --at-stdin --readonly
echo 'print_r($users->get("name=someone")->roles->explode("name"));' | php index.php --at-stdin --readonly
```

Pipe code to `--at-stdin` instead of passing it to `--at-eval` when using `ddev exec`.
ddev runs the command through a second shell, which expands `$users` and breaks the code.

## 4. Add an API module that authenticates through Auth

Prefer an **ApiRouter endpoint** (a file in `site/api/` or a module's `api/` folder, see the
`processwire-api-router` skill). It is already authenticated and needs no registration. Build a separate API module only when
ApiRouter can't express it. Then:

1. Add the module to `Auth::apis` in `site/modules/Auth/Auth.module.php`
   (`'ModuleName' => 'Admin label (/api/…)'`), so it gets a **Require Login** checkbox.
2. Add `'requires' => ['Auth']` to its module info.
3. Call Auth first in the request handler and stop when it returns false. The response
   has already been sent:

   ```php
   /** @var Auth $auth */
   $auth = $this->wire()->modules->get('Auth');
   if(!$auth->authorizeApiRequest('ModuleName')) return;
   ```
4. Use a URL under `/api/` that ApiRouter does not claim: add its first segment to
   `ApiRouter::reservedRoutes` (currently `auth`, `openapi`; JsonApi's prefix is added from
   its config), or intercept earlier as JsonApi does with `ProcessPageView::execute`.
5. URL hook handlers that echo their own output must set `$event->return = true`.
   Otherwise ProcessWire appends its 404 page.
6. Don't add auth settings to the new module. Put them in Auth.
7. Document it: a public `getOpenApi(): array` method on the module (OpenApi collects it).
   Use the shared `Error`/`ValidationError` schemas, and set each operation's `security`
   with `$auth->getOpenApiSecurity('ModuleName', $method)` so it follows Auth's settings. For ApiRouter endpoints, use `api/_openapi.php` instead.
8. Verify with workflow 2, plus a request to the new endpoint without a session, without
   a CSRF token, and as a user without the needed role.

## 5. Front-end client pattern

```ts
const CMS = 'https://cms.example.com';
let csrf = '';

async function api(path: string, init: RequestInit = {}) {
  const method = (init.method ?? 'GET').toUpperCase();
  const headers = new Headers(init.headers);
  // Language: add ?lang to every request when not using the default language
  // const url = new URL(CMS + path); if (lang !== 'default') url.searchParams.set('lang', lang);
  if (init.body && !headers.has('Content-Type')) headers.set('Content-Type', 'application/json');
  if (!['GET', 'HEAD'].includes(method) && csrf) headers.set('X-CSRF-Token', csrf);
  return fetch(CMS + path, { ...init, headers, credentials: 'include' });
}

export async function login(email: string, password: string) {
  const res = await api('/api/auth/login/', { method: 'POST', body: JSON.stringify({ email, password }) });
  const data = await res.json();
  if (data.success) csrf = data.csrf.tokenValue; // new token: PW resets it on login
  return data;
}

export async function restoreSession() {
  const res = await api('/api/auth/me/');
  if (res.status === 401) return null;
  csrf = (await (await api('/api/auth/csrf/')).json()).tokenValue; // after a page reload
  return res.json();
}

// Decide what to show (MeResponse type: site/modules/Auth/AGENTS.md)
export const can = (me: MeResponse, template: string, action: 'view'|'edit'|'create'|'addChildren'|'delete') =>
  !!me.access && (me.access.isSuperuser || me.access.templates[template]?.[action] === true);

export const hasPermission = (me: MeResponse, name: string) =>
  !!me.access && (me.access.isSuperuser || me.access.permissions.includes(name));
```

- UI checks only decide what to show. The server enforces the same ACL on every request.
- When a template has `inherited: true`, decide per page from JsonApi's per-page `access.edit`/`access.delete` flags.
- To log out, POST `/api/auth/logout/` with the CSRF header, then clear the client state.
