# JsonApi

JSON REST API for ProcessWire pages, templates and fields, built for headless front-ends.
Authentication is handled by the **Auth** module (`site/modules/Auth/AGENTS.md`); this module
enforces ProcessWire's own access control on every page, template and field.

## API variable

None. The module intercepts requests under its prefix in a `ProcessPageView::execute` before-hook.

## Endpoints

Prefix: `/api/pw/` (module setting `apiPrefix`). `GET /api/pw/` returns this list as JSON,
plus the Auth endpoints and any ApiRouter routes.

| Method | Path | Description |
|---|---|---|
| GET | `/api/pw/` | Endpoint index |
| GET | `/api/pw/pages/` | List/search pages |
| POST | `/api/pw/pages/` | Create a page (201, `Location` header) |
| GET | `/api/pw/pages/{id}/` | Page with field values |
| GET | `/api/pw/pages/{path}/` | Same, by path (e.g. `pages/about/team/`) |
| PATCH | `/api/pw/pages/{id}/` | Update a page. `PUT` is an alias; both are partial updates |
| DELETE | `/api/pw/pages/{id}/` | Move to trash. `?permanent=1` deletes (no children allowed) |
| GET | `/api/pw/pages/{id}/children/` | List children (same query as `pages/`) |
| POST | `/api/pw/pages/{id}/files/{field}/` | Upload to a file/image field (multipart). `{id}` may also be a repeater item or FieldsetPage `id` (from the value), checked against the page that owns it |
| DELETE | `/api/pw/pages/{id}/files/{field}/{basename}/` | Delete one file |
| GET | `/api/pw/templates/` `/templates/{name}/` | Template schema (login required) |
| GET | `/api/pw/fields/` `/fields/{name}/` | Field schema (login required) |
| GET | `/api/pw/fields/{name}/options/` | Selectable values for page reference and options fields |

Admin pages and the trash are never returned.

### List query parameters (`pages/`, `pages/{id}/children/`)

| Param | Example | Notes |
|---|---|---|
| `template` | `article` or `article\|news` | |
| `parent` | `1042` or `/blog/` | Direct parent |
| `ancestor` | `/blog/` | Any ancestor |
| `q` | `hello` | Title or name contains |
| `status` | `published` (default), `unpublished`, `all` | Hidden pages are always included. Unpublished pages appear only when the user can edit them |
| `selector` | `price<100, featured=1` | Extra ProcessWire selector. `include`, `check_access`, `status`, `access`, password fields and fields the user can't view are rejected. `limit/start/sort` are ignored here |
| `sort` | `-created,title` | Comma-separated, `-` for descending. Default `sort` |
| `limit`, `start` | `25`, `0` | Max 200 |
| `fields` | `title,image` or `*` | Add field values to each item |
| `lang` | `es` | Language (see [Languages](#languages)). Default language without it |
| `translations` | `1` | Multi-language values with every language (see [Languages](#languages)) |
| `pretty` | `1` | Pretty-printed JSON |

List response: `{ total, start, limit, count, items: [page…] }`.

### Single page query parameters

`fields=a,b` (default all), `depth=0-3` (default 1, see below), `schema=1` (adds `schema`, the template's
field schema), `lang` and `translations` (see [Languages](#languages)), `pretty`. `depth` also applies to list items requested with `fields`.

## Page shape

```json
{
  "id": 1042, "name": "hello", "title": "Hello", "path": "/blog/hello/",
  "template": "article", "parentId": 1030,
  "published": true, "hidden": false, "locked": false,
  "created": "2026-12-02T08:44:19-05:00", "modified": "…", "publishedAt": "…",
  "sort": 3, "numChildren": 0,
  "access": { "edit": true, "publish": true, "delete": true, "move": true, "addChildren": false },
  "parent": { "id": 1030, "name": "blog", "title": "Blog", "path": "/blog/", "template": "blog" },
  "fields": { "title": "Hello", "body": "<p>…</p>", "image": { … } }
}
```

### One shape for every page

The page, the pages its page reference fields point to, repeater items, PageTable items and
FieldsetPage values all use the same structure: properties plus a `fields` object. The JSON
mirrors the ProcessWire API with `fields` between each step:

| ProcessWire | JSON |
|---|---|
| `$page->title` | `page.fields.title` |
| `$page->category->title` | `page.fields.category.fields.title` |
| `$page->gallery->first()->caption` | `page.fields.gallery[0].fields.caption` |
| `$page->seo->meta_title` (FieldsetPage) | `page.fields.seo.fields.meta_title` |
| `$page->parent->title` | `page.parent.title` (parent is always a compact reference) |

**Referenced pages** (page reference fields) are expanded with their own `fields` up to
`?depth=` levels (default 1, max 3). Beyond that, and when a reference points back to a page
already being expanded (a cycle), they are compact: `{ id, name, title, path, template }`.
`depth=0` gives compact references only. Only pages the user can view are included.

Repeater items are `{ id, depth?, fields }`; FieldsetPage values are `{ id, fields }`;
PageTable items are full pages. These belong to the page itself, so `depth` doesn't limit them
(nesting stops at 5 levels).

List items have everything except `parent` and `fields` (add `fields` with `?fields=`).
`access` is the current user's access to this page, so use it to show or hide actions.
`fields` only contains fields the user may view (field-level access control).

## Field values

Each field has a `kind` (also in the schema). Reading and writing use the same format, so a
value read from the API can be sent back.

| kind | Read | Write |
|---|---|---|
| `text`, `textarea`, `email`, `url`, `selector` | string. Not HTML-entity encoded. Multi-language: the request language's value, or `{ "default": "…", "es": "…" }` with `?translations=1` | string or `null`. Multi-language: a string sets the request language's value; `{ "default": "…", "es": "…" }` sets several |
| `richtext` (textarea with HTML) | HTML string (formatted) | HTML string |
| `integer` | number or `null` | number or `null`; field `min`/`max` enforced |
| `float` | number or `null` | number or `null` |
| `decimal` | string or `null` (keeps precision) | number or numeric string |
| `checkbox` | boolean | boolean (or 0/1) |
| `toggle` | `true`, `false`, `"other"` or `null` | same |
| `datetime` | ISO 8601 string or `null` | ISO 8601 string, Unix timestamp or `null` |
| `options` | `{ id, value, title }`, or a list when the field allows several | ID, value, title or `{ id }`; a list for multiple |
| `page` | the referenced page (expanded with `fields` up to `depth`, else compact `{ id, name, title, path, template }`), or a list when multiple | ID, path or any object with `id` (so read values can be sent back); a list for multiple. Must be selectable in that field (same rules as the admin) |
| `file`, `image` | `{ url, basename, description, tags, ext, filesize, modified }` (+ `width`, `height`, `focus`, `variations` for images), or a list when multiple | List of `{ basename, description?, tags? }` for existing files, in order. Files left out are deleted. Upload new files with the files endpoint |
| `repeater` | list of `{ id, depth?, fields: { … } }` | Full list in order: `{ id, fields }` updates an item, `{ fields }` adds one, items left out are removed. Nested repeaters work the same way |
| `fieldsetPage` | `{ id, fields: { … } }` | `{ fields: { … } }` (partial; `id` is ignored) |
| `pageTable` | list of full pages (`{ id, …, fields }`) | read-only |
| `comments` | list of approved comments `{ id, parentId, cite, website, text, created, stars, upvotes, downvotes }` (no emails or IPs) | read-only |
| `module` | module class name or `null` | module class name |
| `fieldsetOpen`, `fieldsetClose`, `tabOpen` | not in values (schema only, for form layout) | — |
| `password` | never output | — |

URLs (files, images, variations) are absolute (`httpUrl`). Image `variations` are generated
for the sizes configured in the module setting **Image sizes** (`name=WIDTHxHEIGHT` per line).
Fields of unknown fieldtypes are converted generically and are read-only.

## Writing

Requests need `Content-Type: application/json` (415 otherwise) and, with a logged-in session,
the `X-CSRF-Token` header (see Auth).

**Create** `POST /pages/`:

```json
{ "template": "article", "parent": "/blog/", "title": "Hello",
  "name": "hello", "published": false, "hidden": false,
  "fields": { "body": "<p>Hi</p>", "tags": [12, 15] } }
```

`template` and `parent` are required; `title` is a shortcut for `fields.title`; `name` is
generated from the title when omitted and made unique. `published` defaults to whether the
user may publish. Required fields (template context) must be present.

**Update** `PATCH /pages/{id}/`: any of `name`, `parent` (move), `position`, `template`,
`published`, `hidden`, `title`, `fields`. Only the given keys change. Field values go inside `fields`.
`position` puts the page at that place among its siblings (0 = first; with `parent`, among
the new parent's children) and renumbers them; it needs sort access (`page-sort`) and a
parent whose children are sorted manually (409 otherwise). Drag-and-drop sorting sends
`{ "position": 2 }` or `{ "parent": 1042, "position": 0 }`. A `template` other than the
page's changes its template: it needs the `page-template` permission and a template allowed
under the parent (template family and `addable()`), else 403; values of fields the new
template doesn't have are deleted on save, as in the admin.

A page read from the API can be sent back as it is: read-only keys (`id`, `path`, `parentId`,
`locked`, `created`, `modified`, `publishedAt`, `sort`, `numChildren`, `access`, `createdBy`, `modifiedBy`) are ignored,
`template` must match, `parent` and page references accept the objects they were read as.
Fields of read-only kinds (`comments`, `pageTable`) must be left out. Other keys are rejected.

Writes are atomic: they run in a database transaction, and any validation error rolls back
everything and returns `422` with per-field messages:

```json
{ "success": false, "message": "Validation failed",
  "errors": { "price": "Must be at most 100", "gallery.0.title": "Not allowed to edit this field" } }
```

**Upload** `POST /pages/{id}/files/{field}/`: multipart with `file` (one) or `files[]` (several)
and an optional `description`. Field extensions, `maxFiles` and `maxFilesize` are enforced.
Images are scaled down to the field's `maxWidth`/`maxHeight`. On single-file fields an upload
replaces the existing file. Returns `201` with `{ field, value }`.

Files inside a repeater item or a FieldsetPage: use the item's `id` (from the field value) as
`{id}`; edit access is that of the page owning the item, plus field access. New repeater items
need an `id` first: save the page with the new item, then upload.

## Languages

The request language is `?lang={name}` (e.g. `es`), or the default language without it. Auth
sets it for every API (see "Request language" in `site/modules/Auth/AGENTS.md`), so JsonApi
has no language code of its own. An unknown name returns `400`.

- **Reading:** a multi-language field (`multilanguage: true` in its descriptor) returns the
  value in the request language, as a plain string. An empty translation falls back to the
  default language unless the field is set to stay blank. Labels, descriptions and notes in
  the schema, file descriptions and option titles are in the request language too.
- **Writing:** a plain string is saved in the request language only; other languages keep
  their values. `PATCH /api/pw/pages/1042/?lang=es` with `{"fields": {"title": "Hola"}}`
  changes only the Spanish title. An object `{ "default": "…", "es": "…" }` sets the listed
  languages whatever `?lang` is (also for file and image `description`).
- **Editing every translation:** `?translations=1` on a page read (or a list with `fields`)
  returns each multi-language field as `{ "default": "…", "es": "…" }`, and file and image
  `description` the same way: the exact shape PATCH accepts, so a form reads once and sends
  the object back. Values are the stored ones, with no fallback: a missing translation is
  `""`, not the default language's text. Other fields, the page's top-level `title` and the
  `title` of compact references stay as usual (strings in the `?lang` language), and so do
  labels in `?schema=1`. `translations` is a JsonApi output option; `?lang` still sets the
  request language:

  ```
  GET /api/pw/pages/1042/?schema=1&translations=1&lang=es
  → "fields": { "title": { "default": "Hello", "es": "Hola" }, "price": "10.00" }, labels in Spanish
  PATCH /api/pw/pages/1042/   { "fields": { "title": { "default": "Hello", "es": "¡Hola!" } } }
  ```
- **Discovery:** `GET /api/pw/` has `languages`: `[{ "name": "default", "title": "Default",
  "default": true }, { "name": "es", "title": "Español", "default": false }]`; empty without
  LanguageSupport. `name` is the value for `?lang`.

## Schema

Field descriptors come as a **field set**: `fields` keyed by field name for lookup, and
`order` with the names in template order (JSON key order isn't guaranteed for every client).
Fieldset/tab open markers and their `{name}_END` closers are in both, so forms can group fields.

```json
{
  "order": ["title", "contact", "email", "phone", "contact_END", "logo"],
  "fields": {
    "title": { "name": "title", "kind": "text", "label": "Company name", "required": true, … },
    "logo":  { "name": "logo", "kind": "image", "extensions": ["png", "svg"], "maxFiles": 1, … },
    …
  }
}
```

```ts
const ordered = set.order.map((name) => set.fields[name]) // form layout
const logo = set.fields.logo                               // one field's settings
```

Where it appears:

| Request | Field set |
|---|---|
| `GET /templates/{name}/` | `order` + `fields` on the template object, next to `name, label, noChildren, noParents, childTemplates, parentTemplates, definesAccess, sortfield` |
| `GET /pages/{id}/?schema=1` (or `/pages/{path}/?schema=1`) | `schema: { order, fields }` next to the page's values in `fields`, with `viewable`/`editable` per field for the current user |
| Repeater / FieldsetPage descriptors | `order` + `fields` with the sub-fields (`repeater_*` system fields left out) |

### Field descriptor

| Keys | Meaning |
|---|---|
| `name`, `kind`, `label`, `type` | Always. `kind` is the value format (see Field values), `type` the Fieldtype class |
| `description`, `notes`, `required`, `requiredIf`, `showIf`, `columnWidth`, `multilanguage`, `inputfield` | Form hints. `showIf`/`requiredIf` are ProcessWire dependency selectors (`type=company`) |
| `visibility` | The Visibility setting as a word: `hidden` (never shown), `closed` (closed always or in some state: when blank, when populated, AJAX) or `open` |
| `locked` | `true` for the locked (display-only) Visibility options. `collapsed` keeps the raw `Inputfield::collapsed*` number |
| `readonly` | The kind is read-only in this API (comments, pageTable, markers) |
| `viewable`, `editable` | Only with `?schema=1` on a page: the current user may see the field there (field access), and may change it (page and field edit access, not `locked`, not `readonly`) |
| text kinds | `maxlength`, `minlength`, `placeholder`, `pattern` |
| `integer`, `float`, `decimal` | `min`, `max`, `precision` |
| `page` | `multiple`, `parent`, `templates`, `allowAddNew` |
| `options` | `multiple`, `options: [{ id, value, title }]` |
| `file`, `image` | `multiple`, `maxFiles`, `extensions`, `maxFilesize` (bytes); images also `maxWidth`, `maxHeight`, `minWidth`, `minHeight` |
| `datetime` | `dateInputFormat`, `timeInputFormat` |
| `repeater`, `fieldsetPage` | `order` + `fields` (sub-fields); repeaters also `minItems`, `maxItems`, `maxDepth` |

Everything comes from the field **in the template's context**: labels, description, notes,
required, showIf, column width, visibility, and the per-kind settings. Writes and uploads are
validated against the same context, so a per-template override (e.g. a logo that only accepts
PNG on `home`) is what clients see and what Core enforces. A field required in the template
context can't be emptied by an update (`422`, `"Required"`). Fields with a `requiredIf` condition
are not enforced (the condition isn't evaluated by the API); clients check them.

### Building a form: `?schema=1`

`GET /pages/{id}/?schema=1` gives a form everything in one request: values in `fields`,
descriptors in `schema`. Show a field when `visibility` is `open`, `viewable` is true and its
`showIf` matches; make it read-only when `editable` is false. Writes are not blocked for locked
or closed fields (integrations may set them); clients decide what to show and edit from these
flags. Office implements this in `office/src/components/page-form/`.

`GET /fields/{name}/options/?page={id}&q=&limit=&start=` returns the pages a page reference
field accepts for that page (same as the admin), or the options of an options field. For a page
that doesn't exist yet (a create form), pass `template={name}&parent={id}` instead of `page`;
access is the same as creating that page.

## Errors

Always `{ "success": false, "message": "…", "errors"?: { path: message } }` with:
`400` bad request, `401` not authenticated, `403` access denied or CSRF, `404` not found,
`405` method not allowed (with `Allow` header), `409` conflict, `415` wrong content type,
`422` validation failed, `500` server error (details in the `JsonApi` log only).

## Access control

- Auth runs first: CORS, API key, login (if **Require Login** includes JsonApi), CSRF.
- Pages: `viewable()` to read, `editable()` to update, `addable()` on the parent to create,
  `publishable()` to change `published`, `moveable()` to move, `trashable()`/`deleteable()` to delete.
- Fields: field-level view/edit access applies to values, writes and selectors,
  including fields inside repeaters and fieldset pages.
- Templates and fields schema requires a logged-in user.

## OpenAPI

`JsonApi::getOpenApi()` (built by `JsonApiOpenApi.php`) contributes the endpoints and a typed
schema per template to the **OpenApi** module's spec at `/api/openapi/`:

| Schema | Content |
|---|---|
| `{Template}Page` | `PageMeta` + `template` (const) + `parent` + `fields: {Template}Fields`. `basic-page` → `BasicPage`, `article` → `ArticlePage` |
| `{Template}Fields` | One property per field, typed by kind. Fields with access control are optional |
| `AnyPage` | `oneOf` all template pages, discriminated by `template` |
| `{Field}Item`, `{Field}ItemFields` | Repeater items |
| `{Field}Fieldset`, `{Field}FieldsetFields` | FieldsetPage values |
| `PageRef`, `PageMeta`, `PageList`, `File`, `Image`, `Option`, `Comment`, `PageCreate`, `PageUpdate`, … | Shared shapes |

Page reference fields are typed as the allowed templates' page schemas (or `AnyPage`), or a
`PageRef` (beyond `depth`). The index (`GET /api/pw/`) links the spec and docs under `openapi`.

## PHP API

The page operations behind the routes are public methods, for other modules (the Mcp content
tools use them). They apply the current user's access exactly like the HTTP API and throw
`JsonApiException` (`getCode()` = HTTP status, `errors` = field path => message). Reference:
`API.md`.

```php
$api = $modules->get('JsonApi');
$list = $api->findPages(['template' => 'article', 'q' => 'pw', 'limit' => 10, 'fields' => ['summary']]);
$page = $api->createPage(['template' => 'article', 'parent' => '/news/', 'title' => 'Hi', 'published' => false]);
$page = $api->updatePage($page, ['fields' => ['summary' => 'Updated']]);
$data = $api->getPageData($page);   // same shape as GET /pages/{id}/
$api->trashPage($page);
```

## Hooks

`JsonApi::getIndex()`, `JsonApi::formatPage(Page)`, `JsonApi::fieldKind(Field)`,
`JsonApi::formatFieldValue(Page, Field, int $depth)`,
`JsonApi::setFieldValue(Page, Field, string $kind, mixed $value, string $errorKey, int $depth)`,
`JsonApi::formatField(Field, ?Field $context, bool $full)` and
`JsonApiOpenApi::fieldSchema(Field, string $kind)` are hookable.

To support another fieldtype, return a custom kind from `fieldKind` and handle it in
`formatFieldValue`, `setFieldValue` (report bad input with `$api->addError($errorKey, $message)`,
which fails the write with 422) and `fieldSchema`. Example: the `processwire-json-api` skill,
workflow 2.

## Dependencies

Requires **Auth**, ProcessWire 3.0.200+, PHP 8.0+.

## Notes

- Nesting (repeaters, fieldset pages, page tables) is limited to 5 levels.
- Pro fieldtypes (`RepeaterMatrix`, `Combo`, `Table`, …) are not specially supported or tested.
  `RepeaterMatrix` extends the core repeater, so it is treated as one, but the matrix type is
  not read or written. Others fall back to generic read-only output. Hook
  `formatFieldValue`/`setFieldValue` to add them.
- Total counts with `status=unpublished|all` exclude pages the user can't edit.
