# P3 Design

Visual direction shared by every P3 front end: **Office** (`office/`), **PWA** (`pwa/`) and
**CMS** (`cms/`). Decided once for all projects built on P3, applied through the shadcn theme
(CSS variables in each app's `src/index.css`, kept identical). A project changes only its
**accent color** (see below), never the layout or the other tokens. Change this file only when
asked to rework the design, then update every app's theme to match.

## Subject

Back-office software for small businesses: CRM/ERP records, lists, forms and approvals.
People use it for hours a day to find, compare and change records, so it is calm, dense and
legible, with numbers that line up.

## Direction: "ledger"

Ink on cool paper with one bookkeeping green. The only bold move is the **ink sidebar**: a
deep navy navigation column in both light and dark mode, with the active item marked in
ledger green. Everything in the main area stays quiet: white surfaces, thin borders, no
gradients, no decorative shadows.

## Color

| Token | Light | Dark | Use |
|---|---|---|---|
| Paper (`--background`) | `#F6F7F9` | `#121826` | App background behind cards |
| Surface (`--card`, `--popover`) | `#FFFFFF` | `#182032` | Cards, tables, menus, dialogs |
| Ink (`--foreground`) | `#172033` | `#EEF0F4` | Text |
| Graphite (`--muted-foreground`) | `#5B6476` | `#9AA3B5` | Secondary text, labels |
| Rule (`--border`, `--input`) | `#DDE1E8` | white 9% / 14% | Borders, dividers |
| Ledger green (`--primary`) | `#0E6B57` | `#3FBF9B` | Primary actions, focus ring, active nav |
| Ink sidebar (`--sidebar`) | `#131B2C` | `#0D1320` | Navigation column (both modes) |
| Amber (`--chart-2`) | `#C7861A` | `#E0A43A` | Second data series, attention |
| Brick (`--destructive`) | `#B4362B` | `#E5685C` | Delete, errors |

Use semantic tokens only (`bg-primary`, `text-muted-foreground`); never raw colors in screens.

### Accent color

Ledger green is the **default** accent. Each project can set its own in ProcessWire: the home
page's **Accent color** field (`accent_color`, a hex code like `#1D4ED8`, editable in Office's
Settings). Everything else stays the same in every project: layout, ink sidebar, type, neutrals,
amber and brick.

- Core serves it as `theme.accent` (`GET /api/framework/office/`); each app sets it as `--brand`
  on `<html>` (`src/lib/accent.ts`, cached in localStorage so pages don't flash the default).
- `index.css` derives every accent token from `--brand` with relative colors: the color itself
  for `--primary`, `--ring` and `--chart-1` in light mode; a lighter version (lightness ≥ 0.725)
  on the ink sidebar and in dark mode; white or ink text on it, whichever is readable; the pale
  hover tint (`--accent`) in its hue. Browsers without relative colors keep ledger green.
- Pick a medium or dark color (like the default): very light accents get ink text and lose
  contrast against white surfaces.
- Never hard-code the green or derive accent shades in components: use the tokens.
Status uses `Badge` variants: `default` (green) for done/published, `secondary` for neutral,
`outline` for draft/unpublished, `destructive` for errors.

## Type

- **Inter** (variable, `@fontsource-variable/inter`) for everything. Bundled with the app,
  never loaded from a CDN.
- Numbers in tables, stats and IDs use `tabular-nums` so columns align.
- Scale: 14px body and controls (shadcn vega default), 12px secondary text, 16px section
  titles, 20px page titles (`text-xl font-semibold tracking-tight`), 28px for a single key figure.
- Sentence case everywhere. No all-caps labels, no eyebrow text above headings.

## Shape and density

- shadcn style **`base-vega`** (Base UI primitives, classic sizing: 36px buttons and inputs,
  32px `sm`). Comfortable for long sessions; tables stay dense through row padding, not
  smaller controls.
- Icons: **Tabler** (`@tabler/icons-react`), outline style, sized by the components.
- Everything clickable shows a pointer cursor (base rule in `index.css`).
- Radius `0.5rem` base; cards `rounded-lg`, controls `rounded-md`. No pill buttons.
- Borders over shadows. Overlays (menus, dialogs) get the component default shadow only.
- Page padding 16px on mobile, 24px from `md`. Content max width is the window: back-office
  tables use the full width.

## Layout

```
┌────────────┬───────────────────────────────────────────┐
│ ▣ Site     │ ☰ │ Breadcrumb                            │  header 48px, border-b
│            ├───────────────────────────────────────────┤
│ ▌Dashboard │ Page title                     [Action]   │
│  Items     │                                           │
│            │ cards / table                             │
│            │                                           │
│ ◯ User   ⋮ │                                           │
└────────────┴───────────────────────────────────────────┘
```

- Sidebar (collapsible to icons; sheet on mobile): a switcher at the top, navigation groups,
  user menu at the bottom.
  - **Office:** the top is the site logo and name, a dropdown to the other apps (App, CMS,
    System panel). User menu: profile, settings, theme, log out.
  - **CMS:** the top is the current website, a dropdown with the other apps (System panel,
    Office) above the websites. The navigation lists the website's pages, collections and
    menus. User menu: website settings (admins), theme, log out.
  - Links to other apps open in a new tab (↗) and appear only when Core offers them.
- Main area: sticky header with sidebar toggle and breadcrumb, then the page: title and
  primary action on one row, content below. Left-aligned throughout.
- PWA uses the same tokens with a mobile-first single column and bottom navigation instead
  of the sidebar.

## Screen patterns

Use these before inventing a new arrangement, in every app (the CMS uses all of them; Office
adopts the edit sidebar when a record screen needs status and details).

- **List:** page title with the primary action, a search box (`max-w-sm`), then the table in a
  card with pagination in its footer. Row actions in a `⋯` menu at the end of the row.
- **Edit:** the form on the left (a card with Save in its footer), a **sidebar** on the
  right (`18rem`, sticky; below the form on small screens):
  - **Status** card: switches with a one-line explanation, saved right away.
  - **Details** card: the ID as a `secondary` badge in the card header; rows with the label on
    the left (muted) and the value on the right, no dividers; dates show the person below them
    (user icon, muted, no "by" label).
  - **Settings** card when the record has its own settings (name/slug, parent, template).
  - **Delete** as a ghost button in the destructive color, under the cards, not inside them.
- **Trees** (pages, menus): one bordered list, rows indented `1.5rem` per level, always
  expanded. Sortable trees have a grip handle at the start of each row; while dragging, the row
  lifts and a primary-colored line (or an outlined row) shows where it lands. The same moves
  are in the row menu (Move). Non-sortable trees have no handle.
- **Menus and dialogs:** row menus are at least `13rem` wide (`w-auto min-w-52`), never the
  width of their icon trigger. Short forms (quick edit, a menu item) open in a **dialog**;
  deleting asks in an alert dialog that names the thing and what happens.
- **Status badges** as in Color: `default` published/done, `outline` unpublished/draft,
  `secondary` neutral facts (hidden, external, a count or ID).

## Motion

Only component defaults (menus, dialogs, sheets, toasts) answering a user action, plus the
lifted row while dragging in a tree. No entrance animations on pages or cards. Respect
`prefers-reduced-motion`.

Toasts appear at the **top center**, above drawers and dialogs, slide in from the top and are
swiped up (or sideways) to dismiss.

## Writing

Plain verbs, sentence case. Buttons say what happens ("Save item", "Delete item"), and the
toast repeats it ("Item saved"). Errors say what went wrong and what to do. Empty states
invite the next action ("No items yet. Add the first one.").
