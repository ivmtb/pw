# Cms

Multisite headless CMS. Websites live in the page tree; their content is edited in the CMS
app (`cms/`) through JsonApi and read by website front ends (Astro, …) through the public
`/api/cms/websites/` API. Optional: install it only in projects that manage websites
(Modules → Install → CMS). Workflows: the `processwire-cms` skill (`.agents/skills/processwire-cms/`).

## Structure in the page tree

```
/ (home)
└─ acme                      website             settings: title, logo, summary, website_languages, page_templates
   ├─ pages                  website_pages       one per website
   │  ├─ home                website_*           URL "/"
   │  └─ about               website_*           URL "/about/" → children "/about/team/"
   ├─ products               website_collection  item_template, list_columns, list_sort
   │  └─ chair               website_product     (its item template)
   ├─ blog                   website_collection
   └─ main                   website_menu
      └─ About us            website_menu_item   link_type (page/url) + link_page or link_url, new_tab; children = submenu
```

The website's name (`acme`) is the `{site}` in URLs. Collections and menus are direct children
of the website, referenced by name.

## Two kinds of schema

| Kind | Names | Made by | Never |
|---|---|---|---|
| **Reserved** | `website`, `website_pages`, `website_collection`, `website_menu`, `website_menu_item`, fields `websites`, `website_languages`, `page_templates`, `item_template`, `list_columns`, `list_sort`, `link_type`, `link_page`, `link_url`, `new_tab`, roles `website-admin`, `website-editor` | this module's `migrations/` | changed in the admin |
| **Content** | every other `website_*` template (page types, item types) | the ProcessWire admin, per project; moved between environments with ProcessWire's template/field export and import | written as migration files, renamed or "fixed" by agents |

- Content templates **must** start with `website_`, so they never mix with the rest of the
  system. Fields are global and shared: content templates use any existing field
  (`title`, `summary`, `body`, `image`…) or new ones made in the admin.
- The `website` template is migrated with `'fields'` (not `'fields-'`): extra settings fields a
  project adds to it in the admin are kept, and returned by `GET /api/cms/websites/{site}/`.
- `website_languages`, `page_templates` (checkboxes) and `item_template` (select) are
  **Options fields whose options Cms keeps in sync**: option value = language or template
  name, title = its title or label. `Cms::syncOptions()` runs on every migration
  (`migrations/afterData.php`), on install and from `hooks/sync-options.php` (after
  `Templates::saved`/`deleted` and saving or deleting a language). An option keeps its ID while
  its language or template exists, so choices survive; deleting a template or language removes
  its option and the choices of it. Never add these options by hand or in migration files.
  JsonApi returns them like any options field (`{id, value, title}`, schema `options`,
  `/api/pw/fields/{name}/options/`) and accepts the value (name) on write. In PHP, read
  them with `Cms::optionValues($page, $field)`, or through `languages()`, `pageTemplates()`,
  `collectionConfig()`.
- `list_columns` and `list_sort` stay text: their choices depend on the item template.

## Access

- **Unpublished** websites don't appear in the CMS app (`/api/cms/me/websites/`) for anyone;
  **hidden** websites appear for superusers only, and other CMS users can't change their pages.
  Public delivery serves published websites (hidden ones too).
- **Opening the CMS app** needs `cms-use` (role `cms-user`) on top of a website role:
  `/api/cms/me/websites/` answers 403 without it. Remove `cms-user` to cut someone off the CMS.
  When the role was introduced, existing website editors got it once (`migrations/beforeAssets.php`
  + `afterData.php`). Agents never get it.
- Users get `website-admin` or `website-editor` (both with `page-sort` and `page-template`:
  the CMS reorders menus and changes page templates) and the websites they manage in their
  `websites` field (user template). Superusers manage every website.
- Template access is defined on `website` only (`migrations/afterData.php`): guest view,
  both roles view, edit, create, add. Reserved templates inherit it.
- The hooks in `hooks/` (`access-editable`, `-addable`, `-trashable`, `-deleteable`,
  `-moveable`, `-sortable`) only **narrow** ProcessWire's answer (`Cms::denies()`,
  `Cms::allowsChild()`):
  - CMS users can't change pages of websites not in their `websites` field.
  - A website-editor can't edit the website page itself (settings). A website-admin can.
  - The home page (`home` directly under `pages`, URL `/`, `Cms::isHome()`) comes first in
    public page lists. The CMS app doesn't let editors rename, move, unpublish or delete it;
    Core doesn't enforce that, so the ProcessWire admin keeps full control.
  - Structure, for everyone: a collection takes only its `item_template`; `pages` and its
    descendants take only the website's page templates (`Cms::pageTemplates()`); a website
    takes one `website_pages`, collections and menus; menus take menu items.
- **Content templates and access.** ProcessWire checks "create" per template, so CMS users
  can add pages of a content template only when it has its own access. When making a
  `website_*` template in the admin, on its **Access** tab: turn access on, give `guest`
  view (or the public API won't return its pages), `website-admin` and `website-editor` view,
  edit and create (plus add children when it has children).
- JsonApi (`/api/pw/`) calls `editable()`, `addable()`, `moveable()`, `trashable()`, so the
  CMS app's writes are checked by the same rules. Its access flags (`access.edit`, …) reflect
  them too.

## Endpoints

Everything under `/api/cms/websites/` is **public**, read-only, published pages only.
Everything else under `/api/cms/` requires login.

| Method | Path | Returns |
|---|---|---|
| GET | `/api/cms/me/websites/` | Websites the user manages: `role` (`admin`/`editor`), `languages`, `pageTemplates`, `pagesId`, `collections` (`id`, `name`, `itemTemplate`, `columns`, `sort`), `menus`. The CMS app's switcher and sidebar |
| GET | `/api/cms/websites/{site}/` | Settings (`fields`), `languages`, `defaultLanguage`, collection and menu names |
| GET | `/api/cms/websites/{site}/pages/` | All published pages in tree order (`id`, `name`, `title`, `template`, `url`, `parentId`…), no values unless `?fields=` |
| GET | `/api/cms/websites/{site}/pages/?path=/about/` | One page with its values (`?fields=a,b` to limit). `/` is the page named `home` |
| GET | `/api/cms/websites/{site}/collections/{collection}/` | Items: `?limit` (≤100, default 20), `?start`, `?sort=-date,title` (default: `list_sort`), `?q=` (title), `?{field}=value`, `?selector=`, `?fields=` |
| GET | `/api/cms/websites/{site}/collections/{collection}/{item}/` | One item by name or ID |
| GET | `/api/cms/websites/{site}/menus/{menu}/` | Menu tree: `id`, `title`, `type` (`page`/`url`), `url`, `pageId`, `newTab`, `children` |

- `url` is the page's URL on the website (`/about/team/`), not its ProcessWire path. Page
  references inside `fields` use JsonApi's format and carry the ProcessWire `path`
  (`/acme/pages/about/`): strip `/{site}/pages/` in the front end, or map by `id`.
- Field values have JsonApi's format (`/api/pw/`, see `site/modules/JsonApi/AGENTS.md`).
- `?lang=`, when given, must be one of the website's languages, else `400`. Without it the
  default language is used.
- `?selector=` and `?{field}=` may use only the item template's fields and `id`, `name`,
  `title`, `created`, `modified`, `published`, `sort`; `include`, `status`, `check_access`,
  `access`, `parent`, `template` and fields the user can't view are rejected. The endpoint adds
  `parent=` and `template=` itself, so selectors only narrow the collection.
- **Public even with "Require Login".** Installing the module adds `/api/cms/websites/` to
  the Auth module's **Public paths** (`Cms::addPublicPath()`), so it stays public when Require
  Login is ticked for ApiRouter. Don't remove it there. Require API Key still applies.

## MCP: one server per website

`POST /api/cms/mcp/{site}/`: the website's own MCP server (Mcp module handler, `Cms::mcpServer()`),
for AI agents that manage one website. Separate from the system server `/api/mcp/`: website
agents never see application tools and the reverse.

- **A person's own AI app** (OAuth, Oauth module): role `cms-ai-user` (grants `cms-mcp-use`)
  on top of their website roles; the app acts as them, the `mcp` log shows `via={app}`.
- **Agent user:** a dedicated user per agent with `website-editor` (or `website-admin`),
  `cms-ai-agent` (marker role, grants `cms-mcp-use`) and only its website ticked in
  **Websites**, plus a personal API key (`Authorization: Bearer pwk_…`). Websites the user
  can't manage (not ticked, unpublished, hidden) are 404.
- **Tools** (`abilities/*.php`, logic in `classes/McpTools.php`, `'mcp' => ['server' => 'cms']`):
  `get_website`, `describe_template`, `list_pages`, `get_page`, `create_page`, `update_page`,
  `move_page`, `trash_page`, `find_items`, `get_item`, `create_item`, `update_item`,
  `trash_item`, `get_menu`, `save_menu_item`, `move_menu_item`, `remove_menu_item`.
  Pages are named by website URL (`/about/`) or ID; field values in `fields`, in the Mcp
  content tools' format (`describe_template` gives the schemas; files by URL).
- **Rules:** everything is scoped to the website (other pages: `not_found`); writes go through
  JsonApi (access, validation, the Cms hooks); new pages and items are drafts unless
  `"published": true` (agents may publish); the CMS app's home page rules apply; website
  settings stay with the ProcessWire admin. Outside a website server (e.g.
  `/api/abilities/cms/…`) the tools refuse to run.
- **Instructions** (`initialize`) describe the website: parts, templates, collections, menus,
  languages, drafts and home page rules (`McpTools::instructions()`).
- Calls are logged in the `mcp` log as `cms:{site} {tool} …`.

## CMS app (cms/)

Reads `GET /api/cms/me/websites/`, then works through JsonApi: page and menu trees with
`/api/pw/pages/?ancestor={id}` (whole tree at once), moves with `PATCH { parent?, position }`, collection lists with
`/api/pw/pages/?parent={collectionId}&template={itemTemplate}&fields={columns}&sort={sort}`,
forms with `PageEditor` (`?schema=1&translations=1`, see `cms/AGENTS.md`), writes with `POST`/`PATCH`/`DELETE /api/pw/pages/…`.
Add an endpoint under `api/` (not under `api/websites/`) only for what JsonApi can't do.

## PHP API

```php
/** @var Cms $cms */
$cms = $modules->get('Cms');
$cms->websites();                   // PageArray: all websites
$cms->website('acme');              // ?Page by name or ID
$cms->websiteOf($page);             // ?Page the page belongs to
$cms->websitesFor($user);           // PageArray the user manages
$cms->roleOn($website, $user);      // 'admin' | 'editor' | null
$cms->pagesRoot($website);          // ?Page "pages"
$cms->collections($website);        // PageArray; ->collection($website, 'products')
$cms->menus($website);              // PageArray; ->menu($website, 'main')
$cms->collectionConfig($collection); // [itemTemplate, columns, sort]
$cms->optionValues($page, 'page_templates'); // checked option values (names)
$cms->syncOptions();                // refresh the options of the three settings fields
$cms->languages($website);          // ['default', 'es']
$cms->pageTemplates($website);      // ['website_basic', …]
$cms->pageUrl($page);               // '/about/team/' or null
$cms->pageByUrl($website, '/about/'); // ?Page (no status/access check)
$cms->delivery();                   // \Cms\Delivery: public output (api/websites/)
```

## Files

| Path | What |
|---|---|
| `Cms.module.php` | Module class: constants for every schema name, websites, URLs, access rules |
| `classes/Delivery.php` | Public output: websites, pages, items, menus (field values from JsonApi) |
| `classes/PublicQuery.php` | Filters, `?selector=` checks and sort for the collection endpoint |
| `migrations/` | Reserved schema; `afterData.php`: `websites` on user templates, access on `website` |
| `api/` | Endpoints; `_openapi.php` documents them |
| `hooks/access-*.php` | Access narrowing, one `Page::*able` method per file |
| `hooks/sync-options.php` | Keeps the options of `website_languages`, `page_templates`, `item_template` in sync |
