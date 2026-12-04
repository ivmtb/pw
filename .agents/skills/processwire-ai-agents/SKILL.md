---
name: processwire-ai-agents
description: Workflows for connecting AI apps and agents (Claude, ChatGPT, Claude Code, Cursor, scripts) to this site - the application's MCP server (/api/mcp/, Office) and each website's (/api/cms/mcp/{site}/, CMS) - as the person (roles office-ai-user / cms-ai-user, OAuth) or as a dedicated AI agent user (roles office-ai-agent / cms-ai-agent, API key or OAuth), the Connectors and Apps and AI tabs in the user editor, Connected apps in Office and the CMS, the mcp log. Use when someone wants to connect their AI app, create an AI agent for a website or the application, choose between "acts as you" and "acts as itself", give or remove AI access, find out what an agent did, stop an agent, or when a connection fails (no sign-in window, "Your account can't connect apps here", consent shows the wrong user, 401/403/404 from an MCP server, Claude or ChatGPT can't reach the site). For OAuth internals use processwire-oauth; for building MCP tools use processwire-mcp.
---

# AI agents and connected apps

## Source of truth

- `site/modules/Mcp/AGENTS.md` → Servers (system server, agent roles, `mcp` log).
- `site/modules/Cms/AGENTS.md` → "MCP: one server per website" (tools, rules, agent users).
- `site/modules/Oauth/AGENTS.md` (sign-in for Claude/ChatGPT) and the `processwire-oauth` skill.
- `site/modules/Framework/hooks/user-apps-tab.php` (Apps and AI tab),
  `site/modules/Mcp/hooks/user-connectors-tab.php` (Connectors tab).
- Skills: `processwire-mcp` (servers and tools), `processwire-cms` (websites).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The two ways

| | **As you** (your own account) | **As itself** (an AI agent user) |
|---|---|---|
| Who it acts as | The person who connected it | A separate user, e.g. `acme-agent` |
| "Modified by" | The person | The agent |
| What it can do | Everything the person can | Only what its roles allow |
| Roles | `cms-ai-user` (websites) / `office-ai-user` (application) on the person | `website-editor` (or `-admin`) + `cms-ai-agent`, only its website ticked / work roles + `office-ai-agent` |
| Connects with | OAuth (Claude, ChatGPT), approved by the person | API key, or OAuth approved by logging in **as the agent user** |
| Best for | Someone working with Claude or ChatGPT themselves | An AI that works on its own or for a client |

Role rules:
- `*-ai-user` and `*-ai-agent` grant only "may connect" (`mcp-use`, `cms-mcp-use`). What it
  may change always comes from the other roles (and the Websites field).
- Agents never get `office-user` / `cms-user` (those open the apps); people never get
  `*-ai-agent`.
- Website agents and application agents are separate: different servers, permissions, and
  OAuth tokens that work only on the server they were issued for.

---

## 1. Connect your own AI app (acts as you)

1. An admin gives the person `cms-ai-user` (websites) and/or `office-ai-user` (application).
2. The person opens **Connected apps** in the user menu of the CMS or Office → **How to connect
   Claude or ChatGPT** (or an admin opens the user's **Connectors** tab): it shows their address
   and the steps.
3. In Claude: Settings → Connectors → Add custom connector → name + address → Add → Connect.
   In ChatGPT (paid plans): Settings → Apps & Connectors → Advanced settings → Developer mode →
   Create → name, address, OAuth.
4. A window of the site opens: log in, check the app and server, click **Allow**.

Needs the Oauth module. Without it, connections use API keys (section 2, step 3a).

## 2. Create an AI agent user (acts as itself)

1. Access → Users → Add: name after the agent (`acme-agent`), a long random password.
2. Roles:
   - website: `website-editor` (or `website-admin` to also change website settings) +
     `cms-ai-agent`; **Websites:** only its website;
   - application: the roles for its work + `office-ai-agent`.
3. Connect it (the user's **Connectors** tab has the address and steps):
   a. **API key** (Claude Code, Cursor, scripts): Content tab → API key → Generate → save; copy
      the key (shown once). Client: the address + `Authorization: Bearer pwk_…`. Claude Code:
      `claude mcp add --transport http acme https://core.example.com/api/cms/mcp/acme/ --header "Authorization: Bearer pwk_…"`
   b. **OAuth** (Claude, ChatGPT): add the address in the app; in the window that opens log in
      **as the agent user** (log out first or use a private window if you're logged in as
      yourself), click Allow.
4. Check the user's **Apps and AI** tab: it lists what the user can do and warns about role
   mistakes.

## 3. Follow what agents do

- **Setup → Logs → `mcp`:** one line per tool call: user, server (`system`, `cms:acme`), tool,
  outcome, target, and `via={app}` for OAuth apps.
- **"Modified by" / "Created by"** on pages and items (CMS edit sidebar, JsonApi
  `createdBy`/`modifiedBy`).
- **Connected apps** (user menu, superusers can show everyone's) or the user's **Connectors** tab.

## 4. Stop or limit an agent

| To | Do |
|---|---|
| Disconnect one OAuth app | Connected apps → Disconnect (immediate) |
| Stop an API key | User → API key → Revoke the key |
| Stop everything a person's AI can do | Remove `cms-ai-user` / `office-ai-user` |
| Stop an agent user | Remove `cms-ai-agent` / `office-ai-agent`, or unpublish / delete the user |
| Limit an agent to fewer websites | Untick them in its Websites field |
| Limit what it can change | Change its work roles (e.g. `website-editor` instead of `website-admin`) |

## 5. Debug a connection

| Symptom | Check |
|---|---|
| Claude/ChatGPT can't reach the site | It must be public HTTPS; a local `*.ddev.site` isn't reachable (use a tunnel, staging, or Claude Code locally) |
| No sign-in window, just "unauthorized" | Oauth module not installed (use an API key), or see `processwire-oauth` → Debug |
| "Your account can't connect apps here" | The logged-in user lacks `cms-ai-user`/`office-ai-user` (or the agent role) |
| Consent says "as you" but should be the agent | Logged in as yourself in that browser: log out or use a private window |
| 401 with an API key | Wrong or revoked key |
| 403 "may not use this MCP server" | The key's user lacks `cms-mcp-use` / `mcp-use` (an `*-ai-user` or `*-ai-agent` role) |
| 404 "Website not found" | The website isn't ticked in the user's Websites, or it's unpublished / hidden |
| Tool error `not_found` / `forbidden` | Page not on that website; home page rules (no rename, move, unpublish, trash) |
| A website agent sees no application tools | By design: website and application servers never share tools |
