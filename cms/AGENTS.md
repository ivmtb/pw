# CMS

The website editor (`cms.example.com`): a React single-page app for the websites of Core's
`Cms` module (`site/modules/Cms/AGENTS.md`). Users switch between the websites they manage
in the sidebar header and edit each website's pages, collection items and menus, and (website
admins) its settings. Same stack and conventions as Office (`office/AGENTS.md`); this file
lists what differs. Workflows: the `cms-app` skill (`.agents/skills/cms-app/`).

## Office vs CMS

Office shows nothing from ProcessWire automatically. The CMS is the opposite: its screens
are **generated from Core**:

- The sidebar lists the current website's pages, collections and menus from
  `GET /api/cms/me/websites/`. A collection or menu added in Core appears on the next load;
  there is no `sidebar.json`.
- Every form is the template's own fields (`?schema=1`), rendered by `components/page-editor`
  with one component per ProcessWire field kind (`components/fields`).
- Collection tables use the collection's `list_columns` and `list_sort` settings.

Don't add per-website or per-template screens or fields in code: a website's structure is
its `website_*` templates in Core.

## Structure

```
cms/src/
├── main.tsx, index.css           as Office (providers, 401 → /login, theme)
├── data/user-menu.json           user menu (Website settings, theme, log out) + index.ts
├── data/apps.json                other apps at the top of the website dropdown (System panel, Office)
├── lib/
│   ├── api.ts, auth.ts, format.ts, utils.ts   copied from Office, keep in sync
│   ├── pw.ts                     JsonApi: pages, children, schemas (`?translations=1`), uploads, languages
│   ├── cms.ts                    GET /api/cms/me/websites/: websitesQueryOptions, useWebsite()
│   ├── framework.ts              GET /api/framework/office/: System panel and Office links, accent color
│   ├── accent.ts                 project accent color (Core's theme.accent → --brand, DESIGN.md)
│   └── icons.ts                  icons data files may name
├── components/
│   ├── fields/                   ONE COMPONENT PER FIELD KIND (see below)
│   ├── page-editor/              PageEditor: any page's form (edit or create)
│   ├── website-switcher.tsx      sidebar header: other apps (apps.json), then the websites to switch to
│   ├── app-sidebar.tsx           Pages, Collections, Menus (from Core)
│   ├── nav-user.tsx              user menu: Website settings (admins), theme, log out
│   ├── sortable-tree.tsx         drag-and-drop tree (pages, menus) + tree-move.ts (save) + move-menu.tsx
│   ├── page-sidebar.tsx          edit screen layout (EditLayout) and right column (PageSidebar)
│   ├── page-status.tsx           Published / Hidden switches (saved right away)
│   ├── delete-page-dialog.tsx    confirm + trash (pages, items, menu items)
│   ├── data-table.tsx, app-header.tsx, header-actions.tsx, page-header.tsx, nav-user.tsx,
│   │   custom-form/, ui/         as Office
├── features/
│   ├── pages/                    page tree, New page menu (templates), Quick edit, settings form (name, parent, template), website URLs
│   ├── collections/              item list query (URL state), table columns from settings, item name form
│   └── menus/                    menu tree, add/edit items in a dialog
└── routes/
    ├── login.tsx, _app.tsx       auth guard, loads websites and languages
    └── _app/
        ├── index.tsx             opens the last (or first) website
        └── $site/                one website (404 for names the user can't edit)
            ├── pages/            index (tree), $id (edit), new (?parent=&template=, template switchable above the form)
            ├── collections/$collection/   index (table), $id, new
            ├── menus/$menu.tsx   menu tree
            └── settings.tsx      the website page (website admins); languages and page templates only in the PW admin
```

Routes with dynamic names set the breadcrumb by returning `{ crumb }` from their loader
(static ones use `staticData.title`, as in Office).

## Fields: one component per kind

`components/fields/field-control.tsx` maps each JsonApi kind (see "Field values" in
`site/modules/JsonApi/AGENTS.md`) to a component:

| Kind | Component | Notes |
|---|---|---|
| `text`, `email`, `url`, `selector`, `module` | `TextField` | |
| `textarea` | `TextareaField` | |
| `richtext` | `RichTextField` | contentEditable + toolbar (bold, italic, headings, lists, links), HTML source view; pastes plain text; loads HTML through the Sanitizer API where available |
| `integer`, `float`, `decimal` | `NumberField` | decimals stay strings |
| `checkbox` / `toggle` | `CheckboxField` / `ToggleField` | |
| `datetime` | `DatetimeField` | date, or date and time when the field has a time format |
| `options` | `OptionsField` | checkboxes (multiple), radios, or select |
| `page` | `PageRefField` | choices from `/api/pw/fields/{name}/options/` |
| `file`, `image` | `FileField` | upload/remove right away (also inside repeater items and FieldsetPages); descriptions saved with the form |
| `repeater` | `RepeaterField` | collapsible items, add/remove/reorder, any sub-field kind (nested repeaters too) |
| `fieldsetPage` | `FieldsetPageField` | its fields in a group |
| `pageTable`, `comments` | read-only lists | JsonApi doesn't write them |
| anything else | `UnknownField` | read-only |

- **Layout:** `FieldList` renders a field set with its layout: column widths, fieldsets
  (`fieldsetOpen … _END`) as groups, consecutive tabs (`tabOpen`) as tabs, `showIf` live.
- **Multi-language:** values are read with `?translations=1` (`{ default, es }`); text,
  textarea, rich text and file descriptions show one tab per **website** language
  (`website.languages`), and other languages keep their values.
- **Values** stay in JsonApi's read format; `toWriteValue()` (rules.ts) converts them for the
  write (files → `{ basename, description }`, references → ids, repeaters → `{ id?, fields }`).
- **Errors:** Core's 422 keys (`gallery.0.caption`) are paths; each component shows
  `ctx.errors[path]`.
- **A new kind** (a custom fieldtype with its own JsonApi kind): add a component in
  `components/fields/` taking `FieldProps`, register it in `fieldComponents`. That's the only
  reason to change the field components.

## Trees: pages and menus

`SortableTree` shows a whole tree (loaded at once with `descendantsQueryOptions`, JsonApi
`ancestor=`), always expanded. **Pages** use it without sorting (`canSort={false}`): a page
moves with Quick edit or the sidebar's Parent. **Menus** sort: rows are dragged by their handle above, below or into another
row (`canNest`); the same moves are in each row's **Move** submenu (`MoveMenu`) for keyboard
and screen reader users, announced in a live region. `useTreeMove(queryKey)` shows the new
order at once and saves it with `PATCH { parent?, position }` (JsonApi `position`: place among
the siblings), reloading the tree if Core refuses. Built after Modern Web Guidance's
drag-and-drop guide (pointer capture on a handle, drop marker, auto-scroll, Escape cancels).

Row menus use `className="w-auto min-w-52"` on `DropdownMenuContent`: the default width is
the trigger's, too narrow for an icon button.

## Edit screens

Pages and collection items: `<EditLayout sidebar={<PageSidebar … />}>` with the
`PageEditor` on the left and, on the right, status switches (published, hidden), URL,
template, dates with authors (JsonApi `createdBy`/`modifiedBy`), ID and Delete, plus a
Settings card: for pages `PageSettingsForm` (name, parent, template), for items
`ItemNameForm` (name). The same `PageSettingsForm` (with title and status) is the page
tree's Quick edit. The home page (house icon, always first in the tree) can't be renamed,
moved, unpublished or deleted **in the CMS**: the app locks those controls (`isHomePage()`).
Core doesn't, so the ProcessWire admin keeps full control. Changing a template needs the `page-template` permission (both website roles have it),
asks first and names the fields whose content is lost.

## PageEditor

```tsx
<PageEditor page={page} languages={website.languages} title="Page" />                      // edit
<PageEditor create={{ template, parent }} languages={website.languages} title="Product"
  onSaved={(saved) => navigate(…)} onCancel={…} />                                           // create
<PageEditor … variant="plain" />                                                            // in a Sheet
```

`exclude={[…]}` leaves fields out (Website settings hides `website_languages` and
`page_templates`: they are set only in the ProcessWire admin). Edit saves changed fields
(PATCH), create the filled-in ones (POST); Ctrl/Cmd+S saves;
leaving with unsaved changes asks first. Pass the list queries to refresh as `invalidates`.

## OAuth consent

`routes/oauth/consent.tsx` (`/oauth/consent?request=`): Core's Oauth module sends people here
to allow or deny an AI app connecting to a website's MCP server as them. Any signed-in user can
open it (no app permission); Core checks the server's permission before issuing a code.
**Connected apps** in the user menu (`components/connected-apps-dialog.tsx`, copied in both
apps) lists and disconnects them.

## Who can open the app

Only users with `cms-use` (role `cms-user`), whatever else they may do; superusers always.
`routes/_app.tsx` sends others to `routes/no-access.tsx` (links to the apps they can use, Log
out). Core decides the rest (see `site/modules/Framework/AGENTS.md` → Using the apps).

## Rules

- Same stack, copy rules and checks as Office (`office/AGENTS.md` → Stack, Rules). Copied
  files (`lib/api.ts`, `lib/auth.ts`, `components/ui/`, `custom-form/`, `data-table.tsx`):
  fix a bug in both apps.
- All data through `lib/api.ts`: JsonApi for pages, `/api/cms/` for what JsonApi can't do
  (add endpoints to the Cms module's `api/`, never under `api/websites/`, which is public).
- Access comes from Core: `page.access` (edit, delete, addChildren, publish) and the website
  `role` (`admin` sees Website settings). Hiding is UX; Core enforces the same rules.
- Before finishing: `ddev cms typecheck` and `ddev cms lint` pass.

## Commands (run in DDEV)

```bash
# dev server starts with `ddev start`: https://cms.pw.ddev.site (proxies /api/ to Core)
ddev cms build              # production build → cms/dist/
ddev cms typecheck
ddev cms lint
ddev cms shadcn add <c>
ddev cms npm i <pkg>
```

Production: set `VITE_API_URL` to Core's URL at build time, add the CMS origin to Auth's
`corsOrigins` (with `corsCredentials`), and `CMS_URL` in Core's `.env` (Framework module).
