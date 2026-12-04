---
name: cms-app
description: Workflows for the CMS app (cms/), the React + Vite website editor on cms.example.com for the websites of Core's Cms module - website switcher, page tree, collection tables, menu trees, page and item editors built from ProcessWire schemas with one component per field kind (text, rich text, numbers, options, page references, files, images, repeaters, FieldsetPage, multi-language…). Same stack as Office (TanStack Router/Query/Table v9, Zod, React Hook Form, shadcn/ui on Base UI). Use when changing a CMS screen, the page editor or a field component, supporting a new field kind, the page tree, Quick edit, the edit sidebar, collection lists, menus (drag and drop), website settings, the website dropdown or user menu, the accent color, running or building the CMS, or debugging the CMS (login, 401/403/422, empty sidebar, a field that doesn't show or save, uploads in repeaters).
---

# CMS app workflows

## Source of truth

- `cms/AGENTS.md`: structure, field components, PageEditor, trees, edit screens, rules.
- `office/AGENTS.md` and the `office-app` skill: the shared stack and conventions (features,
  custom forms, data files, data grids, copy). The CMS follows them except where
  `cms/AGENTS.md` says otherwise.
- `site/modules/Cms/AGENTS.md` and the `processwire-cms` skill: Core side (websites, access,
  `/api/cms/`). `site/modules/JsonApi/AGENTS.md`: values, schemas, writes, `position`, uploads.
- `DESIGN.md`: visual direction, including the project accent color.
- Skills: `shadcn`, `modern-web-guidance` (platform details, e.g. drag and drop, rich text).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## The rules

- **Screens come from Core, not from code.** The sidebar lists the website's pages,
  collections and menus from `GET /api/cms/me/websites/`; forms are the template's fields
  (`?schema=1`). Never add a screen, field or column for one project's website or template.
- **One component per field kind** in `src/components/fields/`, registered in
  `fieldComponents`. Values stay in JsonApi's read format; `toWriteValue()` converts them.
- **Core decides access**: `page.access` flags and the website `role`. The CMS only adds UX
  limits (home page name/parent/published/delete locked, admin-only settings hidden).
- **Shared with Office by copy**: `lib/api.ts`, `lib/auth.ts`, `components/ui/`,
  `custom-form/`, `data-table.tsx`, `index.css` theme. Fix a bug in both apps.
- Before finishing: `ddev cms typecheck` and `ddev cms lint` pass.

---

## 1. Run, check, build

```bash
# dev server starts with `ddev start`: https://cms.pw.ddev.site, /api/ proxied to https://pw.ddev.site
ddev logs -s web          # dev server output; `ddev restart` after changing vite.config.ts or .ddev/
ddev cms typecheck && ddev cms lint
ddev cms build            # cms/dist/, VITE_API_URL set to Core for production
ddev cms shadcn add <c>   # components; ddev cms npm i <pkg> (check the stack first)
```

Log in with a user that has `website-admin`/`website-editor` and the website in **Websites**
(or a superuser). No website in the list → see `processwire-cms` → Debug.

## 2. Support a new field kind

A custom fieldtype gets its own JsonApi kind (`processwire-json-api` skill, workflow 2). Then:

1. `src/components/fields/{kind}-field.tsx`: a component taking `FieldProps`
   (`field`, `value`, `onChange`, `editable`, `path`, `ctx`). Wrap it in `FieldShell` (label,
   description, notes, `ctx.errors[path]`), use `fieldId(path)` for the control's id.
2. Register it in `fieldComponents` (`field-control.tsx`).
3. If the read format can't be sent back, add a case to `toWriteValue()` (`rules.ts`); if it
   has an empty value other than null, to `emptyValue()`.
4. Multi-language text: wrap the control in `MultiLanguage`. Files saved right away: call
   `onChange(value, { committed: true })` so the editor doesn't count it as unsaved.

Unknown kinds render read-only (`UnknownField`), never crash the form.

## 3. Change the page editor

`components/page-editor/page-editor.tsx` renders any page (edit or create) with `FieldList`
(layout: column widths, fieldsets, tabs, `showIf`). Keep it generic:
- Options are props, not per-screen branches: `exclude` (fields managed only in the admin),
  `variant` (`card`/`plain`), `invalidates`, `onSaved`, `onCancel`.
- Saves only changed fields; 422 errors are paths (`gallery.0.caption`) shown by the field.

## 4. Pages, collections, menus

- **Page tree** (`features/pages/page-tree.tsx`): `SortableTree` without sorting
  (`canSort={false}`), always expanded, home page first (house icon). Row menu: Quick edit and
  Delete only. New page: `NewPageButton` (template dropdown) → `/$site/pages/new?template=`.
- **Page settings** (`PageSettingsForm`): title (Quick edit), name (slug), parent, template
  (asks before dropping fields; needs `page-template`), published/hidden. The home page's
  name, parent, published and delete are locked by `isHomePage()`.
- **Edit screens**: `<EditLayout sidebar={<PageSidebar … />}>`: Status, Details (ID in the
  header, dates with authors), Settings card, Delete under the cards.
- **Collections**: table from `collection.columns` and `collection.sort`, URL state
  (`page`, `q`, `sort`); items have `ItemNameForm` (slug) in the sidebar.
- **Menus**: `SortableTree` with drag and drop (`useTreeMove` → JsonApi `PATCH { parent?,
  position }`), keyboard moves in the row's Move submenu, add/edit in `MenuItemDialog`.
- Row menus: `DropdownMenuContent className="w-auto min-w-52"` (the default width is the
  trigger's).

## 5. Website dropdown, user menu, settings

- Website dropdown (`website-switcher.tsx`): other apps from `src/data/apps.json` (System
  panel, Office; links from `GET /api/framework/office/`), then the websites (hidden ones
  labelled, superusers only).
- User menu: `src/data/user-menu.json` (Website settings for admins, theme, log out).
- Website settings (`routes/_app/$site/settings.tsx`): the website page in `PageEditor` with
  `exclude={ADMIN_ONLY_FIELDS}` (languages, page templates: ProcessWire admin only).

## 6. Accent color

The project accent comes from Core (home page `accent_color` → `theme.accent`), applied as
`--brand` by `lib/accent.ts`; `index.css` derives every accent token. Never hard-code the
green or a shade in a component; use `bg-primary`, `ring`, `text-primary`.

## 7. Debug

| Symptom | Check |
|---|---|
| Empty sidebar / "No websites to edit" | `GET /api/cms/me/websites/` as that user (role, Websites field, website published) |
| A field missing in a form | Field Visibility (closed/hidden), field access (`viewable`), `showIf`, `exclude` on that screen |
| A field read-only | `editable: false` in `?schema=1` (page/field access, locked); parent repeater not editable |
| Save fails with 422 | The toast and the field show Core's message; nested paths (`slides.1.title`) point into repeaters |
| Can't upload into a repeater item | The item must be saved first (it needs an `id`); JsonApi uploads to the item's id |
| "Couldn't move it there" (menus) | Sort access (`page-sort`), the target accepts the template, parent sorted manually |
| Page tree / lists 500 | Core's `site/assets/logs/errors.txt` (JsonApi logs the exception) |
| Colors stay green | `theme.accent` in `/api/framework/office/`; a valid `#rrggbb`; reload (cached in localStorage) |
