# P3 Design

Visual direction shared by **Office** (`office/`) and **PWA** (`pwa/`). Decided once, applied
through the shadcn theme (CSS variables in each app's `src/index.css`). Change this file only
when asked to rework the design, then update both themes to match.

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

- Sidebar (collapsible to icons; sheet on mobile): app name at top, navigation groups,
  user menu at the bottom (profile, settings, system panel, log out).
- Main area: sticky header with sidebar toggle and breadcrumb, then the page: title and
  primary action on one row, content below. Left-aligned throughout.
- PWA uses the same tokens with a mobile-first single column and bottom navigation instead
  of the sidebar.

## Motion

Only component defaults (menus, dialogs, sheets, toasts) answering a user action. No
entrance animations on pages or cards. Respect `prefers-reduced-motion`.

Toasts appear at the **top center**, above drawers and dialogs, slide in from the top and are
swiped up (or sideways) to dismiss.

## Writing

Plain verbs, sentence case. Buttons say what happens ("Save item", "Delete item"), and the
toast repeats it ("Item saved"). Errors say what went wrong and what to do. Empty states
invite the next action ("No items yet. Add the first one.").
