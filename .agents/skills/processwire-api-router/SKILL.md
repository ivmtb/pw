---
name: processwire-api-router
description: Workflows for the ApiRouter module (site/modules/ApiRouter) that turns PHP files in site/api/ and in modules' api/ folders into endpoints under /api/. Use when adding, changing, overriding or documenting a custom API endpoint in this headless ProcessWire site, validating an endpoint's input (Validation module rules, 422 errors), when an /api/ route returns 404/405 or the wrong file, or when changing ApiRouter itself and testing routing.
---

# ProcessWire ApiRouter workflows

## Source of truth

- `site/modules/ApiRouter/AGENTS.md`: conventions, variables, helpers, OpenAPI metadata.
- `processwire-auth` skill: login, CSRF, API keys, testing with a session.
- `processwire-openapi` skill: the spec, types, checking.

This skill covers workflows only. If it disagrees with the module docs, the docs win; update
this skill.

## When to use ApiRouter

- Plain page CRUD → use JsonApi (`/api/pw/`), don't write an endpoint.
- A shaped, aggregated or non-page response, an action (send mail, checkout, import), or a
  public form → an ApiRouter endpoint.
- Language: Auth applies `?lang` before the endpoint runs (default language without it), so
  values, labels, `__()` and Mailer/Pdf output already follow it. Never read `?lang` or
  headers, or set `$user->language`, in an endpoint. See "Language" in
  `site/modules/ApiRouter/AGENTS.md`.

---

## 1. Add an endpoint

1. **Pick the folder.**
   - Site-specific → `site/api/` (URL `/api/…`).
   - Belongs to a module you ship → `site/modules/{Module}/api/` (URL `/api/{module-name}/…`;
     the module must be installed).
2. **Name the file** for its URL and method: `orders.get.php` (list), `orders.post.php`
   (create), `orders/[id].get.php`, `orders/[id].patch.php`, `orders/[id].delete.php`.
   Prefer per-method files over branching on `$method`: you get `405` + `Allow` for free and
   the spec documents each method. Shared code goes in `_`-prefixed files (`_orders.php`),
   which are never routed; `require` them with `__DIR__`.
3. **Write it:**

```php
<?php namespace ProcessWire;
// site/api/orders/[id].patch.php → PATCH /api/orders/{id}/

/**
 * Update an order's status
 *
 * Only users with the order-manage permission.
 */
$apiRouter->requirePermission('order-manage');

$order = $pages->get('template=order, id=' . (int) $params['id']);
if (!$order->id) throw new ApiRouterException('Order not found', 404);

// Invalid input → 422 { errors: { status: "Must be one of: …" } }
$data = $modules->get('Validation')->validate($body, [
	'status' => 'required|in:open,paid,shipped',
	'note'   => 'sometimes|string|max:500',
]);

$order->of(false);
$order->order_status = $data['status'];
if (array_key_exists('note', $data)) $order->order_note = $data['note'];
$order->save();

return ['id' => $order->id, 'status' => $order->order_status];
```

4. **Make it visible:** with `$config->debug` on it works immediately; otherwise run
   **Modules → Refresh** (or `$modules->get('ApiRouter')->refreshRoutes()`). Check
   **Modules → API Router** for the route list and any skipped files.
5. **Document it:** the docblock is already the summary. Add request/response shapes in
   `_openapi.php` of the same root folder (workflow 3).
6. **Test it** (workflow 4).

Rules:

- Never trust input: validate `$body` (and `$input->get` values) with the **Validation**
  module first and use only the array it returns. It drops unknown fields, casts types
  (`integer`, `numeric`, `boolean`, `page`) and fails with `422` per field. Rules, PATCH
  (`sometimes`), `unique` on update, `page` selectors: the `processwire-validation` skill.
  Cast `$params` IDs yourself (`(int) $params['id']`).
- Access is not automatic: Auth only checks API key, login (if required for ApiRouter) and
  CSRF. Check page access yourself (`$page->viewable()`, `$page->editable()`) or use
  `requireLogin()` / `requirePermission()`. Prefer ProcessWire permissions over hard-coded roles.
- Errors: throw `ApiRouterException($message, $status, $errors)`; `422` with `errors` keyed
  by field for validation. Never put exception messages or paths in responses.
- Return arrays; use `$apiRouter->json($data, 201)` for other statuses (then return nothing).
- Data comes as JSON: `$body` keeps its types (`[]` without a body). Uploads come as
  multipart POST: files in `$files` (`$files['photo'][0]['tmp_name']`), text fields in `$body`
  as strings. Form-urlencoded requests get `415` before your code runs. `$params` are strings.
- Save uploads with `WireUpload` (checks extensions and size; works for every method) and
  validate what you accept: never trust the client's file name or MIME type.
- URL hooks or other routing tricks aren't needed; a file is the whole registration.

## 1b. Receive a webhook or plain HTML form

Some senders can't send JSON (Twilio and other webhooks, a no-JS `<form>`). Name the file
`name.form.php`: it handles POST with form data only (urlencoded or multipart), fields in
`$body` as strings, files in `$files`; JSON gets `415`.

```php
<?php namespace ProcessWire;
// site/api/webhooks/twilio.form.php → POST /api/webhooks/twilio/

/**
 * Incoming SMS from Twilio
 */
// Required for .form endpoints: verify the sender (here Twilio's HMAC-SHA1 signature)
$url = $input->httpUrl(true);
$params = $body; ksort($params);
$data = $url . implode('', array_map(fn($k, $v) => $k . $v, array_keys($params), $params));
$expected = base64_encode(hash_hmac('sha1', $data, $config->twilioAuthToken, true));
if (!hash_equals($expected, $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? '')) throw new ApiRouterException('Invalid signature', 403);

$from = $sanitizer->text($body['From'] ?? '');
$text = $sanitizer->textarea($body['Body'] ?? '');
// … store or act on it
return ['received' => true];
```

Rules: always verify the sender (signature or shared secret; cross-site forms can reach
`.form` endpoints). Don't put `name.form.php` and `name.post.php` in the same folder (`.form`
wins, `.post` is skipped). With **Require API Key** on in Auth, webhook senders can't pass the
key; that needs an Auth exemption first.

## 2. Override a module endpoint for this site

Copy the module file to the same relative path under `site/api/{module-name}/`, e.g.
`site/modules/Shop/api/cart.get.php` → `site/api/shop/cart.get.php`, and change it there.
`site/api/` always wins, so the module stays untouched and upgradable. A plain file in
`site/api/` (`cart.php`) overrides all of the module's method files for that URL. Refresh
routes; the config page shows the module file as overridden.

## 3. Document an endpoint

- First docblock in the file → summary (first line) and description (rest). No docblock → no summary.
- Plain files are documented as GET. If a plain file handles other methods, list them in
  `_openapi.php` (or split it into method files).
- `_openapi.php` sits in the root folder (`site/api/_openapi.php` or the module's
  `api/_openapi.php`), keyed by path relative to it, with `[param]` as in the file name:

```php
<?php namespace ProcessWire;
// site/api/_openapi.php: returns metadata only, no side effects
return [
    'orders/[id]' => [
        'patch' => [
            'requestBody' => ['status' => 'string'],
            'responses'   => [200 => ['id' => 'integer', 'status' => 'string'], 422 => ['message' => 'string', 'errors' => 'object']],
            'auth'        => true, // requires login itself
        ],
        'pathParameters' => ['id' => 'integer'], // shared by all methods
    ],
];
```

Then check the spec (`processwire-openapi`, workflow 3).

## 4. Test

One endpoint, as a logged-in user (cookies are Secure, so HTTPS):

```bash
B=https://pw.ddev.site
curl -sk -c jar -X POST -H 'Content-Type: application/json' -d '{"login":"…","password":"…"}' $B/api/auth/login/ > login.json
T=$(python3 -c 'import json; print(json.load(open("login.json"))["csrf"]["tokenValue"])')
curl -sk -b jar -X PATCH -H "X-CSRF-Token: $T" -H 'Content-Type: application/json' -d '{"status":"paid"}' "$B/api/orders/123/?pretty=1"
```

Also try: as a guest, without the CSRF token, with invalid input (expect 422), with a wrong
method (expect 405). For temporary test users, use the `processwire-auth` smoke test pattern
(name them `zz-*`, always delete them).

After changing ApiRouter itself, run the router smoke test (temporary endpoints, a temporary
installed module and an uninstalled one; always cleaned up):

```bash
.agents/skills/processwire-api-router/scripts/api-router-smoke-test.sh https://pw.ddev.site
```

It checks site and module routes, trailing slashes, `[param]` files and folders, per-method
files with `405` + `Allow`, HEAD, `index.php`, site overrides, `_` files, uninstalled modules,
reserved routes, isolated scope, errors (`422`, `400`, generic `500`), `requireLogin()`, CSRF,
and the routes in the OpenAPI spec.

## 5. Debug a route

| Symptom | Check |
|---|---|
| `404` for a new file | Routes not refreshed (debug off): Modules → Refresh. Name valid? Letters, digits, `-`, `_`, or `[param]`; no `_`/`.` prefix anywhere in the path. Module installed? Config page lists skipped files |
| `404` under `/api/auth/`, `/api/openapi/`, `/api/pw/` | Reserved for Auth, OpenApi, JsonApi; the file is skipped. Pick another path |
| Wrong file runs | Literal segments beat `[param]`; `site/api/` beats module files; see the route table on Modules → API Router |
| `405` | Only method-specific files exist for that URL; the `Allow` header lists the methods |
| `401` / `403` before your code runs | Auth (API key, Require Login → API Router, CSRF): `processwire-auth` skill, workflow 3 |
| `500` | Read the `errors` log (Setup → Logs → errors): `ApiRouter /api/…: message in file:line` |
| Variable undefined in the endpoint | Endpoints get API variables plus `$params`, `$body`, `$method`, `$apiRouter`, `$apiModule`, `$apiClient`; not `$this` or router locals |
| Endpoint missing from the spec | `_`-prefixed name, route not refreshed, or `_openapi.php` lists methods that don't include it |
