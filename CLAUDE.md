# P3 Framework – AI Agent Instructions

## Project

This project is **P3 Framework**: a base for building small business applications such as
custom CRMs and ERPs. Design modules, schema and endpoints with that in mind: data-heavy
back-office apps with users, roles and records, not content websites.

P3 has three parts, plus an optional CMS:

| Part | Folder | Subdomain | What it is |
|---|---|---|---|
| **Core** | repo root (ProcessWire: `site/`, `wire/`) | `core.example.com` (or `crm.`, `erp.`… per project) | Headless ProcessWire: schema, business logic in modules, abilities, REST API, MCP server |
| **Office** | `office/` | `office.example.com` | Custom admin dashboard (React + Vite) for managing the business |
| **PWA** | `pwa/` | `app.example.com` | Mobile-optimized progressive web app (React + Vite) for employees or the end product's everyday users, with a simplified UI and a reduced feature set |
| **CMS** | `cms/` | `cms.example.com` | Optional. Headless CMS app (React + Vite) for editing the websites of the `Cms` module: pages, collections and menus, with a website switcher. Its screens and forms come from the websites' schema |

Core must serve every front end: keep logic in Core (modules, abilities), expose it through the
API, and control who sees what with roles and permissions, not in the front ends.

Office, PWA and CMS call Core cross-origin with session cookies. Their origins must be in the Auth
module's `corsOrigins` with `corsCredentials` on, and production must use HTTPS
(`SameSite=None` cookies). See `site/modules/Auth/AGENTS.md`.

Front-end UI in Office, PWA and CMS is built in this order:

1. **Visual direction (`DESIGN.md`):** decided once for every P3 app, not per screen or per
   project: palette, typefaces, radius, density and layout. A project changes only its accent
   color (home page `accent_color`). Change `DESIGN.md` only when asked to rework the design.
2. **Theme and components (`shadcn` skill):** `DESIGN.md` becomes the shadcn theme (preset and
   CSS variables). Every screen is composed from shadcn components with semantic tokens; don't
   restyle screens individually or invent a new look per feature.
3. **Platform details (`modern-web-guidance` skill):** for HTML/CSS/browser APIs the components
   don't cover (forms, accessibility, PWA, performance).

Office, PWA and CMS share one front-end stack. Don't add libraries that overlap it:

- React + Vite + TypeScript
- TanStack Router (file-based routes), TanStack Query (server data), TanStack Table v9 (data grids)
- Zod (API responses, forms, URL search params), React Hook Form with Zod
- shadcn/ui on **Base UI** (style `base-vega`, Tabler icons `@tabler/icons-react`, Inter bundled via `@fontsource-variable/inter`)
- Zustand only if global client state is really needed
- PWA adds `vite-plugin-pwa` and a mobile-first layout (no offline support)

Office is a custom application built on Core, **not a recreation of the ProcessWire admin**.
It shows nothing from ProcessWire automatically (no screens, menus or lists generated from
templates, fields or pages): every screen, list, action and sidebar entry exists because the
project defined it. Blueprint items are only an example and test bed for building features.
The one exception is `components/page-form`: use it, where it makes sense, for a form that
is meant to match the ProcessWire schema 1:1 (e.g. editing a record), on a screen the project
defined.

Office: see `office/AGENTS.md` and the `office-app` skill. Node runs in DDEV (`ddev office …`).

The CMS app is the opposite of Office: its page trees, collection lists and forms are built
from the websites' schema (`website_*` templates), through JsonApi and `/api/cms/`. It uses the
same stack and conventions as Office, with one component per ProcessWire field kind
(`cms/src/components/fields/`). See `cms/AGENTS.md`, `site/modules/Cms/AGENTS.md` and the
`cms-app` (front end) and `processwire-cms` (Core module, websites, public API) skills. Node
runs in DDEV (`ddev cms …`).

Front-end conventions (every project built on P3, Office and PWA alike):

- **One folder per feature:** `src/features/{feature}/` with `api.ts` (zod schemas, query
  keys, `queryOptions`, mutations for that feature), plus `columns.tsx`, `*-dialog.tsx`,
  `*-form.tsx` and other components only that feature uses. Routes in `src/routes/` stay thin.
  Features don't import from each other; shared code goes in `components/` or `lib/`.
- **Two kinds of forms:** `components/page-form/` renders the ProcessWire admin's form for a
  template from Core's schema (`?schema=1`): fields, labels, visibility and access come from
  ProcessWire, so a migration changes the form. Keep it to that one purpose. Everything else
  is a custom form in the feature folder, built from `components/custom-form/` (React Hook
  Form + zod + shadcn `Field`).
- **Data files, when it makes sense:** lists people configure or reword without touching
  logic (navigation, menus, select options, widget labels) go in JSON: `src/data/{name}.json`
  app-wide, `src/features/{feature}/{name}.json` for a feature, each parsed by a zod schema on
  load. Logic, structure (form fields, columns), API-tied constants and one-off copy stay in code.

For API orientation, key concepts, and usage examples, see [AGENTS.md](AGENTS.md).

Keep the two files in sync: anything added to or changed in this file must also be added to
or changed in `AGENTS.md`, so that agents other than Claude get the same instructions.

## Headless setup

This installation is headless: no front end, no HTML output. All content is consumed through
the REST API provided by the `Auth`, `JsonApi`, `ApiRouter` and `OpenApi` modules in `site/modules/`
(see "Headless architecture" in AGENTS.md and each module's `AGENTS.md`).

- Do not create template files, markup, CSS, JS, or `Page::render` hooks for the site. Front-end
  code belongs only in `office/`, `pwa/` and `cms/`.
- Templates and fields define the content schema only.
- Custom endpoints are ApiRouter files: site-specific ones in `site/api/`, module ones in the
  module's `api/` folder. They return arrays (JSON). Start each with a docblock and add
  details in that folder's `_openapi.php` so they are documented in `/api/openapi/`.
  Validate their input with the `Validation` module. See the `processwire-api-router` and
  `processwire-validation` skills.
- Hooks are files: `site/hooks/{name}.php` or a module's `hooks/{name}.php`, one hook per file,
  attached by the `AutoloadHooks` module. See the `processwire-autoload-hooks` skill. Don't add hooks to `site/init.php`,
  `site/ready.php` or a module's `init()`/`ready()`.
- Control access with ProcessWire roles, permissions and template access, not in endpoint code.
- Only superusers (developers) use the ProcessWire admin; clients work in Office, the CMS and
  the PWA. The client's project owner gets the `administrator` role (Framework module): every
  permission and template access, kept complete automatically for new features, minus what a
  template opts out of (`'noAdministrator' => 1`) or the installation withholds. See
  "Administrator" in `site/modules/Framework/AGENTS.md`.
- Fields, templates, roles, permissions and template access are created only by RockMigrations
  config migration files (`site/RockMigrations/`, or a module's `migrations/`: same format, the
  file name is the name with no module prefix, via the `MigrationHelper` module), never in the
  admin. See the `processwire-migrations` skill. New modules follow `site/modules/Blueprint/`
  (see its `AGENTS.md` and the `processwire-blueprint` skill) and define **permissions, not
  roles**: roles are the project's (`site/RockMigrations/roles/`); a module's template access
  follows its permission. Utility modules (libraries like `Pdf`, no schema or endpoints) don't
  follow Blueprint: module class, own files and docs only.
- **Exception: website content templates.** With the `Cms` module, every `website_*` template
  that the module does not reserve (page and item types) is made in the ProcessWire admin per
  project, with any fields; it moves between environments with ProcessWire's export/import.
  Never write migration files for these templates, and never rename or "fix" them. The
  reserved ones (`website`, `website_pages`, `website_collection`, `website_menu`,
  `website_menu_item`) and the module's fields and roles are migrations as usual. See
  `site/modules/Cms/AGENTS.md` and the `processwire-cms` skill.
- PDF and email templates are the only kinds of markup allowed: the `Pdf` module's
  `templates/`, `site/pdf/`, or a module's own folder (see `site/modules/Pdf/AGENTS.md` and the
  `processwire-pdf` skill); the `Mailer` module's `templates/`, `site/mail/`, or a module's own
  folder (see `site/modules/Mailer/AGENTS.md` and the `processwire-mailer` skill).
- Email is sent with the `Mailer` module (templates, attachments), which delivers through the
  installed WireMail module: `WireMailTransport` (SMTP, Amazon SES or Resend, chosen with
  their credentials in its module settings; `processwire-wiremail` skill). Never put SMTP or
  provider code in Mailer or a feature.
- Money is computed with the `Money` module (exact decimals with brick/money; amounts, VAT,
  document totals, allocation, formatting) and stored in FieldtypeDecimal fields, never as
  floats. See `site/modules/Money/AGENTS.md` and the `processwire-money` skill.
- Spreadsheets go through the `Spreadsheet` module (OpenSpout): XLSX/CSV export of lists and
  imports with every row checked by `Validation` (dry run, then all rows or none). It is
  generic; features define their own columns, import rules and endpoints. See
  `site/modules/Spreadsheet/AGENTS.md` and the `processwire-spreadsheet` skill.
- Document numbers (invoices, offers, orders, reclamations…: `2026-00042`) come from the
  `Sequence` module: one counter per series name and year, atomic; gapless series (invoices)
  take their number with `issue()` in the same transaction as the save, when the document is
  issued, not created. Never compute numbers with `max()` + 1. See
  `site/modules/Sequence/AGENTS.md` and the `processwire-sequence` skill.
- A record's activity history (user notes, "Invoice 2026-00042 sent to…") goes through the
  `PageActivityLog` module: `$page->addActivity($message)` on demand, read and add through
  `/api/page-activity-log/{id}/`, shown in Office with `<ActivityDrawer pageId />`. Not a change
  log: never write entries on every save. See `site/modules/PageActivityLog/AGENTS.md` and the
  `processwire-page-activity-log` skill.
- AI apps and agents connect through MCP servers: the application's (`/api/mcp/`) and each
  website's (`/api/cms/mcp/{site}/`), each with only its own tools. A person's own AI app acts
  as them (roles `office-ai-user` / `cms-ai-user`); an AI agent user acts as itself (its own
  user with `office-ai-agent` / `cms-ai-agent`, never `office-user` / `cms-user`). Claude and
  ChatGPT sign in with OAuth (optional `Oauth` module), others with a personal API key. See the
  `processwire-ai-agents` and `processwire-oauth` skills.
- Multi-language: the language of an API request is `?lang={name}` (a ProcessWire language
  name, e.g. `es`); without it, the default language. Nothing else picks it: no headers, and
  never the user's saved language. Auth applies it to every API (JsonApi, ApiRouter, Abilities,
  Mcp, OpenApi), so endpoints just read values, labels and `__()` in the current language and
  never parse `?lang` themselves. Languages are installed by `site/RockMigrations/beforeAssets.php`;
  `__()` translations are committed in `site/languages/{name}.csv`. See "Request language" in
  `site/modules/Auth/AGENTS.md` and the `processwire-multilanguage` skill.

## Documentation

`API.md` files document developer- and agent-facing API usage for core classes and modules.
They live alongside the code they document:

- Core classes: `wire/core/[ClassName]/API.md`
- Fieldtype modules: `wire/modules/Fieldtype/[FieldtypeName]/API.md`
- Other modules: `wire/modules/[ModuleName]/API.md` or `wire/modules/[ModuleType]/[ModuleName]/API.md`
- Site modules in `site/modules/`: `AGENTS.md` (for agents) + `README.md` (for humans), linked
  from the root `AGENTS.md`. Add `API.md` only when other code is meant to call the module's
  PHP methods (it is what `php index.php docs` and AgentTools index). HTTP endpoints are
  documented in OpenAPI, not in API.md.

Most Fieldtype modules also have a `[Type]Field.php` companion class (e.g. `TextField.php`,
`ImageField.php`) with `@property` PHPDoc annotations for all configurable field settings.

## Code Conventions

- Database access: `$this->wire()->database` (property), not `$this->wire()->database()` (method call).
- NullPage instances: use `$pages->newNullPage()` — never `new NullPage()` directly (won't be wired).
- Prefer strict comparisons: `=== null` over `!$var`, `array_key_exists()` over `isset()` where null is valid.
- Hookable methods use the `___methodName()` triple-underscore prefix convention.
- Indentation: tabs, not spaces.
- Copyright year in file headers should be kept current.
- ProcessWire coding style guide: <https://processwire.com/docs/more/coding-style-guide/>
