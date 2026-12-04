<?php

namespace ProcessWire;

/**
 * ApiRouter
 *
 * File-based API routes for ProcessWire, authenticated by the Auth module and documented
 * in the OpenApi spec.
 *
 * Endpoints are PHP files in two places:
 *
 *   site/api/                    → /api/…                (site endpoints; win on conflicts)
 *   site/modules/{Module}/api/   → /api/{module-name}/…  (installed modules only)
 *
 * File conventions inside those folders:
 *
 *   contact.php              /api/contact/              any method
 *   items.get.php            /api/items/                GET (and HEAD) only
 *   items.post.php           /api/items/                POST only (other methods: 405)
 *   twilio.form.php          /api/twilio/               POST with form data only (urlencoded or multipart)
 *   reports/index.php        /api/reports/
 *   products/[id].php        /api/products/123/         $params['id'] = '123'
 *   [slug]/comments.php      /api/hello/comments/       $params['slug'] = 'hello'
 *   _helpers.php, _openapi.php, _anything/             never routed
 *
 * Routes are discovered on Modules → Refresh and cached; with $config->debug on, they are
 * rediscovered on every request.
 *
 * @author Ivan Milincic <ivan@milincic.com>
 * @license MIT
 *
 * @method array discoverRoutes() Build the route table (hookable)
 * @method array getSources() Folders that contain endpoints (hookable)
 */
class ApiRouter extends WireData implements Module, ConfigurableModule {

	/** First URL segment of all routes */
	const prefix = 'api';

	/**
	 * First segments under /api/ owned by other modules, never routed here: auth (Auth),
	 * openapi (OpenApi). JsonApi's prefix (default "pw") is added from its config.
	 */
	const reservedRoutes = ['auth', 'openapi'];

	/** Metadata file describing a source's endpoints for OpenAPI */
	const openApiFile = '_openapi.php';

	/** WireCache key of the route table */
	const cacheKey = 'ApiRouter.routes';

	/** Methods an endpoint file name can be restricted to: name.{method}.php */
	const methods = ['get', 'post', 'put', 'patch', 'delete'];

	/** Route table, loaded once per request */
	protected ?array $routes = null;

	/** Files skipped by the last discovery, with the reason: [file => reason] */
	protected array $skipped = [];

	/** Whether the current endpoint already sent its response with json()/fail() */
	protected bool $responded = false;

	public static function getModuleInfo(): array {
		return [
			'title'    => 'API Router',
			'version'  => 300,
			'summary'  => 'File-based API routes from site/api/ and module api/ folders. Authentication via Auth, documented in OpenApi.',
			'author'   => 'Ivan Milincic',
			'icon'     => 'code-fork',
			'autoload' => true,
			'singular' => true,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.0', 'Auth'],
		];
	}

	public function init(): void {
		$prefix   = self::prefix;
		$reserved = implode('|', array_map(fn($r) => preg_quote($r, '#'), $this->getReservedRoutes()));
		// "/?" accepts URLs with or without a trailing slash instead of redirecting (a redirect
		// turns POST into GET in most clients). Reserved routes are excluded with or without a slash.
		// Anchored (delimited regex): only paths that start with /api/, not any path containing it
		$this->addHookBefore("#^(/$prefix/(?!(?:$reserved)(?:/|$)).+?)/?$#", $this, 'handleRequest');
		$this->addHookAfter('Modules::refresh', $this, 'refreshRoutes');
	}

	public function ___install(): void {
		$this->ensureSiteApiDir();
	}

	// ─────────────────────────────────────────────────────────────────
	// Routes: discovery and lookup
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Route table: list of routes, most specific first
	 *
	 * Each route: [
	 *   'path'     => 'products/[id]',          // URL path below /api/, params in brackets
	 *   'segments' => ['products', '[id]'],
	 *   'handlers' => [                          // best first: site before module, method-specific before any
	 *     ['method' => 'GET'|'*', 'file' => 'site/api/products/[id].get.php' (relative to site root),
	 *      'module' => 'Shop'|null, 'source' => 'site'|'Shop', 'params' => ['id']],
	 *   ],
	 * ]
	 */
	public function getRoutes(): array {
		if ($this->routes !== null) return $this->routes;
		$cache = $this->wire()->cache;
		if (!$this->wire()->config->debug) {
			$routes = $cache->get(self::cacheKey);
			if (is_array($routes)) return $this->routes = $routes;
		}
		$this->routes = $this->discoverRoutes();
		$cache->save(self::cacheKey, $this->routes, WireCache::expireNever);
		// Log skipped files when routes are rebuilt for the cache (not on every debug-mode request)
		if (!$this->wire()->config->debug) {
			foreach ($this->skipped as $file => $reason) $this->wire()->log->save('api-router', "Skipped $file: $reason");
		}
		return $this->routes;
	}

	/**
	 * Rebuild the route table (runs after Modules → Refresh)
	 */
	public function refreshRoutes(): void {
		$this->wire()->cache->delete(self::cacheKey);
		$this->routes = null;
		$this->ensureSiteApiDir();
	}

	/**
	 * Folders containing endpoints, highest priority first
	 *
	 * @return array List of ['source' => name, 'dir' => absolute path, 'base' => URL segment or '', 'module' => class or null]
	 */
	public function ___getSources(): array {
		$config  = $this->wire()->config;
		$modules = $this->wire()->modules;

		$sources = [['source' => 'site', 'dir' => $config->paths->site . 'api/', 'base' => '', 'module' => null]];

		foreach ($modules as $module) {
			$name = $module->className();
			if (!$modules->isInstalled($name)) continue; // uninstalled modules are never routed
			$file = $modules->getModuleFile($name);
			if (!$file || !str_starts_with($file, $config->paths->siteModules)) continue; // site modules only
			$dir = dirname($file) . '/api/';
			if (!is_dir($dir)) continue;
			$sources[] = ['source' => $name, 'dir' => $dir, 'base' => self::routeName($name), 'module' => $name];
		}
		return $sources;
	}

	/**
	 * Scan all sources and build the route table
	 */
	public function ___discoverRoutes(): array {
		$root     = $this->wire()->config->paths->root;
		$reserved = $this->getReservedRoutes();
		$routes   = [];
		$this->skipped = [];

		foreach ($this->getSources() as $priority => $src) {
			if (!is_dir($src['dir'])) continue;
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src['dir'], \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $info) {
				/** @var \SplFileInfo $info */
				if (!$info->isFile() || $info->getExtension() !== 'php') continue;
				$relative = substr($info->getPathname(), strlen($src['dir']));
				$parts    = explode('/', substr($relative, 0, -4));

				// Hidden and private: any part starting with "_" or "."
				foreach ($parts as $part) if ($part === '' || $part[0] === '_' || $part[0] === '.') continue 2;

				$name   = array_pop($parts);
				$method = '*';
				$form   = false;
				if (preg_match('/^(.+)\.(' . implode('|', self::methods) . '|form)$/', $name, $m)) {
					// name.form.php: POST with form data only (form submissions are always POST)
					[$name, $method, $form] = [$m[1], $m[2] === 'form' ? 'POST' : strtoupper($m[2]), $m[2] === 'form'];
				}
				if ($name !== 'index') $parts[] = $name;

				$segments = array_values(array_filter(array_merge($src['base'] === '' ? [] : [$src['base']], $parts), 'strlen'));
				$params   = [];
				$valid    = true;
				foreach ($segments as $segment) {
					if (preg_match('/^\[([a-zA-Z_][a-zA-Z0-9_]*)\]$/', $segment, $m)) {
						$params[] = $m[1];
					} elseif (!preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $segment)) {
						$valid = false;
					}
				}
				$file = substr($info->getPathname(), strlen($root));
				if (!$valid || !count($segments)) {
					$this->skipped[$file] = 'invalid file or folder name (use letters, digits, - and _, or [param])';
					continue;
				}
				if (in_array(strtolower($segments[0]), $reserved, true)) {
					$this->skipped[$file] = '/' . self::prefix . "/$segments[0]/ is reserved for another module";
					continue;
				}

				// Route key: parameter names don't matter for matching, so products/[id] = products/[pid]
				$key = implode('/', array_map(fn($s) => $s[0] === '[' ? '[]' : strtolower($s), $segments));
				$routes[$key] ??= ['path' => implode('/', $segments), 'segments' => $segments, 'handlers' => []];
				$routes[$key]['handlers'][] = [
					'method'   => $method,
					'file'     => $file,
					'module'   => $src['module'],
					'source'   => $src['source'],
					'params'   => $params,
					'priority' => $priority,
					'form'     => $form,
				];
			}
		}

		foreach ($routes as &$route) {
			// name.form.php and name.post.php in the same folder both claim POST: don't guess
			// silently; keep .form and report .post as skipped
			foreach ($route['handlers'] as $i => $handler) {
				if ($handler['method'] !== 'POST' || $handler['form']) continue;
				foreach ($route['handlers'] as $other) {
					if ($other['form'] && $other['priority'] === $handler['priority']) {
						$this->skipped[$handler['file']] = 'conflicts with ' . basename($other['file']) . ' (both handle POST; .form is used)';
						unset($route['handlers'][$i]);
						break;
					}
				}
			}
			// Best handler first: higher-priority source, then method-specific before "*"
			usort($route['handlers'], fn($a, $b) => [$a['priority'], $a['method'] === '*'] <=> [$b['priority'], $b['method'] === '*']);
		}
		unset($route);

		// Most specific first: more literal segments, then longer paths
		$routes = array_values($routes);
		usort($routes, function ($a, $b) {
			$literal = fn($r) => count(array_filter($r['segments'], fn($s) => $s[0] !== '['));
			return [$literal($b), count($b['segments']), $a['path']] <=> [$literal($a), count($a['segments']), $b['path']];
		});

		return $routes;
	}

	/**
	 * Find the route for URL segments; returns [route, params] or null
	 *
	 * @param string[] $segments
	 */
	public function matchRoute(array $segments): ?array {
		foreach ($this->getRoutes() as $route) {
			if (count($route['segments']) !== count($segments)) continue;
			$values = [];
			foreach ($route['segments'] as $i => $segment) {
				if ($segment[0] === '[') {
					$values[] = $segments[$i];
				} elseif (strcasecmp($segment, $segments[$i]) !== 0) {
					continue 2;
				}
			}
			return [$route, $values];
		}
		return null;
	}

	/**
	 * Best handler of a route for an HTTP method, or null (405)
	 */
	protected function pickHandler(array $route, string $method): ?array {
		$method = $method === 'HEAD' ? 'GET' : $method;
		foreach ($route['handlers'] as $handler) {
			if ($handler['method'] === $method || $handler['method'] === '*') return $handler;
		}
		return null;
	}

	/**
	 * Methods a route accepts (for the Allow header and docs)
	 *
	 * @return string[]
	 */
	public function routeMethods(array $route): array {
		$methods = array_unique(array_column($route['handlers'], 'method'));
		if (in_array('*', $methods, true)) return ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
		if (in_array('GET', $methods, true)) $methods[] = 'HEAD';
		return array_values($methods);
	}

	/**
	 * Reserved first segments: Auth, OpenApi and JsonApi's prefix
	 *
	 * @return string[]
	 */
	public function getReservedRoutes(): array {
		$reserved = self::reservedRoutes;
		$jsonApi  = $this->wire()->modules->getConfig('JsonApi');
		$segments = explode('/', trim((string) ($jsonApi['apiPrefix'] ?? '/api/pw/'), '/'));
		if (($segments[0] ?? '') === self::prefix && !empty($segments[1])) $reserved[] = strtolower($segments[1]);
		return array_values(array_unique($reserved));
	}

	/**
	 * "ProjectTracking" → "project-tracking", "MyAPIClient" → "my-api-client"
	 */
	public static function routeName(string $className): string {
		$name = preg_replace(['/([A-Z]+)([A-Z][a-z])/', '/([a-z0-9])([A-Z])/'], '$1-$2', $className);
		return strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-'));
	}

	// ─────────────────────────────────────────────────────────────────
	// Request handling
	// ─────────────────────────────────────────────────────────────────

	public function handleRequest(HookEvent $event): void {
		$event->replace = true;
		// Every path sends its own output. Returning true tells ProcessWire the request was
		// handled; otherwise it appends its 404 page.
		$event->return = true;
		$this->responded = false;

		/** @var Auth $auth */
		$auth = $this->wire()->modules->get('Auth');

		// Auth first (CORS, preflight, API key, login, CSRF), so routes can't be probed
		if (!$auth->authorizeApiRequest('ApiRouter')) return;

		$path     = trim(substr((string) $event->arguments(1), strlen('/' . self::prefix . '/')), '/');
		$segments = $path === '' ? [] : explode('/', $path);
		$method   = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

		try {
			foreach ($segments as $segment) {
				if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.~-]*$/', $segment)) throw new ApiRouterException('Not found', 404);
			}
			$match = $segments ? $this->matchRoute($segments) : null;
			if (!$match) throw new ApiRouterException('Not found', 404);
			[$route, $values] = $match;

			$handler = $this->pickHandler($route, $method);
			if (!$handler) {
				header('Allow: ' . implode(', ', $this->routeMethods($route)));
				throw new ApiRouterException('Method not allowed', 405);
			}

			$this->runEndpoint($handler, array_combine($handler['params'], $values) ?: [], $method, $auth);
		} catch (ApiRouterException $e) {
			$this->fail($e->getMessage(), $e->getCode(), $e->errors);
		} catch (WirePermissionException $e) {
			$this->fail('Access denied', 403);
		} catch (Wire404Exception $e) {
			$this->fail('Not found', 404);
		} catch (\Throwable $e) {
			// Details go to the log only; exception messages can reveal paths or SQL
			$this->wire()->log->error('ApiRouter /' . self::prefix . "/$path/: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
			$this->fail('Server error', 500);
		}
	}

	/**
	 * Run an endpoint file in its own scope and send its result
	 */
	protected function runEndpoint(array $handler, array $params, string $method, Auth $auth): void {
		$file = $this->wire()->config->paths->root . $handler['file'];
		if (!is_file($file)) {
			// Route table is stale (file removed without a refresh)
			$this->refreshRoutes();
			throw new ApiRouterException('Not found', 404);
		}

		[$body, $files] = $this->readRequest($method, !empty($handler['form']));

		$vars = $this->wire('all')->getArray();
		$vars['apiRouter'] = $this;
		$vars['apiModule'] = $handler['module'] ? $this->wire()->modules->get($handler['module']) : null;
		$vars['apiClient'] = $auth->getApiClient();
		$vars['params']    = $params;
		$vars['body']      = $body;
		$vars['files']     = $files;
		$vars['method']    = $method;

		http_response_code(200);
		header('Content-Type: application/json; charset=utf-8');

		ob_start();
		try {
			$result = (static function (string $__file, array $__vars) {
				extract($__vars, EXTR_SKIP);
				return include $__file;
			})($file, $vars);
			$output = (string) ob_get_clean();
		} catch (\Throwable $e) {
			ob_end_clean();
			throw $e;
		}

		if ($this->responded) return; // endpoint called json() or fail() itself

		if (is_array($result) || $result instanceof \JsonSerializable || $result instanceof \stdClass) {
			$this->json($result);
		} elseif (is_string($result)) {
			echo $result;
		} else {
			echo $output; // endpoint echoed its own output
		}
	}

	/**
	 * Request body
	 *
	 * Regular endpoints: JSON for data, multipart/form-data (POST) only for file uploads.
	 * - application/json (and +json types): decoded into $body with its types; 400 if invalid.
	 *   Also copied into $input->post for endpoints that read it there.
	 * - multipart/form-data with POST: uploaded files in $files; its text fields in $body as strings.
	 * - application/x-www-form-urlencoded, or multipart with another method: 415.
	 *
	 * name.form.php endpoints (always POST): form data only.
	 * - application/x-www-form-urlencoded or multipart/form-data: fields in $body (strings),
	 *   files in $files.
	 * - JSON: 415.
	 *
	 * Form fields have no types, and plain cross-site HTML forms can post them without a CORS
	 * preflight, so .form endpoints must verify their sender (e.g. a webhook signature).
	 * No body or another content type: $body is []; read raw input with php://input.
	 *
	 * @return array{0: array, 1: array} [$body, $files]
	 */
	protected function readRequest(string $method, bool $formEndpoint = false): array {
		$type   = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
		$isJson = $type === 'application/json' || str_ends_with($type, '+json');

		if ($formEndpoint) {
			if ($isJson) throw new ApiRouterException('This endpoint accepts form data (application/x-www-form-urlencoded or multipart/form-data)', 415);
			if ($type === 'application/x-www-form-urlencoded' || $type === 'multipart/form-data') {
				return [$_POST, $this->normalizeFiles($_FILES)];
			}
			return [[], []];
		}

		if ($isJson) {
			$raw = (string) file_get_contents('php://input');
			if (trim($raw) === '') return [[], []];
			$body = json_decode($raw, true);
			if (!is_array($body)) throw new ApiRouterException('Request body is not valid JSON', 400);
			$post = $this->wire()->input->post;
			foreach ($body as $key => $value) {
				if (is_string($key) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) $post->set($key, $value);
			}
			return [$body, []];
		}

		if ($type === 'multipart/form-data') {
			if ($method !== 'POST') throw new ApiRouterException('File uploads (multipart/form-data) must use POST; send other data as JSON', 415);
			return [$_POST, $this->normalizeFiles($_FILES)];
		}

		if ($type === 'application/x-www-form-urlencoded') {
			throw new ApiRouterException('Send data as JSON (Content-Type: application/json), or use a name.form.php endpoint for form posts', 415);
		}

		return [[], []];
	}

	/**
	 * PHP's $_FILES layout → [field => list of files], also for files[] and nested names
	 *
	 *   <input name="file">       → $files['file'][0]
	 *   <input name="files[]">    → $files['files'][0], $files['files'][1], …
	 *   <input name="doc[cv]">    → $files['doc.cv'][0]
	 *
	 * Each file: ['name' => client file name, 'type' => client MIME type, 'size' => bytes,
	 * 'tmp_name' => temporary path, 'error' => UPLOAD_ERR_* code, 'ok' => error === UPLOAD_ERR_OK].
	 * Inputs left empty (UPLOAD_ERR_NO_FILE) are skipped.
	 */
	protected function normalizeFiles(array $rawFiles): array {
		$out = [];
		$walk = function (string $field, $name, $type, $tmp, $error, $size) use (&$walk, &$out) {
			if (is_array($name)) {
				foreach ($name as $key => $sub) {
					$isList = is_int($key);
					$walk($isList ? $field : "$field.$key", $sub, $type[$key] ?? '', $tmp[$key] ?? '', $error[$key] ?? UPLOAD_ERR_NO_FILE, $size[$key] ?? 0);
				}
				return;
			}
			if ((int) $error === UPLOAD_ERR_NO_FILE) return;
			$out[$field][] = [
				'name'     => (string) $name,
				'type'     => (string) $type,
				'size'     => (int) $size,
				'tmp_name' => (string) $tmp,
				'error'    => (int) $error,
				'ok'       => (int) $error === UPLOAD_ERR_OK,
			];
		};
		foreach ($rawFiles as $field => $f) {
			if (!is_array($f) || !array_key_exists('name', $f)) continue;
			$walk((string) $field, $f['name'], $f['type'] ?? '', $f['tmp_name'] ?? '', $f['error'] ?? UPLOAD_ERR_NO_FILE, $f['size'] ?? 0);
		}
		return $out;
	}

	// ─────────────────────────────────────────────────────────────────
	// Helpers for endpoints ($apiRouter)
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Send a JSON response (use when you need a status other than 200)
	 */
	public function json(mixed $data, int $status = 200): void {
		while (ob_get_level()) ob_end_clean();
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE;
		if ($this->wire()->input->get->bool('pretty')) $flags |= JSON_PRETTY_PRINT;
		echo json_encode($data, $flags);
		$this->responded = true;
	}

	/**
	 * Send an error response: { success: false, message, errors? }
	 *
	 * @param array $errors Messages keyed by field path, for 422 validation errors
	 */
	public function fail(string $message, int $status = 400, array $errors = []): void {
		$this->json(array_filter(['success' => false, 'message' => $message, 'errors' => $errors ?: null], fn($v) => $v !== null), $status);
	}

	/**
	 * Stop with 401 unless a user is logged in
	 */
	public function requireLogin(): void {
		if (!$this->wire()->user->isLoggedin()) throw new ApiRouterException('Not authenticated', 401);
	}

	/**
	 * Stop with 401/403 unless the user has a permission (optionally for a page or template)
	 */
	public function requirePermission(string $permission, Page|Template|null $context = null): void {
		$this->requireLogin();
		if (!$this->wire()->user->hasPermission($permission, $context)) throw new ApiRouterException('Access denied', 403);
	}

	// ─────────────────────────────────────────────────────────────────
	// OpenAPI
	// ─────────────────────────────────────────────────────────────────

	/**
	 * OpenAPI contribution: every route, with details from _openapi.php and docblocks
	 *
	 * Collected by the OpenApi module. Endpoint files are never run: metadata comes from
	 * each source's _openapi.php (keyed by path relative to that source, e.g. "products/[id]")
	 * and from the first docblock of each endpoint file.
	 */
	public function getOpenApi(): array {
		$config = $this->wire()->config;
		$root   = rtrim($config->urls->root, '/') . '/' . self::prefix . '/';
		$meta   = $this->loadOpenApiMeta();
		$paths  = [];
		$tags   = [];

		foreach ($this->getRoutes() as $route) {
			$url = $root . implode('/', array_map(fn($s) => $s[0] === '[' ? '{' . substr($s, 1, -1) . '}' : $s, $route['segments'])) . '/';
			foreach ($this->documentedMethods($route, $meta) as $method) {
				$handler = $this->pickHandler($route, $method);
				if (!$handler) continue;
				$tag = $handler['module'] ?? 'Site';
				$tags[$tag] = ['name' => $tag];
				$op = $this->metaForMethod($meta[$handler['source']][$this->relativePath($route, $handler)] ?? [], $method);
				$paths[$url][strtolower($method)] = $this->openApiOperation($op, $handler, $tag, strtolower($method), substr($url, strlen(rtrim($config->urls->root, '/'))));
			}
		}

		return ['paths' => $paths, 'tags' => array_values($tags)];
	}

	/**
	 * Methods to document for a route
	 *
	 * Method-specific files (items.post.php) document their method. A file for any method
	 * (contact.php) is documented as GET, unless its _openapi.php entry names other methods.
	 *
	 * @return string[]
	 */
	protected function documentedMethods(array $route, array $meta): array {
		$methods = [];
		$covered = [];
		foreach ($route['handlers'] as $handler) {
			if ($handler['method'] !== '*') {
				if (!isset($covered[$handler['method']])) $methods[] = $covered[$handler['method']] = $handler['method'];
				continue;
			}
			$info = $meta[$handler['source']][$this->relativePath($route, $handler)] ?? [];
			$named = [];
			if (is_array($info) && $info) {
				if (array_is_list($info)) {
					foreach ($info as $op) if (is_array($op)) $named[] = strtoupper((string) ($op['method'] ?? 'get'));
				} else {
					foreach (self::methods as $m) if (isset($info[$m])) $named[] = strtoupper($m);
					if (!$named) $named[] = strtoupper((string) ($info['method'] ?? 'get'));
				}
			}
			foreach ($named ?: ['GET'] as $m) {
				if (!isset($covered[$m])) $methods[] = $covered[$m] = $m;
			}
			break; // a file for any method covers everything below it
		}
		return $methods;
	}

	/**
	 * Path of a route relative to its handler's source ("products/[id]", "index" for the root)
	 */
	protected function relativePath(array $route, array $handler): string {
		$segments = $route['segments'];
		if ($handler['module']) array_shift($segments);
		// Use the handler's own parameter names
		$i = 0;
		foreach ($segments as $n => $segment) {
			if ($segment[0] === '[') $segments[$n] = '[' . ($handler['params'][$i++] ?? substr($segment, 1, -1)) . ']';
		}
		return $segments ? implode('/', $segments) : 'index';
	}

	/**
	 * _openapi.php of every source: [source => [relative path => metadata]]
	 */
	protected function loadOpenApiMeta(): array {
		$meta = [];
		foreach ($this->getSources() as $src) {
			$file = $src['dir'] . self::openApiFile;
			if (!is_file($file)) continue;
			try {
				$data = (static function (string $__file) { return include $__file; })($file);
			} catch (\Throwable $e) {
				$this->wire()->log->error("ApiRouter: $file: " . $e->getMessage());
				continue;
			}
			if (is_array($data)) {
				foreach ($data as $path => $info) $meta[$src['source']][trim((string) $path, '/') ?: 'index'] = $info;
			}
		}
		return $meta;
	}

	/**
	 * Metadata for one method: a single operation (method key optional), a list of operations,
	 * or a map keyed by method
	 */
	protected function metaForMethod(mixed $info, string $method): array {
		if (!is_array($info) || !$info) return [];
		$lower = strtolower($method);
		if (!array_is_list($info) && array_intersect(array_keys($info), self::methods)) {
			// Map keyed by method; other top-level keys (e.g. pathParameters) apply to every method
			$shared = array_diff_key($info, array_flip(self::methods));
			return isset($info[$lower]) && is_array($info[$lower]) ? array_replace($shared, $info[$lower]) : [];
		}
		if (array_is_list($info)) {
			foreach ($info as $op) if (is_array($op) && strtolower((string) ($op['method'] ?? 'get')) === $lower) return $op;
			return [];
		}
		return strtolower((string) ($info['method'] ?? $lower)) === $lower ? $info : [];
	}

	/**
	 * One OpenAPI operation from shorthand metadata, falling back to the file's docblock
	 */
	protected function openApiOperation(array $op, array $handler, string $tag, string $method, string $path = ''): array {
		/** @var Auth $auth */
		$auth  = $this->wire()->modules->get('Auth');
		$error = ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
		[$summary, $description] = $this->docblock($this->wire()->config->paths->root . $handler['file']);

		$operation = array_filter([
			'tags'        => $op['tags'] ?? [$tag],
			'summary'     => $op['summary'] ?? $summary,
			'description' => $op['description'] ?? $description,
		]);

		foreach ($handler['params'] as $name) {
			$operation['parameters'][] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => $this->openApiSchema($op['pathParameters'][$name] ?? 'string')];
		}
		foreach ((array) ($op['parameters'] ?? []) as $name => $type) {
			$operation['parameters'][] = ['name' => $name, 'in' => 'query', 'required' => false, 'schema' => $this->openApiSchema($type)];
		}
		if (!empty($op['requestBody']) && is_array($op['requestBody'])) {
			// JSON for data; a file/files field means a multipart upload (POST)
			$schema  = $this->openApiSchema($op['requestBody']);
			$hasFile = (bool) preg_match('/"format":"binary"/', json_encode($schema));
			$types   = $hasFile ? ['multipart/form-data'] : ['application/json'];
			if (!empty($handler['form'])) $types = $hasFile ? ['multipart/form-data'] : ['application/x-www-form-urlencoded', 'multipart/form-data'];
			$operation['requestBody'] = ['required' => true, 'content' => array_fill_keys($types, ['schema' => $schema])];
		}

		$responses = [];
		foreach ((array) ($op['responses'] ?? []) as $code => $schema) {
			$responses[(string) $code] = ['description' => "Response $code"]
				+ (is_array($schema) || is_string($schema) ? ['content' => ['application/json' => ['schema' => $this->openApiSchema($schema)]]] : []);
		}
		if (!$responses) $responses['200'] = ['description' => 'Success'];
		$responses += ['404' => ['description' => 'Not found'] + $error, '500' => ['description' => 'Server error'] + $error];
		// Auth's public paths are exempt from Require Login
		$public = $path !== '' && $auth->isPublicPath($path);
		if (!empty($op['auth']) || ($auth->requiresLogin('ApiRouter') && !$public) || $auth->requiresApiKey()) {
			$responses += ['401' => ['description' => 'Not authenticated'] + $error];
		}
		if (!in_array($method, ['get', 'head', 'options'], true)) {
			$responses += ['403' => ['description' => 'Access denied or invalid CSRF token'] + $error];
		}
		if (!empty($op['requestBody'])) $responses += ['400' => ['description' => 'Invalid request body'] + $error];
		ksort($responses);
		$operation['responses'] = $responses;

		// Security follows Auth's settings; "auth" => true marks endpoints that require login themselves
		$operation['security'] = $auth->getOpenApiSecurity('ApiRouter', $method, !empty($op['auth']) ? true : ($public ? false : null));

		if (!empty($op['operation']) && is_array($op['operation'])) {
			$operation = array_replace_recursive($operation, $op['operation']);
		}
		return $operation;
	}

	/**
	 * Summary (first line) and description (rest) of a file's first docblock, read without running it
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	protected function docblock(string $file): array {
		$code = @file_get_contents($file, false, null, 0, 65536);
		if (!$code) return [null, null];
		foreach (token_get_all($code) as $token) {
			if (!is_array($token)) continue;
			if ($token[0] === T_DOC_COMMENT) {
				$text  = preg_replace(['#^/\*\*#', '#\*/$#'], '', trim($token[1]));
				$lines = array_map(fn($l) => trim(preg_replace('#^\s*\*\s?#', '', $l)), explode("\n", $text));
				$lines = array_values(array_filter($lines, fn($l) => $l !== '' && $l[0] !== '@'));
				if (!$lines) return [null, null];
				return [array_shift($lines), $lines ? implode("\n", $lines) : null];
			}
			if (!in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_NAMESPACE, T_STRING, T_NAME_QUALIFIED, T_NS_SEPARATOR], true)) break;
		}
		return [null, null];
	}

	/**
	 * JSON schema from a shorthand type or a nested field map
	 */
	protected function openApiSchema(mixed $type): array {
		if (is_array($type)) {
			$properties = [];
			foreach ($type as $name => $sub) $properties[$name] = $this->openApiSchema($sub);
			return ['type' => 'object', 'properties' => (object) $properties];
		}
		$map = [
			'string' => 'string', 'text' => 'string', 'int' => 'integer', 'integer' => 'integer',
			'bool' => 'boolean', 'boolean' => 'boolean', 'float' => 'number', 'number' => 'number',
			'array' => 'array', 'object' => 'object',
		];
		$type = strtolower((string) $type);
		if ($type === 'file') return ['type' => 'string', 'format' => 'binary'];
		if ($type === 'files') return ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'binary']];
		return ['type' => $map[$type] ?? 'string'];
	}

	// ─────────────────────────────────────────────────────────────────
	// Setup and admin
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Create site/api/ with an .htaccess that blocks direct requests to its PHP files
	 * (ProcessWire's .htaccess blocks them too; this is a second layer)
	 */
	protected function ensureSiteApiDir(): void {
		$dir = $this->wire()->config->paths->site . 'api/';
		$files = $this->wire()->files;
		if (!is_dir($dir)) $files->mkdir($dir);
		if (is_dir($dir) && !is_file($dir . '.htaccess')) {
			$files->filePutContents($dir . '.htaccess', "# Endpoints run only through /api/ (ApiRouter), never directly\nRequire all denied\n");
		}
	}

	/**
	 * Module config: the discovered routes
	 */
	public function getModuleConfigInputfields(InputfieldWrapper $inputfields): void {
		$this->refreshRoutes();
		$root   = rtrim($this->wire()->config->urls->root, '/') . '/' . self::prefix . '/';
		$rows   = '';
		foreach ($this->getRoutes() as $route) {
			foreach ($route['handlers'] as $i => $h) {
				$overridden = $i > 0 && $route['handlers'][0]['priority'] < $h['priority'] && ($route['handlers'][0]['method'] === '*' || $route['handlers'][0]['method'] === $h['method']);
				$rows .= '<tr' . ($overridden ? ' style="opacity:.5"' : '') . '>'
					. '<td>' . ($h['method'] === '*' ? 'any' : $h['method']) . (!empty($h['form']) ? ' (form)' : '') . '</td>'
					. '<td><code>' . htmlspecialchars($root . $route['path'] . '/') . '</code></td>'
					. '<td><code>' . htmlspecialchars($h['file']) . '</code>' . ($overridden ? ' (overridden by site/api)' : '') . '</td></tr>';
			}
		}
		$f = $this->wire()->modules->get('InputfieldMarkup');
		$f->label = 'Routes';
		$f->description = 'Endpoints found in site/api/ and in the api/ folders of installed site modules. Routes are discovered again on Modules → Refresh' . ($this->wire()->config->debug ? ' (and on every request while $config->debug is on).' : '.');
		$f->value = $rows
			? "<table class='uk-table uk-table-small uk-table-divider'><thead><tr><th>Method</th><th>URL</th><th>File</th></tr></thead><tbody>$rows</tbody></table>"
			: '<p>No endpoints yet. Add PHP files to <code>site/api/</code> or to a module\'s <code>api/</code> folder.</p>';
		$f->notes = 'Reserved (never routed here): ' . implode(', ', array_map(fn($r) => "/api/$r/", $this->getReservedRoutes()));
		if ($this->skipped) {
			$f->value .= '<p><strong>Skipped files:</strong></p><ul>' . implode('', array_map(
				fn($file, $reason) => '<li><code>' . htmlspecialchars($file) . '</code>: ' . htmlspecialchars($reason) . '</li>',
				array_keys($this->skipped), $this->skipped
			)) . '</ul>';
		}
		$inputfields->add($f);
	}
}

/**
 * Throw from an endpoint to send a JSON error: { success: false, message, errors? }
 *
 *   throw new ApiRouterException('Product not found', 404);
 *   throw new ApiRouterException('Validation failed', 422, ['email' => 'Required']);
 */
class ApiRouterException extends \RuntimeException {

	/** @var array Messages keyed by field path */
	public array $errors;

	public function __construct(string $message, int $code = 400, array $errors = []) {
		parent::__construct($message, $code);
		$this->errors = $errors;
	}
}
