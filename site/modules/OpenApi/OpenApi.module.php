<?php

namespace ProcessWire;

/**
 * OpenApi
 *
 * One OpenAPI 3.1 document for all API modules, plus interactive docs.
 *
 *   GET /api/openapi/      the spec (JSON)
 *   GET /api/openapi/ui/   docs: Scalar (default) or Swagger UI, see the "Docs UI" setting
 *
 * The docs page HTML lives in views/ (scalar.php, swagger.php, login.php).
 *
 * Any loaded module can contribute by implementing a public method:
 *
 *   public function getOpenApi(): array {
 *     return ['paths' => [...], 'components' => ['schemas' => [...]], 'tags' => [...]];
 *   }
 *
 * No interface is needed, so contributing modules keep working when OpenApi isn't
 * installed. Contributions can reference the shared schemas this module defines:
 * #/components/schemas/Error and #/components/schemas/ValidationError.
 *
 * Access goes through the Auth module (CORS, API key, "Require Login" for OpenApi).
 *
 * @author Ivan Milincic <ivan@milincic.com>
 * @license MIT
 *
 * @method array getSpec() Complete OpenAPI document (hookable)
 * @method array getProviders() Modules that contribute to the spec (hookable)
 */
class OpenApi extends WireData implements Module, ConfigurableModule {

	/** URL path of the spec, relative to the site root. ApiRouter skips this path. */
	const urlPath = '/api/openapi/';

	/**
	 * Docs UIs: view file and pinned CDN version. Versions are pinned exactly and kept at
	 * least two weeks old when updated, so a broken or compromised release can't slip in.
	 */
	const docsUis = [
		'scalar'  => ['label' => 'Scalar',     'view' => 'scalar.php',  'version' => '1.80.0'],
		'swagger' => ['label' => 'Swagger UI', 'view' => 'swagger.php', 'version' => '5.17.14'],
	];

	public static function getModuleInfo(): array {
		return [
			'title'    => 'OpenAPI',
			'version'  => 111,
			'summary'  => 'One OpenAPI 3.1 spec for all API modules (/api/openapi/), with interactive docs (/api/openapi/ui/).',
			'author'   => 'Ivan Milincic',
			'singular' => true,
			'autoload' => true,
			'icon'     => 'book',
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.0', 'Auth'],
		];
	}

	public static function getDefaultData(): array {
		return [
			'title'       => '',
			'description' => '',
			'docsUi'      => 'scalar',
		];
	}

	public function __construct() {
		parent::__construct();
		foreach (self::getDefaultData() as $key => $value) $this->set($key, $value);
	}

	public function init(): void {
		$this->addHook(self::urlPath, function (HookEvent $event) {
			/** @var Auth $auth */
			$auth = $this->wire()->modules->get('Auth');
			if ($auth->authorizeApiRequest('OpenApi')) $this->sendSpec();
			$event->return = true;
		});
		$this->addHook(self::urlPath . 'ui/', function (HookEvent $event) {
			$this->sendUi();
			$event->return = true;
		});
	}

	/**
	 * New installs require login for the spec, since it describes the whole content model
	 */
	public function ___install(): void {
		$modules = $this->wire()->modules;
		$config  = $modules->getConfig('Auth');
		$apis    = is_array($config['requireLogin'] ?? null) ? $config['requireLogin'] : ['JsonApi'];
		if (!in_array('OpenApi', $apis, true)) {
			$config['requireLogin'] = array_values(array_merge($apis, ['OpenApi']));
			$modules->saveConfig('Auth', $config);
			$this->message('Auth: login is now required for the OpenAPI spec (Modules → Auth → Require Login).');
		}
	}

	/**
	 * Absolute URL of the spec or the docs page
	 */
	public function url(bool $ui = false): string {
		return rtrim($this->wire()->config->urls->httpRoot, '/') . self::urlPath . ($ui ? 'ui/' : '');
	}

	// ─────────────────────────────────────────────────────────────────
	// Spec
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Modules contributing to the spec: loaded modules with a public getOpenApi() method
	 *
	 * @return Module[]
	 */
	public function ___getProviders(): array {
		$providers = [];
		foreach ($this->wire()->modules as $module) {
			if ($module instanceof ModulePlaceholder || $module === $this) continue;
			if (method_exists($module, 'getOpenApi') && is_callable([$module, 'getOpenApi'])) {
				$providers[$module->className()] = $module;
			}
		}
		ksort($providers);
		return array_values($providers);
	}

	/**
	 * The complete OpenAPI document
	 */
	public function ___getSpec(): array {
		$config = $this->wire()->config;
		$title  = trim((string) $this->get('title')) ?: $config->httpHost . ' API';

		$spec = [
			'openapi' => '3.1.0',
			'info'    => array_filter([
				'title'       => $title,
				'version'     => date('Y-m-d', $this->lastModified()),
				'description' => trim((string) $this->get('description')) ?: null,
			]),
			'servers'    => [['url' => rtrim($config->urls->httpRoot, '/')]],
			'tags'       => [],
			'paths'      => [],
			'components' => ['schemas' => $this->sharedSchemas()],
		];

		foreach ($this->getProviders() as $module) {
			try {
				$part = $module->getOpenApi();
			} catch (\Throwable $e) {
				$this->wire()->log->error('OpenApi: ' . $module->className() . '::getOpenApi() failed: ' . $e->getMessage());
				continue;
			}
			if (is_array($part)) $spec = $this->merge($spec, $part);
		}

		$spec = $this->addLanguageParameter($spec);

		ksort($spec['paths']);
		foreach ($spec['components'] as $key => $items) {
			if (is_array($items)) ksort($spec['components'][$key]);
		}
		if (!count($spec['tags'])) unset($spec['tags']);

		return $spec;
	}

	/**
	 * Add the shared ?lang parameter to every operation, when LanguageSupport is installed
	 *
	 * Auth applies ?lang to every API request (see Auth::applyRequestLanguage()), so it is
	 * documented once as #/components/parameters/Lang. Operations that already define a
	 * `lang` parameter keep their own.
	 */
	protected function addLanguageParameter(array $spec): array {
		$languages = $this->wire()->languages;
		if (!$languages) return $spec;

		$names = [];
		foreach ($languages as $language) $names[] = $language->name;

		$spec['components']['parameters']['Lang'] ??= [
			'name'        => 'lang',
			'in'          => 'query',
			'required'    => false,
			'description' => 'Language name. Without it, the default language is used. An unknown name returns 400. '
				. 'Values, labels and messages are in this language; a plain string written to a multi-language field is saved in it.',
			'schema'      => ['type' => 'string', 'enum' => $names],
		];
		$ref = ['$ref' => '#/components/parameters/Lang'];

		foreach ($spec['paths'] as $path => $operations) {
			foreach ($operations as $method => $operation) {
				if (!is_array($operation) || !in_array($method, ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'], true)) continue;
				$params = (array) ($operation['parameters'] ?? []);
				if (in_array('lang', array_column($params, 'name'), true) || in_array($ref, $params, true)) continue;
				$params[] = $ref;
				$spec['paths'][$path][$method]['parameters'] = $params;
			}
		}
		return $spec;
	}

	/**
	 * Schemas every contributing module can reference
	 */
	protected function sharedSchemas(): array {
		return [
			'Error' => [
				'type'       => 'object',
				'required'   => ['success', 'message'],
				'properties' => [
					'success' => ['type' => 'boolean', 'const' => false],
					'message' => ['type' => 'string'],
				],
			],
			'ValidationError' => [
				'type'       => 'object',
				'required'   => ['success', 'message', 'errors'],
				'properties' => [
					'success' => ['type' => 'boolean', 'const' => false],
					'message' => ['type' => 'string'],
					'errors'  => [
						'type'                 => 'object',
						'description'          => 'Messages keyed by field path, e.g. "gallery.0.caption"',
						'additionalProperties' => ['type' => 'string'],
					],
				],
			],
		];
	}

	/**
	 * Merge a module's contribution into the spec
	 *
	 * Paths merge per method, components per name (first definition wins), tags by name,
	 * root security requirements are de-duplicated.
	 */
	protected function merge(array $spec, array $part): array {
		foreach ((array) ($part['paths'] ?? []) as $path => $operations) {
			foreach ((array) $operations as $method => $operation) {
				$spec['paths'][$path][$method] ??= $operation;
			}
		}
		foreach ((array) ($part['components'] ?? []) as $type => $items) {
			foreach ((array) $items as $name => $item) {
				$spec['components'][$type][$name] ??= $item;
			}
		}
		$tagNames = array_column($spec['tags'], 'name');
		foreach ((array) ($part['tags'] ?? []) as $tag) {
			if (isset($tag['name']) && !in_array($tag['name'], $tagNames, true)) {
				$spec['tags'][] = $tag;
				$tagNames[] = $tag['name'];
			}
		}
		foreach ((array) ($part['security'] ?? []) as $requirement) {
			$spec['security'] ??= [];
			if (!in_array($requirement, $spec['security'], false)) $spec['security'][] = $requirement;
		}
		return $spec;
	}

	/**
	 * Last change to templates, fields or modules, used as the spec version
	 */
	protected function lastModified(): int {
		$database = $this->wire()->database;
		$time = 0;
		try {
			$time = (int) $database->query('SELECT UNIX_TIMESTAMP(MAX(modified)) FROM modules')->fetchColumn();
		} catch (\Throwable $e) {
			// modules table without "modified" column: fall back to now
		}
		return $time ?: time();
	}

	// ─────────────────────────────────────────────────────────────────
	// Output
	// ─────────────────────────────────────────────────────────────────

	/** JSON flags for the spec */
	const jsonFlags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

	protected function sendSpec(): void {
		$flags = self::jsonFlags;
		if ($this->wire()->input->get->bool('pretty')) $flags |= JSON_PRETTY_PRINT;
		try {
			$json = json_encode($this->getSpec(), $flags);
			$status = 200;
		} catch (\Throwable $e) {
			$this->wire()->log->error('OpenApi: ' . $e->getMessage());
			$json = '{"success":false,"message":"Server error"}';
			$status = 500;
		}
		while (ob_get_level()) ob_end_clean();
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo $json;
	}

	/**
	 * Docs page (views/scalar.php or views/swagger.php)
	 *
	 * The spec is embedded in the page, so it is shown only to visitors who may see it:
	 * logged in when "Require Login" includes OpenApi or when API keys are required
	 * (a browser can't send one). "Try it" requests use the visitor's session.
	 */
	protected function sendUi(): void {
		/** @var Auth $auth */
		$auth   = $this->wire()->modules->get('Auth');
		$config = $this->wire()->config;
		$user   = $this->wire()->user;
		$title  = htmlspecialchars(trim((string) $this->get('title')) ?: $config->httpHost . ' API');

		while (ob_get_level()) ob_end_clean();
		header('Content-Type: text/html; charset=utf-8');
		header('Cache-Control: no-store');
		header('X-Robots-Tag: noindex');

		if (($auth->requiresLogin('OpenApi') || $auth->requiresApiKey()) && !$user->isLoggedin()) {
			http_response_code(401);
			echo $this->renderView('login.php', [
				'title'    => $title,
				'loginUrl' => htmlspecialchars($config->urls->admin . '?' . http_build_query(['redirect' => self::urlPath . 'ui/'])),
			]);
			return;
		}

		$ui = self::docsUis[$this->get('docsUi')] ?? self::docsUis['scalar'];
		// JSON_HEX_* keep "</script>" and quotes inside strings from ending the script block
		$safe = self::jsonFlags | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		try {
			$specJson = json_encode($this->getSpec(), $safe);
		} catch (\Throwable $e) {
			$this->wire()->log->error('OpenApi: ' . $e->getMessage());
			http_response_code(500);
			echo 'Server error';
			return;
		}
		$csrf = $user->isLoggedin() ? (string) $this->wire()->session->CSRF()->getTokenValue() : '';

		echo $this->renderView($ui['view'], [
			'title'    => $title,
			'specJson' => $specJson,
			'csrfJson' => json_encode($csrf, $safe),
			'version'  => $ui['version'],
		]);
	}

	/**
	 * Render a file from views/ with the given variables
	 */
	protected function renderView(string $file, array $vars): string {
		return $this->wire()->files->render(__DIR__ . "/views/$file", $vars, [
			'allowedPaths' => [__DIR__ . '/views/'],
		]);
	}

	// ─────────────────────────────────────────────────────────────────
	// Module config
	// ─────────────────────────────────────────────────────────────────

	public static function getModuleConfigInputfields(array $data): InputfieldWrapper {
		$data    = array_merge(self::getDefaultData(), $data);
		$modules = wire('modules');
		$wrap    = new InputfieldWrapper();

		$f = $modules->get('InputfieldMarkup');
		$f->label = 'Links';
		$root = rtrim(wire('config')->urls->root, '/');
		$f->value = "<p><a href='$root/api/openapi/ui/' target='_blank'>API docs</a> · "
			. "<a href='$root/api/openapi/?pretty=1' target='_blank'>OpenAPI spec (JSON)</a></p>"
			. '<p>Who may view them is set in Modules → Auth → Require Login (OpenAPI).</p>';
		$wrap->add($f);

		$f = $modules->get('InputfieldRadios');
		$f->attr('name', 'docsUi');
		$f->label = 'Docs UI';
		$f->description = 'Interactive docs at /api/openapi/ui/, loaded from cdn.jsdelivr.net.';
		$f->notes = 'Scalar renders unions (page templates) and nullable values best and shows code samples. Telemetry is turned off for both.';
		foreach (self::docsUis as $key => $ui) $f->addOption($key, "{$ui['label']} {$ui['version']}");
		$f->optionColumns = 1;
		$f->value = isset(self::docsUis[$data['docsUi']]) ? $data['docsUi'] : 'scalar';
		$wrap->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'title');
		$f->label = 'API title';
		$f->notes = 'Default: "{host} API"';
		$f->value = $data['title'];
		$wrap->add($f);

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'description');
		$f->label = 'API description';
		$f->description = 'Shown at the top of the docs. Markdown is supported.';
		$f->value = $data['description'];
		$f->rows = 4;
		$wrap->add($f);

		return $wrap;
	}
}
