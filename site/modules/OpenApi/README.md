# OpenApi

One OpenAPI 3.1 spec for your whole ProcessWire API, with interactive docs.

- **Spec:** `https://your-site/api/openapi/`
- **Docs:** `https://your-site/api/openapi/ui/` ([Scalar](https://github.com/scalar/scalar) by default, or Swagger UI)

The spec combines everything the installed API modules describe:

- **Auth:** login, logout, current user (`/api/auth/*`), the session, API key and CSRF security
  schemes.
- **JsonApi:** every page, file and schema endpoint, and a **typed schema for each template**
  generated from its fields. `ArticlePage.fields.category` is typed as the referenced page,
  `gallery` as a list of repeater items, and so on.
- **ApiRouter:** your custom endpoints, from each module's `api/_openapi.php`.

Use it to browse and try the API, or to generate a typed front-end client:

```bash
npx openapi-typescript ./openapi.json -o src/api/schema.d.ts
```

## Installation

1. Install **Auth** first (required).
2. Copy `OpenApi/` into `site/modules/`, then Admin → Modules → Refresh → install **OpenApi**.

Installing it makes the spec require login (Modules → Auth → **Require Login** → OpenAPI),
because it describes your whole content model. Log in to the admin, then open the docs page.
In the docs, "Try it out" uses your admin session and sends the CSRF token for you.

## Settings

Modules → OpenApi:

- **Docs UI:** Scalar (default) or Swagger UI. Scalar shows the per-template page unions and
  nullable fields more clearly and includes code samples (curl, fetch, PHP, …). Both load from
  cdn.jsdelivr.net at pinned versions; Scalar's telemetry and proxy are turned off.
- **API title** and **description** shown in the docs.

The docs page templates are in `views/` if you want to customize them.

## Adding your own endpoints

Give any autoload module a public `getOpenApi(): array` method that returns OpenAPI `paths`,
`components` and `tags`. OpenApi finds and merges it automatically, and your module keeps
working when OpenApi isn't installed. See [AGENTS.md](AGENTS.md) for the details.
