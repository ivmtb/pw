# P3 Framework – AI Agent Orientation

ProcessWire is a PHP CMS/CMF built around a flexible page tree where every page can carry
any set of fields. It has a clean, consistent API designed to be readable and predictable.
This file orients AI agents working on ProcessWire-based projects.

> **Project: P3 Framework.** A base for building small business applications such as custom
> CRMs and ERPs. Design modules, schema and endpoints with that in mind: data-heavy back-office
> apps with users, roles and records, not content websites.
>
> P3 has three parts, plus an optional CMS:
>
> | Part | Folder | Subdomain | What it is |
> |---|---|---|---|
> | **Core** | repo root (ProcessWire: `site/`, `wire/`) | `core.example.com` (or `crm.`, `erp.`… per project) | Headless ProcessWire: schema, business logic in modules, abilities, REST API, MCP server |
> | **Office** | `office/` | `office.example.com` | Custom admin dashboard (React + Vite) for managing the business |
> | **PWA** | `pwa/` | `app.example.com` | Mobile-optimized progressive web app (React + Vite) for employees or the end product's everyday users, with a simplified UI and a reduced feature set |
> | **CMS** | `cms/` | `cms.example.com` | Optional. Headless CMS app (React + Vite) for editing the websites of the `Cms` module: pages, collections and menus, with a website switcher. Its screens and forms come from the websites' schema |
>
> Core must serve every front end: keep logic in Core (modules, abilities), expose it through
> the API, and control who sees what with roles and permissions, not in the front ends.
>
> Office, PWA and CMS call Core cross-origin with session cookies. Their origins must be in the Auth
> module's `corsOrigins` with `corsCredentials` on, and production must use HTTPS
> (`SameSite=None` cookies). See `site/modules/Auth/AGENTS.md`.
>
> Front-end UI in Office, PWA and CMS is built in this order (skills in `.agents/skills/`):
>
> 1. **Visual direction (`DESIGN.md`):** decided once for every P3 app, not per screen or per
>    project: palette, typefaces, radius, density and layout. A project changes only its accent
>    color (home page `accent_color`). Change `DESIGN.md` only when asked to rework the design.
> 2. **Theme and components (`shadcn` skill):** `DESIGN.md` becomes the shadcn theme (preset
>    and CSS variables). Every screen is composed from shadcn components with semantic tokens;
>    don't restyle screens individually or invent a new look per feature.
> 3. **Platform details (`modern-web-guidance` skill):** for HTML/CSS/browser APIs the
>    components don't cover (forms, accessibility, PWA, performance).
>
> Office, PWA and CMS share one front-end stack. Don't add libraries that overlap it:
>
> - React + Vite + TypeScript
> - TanStack Router (file-based routes), TanStack Query (server data), TanStack Table v9 (data grids)
> - Zod (API responses, forms, URL search params), React Hook Form with Zod
> - shadcn/ui on **Base UI** (style `base-vega`, Tabler icons `@tabler/icons-react`, Inter bundled via `@fontsource-variable/inter`)
> - Zustand only if global client state is really needed
> - PWA adds `vite-plugin-pwa` and a mobile-first layout (no offline support)
>
> Office is a custom application built on Core, **not a recreation of the ProcessWire admin**.
> It shows nothing from ProcessWire automatically (no screens, menus or lists generated from
> templates, fields or pages): every screen, list, action and sidebar entry exists because the
> project defined it. Blueprint items are only an example and test bed for building features.
> The one exception is `components/page-form`: use it, where it makes sense, for a form that
> is meant to match the ProcessWire schema 1:1 (e.g. editing a record), on a screen the project
> defined.
>
> Office: see `office/AGENTS.md` and the `office-app` skill (`.agents/skills/office-app/`).
> Node runs in DDEV (`ddev office …`).
>
> The CMS app is the opposite of Office: its page trees, collection lists and forms are built
> from the websites' schema (`website_*` templates), through JsonApi and `/api/cms/`. It uses the
> same stack and conventions as Office, with one component per ProcessWire field kind
> (`cms/src/components/fields/`). See `cms/AGENTS.md`, `site/modules/Cms/AGENTS.md` and the
> `cms-app` (front end) and `processwire-cms` (Core module, websites, public API) skills
> (`.agents/skills/`). Node runs in DDEV (`ddev cms …`).
>
> Front-end conventions (every project built on P3, Office and PWA alike):
>
> - **One folder per feature:** `src/features/{feature}/` with `api.ts` (zod schemas, query
>   keys, `queryOptions`, mutations for that feature), plus `columns.tsx`, `*-dialog.tsx`,
>   `*-form.tsx` and other components only that feature uses. Routes in `src/routes/` stay
>   thin. Features don't import from each other; shared code goes in `components/` or `lib/`.
> - **Two kinds of forms:** `components/page-form/` renders the ProcessWire admin's form for a
>   template from Core's schema (`?schema=1`): fields, labels, visibility and access come from
>   ProcessWire, so a migration changes the form. Keep it to that one purpose. Everything else
>   is a custom form in the feature folder, built from `components/custom-form/` (React Hook
>   Form + zod + shadcn `Field`).
> - **Data files, when it makes sense:** lists people configure or reword without touching
>   logic (navigation, menus, select options, widget labels) go in JSON: `src/data/{name}.json`
>   app-wide, `src/features/{feature}/{name}.json` for a feature, each parsed by a zod schema
>   on load. Logic, structure (form fields, columns), API-tied constants and one-off copy stay
>   in code.

> **This installation is headless.** ProcessWire is used only as a content store and admin.
> There is no front end and no HTML output: every consumer reads and writes content through
> the REST API (see [Headless architecture](#headless-architecture)). Do not create template
> files, markup, CSS or JavaScript for the site, and do not write code that renders pages.
> Front-end code belongs only in `office/`, `pwa/` and `cms/`. The exceptions are PDF templates for
> the `Pdf` module (its `templates/`, `site/pdf/`, or a module's own folder; `processwire-pdf` skill)
> and email templates for the `Mailer` module (its `templates/`, `site/mail/`, or a module's own
> folder; `processwire-mailer` skill). Email is sent with `Mailer`, which delivers through the
> installed WireMail module: `WireMailTransport` (SMTP, Amazon SES or Resend, chosen with their
> credentials in its module settings; `processwire-wiremail` skill). Never put SMTP or provider code
> in Mailer or a feature. Money is computed with the `Money` module (exact decimals with
> brick/money; amounts, VAT, document totals, allocation, formatting) and stored in
> FieldtypeDecimal fields, never as floats (`processwire-money` skill). Spreadsheets (XLSX/CSV
> export of lists, imports with every row checked by `Validation`) go through the `Spreadsheet`
> module; features define their own columns, import rules and endpoints
> (`processwire-spreadsheet` skill). Document numbers (`2026-00042`, per series and year)
> come from the `Sequence` module; gapless series (invoices) use `issue()`, which takes the
> number in the same transaction as the save (`processwire-sequence` skill). A record's activity
> history (user notes, "Invoice … sent") goes through `PageActivityLog`
> (`$page->addActivity($message)`, `/api/page-activity-log/{id}/`), on demand only, never on
> every save (`processwire-page-activity-log` skill). AI apps and agents connect through MCP servers (the
> application's `/api/mcp/`, each website's `/api/cms/mcp/{site}/`, each with only its own
> tools): a person's own AI app acts as them (`office-ai-user` / `cms-ai-user`), an AI agent
> user acts as itself (`office-ai-agent` / `cms-ai-agent`, never `office-user` / `cms-user`);
> Claude and ChatGPT sign in with OAuth (optional `Oauth` module), others with an API key
> (`processwire-ai-agents` and `processwire-oauth` skills). The language of an API
> request is `?lang={name}` (e.g. `es`), the default language without it: no headers, never the
> user's saved language. Auth applies it to every API, so endpoints never parse `?lang`
> themselves (see [Headless architecture](#headless-architecture) and the
> `processwire-multilanguage` skill).

---

## Core Concepts

| Concept          | Description                                                                            |
|------------------|----------------------------------------------------------------------------------------|
| **Page**         | Every piece of content is a `Page` object in a tree hierarchy.                         |
| **Template**     | Defines which fields a page has (its content schema). No template files are used here. |
| **Field**        | A named data container (text, image, page reference, etc.) assigned to templates.      |
| **Fieldgroup**   | The set of fields attached to a template (usually same name as template).              |
| **Module**       | Plugin class that extends ProcessWire. Autoloaded or loaded on demand.                 |
| **Wire**         | Base class for most PW objects; provides access to the API via `$this->wire()`.        |

---

## The API

The ProcessWire API is available globally in template files and as `$wire` in other contexts.
Key API variables:

```php
$pages      // Page retrieval and manipulation
$page       // The current page (only meaningful when PW routes a request to a page)
$fields     // All fields defined in the system
$templates  // All templates defined in the system
$modules    // Module loading and management
$user       // The current user
$users      // All users (find, get, save)
$input      // GET/POST/URL input
$sanitizer  // Value sanitization
$session    // Session read/write, flash messages
$cache      // WireCache — store and retrieve cached values
$database   // WireDatabasePDO — direct database access
$datetime   // Date formatting and parsing
$files      // File system operations (copy, move, mkdir, etc.)
$log        // WireLog — write to log files
$languages  // Installed languages (present only if LanguageSupport module is installed)
$config     // System configuration, paths, URLs
```

### Accessing API variables

The following examples all access the `$pages` API variable   
(substitute any API variable for `$pages` in this section):
```php
$pages->get('/'); // when $pages in scope (most common usage)
pages()->get('/'); // supported if $config->useFunctionsAPI===true; self-documenting
wire()->pages->get('/'); // always in scope, self-documenting
wire('pages')->get('/'); // always in scope
$foo->wire()->pages->get('/'); // where $foo is any Wire-derived class instance
$this->wire()->pages->get('/'); // inside any Wire-derived class instance
```
Custom API variables created by the user or a /site/modules/ module might not be available 
as a `varName()` function, even if `$config->useFunctionsAPI` is `true`.

When in scope, it is preferable to use `$pages` or `$this->wire()->pages`, as they
are more likely to be connected to the correct ProcessWire instance in a multi-instance
environment (if used). 

When inside a Wire-derived class instance, give preference to `$this->wire()->pages`. 
For multiple API calls from the same API variable in the same method (especially in loops), 
consider creating a locally scoped API variable like `$pages = $this->wire()->pages;` at 
the top of the method, and use the locally scoped variable, being careful not to 
overwrite it. 

---

## Finding Pages

ProcessWire uses selector strings to find pages — similar to CSS selectors but for database queries:

```php
// Find pages by template
$items = $pages->find('template=product, sort=-created, limit=10');

// Find by field value
$items = $pages->find('template=product, price<100, stock>0');

// Fulltext search
$items = $pages->find('template=product, body*=organic');

// Find by template + include all (hidden/unpublished/no-access)
$items = $pages->find("template=product, include=all"); 

// Find a single page, excludes hidden/unpublished/no-access pages, like find() 
$product = $pages->findOne('template=product, sku=ABC123');

// Get a single page, also includes hidden/unpublished/no-access pages
$product = $pages->get('template=product, sku=ABC123');

// Get by path or ID, also works with get() and find() methods
$about = $pages->findOne('/about/');
$page  = $pages->findOne(1234);
```

See `wire/core/Selectors/Selectors.php` and `wire/core/PageFinder/PageFinder.php` for selector internals.

Note that `$pages->find()` and `$pages->findOne()` excludes hidden, unpublished,
and pages that user lacks access to. This can be overridden by providing 
`include=[mode]` in your selector, where `[mode]` is: `hidden`, `unpublished`, `trash`, 
or `all` (no exclusions). 

---

## Working with Field Values

```php
// Read field values
$title = $page->title;
$body  = $page->body;
$price = $page->price;

// Images and files (return data, never markup)
$image = $page->images->first();
$data = [
    'url'         => $image->httpUrl,   // absolute URL, usable by external clients
    'width'       => $image->width,
    'height'      => $image->height,
    'description' => $image->description,
    'thumb'       => $image->size(800, 600)->httpUrl,
];

// Page reference fields (single)
$category = $page->category;  // returns a Page (or NullPage)
$categoryTitle = $category->title;

// Page reference fields (multiple: returns PageArray)
$related = [];
foreach($page->related_products as $item) {
    $related[] = ['id' => $item->id, 'title' => $item->title];
}

// Page reference fields (shorthand for a list of values)
$titles = $page->related_projects->explode('title'); // ['Title A', 'Title B']

// Save a field value
$page->of(false);  // turn off output formatting before setting values
$page->title = 'New Title';
$page->save('title');  // save a single field
// or
$page->save();  // save all changed fields
// or
$page->setAndSave('title', 'New Title'); // combined set and save
```

---

## API Documentation

`API.md` files document agent- and developer-facing usage for core classes and modules.
They live alongside the code they document:

```
wire/core/Pages/API.md
wire/core/Page/API.md
wire/core/Sanitizer/API.md
wire/core/WireCache/API.md
... (one per core class subdirectory)

wire/modules/Fieldtype/FieldtypeText/API.md
wire/modules/Fieldtype/FieldtypeImage/API.md

wire/modules/LanguageSupport/API.md
... (other modules)
```

Site modules (in `site/modules/`) are documented in `AGENTS.md` (for agents) and `README.md`
(for humans). They have an `API.md` only when they expose a PHP API that other code calls;
their HTTP endpoints are documented in OpenAPI. Third-party modules may or may not include
`API.md`.

Most Fieldtype modules also have a `[Type]Field.php` class (e.g. `TextField.php`, `ImageField.php`)
with `@property` PHPDoc annotations for all configurable field settings — useful for
understanding what settings a field type supports.

### Accessing API docs via CLI

API documentation is accessible from the command line. Run from the ProcessWire root directory:

```
php index.php docs list                      # list all classes with API.md docs
php index.php docs list 'Wire*'              # filter by wildcard pattern
php index.php docs vars                      # list API variables and their classes
php index.php docs get <class>               # full API.md for a class
php index.php docs toc <class>               # table of contents for a class
php index.php docs chapter <class> <num>     # a single chapter by number
php index.php docs chapter <class> 'Title'   # a single chapter by title
php index.php docs methods <class>           # list public methods
php index.php docs method <class> <method>   # details for a single method (JSON)
```

Commands return JSON by default. Append `-text` to any command name for plain text output,
e.g. `php index.php docs list-text` or `php index.php docs get-text Pages`.

### Writing API.md files and tests

When documenting a class or module that doesn't yet have an API.md, see the
[HOWTO-API guide](wire/core/Tools/WireApiDocs/HOWTO-API.md) for structure,
conventions, `#pw-` tag usage, and a quick checklist.

When writing tests for a class, see the [WireTests README](wire/modules/System/WireTests/README.md)
for instructions on creating `WireTest` classes.

---

## Hooks

ProcessWire uses a hook system for extending and modifying behavior:

```php
// Hook after Pages::save
$wire->addHookAfter('Pages::save', function(HookEvent $event) {
    $page = $event->arguments(0);
    // do something after any page is saved
});

// Modify a value before it is saved
$wire->addHookBefore('Pages::saveReady', function(HookEvent $event) {
    $page = $event->arguments(0);
    if($page->template == 'product' && !$page->sku) $page->sku = 'SKU-' . $page->id;
});

// Before hook (can modify arguments or cancel)
$wire->addHookBefore('Pages::delete', function(HookEvent $event) {
    $page = $event->arguments(0);
    if($page->template == 'protected') $event->replace = true; // cancel
});
```

- Hookable methods are prefixed with `___` in the source (e.g. `___save()` is hookable as `save`).
- In order to support hooks, a class must extend the `Wire` class or one of its descending classes. 
- Hookable methods are documented in the phpdoc header of each PHP class file with `@method` tags. 
  For example, see the phpdoc header of wire/core/Pages/Pages.php

---

## Orienting on a Site

When working on an existing ProcessWire site, start here:

1. **`site/modules/`** — Installed or installable non-core modules, including the API layer
   (`Auth`, `JsonApi`, `ApiRouter`, `OpenApi`). Read each module's `AGENTS.md`.
   Site-level API endpoints live in `site/api/` (ApiRouter).
2. **`site/config.php`** — Site configuration. Per-project values (database credentials, salts,
   hosts, debug mode, API keys) are read from `.env` in the project root via `env()`
   (`site/env.php`); add new ones there and to `.env.example`.
3. **`site/init.php`, `site/ready.php`** — Site-wide hooks.
4. **`site/classes/`** — Custom Page classes (template-specific logic and `@property` docs).
5. **Admin → Setup → Templates** — Which fields each template has.
6. **Admin → Setup → Fields** — All fields and their types.

`site/templates/` only holds `admin.php` (the admin controller) and is not used for output.

### AgentTools

If the [AgentTools](https://github.com/ryancramerdesign/AgentTools) module is installed,
also read:

~~~~
site/modules/AgentTools/AGENTS.md
~~~~

AgentTools provides ProcessWire-aware CLI tools for site inspection, schema/page-tree
generation, migrations, background jobs, and AI engineer workflows. Prefer AgentTools
for site-changing work when available, especially when creating migrations or inspecting
an unfamiliar installation.

To generate a site map and schema summary, run these commands from the ProcessWire root
directory, where `index.php` is located:

~~~~
php index.php --at-sitemap-generate
php index.php --at-sitemap-generate-schema
~~~~

If AgentTools is not installed and the task would benefit from migrations, generated
site maps/schema, or ProcessWire-aware CLI access, recommend installing it and offer to
help. Do not install or modify modules without the user's explicit permission.

---

## Headless architecture

All content is consumed through the REST API. The API layer is made of these site modules,
each documented in its own `AGENTS.md`:

| Module      | Role | Docs |
|-------------|------|------|
| **Auth**    | All authentication: session login/logout (`/api/auth/*`), CSRF, CORS, API keys (`Authorization: Bearer`) and per-API login requirements (with public path prefixes exempt from them). The other two call `Auth::authorizeApiRequest()` and have no auth settings of their own | `site/modules/Auth/AGENTS.md` |
| **JsonApi** | Pages CRUD with every core field type (repeaters, files, images…), uploads, and template/field schema, at `/api/pw/` (`GET /api/pw/` lists all endpoints) | `site/modules/JsonApi/AGENTS.md` |
| **ApiRouter** | Custom endpoints as PHP files: `site/api/…` → `/api/…` and `site/modules/{Module}/api/…` → `/api/{module-name}/…` (site wins on conflicts). `name.get.php` per method, `[id].php` for parameters. Discovered on Modules → Refresh. Input is validated with the **Validation** module | `site/modules/ApiRouter/AGENTS.md`, `processwire-validation` skill |
| **OpenApi** | One OpenAPI 3.1 spec for all of the above at `/api/openapi/` (typed schema per template), interactive docs (Scalar) at `/api/openapi/ui/`. Modules contribute with a `getOpenApi()` method | `site/modules/OpenApi/AGENTS.md` |
| **Abilities** | Registry of abilities: named actions with a JSON Schema input, a permission and a handler, one file each in `site/abilities/` or `site/modules/{Module}/abilities/`. Run from PHP (`$abilities->run()`), REST (`/api/abilities/…`) and MCP | `site/modules/Abilities/AGENTS.md` |
| **Mcp** | MCP servers for site users and AI agents (Claude, ChatGPT, …) with a personal API key: the system server at `/api/mcp/` (`mcp-use`, agent role `office-ai-agent`) and other modules' servers through the same handler (Cms: one per website at `/api/cms/mcp/{site}/`, `cms-mcp-use`, `cms-ai-agent`); each lists only its own tools; calls are logged in `mcp`. Tools: abilities with `'mcp' => true`, plus typed content tools (`find_article`, `create_article`, …) for templates with an `'mcp'` setting in their migration file | `site/modules/Mcp/AGENTS.md` |
| **MigrationHelper** | Config migrations in a module's `migrations/` folder (same format as RockMigrations config migrations) with names that are not prefixed: `migrations/fields/invoice_number.php` → field `invoice_number`. Runs inside RockMigrations' run; shared definitions are created once (owner: a `RockMigrations/` file, else the module that created the item, else the first module alphabetically); `'renamedFrom'` renames existing items | `site/modules/MigrationHelper/AGENTS.md`, `processwire-migrations` skill |
| **AutoloadHooks** | Hooks as files, one per file returning `['hook' => 'Pages::saved', 'handler' => fn]`, in `site/hooks/` or `site/modules/{Module}/hooks/` (module needn't be autoload). Discovered on Modules → Refresh and cached; files load when their hook fires. Use instead of `site/init.php`/`ready.php` | `site/modules/AutoloadHooks/AGENTS.md` |

Guidelines:

- Use JsonApi for plain page CRUD. Add an ApiRouter endpoint when a client needs a shaped,
  aggregated or non-page response. Don't write ad-hoc endpoints elsewhere.
- An action that MCP clients (or several adapters) should use is an **ability**, not an
  endpoint (`processwire-abilities` skill). To let site users work on a content type through
  MCP, add `'mcp' => [...]` to its template migration file (`processwire-mcp` skill).
- Personal API keys (`pwk_…`, one per user, `api_key` field) act as that user on every
  API. `$config->apiKeys` are shared client keys without a user.
- Access control is ProcessWire's own: roles, permissions and template access settings decide
  what the API returns. Configure access there instead of adding checks in endpoint code.
- Only superusers (developers) use the ProcessWire admin; clients work in Office, the CMS and
  the PWA. The client's project owner gets the `administrator` role (Framework module): every
  permission and template access, kept complete automatically for new features, minus what a
  template opts out of (`'noAdministrator' => 1`) or the installation withholds. See
  "Administrator" in `site/modules/Framework/AGENTS.md`.
- JsonApi checks `$page->viewable(false)`, which skips the template-file check, so pages are
  reachable through the API without template files. Use the same call in custom endpoints.
- Return arrays (JSON), never HTML. Use absolute URLs (`httpUrl`) for pages and files.
- With output formatting on, text fields that use `TextformatterEntities` come back
  entity-encoded. For JSON, prefer raw values (`$page->of(false)` or `$page->getUnformatted()`)
  and let the client handle escaping.
- Rich text (`FieldtypeTextarea` with `contentType` 1) is delivered as HTML strings for the
  client to render.
- **Language** is per request: `?lang={name}` (a language page name such as `es`), or the
  default language without it. Nothing else selects it: no `Accept-Language` or other
  headers, and never the user's saved language (that is only a preference front ends read
  from `/api/auth/me/` and send back as `?lang`). Auth sets it after its checks, on every API,
  so in an endpoint `$user->language`, formatted values, field labels and `__()` already
  follow it. An unknown name returns `400`. The user's language is set quietly, so saving the
  user never stores it. Languages are installed by `site/RockMigrations/beforeAssets.php`;
  `GET /api/pw/` lists them (`languages`). Translations of `__()` strings are committed in
  `site/languages/{name}.csv` and imported by `site/modules/Framework/migrations/afterData.php`. See
  "Request language" in `site/modules/Auth/AGENTS.md` and the `processwire-multilanguage` skill.

## Schema migrations and module structure

The schema (fields, templates, roles, permissions, template access) is managed by
**RockMigrations config migrations**: one PHP file per item, deployed with the code and applied
on each environment with `php site/modules/RockMigrations/migrate.php`. Don't create or change
schema in the admin or with one-off scripts. Page content is not migrated.

**Exception: website content templates.** With the `Cms` module, every `website_*` template
that the module does not reserve (page and item types) is made in the ProcessWire admin per
project, with any fields; it moves between environments with ProcessWire's export/import.
Never write migration files for these templates, and never rename or "fix" them. The reserved
ones (`website`, `website_pages`, `website_collection`, `website_menu`, `website_menu_item`) and
the module's fields and roles are migrations as usual. See `site/modules/Cms/AGENTS.md` and the
`processwire-cms` skill.

| Location | Names | Use for |
|---|---|---|
| `site/RockMigrations/{fields,templates,roles,permissions}/{name}.php` | as the file name (`body`) | The project's own schema (and its languages, `beforeAssets.php`) |
| `site/modules/{Module}/migrations/{type}/{name}.php` | as the file name (`invoice_number`) | Schema of a module (MigrationHelper module) |
| `site/modules/{Module}/RockMigrations/{type}/{name}.php` | prefixed (`mymodule_body`) | Older and third-party modules |

Names are global. Two modules may define the same field or template: it is created once and
one file owns it, the others are skipped (see `site/modules/MigrationHelper/AGENTS.md`). A
`migrations/` item file can rename an existing item with `'renamedFrom' => 'old_name'`.

P3's own schema (home page settings, shared fields such as `summary`, user profile fields
`first_name`, `last_name`, `phone`) is in `site/modules/Framework/migrations/`; a project adds
its own in `site/RockMigrations/` or its modules. Examples: `site/modules/Framework/migrations/`,
`site/modules/Blueprint/migrations/`.
Workflows (add, change, export existing, rename/delete, deploy, debug): the
`processwire-migrations` skill (`.agents/skills/processwire-migrations/`).

New modules copy the structure of **`site/modules/Blueprint/`**. It has working examples of
every file type, and its `AGENTS.md` lists the rules: file formats, naming, constants, hook
files, additive changes, endpoint conventions.

**Modules define permissions, not roles.** Roles are the project's job titles in
`site/RockMigrations/roles/` (`editor`, `sales`), listing the modules' permissions; a module's
template access follows its permission (its `afterData.php` grants it to every role with the
permission, as Blueprint's does). The few framework roles (`website-admin`/`website-editor`,
`office-user`/`cms-user`, `office-ai-agent`/`cms-ai-agent`) carry logic or app access.

**Framework** (`site/modules/Framework/`) connects Core with Office and the PWA: their URLs
(`OFFICE_URL`, `APP_URL` in `.env`), Office's shell endpoint `GET /api/framework/office/`
(site name, logo, settings page, links) and the Office/App links in the ProcessWire admin user
menu. See its `AGENTS.md`.

Utility modules (libraries other modules call, with no schema or endpoints of their own) don't
follow Blueprint: they have their module class, their own files and docs (`AGENTS.md`,
`README.md`, `API.md`). Their libraries are committed in the module's `vendor/` (un-ignored in
`.gitignore`) so deploys need no Composer; `composer.json` is only for updating them.

| Utility module | Role | Docs |
|---|---|---|
| **Pdf** | PDFs from PHP/HTML templates with mPDF: `$modules->get('Pdf')->render('invoice', $data)`. Built-in `default`, `invoice`, `offer` templates; site templates in `site/pdf/`, module templates passed by path | `site/modules/Pdf/AGENTS.md`, `API.md`, `processwire-pdf` skill |
| **Mailer** | Emails from PHP/HTML templates (shared layout, inlined CSS, text version, attachments) sent through the installed WireMail module (WireMailTransport): `$modules->get('Mailer')->template('invoice', $data)->to($email)->attachPdf('invoice', $data, 'Invoice.pdf')->send()`. Built-in `default`, `invoice`, `offer`, `password-reset`, `user-invite`; site templates in `site/mail/`, module templates passed by path. Delivery is WireMailTransport | `site/modules/Mailer/AGENTS.md`, `API.md`, `processwire-mailer` skill |
| **WireMailTransport** | `WireMail` subclass that delivers all email (`wireMail()`, `$mail`, Mailer, core and third-party modules) through Symfony Mailer: SMTP (any server), Amazon SES or Resend. Credentials for each are saved in the module settings (secrets write-only), one is active. Adds `cc()`, `bcc()`, `getErrors()`; errors in the `wiremail` log | `site/modules/WireMailTransport/AGENTS.md`, `API.md`, `processwire-wiremail` skill |
| **Money** | Exact money arithmetic with brick/money; amounts are decimal strings (`"1234.50"`), the FieldtypeDecimal and JsonApi format: `$money = $modules->get('Money'); $money->totals($items)` (net, VAT per rate, total), `multiply()`, `tax()`, `net()` (from VAT-inclusive prices), `split()`, `allocate()`, `format()`. Settings: default currency, rounding, VAT rounding (per rate or per line), formatting. Pdf's `totals()` uses it | `site/modules/Money/AGENTS.md`, `API.md`, `processwire-money` skill |
| **Spreadsheet** | XLSX/CSV export and validated imports with OpenSpout (streaming, flat memory): `return $modules->get('Spreadsheet')->export($pages->findMany($selector), $columns, 'customers.xlsx')` in an endpoint; column types `money`, `date`, `boolean`…; `read()` yields rows keyed by header (XLSX, CSV, ODS); `import($file, ['columns', 'rules', 'distinct', 'prepare', 'save', 'commit'])` validates every row with Validation (dry run with errors per line), then saves all rows in one transaction or none. Generic: features own columns, rules and endpoints | `site/modules/Spreadsheet/AGENTS.md`, `API.md`, `processwire-spreadsheet` skill |
| **Sequence** | Document numbers per series and period, atomic (no duplicates under concurrent saves): `$modules->get('Sequence')->issue('invoice', fn($number) => …save…, ['date' => $doc->date])` takes the number in the same transaction as the save, so invoices have no gaps; `next('offer')` where gaps don't matter; `peek()` for previews; `setCurrent()` to continue from an old system. Any number of series (`invoice`, `offer`, `reclamation`, `invoice.shop2`); patterns like `INV-{Y}-{n:5}` (yearly reset with `{Y}`, monthly with `{m}`) per series in the settings. Own table `sequence` | `site/modules/Sequence/AGENTS.md`, `API.md`, `processwire-sequence` skill |
| **Validation** | Input validation for ApiRouter endpoints with Laravel-style rules (somnambulist/validation): `$data = $modules->get('Validation')->validate($body, ['email' => 'required\|email'])`, 422 with errors per field when invalid. Adds `page:selector` and `unique:template,field`. Not for abilities (JSON Schema `input`) or JsonApi | `site/modules/Validation/AGENTS.md`, `API.md`, `processwire-validation` skill |

Reusable feature modules (Blueprint structure, with schema and endpoints, generic enough for any
project built on P3):

| Feature module | Role | Docs |
|---|---|---|
| **PageActivityLog** | Activity log for any page (order, customer, invoice): user notes and messages added by code, on demand only (no change tracking). Entries are hidden child pages (`activity_entry`) with author and date, never edited, deleted only by superusers (`DELETE /api/page-activity-log/{id}/{entry}/`); JsonApi doesn't expose them. `$page->addActivity('Invoice 2026-00042 sent')`, `$page->activities()`; `GET`/`POST /api/page-activity-log/{id}/` with permissions `activity-log-view` / `activity-log-add` plus view access to the page | `site/modules/PageActivityLog/AGENTS.md`, `API.md`, `processwire-page-activity-log` skill; Office `<ActivityDrawer pageId />` |
| **UserAdmin** | User management for the apps, installed with Framework: list, create, edit, deactivate (unpublished: no login, sessions, API keys or tokens) and delete users, and give roles, at `/api/user-admin/` (`users/`, `users/{id}/`, `roles/`), plus a user's OAuth apps and personal API key (`users/{id}/connections/`, `users/{id}/api-key/`). Gated by ProcessWire's `user-admin` permission and its rules (`user-admin-all`, `user-admin-[role]`); superusers are hidden from everyone else, the `superuser` role is never given, nobody changes their own roles, status or password. Office's **Users** screen (`features/users/`) | `site/modules/UserAdmin/AGENTS.md` |
| **Oauth** (OAuth) | Optional OAuth 2.1 authorization server for the MCP servers (MCP authorization spec): discovery at `/.well-known/oauth-authorization-server` and `/.well-known/oauth-protected-resource/{mcp path}`, dynamic client registration, code flow with PKCE, tokens bound to one MCP server (`pwo_…` 1 h, rotating `pwr_…` 30 days), consent screen in Office (`/api/mcp/`) or the CMS app (websites), connected apps (`/api/oauth/connections/`). Plugs into Auth's `authenticateBearer`/`wwwAuthenticate` hooks; Auth works without it | `site/modules/Oauth/AGENTS.md` |
| **Cms** | Optional multisite headless CMS. Websites are `website` pages at the root with `pages` (page tree, `home` = `/`), collections (`website_collection`: item template, list columns, sort) and menus (`website_menu` → nested `website_menu_item`). Page and item templates are `website_*` templates made in the admin (not migrated). Users: `website-admin` / `website-editor` + `websites` field; hooks narrow access to their websites and enforce the structure. Public read API `/api/cms/websites/{site}/…` (pages by `?path=`, collection items with filters, menus) for website front ends; `/api/cms/me/websites/` for the CMS app (`cms/`), which otherwise uses JsonApi | `site/modules/Cms/AGENTS.md`, `processwire-cms` skill; CMS app `cms-app` skill |

## Deployment

Production runs in Docker: `Dockerfile`, `docker-compose.yml` (app + MariaDB) and `docker/`
(Apache/PHP config, `entrypoint.sh`, `seed/`). On start the container imports
`docker/seed/*.sql(.gz)` into an empty database and runs RockMigrations. `site/assets` is a
volume. Steps for Dokploy (and Coolify): [DEPLOY.md](DEPLOY.md).

---

## Common Patterns

```php
// Check if page has a field with a value
if($page->images->count()) { ... } // multiple images field
if($page->image) { ... } // single image field
if($page->get('body')) { ... } // textarea field
if($page->body) { ... } // alias of above

// Build a list of child pages for a JSON response
$items = [];
foreach($page->children('sort=title') as $child) {
    $items[] = ['id' => $child->id, 'title' => $child->title, 'url' => $child->httpUrl];
}

// Create a new page
$p = new Page();
$p->template = 'product';
$p->parent = $pages->get('/products/'); // or: $p->parent = '/products/';
$p->title = 'New Product';
$p->save();

// Create a new page (alternate syntax, includes save)
$p = $pages->new([
    'template' => 'product',
    'parent' => '/products/',
    'title' => 'New product', 
]); 

// Output formatting
$page->of(false);  // off — raw values (use when setting and saving values)
$page->of(true);   // on  — formatted values (entity-encoded text, formatted dates, etc.)
```

---

## Code Conventions

- Database access: `$this->wire()->database` (property), not `$this->wire()->database()` (method call).
- NullPage instances: use `$pages->newNullPage()`. Never `new NullPage()` directly (won't be wired).
- Prefer strict comparisons: `=== null` over `!$var`, `array_key_exists()` over `isset()` where null is valid.
- Hookable methods use the `___methodName()` triple-underscore prefix convention.
- Indentation: tabs, not spaces.
- Copyright year in file headers should be kept current.
- ProcessWire coding style guide: <https://processwire.com/docs/more/coding-style-guide/>
