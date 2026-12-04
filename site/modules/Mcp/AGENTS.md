# Mcp

MCP server for the **people who use the finished site** (editors, clients). They connect Claude,
ChatGPT or another MCP client with their personal API key and read and write content as
themselves. It is not a developer tool: templates, fields and code are never exposed (for
that, use AgentTools' local stdio server, `php index.php --at-mcp`).

Workflows (exposing a template, giving a user access, testing): `processwire-mcp` skill.

## Servers

The module runs **MCP servers** through one JSON-RPC handler (`Mcp::handleHttp($message,
$server)`, `classes/Server.php`). A server has an id, a permission to connect, a title,
instructions and the abilities that are its tools. A server lists **only its own tools**, so
agents of one never reach another's:

| Server | Endpoint | Connect with | Tools |
|---|---|---|---|
| `system` | `POST /api/mcp/` | `mcp-use` (role `office-ai-agent` for agents) | abilities with `'mcp'` and no `server`, content tools (never for `website*` templates) |
| `cms:{site}` (Cms module) | `POST /api/cms/mcp/{site}/` | `cms-mcp-use` (role `cms-ai-agent`) | abilities with `'mcp' => ['server' => 'cms']`: one website's pages, items, menus |

An ability joins a server with `'mcp' => ['server' => 'name', …]`; without `server` it is a
system tool. Another module serves its own tools by building a `new \Mcp\Server(…)` and
calling `handleHttp()` from its endpoint (see `site/modules/Cms/api/mcp/[site].post.php`).

**People's own AI apps** (OAuth, Oauth module): role `office-ai-user` (system server) or
`cms-ai-user` (websites) grants the permission to connect; the app acts as the person.

**Agent users:** give each agent its own user, never a person's, with a marker role
(`office-ai-agent` or `cms-ai-agent`, which also grants the server's permission) plus the
roles for what it may do. Every tool call is logged in the **`mcp`** log (Setup → Logs):
user, server, tool, outcome and the page/item/menu it named.

`ContentAbilities::savePage($template, $page, $input)` and `fieldInputSchemas($template)` are
public so other servers write pages like the content tools do (typed values, files by URL).

## Endpoint

`POST /api/mcp/` (the system server; other servers answer the same way): MCP over Streamable
HTTP, **stateless**, JSON responses only (no SSE, no sessions). One JSON-RPC 2.0 message per
request.

| Method | Result |
|---|---|
| `initialize` | Negotiates `2025-11-25`, `2025-06-18` or `2025-03-26`; capabilities `tools`; `instructions` (user, content types, rules, plus the configured text) |
| `ping` | `{}` |
| `tools/list` | Tools the current user may run (not paginated) |
| `tools/call` | `content` (JSON text) + `structuredContent` (2025-06-18+). Ability errors come back as `isError: true` with `{error, message, errors}` so the model can fix its input |
| notifications, responses | `202`, no body |
| other methods | JSON-RPC `-32601` |

GET returns 405 (no SSE stream). An unsupported `MCP-Protocol-Version` header returns 400.

## Access

1. **Authentication**: personal API key, `Authorization: Bearer pwk_…` (Auth module, field
   `api_key` on the user template; generate it in the admin user editor). The request runs
   as that user, with no session and no CSRF. Without a key or session: 401 with
   `WWW-Authenticate: Bearer`. An invalid `pwk_` key: 401.
2. **Permission `mcp-use`** (this module's `migrations/permissions/mcp-use.php`): needed to
   connect at all (403). Give it to the user's roles in a role migration file.
3. **Per tool**: each ability's permission. Content tools check template access:
   find/get need `page-view`, create needs `page-edit` + the template's create role, update
   needs `page-edit`, trash needs `page-delete`, all in the template's context (a permission only
   counts from roles that have access to the template). Tools a user can't run are not listed.
4. **Per page and field**: every read and write goes through JsonApi's service methods, so page
   access, field access (`useRoles`), publish permission and validation apply like on `/api/pw/`.

## Tools

1. **Abilities** with `'mcp' => true` (see `site/modules/Abilities/AGENTS.md`). Tool name:
   `mcp['name']`, or the ability name with `/` → `_` (`blueprint/find-items` → `blueprint_find-items`).
   Names must match `[A-Za-z0-9_-]{1,64}`; duplicates and invalid names are skipped and logged.
2. **Content tools** for templates that opt in, in the template's migration file:

```php
// site/RockMigrations/templates/article.php
return [
	'label' => 'Article',
	'fields' => ['title', 'summary', 'body', 'images', 'category'],
	'mcp' => ['find', 'get', 'create', 'update', 'trash'], // any subset
	'mcpFields' => ['title', 'summary', 'body', 'images', 'category'], // optional: only these
	'mcpDescription' => 'News articles shown on the website', // optional: helps the model
];
```

| Operation | Ability | Tool | Notes |
|---|---|---|---|
| `find` | `content/article-find` | `find_article` | `q`, `filter` (validated selector), `parent`, `status`, `sort`, `limit` (≤100), `start`, `fields` |
| `get` | `content/article-get` | `get_article` | `id`; all (or `mcpFields`) values |
| `create` | `content/article-create` | `create_article` | Typed field properties; `title` and required fields required; `parent` optional when only one page can hold the template (from `parentTemplates`); **unpublished unless `published: true`** |
| `update` | `content/article-update` | `update_article` | `id` + any field; only given values change |
| `trash` | `content/article-trash` | `trash_article` | Moves to trash (never deletes). `destructiveHint` |

Template names with `-` or `_` become `_` in tool names (`basic-page` → `find_basic_page`).

### MCP tab in the template editor

Setup → Templates → Edit has a read-only **MCP** tab (`hooks/template-editor-tab.php`,
`classes/TemplateTab.php`; not on system templates). It shows the template's settings with
explanations, the tools they create (tool, ability, permission), which roles can run each
tool (and whether they have `mcp-use`), how each field is seen (read/write, read-only, not in
`mcpFields`), warnings (unknown operations or fields, no `mcpDescription`, no migration file
found), and the migration code to paste. Data comes from `ContentAbilities::describe()`, which
uses the same checks as the tools (`allows()`, field kinds, `Mcp::fieldInputSchema()`).

The tab is read-only on purpose: `mcp`, `mcpFields` and `mcpDescription` decide what outside
clients can read and write, so they belong in the migration file (reviewed in git, deployed
with the schema). An admin edit would be overwritten by the next migration, or never reach
other environments. To stop exposing a template, set `'mcp' => []` (removing the key leaves
the saved value).
Every tool only reaches pages of its own template (other IDs → `not_found`).

Input schemas are typed per field (`Mcp::fieldInputSchema()`, hookable, by JsonApi kind):

| Kind | Input |
|---|---|
| text, textarea, richtext (HTML), email, url | string (`maxLength` from the field) |
| integer / float / decimal | number (min/max from the field) / string or number |
| checkbox / toggle | boolean / `true`, `false`, `null` |
| datetime | ISO 8601 string |
| options | option titles (`enum` when ≤100 options), list when multiple |
| page reference | page ID, or list of IDs (replaces the value); the description names the target templates and their `find_` tool |
| file, image | `{add: [{url, description?}], remove: [basename]}`: files are downloaded from public URLs |
| repeater | full list of `{id?, fields}` (with id: update, without: add, left out: removed); 2 levels deep |
| FieldsetPage | `{fields: {…}}` (partial) |
| comments, PageTable, layout, password, unknown kinds | left out (read-only) |

Fields the current user can't edit are left out of create/update schemas.

### Files added by URL (`classes/RemoteFile.php`)

All downloads finish before anything is saved, so a bad URL fails the whole call. Only
http/https on ports 80/443/8080/8443. URLs with credentials are rejected. Hosts must resolve
to public IPs only, and the connection is pinned to the checked IP (no DNS rebinding).
Redirects (max 3) are checked again. Size is capped by the `maxDownloadMb` setting (default
10). The extension (from the URL, or from Content-Type) must be in the field's `extensions`.
A field with `maxFiles = 1` replaces its file.

## Settings (`Mcp.config.php`)

| Key | Default | Description |
|---|---|---|
| `serverTitle` | host name | Shown in clients (`serverInfo.title`) |
| `instructions` | empty | Appended to the generated `initialize` instructions |
| `maxDownloadMb` | `10` | Max size of a file added by URL |

## Files

| File | Purpose |
|---|---|
| `Mcp.module.php` | JSON-RPC, tool list, hook after `Abilities::discover` that adds content abilities |
| `classes/ContentAbilities.php` | Content tool definitions, input schemas, file handling |
| `classes/RemoteFile.php` | Safe downloads |
| `hooks/user-connectors-tab.php` | **Connectors** tab in the user editor (admins): the MCP server addresses this user may connect to, plain-language steps for Claude and ChatGPT (or the API key route without OAuth), the user's connected apps, a folded developer section |
| `classes/Server.php` | One MCP server: id, permission, title, instructions, which abilities |
| `migrations/roles/office-ai-agent.php` | Marker role for agent users of the system server (`mcp-use`) |
| `migrations/roles/office-ai-user.php` | For people who connect their own AI app (OAuth) to the system server (`mcp-use`) |
| `classes/TemplateTab.php` | Read-only MCP tab in the template editor |
| `hooks/template-editor-tab.php` | `ProcessTemplate::buildEditForm`: adds the tab (AutoloadHooks) |
| `api/index.post.php` | `POST /api/mcp/` (thin: calls `handleHttp()`) |
| `migrations/permissions/mcp-use.php` | `mcp-use` |

Hookable: `Mcp::getTools()`, `Mcp::fieldInputSchema()`. Requires Auth, ApiRouter, JsonApi, Abilities,
RockMigrations. `autoload: true` (one hook in `init()`).

## Not supported (yet)

Resources, prompts, SSE streams, sessions. OAuth 2.1 comes from the optional **Oauth** module
(`site/modules/Oauth/AGENTS.md`): with it, clients that only support OAuth (Claude.ai, ChatGPT
connectors) connect as the approving person; without it, clients send an API key in the
`Authorization` header (Claude Code, Cursor, most MCP SDKs). `Mcp::serverAt($path)` (hookable)
tells OAuth which MCP server is at a path.
