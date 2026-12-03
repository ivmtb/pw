# JsonApi

JSON REST API for ProcessWire pages, templates and fields, built for headless front-ends
(React, Vue, Astro, Next.js, mobile apps). It reads and writes every core fieldtype,
including nested repeaters, fieldset pages, files and images, and enforces ProcessWire's own
access control on every page and field.

Authentication (login, sessions, API keys, CORS, CSRF) is handled by the **Auth** module.

The full reference (every endpoint, parameter and field format) is in [AGENTS.md](AGENTS.md).

---

## Features

- `GET /api/pw/` lists every endpoint, including the Auth endpoints and ApiRouter routes
- List, search, filter and paginate pages, including drafts for users who can edit them
- Create, update (partial), move, publish/unpublish, trash and delete pages
- Read and write all core field types, with one consistent JSON format for both
- Repeaters (nested), FieldsetPage, page references, options, files and images
- File and image uploads with the field's rules (extensions, max files, size, image dimensions)
- Image variations at sizes you configure, with absolute URLs
- Field schemas with template context (labels, required, showIf, column width, visibility, per-user editable) for building forms, alone or with a page (`?schema=1`)
- Selectable values for page reference fields, using the same rules as the admin
- One JSON shape for every page: `page.fields.category.fields.title` mirrors `$page->category->title`,
  `page.fields.gallery[0].fields.caption` mirrors `$page->gallery->first()->caption`
- Referenced pages expanded with their fields (`?depth=0-3`, cycle-safe)
- A page read from the API can be sent back unchanged in a `PATCH`
- Per-page `access` flags (edit, publish, delete, move, addChildren) for the current user
- Atomic writes with per-field validation errors (`422`)
- Multi-language: `?lang=es` reads and writes Spanish values, the default language without it
  (applied by Auth); `?translations=1` returns every language at once for editing;
  `GET /api/pw/` lists the languages

---

## Installation

1. Install and configure the **Auth** module (required).
2. Copy `JsonApi/` into `site/modules/`, then Admin → Modules → Refresh → install **JsonApi**.
3. In **Admin → Modules → Auth**, decide whether JsonApi requires login (**Require Login**).
   Without it, guests can read published pages that ProcessWire lets them view.

## Configuration

| Setting | Description | Default |
|---|---|---|
| **API URL prefix** | URL path for all routes | `/api/pw/` |
| **Image sizes** | Variations added to every image, one `name=WIDTHxHEIGHT` per line (`0` = proportional) | *(none)* |

Login, API keys, CORS and CSRF are configured in **Admin → Modules → Auth**. Make sure
**Allowed Methods** there includes `PATCH` (the default does).

## `.htaccess`

Inside your existing `RewriteEngine On` block, let the `Authorization` header through (needed
for API keys sent as Bearer tokens):

```apache
RewriteCond %{HTTP:Authorization} ^(.*)
RewriteRule .* - [e=HTTP_AUTHORIZATION:%1]
```

---

## Quick start (fetch)

```ts
const API = 'https://cms.example.com/api/pw';
let csrf = ''; // from the POST /api/auth/login/ response: data.csrf.tokenValue

const api = (path: string, init: RequestInit = {}) =>
  fetch(API + path, {
    ...init,
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf, ...init.headers },
  }).then(async res => {
    const data = await res.json();
    if (!res.ok) throw Object.assign(new Error(data.message), { status: res.status, errors: data.errors });
    return data;
  });

// List the 10 newest articles with their image
const { items, total } = await api('/pages/?template=article&sort=-created&limit=10&fields=title,image');

// Get one page with all fields; referenced pages come with their own fields
const page = await api('/pages/1042/');
page.fields.title;                      // $page->title
page.fields.category?.fields.title;     // $page->category->title
page.fields.gallery[0]?.fields.caption; // $page->gallery->first()->caption
if (page.access.edit) { /* show the edit button */ }

// Create
const created = await api('/pages/', {
  method: 'POST',
  body: JSON.stringify({ template: 'article', parent: '/blog/', title: 'Hello', fields: { body: '<p>Hi</p>' } }),
});

// Update: only what you send changes. Repeaters: { id } updates, no id adds, left out = removed
await api(`/pages/${created.id}/`, {
  method: 'PATCH',
  body: JSON.stringify({ published: true, fields: { gallery: [{ fields: { caption: 'First' } }] } }),
});

// Upload an image (multipart: don't set Content-Type yourself)
const form = new FormData();
form.append('file', fileInput.files[0]);
await fetch(`${API}/pages/${created.id}/files/image/`, {
  method: 'POST', body: form, credentials: 'include', headers: { 'X-CSRF-Token': csrf },
});

// Validation errors
try {
  await api(`/pages/${created.id}/`, { method: 'PATCH', body: JSON.stringify({ fields: { price: -1 } }) });
} catch (e: any) {
  if (e.status === 422) console.log(e.errors); // { price: "Must be at least 0" }
}
```

## Building forms

Ask for a page with `?schema=1` and you get its values and a description of every field in one
request:

```
GET /api/pw/pages/1/?schema=1
```

```json
{
  "id": 1, "title": "Home", "template": "home",
  "fields": { "title": "Home", "logo": null },
  "schema": {
    "order": ["title", "logo"],
    "fields": {
      "title": { "kind": "text", "label": "Project name", "required": true,
                 "visibility": "open", "locked": false, "viewable": true, "editable": true, … },
      "logo":  { "kind": "image", "label": "Logo", "maxFiles": 1,
                 "extensions": ["svg", "png", "jpg", "jpeg", "webp"], "editable": true, … }
    }
  }
}
```

- `schema.fields` is keyed by field name (`schema.fields.logo.extensions`); `schema.order` is the
  template's field order, including fieldset/tab markers, for laying out the form.
- Labels, rules and limits are the ones set for this template (template context).
- `visibility` (`open`, `closed`, `hidden`) and `locked` mirror the field's Visibility setting;
  `viewable` and `editable` say what the logged-in user may do with the field on this page.
- `GET /api/pw/templates/{name}/` returns the same `order` + `fields` without a page (no
  `viewable`/`editable`). Repeaters describe their sub-fields the same way.
- `GET /api/pw/fields/{name}/options/?page={id}&q=…` lists the pages a page reference field
  accepts.

Office's Settings screen is built this way (`office/src/components/page-form/`).
