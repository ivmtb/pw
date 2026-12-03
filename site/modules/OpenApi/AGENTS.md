# OpenApi

One OpenAPI 3.1 document for all API modules, plus interactive docs (Scalar or Swagger UI).

| URL | Description |
|---|---|
| `GET /api/openapi/` | The spec (JSON). `?pretty=1` for indented output |
| `GET /api/openapi/ui/` | Interactive docs: Scalar (default) or Swagger UI, per the **Docs UI** setting |

Access goes through the Auth module: `Auth::authorizeApiRequest('OpenApi')`. Installing
OpenApi adds it to Auth's **Require Login** list, since the spec describes the whole content
model. Without login, the docs page shows a "Log in" link to the admin instead.

## Docs page

- HTML lives in `views/`: `scalar.php`, `swagger.php` and `login.php`, rendered with
  `$files->render()`. The module file holds no markup.
- The spec is **embedded** in the page (JSON-encoded with `JSON_HEX_*`, so `</script>` in
  labels can't break out). The page needs no second request and doesn't depend on how the UI
  library sends cookies. Because the spec is embedded, the page requires login whenever the
  spec does, and also whenever **Require API Key** is on (a browser can't send a key).
- "Try it" requests use the visitor's admin session; the page embeds the CSRF token and adds
  `X-CSRF-Token` to POST/PATCH/PUT/DELETE requests.
- Libraries load from cdn.jsdelivr.net at exact versions (`OpenApi::docsUis`), each at least
  two weeks old when pinned. Keep that rule when updating.
- Scalar is configured with `telemetry: false` (its default is on), no `proxyUrl` (requests go
  straight to this site, never through proxy.scalar.com), `showDeveloperTools: 'never'` and
  `persistAuth: false`. Keep these when editing `views/scalar.php`.
- With TracyDebugger enabled, superusers also get the Tracy bar appended to the page (dev only).

## How the spec is built

`OpenApi::getSpec()` (hookable) starts with the shared parts and merges in what each
contributing module returns:

1. Base: `openapi`, `info` (title/description from the module config, version = date of the
   last module change), `servers`, and the shared schemas `Error` and `ValidationError`.
2. Contributions from `OpenApi::getProviders()` (hookable): every loaded module with a public
   `getOpenApi(): array` method. Currently:

| Module | Contributes |
|---|---|
| Auth | `/api/auth/*`, `MeResponse`, `CsrfToken`, security schemes `sessionCookie`, `bearerAuth`, `csrfToken`, root `security` |
| JsonApi | `/api/pw/*`, a typed schema per template (`{Template}Page` and `{Template}Fields`), `AnyPage` (discriminated by `template`), repeater item and fieldset schemas, `File`, `Image`, `Option`, `PageRef`, … |
| ApiRouter | Every route in `site/api/` and module `api/` folders: methods from file names, summaries from docblocks, details from `_openapi.php` (see ApiRouter's AGENTS.md) |

Merge rules: paths merge per method, components per name, tags by name, and root `security`
requirements are de-duplicated. If two modules define the same thing, the first one wins
(providers run in alphabetical order).

3. Language: when LanguageSupport is installed, `#/components/parameters/Lang` (`?lang`, an
   enum of the site's language names) is added to every operation that has no `lang`
   parameter of its own. Auth applies `?lang` to every API request, so contributing modules
   don't document it (see "Request language" in `site/modules/Auth/AGENTS.md`).

## Contributing from a module

Add a public method; no interface or dependency is needed, so the module keeps working when
OpenApi isn't installed. Only autoload (loaded) modules are found; hook
`OpenApi::getProviders` to add others.

```php
public function getOpenApi(): array {
	return [
		'tags'  => [['name' => 'Shop']],
		'paths' => [
			'/api/shop/cart/' => ['get' => [
				'tags' => ['Shop'], 'summary' => 'Current cart',
				'responses' => [
					'200' => ['description' => 'Cart', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Cart']]]],
					'401' => ['description' => 'Not authenticated', 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]],
				],
			]],
		],
		'components' => ['schemas' => ['Cart' => ['type' => 'object', 'properties' => ['total' => ['type' => 'number']]]]],
	];
}
```

Reference the shared `Error`/`ValidationError` schemas and Auth's security schemes
(`sessionCookie`, `bearerAuth`, `csrfToken`) instead of defining your own. Set each
operation's `security` with `Auth::getOpenApiSecurity('YourModule', $method)`, so the
requirements follow Auth's settings (the spec has no static root `security`). Write empty
objects as `new \stdClass()` (e.g. the anonymous security requirement `{}`), since an empty
PHP array encodes as `[]`. A provider that throws is skipped and logged.

## Front-end code generation

The spec is meant for tools. For example, TypeScript types:

```bash
npx openapi-typescript https://cms.example.com/api/openapi/ -o src/api/schema.d.ts
```

Then `components['schemas']['ArticlePage']['fields']['category']` is typed from the
template's fields. Since the spec requires login by default, download it while logged in
(or with an API key) and generate from the file.

## Config (Modules → OpenApi)

| Setting | Description |
|---|---|
| Docs UI | `scalar` (default) or `swagger` |
| API title | `info.title`. Default `{host} API` |
| API description | `info.description`, shown at the top of the docs (Markdown) |

## Dependencies

Requires **Auth**, ProcessWire 3.0.200+, PHP 8.0+. ApiRouter skips `/api/openapi/` (reserved route).
