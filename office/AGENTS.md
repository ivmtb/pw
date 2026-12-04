# Office

Admin dashboard for the business (`office.example.com`): a React single-page app that reads
and writes Core (headless ProcessWire) through its REST API. No business logic here: Core owns
data, rules and access; Office renders what Core returns and hides what Core says the user
can't do.

Office is **not a recreation of the ProcessWire admin**. It never displays ProcessWire content
automatically: no screens, menus, lists or columns generated from templates, fields or the
page tree. Each screen, list, bulk action and sidebar entry is built because the project asked
for it. `features/blueprint/` (Blueprint items) is only an example and test bed. The one
exception is `components/page-form`, used where it makes sense for a form meant to match the
ProcessWire schema 1:1 (e.g. editing a record), on a screen the project defined.

Workflows (new screen, new feature, forms, grids, deploy): the `office-app` skill
(`.agents/skills/office-app/`). Visual rules: `DESIGN.md` at the repo root.

## Stack

Use these and nothing that duplicates them:

| Need | Use | Not |
|---|---|---|
| UI framework, build | React 19, Vite, TypeScript (strict) | |
| Components | shadcn/ui, style `base-vega` (**Base UI** primitives), icons `@tabler/icons-react` (`<IconPlus data-icon="inline-start" />`) | Radix, other UI kits, lucide, hugeicons |
| Font | Inter, bundled from npm (`@fontsource-variable/inter`, imported in `index.css`) | Google Fonts or any CDN |
| Routing, URL state | TanStack Router, file-based (`src/routes/`) | React Router |
| Server data | TanStack Query (`queryOptions` per feature) | fetch in effects, SWR |
| Validation, types | Zod (v4): API responses, forms, search params | hand-written guards |
| Forms | `components/page-form` (from PW schemas) or `components/custom-form` (React Hook Form + `zodResolver` + shadcn `Field`) | ad-hoc form markup, other form libraries |
| Data grids | TanStack Table **v9** (`useTable`, `tableFeatures`) via `components/data-table.tsx` | v8 API (`useReactTable`, `getCoreRowModel`) |
| Client state | React state; URL search params for list state. **Zustand** only if truly global client state appears | Redux, Context stores |
| Toasts | `toast.add()` from `@/components/ui/toast` (Base UI) | sonner |

## Structure

```
office/
├── src/
│   ├── main.tsx              providers, QueryClient, router, global 401 handling
│   ├── index.css             shadcn theme = DESIGN.md tokens (edit DESIGN.md first)
│   ├── data/                 app-wide data files: sidebar.json, user-menu.json, apps.json
│   │                         + index.ts
│   │                         (zod schemas, parsed exports). See "Data files"
│   ├── features/{name}/      ONE FOLDER PER FEATURE (see "Features")
│   ├── routes/               TanStack Router files, thin: load data, render feature parts
│   │   ├── __root.tsx        router context { queryClient }
│   │   ├── login.tsx         /login
│   │   ├── _app.tsx          signed-in layout: auth guard, sidebar, header
│   │   └── _app/             screens: index (dashboard), profile, settings,
│   │       └── items/        a feature's screens: route.tsx (layout, breadcrumb), index,
│   │                         new, $id
│   ├── components/           shared across features (search-box: list search in the URL)
│   │   ├── page-form/        forms generated from ProcessWire schemas (see "Forms")
│   │   ├── custom-form/      building blocks for hand-built forms (see "Forms")
│   │   ├── data-table.tsx    TanStack Table v9 setup and grid, row selection
│   │   ├── bulk-actions.tsx  bar of actions on selected rows (see "Bulk actions")
│   │   ├── app-sidebar, app-switcher, nav-user, app-header, page-header,
│   │   │                     header-actions (top bar slot)   app shell
│   │   └── ui/               shadcn components (CLI-managed, restyle only via cva variants)
│   ├── lib/
│   │   ├── api.ts            fetch client: cookies, CSRF, ApiError, zod parsing, uploads
│   │   ├── auth.ts           /api/auth/*: meQueryOptions, login, logout, can(), hasPermission()
│   │   ├── pw.ts             JsonApi: schemas, pw.* calls, pageWithSchemaQueryOptions(),
│   │   │                     templateSchemaQueryOptions(), pwKeys
│   │   ├── office.ts         GET /api/framework/office/ (site name, logo, settings page, admin/PWA links)
│   │   ├── icons.ts          icons data files may name (Tabler names → components)
│   │   ├── accent.ts         project accent color (Core's theme.accent → --brand, DESIGN.md)
│   │   └── format.ts         dates
│   └── hooks/
├── .env.example              VITE_API_URL, OFFICE_CORE_URL
└── vite.config.ts            router plugin, /api proxy to Core, DDEV host/HMR
```

## Features

Every feature of a project (a kind of record, a module's screens, settings) gets **one folder**
in `src/features/`, named after the feature in kebab-case, usually the Core module or template
it works with. The feature owns everything specific to it; shared code stays in
`components/` and `lib/`. Reference: `features/blueprint/`.

```
src/features/{feature}/
├── api.ts               REQUIRED. Core calls for this feature: constants (template names),
│                        zod schemas (pageSchema/pageListSchema), query keys ({feature}Keys),
│                        queryOptions, mutations, form schemas, URL search schemas
├── columns.tsx          table columns (columnHelper), when the feature has a list
├── {name}.json          the feature's data files, when it has any (see "Data files")
├── {thing}-dialog.tsx   custom forms and confirmations (built from components/custom-form)
├── {thing}-form.tsx     a custom form shown on a page
└── {thing}.tsx          other components only this feature uses (cards, panels, widgets)
```

- Routes stay in `src/routes/` (file-based routing) and are thin: they validate params and
  search, load data with the feature's `queryOptions`, and render `PageForm`, `DataTable` or
  the feature's components. A feature with several screens gets a route folder
  (`routes/_app/{feature}/route.tsx` + `index.tsx`, `new.tsx`, `$id.tsx`).
- Features don't import from each other. Something two features need moves to
  `components/` or `lib/`.
- `features/users/` (Users screen, `/users`): user management for people with `user-admin`
  (administrators), on Core's UserAdmin module (`/api/user-admin/`). List, `/users/new` and
  `/users/$id` (tabs Details, Roles, Connected apps; `?tab=`); role labels and hints in
  `features/users/roles.json`.
- UI that works on any record belongs to its own feature and is placed by routes:
  `features/page-activity-log/` (`<ActivityDrawer pageId />`, an Activity button opening the
  record's notes and events in a floating drawer, from Core's PageActivityLog module) sits in
  the top bar of `routes/_app/items/$id.tsx` through `<HeaderActions>`.
- **Top bar actions:** `<HeaderActions>` (`components/header-actions.tsx`) renders a route's
  tools on the right of the top bar, opposite the breadcrumb, and removes them when the route
  unmounts. For tools that should stay reachable while the page scrolls (activity, print,
  export); the page's primary actions stay in `PageHeader`. Buttons there: `variant="ghost"
  size="sm"`, label hidden below `sm` with an `aria-label`.
- Query keys start with the feature name; mutations invalidate the feature's root key
  (`itemKeys.all`). Pass it to `PageForm` as `invalidates`.
- Add the feature's list screen to `src/data/sidebar.json` with an `access` rule, and
  dashboard widgets behind `can()`.

## Bulk actions

Optional per grid: select rows with checkboxes and act on all of them from a bar fixed at the
bottom center (it appears while rows are selected). Reference: `features/blueprint/bulk-actions.ts`
(Publish, Unpublish, Delete) used by `routes/_app/items/index.tsx`.

- **Feature** defines `BulkAction<Row>[]` in `features/{feature}/bulk-actions.ts`: `label`,
  `icon`, `variant`, `appliesTo(row)` (from `row.access`: only rows the user may change; the
  button shows how many apply), `confirm(count)` for destructive actions, `run(rows)`, and
  the `success`/`failure` toast texts.
- **`run`**: `runEach(rows, fn)` calls a per-record endpoint a few at a time and reports the
  rows that failed (they stay selected for a retry). An action that must be all-or-nothing,
  or works on hundreds of rows, gets one Core endpoint (ApiRouter) taking the IDs instead.
- **Route** adds `selectColumn<Row>()` as the first column (only when the user may change
  records at all), owns the state with `useRowSelection(search)` (cleared when page, search
  or sort change), sets `enableRowSelection` to rows some action applies to, and renders
  `<BulkActionBar table actions invalidates={[featureKeys.all]} />`.
- Selection covers the current page; the header checkbox selects every selectable row on
  it, shift-click selects a range.

## Data files

Data that people configure or reword without touching logic lives in **JSON files**, not
inside components: easier to find and edit for people and agents, and validated on load.
Only when it makes sense. Use JSON for:

- lists of entries: navigation (`data/sidebar.json`), menus (`data/user-menu.json`), the
  app switcher (`data/apps.json`)
- static choices: select options, statuses, categories that aren't records in Core
- labels and hints of configurable widgets (`features/blueprint/dashboard-stats.json`)

Keep in code:

- anything with conditions, computed values or behaviour (a JSON entry can name a behaviour,
  like `"type": "logout"`, and the component implements it)
- constants the code branches on or that mirror an API (field kinds, permission names in checks)
- structure: a form's fields (custom forms are JSX; page-form reads ProcessWire), table columns
- one-off copy inside a single component (a page title, an empty-state sentence)
- anything Core owns: records, settings, access. Those come from the API, not a file.

Rules:

- **Where:** app-wide data in `src/data/{name}.json`; a feature's data in
  `src/features/{feature}/{name}.json`.
- **Schema:** every JSON file has a zod schema that parses it on load: `src/data/index.ts`
  for app-wide files (components import `sidebar`, `userMenu` from `@/data`), the feature's
  `api.ts` for feature files. Never import a JSON file into a component directly.
- **Icons** are Tabler names (`"layout-dashboard"`), resolved by `lib/icons.ts`; add an icon
  there before using it in JSON. **Routes** are paths (`"/items"`); the sidebar warns in dev
  about paths that match no route. **Access** is `{ "template", "action" }` or `{ "permission" }`.
- Keep files flat and readable: labels in sentence case, no logic encoded in strings.

## Talking to Core

- **Always through `lib/api.ts`** (`api.get/post/patch/delete`) or the `pw` helpers. It sends
  cookies (`credentials: "include"`), adds `X-CSRF-Token` to writes (fetched once, refreshed on
  a CSRF 403), throws `ApiError { status, message, errors }`, and parses responses with zod.
- **Plain records → JsonApi** (`/api/pw/pages/`, see `site/modules/JsonApi/AGENTS.md`).
  Describe the template's `fields` with zod in the feature's `api.ts` using `pageSchema()`.
  List items only include `fields` when the query asks for them (`fields: "a,b"`).
- **Shaped/aggregated data or actions → an ApiRouter endpoint in Core** (`site/api/` or a
  module's `api/`), never logic in Office. Example: `site/modules/Framework/api/office.get.php`.
- **Access**: `can(me, template, action)` and `hasPermission(me, name)` from `lib/auth.ts`
  decide what to show; per-record actions use JsonApi's `page.access` (`edit`, `delete`,
  `publish`). Core enforces the same rules, so hiding is UX, not security.
- **Errors**: 401 anywhere → `main.tsx` clears the user and redirects to `/login`. 422 →
  `PageForm` and `useFormMutation` put `error.errors` (keyed by Core field name) on the fields.
- **Query keys**: per feature, `[feature, entity, …]` (`itemKeys` in `features/blueprint/api.ts`).
  Invalidate the feature's root key after a mutation.

## Forms

Two kinds, each with its own shared folder. Pick by the question "should this match the
ProcessWire admin's form for this template?"

| | `components/page-form/` | `components/custom-form/` |
|---|---|---|
| Use when | The screen edits or creates a page like the admin does (settings, a record's full form) | The screen needs its own fields, layout or logic (quick edit, wizards, actions, filters) |
| Fields come from | ProcessWire: the template's fields and settings (`?schema=1`, `/templates/{name}/`) | Your zod schema and JSX |
| Changes when | A migration changes the template (no Office change) | You change the code |
| Where the form lives | Rendered directly by the route: `<PageForm page={…} />` | The feature folder (`features/{name}/{thing}-dialog.tsx`), built from custom-form parts |
| Examples | `routes/_app/settings.tsx`, `routes/_app/items/new.tsx`, `items/$id.tsx` | `features/blueprint/item-form-dialog.tsx`, `routes/login.tsx` |

### page-form: forms from ProcessWire schemas

One purpose only: render the admin's form for a template. Don't add feature-specific
options; if a screen needs more, it's a custom form.

```tsx
// Edit: the page with values + field schema for the current user
const { data: page } = useSuspenseQuery(pageWithSchemaQueryOptions(id))
<PageForm page={page} title="Item" invalidates={[itemKeys.all]} />

// Create: the template's schema + the parent page
const { data: template } = useSuspenseQuery(templateSchemaQueryOptions("blueprint_item"))
<PageForm create={{ template, parent }} title="Item" onCancel={…} onSaved={(page) => navigate(…)} />

// Inside a Dialog or Sheet
<PageForm page={page} title="Item" variant="plain" onCancel={close} onSaved={close} />
```

- Fields, order, labels, descriptions, notes, required, column widths, fieldsets and limits
  come from the template context. Add a field in a migration and it appears.
- Core decides through the descriptor flags: hidden when `visibility` is `closed`/`hidden`
  (any closed or hidden Visibility option in PW), `viewable: false` or `showIf` doesn't match;
  read-only when `editable: false` (no edit access, locked, read-only kind). Create forms take
  field access from `/api/auth/me/`.
- Edit saves only the changed fields (PATCH); create sends the filled-in fields (POST); files
  and images upload right away (after the page exists). 422s land on the fields.
- Kinds: text, textarea, richtext (as HTML text), email, url, integer, float, decimal,
  checkbox, datetime, options, page (select or checkboxes), file, image. Others (repeater,
  multi-language…) link to the System panel. To support another kind, extend
  `field-rules.ts` and `page-field-control.tsx`; that's the only reason to change page-form.

### custom-form: hand-built forms

React Hook Form + zod + shadcn `Field`, with the repetition taken out:

```tsx
const form = useForm<Values>({ resolver: zodResolver(schema), defaultValues })
const save = useFormMutation({
  form, mutationFn: saveThing, invalidates: [thingKeys.all],
  fieldMap: { core_field_name: "formName" },          // 422 errors → form fields
  successMessage: "Thing saved", errorMessage: "Couldn't save the thing", onSuccess: close,
})
<FormDialog open={open} onOpenChange={setOpen} title="Edit thing" submitLabel="Save thing"
  pending={save.isPending} onSubmit={form.handleSubmit((v) => save.mutate(v))}>
  <FormInput control={form.control} name="title" label="Title" required />
  <FormTextarea control={form.control} name="notes" label="Notes" />
  <FormSelect control={form.control} name="status" label="Status" options={statusOptions} />
  <FormSwitch control={form.control} name="published" label="Published" />
</FormDialog>
```

- Parts: `FormInput`, `FormTextarea`, `FormSelect`, `FormSwitch`, `FormCheckbox`,
  `FormDialog`, `useFormMutation`. For a form on a page, use the field parts inside a
  `<form>` + `FieldGroup` (in a `Card`) and the same `useFormMutation`.
- The zod schema (in the feature's `api.ts`) validates; `required` on a part only shows the
  mark. Mirror Core's limits; Core validates again.
- Add a part to custom-form only when a second form needs it; keep it generic.

## OAuth consent

`routes/oauth/consent.tsx` (`/oauth/consent?request=`): Core's Oauth module sends people here
to allow or deny an AI app connecting to the system MCP server (`/api/mcp/`) as them. Any signed-in user can
open it (no app permission); Core checks the server's permission before issuing a code.
**Connected apps** in the user menu (`components/connected-apps-dialog.tsx`, copied in both
apps) lists and disconnects them.

## Who can open the app

Only users with `office-use` (role `office-user`), whatever else they may do; superusers always.
`routes/_app.tsx` sends others to `routes/no-access.tsx` (links to the apps they can use, Log
out). Core decides the rest (see `site/modules/Framework/AGENTS.md` → Using the apps).

## Rules

- Compose screens from shadcn components with semantic tokens (`bg-primary`,
  `text-muted-foreground`). No raw colors, no per-screen restyling, no `space-y-*`; follow the
  `shadcn` skill rules. Base UI uses `render={<Link … />}` (not `asChild`) and
  `nativeButton={false}` when a `Button` renders a link.
- Add components with the CLI, inside DDEV: `ddev office shadcn add <name>`.
- List state (page, search, sort) lives in the URL with a zod `validateSearch` schema and
  `stripSearchParams(defaults)`; tables are server-side (`manualSorting`, JsonApi `sort`/`start`/`limit`).
- Every route under `_app/` sets `staticData: { title }` for the breadcrumb. Sidebar entries
  live in `src/data/sidebar.json`, user menu entries in `src/data/user-menu.json`.
- The sidebar header is an app switcher (`src/data/apps.json`): Office, the PWA, the CMS
  (Core's `CMS_URL`, users with a CMS role) and the System panel. Each entry shows only when
  Core returns its link.
- Links to the ProcessWire admin and the PWA come from Core (`GET /api/framework/office/` → `links`;
  the PWA's from the Framework module, `APP_URL` in .env), never hard-coded.
- Copy follows DESIGN.md → Writing: sentence case, buttons say the action, toasts repeat it.
- Before finishing: `ddev office typecheck` and `ddev office lint` pass.

## Commands (run in DDEV, Node is not needed on the host)

```bash
# dev server starts with `ddev start`: https://office.pw.ddev.site (proxies /api/ to Core)
ddev logs -s web            # dev server output; `ddev restart` after changing vite.config.ts
ddev office build           # production build → office/dist/
ddev office typecheck
ddev office lint
ddev office shadcn add <c>  # shadcn CLI (add, docs, search, info)
ddev office npm i <pkg>     # any npm command
```
