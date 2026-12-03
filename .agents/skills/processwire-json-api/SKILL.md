---
name: processwire-json-api
description: Workflows for the headless ProcessWire JsonApi module (site/modules/JsonApi, /api/pw/). Use when writing front-end code that reads or writes pages through /api/pw/ (lists, filters, page references, repeaters, FieldsetPage, file uploads, validation errors), reading or writing multi-language values (?lang), when adding support for a new or third-party fieldtype to JsonApi, or when changing JsonApi and testing that reading, writing and uploads still work.
---

# ProcessWire JsonApi workflows

## Source of truth

- `site/modules/JsonApi/AGENTS.md`: endpoints, parameters, page shape, every field kind's
  read/write format, errors, access control. Read it before changing behaviour.
- `site/modules/Auth/AGENTS.md` and the `processwire-auth` skill: login, CSRF, CORS, API keys.
- `site/modules/OpenApi/AGENTS.md` and the `processwire-openapi` skill: the spec and types.

This skill covers workflows only. If it disagrees with the module docs, the docs win; update
this skill.

## Shape in one paragraph

Every page-like object is `{ id, …, fields: { … } }`: pages, referenced pages (expanded up to
`?depth=`, default 1), repeater items, PageTable items and FieldsetPage values.
`$page->category->title` is `page.fields.category.fields.title`. Lists are
`{ total, start, limit, count, items }`. Errors are `{ success: false, message, errors? }`;
`422` means validation failed, with `errors` keyed by field path (`gallery.0.title`).
Read and write use the same format, so a GET response can be sent back as a PATCH.
Multi-language fields read and write the `?lang` language (default without it) as plain
strings; `{ "default": "…", "es": "…" }` writes several at once. To edit all translations,
read with `?translations=1` (same object shape, stored values without fallback) and send it
back. `GET /api/pw/` lists the languages. See "Languages" in
`site/modules/JsonApi/AGENTS.md` and the `processwire-multilanguage` skill.

---

## 1. Front-end usage

Base helper: session cookie, CSRF token from the login response, errors as exceptions.

```ts
const API = 'https://cms.example.com/api/pw';
let csrf = ''; // POST /api/auth/login/ → data.csrf.tokenValue (it changes on login)

async function api<T = any>(path: string, init: RequestInit = {}): Promise<T> {
  const method = (init.method ?? 'GET').toUpperCase();
  const headers = new Headers(init.headers);
  if (typeof init.body === 'string') headers.set('Content-Type', 'application/json');
  if (!['GET', 'HEAD'].includes(method) && csrf) headers.set('X-CSRF-Token', csrf);
  const res = await fetch(API + path, { ...init, headers, credentials: 'include' });
  const data = await res.json();
  if (!res.ok) throw Object.assign(new Error(data.message), { status: res.status, errors: data.errors });
  return data;
}
```

Recipes:

| Task | Request |
|---|---|
| Newest 10 articles with image | `GET /pages/?template=article&sort=-created&limit=10&fields=title,image` |
| Next page of results | same with `&start=10` (stop when `start + count >= total`) |
| Search | `GET /pages/?template=article&q=hello` |
| Filter on fields | `GET /pages/?template=product&selector=price<100, featured=1` |
| Children for a tree | `GET /pages/{id}/children/` (use `numChildren` to show expanders) |
| Drafts an editor can edit | `GET /pages/?status=unpublished` |
| Page by URL path | `GET /pages/about/team/` |
| Referenced pages without their fields | `?depth=0` |

Writing:

```ts
// Create (published defaults to whether the user may publish)
const page = await api('/pages/', { method: 'POST', body: JSON.stringify({
  template: 'article', parent: '/blog/', title: 'Hello',
  fields: { body: '<p>Hi</p>', category: 1042, tags: [12, 15] },
}) });

// Repeater: send the FULL list in order. { id } updates, no id adds, left out = removed
await api(`/pages/${page.id}/`, { method: 'PATCH', body: JSON.stringify({ fields: {
  gallery: [{ fields: { caption: 'New first' } }, { id: 2051, fields: { caption: 'Edited' } }],
  seo: { fields: { meta_title: 'Hello' } },  // FieldsetPage: partial, inside "fields"
} }) });

// Upload (multipart; let the browser set Content-Type)
const form = new FormData();
form.append('file', file);
await fetch(`${API}/pages/${page.id}/files/image/`, { method: 'POST', body: form,
  credentials: 'include', headers: { 'X-CSRF-Token': csrf } });

// Edit form: load once, edit, send back
const current = await api(`/pages/${page.id}/`);
current.fields.title = 'Changed';
await api(`/pages/${page.id}/`, { method: 'PATCH', body: JSON.stringify(current) });
```

Rules that trip people up:

- Field values go inside `fields`. Top-level keys are page properties (`name`, `parent`,
  `published`, `hidden`, `title` shortcut); anything else is rejected.
- Writes are atomic: one invalid field rejects the whole request and saves nothing. Show
  `errors[path]` next to each input.
- Page references must be selectable in that field (same rules as the admin). Use
  `GET /fields/{name}/options/?page={id}&q=…` to offer choices.
- Files are added only through the upload endpoint. PATCHing a file field reorders,
  describes or removes existing files.
- Decide UI actions from `page.access` (`edit`, `publish`, `delete`, `move`, `addChildren`)
  and, for templates, from `/api/auth/me/` → `access.templates`.
- Read-only kinds (`comments`, `pageTable`) must be left out of writes, including round trips.
- For typed requests and responses, generate types from the spec (`processwire-openapi` skill).

## 1b. Build a form from `?schema=1`

One request gives values and field descriptors for the current user:

```js
const page = await api(`/pages/${id}/?schema=1`)
const fields = page.schema.order.map((name) => page.schema.fields[name]) // template order
for (const f of fields) {
  if (f.kind === 'fieldsetOpen' || f.kind === 'tabOpen') { /* start a group: f.label */ continue }
  if (f.kind === 'fieldsetClose') { /* end the group */ continue }
  if (f.visibility !== 'open' || !f.viewable) continue        // closed/hidden in PW, or no view access
  if (f.showIf && !matches(f.showIf, values)) continue        // PW dependency selector
  render(f, page.fields[f.name], { readOnly: !f.editable })   // locked, read-only kind or no edit access
}
// Save: PATCH only the changed values, inside "fields". Upload files with the files endpoint.
```

- Descriptors use the template context: labels, required, limits (`maxlength`, `extensions`,
  `maxFiles`…) are this template's, and Core enforces the same values on save and upload.
- `schema.fields.logo` finds one field's settings; `schema.order` is the layout. Repeaters and
  FieldsetPage descriptors carry their sub-fields the same way (`order` + `fields`).
- Without a page (new page form), use `GET /templates/{name}/` (`order` + `fields` on the
  template, no `viewable`/`editable`; take edit rights from `/api/auth/me/` field access).
- Reference implementation: `office/src/components/page-form/` (`field-rules.ts` for
  visibility, values and validation).

## 2. Add support for a new fieldtype

Unknown fieldtypes get kind `other`: read generically, read-only. To support one properly (a
Pro fieldtype such as Combo or Table, a third-party one, or RepeaterMatrix types), give it a
custom **kind** and handle that kind in **four hooks**. Put them in `site/ready.php` or a
module, never in JsonApi itself:

| Hook | Purpose |
|---|---|
| `JsonApi::fieldKind` (after) | Return your kind for the field, e.g. `'colorHex'` |
| `JsonApi::formatFieldValue` (after) | Read: return a JSON-safe value |
| `JsonApi::setFieldValue` (before, `$e->replace = true`) | Write: accept exactly what the read returns; on bad input call `$e->object->addError($errorKey, '…')` and don't set the value |
| `JsonApiOpenApi::fieldSchema` (after) | OpenAPI type for the kind, so generated clients are typed |

Tested example, a text field `color` that stores `ff8800` and is exposed as `{ "hex": "#ff8800" }`:

```php
// site/ready.php
$wire->addHookAfter('JsonApi::fieldKind', function(HookEvent $e) {
	if($e->arguments(0)->name === 'color') $e->return = 'colorHex';
});
$wire->addHookAfter('JsonApi::formatFieldValue', function(HookEvent $e) {
	[$page, $field] = $e->arguments();
	if($e->object->fieldKind($field) !== 'colorHex') return;
	$value = (string) $page->getUnformatted($field->name);
	$e->return = $value === '' ? null : ['hex' => "#$value"];
});
$wire->addHookBefore('JsonApi::setFieldValue', function(HookEvent $e) {
	[$page, $field, $kind, $value, $errorKey] = $e->arguments();
	if($kind !== 'colorHex') return;
	$e->replace = true;
	$hex = is_array($value) ? ($value['hex'] ?? '') : $value;
	if(!is_string($hex) || !preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
		$e->object->addError($errorKey, 'Expected { hex: "#rrggbb" }'); // → 422, whole write rolled back
		return;
	}
	$page->set($field->name, substr($hex, 1));
});
$wire->addHookAfter('JsonApiOpenApi::fieldSchema', function(HookEvent $e) {
	if($e->arguments(1) !== 'colorHex') return;
	$e->return = ['oneOf' => [
		['type' => 'object', 'required' => ['hex'], 'properties' => ['hex' => ['type' => 'string', 'pattern' => '^#[0-9a-fA-F]{6}$']]],
		['type' => 'null'],
	]];
});
```

Checklist:

- A custom kind without a `setFieldValue` hook fails writes with "No setFieldValue hook
  handles kind '…'"; that's the reminder to add one.
- Read with `getUnformatted()` when formatting would add HTML entities or locale formats.
  Pages as `{ id, …, fields }`, files with absolute URLs.
- Field-level access is already handled: JsonApi skips fields the user can't view or edit
  before your hooks run.
- Values that are pages (items, nested values) need their owner page saved first. Save new
  items before setting their fields (see "Pitfalls" below).
- For form builders, also hook `JsonApi::formatField` to add hints to the field descriptors (`/templates/{name}/` and `?schema=1`).
- Add a case to the smoke test (workflow 3) and run it, then check the spec
  (`processwire-openapi`, workflow 3).

## 3. Change JsonApi and test it

Run the bundled smoke test after any change to JsonApi (or Auth/ApiRouter routing):

```bash
.agents/skills/processwire-json-api/scripts/jsonapi-smoke-test.sh https://pw.ddev.site
```

It builds a temporary template with one field of every core kind (text, rich text, numbers,
checkbox, toggle, date, email, URL, options, page references, files, image, fieldset, nested
repeaters, FieldsetPage), a reference target page and a temporary superuser. It then checks:

- create with every kind, then the read format of each
- `depth`, path lookup, repeater add/update/remove/reorder, FieldsetPage partial updates
- `422` and atomic rollback, round-trip PATCH, `415` and missing CSRF
- uploads, image downscaling, file reorder and delete
- lists, selectors (`include=` rejected), schema kinds, options, trash

Cleanup always runs, and it warns if a stray `for-page-0` repeater holder page appeared
(a regression of the nested repeater bug). Exit code 1 on any failure.

For a quick manual check: `curl -sk https://pw.ddev.site/api/pw/?pretty=1` (endpoint index).

### Pitfalls found while building JsonApi

- **URL and path hooks** that echo their own output must set `$event->return = true`, or
  ProcessWire appends its 404 page to the JSON.
- **Hookable methods** are defined as `___name()`, so `method_exists($obj, 'name')` is false.
  Check the class (`instanceof InputfieldPage`) or call through the hook system.
- **Don't remove items from a WireArray/PageArray while looping over it**; loop over
  `->getArray()` instead, or elements get skipped.
- **New repeater items** from `getNewItem()` may have ID 0. Save them before setting fields,
  or nested repeaters create a stray `/admin/repeaters/for-field-N/for-page-0/` holder (a
  system page that can't be deleted normally). Don't key arrays by the ID of unsaved pages.
- **`PageArray::each()`** only collects strings; build arrays with `array_map(…, ->getArray())`.
- **Empty PHP arrays** encode as `[]`; cast to `(object)` where JSON needs an object.
- **Writes run in a DB transaction** (`$database->beginTransaction()`); ProcessWire saves
  with savepoints inside it, so validation errors can roll back everything.
- **Validate page references** with `$field->type->isValidPage($ref, $field, $page)`;
  ProcessWire otherwise drops invalid ones silently.
