# JsonApi

PHP API of the JsonApi module: the page operations behind `/api/pw/pages/…`, for other modules
that need the same reading, writing, validation and access control without an HTTP request
(for example, the Mcp module's content tools). HTTP endpoints are documented in
`site/modules/JsonApi/AGENTS.md` and the OpenAPI spec.

```php
/** @var JsonApi $api */
$api = $modules->get('JsonApi');
```

Every method acts as the **current user** (`$user`): page view/edit/add/delete access, field
access (`useRoles`) and publish permission are checked like on the HTTP API. Admin pages and the
trash are never returned. Errors are thrown as `JsonApiException`.

## Methods

| Method | Returns | Description |
|---|---|---|
| `findPages(array $query = [], ?Page $parent = null)` | `array` | Data of `GET /pages/`: `{total, start, limit, count, items}`. Query keys as the query string: `template` (`a\|b`), `parent`, `ancestor` (ID or path), `q`, `status` (`published`, `unpublished`, `all`), `selector` (validated), `sort` (`-created,title`), `limit` (≤200), `start`, `fields` (`"a,b"`, `"*"` or a list). `$parent`: only its children |
| `getPage(int\|string $idOrPath)` | `Page` | Page by ID or path; 404 for missing, admin and trashed pages. Does not check view access |
| `getPageData(Page $page, ?array $fields = ['*'])` | `array` | Data of `GET /pages/{id}/`; `$fields` limits the values (`null`: none). 403 when not viewable |
| `createPage(array $data)` | `Page` | Body of `POST /pages/`: `template`, `parent`, `name?`, `title?`, `published?`, `hidden?`, `fields?`. Returns the saved page (reloaded, output formatting on) |
| `updatePage(Page $page, array $data)` | `Page` | Body of `PATCH /pages/{id}/`: `name?`, `parent?`, `published?`, `hidden?`, `title?`, `fields?` (partial) |
| `trashPage(Page $page)` | `void` | Move to trash (needs delete access) |
| `deletePage(Page $page)` | `void` | Delete permanently (delete access, no children: 409) |
| `canPublish(Template $template)` | `bool` | Whether the user may publish new pages of the template |
| `fieldKind(Field $field)` | `string` | Kind used for reading/writing (`text`, `image`, `repeater`, …). Hookable |
| `getLanguages()` | `array` | The site's languages as `[{name, title, default}]` (`languages` in `GET /api/pw/`); `[]` without LanguageSupport |

Values are read and plain strings written in the current user's language: on an API request, the
`?lang` language Auth applied (default language without it).

Field values in `fields` use the same format as the HTTP API (see "Writing" in `AGENTS.md`):
page references as IDs or paths, options as IDs, values or titles, repeaters as the full list of
`{id?, fields}`. Files are not uploaded here; use the HTTP upload route or add them to the
`Pagefiles` yourself.

## JsonApiException

| Member | Description |
|---|---|
| `getCode()` | HTTP status: 400, 403, 404, 409, 415, 422 |
| `getMessage()` | Message for the client |
| `errors` | `array` of field path => message (422 validation) |

```php
try {
	$page = $api->createPage(['template' => 'article', 'parent' => 1042, 'fields' => ['title' => '']]);
} catch (JsonApiException $e) {
	// 422, ['title' => 'A title or name is required']
	echo $e->getCode(), json_encode($e->errors);
}
```

The Abilities module turns `JsonApiException` into `AbilityException` with the same status
and errors, so ability handlers can call these methods directly.

Source: `site/modules/JsonApi/JsonApi.module.php`.
