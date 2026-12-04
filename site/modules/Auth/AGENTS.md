# Auth

Headless authentication module for ProcessWire. Provides session-based auth endpoints for external frontends (React, Astro, Next.js, mobile apps) and is the single place for all API authentication (CORS, API keys, login requirements, CSRF) used by ApiRouter and JsonApi.

## API variable

None. Accessible via `wire('modules')->get('Auth')` or as a dependency inside ApiRouter/JsonApi.

## Auth endpoints

All endpoints are registered as URL hooks in `init()`. Other methods get `405`.

| Method | URL             | Description                                      |
|--------|-----------------|--------------------------------------------------|
| POST   | `/api/auth/login/`  | Log in with `login` (email or user name) + `password`. JSON body only (`415` otherwise) |
| POST   | `/api/auth/logout/` | Destroy session. Requires `X-CSRF-Token` when logged in (`403` otherwise) |
| GET    | `/api/auth/me/`     | `user` (who) and `access` (roles, permissions, template and field access), or `401` |
| GET    | `/api/auth/session/`| Return `{"authenticated": true/false}`           |
| GET    | `/api/auth/csrf/`   | Return CSRF token name + value                   |

### Login request

```json
POST /api/auth/login/
Content-Type: application/json

{ "login": "user@example.com", "password": "secret" }
```

`login` is an email address (contains `@`) or a user name (`{ "login": "john", … }`).
`email` is still accepted in place of `login` for older clients. Wrong credentials and
unknown users both get `401 Invalid credentials`; ProcessWire's login throttle applies.

### Login success response

Same data as `/api/auth/me/` (below) plus `"success": true` and a fresh CSRF token, because
ProcessWire resets CSRF tokens on login:

```json
{ "success": true, "authenticated": true, "user": { … }, "access": { … },
  "csrf": { "tokenName": "TOKEN", "tokenValue": "abc123" } }
```

### `/api/auth/me/` response

Built by the hookable `Auth::getUserData(User $user)`. Use it to show or hide dashboard
features with ProcessWire's own ACL:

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

Helpers for the front-end:

```ts
const can = (me: MeResponse, template: string, action: TemplateAction) =>
  !!me.access && (me.access.isSuperuser || me.access.templates[template]?.[action] === true);

const hasPermission = (me: MeResponse, name: string) =>
  !!me.access && (me.access.isSuperuser || me.access.permissions.includes(name));
```

Add or change data with a hook, e.g. in `/site/ready.php`:

```php
$wire->addHookAfter('Auth::getUserData', function(HookEvent $event) {
    $data = $event->return;
    $data['user']['initials'] = strtoupper(substr($data['user']['name'], 0, 2));
    $event->return = $data;
});
```

### CSRF

```json
GET /api/auth/csrf/
→ { "tokenName": "TOKEN", "tokenValue": "abc123", "header": "X-CSRF-Token" }
```

Send the token as `X-CSRF-Token: abc123` on every state-changing request (anything but
GET/HEAD/OPTIONS) made with a logged-in session: `/api/auth/logout/`, and all JsonApi and
ApiRouter requests. Requests with a valid API key are exempt. Missing or invalid tokens
get `403`. Use the token from the login response, or fetch a new one after logging in.

**No caching.** Every API response (Auth's own endpoints and every API that calls
`authorizeApiRequest()`) is sent with `Cache-Control: no-store, no-cache, must-revalidate,
private`, replacing ProcessWire's session cache limiter, which lets browsers cache guest GETs
for hours. Otherwise a token fetched before login came back from the browser cache after a
reload, and every write failed with `Invalid or missing CSRF token`. An endpoint that should
be cached sends its own `Cache-Control`. Office's `lib/api.ts` also fetches with
`cache: "no-store"`.

## Public service methods

Used by ApiRouter and JsonApi — not for endpoint files. API modules call only
`authorizeApiRequest()`; the other methods are its building blocks.

```php
$auth = wire('modules')->get('Auth');

// Full pipeline: no-cache + CORS headers → OPTIONS preflight (204) → API key → login → CSRF → request language.
// Returns false when it has already sent the response (204, 400, 401 or 403 JSON); the caller must stop.
if(!$auth->authorizeApiRequest('JsonApi')) return;

$auth->applyRequestLanguage(): bool;  // Set the current user's language from ?lang (default without it); false = 400 sent
$auth->getRequestLanguage();          // Language|null|false: requested or default; null without LanguageSupport; false = unknown

$auth->hasValidCsrfToken(): bool;     // X-CSRF-Token header matches the session token
$auth->getUserData($user): array;     // Data returned by /api/auth/me/ (hookable)
$auth->requiresLogin('JsonApi'): bool; // Whether login is required for an API (from module config)
$auth->sendCorsHeaders();       // Send Access-Control-* headers per module config
$auth->validateApiKey(): bool;  // Bearer token: $config->apiKeys key, or a personal key (makes its user current)
$auth->requiresApiKey(): bool;  // Whether API key is required (from module config)
$auth->getApiClient(): ?string; // Client name from the last successful validateApiKey() call ("user:{name}" for personal keys)

// Personal API keys (one per user)
$auth->generateApiKey($user): string; // New key, returned once; replaces the old one; stores only its hash
$auth->revokeApiKey($user): void;
$auth->hasApiKey($user): bool;
$auth->getApiKeyUser($token): ?User;  // User of a personal key (null: invalid, revoked or unpublished user)
$auth->getApiKeyRequestUser(): ?User; // User authenticated by a personal key in this request
```

## Config settings

All configured at **Admin → Modules → Auth**.

| Setting          | Key               | Default                                  | Description                                          |
|------------------|-------------------|------------------------------------------|------------------------------------------------------|
| Require API Key  | `requireApiKey`   | `0`                                      | Reject requests without valid Bearer token           |
| Require Login    | `requireLogin`    | `['JsonApi']`                            | APIs that require a logged-in user (checkboxes: JsonApi, ApiRouter) |
| Public paths     | `publicPaths`     | *(empty)*                                | URL path prefixes exempt from Require Login, one per line, relative to the site root (`/api/cms/websites/`). Whole segments; requests with `%`, `..`, `//` or `\` in the path never match. API key, CSRF and page/template access still apply. `isPublicPath($path)`, `publicPaths()` |
| Allowed Origins  | `corsOrigins`     | *(empty)*                                | Newline-separated origins; `*` allows all            |
| Allowed Methods  | `corsMethods`     | `GET, POST, PATCH, PUT, DELETE, OPTIONS`             | CORS allowed methods                                 |
| Allowed Headers  | `corsHeaders`     | `Content-Type, Authorization, X-CSRF-Token` | CORS allowed headers                             |
| Allow Credentials| `corsCredentials` | `0`                                      | Sends `Access-Control-Allow-Credentials: true`       |
| Preflight Max Age| `corsMaxAge`      | `0`                                      | Seconds browsers cache preflight (0 = omit header)   |

## Hooks for other token types

Auth works with API keys alone. Two hookable methods let a module add other tokens (the
optional **Oauth** module does):

- `Auth::authenticateBearer(string $token)`: called for a Bearer token that is neither a
  personal nor a client key. Return the `User` it acts as, `false` (yours but invalid →
  `401 invalid_token`) or `null` (not yours). Set the log name with `setApiClient()`.
- `Auth::wwwAuthenticate(string $error)`: the `WWW-Authenticate` value of 401 responses
  (`Bearer`, `Bearer error="invalid_token"`); OAuth adds `resource_metadata` on MCP paths.

## API keys

There are two kinds, both sent as `Authorization: Bearer …`:

| Kind | Where | Acts as | Use for |
|---|---|---|---|
| **Personal** (`pwk_` + 40 chars) | One per user, field `api_key` on the user template (SHA-256 hash only) | That user: roles, permissions and template access apply | MCP clients, scripts and integrations working for a person |
| **Client** | `$config->apiKeys` in `site/config.php` | The current session user, or guest | A front-end or server that is not a ProcessWire user |

Either kind satisfies **Require API Key** and skips the CSRF check.

### Personal keys

- Generate in the admin: edit the user → **API key** → **Generate a key** (or **Replace** /
  **Revoke**) → save. The key is shown once, in a notice. In code: `$auth->generateApiKey($user)`.
- The request runs as the key's user through `$users->setCurrentUser()`. No session is logged
  in, so nothing persists between requests. `/api/auth/me/` and `/api/auth/session/` also accept
  the key.
- A `pwk_` token that matches no user (wrong, revoked, or the user is unpublished) is **always**
  `401 Invalid API key`, even when the API is public, so clients notice a broken key.
- Generating and revoking are written to the `auth-api-keys` log.
- Schema: `migrations/fields/api_key.php` (field `api_key`) and
  `migrations/afterData.php` (adds it to every user template). `getUserData()` never
  returns it, and JsonApi never serves user pages.

### Client keys

Define named keys in `site/config.php`:

```php
$config->apiKeys = [
    'frontend' => 'your-long-secret-token-here',
    'mobile'   => 'another-secret-token',
];
```

Clients send: `Authorization: Bearer your-long-secret-token-here`

## Request language

The language of every API request is `?lang={name}`, where `{name}` is a ProcessWire language
page name (`default`, `es`, …). Without `?lang` (or with `?lang=`) it is the default language.
Nothing else picks it: no `Accept-Language` or custom headers, and never the user's saved
language. The same URL returns the same language for a guest, a logged-in user and an API key.

- `authorizeApiRequest()` calls `applyRequestLanguage()` after its other checks, so JsonApi,
  ApiRouter (and Abilities, Mcp and `site/api/` endpoints through it) and OpenApi all get it.
  `/api/auth/me/`, `/session/` and `/login/` apply it too.
- It sets `$user->language` for the request with `setQuietly()`: saving the user in the same
  request never stores it as their preference.
- An unknown name (names are exact and lowercase: `ES` is unknown) returns `400`
  `{"success": false, "message": "Unknown language 'xx'"}`. Without LanguageSupport any
  `?lang` is unknown.
- `user.language` in `/api/auth/me/` and `/login/` is the user's **saved** language, not the
  request language. Front ends read it once and send it back as `?lang` on their requests.
- OpenApi documents it once as `#/components/parameters/Lang` on every operation.

Endpoint code never reads `?lang`: `$user->language`, formatted values, `getLabel()` and
`__()` already follow it. `lang` is reserved as a query parameter name on every API.

## Rejections

`authorizeApiRequest()` answers rejected requests with `401` and
`{"success": false, "message": "Invalid API key"}` (a personal key that matches no user, with
`WWW-Authenticate: Bearer error="invalid_token"`),
`{"success": false, "message": "Invalid or missing API key"}` or
`{"success": false, "message": "Not authenticated"}`, missing/invalid CSRF tokens with
`403` and `{"success": false, "message": "Invalid or missing CSRF token"}`, and an unknown
`?lang` with `400` and `{"success": false, "message": "Unknown language 'xx'"}`.

## Adding another API module

Add its name and label to the `Auth::apis` constant so it appears in the **Require Login**
setting, then call `authorizeApiRequest('YourModule')` before handling each request.
Registered APIs: `JsonApi`, `ApiRouter`, `OpenApi`.

## OpenAPI

`Auth::getOpenApi()` contributes the `/api/auth/*` endpoints, the `MeResponse` and `CsrfToken`
schemas, and the security schemes other modules reference: `sessionCookie`, `bearerAuth` and
`csrfToken` (see `site/modules/OpenApi/AGENTS.md`).

API modules set each operation's `security` with
`$auth->getOpenApiSecurity('JsonApi', $method, ?bool $loginRequired = null)`. It mirrors
`authorizeApiRequest()` under the current settings, so the spec always matches what is enforced:

| Settings | GET | POST/PATCH/PUT/DELETE |
|---|---|---|
| No key, no login | anonymous \| session | anonymous \| session + CSRF \| session + key |
| Login required | session | session + CSRF \| session + key |
| Key + login required | session + key | session + key |
| Key, no login | key | key |

## Cookie behaviour

Cross-domain front-ends need `$config->sessionCookieSameSite = 'None';` in `/site/config.php` (set in this install). ProcessWire then sends both the session cookie and the login challenge cookie as `Secure; HttpOnly; SameSite=None`, and expires them the same way on logout. Auth does not set cookies itself. The module config screen shows a warning when the setting is missing.

This requires HTTPS in production — `SameSite=None` cookies are blocked by browsers over HTTP.

## Dependencies

None. Other API modules (ApiRouter, JsonApi) depend on Auth.

## Notes

- Bearer token comparison uses `hash_equals()` (constant-time) to prevent timing attacks.
- `Authorization` header is read from both `HTTP_AUTHORIZATION` and `REDIRECT_HTTP_AUTHORIZATION` for compatibility with Apache.
- When `corsCredentials` is `true`, origin `*` is silently ignored (browsers reject that combination).
- CORS headers are stripped of CR/LF to prevent header injection from admin-supplied config values.
