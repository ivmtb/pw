---
name: processwire-openapi
description: Workflows for the OpenApi module (site/modules/OpenApi) that serves one OpenAPI 3.1 spec for the whole headless ProcessWire API at /api/openapi/ with Scalar docs at /api/openapi/ui/. Use when documenting a new API endpoint (JsonApi, ApiRouter or a custom module), generating TypeScript types or a typed client for a front-end from the spec, checking the spec after changes, or updating the pinned Scalar/Swagger UI version.
---

# ProcessWire OpenAPI workflows

## Source of truth

- `site/modules/OpenApi/AGENTS.md`: how the spec is built and merged, the docs page, settings.
- `site/modules/JsonApi/AGENTS.md` → "OpenAPI": per-template schema names.
- `site/modules/ApiRouter/README.md` → "OpenAPI": the `api/_openapi.php` format.
- `site/modules/Auth/AGENTS.md` → "OpenAPI": security schemes and `getOpenApiSecurity()`.

This skill covers workflows only. If it disagrees with the module docs, the docs win; update
this skill.

## How it fits together

`GET /api/openapi/` is built on every request by merging what each loaded module returns from
a public `getOpenApi(): array` method: Auth (auth endpoints, security schemes), JsonApi (pages
API plus a typed schema per template, generated from the fields) and ApiRouter (endpoints from
each module's `api/_openapi.php`). Security on every operation comes from
`Auth::getOpenApiSecurity()`, so it follows Auth's settings. The spec requires login by default
(Modules → Auth → Require Login → OpenAPI).

---

## 1. Document a new endpoint

Pick the path that matches where the endpoint lives:

| Endpoint | How to document it |
|---|---|
| JsonApi (pages, templates, fields) | Nothing to do: endpoints and per-template schemas are generated. New fieldtype? Add its schema in `JsonApiOpenApi::fieldSchema()` (see `processwire-json-api`, workflow 2) |
| ApiRouter endpoint (`site/api/…` or `site/modules/{Module}/api/…`) | Listed automatically (methods from the file name, summary from its docblock). Add details in `_openapi.php` in the same root folder, keyed by path relative to it (see the `processwire-api-router` skill) |
| Custom module with its own URL hooks | Add a public `getOpenApi(): array` method to the module |

ApiRouter metadata (read without running the endpoint):

```php
<?php namespace ProcessWire;
// site/modules/Shop/api/_openapi.php (keys relative to this api/ folder): metadata only, no side effects
return [
    'cart' => [
        'method'    => 'get',
        'summary'   => 'Current cart',
        'auth'      => true,   // the endpoint requires login itself
        'responses' => [200 => ['total' => 'float', 'items' => 'array']],
    ],
    'cart/add' => [
        'method'      => 'post',
        'summary'     => 'Add a product',
        'requestBody' => ['product' => 'integer', 'qty' => 'integer'],
        'responses'   => [200 => ['total' => 'float'], 422 => ['message' => 'string']],
        // anything the shorthand can't express: a raw OpenAPI operation, merged last
        'operation'   => ['responses' => ['422' => ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ValidationError']]]]]],
    ],
];
```

Custom module:

```php
public function getOpenApi(): array {
	/** @var Auth $auth */
	$auth = $this->wire()->modules->get('Auth');
	$error = ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
	return [
		'tags'  => [['name' => 'Newsletter']],
		'paths' => ['/api/newsletter/subscribe/' => ['post' => [
			'tags'        => ['Newsletter'],
			'summary'     => 'Subscribe an email address',
			'security'    => $auth->getOpenApiSecurity('Newsletter', 'post'),
			'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => [
				'type' => 'object', 'required' => ['email'], 'properties' => ['email' => ['type' => 'string', 'format' => 'email']],
			]]]],
			'responses'   => ['200' => ['description' => 'Subscribed'], '422' => ['description' => 'Invalid email'] + $error],
		]]],
	];
}
```

Rules:

- Set `security` on every operation with `Auth::getOpenApiSecurity($api, $method)`. Register
  the API in `Auth::apis` first (see the `processwire-auth` skill, workflow 4). No root `security`.
- Reuse `#/components/schemas/Error` and `ValidationError`, and Auth's `sessionCookie`,
  `bearerAuth` and `csrfToken` schemes. Don't define your own.
- Use `new \stdClass()` for empty objects (an empty PHP array encodes as `[]`, which is invalid
  for e.g. the anonymous security requirement `{}` and for empty `properties`).
- Schema names are global: prefix custom ones (`ShopCart`, not `Cart`) to avoid clashing with
  per-template schemas (`{Template}Page`, `{Template}Fields`). The first definition wins.
- Then check the spec (workflow 3).

## 2. Generate front-end types

The spec requires login, so download it with a session (or an API key when **Require API Key**
is on), then generate from the file:

```bash
# Session: log in, then download
curl -sk -c jar.txt -X POST -H 'Content-Type: application/json' \
  -d '{"login":"dev@example.com","password":"…"}' https://cms.example.com/api/auth/login/ -o /dev/null
curl -sk -b jar.txt https://cms.example.com/api/openapi/ -o openapi.json
# or with an API key:  curl -s -H "Authorization: Bearer $API_KEY" https://cms.example.com/api/openapi/ -o openapi.json

npx openapi-typescript openapi.json -o src/api/schema.d.ts
```

Use the types:

```ts
import type { components, paths } from './api/schema';
type ArticlePage = components['schemas']['ArticlePage'];
type AnyPage     = components['schemas']['AnyPage'];   // union, narrow with page.template
type Me          = components['schemas']['MeResponse'];

function title(page: AnyPage) {
  if (page.template === 'article') return page.fields.title; // typed as ArticlePage here
}
```

For a typed client, `openapi-fetch` works with the same file:
`createClient<paths>({ baseUrl: 'https://cms.example.com', credentials: 'include' })`, adding
the `X-CSRF-Token` header for writes (see `processwire-json-api`, workflow 1).

Regenerate after changing templates or fields: the spec's `info.version` is the date of the
last module change, and the schemas follow the current fields. Never edit the generated file.

## 3. Check the spec

After changing any `getOpenApi()`, `_openapi.php`, JsonApi field kinds or Auth security:

```bash
# download as in workflow 2, then:
python3 -I .agents/skills/processwire-openapi/scripts/openapi-check.py openapi.json
```

It checks: OpenAPI 3.1 and `info`, path parameters declared and required, responses with
descriptions, `security` on every operation with known schemes and object entries, no dangling
`$ref`, no `[]` where objects are needed, and discriminator mappings matching each template's
`const`. Warnings (unused schemas, a root `security`) don't fail it. Exit code 1 on problems.
It is a structural check, not a full schema validation; for that, run
`npx @redocly/cli lint openapi.json` when network access is fine.

Then open `/api/openapi/ui/` while logged in and try one GET and one PATCH ("Try it").

## 4. Update the docs UI version

Versions are pinned in `OpenApi::docsUis` and loaded from cdn.jsdelivr.net.

1. Pick the newest version that is **at least two weeks old**, so a broken or compromised
   release can't slip in:
   `curl -s https://registry.npmjs.org/@scalar/api-reference | python3 -c "import sys,json; t=json.load(sys.stdin)['time']; print(sorted((v,k) for k,v in t.items() if k[0].isdigit() and '-' not in k)[-15:])"`
2. Check the options used in `views/scalar.php` still exist in that version's `@scalar/types`
   (`telemetry`, `showDeveloperTools`, `persistAuth`, `authentication`, `onBeforeRequest`,
   `defaultHttpClient`, `proxyUrl`), e.g. in `dist/api-reference/*.js` on jsDelivr.
3. Keep `telemetry: false` (Scalar defaults to on), keep `proxyUrl` unset (requests must never
   go through proxy.scalar.com with an admin session), keep `persistAuth: false`.
4. Confirm the file exists: `curl -sI https://cdn.jsdelivr.net/npm/@scalar/api-reference@{version}/dist/browser/standalone.js`.
5. Update the version in `OpenApi::docsUis`, open the docs page and try a GET and a PATCH.

Same steps for Swagger UI (`swagger-ui-dist`), with `views/swagger.php`.
