# ApiRouter

File-based API routes. Each endpoint is a PHP file; ApiRouter maps URLs under `/api/` to
those files, runs Auth first, and documents every route in the OpenApi spec.

## Where endpoints live

| Folder | URL | Notes |
|---|---|---|
| `site/api/` | `/api/…` | Site endpoints. **Win** when the same URL also exists in a module |
| `site/modules/{Module}/api/` | `/api/{module-name}/…` | Installed site modules only. `ProjectTracking` → `project-tracking`, `MyAPIClient` → `my-api-client` |

Reserved, never routed here: `/api/auth/` (Auth), `/api/openapi/` (OpenApi) and JsonApi's
prefix (`/api/pw/` by default, read from its config). Files that would map there are skipped.

## File conventions

| File (relative to a folder above) | URL | Methods |
|---|---|---|
| `contact.php` | `/api/contact/` | any |
| `items.get.php` | `/api/items/` | GET (and HEAD) |
| `items.post.php` | `/api/items/` | POST. Other methods → `405` with `Allow` |
| `twilio.form.php` | `/api/twilio/` | POST with **form data only** (urlencoded or multipart); JSON → `415`. For webhooks and plain HTML forms |
| `reports/index.php` | `/api/reports/` | any |
| `products/[id].php` | `/api/products/123/` | any; `$params['id'] === '123'` |
| `[slug]/comments.get.php` | `/api/hello/comments/` | GET; `$params['slug']` |
| `_helpers.php`, `_openapi.php`, `_lib/…` | — | Never routed (anything starting with `_` or `.`) |

Matching: literal segments beat `[param]` segments; site beats module; a method-specific file
beats a plain file from the same folder, but a site file beats any module file.
URLs work with or without a trailing slash. Segments allow letters, digits, `-` and `_`.

## Discovery

Routes are discovered on **Modules → Refresh** (and after install) and cached. With
`$config->debug` on they are rediscovered on every request, so new files work immediately.
**Modules → API Router** lists all routes, overridden module files and skipped files.
Hook `ApiRouter::getSources` to add folders, `ApiRouter::discoverRoutes` to change the table.

## Request formats

**JSON for data, multipart only for uploads**, so endpoints always get real types:

| Client sends | Result |
|---|---|
| `application/json` (or `…+json`), any method | `$body` = decoded object with its types (`3`, `true`, `null`); `400` if invalid. Also copied into `$input->post` |
| `multipart/form-data` with **POST** | `$files` = uploaded files; its text fields (e.g. `description`) in `$body` **as strings** |
| `multipart/form-data` with PUT/PATCH/DELETE | `415`: uploads use POST |
| `application/x-www-form-urlencoded` | `415`: send JSON. (Form fields are untyped, and plain cross-site HTML forms could post them without a CORS preflight) |

**`name.form.php` endpoints** are the exception, for webhooks (Twilio, …) and plain HTML
forms: POST only, **form data only**. `application/x-www-form-urlencoded` and
`multipart/form-data` → fields in `$body` (strings), files in `$files`; JSON → `415`.
Because cross-site forms can reach them, a `.form` endpoint **must verify its sender**
(e.g. the provider's request signature, a shared secret). If `name.form.php` and
`name.post.php` exist in the same folder, `.form` is used and `.post` is listed as skipped.
| no body, or another type | `$body = []`; read raw input with `file_get_contents('php://input')` |

`$files` is `[field => list of files]` for `file`, `files[]` and nested names (`doc[cv]` →
`$files['doc.cv']`). Each file: `name`, `type`, `size`, `tmp_name`, `error`, `ok`; empty inputs
are skipped. Save uploads with `WireUpload` (checks extensions and size) and never trust the
client's file name or MIME type.

## Request lifecycle

1. `Auth::authorizeApiRequest('ApiRouter')`: CORS, preflight, API key, login (if required and the path is not one of Auth's public paths),
   CSRF on writes with a session. Runs before matching, so routes can't be probed.
2. Route and handler matched (`404` / `405`).
3. Body read: JSON into `$body`, multipart POST uploads into `$files`; urlencoded → `415` (see above).
4. The file runs in its own scope with the variables below.
5. Result sent: array/object → JSON `200`; string → as is; nothing → whatever was echoed.

## Variables in endpoint files

| Variable | Description |
|---|---|
| `$pages`, `$user`, `$input`, `$sanitizer`, `$config`, … | All ProcessWire API variables |
| `$params` | URL parameters from `[name]` segments (strings) |
| `$body` | Decoded JSON body (`array`, `[]` when none); text fields of a multipart upload |
| `$files` | Uploaded files by field name (multipart POST) |
| `$method` | Request method (`GET`, `POST`, …) |
| `$apiRouter` | Helpers below |
| `$apiModule` | The module instance for module endpoints, `null` for site endpoints |
| `$apiClient` | API key client name (Auth), or `null` |

## Language

The request language is `?lang={name}` (e.g. `es`), or the default language without it. Auth
sets it before the endpoint runs (unknown name: `400`), so `$user->language`, formatted values,
`getLabel()`, `__()` and Mailer/Pdf output in the endpoint already follow it. Don't read
`?lang` or headers in an endpoint and don't set `$user->language`; `lang` is reserved as a
query parameter name. OpenApi adds the `lang` parameter to every endpoint, so `_openapi.php`
doesn't document it. See "Request language" in `site/modules/Auth/AGENTS.md`.

## Helpers and errors

```php
$apiRouter->json($data, 201);                       // send with another status, then return
$apiRouter->fail('Not found', 404);                 // { success: false, message }
$apiRouter->requireLogin();                         // 401 unless logged in
$apiRouter->requirePermission('page-edit', $page);  // 401/403
throw new ApiRouterException('Validation failed', 422, ['email' => 'Required']);
throw new WirePermissionException();                // 403
throw new Wire404Exception();                       // 404
```

Any other exception → `500 { success: false, message: "Server error" }`; details go to the
`errors` log only. Responses are compact JSON; `?pretty=1` indents.

## Validating input

Validate `$body` (and query parameters) with the **Validation** module, then use only what it
returns. Invalid input throws the `422` above with one message per field:

```php
$data = $modules->get('Validation')->validate($body, [
    'customer'    => 'required|page:template=customer',
    'email'       => 'required|email',
    'items.*.qty' => 'required|integer|min:1',
]);
```

Rules, casting and conventions: `site/modules/Validation/AGENTS.md` and the `processwire-validation` skill.

## Example

```php
<?php namespace ProcessWire;
// site/api/products/[id].get.php → GET /api/products/{id}/

/**
 * Get a product
 *
 * Returns the product with its price and stock.
 */
$product = $pages->get('template=product, id=' . (int) $params['id']);
if (!$product->id || !$product->viewable()) throw new ApiRouterException('Product not found', 404);

return ['id' => $product->id, 'title' => $product->title, 'price' => (float) $product->price];
```

## OpenAPI

Every route appears in the OpenApi spec without running any endpoint:

- Methods: method-specific files document their method; plain files are documented as GET
  unless `_openapi.php` names other methods.
- Summary/description: the file's first docblock (first line = summary).
- Path parameters from `[name]`, tag = module name or `Site`, security from Auth.
- Details in `_openapi.php` in the same root folder (`site/api/_openapi.php` or the
  module's `api/_openapi.php`), keyed by path relative to that folder:

```php
<?php namespace ProcessWire;
return [
    'products/[id]' => [
        'get' => ['summary' => 'Get a product', 'responses' => [200 => ['id' => 'integer', 'title' => 'string']]],
        'pathParameters' => ['id' => 'integer'],   // (top level: applies to every method)
    ],
    'contact' => ['method' => 'post', 'requestBody' => ['email' => 'string', 'message' => 'string'], 'auth' => false],
];
```

Keys per operation: `method`, `summary`, `description`, `tags`, `auth` (endpoint requires
login itself), `parameters` (query, `name => type`), `pathParameters`, `requestBody`,
`responses` (`code => field map`), `operation` (raw OpenAPI, merged last). Types: `string`,
`integer`, `number`, `boolean`, `array`, `object`, `file`, `files`, or a nested array.
Request bodies are documented as JSON; with a `file`/`files` field, as multipart. Full reference: README.md.

## Security notes

- Only **installed** modules are routed; copying a module folder exposes nothing.
- `site/api/.htaccess` (created by the module) and ProcessWire's own `.htaccess` block direct
  requests to `site/api/*.php`; endpoints only run through `/api/`. On nginx, block
  `/site/api/` yourself.
- Endpoint files don't see the router's internals (`$this`, local variables).

## Dependencies

Requires **Auth**, ProcessWire 3.0.200+, PHP 8.0+. Optional: **OpenApi** (spec and docs).
