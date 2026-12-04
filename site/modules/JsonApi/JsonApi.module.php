<?php

namespace ProcessWire;

/**
 * JsonApi
 *
 * JSON REST API for ProcessWire pages, templates and fields, built for headless
 * front-ends. Authentication (CORS, API key, login, CSRF) is handled by the Auth
 * module via Auth::authorizeApiRequest(); this module then enforces ProcessWire's
 * own access control on every page, template and field.
 *
 * Endpoints (relative to the prefix, default /api/pw/)
 * ─────────────────────────────────────────────────────────────────────
 *   GET    /                                   endpoint index
 *   GET    /pages/                             list/search pages
 *   POST   /pages/                             create a page
 *   GET    /pages/{id}/                        get a page (also /pages/{path}/)
 *   PATCH  /pages/{id}/                        update a page (PUT is an alias)
 *   DELETE /pages/{id}/                        trash a page (?permanent=1 deletes)
 *   GET    /pages/{id}/children/               list a page's children
 *   POST   /pages/{id}/files/{field}/          upload files (multipart)
 *   DELETE /pages/{id}/files/{field}/{name}/   delete one file
 *   GET    /templates/  /templates/{name}/     template schema
 *   GET    /fields/     /fields/{name}/        field schema
 *   GET    /fields/{name}/options/             selectable values (page reference/options fields)
 *
 * @author Ivan Milincic <ivan@milincic.com>
 * @license MIT
 */
class JsonApi extends WireData implements Module, ConfigurableModule {

	/** Maximum nesting depth for repeaters, FieldsetPage and PageTable (read and write). */
	const maxDepth = 5;

	/** Default and maximum page size for list endpoints. */
	const defaultLimit = 25;
	const maxLimit = 200;

	/** Field kinds that never carry a value (layout, secrets, internal). */
	const noValueKinds = ['fieldsetOpen', 'fieldsetClose', 'tabOpen', 'password', 'cache'];

	/** Field kinds that can be read but not written through the API. */
	const readOnlyKinds = ['comments', 'pageTable', 'other'];

	/** Visibility settings that close the field always or in some state (Inputfield::collapsed*) */
	const closedStates = [
		Inputfield::collapsedYes, Inputfield::collapsedBlank, Inputfield::collapsedPopulated,
		Inputfield::collapsedBlankLocked, Inputfield::collapsedYesLocked,
		Inputfield::collapsedYesAjax, Inputfield::collapsedBlankAjax,
	];

	/** Visibility settings that make the field display-only */
	const lockedStates = [
		Inputfield::collapsedNoLocked, Inputfield::collapsedBlankLocked,
		Inputfield::collapsedYesLocked, Inputfield::collapsedTabLocked,
	];

	/** Built-in kinds; any other kind comes from a fieldKind() hook and is handled by hooks. */
	const builtInKinds = [
		'text', 'textarea', 'richtext', 'email', 'url', 'selector', 'integer', 'float', 'decimal', 'checkbox', 'toggle',
		'datetime', 'options', 'page', 'file', 'image', 'repeater', 'fieldsetPage', 'pageTable', 'comments', 'module',
		'fieldsetOpen', 'fieldsetClose', 'tabOpen', 'password', 'cache', 'other',
	];

	/** Field kinds whose values need the page to exist (have an ID) before they can be set. */
	const deferredKinds = ['repeater', 'fieldsetPage', 'file', 'image'];

	/** Selector keywords clients may not use in the raw `selector` parameter. */
	const forbiddenSelectorKeys = ['include', 'check_access', 'status', 'access'];

	/** Validation errors collected during a write, keyed by field path. */
	protected array $errors = [];

	/** How many levels of page references are expanded with their fields (?depth=, 0-3). */
	protected int $refDepth = 1;

	/** ?translations=1: multi-language values as { language name: value } (see textValue(), formatFile()) */
	protected bool $translations = false;

	/** IDs of the pages currently being expanded, to stop reference cycles. */
	protected array $refChain = [];

	/** Read-only page keys ignored in write requests, so a read response can be sent back. */
	const readOnlyPageKeys = ['id', 'path', 'parentId', 'locked', 'created', 'modified', 'publishedAt', 'createdBy', 'modifiedBy', 'sort', 'numChildren', 'access'];

	/** Image variation sizes from module config: name => [width, height]. */
	protected ?array $imageSizes = null;

	public static function getModuleInfo(): array {
		return [
			'title'    => 'JSON API',
			'version'  => 313,
			'summary'  => 'JSON REST API for pages, templates and fields, built for headless front-ends. Authentication via the Auth module.',
			'author'   => 'Ivan Milincic',
			'singular' => true,
			'autoload' => true,
			'icon'     => 'code-fork',
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.0', 'Auth'],
		];
	}

	public static function getDefaultData(): array {
		return [
			'apiPrefix'  => '/api/pw/',
			'imageSizes' => '',
		];
	}

	public function __construct() {
		parent::__construct();
		foreach (self::getDefaultData() as $key => $value) $this->set($key, $value);
	}

	// ─────────────────────────────────────────────────────────────────
	// Bootstrap and routing
	// ─────────────────────────────────────────────────────────────────

	public function init(): void {
		$this->addHookBefore('ProcessPageView::execute', $this, 'intercept');
	}

	/**
	 * URL prefix including the site root URL, e.g. "/api/pw/" or "/subdir/api/pw/"
	 */
	public function getPrefix(): string {
		$prefix = trim((string) $this->get('apiPrefix') ?: '/api/pw/', '/');
		return rtrim($this->wire()->config->urls->root, '/') . "/$prefix/";
	}

	public function intercept(HookEvent $event): void {
		$prefix = $this->getPrefix();
		$url    = $this->wire()->input->url();

		if (!str_starts_with($url . '/', $prefix) && $url !== rtrim($prefix, '/')) return;

		$event->replace = true;
		$event->return  = '';

		// CORS, preflight, API key, login and CSRF checks. On false, Auth has already responded.
		/** @var Auth $auth */
		$auth = $this->wire()->modules->get('Auth');
		if (!$auth->authorizeApiRequest('JsonApi')) exit;

		$path   = trim(substr($url, strlen(rtrim($prefix, '/'))), '/');
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

		try {
			$depth = $this->wire()->input->get('depth');
			if ($depth !== null) {
				if (!ctype_digit((string) $depth) || (int) $depth > 3) throw new JsonApiException('depth must be 0, 1, 2 or 3', 400);
				$this->refDepth = (int) $depth;
			}
			$this->translations = $this->wire()->input->get->bool('translations');
			$this->dispatch($path === '' ? [] : explode('/', $path), $method);
		} catch (JsonApiException $e) {
			$this->respond($e->getCode(), array_filter([
				'success' => false,
				'message' => $e->getMessage(),
				'errors'  => $e->errors ?: null,
			], fn($v) => $v !== null));
		} catch (WirePermissionException $e) {
			$this->respond(403, ['success' => false, 'message' => 'Access denied']);
		} catch (Wire404Exception $e) {
			$this->respond(404, ['success' => false, 'message' => 'Not found']);
		} catch (\Throwable $e) {
			$this->wire()->log->error('JsonApi: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
			$this->respond(500, ['success' => false, 'message' => 'Server error']);
		}

		exit;
	}

	/**
	 * @param string[] $segments Path segments after the prefix
	 */
	protected function dispatch(array $segments, string $method): void {
		$resource = array_shift($segments) ?? '';

		if ($resource === '') {
			$this->allowMethods($method, ['GET']);
			$this->respond(200, $this->getIndex());
			return;
		}

		match ($resource) {
			'pages'     => $this->routePages($segments, $method),
			'templates' => $this->routeTemplates($segments, $method),
			'fields'    => $this->routeFields($segments, $method),
			default     => throw new JsonApiException('Unknown resource. GET ' . $this->getPrefix() . ' lists all endpoints.', 404),
		};
	}

	/**
	 * @param string[] $segments
	 */
	protected function routePages(array $segments, string $method): void {
		if (!count($segments)) {
			$this->allowMethods($method, ['GET', 'POST']);
			$method === 'GET' ? $this->pageList() : $this->pageCreate();
			return;
		}

		// Non-numeric: page path lookup, GET only (e.g. /pages/about/team/)
		if (!ctype_digit($segments[0])) {
			$this->allowMethods($method, ['GET']);
			$this->pageGet($this->getPageByPath('/' . implode('/', $segments) . '/'));
			return;
		}

		// Files may also be uploaded to a repeater item or FieldsetPage (stored under the admin)
		$id   = (int) array_shift($segments);
		$page = ($segments[0] ?? null) === 'files' ? $this->getFilesPage($id) : $this->getPageById($id);
		$sub  = array_shift($segments);

		if ($sub === null) {
			$this->allowMethods($method, ['GET', 'PATCH', 'PUT', 'DELETE']);
			match ($method) {
				'GET'          => $this->pageGet($page),
				'PATCH', 'PUT' => $this->pageUpdate($page),
				'DELETE'       => $this->pageDelete($page),
			};
		} elseif ($sub === 'children' && !count($segments)) {
			$this->allowMethods($method, ['GET']);
			if (!$page->viewable(false)) throw new JsonApiException('Access denied', 403);
			$this->pageList($page);
		} elseif ($sub === 'files' && count($segments) === 1) {
			$this->allowMethods($method, ['POST']);
			$this->fileUpload($page, $segments[0]);
		} elseif ($sub === 'files' && count($segments) === 2) {
			$this->allowMethods($method, ['DELETE']);
			$this->fileDelete($page, $segments[0], $segments[1]);
		} else {
			throw new JsonApiException('Unknown endpoint', 404);
		}
	}

	/**
	 * @param string[] $segments
	 */
	protected function routeTemplates(array $segments, string $method): void {
		$this->allowMethods($method, ['GET']);
		$this->requireLogin();
		if (count($segments) > 1) throw new JsonApiException('Unknown endpoint', 404);

		if (!count($segments)) {
			$items = [];
			foreach ($this->wire()->templates as $template) {
				/** @var Template $template */
				if ($template->flags & Template::flagSystem) continue;
				$items[] = $this->formatTemplate($template, false);
			}
			$this->respond(200, ['total' => count($items), 'items' => $items]);
			return;
		}

		$template = $this->wire()->templates->get($this->wire()->sanitizer->templateName($segments[0]));
		if (!$template || ($template->flags & Template::flagSystem)) {
			throw new JsonApiException("Template '$segments[0]' not found", 404);
		}
		$this->respond(200, $this->formatTemplate($template, true));
	}

	/**
	 * @param string[] $segments
	 */
	protected function routeFields(array $segments, string $method): void {
		$this->allowMethods($method, ['GET']);
		$this->requireLogin();
		if (count($segments) > 2 || (count($segments) === 2 && $segments[1] !== 'options')) {
			throw new JsonApiException('Unknown endpoint', 404);
		}

		if (!count($segments)) {
			$items = [];
			foreach ($this->wire()->fields as $field) {
				/** @var Field $field */
				if ($field->flags & Field::flagSystem) continue;
				$items[] = $this->formatField($field, null, false);
			}
			$this->respond(200, ['total' => count($items), 'items' => $items]);
			return;
		}

		$field = $this->wire()->fields->get($this->wire()->sanitizer->fieldName($segments[0]));
		if (!$field || ($field->flags & Field::flagSystem && $field->name !== 'title')) {
			throw new JsonApiException("Field '$segments[0]' not found", 404);
		}

		if (isset($segments[1])) {
			$this->fieldOptions($field);
		} else {
			$this->respond(200, $this->formatField($field, null, true));
		}
	}

	// ─────────────────────────────────────────────────────────────────
	// Index
	// ─────────────────────────────────────────────────────────────────

	/**
	 * The site's languages: [{ name, title, default }], empty without LanguageSupport
	 *
	 * `name` is the value for ?lang. `title` is in the request language.
	 */
	public function getLanguages(): array {
		$languages = $this->wire()->languages;
		if (!$languages) return [];
		$out = [];
		foreach ($languages as $language) {
			/** @var Language $language */
			$out[] = ['name' => $language->name, 'title' => (string) $language->getFormatted('title'), 'default' => $language->isDefault()];
		}
		return $out;
	}

	/**
	 * Endpoint index for GET {prefix}
	 */
	public function ___getIndex(): array {
		$p = $this->getPrefix();
		$endpoints = [
			['GET',    "{$p}pages/",                          'List pages. Query: template, parent, ancestor, q, status, selector, sort, limit, start, fields, depth, translations'],
			['POST',   "{$p}pages/",                          'Create a page. Body: { template, parent, name?, title?, published?, hidden?, fields? }'],
			['GET',    "{$p}pages/{id}/",                     'Get a page with its field values. Query: fields, depth (0-3, referenced pages expanded), schema, translations'],
			['GET',    "{$p}pages/{path}/",                   'Get a page by path, e.g. pages/about/team/'],
			['PATCH',  "{$p}pages/{id}/",                     'Update a page (PUT is an alias). Body: { name?, parent?, published?, hidden?, title?, fields? }'],
			['DELETE', "{$p}pages/{id}/",                     'Move a page to the trash. Query: permanent=1 to delete it'],
			['GET',    "{$p}pages/{id}/children/",            'List the children of a page. Same query as pages/'],
			['POST',   "{$p}pages/{id}/files/{field}/",       'Upload files to a file or image field (multipart, "file" or "files[]")'],
			['DELETE', "{$p}pages/{id}/files/{field}/{name}/", 'Delete one file from a file or image field'],
			['GET',    "{$p}templates/",                      'List templates (login required)'],
			['GET',    "{$p}templates/{name}/",               'Template schema: fields with labels, types and rules (login required)'],
			['GET',    "{$p}fields/",                         'List fields (login required)'],
			['GET',    "{$p}fields/{name}/",                  'Field schema (login required)'],
			['GET',    "{$p}fields/{name}/options/",          'Selectable values for page reference and options fields. Query: page, q, limit, start'],
		];

		$out = [
			'name'      => 'ProcessWire JSON API',
			'version'   => $this->wire()->modules->getModuleInfoProperty($this, 'versionStr'),
			'prefix'    => $p,
			'endpoints' => array_map(fn($e) => ['method' => $e[0], 'path' => $e[1], 'description' => $e[2]], $endpoints),
		];

		// Languages for ?lang={name} (applied by Auth to every API request); none without LanguageSupport
		$out['languages'] = $this->getLanguages();

		// Auth endpoints, so a front-end can discover everything from one URL
		$authPath = rtrim($this->wire()->config->urls->root, '/') . Auth::urlPath;
		$out['auth'] = [
			['method' => 'POST', 'path' => "{$authPath}login/",   'description' => 'Log in. Body: { email, password }. Returns user, access and CSRF token'],
			['method' => 'POST', 'path' => "{$authPath}logout/",  'description' => 'Log out. Header: X-CSRF-Token'],
			['method' => 'GET',  'path' => "{$authPath}me/",      'description' => 'Current user and access (roles, permissions, template and field access)'],
			['method' => 'GET',  'path' => "{$authPath}session/", 'description' => 'Whether a user is logged in'],
			['method' => 'GET',  'path' => "{$authPath}csrf/",    'description' => 'CSRF token for state-changing requests'],
		];

		$modules = $this->wire()->modules;

		// OpenAPI spec and interactive docs, when the OpenApi module is installed
		if ($modules->isInstalled('OpenApi')) {
			$out['openapi'] = ['spec' => $modules->get('OpenApi')->url(), 'docs' => $modules->get('OpenApi')->url(true)];
		}

		// Custom ApiRouter routes, when that module is installed
		if ($modules->isInstalled('ApiRouter')) {
			/** @var ApiRouter $router */
			$router = $modules->get('ApiRouter');
			$base   = rtrim($this->wire()->config->urls->root, '/') . '/' . ApiRouter::prefix . '/';
			$routes = [];
			foreach ($router->getRoutes() as $route) {
				$routes[] = [
					'methods' => array_values(array_diff($router->routeMethods($route), ['HEAD'])),
					'path'    => $base . preg_replace('/\[([^\]]+)\]/', '{$1}', $route['path']) . '/',
					'source'  => $route['handlers'][0]['source'],
				];
			}
			$out['routes'] = $routes;
		}

		return $out;
	}

	/**
	 * OpenAPI contribution: endpoints plus a typed schema per template
	 *
	 * Collected by the OpenApi module when it is installed.
	 */
	public function getOpenApi(): array {
		require_once __DIR__ . '/JsonApiOpenApi.php';
		return $this->wire(new JsonApiOpenApi($this))->build();
	}

	// ─────────────────────────────────────────────────────────────────
	// Pages: read
	// ─────────────────────────────────────────────────────────────────

	/**
	 * GET /pages/ and /pages/{id}/children/
	 */
	protected function pageList(?Page $parent = null): void {
		$this->respond(200, $this->findPages($this->wire()->input->get->getArray(), $parent));
	}

	/**
	 * GET /pages/{id}/ and /pages/{path}/
	 */
	protected function pageGet(Page $page): void {
		$data = $this->getPageData($page, $this->requestedFields() ?? ['*']);

		if ($this->wire()->input->get->bool('schema')) {
			$data['schema'] = $this->templateSchema($page->template, $page);
		}

		$this->respond(200, $data);
	}

	/**
	 * POST /pages/
	 */
	protected function pageCreate(): void {
		$page = $this->createPage($this->jsonBody());
		header('Location: ' . $this->getPrefix() . "pages/$page->id/");
		$this->respond(201, $this->formatPageFull($page, ['*']));
	}

	/**
	 * PATCH|PUT /pages/{id}/  (partial update: only the given keys change)
	 */
	protected function pageUpdate(Page $page): void {
		$page = $this->updatePage($page, $this->jsonBody());
		$this->respond(200, $this->formatPageFull($page, ['*']));
	}

	/**
	 * DELETE /pages/{id}/[?permanent=1]
	 */
	protected function pageDelete(Page $page): void {
		$id = $page->id;
		if ($this->wire()->input->get->bool('permanent')) {
			$this->deletePage($page);
			$this->respond(200, ['success' => true, 'id' => $id, 'deleted' => true]);
			return;
		}
		$this->trashPage($page);
		$this->respond(200, ['success' => true, 'id' => $id, 'trashed' => true]);
	}

	// ─────────────────────────────────────────────────────────────────
	// Pages: service methods (PHP API, used by the routes above and by other modules)
	//
	// Each enforces the current user's access exactly like the HTTP API and throws
	// JsonApiException (code = HTTP status, errors = field path => message) on failure.
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Find pages: the data of GET /pages/
	 *
	 * Admin pages and the trash are never returned. Unpublished pages are only returned to
	 * users who can edit them.
	 *
	 * @param array $query Same keys as the query string of GET /pages/: template, parent,
	 *   ancestor, q, status, selector, sort, limit, start, fields (string "a,b", "*", or a list)
	 * @param Page|null $parent Only direct children of this page (GET /pages/{id}/children/)
	 * @return array{total: int, start: int, limit: int, count: int, items: array}
	 * @throws JsonApiException
	 */
	public function findPages(array $query = [], ?Page $parent = null): array {
		$sanitizer = $this->wire()->sanitizer;
		$pages     = $this->wire()->pages;
		$str       = fn(string $key, int $max = 255) => is_scalar($query[$key] ?? null)
			? (string) $sanitizer->text((string) $query[$key], ['maxLength' => $max])
			: '';

		$limit = max(1, min(self::maxLimit, (int) ($query['limit'] ?? 0) ?: self::defaultLimit));
		$start = max(0, (int) ($query['start'] ?? 0));

		$selectors = [];

		// Raw selector for advanced filtering (validated, cannot widen access)
		$raw = $query['selector'] ?? '';
		$raw = is_string($raw) ? trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]/', ' ', $raw), 0, 2048)) : '';
		if ($raw !== '') $selectors[] = $this->validateSelector($raw);

		if ($parent) {
			if (!$parent->viewable(false)) throw new JsonApiException('Access denied', 403);
			$selectors[] = "parent_id=$parent->id";
		} elseif (($p = $str('parent')) !== '') {
			$selectors[] = 'parent_id=' . $this->resolvePageId($p, 'parent');
		}

		if (($a = $str('ancestor')) !== '') {
			$selectors[] = 'has_parent=' . $this->resolvePageId($a, 'ancestor');
		}

		if (($t = $str('template')) !== '') {
			$names = array_filter(array_map([$sanitizer, 'templateName'], explode('|', $t)));
			if (!count($names)) throw new JsonApiException('Invalid template', 400);
			$selectors[] = 'template=' . implode('|', $names);
		}

		if (($q = $str('q', 200)) !== '') {
			$selectors[] = 'title|name%=' . $sanitizer->selectorValue($q);
		}

		// Status: published (default) | unpublished | all. Hidden pages are always included.
		$status = $sanitizer->name($str('status')) ?: 'published';
		if (!in_array($status, ['published', 'unpublished', 'all'], true)) {
			throw new JsonApiException('status must be published, unpublished or all', 400);
		}
		if ($status === 'published') {
			$selectors[] = 'include=hidden';
		} else {
			$selectors[] = 'include=unpublished';
			if ($status === 'unpublished') $selectors[] = 'status&' . Page::statusUnpublished;
		}

		$selectors[] = 'sort=' . $this->sortSelector($str('sort'));
		$selectors[] = "limit=$limit, start=$start";
		$selectors[] = $this->adminExcludeSelector();

		$items = $pages->find(implode(', ', $selectors));

		// Unpublished pages are only visible to users who can edit them
		$total = $items->getTotal();
		if ($status !== 'published') {
			foreach ($items->getArray() as $item) {
				if (!$item->viewable(false)) { $items->remove($item); $total--; }
			}
		}

		$fieldNames = $this->parseFieldList($query['fields'] ?? null);

		return [
			'total'  => max(0, $total),
			'start'  => $start,
			'limit'  => $limit,
			'count'  => $items->count(),
			'items'  => array_map(
				fn(Page $p) => $fieldNames === null
					? $this->formatPage($p)
					: $this->formatPage($p) + ['fields' => $this->formatFieldsOf($p, $fieldNames)],
				array_values($items->getArray())
			),
		];
	}

	/**
	 * A page by ID or path, as long as it is not an admin page or in the trash
	 *
	 * View access is not checked here; getPageData() and the write methods check it.
	 *
	 * @throws JsonApiException 404
	 */
	public function getPage(int|string $idOrPath): Page {
		if (is_int($idOrPath) || ctype_digit($idOrPath)) return $this->getPageById((int) $idOrPath);
		return $this->getPageByPath('/' . trim($idOrPath, '/') . '/');
	}

	/**
	 * Page data as returned by GET /pages/{id}/
	 *
	 * @param string[]|null $fields Field names, ['*'] for all (default), null for none
	 * @throws JsonApiException 403 when the user can't view the page
	 */
	public function getPageData(Page $page, ?array $fields = ['*']): array {
		if (!$page->viewable(false)) throw new JsonApiException('Access denied', 403);
		if ($fields === null) {
			$parent = $page->parent;
			return $this->formatPage($page) + ['parent' => $parent->id ? $this->formatPageRef($parent) : null];
		}
		return $this->formatPageFull($page, $fields);
	}

	/**
	 * Create a page: the body of POST /pages/
	 *
	 * @param array $data template, parent, name?, title?, published?, hidden?, fields?
	 * @return Page The saved page, reloaded with output formatting on
	 * @throws JsonApiException 400, 403, 404 or 422 (errors keyed by field path)
	 */
	public function createPage(array $data): Page {
		$this->errors = [];
		$sanitizer = $this->wire()->sanitizer;

		$this->checkKeys($data, ['template', 'parent', 'name', 'title', 'published', 'hidden', 'fields']);
		$data = $this->withoutReadOnlyKeys($data);

		$templateName = $sanitizer->templateName((string) ($data['template'] ?? ''));
		if ($templateName === '') throw new JsonApiException('"template" is required', 400);
		$template = $this->wire()->templates->get($templateName);
		if (!$template || ($template->flags & Template::flagSystem)) {
			throw new JsonApiException("Template '$templateName' not found", 404);
		}

		if (!isset($data['parent'])) throw new JsonApiException('"parent" is required', 400);
		$parent = $this->getPageById($this->resolvePageId($data['parent'], 'parent'));
		if (!$parent->viewable(false) || !$parent->addable($template)) {
			throw new JsonApiException('Not allowed to add this template here', 403);
		}

		$fields = $this->bodyFields($data);

		$page = $this->wire(new Page($template));
		$page->of(false);
		$page->parent = $parent;

		if (isset($data['name'])) {
			$name = $sanitizer->pageName((string) $data['name'], true);
			if ($name === '') throw new JsonApiException('Invalid "name"', 400, ['name' => 'Not a valid page name']);
			$page->name = $name;
		}

		// Publish only when allowed; unpublished pages need no publish permission
		$canPublish = $this->canPublish($template);
		$published = array_key_exists('published', $data) ? (bool) $data['published'] : $canPublish;
		if ($published && !$canPublish) throw new JsonApiException('Not allowed to publish pages with this template', 403);
		if (!$published) $page->addStatus(Page::statusUnpublished);
		if (!empty($data['hidden'])) $page->addStatus(Page::statusHidden);

		// Required fields (template context) must be present. Fields required only under a
		// condition (requiredIf) are not checked here: the condition isn't evaluated by this API
		foreach ($template->fieldgroup as $field) {
			/** @var Field $field */
			$ctx = $template->fieldgroup->getFieldContext($field) ?: $field;
			if ($ctx->required && !$ctx->requiredIf && !in_array($this->fieldKind($field), self::noValueKinds, true)
				&& !array_key_exists($field->name, $fields)) {
				$this->errors[$field->name] = 'Required';
			}
		}
		if (!isset($data['name']) && $template->fieldgroup->hasField('title') && trim((string) ($fields['title'] ?? '')) === '') {
			$this->errors['title'] = 'A title or name is required';
		}
		$this->throwIfErrors();

		$database = $this->wire()->database;
		$database->beginTransaction();
		try {
			// Phase 1: values that don't need a saved page
			$deferred = $this->applyFields($page, $fields, false);
			$this->throwIfErrors();
			$this->wire()->pages->save($page, ['adjustName' => true]);

			// Phase 2: repeaters, fieldset pages and files need the page ID
			if (count($deferred)) {
				$this->applyFields($page, $deferred, true);
				$this->throwIfErrors();
				$page->save();
			}
			$database->commit();
		} catch (\Throwable $e) {
			if ($database->inTransaction()) $database->rollBack();
			throw $e;
		}

		return $this->reloadPage($page);
	}

	/**
	 * Update a page: the body of PATCH /pages/{id}/ (partial: only the given keys change)
	 *
	 * @param array $data name?, parent?, published?, hidden?, title?, fields?
	 * @return Page The saved page, reloaded with output formatting on
	 * @throws JsonApiException 400, 403 or 422 (errors keyed by field path)
	 */
	public function updatePage(Page $page, array $data): Page {
		$this->errors = [];
		if (!$page->editable()) throw new JsonApiException('Access denied', 403);

		if (!count($data)) throw new JsonApiException('Empty request body', 400);
		// Template change: needs page-template permission and the new template must be allowed
		// under the parent (template family + addable). Fields the new template lacks lose
		// their values when the page is saved, as in the admin.
		$newTemplate = null;
		if (isset($data['template']) && $data['template'] !== $page->template->name) {
			$newTemplate = $this->wire()->templates->get($this->wire()->sanitizer->templateName((string) $data['template']));
			if (!$newTemplate || ($newTemplate->flags & Template::flagSystem)) {
				throw new JsonApiException('Unknown template', 400, ['template' => 'Unknown template']);
			}
		}
		unset($data['template']);
		// "position": place among the siblings (0 = first). Not "sort", which reads return and
		// writes ignore, so a page read from the API can still be sent back unchanged
		$position = null;
		if (array_key_exists('position', $data)) {
			if (!is_int($data['position']) || $data['position'] < 0) {
				throw new JsonApiException('Invalid position', 400, ['position' => 'Expected the position among the siblings: 0, 1, 2…']);
			}
			$position = $data['position'];
			unset($data['position']);
		}
		$this->checkKeys($data, ['name', 'parent', 'published', 'hidden', 'title', 'fields']);
		$data = $this->withoutReadOnlyKeys($data);
		if (!count($data) && $position === null && !$newTemplate) throw new JsonApiException('Empty request body', 400);

		$sanitizer = $this->wire()->sanitizer;
		$fields    = $this->bodyFields($data);
		$page->of(false);

		if (array_key_exists('name', $data)) {
			$name = $sanitizer->pageName((string) $data['name'], true);
			if ($name === '') {
				$this->errors['name'] = 'Not a valid page name';
			} elseif ($name !== $page->name) {
				if (!$page->editable('name')) throw new JsonApiException('Not allowed to rename this page', 403);
				$page->name = $name;
			}
		}

		if (array_key_exists('parent', $data)) {
			$parent = $this->getPageById($this->resolvePageId($data['parent'], 'parent'));
			if ($parent->id !== $page->parent_id) {
				if (!$page->moveable($parent)) throw new JsonApiException('Not allowed to move this page there', 403);
				$page->parent = $parent;
			}
		}

		if (array_key_exists('published', $data)) {
			$published = (bool) $data['published'];
			if ($published === $page->isUnpublished()) {
				if (!$page->publishable()) throw new JsonApiException('Not allowed to publish or unpublish this page', 403);
				$published ? $page->removeStatus(Page::statusUnpublished) : $page->addStatus(Page::statusUnpublished);
			}
		}

		if (array_key_exists('hidden', $data)) {
			(bool) $data['hidden'] ? $page->addStatus(Page::statusHidden) : $page->removeStatus(Page::statusHidden);
		}

		if ($newTemplate) {
			$parent = $page->parent;
			$family = (!count($parent->template->childTemplates) || in_array($newTemplate->id, $parent->template->childTemplates))
				&& (!count($newTemplate->parentTemplates) || in_array($parent->template->id, $newTemplate->parentTemplates));
			if (!$this->wire()->user->hasPermission('page-template', $page) || !$family || !$parent->addable($newTemplate)) {
				throw new JsonApiException("Not allowed to change this page to '$newTemplate->name'", 403, ['template' => 'Not allowed here']);
			}
			$page->template = $newTemplate;
		}

		if ($position !== null) {
			if (!$page->sortable()) throw new JsonApiException('Not allowed to sort this page', 403);
			$sortfield = $page->parent->sortfield();
			if ($sortfield !== 'sort') {
				throw new JsonApiException("Pages here are sorted by '$sortfield', not manually", 409, ['position' => 'Not manually sorted']);
			}
		}

		$this->throwIfErrors();

		$database = $this->wire()->database;
		$database->beginTransaction();
		try {
			$deferred = $this->applyFields($page, $fields, false);
			$this->applyFields($page, $deferred, true);
			$this->throwIfErrors();
			$this->wire()->pages->save($page, ['adjustName' => true]);
			if ($position !== null) $this->movePageTo($page, $position);
			$database->commit();
		} catch (\Throwable $e) {
			if ($database->inTransaction()) $database->rollBack();
			throw $e;
		}

		return $this->reloadPage($page);
	}

	/**
	 * Put a page at a position among its siblings (0 = first) and renumber them 0, 1, 2…
	 */
	protected function movePageTo(Page $page, int $position): void {
		$pages = $this->wire()->pages;
		$ids = $pages->findIDs("parent_id=$page->parent_id, id!=$page->id, include=all, sort=sort, sort=id");
		array_splice($ids, max(0, min(count($ids), $position)), 0, [$page->id]);
		$query = $this->wire()->database->prepare('UPDATE pages SET sort=:sort WHERE id=:id');
		foreach ($ids as $sort => $id) {
			$query->bindValue(':sort', $sort, \PDO::PARAM_INT);
			$query->bindValue(':id', (int) $id, \PDO::PARAM_INT);
			$query->execute();
		}
		$pages->uncache($page);
		$pages->sorted($page, false, count($ids));
	}

	/**
	 * Move a page to the trash (needs delete access)
	 *
	 * @throws JsonApiException 403
	 */
	public function trashPage(Page $page): void {
		if (!$page->trashable()) throw new JsonApiException('Access denied', 403);
		$this->wire()->pages->trash($page);
	}

	/**
	 * Delete a page permanently (needs delete access and no children)
	 *
	 * @throws JsonApiException 403 or 409
	 */
	public function deletePage(Page $page): void {
		if (!$page->deleteable()) throw new JsonApiException('Access denied', 403);
		if ($page->numChildren(false)) throw new JsonApiException('Page has children; delete or move them first', 409);
		$this->wire()->pages->delete($page);
	}

	/**
	 * Whether the current user may publish new pages with this template
	 */
	public function canPublish(Template $template): bool {
		$user = $this->wire()->user;
		return $user->isSuperuser()
			|| !$this->wire()->permissions->has('page-publish')
			|| $user->hasPermission('page-publish', $template);
	}

	// ─────────────────────────────────────────────────────────────────
	// Files
	// ─────────────────────────────────────────────────────────────────

	/**
	 * POST /pages/{id}/files/{field}/  multipart: "file" or "files[]", optional "description"
	 */
	protected function fileUpload(Page $page, string $fieldName): void {
		$field = $this->getFileField($page, $fieldName);

		$name = isset($_FILES['files']) ? 'files' : (isset($_FILES['file']) ? 'file' : '');
		if ($name === '') throw new JsonApiException('Send the file as multipart form data named "file" or "files[]"', 400);

		$page->of(false);
		/** @var Pagefiles $pagefiles */
		$pagefiles = $page->getUnformatted($field->name);
		$maxFiles  = (int) $field->get('maxFiles');
		$replace   = $maxFiles === 1; // single-file fields: a new upload replaces the old file
		$existing  = $this->publishedFiles($pagefiles);

		$upload = new WireUpload($name);
		$this->wire($upload);
		$upload->setDestinationPath($pagefiles->path());
		$upload->setValidExtensions(preg_split('/[\s,]+/', strtolower((string) $field->get('extensions')), -1, PREG_SPLIT_NO_EMPTY));
		if ($maxFiles > 0) $upload->setMaxFiles($replace ? 1 : max(0, $maxFiles - count($existing)));
		if ($maxFiles > 1 && count($existing) >= $maxFiles) {
			throw new JsonApiException("This field holds at most $maxFiles files", 400);
		}
		$maxSize = (int) $field->get('maxFilesize');
		if ($maxSize > 0) $upload->setMaxFileSize($maxSize);
		$upload->setOverwrite(false);

		$filenames = $upload->execute();
		$errors    = $upload->getErrors(true);
		if (!count($filenames)) {
			throw new JsonApiException('Upload failed', 400, ['file' => $errors ? implode(' ', $errors) : 'No file received']);
		}

		$description = (string) $this->wire()->input->post->text('description');
		$isImage     = $this->fieldKind($field) === 'image';

		try {
			foreach ($filenames as $filename) {
				$path = $pagefiles->path() . $filename;
				if ($isImage) $this->resizeToFieldMax($field, $path);
				$pagefiles->add($path);
				$file = $pagefiles->last();
				if ($description !== '') $file->description = $description;
			}
			if ($replace) foreach ($existing as $old) $pagefiles->delete($old);
			$page->save($field->name);
		} catch (\Throwable $e) {
			foreach ($filenames as $filename) {
				if (is_file($pagefiles->path() . $filename)) $this->wire()->files->unlink($pagefiles->path() . $filename);
			}
			throw $e;
		}

		$page = $this->reloadPage($page);
		$this->respond(201, array_filter([
			'success'  => true,
			'field'    => $field->name,
			'value'    => $this->formatFieldValue($page, $field, 0),
			'warnings' => $errors ?: null,
		], fn($v) => $v !== null));
	}

	/**
	 * DELETE /pages/{id}/files/{field}/{basename}/
	 */
	protected function fileDelete(Page $page, string $fieldName, string $basename): void {
		$field = $this->getFileField($page, $fieldName);
		$page->of(false);
		/** @var Pagefiles $pagefiles */
		$pagefiles = $page->getUnformatted($field->name);
		$file = $pagefiles->get($this->wire()->sanitizer->filename($basename));
		if (!$file) throw new JsonApiException("File '$basename' not found", 404);
		$pagefiles->delete($file);
		$page->save($field->name);
		$this->respond(200, ['success' => true, 'field' => $field->name, 'deleted' => $file->basename]);
	}

	/**
	 * File or image field on the page that the user may edit
	 */
	protected function getFileField(Page $page, string $fieldName): Field {
		// In template context: extensions, maxFiles, maxFilesize and image limits may be overridden per template
		$field = $page->template->fieldgroup->getField($this->wire()->sanitizer->fieldName($fieldName), true);
		if (!$field || !in_array($this->fieldKind($field), ['file', 'image'], true)) {
			throw new JsonApiException("'$fieldName' is not a file or image field on this page", 404);
		}
		$editable = $page instanceof RepeaterPage
			? $page->getForPageRoot()->editable() && $this->fieldEditable($page, $field)
			: $page->editable($field->name);
		if (!$editable) throw new JsonApiException('Access denied', 403);
		return $field;
	}

	/**
	 * Page for the files routes: any page getPageById() returns, or a repeater item /
	 * FieldsetPage whose owning page is not an admin page (edit access is checked per field)
	 */
	protected function getFilesPage(int $id): Page {
		$page = $id > 0 ? $this->wire()->pages->get($id) : null;
		if ($page instanceof RepeaterPage) {
			$root = $page->getForPageRoot();
			if (!$root || !$root->id || $this->isAdminPage($root)) throw new JsonApiException('Page not found', 404);
			return $page;
		}
		return $this->getPageById($id);
	}

	/**
	 * Downscale an uploaded image to the field's maxWidth/maxHeight, as the admin does
	 */
	protected function resizeToFieldMax(Field $field, string $path): void {
		$maxWidth  = (int) $field->get('maxWidth');
		$maxHeight = (int) $field->get('maxHeight');
		if (!$maxWidth && !$maxHeight) return;
		$info = @getimagesize($path);
		if (!$info) return;
		if (($maxWidth && $info[0] > $maxWidth) || ($maxHeight && $info[1] > $maxHeight)) {
			$sizer = new ImageSizer($path, ['upscaling' => false, 'cropping' => false]);
			$this->wire($sizer);
			$sizer->resize($maxWidth ?: 0, $maxHeight ?: 0);
		}
	}

	// ─────────────────────────────────────────────────────────────────
	// Field values: read
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Field values of a page as a name => value map
	 *
	 * @param string[]|null $only Field names to include, ['*'] or null for all
	 */
	protected function formatFields(Page $page, int $depth, ?array $only = null): object {
		$out = [];
		foreach ($page->template->fieldgroup as $field) {
			/** @var Field $field */
			if ($only !== null && $only !== ['*'] && !in_array($field->name, $only, true)) continue;
			if ($page instanceof RepeaterPage && str_starts_with($field->name, 'repeater_')) continue;
			if (in_array($this->fieldKind($field), self::noValueKinds, true)) continue;
			if (!$this->fieldViewable($page, $field)) continue;
			$out[$field->name] = $this->formatFieldValue($page, $field, $depth);
		}
		return (object) $out;
	}

	/**
	 * One field value converted for JSON
	 */
	public function ___formatFieldValue(Page $page, Field $field, int $depth): mixed {
		$name = $field->name;
		$kind = $this->fieldKind($field);

		switch ($kind) {
			case 'repeater':
				$items = [];
				if ($depth >= self::maxDepth) return [];
				foreach ($page->getFormatted($name) as $item) {
					/** @var RepeaterPage $item */
					$row = ['id' => $item->id];
					if ((int) $field->get('repeaterDepth') > 0) $row['depth'] = (int) $item->depth;
					$row['fields'] = $this->formatFields($item, $depth + 1);
					$items[] = $row;
				}
				return $items;

			case 'fieldsetPage':
				$value = $page->getFormatted($name);
				return $value instanceof Page && $depth < self::maxDepth
					? ['id' => $value->id, 'fields' => $this->formatFields($value, $depth + 1)]
					: null;

			case 'pageTable':
				$items = [];
				foreach ($page->getFormatted($name) as $item) {
					if (!$item->viewable(false)) continue;
					$items[] = $this->formatValuePage($item, $depth, false);
				}
				return $items;

			case 'page':
				$value = $page->getFormatted($name);
				$refs  = $value instanceof PageArray ? $value->getArray() : ($value instanceof Page && $value->id ? [$value] : []);
				$items = [];
				foreach ($refs as $ref) {
					if (!$ref->viewable(false) || $this->isAdminPage($ref)) continue;
					$items[] = $this->formatValuePage($ref, $depth);
				}
				return $this->isMultiple($field) ? $items : ($items[0] ?? null);

			case 'file':
			case 'image':
				$files = $this->publishedFiles($page->getUnformatted($name));
				$items = array_map(fn(Pagefile $f) => $this->formatFile($f), $files);
				return $this->isMultiple($field) ? $items : ($items[0] ?? null);

			case 'options':
				$value = $page->getFormatted($name);
				$items = [];
				if ($value instanceof WireArray) {
					foreach ($value as $option) {
						$items[] = ['id' => (int) $option->id, 'value' => (string) $option->value, 'title' => (string) $option->title];
					}
				}
				return $this->isMultiple($field) ? $items : ($items[0] ?? null);

			case 'comments':
				$items = [];
				foreach ($page->getFormatted($name) as $comment) {
					if ((int) $comment->status < 1) continue; // approved (1) or featured (2) only
					$items[] = [
						'id'       => (int) $comment->id,
						'parentId' => (int) $comment->parent_id ?: null,
						'cite'     => (string) $comment->cite,
						'website'  => (string) $comment->website ?: null,
						'text'     => (string) $comment->text,
						'created'  => date('c', (int) $comment->created),
						'stars'    => $comment->stars ? (int) $comment->stars : null,
						'upvotes'  => (int) $comment->upvotes,
						'downvotes' => (int) $comment->downvotes,
					];
				}
				return $items;

			case 'datetime':
				$value = $page->getUnformatted($name);
				return $value === '' || $value === null || $value === 0 ? null : date('c', (int) $value);

			case 'checkbox':
				return (bool) $page->getUnformatted($name);

			case 'toggle':
				$value = $page->getUnformatted($name);
				if ($value === '' || $value === null) return null;
				return (int) $value === 2 ? 'other' : (bool) (int) $value;

			case 'integer':
				$value = $page->getUnformatted($name);
				return $value === '' || $value === null ? null : (int) $value;

			case 'float':
				$value = $page->getUnformatted($name);
				return $value === '' || $value === null ? null : (float) $value;

			case 'decimal':
				$value = $page->getUnformatted($name);
				return $value === '' || $value === null ? null : (string) $value; // string keeps precision

			case 'text':
			case 'textarea':
			case 'richtext':
				return $this->textValue($page, $field);

			case 'email':
			case 'url':
			case 'selector':
				return (string) $page->getUnformatted($name);

			case 'module':
				$value = $page->getFormatted($name);
				return $value instanceof Module ? $value->className() : ($value ? (string) $value : null);
		}

		return $this->formatGeneric($page->getFormatted($name), $depth);
	}

	/**
	 * Text value without HTML entity encoding
	 *
	 * Fields using TextformatterEntities return their raw value, since JSON clients do
	 * their own escaping. Other fields (rich text, Markdown) return their formatted value.
	 * With ?translations=1, a multi-language field returns every language (textTranslations()),
	 * unless $translatable is false (page and reference `title`, which stay display strings).
	 */
	protected function textValue(Page $page, Field $field, bool $translatable = true): string|object {
		if ($translatable && $this->translations && $field->type instanceof FieldtypeLanguageInterface && $this->wire()->languages) {
			return $this->textTranslations($page, $field);
		}
		$formatters = (array) $field->get('textformatters');
		return in_array('TextformatterEntities', $formatters, true)
			? (string) $page->getUnformatted($field->name)
			: (string) $page->getFormatted($field->name);
	}

	/**
	 * ?translations=1: a multi-language field's stored value in every language
	 *
	 * { "default": "…", "es": "…" }, the shape PATCH accepts. Values are the stored ones
	 * (unformatted, no fallback): an empty translation is "", not the default language's text.
	 */
	protected function textTranslations(Page $page, Field $field): object {
		$value = $page->getUnformatted($field->name);
		$out = [];
		foreach ($this->wire()->languages as $language) {
			/** @var Language $language */
			$out[$language->name] = $value instanceof LanguagesValueInterface
				? (string) $value->getLanguageValue($language->id)
				: ($language->isDefault() ? (string) $value : '');
		}
		return (object) $out;
	}

	/**
	 * Fallback conversion for values of fieldtypes this module doesn't know
	 */
	protected function formatGeneric(mixed $value, int $depth): mixed {
		if ($value === null || is_scalar($value)) return $value;
		if ($value instanceof Page) return $value->id ? $this->formatPageRef($value) : null;
		if ($value instanceof Pagefile) return $this->formatFile($value);
		if ($depth >= self::maxDepth) return null;
		if ($value instanceof WireArray) {
			return array_values(array_map(fn($v) => $this->formatGeneric($v, $depth + 1), $value->getArray()));
		}
		if ($value instanceof WireData) {
			return (object) array_map(fn($v) => $this->formatGeneric($v, $depth + 1), $value->getArray());
		}
		if (is_array($value)) return array_map(fn($v) => $this->formatGeneric($v, $depth + 1), $value);
		if ($value instanceof \Stringable) return (string) $value;
		return null;
	}

	protected function formatFile(Pagefile $file): array {
		$data = [
			'url'         => $file->httpUrl(),
			'basename'    => $file->basename,
			'description' => $this->translations && $this->wire()->languages
				? (object) $file->description(true, true)
				: (string) $file->description,
			'tags'        => array_values(array_filter(explode(' ', (string) $file->tags))),
			'ext'         => $file->ext,
			'filesize'    => (int) $file->filesize,
			'modified'    => date('c', (int) $file->modified),
		];

		if ($file instanceof Pageimage) {
			$data['width']  = (int) $file->width;
			$data['height'] = (int) $file->height;
			$focus = $file->focus();
			$data['focus']  = ['top' => (float) $focus['top'], 'left' => (float) $focus['left'], 'zoom' => (int) $focus['zoom']];
			$variations = [];
			foreach ($this->getImageSizes() as $sizeName => [$width, $height]) {
				try {
					$variations[$sizeName] = $file->size($width, $height)->httpUrl();
				} catch (\Throwable $e) {
					$variations[$sizeName] = null;
				}
			}
			$data['variations'] = (object) $variations;
		}

		return $data;
	}

	/**
	 * Pagefiles without temporary (unsaved) uploads, as a list
	 *
	 * @return Pagefile[]
	 */
	protected function publishedFiles(mixed $value): array {
		if (!$value instanceof Pagefiles) return [];
		return array_values(array_filter($value->getArray(), fn(Pagefile $f) => !$f->isTemp()));
	}

	// ─────────────────────────────────────────────────────────────────
	// Field values: write
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Set field values on a page, collecting errors in $this->errors
	 *
	 * @param array $values name => value
	 * @param bool $deferredPhase False: set values that don't need a saved page and return the rest.
	 *                            True: set all given values.
	 * @return array Values deferred to the second phase (empty in the deferred phase)
	 */
	protected function applyFields(Page $page, array $values, bool $deferredPhase, string $path = '', int $depth = 0): array {
		$deferred  = [];
		$sanitizer = $this->wire()->sanitizer;
		$isItem    = $page instanceof RepeaterPage;

		foreach ($values as $key => $value) {
			$key       = (string) $key;
			$errorKey  = $path . $key;
			$field     = $page->template->fieldgroup->getField($sanitizer->fieldName($key), true); // template context

			if (!$field || ($isItem && str_starts_with($field->name, 'repeater_'))) {
				$this->errors[$errorKey] = 'Unknown field';
				continue;
			}

			$kind = $this->fieldKind($field);
			if (in_array($kind, self::noValueKinds, true) || in_array($kind, self::readOnlyKinds, true)) {
				$this->errors[$errorKey] = 'Field is read-only in this API';
				continue;
			}
			if (!$this->fieldEditable($page, $field)) {
				$this->errors[$errorKey] = 'Not allowed to edit this field';
				continue;
			}
			// Required in this template's context: can't be emptied (create checks presence too)
			if ($field->required && !$field->requiredIf && ($value === null || $value === [] || (is_string($value) && trim($value) === ''))) {
				$this->errors[$errorKey] = 'Required';
				continue;
			}
			if (!$deferredPhase && in_array($kind, self::deferredKinds, true) && $page->isNew()) {
				$deferred[$key] = $value;
				continue;
			}

			$this->setFieldValue($page, $field, $kind, $value, $errorKey, $depth);
		}

		return $deferred;
	}

	/**
	 * Validate and set one field value
	 */
	public function ___setFieldValue(Page $page, Field $field, string $kind, mixed $value, string $errorKey, int $depth): void {
		$name = $field->name;
		$error = function (string $message) use ($errorKey) { $this->errors[$errorKey] = $message; };

		switch ($kind) {
			case 'text':
			case 'textarea':
			case 'richtext':
			case 'email':
			case 'url':
			case 'selector':
				if ($value === null) $value = '';
				if (is_array($value) && $field->type instanceof FieldtypeLanguageInterface) {
					$this->setLanguageValues($page, $field, $value, $error);
					return;
				}
				if (!is_string($value) && !is_int($value) && !is_float($value)) { $error('Expected a string'); return; }
				$value = (string) $value;
				if ($kind === 'email' && $value !== '' && $this->wire()->sanitizer->email($value) === '') { $error('Not a valid email address'); return; }
				$page->set($name, $value);
				return;

			case 'integer':
				if ($value === null || $value === '') { $page->set($name, ''); return; }
				if (filter_var($value, FILTER_VALIDATE_INT) === false) { $error('Expected an integer'); return; }
				$value = (int) $value;
				$min = $field->get('min'); $max = $field->get('max');
				if ($min !== null && $min !== '' && $value < $min) { $error("Must be at least $min"); return; }
				if ($max !== null && $max !== '' && $value > $max) { $error("Must be at most $max"); return; }
				$page->set($name, $value);
				return;

			case 'float':
			case 'decimal':
				if ($value === null || $value === '') { $page->set($name, ''); return; }
				if (!is_numeric($value)) { $error('Expected a number'); return; }
				$page->set($name, $kind === 'decimal' ? (string) $value : (float) $value);
				return;

			case 'checkbox':
				if (!is_bool($value) && !in_array($value, [0, 1, '0', '1'], true)) { $error('Expected true or false'); return; }
				$page->set($name, $value ? 1 : 0);
				return;

			case 'toggle':
				$map = [true => 1, false => 0];
				if ($value === null) { $page->set($name, ''); return; }
				if ($value === 'other') { $page->set($name, 2); return; }
				if (!is_bool($value)) { $error('Expected true, false, "other" or null'); return; }
				$page->set($name, $map[$value]);
				return;

			case 'datetime':
				if ($value === null || $value === '') { $page->set($name, ''); return; }
				$ts = is_int($value) ? $value : (is_string($value) ? strtotime($value) : false);
				if ($ts === false) { $error('Expected an ISO 8601 date or Unix timestamp'); return; }
				$page->set($name, $ts);
				return;

			case 'options':
				$ids = $this->resolveOptionIds($field, $value, $error);
				if ($ids === null) return;
				if (!$this->isMultiple($field) && count($ids) > 1) { $error('Only one option allowed'); return; }
				$page->set($name, $ids);
				return;

			case 'page':
				$refs = $this->resolvePageRefs($value, $error);
				if ($refs === null) return;
				foreach ($refs as $ref) {
					// Same rules as the admin: parent, templates and selector configured on the field
					if (!$field->type->isValidPage($ref, $field, $page)) {
						$error("Page $ref->id ($ref->path) is not selectable in this field");
						return;
					}
				}
				if (!$this->isMultiple($field) && count($refs) > 1) { $error('Only one page allowed'); return; }
				$page->set($name, $this->isMultiple($field) ? $refs : ($refs[0] ?? null));
				return;

			case 'module':
				if ($value === null || $value === '') { $page->set($name, 0); return; }
				if (!is_string($value) || !$this->wire()->modules->isInstalled($value)) { $error('Unknown module'); return; }
				$page->set($name, $value);
				return;

			case 'repeater':
				$this->setRepeaterValue($page, $field, $value, $errorKey, $depth);
				return;

			case 'fieldsetPage':
				if (!is_array($value) || !is_array($value['fields'] ?? null) || (array_is_list($value['fields']) && count($value['fields']))) {
					$error('Expected { fields: { … } }'); return;
				}
				$extra = array_diff(array_keys($value), ['id', 'fields']);
				if ($extra) { $error('Unknown keys: ' . implode(', ', $extra)); return; }
				if ($depth >= self::maxDepth) { $error('Nested too deeply'); return; }
				/** @var Page $item */
				$item = $page->getUnformatted($name);
				$item->of(false);
				$this->applyFields($item, $value['fields'], true, "$errorKey.", $depth + 1);
				if (!$this->errors) $item->save();
				return;

			case 'file':
			case 'image':
				$this->setFilesValue($page, $field, $value, $errorKey);
				return;
		}

		$error(in_array($kind, self::builtInKinds, true)
			? 'Unsupported field type'
			: "No setFieldValue hook handles kind '$kind'");
	}

	/**
	 * Report a validation error for a field path (for setFieldValue hooks)
	 *
	 * Any error makes the write fail with 422 and roll back.
	 */
	public function addError(string $path, string $message): void {
		$this->errors[$path] = $message;
	}

	/**
	 * Set a multi-language text value from { "default": "...", "de": "..." }
	 */
	protected function setLanguageValues(Page $page, Field $field, array $values, callable $error): void {
		$languages = $this->wire()->languages;
		if (!$languages) { $error('Multi-language values need LanguageSupport'); return; }
		foreach ($values as $langName => $text) {
			$language = $languages->get((string) $langName);
			if (!$language || !$language->id) { $error("Unknown language '$langName'"); return; }
			if (!is_string($text) && $text !== null) { $error("Expected a string for language '$langName'"); return; }
		}
		foreach ($values as $langName => $text) {
			$page->setLanguageValue($languages->get((string) $langName), $field->name, (string) $text);
		}
	}

	/**
	 * Repeater: full list of items in order. { id } updates an item, no id adds one,
	 * items left out are removed.
	 */
	protected function setRepeaterValue(Page $page, Field $field, mixed $value, string $errorKey, int $depth): void {
		if ($value === null) $value = [];
		if (!is_array($value) || !array_is_list($value)) { $this->errors[$errorKey] = 'Expected a list of items'; return; }
		if ($depth >= self::maxDepth) { $this->errors[$errorKey] = 'Nested too deeply'; return; }

		/** @var RepeaterPageArray $items */
		$items    = $page->getUnformatted($field->name);
		$keep     = [];
		$allowDepth = (int) $field->get('repeaterDepth');

		foreach ($value as $index => $row) {
			$rowKey = "$errorKey.$index";
			if (!is_array($row) || array_is_list($row) && count($row)) { $this->errors[$rowKey] = 'Expected an object { id?, fields }'; continue; }
			$extra = array_diff(array_keys($row), ['id', 'fields', 'depth']);
			if ($extra) { $this->errors[$rowKey] = 'Unknown keys: ' . implode(', ', $extra); continue; }

			if (isset($row['id'])) {
				$item = $items->get('id=' . (int) $row['id']);
				if (!$item) { $this->errors["$rowKey.id"] = 'No such item in this field'; continue; }
			} else {
				$item = $items->getNewItem();
				// Save new items before setting fields: nested repeaters need the item's ID,
				// or ProcessWire stores them under a stray "for-page-0" holder page.
				// The surrounding transaction undoes this if validation fails.
				if (!$item->id) $item->save();
			}

			$item->of(false);
			$fields = $row['fields'] ?? [];
			if (!is_array($fields) || array_is_list($fields) && count($fields)) { $this->errors["$rowKey.fields"] = 'Expected an object of field values'; continue; }
			$this->applyFields($item, $fields, true, "$rowKey.", $depth + 1);

			if (array_key_exists('depth', $row)) {
				$d = $row['depth'];
				if (!is_int($d) || $d < 0 || $d > $allowDepth) { $this->errors["$rowKey.depth"] = "Expected an integer from 0 to $allowDepth"; continue; }
				$item->depth = $d;
			}

			// Publish the item (RepeaterPage keeps its statusOn flag in sync)
			$item->removeStatus(Page::statusUnpublished);
			$item->removeStatus(Page::statusHidden);
			$item->sort = $index;
			$keep[spl_object_id($item)] = $item; // new items may not have an ID yet
		}

		if ($this->errors) return;

		$keepIds = [];
		foreach ($keep as $item) {
			$item->save();
			$keepIds[$item->id] = true;
			if (!$items->has($item)) $items->add($item);
		}

		// Remove items not in the request (including unused "ready" items), then apply order
		foreach ($items->getArray() as $item) {
			if (!isset($keepIds[$item->id])) $items->remove($item);
		}
		$items->sort('sort');
		$page->set($field->name, $items);
		$page->trackChange($field->name);
	}

	/**
	 * Files: list of { basename, description?, tags? } for existing files, in order.
	 * Files left out are deleted. New files are uploaded with POST /pages/{id}/files/{field}/.
	 */
	protected function setFilesValue(Page $page, Field $field, mixed $value, string $errorKey): void {
		if ($value === null) $value = [];
		if (!$this->isMultiple($field) && is_array($value) && !array_is_list($value)) $value = [$value];
		if (!is_array($value) || !array_is_list($value)) { $this->errors[$errorKey] = 'Expected a list of { basename, description?, tags? }'; return; }

		/** @var Pagefiles $pagefiles */
		$pagefiles = $page->getUnformatted($field->name);
		$keep = [];

		foreach ($value as $index => $row) {
			$rowKey = "$errorKey.$index";
			if (!is_array($row) || !isset($row['basename'])) { $this->errors[$rowKey] = 'Expected { basename, description?, tags? }'; continue; }
			$extra = array_diff(array_keys($row), ['basename', 'description', 'tags', 'url', 'ext', 'filesize', 'modified', 'width', 'height', 'focus', 'variations']);
			if ($extra) { $this->errors[$rowKey] = 'Unknown keys: ' . implode(', ', $extra); continue; }
			$file = $pagefiles->get((string) $row['basename']);
			if (!$file) { $this->errors["$rowKey.basename"] = 'No such file; upload new files with POST .../files/' . $field->name . '/'; continue; }

			if (array_key_exists('description', $row)) {
				if (is_array($row['description']) && $this->wire()->languages) {
					foreach ($row['description'] as $langName => $text) {
						$language = $this->wire()->languages->get((string) $langName);
						if (!$language || !$language->id) { $this->errors["$rowKey.description"] = "Unknown language '$langName'"; continue 2; }
						$file->description($language, (string) $text);
					}
				} elseif (is_string($row['description']) || $row['description'] === null) {
					$file->description = (string) $row['description'];
				} else {
					$this->errors["$rowKey.description"] = 'Expected a string';
					continue;
				}
			}
			if (array_key_exists('tags', $row) && $row['tags'] !== [] && $row['tags'] !== null && !$field->get('useTags')) {
				$this->errors["$rowKey.tags"] = 'Tags are not enabled for this field';
				continue;
			}
			if (array_key_exists('tags', $row)) {
				$tags = $row['tags'];
				if (is_array($tags)) $tags = implode(' ', array_map('strval', $tags));
				if (!is_string($tags) && $tags !== null) { $this->errors["$rowKey.tags"] = 'Expected a list of strings'; continue; }
				$file->tags = (string) $tags;
			}
			$file->sort = $index;
			$keep[$file->basename] = $file;
		}

		if ($this->errors) return;

		foreach ($this->publishedFiles($pagefiles) as $file) {
			if (!isset($keep[$file->basename])) $pagefiles->delete($file);
		}
		$pagefiles->sort('sort');
		$page->trackChange($field->name);
	}

	/**
	 * Option IDs from IDs, values, titles or { id } objects
	 *
	 * @return int[]|null Null when invalid (error reported)
	 */
	protected function resolveOptionIds(Field $field, mixed $value, callable $error): ?array {
		if ($value === null) return [];
		$values = is_array($value) && array_is_list($value) ? $value : [$value];
		/** @var SelectableOptionManager $manager */
		$manager = $this->wire()->modules->get('SelectableOptionManager');
		$options = $manager->getOptions($field);
		$ids = [];
		foreach ($values as $v) {
			if (is_array($v)) $v = $v['id'] ?? null;
			$match = null;
			foreach ($options as $option) {
				if ((is_int($v) || ctype_digit((string) $v)) && (int) $v === (int) $option->id) { $match = $option; break; }
				if (is_string($v) && ($v === (string) $option->value || $v === (string) $option->title)) { $match = $option; break; }
			}
			if (!$match) { $error('Unknown option: ' . json_encode($v)); return null; }
			$ids[] = (int) $match->id;
		}
		return array_values(array_unique($ids));
	}

	/**
	 * Pages from IDs, paths or { id } objects; each must exist and be viewable
	 *
	 * @return Page[]|null Null when invalid (error reported)
	 */
	protected function resolvePageRefs(mixed $value, callable $error): ?array {
		if ($value === null || $value === '') return [];
		$values = is_array($value) && array_is_list($value) ? $value : [$value];
		$pages = [];
		foreach ($values as $v) {
			if (is_array($v)) $v = $v['id'] ?? null;
			$p = null;
			if (is_int($v) || (is_string($v) && ctype_digit($v))) {
				$p = $this->wire()->pages->get((int) $v);
			} elseif (is_string($v) && str_starts_with($v, '/')) {
				$p = $this->wire()->pages->get($this->wire()->sanitizer->selectorValue($v));
			}
			if (!$p || !$p->id || !$p->viewable(false)) { $error('Page not found: ' . json_encode($v)); return null; }
			$pages[] = $p;
		}
		return $pages;
	}

	// ─────────────────────────────────────────────────────────────────
	// Formatters: pages
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Page summary with status and the current user's access
	 */
	public function ___formatPage(Page $page): array {
		// Who created and last changed the page: logged-in users only (names aren't public)
		$loggedIn = $this->wire()->user->isLoggedin();
		// A deleted user comes back as a NullPage: no author then
		$userRef  = fn(?Page $u) => $u instanceof User && $u->id ? ['id' => $u->id, 'name' => $u->name] : null;
		return [
			'id'          => $page->id,
			'name'        => $page->name,
			'title'       => $page->template->fieldgroup->hasField('title') ? $this->textValue($page, $page->template->fieldgroup->getField('title'), false) : $page->name,
			'path'        => $page->path,
			'template'    => $page->template->name,
			'parentId'    => $page->parent_id,
			'published'   => !$page->isUnpublished(),
			'hidden'      => $page->isHidden(),
			'locked'      => $page->isLocked(),
			'created'     => date('c', $page->created),
			'modified'    => date('c', $page->modified),
			'publishedAt' => $page->published ? date('c', $page->published) : null,
			'createdBy'   => $loggedIn ? $userRef($page->createdUser) : null,
			'modifiedBy'  => $loggedIn ? $userRef($page->modifiedUser) : null,
			'sort'        => (int) $page->sort,
			'numChildren' => $page->numChildren(true),
			'access'      => [
				'edit'        => $page->editable(),
				'publish'     => $page->publishable(),
				'delete'      => $page->trashable(),
				'move'        => $page->moveable(),
				'addChildren' => $page->addable(),
			],
		];
	}

	/**
	 * Page summary plus parent and field values
	 *
	 * @param string[] $only Field names, or ['*'] for all
	 */
	protected function formatPageFull(Page $page, array $only): array {
		$parent = $page->parent;
		return $this->formatPage($page) + [
			'parent' => $parent->id ? $this->formatPageRef($parent) : null,
			'fields' => $this->formatFieldsOf($page, $only),
		];
	}

	/**
	 * Field values of a top-level page, with that page at the root of the reference chain
	 *
	 * @param string[]|null $only
	 */
	protected function formatFieldsOf(Page $page, ?array $only): object {
		$this->refChain = [$page->id];
		$fields = $this->formatFields($page, 0, $only);
		$this->refChain = [];
		return $fields;
	}

	/**
	 * A page used as a field value (page reference, PageTable item)
	 *
	 * Within the ?depth= limit it has the same shape as any page ({ id, …, fields }), so
	 * page.fields.category.fields.title works like $page->category->title. Beyond the limit,
	 * or when it points back to a page already being expanded, it is a compact reference.
	 */
	protected function formatValuePage(Page $page, int $depth, bool $countsAsReference = true): array {
		$limit = $countsAsReference ? $this->refDepth : PHP_INT_MAX;
		if (count($this->refChain) > $limit || in_array($page->id, $this->refChain, true) || $depth >= self::maxDepth) {
			return $this->formatPageRef($page);
		}
		$this->refChain[] = $page->id;
		$data = $this->formatPage($page) + ['fields' => $this->formatFields($page, $depth + 1)];
		array_pop($this->refChain);
		return $data;
	}

	/**
	 * Compact reference to another page (page reference fields, parents)
	 */
	protected function formatPageRef(Page $page): array {
		return [
			'id'       => $page->id,
			'name'     => $page->name,
			'title'    => $page->template->fieldgroup->hasField('title') ? $this->textValue($page, $page->template->fieldgroup->getField('title'), false) : $page->name,
			'path'     => $page->path,
			'template' => $page->template->name,
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Formatters: schema
	// ─────────────────────────────────────────────────────────────────

	protected function formatTemplate(Template $t, bool $full): array {
		$templates = $this->wire()->templates;
		$names = fn(array $ids) => array_values(array_filter(array_map(fn($id) => $templates->get((int) $id)?->name, $ids)));

		$data = [
			'name'              => $t->name,
			'label'             => $t->getLabel(),
			'noChildren'        => (bool) $t->noChildren,
			'noParents'         => (int) $t->noParents, // 1: no new pages, -1: only one page
			'childTemplates'    => $names((array) $t->childTemplates),
			'parentTemplates'   => $names((array) $t->parentTemplates),
			'definesAccess'     => (bool) $t->useRoles,
			'sortfield'         => (string) $t->sortfield ?: null,
		];
		if ($full) $data += $this->templateSchema($t); // order, fields
		return $data;
	}

	/**
	 * Field descriptors for a template with template-specific context (labels, required,
	 * columnWidth, showIf, visibility, per-kind settings):
	 *
	 *     ['order' => ['title', 'seo', 'summary', 'seo_END'], 'fields' => ['title' => [...], ...]]
	 *
	 * `fields` is keyed by field name for lookup (`fields.logo.extensions`); `order` is the
	 * template's field order, because JSON object key order is not guaranteed for every client.
	 * Fieldset/tab open and close markers are included in both so forms can group fields.
	 *
	 * With a page, each descriptor also says what the current user may do with that field on
	 * that page: `viewable` (field access) and `editable` (page + field access, and the field
	 * is neither locked nor a read-only kind).
	 *
	 * @param callable|null $filter Keep only descriptors for which it returns true
	 * @return array{order: string[], fields: array<string, array>}
	 */
	protected function templateSchema(Template $t, ?Page $page = null, ?callable $filter = null): array {
		$schema = [];
		foreach ($t->fieldgroup as $field) {
			/** @var Field $field */
			$kind = $this->fieldKind($field);
			if ($kind === 'password') continue;
			$data = $this->formatField($field, $t->fieldgroup->getFieldContext($field) ?: $field, true);
			if ($page) {
				$hasValue = !in_array($kind, self::noValueKinds, true);
				$data['viewable'] = $hasValue && $this->fieldViewable($page, $field);
				$data['editable'] = $data['viewable'] && empty($data['locked']) && empty($data['readonly'])
					&& $page->editable() && $this->fieldEditable($page, $field);
			}
			if ($filter && !$filter($data)) continue;
			$schema[$data['name']] = $data;
		}
		// (object) keeps an empty set a JSON object, not []
		return ['order' => array_keys($schema), 'fields' => (object) $schema];
	}

	/**
	 * The field's Visibility setting (Inputfield::collapsed*) as a word:
	 * `hidden` (never shown), `closed` (closed always or in some state: when blank, when
	 * populated, AJAX-loaded) or `open` (open, always open, tabs). Locking is separate (`locked`).
	 */
	protected function fieldVisibility(int $collapsed): string {
		if ($collapsed === Inputfield::collapsedHidden) return 'hidden';
		return in_array($collapsed, self::closedStates, true) ? 'closed' : 'open';
	}

	/**
	 * Field descriptor for building forms
	 *
	 * @param Field|null $ctx Field in template context (labels, required, etc. for that template)
	 */
	public function ___formatField(Field $f, ?Field $ctx, bool $full): array {
		$ctx  = $ctx ?: $f;
		$kind = $this->fieldKind($f);

		$data = [
			'name'  => $f->name,
			'kind'  => $kind,
			'label' => $ctx->getLabel() ?: $f->name,
			'type'  => $f->type->className(),
		];
		if (!$full) return $data;

		$data += [
			'description'  => (string) $ctx->getDescription(),
			'notes'        => (string) $ctx->getNotes(),
			'required'     => (bool) $ctx->required,
			'requiredIf'   => (string) $ctx->requiredIf ?: null,
			'showIf'       => (string) $ctx->showIf ?: null,
			'columnWidth'  => (int) ($ctx->columnWidth ?: 100),
			'collapsed'    => (int) $ctx->collapsed,
			'visibility'   => $this->fieldVisibility((int) $ctx->collapsed),
			'locked'       => in_array((int) $ctx->collapsed, self::lockedStates, true),
			'readonly'     => in_array($kind, self::readOnlyKinds, true) || in_array($kind, self::noValueKinds, true),
			'multilanguage' => $f->type instanceof FieldtypeLanguageInterface,
			'inputfield'   => (string) ($ctx->get('inputfieldClass') ?: $ctx->get('inputfield') ?: ''),
		];

		switch ($kind) {
			case 'text':
			case 'textarea':
			case 'richtext':
			case 'email':
			case 'url':
				$data['maxlength']   = (int) $ctx->get('maxlength') ?: null;
				$data['minlength']   = (int) $ctx->get('minlength') ?: null;
				$data['placeholder'] = (string) $ctx->get('placeholder') ?: null;
				$data['pattern']     = (string) $ctx->get('pattern') ?: null;
				break;
			case 'integer':
			case 'float':
			case 'decimal':
				$min = $ctx->get('min'); $max = $ctx->get('max');
				$data['min'] = $min === '' || $min === null ? null : (float) $min;
				$data['max'] = $max === '' || $max === null ? null : (float) $max;
				if ($kind !== 'integer') $data['precision'] = $ctx->get('precision') === null ? null : (int) $ctx->get('precision');
				break;
			case 'page':
				$data['multiple']          = $this->isMultiple($ctx);
				$data['parent']            = (int) $ctx->get('parent_id') ? $this->wire()->pages->get((int) $ctx->get('parent_id'))->path : null;
				$data['templates']         = array_values(array_filter(array_map(
					fn($id) => $this->wire()->templates->get((int) $id)?->name,
					array_merge((array) $ctx->get('template_ids'), (int) $ctx->get('template_id') ? [(int) $ctx->get('template_id')] : [])
				)));
				$data['allowAddNew']       = (bool) $ctx->get('addable');
				break;
			case 'options':
				$data['multiple'] = $this->isMultiple($ctx);
				$data['options']  = [];
				foreach ($this->wire()->modules->get('SelectableOptionManager')->getOptions($f) as $opt) {
					$data['options'][] = ['id' => (int) $opt->id, 'value' => (string) $opt->value, 'title' => (string) $opt->title];
				}
				break;
			case 'file':
			case 'image':
				$data['multiple']    = $this->isMultiple($ctx);
				$data['maxFiles']    = (int) $ctx->get('maxFiles') ?: null;
				$data['extensions']  = preg_split('/[\s,]+/', strtolower((string) $ctx->get('extensions')), -1, PREG_SPLIT_NO_EMPTY);
				$data['maxFilesize'] = (int) $ctx->get('maxFilesize') ?: null;
				if ($kind === 'image') {
					$data['maxWidth']  = (int) $ctx->get('maxWidth') ?: null;
					$data['maxHeight'] = (int) $ctx->get('maxHeight') ?: null;
					$data['minWidth']  = (int) $ctx->get('minWidth') ?: null;
					$data['minHeight'] = (int) $ctx->get('minHeight') ?: null;
				}
				break;
			case 'checkbox':
			case 'toggle':
				break;
			case 'datetime':
				$data['dateInputFormat'] = (string) $ctx->get('dateInputFormat') ?: null;
				$data['timeInputFormat'] = (string) $ctx->get('timeInputFormat') ?: null;
				break;
			case 'repeater':
			case 'fieldsetPage':
				$template = $f->type->getRepeaterTemplate($f);
				if ($kind === 'repeater') {
					$data['minItems'] = (int) $ctx->get('repeaterMinItems') ?: null;
					$data['maxItems'] = (int) $ctx->get('repeaterMaxItems') ?: null;
					$data['maxDepth'] = (int) $ctx->get('repeaterDepth') ?: null;
				}
				// Sub-fields, same shape as a template: order + fields keyed by name
				$data += $template
					? $this->templateSchema($template, null, fn($d) => !str_starts_with($d['name'], 'repeater_'))
					: ['order' => [], 'fields' => (object) []];
				break;
		}

		return $data;
	}

	/**
	 * GET /fields/{name}/options/?page={id}&q=&limit=&start=
	 */
	protected function fieldOptions(Field $field): void {
		$kind = $this->fieldKind($field);

		if ($kind === 'options') {
			$options = [];
			foreach ($this->wire()->modules->get('SelectableOptionManager')->getOptions($field) as $opt) {
				$options[] = ['id' => (int) $opt->id, 'value' => (string) $opt->value, 'title' => (string) $opt->title];
			}
			$this->respond(200, ['total' => count($options), 'items' => $options]);
			return;
		}

		if ($kind !== 'page') throw new JsonApiException('Only page reference and options fields have selectable values', 400);

		$get = $this->wire()->input->get;
		if ($get->int('page')) {
			// Editing a page
			$page = $this->getPageById((int) $get->int('page'));
			if (!$page->template->fieldgroup->hasField($field)) throw new JsonApiException('Field is not on that page', 400);
			if (!$page->editable($field->name)) throw new JsonApiException('Access denied', 403);
		} else if ($get->text('template') !== '' && $get->int('parent')) {
			// Creating a page: same access rule as POST /pages/
			$template = $this->wire()->templates->get($this->wire()->sanitizer->name($get->text('template')));
			$parent = $this->getPageById((int) $get->int('parent'));
			if (!$template || !$template->fieldgroup->hasField($field)) throw new JsonApiException('Field is not on that template', 400);
			if (!$parent->viewable(false) || !$parent->addable($template)) throw new JsonApiException('Access denied', 403);
			$page = $this->wire()->pages->newPage(['template' => $template, 'parent' => $parent]);
		} else {
			throw new JsonApiException('"page" (the page being edited) or "template" and "parent" (a new page) is required', 400);
		}

		$limit = max(1, min(self::maxLimit, (int) ($get->int('limit') ?: self::defaultLimit)));
		$start = max(0, (int) $get->int('start'));

		/** @var InputfieldPage $inputfield */
		$inputfield = $field->getInputfield($page);
		$selectable = $inputfield instanceof InputfieldPage ? $inputfield->getSelectablePages($page) : null;
		if (!$selectable instanceof PageArray) $selectable = $this->wire()->pages->newPageArray();

		// Never offer admin pages, the trash or pages the user can't view
		foreach ($selectable->getArray() as $item) {
			if ($this->isAdminPage($item) || !$item->viewable(false)) $selectable->remove($item);
		}

		$q = (string) $get->text('q', ['maxLength' => 200]);
		if ($q !== '') $selectable = $selectable->find('title|name%=' . $this->wire()->sanitizer->selectorValue($q));

		$total = $selectable->count();
		$items = array_map([$this, 'formatPageRef'], array_values($selectable->slice($start, $limit)->getArray()));

		$this->respond(200, ['total' => $total, 'start' => $start, 'limit' => $limit, 'count' => count($items), 'items' => $items]);
	}

	// ─────────────────────────────────────────────────────────────────
	// Field classification and access
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Simple type name used for reading, writing and in the schema ("kind")
	 *
	 * Hookable: return a custom kind for a fieldtype this module doesn't know, then handle that
	 * kind in formatFieldValue() (read), setFieldValue() (write) and JsonApiOpenApi::fieldSchema().
	 * Fieldtypes without a kind are "other": read generically, read-only.
	 */
	public function ___fieldKind(Field $field): string {
		$type = $field->type;
		$map = [
			'FieldtypeFieldsetTabOpen' => 'tabOpen',
			'FieldtypeFieldsetClose'   => 'fieldsetClose',
			'FieldtypeFieldsetOpen'    => 'fieldsetOpen',
			'FieldtypePassword'        => 'password',
			'FieldtypeFieldsetPage'    => 'fieldsetPage',
			'FieldtypeRepeater'        => 'repeater',
			'FieldtypePageTable'       => 'pageTable',
			'FieldtypePage'            => 'page',
			'FieldtypeImage'           => 'image',
			'FieldtypeFile'            => 'file',
			'FieldtypeOptions'         => 'options',
			'FieldtypeComments'        => 'comments',
			'FieldtypeCheckbox'        => 'checkbox',
			'FieldtypeToggle'          => 'toggle',
			'FieldtypeDatetime'        => 'datetime',
			'FieldtypeDecimal'         => 'decimal',
			'FieldtypeFloat'           => 'float',
			'FieldtypeInteger'         => 'integer',
			'FieldtypeEmail'           => 'email',
			'FieldtypeURL'             => 'url',
			'FieldtypeTextarea'        => 'textarea',
			'FieldtypeSelector'        => 'selector',
			'FieldtypeModule'          => 'module',
			'FieldtypeCache'           => 'cache',
			'FieldtypeText'            => 'text', // after Email, URL and Textarea, which extend it
		];
		foreach ($map as $class => $kind) {
			if (wireInstanceOf($type, $class)) {
				if ($kind === 'textarea' && (int) $field->get('contentType') >= 1) return 'richtext';
				return $kind;
			}
		}
		return 'other';
	}

	/**
	 * Whether a page reference, options or file field holds multiple values
	 */
	protected function isMultiple(Field $field): bool {
		switch ($this->fieldKind($field)) {
			case 'page':
				return (int) $field->get('derefAsPage') === FieldtypePage::derefAsPageArray;
			case 'options':
				$class = (string) ($field->get('inputfieldClass') ?: 'InputfieldSelect');
				return in_array('InputfieldHasArrayValue', wireClassImplements($class), true);
			case 'file':
			case 'image':
				$format = (int) $field->get('outputFormat');
				if ($format === FieldtypeFile::outputFormatArray) return true;
				if ($format === FieldtypeFile::outputFormatSingle) return false;
				return (int) $field->get('maxFiles') !== 1;
		}
		return false;
	}

	/**
	 * Field-level view access (page-level access is checked separately)
	 */
	protected function fieldViewable(Page $page, Field $field): bool {
		if (!$field->useRoles || $this->wire()->user->isSuperuser()) return true;
		return $field->viewable($page instanceof RepeaterPage ? $page->getForPageRoot() : $page);
	}

	/**
	 * Field-level edit access on a page the user may edit
	 */
	protected function fieldEditable(Page $page, Field $field): bool {
		if ($this->wire()->user->isSuperuser()) return true;
		if ($page instanceof RepeaterPage) {
			return !$field->useRoles || $field->editable($page->getForPageRoot());
		}
		return $page->isNew() ? (!$field->useRoles || $field->editable()) : $page->editable($field->name);
	}

	// ─────────────────────────────────────────────────────────────────
	// Helpers
	// ─────────────────────────────────────────────────────────────────

	protected function getPageById(int $id): Page {
		$page = $id > 0 ? $this->wire()->pages->get($id) : null;
		if (!$page || !$page->id || $this->isAdminPage($page)) throw new JsonApiException('Page not found', 404);
		return $page;
	}

	protected function getPageByPath(string $path): Page {
		$sanitizer = $this->wire()->sanitizer;
		$path = $sanitizer->pagePathName($path, Sanitizer::toAscii);
		$page = $path ? $this->wire()->pages->get($sanitizer->selectorValue($path)) : null;
		if (!$page || !$page->id || $this->isAdminPage($page)) throw new JsonApiException('Page not found', 404);
		return $page;
	}

	/**
	 * Page ID from an ID, a path or { id }; must be viewable
	 */
	protected function resolvePageId(mixed $value, string $what): int {
		if (is_array($value)) $value = $value['id'] ?? null;
		$page = is_int($value) || (is_string($value) && ctype_digit($value))
			? $this->getPageById((int) $value)
			: (is_string($value) && $value !== '' ? $this->getPageByPath($value) : null);
		if (!$page || !$page->viewable(false)) throw new JsonApiException("Invalid $what", 400);
		return $page->id;
	}

	/**
	 * Admin pages and the trash are never exposed by this API
	 */
	protected function isAdminPage(Page $page): bool {
		$config  = $this->wire()->config;
		$adminId = (int) $config->adminRootPageID;
		return $page->id === $adminId || $page->id === (int) $config->trashPageID || $page->isTrash()
			|| $page->parents->has("id=$adminId") || $page->template->name === 'admin';
	}

	protected function adminExcludeSelector(): string {
		$adminId = (int) $this->wire()->config->adminRootPageID;
		return "id!=$adminId, has_parent!=$adminId";
	}

	/**
	 * Validate a client-supplied selector: no access-widening keywords, no
	 * password fields, no fields the user can't view; limit capped.
	 */
	protected function validateSelector(string $raw): string {
		if (preg_match('/(^|[,(|\s])\s*(' . implode('|', self::forbiddenSelectorKeys) . ')\s*[<>=!%*^$~&]/i', $raw, $m)) {
			throw new JsonApiException("Selector may not use '$m[2]'; use the status parameter instead", 400);
		}
		try {
			$selectors = $this->wire(new Selectors($raw));
		} catch (\Throwable $e) {
			throw new JsonApiException('Invalid selector', 400);
		}
		$fields = $this->wire()->fields;
		foreach ($selectors as $selector) {
			/** @var Selector $selector */
			foreach ($selector->fields() as $name) {
				$base  = explode('.', (string) $name)[0];
				if (in_array($base, ['limit', 'start', 'sort'], true)) continue;
				$field = $fields->get($base);
				if (!$field) continue;
				if ($this->fieldKind($field) === 'password' || ($field->useRoles && !$this->wire()->user->isSuperuser() && !$field->viewable())) {
					throw new JsonApiException("Selector may not use field '$base'", 400);
				}
			}
		}
		// limit/start/sort come from their own parameters
		return preg_replace('/(^|,)\s*(limit|start|sort)\s*=[^,]*/i', '', $raw) ?: '';
	}

	/**
	 * "title,-created" → "title, sort=-created"-ready value; default "sort"
	 */
	protected function sortSelector(string $sort): string {
		$parts = array_filter(array_map('trim', explode(',', $sort)));
		if (!count($parts)) return 'sort';
		foreach ($parts as $part) {
			if (!preg_match('/^-?[a-z_][a-z0-9_.]*$/i', $part)) throw new JsonApiException("Invalid sort '$part'", 400);
		}
		return implode(', sort=', $parts);
	}

	/**
	 * Field names from ?fields=a,b (or * for all); null when not given
	 *
	 * @return string[]|null
	 */
	protected function requestedFields(): ?array {
		return $this->parseFieldList($this->wire()->input->get->text('fields'));
	}

	/**
	 * Field names from "a,b", "*" or a list of names; null when empty or not given
	 *
	 * @return string[]|null
	 */
	protected function parseFieldList(mixed $value): ?array {
		if (is_array($value)) $value = implode(',', array_filter($value, 'is_string'));
		$raw = is_string($value) ? trim($value) : '';
		if ($raw === '') return null;
		if ($raw === '*') return ['*'];
		return array_values(array_filter(array_map([$this->wire()->sanitizer, 'fieldName'], explode(',', $raw))));
	}

	/**
	 * Image sizes from the module config, one "name=WIDTHxHEIGHT" per line
	 *
	 * @return array name => [width, height]
	 */
	protected function getImageSizes(): array {
		if ($this->imageSizes !== null) return $this->imageSizes;
		$this->imageSizes = [];
		foreach (preg_split('/\R/', (string) $this->get('imageSizes')) as $line) {
			if (preg_match('/^\s*([a-z0-9_-]+)\s*=\s*(\d+)\s*x\s*(\d+)\s*$/i', $line, $m)) {
				$this->imageSizes[$m[1]] = [(int) $m[2], (int) $m[3]];
			}
		}
		return $this->imageSizes;
	}

	protected function requireLogin(): void {
		if (!$this->wire()->user->isLoggedin()) throw new JsonApiException('Not authenticated', 401);
	}

	/**
	 * @param string[] $allowed
	 */
	protected function allowMethods(string $method, array $allowed): void {
		if (in_array($method, $allowed, true)) return;
		header('Allow: ' . implode(', ', $allowed));
		throw new JsonApiException('Method not allowed', 405);
	}

	/**
	 * Fields from the request body ("fields" object, plus "title" shortcut)
	 */
	protected function bodyFields(array $body): array {
		$fields = $body['fields'] ?? [];
		if (!is_array($fields) || (array_is_list($fields) && count($fields))) {
			throw new JsonApiException('"fields" must be an object of field values', 400);
		}
		if (array_key_exists('title', $body)) $fields['title'] = $body['title'];
		return $fields;
	}

	/**
	 * @param string[] $allowed
	 */
	protected function checkKeys(array $body, array $allowed): void {
		$extra = array_diff(array_keys($body), $allowed, self::readOnlyPageKeys);
		if ($extra) {
			throw new JsonApiException('Unknown keys', 400, array_fill_keys($extra, 'Unknown key; field values go inside "fields"'));
		}
	}

	/**
	 * Drop read-only keys (id, created, access, …) a client may send back from a read
	 */
	protected function withoutReadOnlyKeys(array $body): array {
		return array_diff_key($body, array_flip(self::readOnlyPageKeys));
	}

	protected function throwIfErrors(): void {
		if ($this->errors) throw new JsonApiException('Validation failed', 422, $this->errors);
	}

	/**
	 * Fresh copy of a page after saving, so the response shows stored values
	 */
	protected function reloadPage(Page $page): Page {
		$this->wire()->pages->uncache($page);
		$fresh = $this->wire()->pages->get($page->id);
		$fresh->of(true);
		return $fresh;
	}

	protected function jsonBody(): array {
		$type = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
		if (!str_starts_with($type, 'application/json')) {
			throw new JsonApiException('Content-Type must be application/json', 415);
		}
		$raw = (string) file_get_contents('php://input');
		if ($raw === '') return [];
		$data = json_decode($raw, true);
		if (!is_array($data) || (array_is_list($data) && count($data))) {
			throw new JsonApiException('Request body must be a JSON object', 400);
		}
		return $data;
	}

	protected function respond(int $status, array $data): void {
		// Discard output buffers (e.g. Tracy) that would otherwise corrupt the JSON
		while (ob_get_level()) ob_end_clean();
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
		if ($this->wire()->input->get->bool('pretty')) $flags |= JSON_PRETTY_PRINT;
		echo json_encode($data, $flags);
	}

	// ─────────────────────────────────────────────────────────────────
	// Module config UI
	// ─────────────────────────────────────────────────────────────────

	public static function getModuleConfigInputfields(array $data): InputfieldWrapper {
		$data    = array_merge(self::getDefaultData(), $data);
		$modules = wire('modules');
		$wrap    = new InputfieldWrapper();

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'apiPrefix');
		$f->label       = 'API URL prefix';
		$f->description = 'URL path for all routes. GET on the prefix itself lists every endpoint.';
		$f->notes       = 'e.g. "/api/pw/" → yoursite.com/api/pw/pages/';
		$f->value       = $data['apiPrefix'];
		$wrap->add($f);

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'imageSizes');
		$f->label       = 'Image sizes';
		$f->description = 'Image variations to include with every image, one per line as name=WIDTHxHEIGHT (0 = proportional). They appear as "variations" with absolute URLs.';
		$f->notes       = "thumb=300x300\nmedium=800x0\nlarge=1600x0";
		$f->value       = $data['imageSizes'];
		$f->rows        = 4;
		$wrap->add($f);

		return $wrap;
	}
}

class JsonApiException extends \RuntimeException {

	/** @var array Field path => message */
	public array $errors;

	public function __construct(string $message, int $code, array $errors = []) {
		parent::__construct($message, $code);
		$this->errors = $errors;
	}
}
