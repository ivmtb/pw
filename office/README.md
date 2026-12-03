# Office

The admin dashboard for P3: a React app where staff manage the business's records. It runs on
its own subdomain (`office.example.com`) and talks to Core (`core.example.com`) through the
REST API with the user's ProcessWire login.

Included as a starting point:

- Login with a ProcessWire user (email or user name + password), logout
- Sidebar navigation (collapses to icons, sheet on mobile) and breadcrumb header
- User menu: Profile, Settings, System panel (ProcessWire admin), light/dark mode, Log out.
  Settings and System panel appear only for users Core allows to use them.
- Settings: the home page's fields (site name, logo…) as a form generated from the template,
  with image and file uploads. Fields closed or hidden in ProcessWire's Visibility setting
  don't appear; locked fields are read-only.
- Dashboard with figures and recently changed records
- **Blueprint items**: a complete example feature for the demo records of the Blueprint
  module: searchable, sortable, paginated table; New and Edit pages with the admin's form;
  a quick-edit dialog (custom form); delete with confirmation

Stack: React, Vite, TypeScript, TanStack Router, TanStack Query, TanStack Table, Zod,
React Hook Form, shadcn/ui (Base UI). Look and feel: [DESIGN.md](../DESIGN.md).

## Development

Everything runs inside DDEV, so you don't need Node on your machine.

```bash
ddev start             # also starts the Office dev server (installs packages on first run)
```

Open <https://office.pw.ddev.site> and log in with your ProcessWire email or user name.
The dev server forwards `/api/` to Core, so no CORS setup is needed locally.
It runs as a DDEV daemon (`.ddev/config.office.yaml`): see its output with `ddev logs -s web`,
and run `ddev restart` after changing `vite.config.ts`.

Other commands: `ddev office build`, `ddev office typecheck`, `ddev office lint`,
`ddev office shadcn add <component>`, `ddev office npm <args>`.

## Production

1. Build with Core's address. Put it in `office/.env.production.local` (not committed) or
   in the CI environment, then build:

   ```bash
   echo "VITE_API_URL=https://core.example.com" > office/.env.production.local
   ddev office build
   ```

   Serve `office/dist/` as static files on `office.example.com`, with every unknown path
   falling back to `index.html` (the app does its own routing).

2. In Core, **Modules → Auth**: add `https://office.example.com` to **Allowed Origins** and
   turn on **Allow Credentials**. Core must run on HTTPS (login cookies are
   `SameSite=None; Secure`).

## Adding a screen

Each feature gets its own folder in `src/features/` (for example `features/invoices/`) with
its API calls, table columns and its own forms; the screens themselves are short files in
`src/routes/`. Core comes first: the module with its templates and access rules, then Office.

Forms come in two kinds:

- **Same as the ProcessWire admin**: `PageForm` builds the form from the template, so adding
  a field in Core adds it in Office. Used by Settings and the Blueprint item's New and Edit pages.
- **Custom**: hand-built for a specific job (like the Blueprint quick edit), from the parts in
  `components/custom-form`.

Details: `AGENTS.md` in this folder and the `office-app` skill.
