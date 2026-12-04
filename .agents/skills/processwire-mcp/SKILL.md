---
name: processwire-mcp
description: Workflows for the Mcp module (site/modules/Mcp), the MCP server at /api/mcp/ that lets site users (editors, clients) read and write content from Claude, ChatGPT or other MCP clients with their personal API key. Also covers the module's servers (system /api/mcp/ and other modules' servers such as the Cms websites' /api/cms/mcp/{site}/) and AI agent users (office-ai-agent, the mcp log). Use when exposing a content type (template) to MCP, choosing which operations and fields clients get, giving a user or role MCP access, connecting a client, adding a custom MCP tool, supporting a custom fieldtype in content tools, or when an MCP client can't connect, doesn't see a tool, or a tool call fails.
---

# ProcessWire MCP workflows

## Source of truth

- `site/modules/Mcp/AGENTS.md`: protocol, access layers, content tools, field input schemas, file downloads.
- `site/modules/Abilities/AGENTS.md`: abilities (custom tools are abilities with `'mcp' => true`).
- `site/modules/Auth/AGENTS.md` → "API keys": personal keys (`pwk_…`).
- Example: `site/modules/Blueprint/migrations/templates/blueprint_item.php` (template opt-in) and
  `site/modules/Blueprint/abilities/find-items.php` (custom tool).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

The MCP server is for the **people who use the finished site**: content only. Never expose
schema, code or settings through it. For developer tooling, use AgentTools (`--at-mcp`).

## 0. Servers and agent users

The Mcp module serves several MCP servers through one handler; each lists only its own tools:
the **system** server (`/api/mcp/`, `mcp-use`) for the application, and the Cms module's
**website** servers (`/api/cms/mcp/{site}/`, `cms-mcp-use`, see the `processwire-cms` skill).
An ability joins a non-system server with `'mcp' => ['server' => 'cms', 'name' => '…']`.

For an AI agent (not a person): create a dedicated user, give it the marker role
`office-ai-agent` (grants `mcp-use`) plus the project roles for what it may do, and generate
its API key. Never give a person's user an agent role. Its calls are in the `mcp` log
(Setup → Logs → mcp: server, tool, outcome, target).

OAuth clients (Claude.ai, ChatGPT connectors) need the optional **Oauth** module: they find
the login flow from the 401's `resource_metadata`, the person approves in Office (system
server) or the CMS app (a website), and tokens work only on that one server. See
`site/modules/Oauth/AGENTS.md`.

## 1. Expose a content type

1. **Decide with the user**: which templates, which operations (`find`, `get`, `create`,
   `update`, `trash`), and which fields. Leave out internal fields (SEO JSON, import IDs,
   settings) with `mcpFields`. Trash is for content that editors may remove; it only ever
   moves pages to the trash.
2. **Edit the template's migration file** (never the admin):

   ```php
   // site/RockMigrations/templates/article.php
   'mcp' => ['find', 'get', 'create', 'update'],
   'mcpFields' => ['title', 'summary', 'body', 'images', 'category'], // optional
   'mcpDescription' => 'News articles shown on the website',          // optional, helps the model
   ```

   For a template that a module owns, edit the file in the module's `migrations/templates/` (or `RockMigrations/templates/`).
   To stop exposing a template, set `'mcp' => []`. Removing the key changes nothing, because
   migrations are additive.
3. **Run the migration** (`processwire-migrations`, workflow 8). Check the saved setting:
   `echo 'echo json_encode($templates->get("article")->get("mcp"));' | php index.php --at-stdin --readonly`,
   or the full picture (tools, roles per tool, field access, warnings):
   `echo 'echo json_encode($modules->get("Mcp")->content()->describe($templates->get("article")));' | php index.php --at-stdin --readonly`.
   People can see the same in the admin: the read-only **MCP** tab of the template editor.
   Don't make the tab editable; the settings stay in migration files.
4. **Make creation work without a parent**: with `parentTemplates` set and exactly one page that
   can hold the template, `create_` needs no `parent`. Otherwise the model must pass one, and the
   tool description lists the options.
5. **Check access** (workflow 2), then **test** (workflow 4) with a user of the target role.

## 2. Give a role MCP access

Use migration files only (`processwire-migrations`, workflow 3):

```php
// site/RockMigrations/roles/editor.php
return ['page-view', 'page-edit', 'page-delete', 'mcp-use'];

// site/RockMigrations/afterData.php
$rm->setTemplateAccess('article', 'editor', 'view, edit, create');
$rm->setTemplateAccess('articles', 'editor', 'view, edit, add');
```

Which tool appears for whom:

| Tool | Needs, in the template's context |
|---|---|
| `find_`, `get_` | `page-view` |
| `create_` | `page-edit` + create access on the template (+ add on the parent's template) |
| `update_` | `page-edit` |
| `trash_` | `page-delete` |

A permission only counts in a template's context when it comes from a role that has access to
that template. Publishing (`"published": true`) also needs `page-publish`, if that permission is
installed.

## 3. Connect a user's client

1. Admin: **Access → Users → (user) → API key → Generate a key → Save**. Copy the `pwk_…` key from
   the notice; it is shown once. Or in PHP: `$modules->get('Auth')->generateApiKey($user)`.
2. Client config: URL `https://site/api/mcp/`, header `Authorization: Bearer pwk_…`. Claude Code:

   ```bash
   claude mcp add --transport http mysite https://site/api/mcp/ --header "Authorization: Bearer pwk_…"
   ```

3. A lost or leaked key: **Replace** or **Revoke** it in the same place. The old key stops working
   immediately.

Clients that only support OAuth can't connect yet (no OAuth in Auth).

## 4. Test

Automated, read-only, with a temporary user, role and key (cleaned up afterwards):

```bash
.agents/skills/processwire-mcp/scripts/mcp-smoke-test.sh https://pw.ddev.site editor
```

It checks auth failures, initialize, 202/405, tools/list, `isError` on bad input, and 403 without
`mcp-use`. It also prints the tool names the role sees, so compare them with what you expect.

To test writes, call the tool by hand with a `zz-` test user's key and clean up the pages:

```bash
curl -sk -X POST https://pw.ddev.site/api/mcp/ -H 'Content-Type: application/json' \
  -H 'MCP-Protocol-Version: 2025-06-18' -H "Authorization: Bearer $KEY" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"create_article","arguments":{"title":"zz test"}}}'
```

Also try the result in a real client (Claude Code: `/mcp` shows the server and its tools). Check
that tool descriptions and field labels make sense to a model; they come from template and field
labels and descriptions, so improve those in the migration files.

## 5. Add a custom tool

Write an ability with `'mcp' => true` (`processwire-abilities`, workflow 1). Use this for
anything that isn't plain page CRUD, for example "Send newsletter draft to review" or "Order
stats for a month". Name it for the task (`'mcp' => ['name' => 'monthly_order_stats']`).

## 6. Support a custom fieldtype in content tools

Fields whose JsonApi kind isn't built in are left out of create/update. First make JsonApi
read and write the field (`processwire-json-api`, workflow 2). Then hook the input schema:

```php
$wire->addHookAfter('Mcp::fieldInputSchema', function (HookEvent $e) {
	[$field, $context] = $e->arguments();
	if ($e->wire()->modules->get('JsonApi')->fieldKind($field) !== 'mapMarker') return;
	$e->return = ['type' => 'object', 'description' => $context->getLabel(),
		'properties' => ['lat' => ['type' => 'number'], 'lng' => ['type' => 'number']]];
});
```

Return `null` to leave a field out.

## 7. Debug

| Symptom | Check |
|---|---|
| 401 `Authentication required` | No `Authorization` header reached PHP. Behind Apache, see `.htaccess` in `Auth/README.md` |
| 401 `Invalid API key` | Wrong, replaced or revoked key, or the user is unpublished |
| 403 `may not use the MCP server` | No `mcp-use` on any of the user's roles |
| Tool missing | Template has no `mcp` value (check the saved setting, workflow 1.3); operation not listed; the user lacks the permission in the template's context (workflow 2); tool name clash (`errors` log: `Mcp: skipped ability`) |
| Field missing from create/update | Not in `mcpFields`; field access (`useRoles`) denies edit; read-only kind; custom kind (workflow 6) |
| `isError` with `invalid_input` | Read `errors`: unknown property (typo), required field, enum, or a download error under `{field}.add.{i}.url` |
| `isError` with `forbidden` | Page/field access, or publishing without `page-publish` |
| `Choose a parent` | Several or no possible parents: pass `parent`, or fix `parentTemplates`/access |
| Image URL refused | Private/local address, non-standard port, wrong extension, too large (`maxDownloadMb`) |
| What happened? | Setup → Logs → `abilities` (every call: tool, user, outcome) and `auth-api-keys` |
