# Auth

Headless authentication module for ProcessWire. Provides session-based login endpoints for external front-ends (Astro, React, Next.js, Vue, mobile apps) and is the **single place for all API authentication** (CORS, preflight, API keys, login requirements) used by the ApiRouter and JsonApi modules.

---

## Features

- Session-based login / logout / me / session-check / CSRF endpoints
- CORS configuration in the admin UI — no hardcoding
- API key (Bearer token) validation for machine-to-machine clients
- CSRF protection for state-changing requests from logged-in sessions
- `/api/auth/me/` returns roles, permissions, and template and field access for building dashboards
- Works with cross-domain front-ends (ProcessWire sends SameSite=None cookies)
- Per-API login requirement (JsonApi, ApiRouter)
- Required by ApiRouter and JsonApi (all auth settings live here)
- Request language for every API: `?lang=es`, the default language without it (see below)

---

## Installation

Copy the `Auth/` folder into `site/modules/`, then:

1. Admin → Modules → Refresh
2. Install **Auth**
3. Configure CORS origins and (optionally) API key requirement under Admin → Modules → Auth

---

## Module Configuration

All settings live in Admin → Modules → Auth.

### API Key Authentication

| Setting | Description |
|---|---|
| **Require API Key** | When enabled, ApiRouter and JsonApi reject requests without a valid `Authorization: Bearer <token>` header. Keys are defined in `site/config.php`. |

Define your named keys in `site/config.php`:

```php
$config->apiKeys = [
    'frontend' => 'abc123secrettoken',
    'mobile'   => 'xyz456secrettoken',
];
```

### Personal API keys

Each user can have one personal API key, for an AI assistant (see the MCP module) or a
script that works on their behalf. Requests with the key act as that user, with the same
roles and access.

Edit the user in **Access → Users** and use **API key**: **Generate a key**, **Replace with a
new key** or **Revoke the key**, then save. The key starts with `pwk_` and is shown only once.
The site stores only a fingerprint (hash) of it, so a lost key can't be recovered; generate a
new one instead.

### Require Login

| Setting | Description | Default |
|---|---|---|
| **Require Login** | Checkboxes, one per API module. Checked APIs return `401` unless the request belongs to a logged-in ProcessWire user. Unchecked APIs are public, and still limited by page and template access. | JsonApi checked, ApiRouter unchecked |
| **Public paths** | URL paths that never need a login, even for the APIs checked above. One per line, relative to the site root (e.g. `/api/cms/websites/`); each covers everything below it. Require API Key and page/template access still apply. The Cms module adds its public website API here when installed. | *(none)* |

| Require API Key | Require Login (for that API) | Who can access |
|---|---|---|
| off | off | Everyone (subject to PW page/template access) |
| on  | off | Valid Bearer token holders |
| off | on  | Logged-in PW users |
| on  | on  | Logged-in PW users **with** a valid Bearer token |

### CORS Settings

| Setting | Description | Default |
|---|---|---|
| **Allowed Origins** | One origin per line. `*` to allow all (not recommended in production). | *(none)* |
| **Allowed Methods** | Comma-separated HTTP methods. | `GET, POST, PATCH, PUT, DELETE, OPTIONS` |
| **Allowed Headers** | Comma-separated request headers. | `Content-Type, Authorization, X-CSRF-Token` |
| **Allow Credentials** | Sends `Access-Control-Allow-Credentials: true`. Cannot combine with wildcard origin. | off |
| **Preflight Max Age** | Seconds browsers may cache the preflight response. `0` to omit. | `0` |

---

## Recommended `site/config.php`

```php
$config->sessionCookieSameSite = 'None'; // required for cross-domain front-ends
$config->sessionCookieSecure = true;   // required for SameSite=None
$config->sessionFingerprint  = 1;      // UA-only fingerprint; IP-based (2) can
                                       // break sessions behind CDNs / load balancers
$config->sessionChallenge    = true;
$config->protectCSRF         = true;
$config->sessionName         = 'pw_auth';

// Do NOT set sessionCookieDomain — setting it to .example.com would restrict
// the cookie to that domain family and break cross-TLD front-ends.

// Named API keys for machine-to-machine clients
$config->apiKeys = [
    'frontend' => 'your-secret-token-here',
];
```

---

## Cross-Domain Usage (Different TLDs)

The Auth module is designed for front-end and back-end deployments on **completely different domains** — no shared registrable domain is required.

```
Frontend:  app.otherdomain.io        (any domain/TLD)
CMS:       cms.example.com           (any domain/TLD)
```

This works because:

- With `$config->sessionCookieSameSite = 'None'`, ProcessWire sends its session and login challenge cookies with `SameSite=None; Secure`. Browsers accept these cookies for cross-origin fetch requests when `credentials: 'include'` is used.
- CORS is configured via the module admin UI to explicitly allow the front-end origin.

**Requirements for cross-domain sessions:**

1. Set `$config->sessionCookieSameSite = 'None';` in `site/config.php`.
2. Both sites must be served over **HTTPS** — `SameSite=None` cookies are rejected over plain HTTP.
3. Add the front-end origin to **Allowed Origins** in the Auth module config (do not use `*` with credentials).
4. Enable **Allow Credentials** in the Auth module config.
5. All front-end `fetch()` calls must include `credentials: 'include'`.
6. Do not set `$config->sessionCookieDomain` — scoping the cookie to `.example.com` would break cross-TLD usage.

**Safari / private-mode caveat:** Safari in private browsing mode blocks all cross-site cookies regardless of `SameSite=None`. Consider token-based auth (JWT via `Authorization` header) as a fallback if Safari private mode support is required.

---

## Endpoints

### Login

```
POST /api/auth/login/
Content-Type: application/json

{ "login": "user@example.com", "password": "secret" }   // email or user name
```

The body must be JSON (`415` otherwise), which forces a CORS preflight for cross-origin
requests so a third-party form cannot log a browser into another account.

**Response 200** — the same data as `/api/auth/me/` plus a fresh CSRF token (ProcessWire resets
CSRF tokens on login):

```json
{
  "success": true,
  "authenticated": true,
  "user": { "id": 42, "name": "john", "email": "john@example.com", … },
  "access": { "isSuperuser": false, "roles": [ … ], "permissions": [ … ], "templates": { … }, "fields": { … } },
  "csrf": { "tokenName": "TOKEN_NAME", "tokenValue": "TOKEN_VALUE" }
}
```

**Response 401** — wrong credentials

```json
{ "success": false, "message": "Invalid credentials" }
```

---

### Logout

```
POST /api/auth/logout/
X-CSRF-Token: TOKEN_VALUE
```

Returns `403` without a valid CSRF token while logged in.

**Response 200**

```json
{ "success": true }
```

---

### Current User

```
GET /api/auth/me/
```

**Response 200** (logged in)

```json
{
  "authenticated": true,
  "user": {
    "id": 42,
    "name": "john",
    "email": "john@example.com",
    "language": null,
    "created": "2026-12-02T08:04:11-05:00",
    "modified": "2026-12-02T08:04:11-05:00",
    "fields": { "first_name": "John" }
  },
  "access": {
    "isSuperuser": false,
    "roles": ["guest", "editor"],
    "permissions": ["page-edit", "page-view"],
    "templates": {
      "article": {
        "label": "Article", "inherited": false,
        "view": true, "edit": true, "create": true, "addChildren": false, "delete": false
      },
      "basic-page": {
        "label": "Basic page", "inherited": true,
        "view": null, "edit": null, "create": null, "addChildren": null, "delete": null
      }
    },
    "fields": {
      "price": { "view": true, "edit": false }
    }
  }
}
```

| Key | Meaning |
|---|---|
| `authenticated` | `false` on `401`; then `user` and `access` are `null` (same shape, no special case). |
| `user` | Who the user is. `fields` holds custom fields on the user template: raw values, pages as `{id,name,title}`, files as `{url,description}`. Always an object, even when empty. |
| `access.isSuperuser` | Superusers can do everything. Their `permissions` list holds every permission and all template/field actions are `true`. |
| `access.roles` | Role names. Every user also has `guest`. |
| `access.permissions` | Every permission the user has through any role. Use for features that are not about pages (custom permissions such as `dashboard-reports`). |
| `access.templates` | Keyed by template name. What the user may do with pages using that template: `view`, `edit`, `create` (new pages of this template), `addChildren` (under pages of this template), `delete`. When `inherited` is `true`, the template sets no access rules: access comes from the page's parents, the actions are `null`, and you decide per page from JsonApi's per-page `access.edit`/`access.delete` flags. |
| `access.fields` | Keyed by field name. Only fields with field-level access control appear. Fields not listed have no extra restrictions. |

Maps are keyed by name, not ID, because names are the same in every environment.

TypeScript type:

```ts
type TemplateAction = 'view' | 'edit' | 'create' | 'addChildren' | 'delete';

type TemplateAccess = { label: string; inherited: boolean } & Record<TemplateAction, boolean | null>;

interface MeResponse {
  authenticated: boolean;
  user: {
    id: number;
    name: string;
    email: string;
    language: { name: string; title: string } | null;
    created: string;  // ISO 8601
    modified: string; // ISO 8601
    fields: Record<string, unknown>;
  } | null;           // null when not authenticated (401)
  access: {
    isSuperuser: boolean;
    roles: string[];
    permissions: string[];
    templates: Record<string, TemplateAccess>;
    fields: Record<string, { view: boolean; edit: boolean }>;
  } | null;           // null when not authenticated (401)
}
```

To add data (avatar, preferences, …), hook `Auth::getUserData`:

```php
$wire->addHookAfter('Auth::getUserData', function(HookEvent $event) {
    $data = $event->return;
    $data['user']['avatar'] = $event->arguments(0)->avatar?->httpUrl;
    $event->return = $data;
});
```

**Response 401** (not logged in)

```json
{ "authenticated": false, "user": null, "access": null }
```

---

### Session Check

```
GET /api/auth/session/
```

```json
{ "authenticated": true }
```

---

### CSRF Token

```
GET /api/auth/csrf/
```

```json
{
  "tokenName":  "TOKEN_NAME",
  "tokenValue": "TOKEN_VALUE",
  "header":     "X-CSRF-Token"
}
```

Send `X-CSRF-Token: TOKEN_VALUE` on every state-changing request (anything but GET/HEAD/OPTIONS)
made with a logged-in session: `/api/auth/logout/` and all JsonApi/ApiRouter requests. Requests
carrying a valid API key are exempt. Missing or invalid tokens get `403`.

---

## Request language

Every API request is answered in one language: the one named by `?lang` (a ProcessWire
language name such as `es`), or the default language without it. No headers are read and the
user's saved language is never used, so the same URL gives the same language to everyone.

```
GET /api/pw/pages/1042/?lang=es     → Spanish values and labels
GET /api/pw/pages/1042/             → default language
GET /api/pw/pages/1042/?lang=xx     → 400 Unknown language 'xx'
```

`authorizeApiRequest()` applies it, so JsonApi, ApiRouter endpoints, Abilities, Mcp and OpenApi
all follow it without code of their own. The user's language is changed for the request only
and never saved. `user.language` in `/api/auth/me/` stays the user's saved preference: a front
end can read it and send it as `?lang`.

## Public Service API

API modules authenticate with a single call. It sends CORS headers, answers `OPTIONS`
preflight with `204`, then checks the API key, login and CSRF, and sets the request language.
When it returns `false`, the response (`204`, `400`, `401` or `403` JSON) has already been sent
and the caller must stop:

```php
/** @var Auth $auth */
$auth = $this->wire('modules')->get('Auth');

if (!$auth->authorizeApiRequest('JsonApi')) return;
```

To add a new API module, add it to the `Auth::apis` constant so it appears in the
**Require Login** setting. The lower-level methods remain available:

```php
// Whether login is required for an API (per module config)
$auth->requiresLogin('ApiRouter');

// Send CORS headers from module config
$auth->sendCorsHeaders();

// Check whether API key auth is required (per module config)
if ($auth->requiresApiKey()) {
    if (!$auth->validateApiKey()) {
        // reject with 401
    }
}

// Retrieve the client name after a successful validateApiKey() call
$client = $auth->getApiClient(); // e.g. 'frontend'
```

---

## Front-end Usage (TypeScript / fetch)

### Login

```ts
const res = await fetch('https://cms.example.com/api/auth/login/', {
  method:      'POST',
  credentials: 'include',
  headers:     { 'Content-Type': 'application/json' },
  body:        JSON.stringify({ email, password }),
});
const data = await res.json();
const csrfToken = data.csrf.tokenValue; // send as X-CSRF-Token on POST/DELETE requests
```

### Get Current User

```ts
const res = await fetch('https://cms.example.com/api/auth/me/', {
  credentials: 'include',
});
const me: MeResponse = await res.json();
if (!me.authenticated) { /* show login */ }
const canEditArticles = me.access.isSuperuser || me.access.templates.article?.edit === true;
```

### Logout

```ts
await fetch('https://cms.example.com/api/auth/logout/', {
  method:      'POST',
  credentials: 'include',
  headers:     { 'X-CSRF-Token': csrfToken },
});
```

---

## `.htaccess` — required for cross-domain Bearer tokens

Inside your existing `RewriteEngine On` block:

```apache
RewriteCond %{HTTP:Authorization} ^(.*)
RewriteRule .* - [e=HTTP_AUTHORIZATION:%1]

RewriteCond %{REQUEST_METHOD} OPTIONS
RewriteRule .* - [L]
```
