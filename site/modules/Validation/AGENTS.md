# Validation

Utility module: validates request data in custom API endpoints (ApiRouter) with
Laravel-style rule strings, using [somnambulist/validation](https://github.com/somnambulist-tech/validation).
It has no schema, endpoints, abilities or hooks of its own, and does not follow the Blueprint
structure.

Full PHP API: [API.md](API.md). Workflows (create/update/query endpoints, messages, custom
rules, testing, debugging, updating the library): the `processwire-validation` skill
(`.agents/skills/processwire-validation/`).

**Scope.** Use it for input to ApiRouter endpoints (`site/api/`, a module's `api/`) and other
PHP that checks incoming data (imports, hooks). Spreadsheet imports pass their rules to it
through `Spreadsheet::import()` (`processwire-spreadsheet` skill). Abilities validate their input with their own
JSON Schema (`input`); don't use this module there. JsonApi validates page writes from field
settings; don't use it there either.

## Structure

```
site/modules/Validation/
├── Validation.module.php   validate(), check(), make(), rule(), addRule(), factory()
├── classes/Rules/          namespace Validation\Rules: Page, Unique, Integer, Decimal, Numeric,
│                           Boolean, Min, Max, Between (+ SizeMessage trait)
├── messages/en.php         error messages, worded for display under a field ("Required")
├── composer.json           somnambulist/validation, only for updating vendor/
└── vendor/                 somnambulist/validation, committed to git
```

## Usage in an endpoint

```php
<?php namespace ProcessWire;
// site/api/orders.post.php → POST /api/orders/

/**
 * Create an order
 */
$apiRouter->requirePermission('order-create');

$data = $modules->get('Validation')->validate($body, [
	'customer'        => 'required|page:template=customer',
	'email'           => 'required|email|max:255',
	'due'             => 'date',
	'status'          => 'default:open|in:open,paid',
	'items'           => 'required|array|min:1|max:100',
	'items.*.product' => 'required|page:template=product',
	'items.*.qty'     => 'required|integer|min:1',
	'items.*.price'   => 'required|numeric|min:0',
]);

// $data holds only these fields, cast: customer → int, items.*.qty → int, …
```

Invalid input stops the endpoint with **422** (no code needed after the call):

```json
{ "success": false, "message": "Validation failed",
  "errors": { "email": "Must be a valid email address", "items.1.qty": "Required" } }
```

The same shape as JsonApi and Abilities errors, so Office and PWA show it under the field.

## Rules

Separate rules with `|`; parameters follow `:` and are separated by `,`.

| Kind | Rules |
|---|---|
| Presence | `required`, `sometimes` (validate only when sent), `nullable` (null/empty skips the rest), `present`, `prohibited`, `required_if:field,value`, `required_unless`, `required_with:a,b`, `required_without:a,b`, `required_with_all`, `required_without_all`, `prohibited_if`, `prohibited_with`, … |
| Types (cast) | `integer` → int, `float` → float, `numeric` → int or float, `boolean` → bool (accepts 1/0, "true"/"false", "yes"/"no", "on"/"off"); `""` becomes null. `string`, `array` (not cast) |
| Size | `min:n`, `max:n`, `between:a,b`: number value with a numeric type rule, characters for strings, items for arrays, bytes for uploads (`max:2M`). `length:n`, `digits:n`, `digits_between:a,b` |
| Choice | `in:a,b,c`, `not_in:a,b`, `any_of:a,b` (each comma-separated value), `same:field`, `different:field`, `accepted`, `rejected` |
| Format | `email`, `url`, `uuid`, `ip`, `ipv4`, `ipv6`, `json`, `date` (`Y-m-d`) or `date:d.m.Y`, `after:2026-01-01`, `before:…`, `regex:/^[A-Z]{2}\d+$/`, `phone` (E.164), `alpha`, `alpha_num`, `alpha_dash`, `alpha_spaces`, `lowercase`, `uppercase`, `starts_with:x`, `ends_with:x` |
| Arrays | `array_must_have_keys:a,b`, `array_can_only_have_keys:a,b`; nested fields with `items.*.qty` |
| Default | `default:value`: used when the field is empty. Always applied first, so type rules cast it |
| **ProcessWire** | `page[:selector]`: ID of an existing page the user can view (not trashed) that matches the selector; cast to int. `unique:template,field[,exceptId]`: no page of the template (any status) has this value |

Custom check for one field: a closure that returns `true` or an error message:

```php
'code' => ['required', fn($value) => $value === $expected ?: 'Wrong code'],
```

## Rules for writing endpoints

- **Validate first, then use `$data`, not `$body`.** `validate()` returns only the fields
  that have rules, so unknown fields can't reach your code. With `items.*.qty`, the `items`
  array comes back whole; list every item field you read.
- **Every field gets a type rule** (`integer`, `numeric`, `string`, `boolean`, `array`,
  `page`, …). `min`/`max` compare numbers only when a numeric type rule is present; without
  one, `"5"` is a string of length 1.
- **Optional fields** that were not sent come back as `null`. Add `sometimes` if the field
  must stay absent (PATCH: update only what was sent), or `default:value` for a fallback.
- **Updates:** pass the page ID to `unique` so the page doesn't conflict with itself:
  `"unique:customer,email,{$customer->id}"`.
- **`page` checks view access, not edit access.** Check `$page->editable()` (or a
  permission) yourself before changing a referenced page.
- **Selectors in `page`** may contain commas. For values with quotes or pipes, pass the rule as
  an object: `['required', $validation->rule('page', $selector)]`. The same for `in` with
  values from code: `$validation->rule('in')->values($allowed)`.
- **Messages:** keep the defaults (`messages/en.php`). Override one when the wording must be
  specific: third argument `['email:unique' => 'This email is already registered']`.
- **Programming errors are loud:** an unknown rule name (`requird`), an unknown template or
  field in `unique` → `500`, details in the `errors` log.
- **Without throwing:** `check()` returns the errors (empty array when valid), for code that
  adds its own errors or isn't an endpoint.
- **Document the body in `_openapi.php`** (`requestBody`) and add `422` to `responses`. The
  rules aren't read by OpenApi.

## Updating the library

```bash
ddev exec -d /var/www/html/site/modules/Validation composer update --no-dev
```

Then run `.agents/skills/processwire-validation/scripts/validation-smoke-test.sh https://pw.ddev.site`
and commit `vendor/` and `composer.lock`. The module replaces some library rules (`integer`, `number`, `float`,
`numeric`, `boolean`, `min`, `max`, `between`) and all English messages; after a major update,
check that `Validation\Rules` still match the library's `Rule` and `ModifyValue` contracts.
