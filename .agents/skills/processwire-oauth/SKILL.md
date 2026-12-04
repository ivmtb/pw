---
name: processwire-oauth
description: Workflows for the Oauth module (site/modules/Oauth, title OAuth), the optional OAuth 2.1 authorization server for this site's MCP servers (/api/mcp/ and the websites' /api/cms/mcp/{site}/) following the MCP authorization spec - discovery at /.well-known/oauth-authorization-server and /.well-known/oauth-protected-resource/…, dynamic client registration, authorization code with PKCE S256, consent screens in Office and the CMS app, access tokens bound to one MCP server, rotating refresh tokens, revocation, connected apps. Use when installing or deploying OAuth (HTTPS, OFFICE_URL/CMS_URL, the .well-known exception in .htaccess or nginx/Caddy, Auth public paths), making a new MCP server an OAuth resource, testing the OAuth flow without a real client, changing token lifetimes or scopes, adding client ID metadata documents, reviewing its security, or debugging protocol errors (invalid_grant, invalid_target, invalid_token, redirect_uri not registered, discovery 404/403, a 401 without resource_metadata, codes that look expired at once). For connecting an AI app or creating agent users, use processwire-ai-agents.
---

# OAuth (Oauth module)

## Source of truth

- `site/modules/Oauth/AGENTS.md`: flow, rules, endpoints, requirements, files. Read it first.
- `site/modules/Oauth/Oauth.module.php`: clients, grants, tokens, metadata (one class).
- `site/modules/Auth/AGENTS.md` → "Hooks for other token types" (`authenticateBearer`,
  `wwwAuthenticate`); `site/modules/Mcp/AGENTS.md` → Servers (`Mcp::serverAt()`).
- Front ends: `office/src/routes/oauth/consent.tsx`, `cms/src/routes/oauth/consent.tsx`,
  `components/connected-apps-dialog.tsx` in both apps.
- Skills: `processwire-ai-agents` (using it: connecting apps, agent users),
  `processwire-mcp` (servers and tools), `processwire-auth`.

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules (don't break these)

- **Optional.** Auth works with API keys alone. OAuth plugs in through Auth's hookable
  `authenticateBearer()` / `wwwAuthenticate()`; never put OAuth code into Auth.
- **A token works on exactly one MCP server** (the `resource` it was issued for, RFC 8707).
  `Oauth::authenticate()` compares the token's resource path with the request path; anything
  else is `invalid_token`. This is what keeps website agents and application agents apart.
- **PKCE S256 only, public clients only** (no client secrets), codes and consent requests
  single use and 10 minutes, a wrong verifier burns the code.
- **Only SHA-256 hashes** of codes, requests and tokens are stored (`pwo_` access 1 h, `pwr_`
  refresh 30 days, rotating: the old pair dies on refresh).
- **PHP's clock only:** times are written and compared with `sqlTime()`, never SQL `NOW()`
  (database and PHP time zones differ; mixing them makes fresh codes look expired).
- **Core stays headless:** the consent screen is a front-end route; Core only redirects to it
  and answers `/api/oauth/requests/{id}/`.
- **Who may approve** is the MCP server's permission (`mcp-use`, `cms-mcp-use`), checked when
  the code is issued; `Mcp` checks it again on every call.

---

## 1. Install and deploy

1. Modules → Refresh → Install **OAuth** (class `Oauth`, routes `/api/oauth/`). Install creates
   `oauth_clients`, `oauth_grants`, `oauth_tokens` and adds `/api/oauth/` to Auth → Public paths.
2. `OFFICE_URL` and/or `CMS_URL` in Core's `.env` (Framework): the consent screens live there.
   Without the matching URL, `authorize` redirects back with `server_error`.
3. HTTPS everywhere in production (OAuth 2.1, `SameSite=None` cookies). Redirect URIs must be
   https, or http on localhost.
4. **`/.well-known` must reach ProcessWire.** P3's `.htaccess` has the exception (section 5A:
   `^\.(?!well-known$)`); ProcessWire's stock file returns 403. On nginx/Caddy, route
   `/.well-known/oauth-authorization-server` and `/.well-known/oauth-protected-resource/…` to
   `index.php` and keep other dot-paths blocked.
5. Check:
   ```bash
   curl -s https://core.example.com/.well-known/oauth-authorization-server        # JSON, issuer = https://core.example.com
   curl -s https://core.example.com/.well-known/oauth-protected-resource/api/mcp/ # resource + authorization_servers
   curl -si -X POST https://core.example.com/api/mcp/ -H 'Content-Type: application/json' \
     -d '{"jsonrpc":"2.0","id":1,"method":"initialize"}' | grep -i www-authenticate     # … resource_metadata="…"
   ```

**Copying a database:** tokens store the server's path, not the host, so a production token
would also work on a staging copy. When copying production data to another environment, clear
them there: `DELETE FROM oauth_tokens; DELETE FROM oauth_grants;` (clients may stay).

## 2. Make a new MCP server an OAuth resource

OAuth knows servers only through `Mcp::serverAt($path)` (hookable). For a server at a new path,
add a hook file in its module (copy `site/modules/Cms/hooks/mcp-server-at.php`):

```php
return [
	'hook' => 'Mcp::serverAt',
	'handler' => function (HookEvent $event) {
		if ($event->return) return;
		$path = '/' . trim(explode('?', (string) $event->arguments(0), 2)[0], '/') . '/';
		if ($path !== rtrim($event->wire()->config->urls->root, '/') . '/api/shop/mcp/') return;
		$event->return = ['id' => 'shop', 'title' => 'Shop', 'permission' => 'shop-mcp-use', 'app' => 'office'];
	},
];
```

`app` picks the consent screen (`office` or `cms`). Then resource metadata, the 401 header and
token binding work for that path without touching the Oauth module.

## 3. Test the flow without a real client

Use a script (a real client needs a public URL). Steps and expected results:

1. `POST /api/oauth/register/` `{"client_name","redirect_uris":["https://client.example/cb"]}` → 201 `client_id`.
2. PKCE: `verifier` (43–128 chars), `challenge = base64url(sha256(verifier))`.
3. `GET /api/oauth/authorize/?response_type=code&client_id&redirect_uri&code_challenge&code_challenge_method=S256&state&resource={mcp url}`
   → 302 to `{app}/oauth/consent?request={id}`.
4. Log in (`POST /api/auth/login/`), `GET /api/oauth/requests/{id}/` (`allowed: true`),
   `POST` `{"approve": true}` with `X-CSRF-Token` → `{redirect}` with `code`, `state`, `iss`.
5. `POST /api/oauth/token/` **form data**: `grant_type=authorization_code, code, redirect_uri, client_id, code_verifier, resource` → tokens.
6. Call the MCP server with `Authorization: Bearer pwo_…` (200); the same token on another
   server, `/api/mcp/` or `/api/pw/` → 401 `invalid_token`.
7. `grant_type=refresh_token` → new pair; the old refresh and access tokens → 400 / 401.
8. `GET /api/oauth/connections/`, `DELETE …/{id}/` → the token stops at once.

Use a temporary user with the server's permission and delete it, its rows and the test clients
afterwards.

## 4. Change behaviour

- **Lifetimes, scope:** the class constants (`accessTtl`, `refreshTtl`, `grantTtl`, `scope`);
  update `site/modules/Oauth/AGENTS.md`.
- **Client ID metadata documents** (MCP 2025-11-25, a URL as `client_id`): not implemented;
  dynamic registration covers Claude.ai and ChatGPT. Adding it means fetching the document
  safely (reuse the Mcp module's `RemoteFile` rules: public IPs only, size cap) in `client()`.
- **Endpoints:** keep them thin; logic in `Oauth.module.php`; errors as
  `OAuthException($error, $description, $status)` → `{error, error_description}`.

## 5. Debug

| Symptom | Cause / check |
|---|---|
| Client never shows a sign-in window | No `resource_metadata` in the 401: OAuth not installed, or the path isn't a server (`Mcp::serverAt`) |
| `/.well-known/…` 403 | The `.htaccess` exception is missing (or nginx/Caddy blocks dot-paths) |
| `/.well-known/…` 404 | AutoloadHooks cache (refresh modules); or the URL isn't an MCP server |
| `authorize` → 400 "redirect_uri is not registered" | The client registered another URI; it must match exactly |
| `authorize` → back with `server_error` | `OFFICE_URL` / `CMS_URL` not set for that server's app |
| `invalid_target` | `resource` isn't an MCP server URL of this host, or differs between authorize and token |
| `invalid_grant` on a fresh code | Code already used, wrong verifier (burns it), wrong `client_id`; or clocks mixed (see rules) |
| `invalid_token` with a fresh token | Used on another server's path than it was issued for |
| Consent says "can't connect apps here" | The user lacks the server's permission (`cms-ai-user` / `office-ai-user` or an agent role) |
| Token endpoint 415 | Send `application/x-www-form-urlencoded` (it is a `.form.php` endpoint) |
