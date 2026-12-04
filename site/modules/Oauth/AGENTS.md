# Oauth (title: OAuth)

OAuth 2.1 authorization server for the **MCP servers** (`/api/mcp/`, a website's
`/api/cms/mcp/{site}/`), following the MCP authorization spec. Lets clients that only speak
OAuth (Claude.ai and ChatGPT connectors) connect as the person who approves it. **Optional:**
without it, Auth works with API keys only. The class is `Oauth` so routes are `/api/oauth/…`.
Workflows: the `processwire-oauth` skill (the module) and `processwire-ai-agents` (connecting
AI apps and agent users).

## How a client connects

1. The client calls the MCP server without a token → `401` with
   `WWW-Authenticate: Bearer resource_metadata="…/.well-known/oauth-protected-resource/{path}"`
   (Auth's header, extended by `hooks/www-authenticate.php`).
2. It reads that **protected resource metadata** (RFC 9728) and the **authorization server
   metadata** at `/.well-known/oauth-authorization-server` (RFC 8414).
3. It **registers** (`POST /api/oauth/register/`, RFC 7591; public client, no secret).
4. It sends the person to **`/api/oauth/authorize/`** (code flow, PKCE S256 required,
   `resource` = the MCP server URL). Core keeps the request and redirects to the **consent
   screen in the app of that server**: Office (`OFFICE_URL`) for `/api/mcp/`, the CMS
   (`CMS_URL`) for a website. Core stays headless.
5. The person logs in there, sees "Connect Claude? It wants to read and change the pages… as
   you" and allows or denies (`GET`/`POST /api/oauth/requests/{id}/`). Only users with the
   server's permission can allow; the app shows why otherwise:
   - a **person** connecting their own AI app: role `cms-ai-user` (`cms-mcp-use`) or
     `office-ai-user` (`mcp-use`), plus their usual roles;
   - a **dedicated agent user** (`cms-ai-agent` / `office-ai-agent`): an admin logs in as it on
     the consent screen.
6. The client exchanges the code at **`/api/oauth/token/`** (form data, PKCE verifier) for an
   access token (`pwo_…`, 1 hour) and a refresh token (`pwr_…`, 30 days, rotates on use).
7. It calls the MCP server with `Authorization: Bearer pwo_…`; Auth's `authenticateBearer`
   hook (`hooks/authenticate-bearer.php`) makes the request run as that person.

## Rules

- **Tokens are bound to one MCP server** (resource indicator, RFC 8707): a token works only on
  the exact path it was issued for. On another website, on `/api/mcp/` or on `/api/pw/` it is
  `401 invalid_token`. This is the hard separation between application and website agents.
- Only SHA-256 hashes of codes, requests and tokens are stored. Codes and requests live 10
  minutes and are single use; a wrong PKCE verifier burns the code.
- Times are written and compared with PHP's clock only (`sqlTime()`), never SQL `NOW()`.
- The MCP log shows OAuth calls with `via={client name}`; Auth's `getApiClient()` is
  `oauth:{client name}`.
- Expired grants, dead tokens and clients nothing uses after 30 days are removed on authorize
  and token requests (`cleanup()`).
- **Which servers exist** comes from `Mcp::serverAt($path)` (hookable; Cms adds
  `hooks/mcp-server-at.php`). A new MCP server elsewhere becomes an OAuth resource by hooking it.

## Endpoints

| Method | Path | |
|---|---|---|
| GET | `/.well-known/oauth-authorization-server` | Server metadata (path hook) |
| GET | `/.well-known/oauth-protected-resource/{mcp path}` | Resource metadata; 404 for other paths |
| POST | `/api/oauth/register/` | Register a client (JSON) → `201 {client_id, …}` |
| GET | `/api/oauth/authorize/` | Start; `302` to the consent screen or back to the client with `error` |
| GET / POST | `/api/oauth/requests/{id}/` | Consent screen data / `{approve: bool}` → `{redirect}` (login, CSRF) |
| POST | `/api/oauth/token/` | Form: `authorization_code` or `refresh_token` → tokens; errors `{error, error_description}` |
| POST | `/api/oauth/revoke/` | Form: `token` (RFC 7009) |
| GET | `/api/oauth/connections/` | The user's connected apps (`?all=1` for superusers) |
| DELETE | `/api/oauth/connections/{id}/` | Disconnect (UserAdmin disconnects another user's app with `Oauth::disconnect($id, $user)`, `/api/user-admin/users/{id}/connections/`) |

Office and the CMS show these as **Connected apps** in the user menu (a dialog,
`components/connected-apps-dialog.tsx`) for users who may connect apps there; superusers can
switch to everyone's.

`/api/oauth/` is added to Auth's **Public paths** on install (the endpoints check login
themselves where needed).

## Requirements

- **`.htaccess` exception for `/.well-known`** (section 5A, already in P3's `.htaccess`):
  ProcessWire's default blocks paths starting with a dot. On nginx/Caddy allow
  `/.well-known/oauth-*` to reach `index.php`.
- `OFFICE_URL` / `CMS_URL` (Framework) for the consent screens; the apps' `routes/oauth/consent.tsx`.
- HTTPS in production (OAuth 2.1). Redirect URIs must be https or http on localhost.
- AutoloadHooks passes handler return values on (path hooks answer with them).

## Files

| Path | What |
|---|---|
| `Oauth.module.php` | Clients, requests, codes, tokens, metadata, tables (`oauth_clients`, `oauth_grants`, `oauth_tokens`), `OAuthException` |
| `api/` | Endpoints above; `token.form.php` and `revoke.form.php` take form data |
| `hooks/authenticate-bearer.php` | `Auth::authenticateBearer`: access tokens → user |
| `hooks/www-authenticate.php` | `Auth::wwwAuthenticate`: `resource_metadata` on MCP paths |
| `hooks/well-known-*.php` | Discovery documents (URL hooks) |
