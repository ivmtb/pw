---
name: processwire-cms
description: Workflows for the Cms module (site/modules/Cms), the optional multisite headless CMS in Core - websites as pages at the root (template website) with a pages tree (home = /), collections (website_collection - products, blog, team…) and menus (website_menu / website_menu_item), page and item templates made in the ProcessWire admin (website_* prefix, never migrated), the roles website-admin / website-editor with the user's Websites field, and the public delivery API /api/cms/websites/{site}/… read by website front ends (Astro, Next…). Use when installing the CMS, adding or removing a website, adding a collection or menu, creating a page or item template for websites, giving a user access to a website, fetching pages, collection items, menus, settings or translations from a website front end, adding a CMS endpoint (/api/cms/…), connecting an AI agent to a website (the website's MCP server /api/cms/mcp/{site}/, agent user with cms-ai-agent), changing the module's reserved schema, or when a website is missing in the CMS app, a page or item can't be added (403, "Not allowed to add this template here"), the public API returns 401/404/400, a page is missing from the public API, or menu links point to the wrong URL.
---

# Websites (Cms module)

## Source of truth

- `site/modules/Cms/AGENTS.md`: page tree structure, reserved vs content schema, access rules,
  endpoints, PHP API. Read it first.
- `site/modules/Cms/README.md`: the same for people (adding a website step by step).
- `cms/AGENTS.md` and the `cms-app` skill: the CMS front end (`cms/`).
- `site/modules/JsonApi/AGENTS.md`: field value formats (the public API returns them as is).
- Skills: `processwire-migrations` (reserved schema only), `processwire-auth` (Public paths,
  CORS), `processwire-api-router` (endpoints), `processwire-multilanguage` (`?lang`).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **Two kinds of schema.** Reserved templates (`website`, `website_pages`, `website_collection`,
  `website_menu`, `website_menu_item`), the module's fields and roles live in
  `site/modules/Cms/migrations/`. **Every other `website_*` template is made in the ProcessWire
  admin** by the project, with any (global) fields. Never write a migration file for one, never
  rename or "fix" one. They move between environments with ProcessWire's template/field
  export and import (Setup → Templates / Fields → Export/Import).
- **Content templates start with `website_`**, so they never mix with the business schema.
- **Access is narrowed by hooks, never widened.** `Cms::denies()` keeps CMS users to the
  websites in their `websites` field; `Cms::allowsChild()` keeps the structure (a collection
  takes its item template, `pages` the website's page templates, menus menu items).
- **`/api/cms/websites/` is public and read-only** (published pages only). Endpoints for the
  CMS app go elsewhere under `/api/cms/` and need a login.
- **The ProcessWire admin has full control.** Limits like "the home page can't be renamed" or
  "languages are set in the admin only" are the CMS app's, not Core's.

---

## 1. Install

```bash
# Modules → Refresh → Install "CMS" (or in code: $modules->install('Cms'))
php site/modules/RockMigrations/migrate.php   # on other environments
```

Installing creates the reserved schema, the roles, the user field `websites`, adds
`/api/cms/websites/` to Auth's **Public paths** and fills the settings fields' options.
Set `CMS_URL` in Core's `.env` (Framework: admin link, Office app switcher) and add the CMS
origin to Auth's `corsOrigins` in production.

## 2. Add a website

In the ProcessWire admin (it's content, not schema):

1. Under the home page, add a **Website** page, e.g. `acme` (the name is `{site}` in URLs).
   Fill in logo, description; tick its **Languages** (none = all) and **Page templates**.
2. Under it, add a **Website pages** page named `pages`; under that, a page named `home` (= `/`).
3. Add collections and menus (sections 4, 5) as direct children of the website.
4. Publish the website. Unpublished websites don't appear in the CMS app; hidden ones only
   for superusers.

Removing a website: delete its page (and its pages go with it).

## 3. Make a page or item template (admin, never a migration)

1. Setup → Templates → Add New: name `website_{type}` (`website_basic`, `website_landing`,
   `website_product`, `website_post`), label it ("Basic page", "Product"). Add fields; reuse
   global ones (`title`, `summary`, `body`, `image`) or create new ones in the admin.
2. **Access tab** (required, or editors get "Not allowed to add this template here"/403 and the
   public API skips the pages): turn access on, then
   - `guest`: view
   - `website-admin`, `website-editor`: view, edit, create (+ add children if it has children)
3. Page templates: tick it in the website's **Page templates**. Item templates: choose it as a
   collection's **Item template** (section 4). The options update by themselves
   (`hooks/sync-options.php`).
4. Other environments: export the template (and new fields) and import them there.

## 4. Add a collection

Under the website: a **Website collection** page named for the URL (`products`, `blog`).
- **Item template**: the `website_*` template of its items.
- **List columns**: item field names shown in the CMS table (`title price category`).
- **Sort**: default order, `-date` or `category,title`; empty = manual.

It appears in the CMS sidebar on the next load and at
`/api/cms/websites/{site}/collections/{name}/`.

## 5. Add a menu

Under the website: a **Website menu** page (`main`, `footer`). Items are added in the CMS app
(or as **Website menu item** children): **Link to** a page of the website or another address,
optional new tab, children = submenu. Public: `/api/cms/websites/{site}/menus/{name}/`.

## 6. Give someone access

Edit the user: role `website-editor` (pages, items, menus) or `website-admin` (also the
website's settings), and tick the websites in **Websites**. Superusers manage every website.
Check: `GET /api/cms/me/websites/` as that user lists the website with the right `role`.

## 6b. Connect an AI agent to a website (MCP)

In the admin, the user editor's **Apps and AI** tab checks a user's roles (and warns about
mistakes) and the **Connectors** tab shows that user's MCP addresses and the steps for Claude
and ChatGPT. Use them when helping someone set this up.

Each website has its own MCP server: `POST /api/cms/mcp/{site}/`. An agent there sees only
that website's tools (pages, collection items, menus) and never the application's.

1. Create a **dedicated user** for the agent (`acme-agent`): roles `website-editor` (or
   `website-admin`) and `cms-ai-agent`; tick only its website in **Websites**.
2. Edit the user → **API key** → Generate; copy it once.
3. In the client (Claude Code, Cursor, an SDK): URL `https://core.example.com/api/cms/mcp/acme/`,
   header `Authorization: Bearer pwk_…`. Claude Code:
   `claude mcp add --transport http acme https://core.example.com/api/cms/mcp/acme/ --header "Authorization: Bearer pwk_…"`
4. Test: `initialize` → instructions name the website; `tools/list` → `get_website`,
   `list_pages`, `create_page`, `find_items`, `save_menu_item`, …
5. Follow what it does in Setup → Logs → `mcp` (`cms:acme {tool} ok|error …`), and in the
   pages' "Modified by".

**OAuth clients** (Claude.ai, ChatGPT connectors), with the optional Oauth module installed:
add the connector with the server URL only; the app opens the CMS consent screen
(`/oauth/consent`), the person logs in and allows it, and the app acts **as that person**
(who needs role `cms-ai-user`, which grants `cms-mcp-use`). They see and disconnect it
under **Connected apps** in the user menu. Tokens only work on that website's server. See
`site/modules/Oauth/AGENTS.md`.

## 7. Use the public API from a website front end

All `GET`, no login, published pages only, field values in JsonApi's format.

```ts
const api = "https://core.example.com/api/cms/websites/acme"
const site  = await (await fetch(`${api}/`)).json()                     // settings, languages, collection + menu names
const pages = await (await fetch(`${api}/pages/`)).json()               // routes / sitemap: items[].url
const page  = await (await fetch(`${api}/pages/?path=${encodeURIComponent(url)}`)).json() // one page + fields
const posts = await (await fetch(`${api}/collections/blog/?sort=-date&limit=10&fields=summary,image`)).json()
const post  = await (await fetch(`${api}/collections/blog/${slug}/`)).json()
const menu  = await (await fetch(`${api}/menus/main/`)).json()          // items[].url already website URLs
```

- **Routes:** build them from `pages.items[].url` (`/`, `/about/`, `/about/team/`); fetch each
  with `?path=`. A missing page is a 404 from the API.
- **Filters:** `?{field}=value` (item template fields), `?q=` (title), `?selector=price<100`
  (item fields only), `?sort=`, `?limit=` (≤100), `?start=`, `?fields=a,b` ("" for none).
- **Languages:** `?lang=es` on any call (must be one of the website's `languages`, else 400).
- **Page references in `fields`** carry the ProcessWire `path` (`/acme/pages/about/`): turn it
  into a URL by stripping `/{site}/pages/` (the home page is `home` → `/`), or map by `id`.
- Server-side fetches (SSG/SSR) need no CORS. Browser fetches from another origin need that
  origin in Auth's `corsOrigins`.

## 8. Add an endpoint

- **For the CMS app** (logged in): `site/modules/Cms/api/{name}.{method}.php` →
  `/api/cms/{name}/`, `$apiRouter->requireLogin()`, use `$apiModule` (Cms) methods, document
  in `api/_openapi.php`. Prefer JsonApi when it can do it.
- **Public delivery**: only under `api/websites/[site]/…`, through `\Cms\Delivery`
  (`$apiModule->delivery()`, `requireWebsite()`, `isPublic()`), read-only. Never return
  unpublished pages or fields guests can't view.

## 9. Change the reserved schema

Only in `site/modules/Cms/migrations/` (MigrationHelper format, file name = name), with the
constants in `Cms.module.php` (`Cms::field_*`, `Cms::template_*`). The `website` template uses
`'fields'` (not `'fields-'`) so fields a project adds to it in the admin survive. Options of
`website_languages`, `page_templates`, `item_template` come from `Cms::syncOptions()`: never
list them in a migration.

## 10. Debug

| Symptom | Check |
|---|---|
| Website missing in the CMS app | Published? Hidden (superusers only)? In the user's **Websites** field? Role `website-admin`/`website-editor`? |
| "Not allowed to add this template here" / 403 on add | Template's Access tab (create for the role); website's **Page templates**; collection's **Item template**; the user's website |
| Item template / page template not in the options | Template name starts with `website_` and isn't reserved; `$modules->get('Cms')->syncOptions()` |
| Public API 401 | Auth → Public paths must contain `/api/cms/websites/` (`$modules->get('Cms')->addPublicPath()`); Require API Key? |
| Public API 404 for a page | Unpublished page or website, template without guest view, or a `?path=` that doesn't match (trailing slash is fine) |
| Public API 400 `Language 'x' is not available` | `?lang` not ticked in the website's Languages |
| Menu item `url: null` | **Link to** type set? Linked page unpublished or not viewable by guests? |
| Website MCP: 403 | The agent user lacks `cms-mcp-use` (role `cms-ai-agent`) |
| Website MCP: 404 "Website not found" | Website not in the agent user's **Websites**, unpublished or hidden |
| Website MCP tool `not_found` | The page/item/menu isn't on this website; pages by website URL (`/about/`) or ID |
| Website MCP tool `forbidden` (home page) | The home page can't be renamed, moved, unpublished or trashed by agents |
