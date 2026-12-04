---
name: office-app
description: Workflows for the Office admin dashboard (office/), the React + Vite app on office.example.com that manages Core's records through the REST API. Stack - React, Vite, TypeScript, TanStack Router, TanStack Query, TanStack Table v9, Zod, React Hook Form, shadcn/ui on Base UI, Zustand only if truly needed. Conventions - one folder per feature (src/features/{name}/), forms from ProcessWire schemas with components/page-form, hand-built forms from components/custom-form, configurable lists (navigation, menus, options) in JSON data files with zod schemas. Use when adding or changing an Office screen, feature, sidebar entry, form (admin-matching or custom), data grid, dashboard widget or user menu item, calling Core from Office (JsonApi, ApiRouter, Auth), editing sidebar.json, user-menu.json, apps.json or other data files, gating UI by roles/permissions, running or building Office, or debugging Office login, 401/403/422, CORS or proxy errors.
---

# Office app workflows

## Source of truth

- `office/AGENTS.md`: stack, structure, **Features** and **Forms** conventions, API client,
  rules. Read it first.
- `DESIGN.md` (repo root): visual direction, applied as the shadcn theme in `office/src/index.css`.
- `office/src/features/blueprint/` + `office/src/routes/_app/items/`: the reference feature
  (list, PageForm new/edit pages, custom quick-edit dialog, delete). Copy it; don't invent a
  new pattern.
- Core: `site/modules/Auth/AGENTS.md` (login, CSRF, `/api/auth/me/` access map),
  `site/modules/JsonApi/AGENTS.md` (page CRUD, query params, 422 errors).
- Skills: `shadcn` (component rules, Base UI), `modern-web-guidance` (platform details),
  `processwire-blueprint` / `processwire-migrations` / `processwire-api-router` (Core side).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## Stack (fixed)

React 19 · Vite · TypeScript · TanStack Router (file routes) · TanStack Query · TanStack Table
**v9** · Zod v4 · React Hook Form + `@hookform/resolvers/zod` · shadcn/ui style `base-vega`
(**Base UI**, not Radix) · Tabler icons · Inter (local) · Zustand only when global client state can't live in
the URL, Query cache or component state. Don't add libraries that overlap these.

Everything runs in DDEV (`ddev office …`); Node on the host is not needed.

---

## 1. Run, check, build

```bash
# dev server starts with `ddev start`: https://office.pw.ddev.site, /api/ proxied to https://pw.ddev.site
ddev logs -s web         # dev server output; `ddev restart` after changing vite.config.ts
ddev office typecheck && ddev office lint   # must pass before you finish
ddev office build        # office/dist/, needs VITE_API_URL for production (office/README.md)
```

Log in with a ProcessWire email or user name. For a throwaway test user use the
`processwire-auth` pattern (`zz-*` name, delete it afterwards, also delete pages it created).

## 2. Add a feature (a new kind of record)

Core first, then Office. Office never compensates for a missing Core rule. Every feature gets
one folder, `src/features/{feature}/` (kebab-case, named after the Core module or template).

1. **Core**: module from Blueprint (`processwire-blueprint`): templates, fields, role,
   template access in `afterData.php`. Check `GET /api/pw/pages/?template=X&fields=a,b`
   returns what the screen needs and `GET /api/auth/me/` shows the access you expect.
2. **`features/{feature}/api.ts`** (copy `features/blueprint/api.ts`), the feature's only
   door to Core:
   - `TEMPLATE` constant, `{name}Schema = pageSchema(z.object({ field: … }))`, the list schema.
   - `{name}SearchSchema` (page, q, sort with `.default().catch()`) + `{name}SearchDefaults`.
   - `{feature}Keys` (`[feature, entity, …]`), `queryOptions` for list/stats/container page.
   - For custom forms: a form schema and `update…/trash…` mapping form values to JsonApi
     bodies (`title`, `published`, `fields: { core_field_name: value }`).
3. **`columns.tsx`**: `columnHelper<Row>()` from `components/data-table`; sortable column ids
   must be JsonApi sort keys (`title`, `created`, `modified` or a field name). The title links
   to the record page; the actions menu shows Edit/Quick edit/Delete from `row.original.access`.
4. **Routes** in a folder `src/routes/_app/{feature}/` (copy `routes/_app/items/`):
   - `route.tsx`: `staticData: { title }` (breadcrumb), `component: Outlet`.
   - `index.tsx`: the list. `validateSearch`, `search.middlewares: [stripSearchParams(defaults)]`,
     `loaderDeps` + `loader` prefetching, `useTable` with `manualSorting` and URL-driven sorting.
   - `new.tsx` and `$id.tsx`: `<PageForm create>` / `<PageForm page>` (workflow 3a), with
     `invalidates={[{feature}Keys.all]}`.
5. **Custom forms and confirmations** go in the feature folder (`{thing}-dialog.tsx`), built
   from `components/custom-form` (workflow 3b). Copy `item-form-dialog.tsx`,
   `delete-item-dialog.tsx`.
6. **Sidebar**: add `{ "title", "to", "icon", "access": { "template", "action": "view" } }` to
   a group in `src/data/sidebar.json` (workflow 7b for icons).
7. Optional dashboard card: a `…StatsQueryOptions` (JsonApi `total` with `limit=1`) rendered
   in `routes/_app/index.tsx`, behind `can(me, TEMPLATE, "view")`. If it needs real
   aggregation, add an ApiRouter endpoint in the Core module instead of many requests.
8. `ddev office typecheck && ddev office lint`, then click through as a user with the role:
   list, search, sort, paging, create, edit, validation error, delete (or its absence).

Features never import from each other. When two features need the same thing, move it to
`components/` or `lib/`.

A record screen that should show notes and events puts `<ActivityDrawer pageId={page.id} />`
from `features/page-activity-log/` in the top bar with `<HeaderActions>` (`processwire-page-activity-log` skill).
Drawers that float use `<SheetContent variant="floating">`.

## 3. Forms

First question: **should this form match the ProcessWire admin's form for the template?**
Yes → page-form (3a). No (own fields, layout, steps, actions) → a custom form (3b).

### 3a. page-form: forms from ProcessWire schemas

```tsx
const { data: page } = useSuspenseQuery(pageWithSchemaQueryOptions(id))             // edit
<PageForm page={page} title="Item" invalidates={[itemKeys.all]} />

const { data: template } = useSuspenseQuery(templateSchemaQueryOptions(TEMPLATE))  // create
<PageForm create={{ template, parent }} title="Item" onCancel={back}
  onSaved={(saved) => navigate({ to: "/items/$id", params: { id: saved.id } })} />

<PageForm page={page} title="Item" variant="plain" onCancel={close} onSaved={close} />  // in a Dialog/Sheet
```

- To add or change a field, change the template in a migration; the form follows. To hide
  or lock it, set the field's Visibility in the template context (closed/hidden → not shown,
  locked → read-only). Labels, descriptions, widths, limits: template context.
- Keep page-form to its one purpose. The only reason to change it is a new field kind: map
  it in `field-rules.ts` (`EDITABLE_KINDS`, `toFormValue`, `fromFormValue`, `buildFormSchema`)
  and render it in `page-field-control.tsx`. Screen-specific needs mean a custom form.
- Settings (`routes/_app/settings.tsx`) is the home page with `<PageForm page>`.

### 3b. Custom forms: components/custom-form

```tsx
const form = useForm<Values>({ resolver: zodResolver(thingFormSchema), defaultValues })
const save = useFormMutation({
  form, mutationFn: saveThing, invalidates: [thingKeys.all],
  fieldMap: { core_field_name: "formName" },
  successMessage: "Thing saved", errorMessage: "Couldn't save the thing", onSuccess: close,
})
<FormDialog open={open} onOpenChange={setOpen} title="Edit thing" submitLabel="Save thing"
  pending={save.isPending} onSubmit={form.handleSubmit((v) => save.mutate(v))}>
  <FormInput control={form.control} name="title" label="Title" required autoFocus />
  <FormSwitch control={form.control} name="published" label="Published" disabled={!canPublish} />
</FormDialog>
```

- The form lives in the feature folder; its zod schema in the feature's `api.ts`. Mirror
  Core's limits; Core validates again (422s land on the fields through `useFormMutation`).
- Parts: `FormInput`, `FormTextarea`, `FormSelect`, `FormSwitch`, `FormCheckbox`,
  `FormDialog`, `useFormMutation`. A form on a page: the parts inside
  `<form noValidate>` + `FieldGroup` in a `Card`, submit with the same `useFormMutation`.
- Fields the user may not change (e.g. `published` without `access.publish`): `disabled` and
  leave the value out of the request.
- Buttons say the action ("Save item"), toasts repeat it ("Item saved").
- Add a part to `custom-form` only when a second form needs it, and keep it generic.

## 4. Data grids (TanStack Table v9)

v9 API only: `useTable({ features: dataTableFeatures, columns, data, … })`, `table.FlexRender`,
`createColumnHelper<typeof features, Row>()` (wrapped as `columnHelper<Row>()`). Not v8
(`useReactTable`, `getCoreRowModel`, `flexRender` import). Bundled docs:
`office/node_modules/@tanstack/react-table/skills/`.

- Server-side: Core pages and sorts. The URL is the state; `columns` and the empty-data
  fallback are stable (module scope or `useMemo`).
- To add a table feature (row selection, column visibility), add it to `dataTableFeatures` in
  `components/data-table.tsx` so all grids share it, and render its UI in `DataTable`.
- **Bulk actions** (optional per grid, `office/AGENTS.md` → "Bulk actions"): the feature's
  `bulk-actions.ts` exports `BulkAction<Row>[]` (`appliesTo` from `row.access`, `confirm` for
  destructive ones, `run: (rows) => runEach(rows, fn)`); the route adds `selectColumn<Row>()`,
  `useRowSelection(search)`, `enableRowSelection` and `<BulkActionBar table actions invalidates />`.
  Copy `features/blueprint/bulk-actions.ts` and `routes/_app/items/index.tsx`.
- Loading: `isPending` → skeleton rows; refetch → `keepPreviousData` + dimmed table; empty →
  `Empty` with the next action; error → `Alert variant="destructive"`.

## 5. Gate UI by access

| Question | Use |
|---|---|
| May the user see/create this kind of record? | `can(me, "template", "view" \| "create" \| "edit" \| "delete")` |
| May they edit/delete/publish this record? | `page.access.edit` / `.delete` / `.publish` from JsonApi |
| Custom capability (`reports-view`)? | `hasPermission(me, "reports-view")`, permission created by a migration |
| Link into the ProcessWire admin? | Return it from a Core endpoint (pattern: `site/modules/Framework/api/office.get.php`) |

`me` comes from `useSuspenseQuery(meQueryOptions)` under `_app` (guaranteed signed in). Hiding is
UX only; Core enforces access. Never check role names in Office.

## 6. Call a custom Core endpoint

1. Write the endpoint in Core (`processwire-api-router`), with docblock and `_openapi.php`.
2. In the feature's `api.ts`: a zod schema for the response and
   `queryOptions({ queryKey, queryFn: () => api.get("/api/x/", schema, query) })`, or a
   mutation calling `api.post/patch/delete`. CSRF and cookies are handled by `lib/api.ts`.

## 7. UI changes

- Compose shadcn components (`shadcn` skill rules); add missing ones with
  `ddev office shadcn add <name>` and read the generated file (Base UI APIs: `render`, not `asChild`).
- Theme or look changes go to `DESIGN.md` first, then `src/index.css` tokens or component `cva`
  variants. Never restyle a single screen.
- New screens: `PageHeader` (title, description, primary action) then content in `Card`s.
  Tools that should stay reachable while scrolling (activity, print, export) go in the top
  bar with `<HeaderActions>` (`components/header-actions.tsx`), right of the breadcrumb.

## 7b. Data files (JSON)

Configurable lists live in JSON, parsed by zod on load (`office/AGENTS.md` → "Data files").
Only when it makes sense: lists people edit without touching logic.

- **Sidebar entry:** `src/data/sidebar.json`. **User menu entry:** `src/data/user-menu.json`
  (`link`, `external` with an `/api/framework/office/` link key, `theme`, `logout`). **App switcher
  entry** (sidebar header): `src/data/apps.json` (`app`: `office` = this app, `app` = PWA,
  `admin` = System panel; links from `/api/framework/office/`, hidden when null).
- **New icon in JSON:** import it in `src/lib/icons.ts` under its Tabler name
  (`"file-invoice": IconFileInvoice`), then use the name.
- **New app-wide file:** `src/data/{name}.json` + its zod schema and parsed export in
  `src/data/index.ts`; components import from `@/data`.
- **Feature file** (select options, widget labels): `features/{feature}/{name}.json`, parsed in
  the feature's `api.ts`, e.g. `export const statusOptions = optionsSchema.parse(statusJson)`
  → `<FormSelect options={statusOptions} />`.
- Not JSON: logic, form fields and columns, constants code branches on, one-off copy, and
  anything Core owns (records, settings, access come from the API).
- A bad entry throws on load (zod message names the path, e.g. `groups[1].items[0].icon`).

## 8. Debug

| Symptom | Check |
|---|---|
| Redirected to /login right after logging in | Cookie not stored: dev must use `https://pw.ddev.site:5173` (not localhost); production needs HTTPS and `sessionCookieSameSite = 'None'` |
| CORS error in production | Auth → Allowed Origins has the exact Office origin, Allow Credentials on; `VITE_API_URL` has no trailing path |
| 403 "Invalid or missing CSRF token" | Write sent without `lib/api.ts`, or the session changed; the client retries once with a fresh token |
| 403 on a write | Template access/permissions in Core (`GET /api/auth/me/`), not an Office bug |
| 422 | Read `errors` keys (Core field names). Custom form: add `fieldMap` entries in `useFormMutation` when form names differ |
| PageForm saved but a list shows old data | Pass the feature's root key: `invalidates={[thingKeys.all]}` |
| Zod error in console (`ZodError`) | Core response differs from the feature schema: compare with `curl …/api/pw/pages/{id}/?pretty=1` (list items have no `fields` unless requested) |
| Dev server unreachable | `ddev office` running? `.ddev/config.office.yaml` exposes 5173; after editing it, `ddev restart` |
| App fails to load with a ZodError naming a JSON path | A data file doesn't match its schema (unknown icon, missing label): fix the JSON or extend the schema |
| Route not found / stale types | The router plugin regenerates `src/routeTree.gen.ts` on dev/build; restart `ddev office` |
