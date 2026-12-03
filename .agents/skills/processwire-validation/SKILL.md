---
name: processwire-validation
description: Workflows for the Validation module (site/modules/Validation) that validates input to custom API endpoints with Laravel-style rule strings (somnambulist/validation), returning 422 with one error per field. Use when writing or changing an ApiRouter endpoint that reads $body or query parameters, choosing rules for a create/update/PATCH endpoint, referencing pages by ID (page:selector), checking for duplicates (unique:template,field), nested lists (items.*.qty), custom messages or custom rules, validating imports or other non-endpoint input, debugging a 422 that shouldn't happen, a 500 from a rule, a value with the wrong type, or updating the library.
---

# Input validation (Validation module)

## Source of truth

- `site/modules/Validation/AGENTS.md`: rule list, conventions, scope.
- `site/modules/Validation/API.md`: methods, module rules, messages, custom rules.
- `site/modules/Validation/messages/en.php`: every error message.
- `processwire-api-router` skill: the endpoint itself (files, access, OpenAPI, testing).

This skill covers workflows only. If it disagrees with those docs, the docs win; update this skill.

## When to use it

| Input comes through | Validate with |
|---|---|
| An ApiRouter endpoint (`site/api/`, a module's `api/`) | **This module** |
| An ability (`site/abilities/`, a module's `abilities/`) | The ability's JSON Schema `input`, not this module |
| JsonApi page writes (`/api/pw/`) | Field settings, done by JsonApi; nothing to add |
| Imports, hooks, CLI scripts | This module's `check()` (returns errors, doesn't throw) |

## The rules

- **Validate first, then work only with `$data`.** Never read `$body` after validating:
  `validate()` returns only fields that have rules, already cast.
- **Every field gets a type rule:** `integer`, `numeric`, `float`, `boolean`, `string`,
  `array`, `page`, `email`, `date`… `min`/`max` compare numbers only with a numeric type rule;
  otherwise they count characters (strings) or items (arrays).
- **Access stays outside validation.** Check permissions before validating
  (`$apiRouter->requirePermission()`). `page` checks *view* access only; check
  `$page->editable()` yourself before changing a referenced page.
- **Default messages.** Override one only when the generic one would confuse the user.
- **Rules aren't documentation.** Describe the body in `_openapi.php` (`requestBody`) and list
  `422` in `responses`.

---

## 1. Validate a create endpoint (POST)

```php
<?php namespace ProcessWire;
// site/api/orders.post.php → POST /api/orders/

/**
 * Create an order
 */
$apiRouter->requirePermission('order-create');

$data = $modules->get('Validation')->validate($body, [
	'customer'        => 'required|page:template=customer',
	'reference'       => 'required|string|max:50|unique:order,order_reference',
	'due'             => 'required|date',
	'status'          => 'default:open|in:open,paid',
	'note'            => 'string|max:2000',
	'items'           => 'required|array|min:1|max:200',
	'items.*.product' => 'required|page:template=product',
	'items.*.qty'     => 'required|integer|min:1',
	'items.*.price'   => 'required|numeric|min:0',
]);

$order = $pages->new([
	'template' => 'order',
	'parent' => '/orders/',
	'title' => $data['reference'],
	'order_customer' => $data['customer'],   // int page ID
	'order_status' => $data['status'],
	'order_note' => $data['note'] ?? '',     // optional and not sent → null
]);
foreach ($data['items'] as $item) {
	// read only the item fields that have rules: product, qty, price
}

$apiRouter->json(['id' => $order->id], 201);
```

Choosing rules per field:

| Field holds | Rules |
|---|---|
| Required text | `required\|string\|max:255` |
| Optional text | `string\|max:2000` (null when not sent) |
| Email | `required\|email\|max:255`, plus `unique:template,field` if it must be unique |
| Count, quantity | `required\|integer\|min:1` |
| Money, measure | `required\|numeric\|min:0` (int or float back) |
| Yes/no | `boolean` or `default:false\|boolean` |
| Choice | `required\|in:open,paid,shipped`; values from code: `$validation->rule('in')->values($list)` |
| Date | `date` (`Y-m-d`), `date:d.m.Y`, plus `after:…`/`before:…` |
| Page reference | `required\|page:template=customer` (int back) |
| Several page references | `'tags' => 'array\|max:20'`, `'tags.*' => 'page:template=tag'` |
| List of objects | `'items' => 'required\|array\|min:1'`, then one rule per item field: `items.*.qty` |
| Depends on another field | `required_if:type,company`, `required_with:street`, `prohibited_if:…` |

## 2. Validate an update (PUT/PATCH)

```php
<?php namespace ProcessWire;
// site/api/customers/[id].patch.php → PATCH /api/customers/{id}/

/**
 * Update a customer
 */
$customer = $pages->get('template=customer, id=' . (int) $params['id']);
if (!$customer->id || !$customer->editable()) throw new ApiRouterException('Customer not found', 404);

$data = $modules->get('Validation')->validate($body, [
	'title' => 'sometimes|required|string|max:255',
	'email' => "sometimes|required|email|unique:customer,email,{$customer->id}",
	'vip'   => 'sometimes|boolean',
]);

$customer->of(false);
if (array_key_exists('title', $data)) $customer->title = $data['title'];
if (array_key_exists('email', $data)) $customer->email = $data['email'];
if (array_key_exists('vip', $data)) $customer->customer_vip = $data['vip'];
$customer->save();
```

- **PATCH: `sometimes` on every field.** Fields that weren't sent stay out of `$data`, so
  only sent fields are written. Without it, a missing optional field comes back as `null`
  and would clear the stored value.
- `sometimes|required`: may be left out, but can't be sent empty.
- **`unique` with the page's ID** as the third parameter, or the record conflicts with itself.
- PUT (full replace) uses the same rules as create, plus the `unique` exception.

## 3. Validate query parameters (GET)

```php
$data = $modules->get('Validation')->validate($input->get->getArray(), [
	'q'      => 'string|max:100',
	'status' => 'in:open,paid,shipped',
	'limit'  => 'default:25|integer|between:1,100',
	'page'   => 'default:1|integer|min:1',
]);
$limit = $data['limit'];   // int
```

Query values are strings; the type rules cast them (`"25"` → `25`, `"true"` → `true`).
Still build selectors with `$sanitizer->selectorValue()` for free text like `q`.

## 4. Custom messages and checks

```php
$data = $validation->validate($body, $rules, [
	'email:unique' => 'This email is already registered',   // field + rule
	'items.*.qty:min' => 'Order at least one',              // list item field + rule
]);
```

One-off checks: a closure in the field's rules, returning `true` or a message:

```php
'vat' => ['required', 'string', fn($v) => $this->vatValid($v) ?: 'Not a valid VAT number'],
```

A check that several endpoints share: a `Rule` class in the module that owns it, registered
before use (`$validation->addRule('vat', new VatRule())`). See API.md → Custom rules.

Checks that need more than one field or the database after validation (stock available,
credit limit): do them after `validate()` and throw the same shape:

```php
if ($data['qty'] > $product->stock) {
	throw new ApiRouterException('Validation failed', 422, ['qty' => "Only {$product->stock} in stock"]);
}
```

Collect several such errors with `check()` + your own, then throw once.

## 5. Validate outside an endpoint

```php
$validation = $this->wire()->modules->get('Validation');
$errors = $validation->check($row, ['email' => 'required|email', 'qty' => 'integer']);
if ($errors) { $this->log("Row $i skipped: " . json_encode($errors)); continue; }
```

`check()` returns errors only. For the cast values, use `make()`:
`$v = $validation->make($row, $rules); $v->validate(); $clean = $v->getValidData();`.

## 6. Test

Over HTTP, with the `processwire-api-router` skill (workflow 4): send the valid body (expect
`2xx`), then each rule broken once (expect `422` with that field in `errors`), an unknown field
(not in the result), and wrong types (`"qty": "abc"`, `"qty": "3"` → `3`).

After changing the module or updating the library, run the smoke test from the ProcessWire root:

```bash
.agents/skills/processwire-validation/scripts/validation-smoke-test.sh https://pw.ddev.site
```

It checks casting, defaults, messages, nested lists, `sometimes`/`nullable`, closures,
`page`, `unique`, loud errors for unknown rules, and (with a base URL) the 422 response of a
temporary endpoint, which it removes afterwards.

## 7. Debug

| Symptom | Check |
|---|---|
| `422` for a value that looks right | The type: `"5"` with `string` is fine but `5` (JSON number) fails `string`; `min:3` without `integer` counts characters. Send the body with `?pretty=1` and read `errors` |
| A field is missing from `$data` | It has no rule, or it has `sometimes` and wasn't sent |
| A field is `null` | Optional and not sent (add `sometimes` or `default:…`), or sent as `""` with a type rule |
| `page` says "Not found" for an existing page | User can't view it (unpublished, access), it's in the trash, or it doesn't match the selector |
| `unique` says "Already exists" on update | The page's own ID is missing as the third parameter |
| `500` "Validator "…" is not registered" | Misspelled rule name, or a custom rule used before `addRule()`. Details in the `errors` log |
| `500` from `unique` | Unknown template or field name in the rule |
| A rule's parameter looks cut off | Parameters split on `,` (except `regex`, `page`). Pass the rule as an object: `$validation->rule('in')->values([...])` |
| `default:10` comes back as `"10"` | Not with this module (defaults run first). The field has no type rule: add `integer` |

## 8. Update the library

```bash
ddev exec -d /var/www/html/site/modules/Validation composer update --no-dev
.agents/skills/processwire-validation/scripts/validation-smoke-test.sh https://pw.ddev.site
```

Read the library's changelog for changes to `Rule`, `ModifyValue`, `Validation::validateAttribute`
or message keys: the module's `classes/Rules/` and `messages/en.php` depend on them. New
library messages fall back to the library's English wording until added to `messages/en.php`.
Commit `vendor/` and `composer.lock`.
