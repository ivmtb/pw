# CMS

The website editor for P3: edit the pages, collections (products, blog posts…) and menus of
every website managed by Core's `Cms` module.

- **Websites:** switch between them in the top-left menu. You see the websites you were given
  access to (a website-admin or website-editor role and the website ticked on your user).
- **Pages:** the website's page tree. Add pages under any page, choosing one of the
  website's page templates. The page named "home" is the home page.
- **Collections:** one table per collection, with the columns and order set on the collection.
- **Menus:** menu items that link to a page or another address; items can have submenus.
- **Website settings** (website admins): name, logo and description. Languages and page
  templates are set in the ProcessWire admin.

Forms show the template's fields exactly as set up in ProcessWire, including repeaters,
images, files, field groups and translations.

## Development

Node runs in DDEV. The dev server starts with `ddev start` at https://cms.pw.ddev.site and
sends `/api/` to Core.

```bash
ddev cms typecheck
ddev cms lint
ddev cms build
```

See `AGENTS.md` for the structure and conventions.
