# Validation

The Validation module validates arrays of input (request bodies, query strings, imported
rows) with Laravel-style rules, using
[somnambulist/validation](https://github.com/somnambulist-tech/validation). It is not
autoloaded; get it when you need it:

```php
$validation = $modules->get('Validation'); // or wire()->modules->get('Validation')
```

Rules and conventions for endpoints: `AGENTS.md`.

---

## Methods

| Method | Returns | Description |
|---|---|---|
| `validate(array $input, array $rules, array $messages = [])` | `array` | Validated data: only fields with rules, cast by type rule. Throws `ApiRouterException` 422 with `errors` (field path → message) when invalid |
| `check(array $input, array $rules, array $messages = [])` | `array` | Errors, field path → first message; empty when valid. Never throws for invalid input |
| `make(array $input, array $rules, array $messages = [])` | `Somnambulist\Components\Validation\Validation` | Validation not yet run, for the library's full API (`validate()`, `fails()`, `errors()`, `getValidData()`, `getInvalidData()`, `setAlias()`) |
| `rule(string $name, mixed ...$params)` | `Somnambulist\Components\Validation\Rule` | A rule as an object, for parameters that don't fit a rule string |
| `addRule(string $name, Rule $rule)` | `void` | Registers a rule for the rest of the request |
| `factory()` | `Somnambulist\Components\Validation\Factory` | The library factory with this module's rules and messages |

Errors from `validate()` and `check()` are keyed by dotted path: `email`, `items.0.qty`.

## Rules

`$rules` maps a field (dotted path, `*` for every item of a list) to a rule string or a list:

```php
[
	'email'       => 'required|email|unique:customer,email',
	'items'       => 'required|array|min:1',
	'items.*.qty' => ['required', 'integer', 'min:1'],
	'status'      => ['required', $validation->rule('in')->values(['open', 'paid'])],
	'code'        => ['required', fn($value) => $value === 'X1' ?: 'Wrong code'],
]
```

A closure rule returns `true` (valid), `false` (generic message) or an error message string.

Rules added or changed by this module:

| Rule | Description |
|---|---|
| `page[:selector]` | Page ID: exists, not in the trash, viewable by the current user (`viewable(false)`), matches the selector if given. Cast to int |
| `unique:template,field[,exceptId]` | No page of the template, in any status, has the value in the field (`name` or a field of the template). `exceptId` ignores that page (updates) |
| `integer` (`number`) | int; numeric strings are cast, `""` → null |
| `float` | float; ints and numeric strings are cast, `""` → null |
| `numeric` | int or float; numeric strings are cast, `""` → null |
| `boolean` | bool; 1/0 and "1", "0", "true", "false", "yes", "no", "on", "off", "y", "n" are cast, `""` → null |
| `min`, `max`, `between` | Library rules with messages by value kind (number, characters, items, file size) |
| `default:value` | Library rule, always applied before the field's other rules |

All other library rules are available unchanged (see `AGENTS.md` for the list). The library's
`exists` and `unique` for Doctrine DBAL are not registered; `unique` is this module's rule.

## Messages

`messages/en.php` replaces the library's English messages. Messages for one call are looked
up in this order: `field:rule`, `field`, then the rule's key:

```php
$validation->validate($body, $rules, [
	'email:unique' => 'This email is already registered',
	'items.*.qty:min' => 'Order at least one',
	'rule.required' => 'Please fill this in',
]);
```

Placeholders: `:attribute` (field path), `:value`, and the rule's parameters (`:min`, `:max`,
`:allowed_values`, `:field`, `:fields`, …).

## Custom rules

```php
use Somnambulist\Components\Validation\Rule;

class Sku extends Rule {
	protected string $message = 'Must be a SKU like AB-1234';
	public function check(mixed $value): bool {
		return is_string($value) && preg_match('/^[A-Z]{2}-\d{4}$/', $value) === 1;
	}
}

$validation->addRule('sku', new Sku());
$validation->validate($body, ['sku' => 'required|sku']);
```

Implement `Somnambulist\Components\Validation\Rules\Contracts\ModifyValue` (`modifyValue($value)`)
for a rule that also changes the value.
