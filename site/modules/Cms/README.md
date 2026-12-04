# CMS

A multisite headless CMS on top of P3 Core. Each website is a page in the tree with its
pages, collections (products, blog, team…) and menus underneath. Editors work in the CMS app
(`cms/`); websites (Astro or any other front end) read their content from a public API.

## Install

Modules → Refresh → Install **CMS**. It creates the website templates, the settings fields,
the `website-admin` and `website-editor` roles and a **Websites** field on users.

## Adding a website

1. Add a page with the **Website** template under the home page, e.g. `acme`. Fill in its
   settings: logo, description, the languages it uses and the templates offered for new
   pages (checkboxes; none checked = all). The lists of languages and templates update
   themselves when languages or `website_*` templates are added or removed.
2. Under it add a **Website pages** page named `pages`. Its child named `home` is the home
   page (`/`).
3. Add collections (**Website collection**): pick the item template, set the columns shown
   in the CMS list and the default sort.
4. Add menus (**Website menu**) with menu items that link to a page or a URL. Nest items for
   submenus.
5. Give users the `website-admin` or `website-editor` role and tick their websites in the
   **Websites** field. Admins can also edit the website's settings; editors edit pages, items
   and menus.

Removing a website: delete its page.

## Page and item templates

Templates for pages and collection items are made in the ProcessWire admin, not in code:

- The name starts with `website_` (e.g. `website_basic`, `website_landing`, `website_product`).
- Use any fields; they are shared by the whole site.
- On the **Access** tab: turn access on, give **guest** view, **website-admin** and
  **website-editor** view, edit and create (and "add children" if the template has children).
  Without guest view, the public API won't return its pages.

To copy templates and fields to another environment, use Setup → Templates → Export/Import
and Setup → Fields → Export/Import.

## Public API

For website front ends, no login. Installing the module adds `/api/cms/websites/` to the
Auth module's **Public paths**, so it stays public even when Auth requires a login for
ApiRouter:

```
GET /api/cms/websites/acme/                          settings, languages, collections, menus
GET /api/cms/websites/acme/pages/                    every page with its URL (routes, sitemap)
GET /api/cms/websites/acme/pages/?path=/about/       one page
GET /api/cms/websites/acme/collections/products/     items (?limit, ?start, ?sort, ?q, ?category=…)
GET /api/cms/websites/acme/collections/products/chair/
GET /api/cms/websites/acme/menus/main/
```

Add `?lang=es` for another language. Full reference: `/api/openapi/ui/` and `AGENTS.md`.
