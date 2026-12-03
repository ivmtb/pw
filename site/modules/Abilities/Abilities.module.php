<?php

namespace ProcessWire;

use Abilities\Ability;
use Abilities\AbilityException;
use Abilities\SchemaValidator;

/**
 * Abilities
 *
 * Registry of abilities: named actions with typed input (JSON Schema), a permission and a
 * handler. One definition serves every adapter: PHP ($abilities->run()), REST
 * (/api/abilities/…), OpenAPI, and MCP (the Mcp module). See AGENTS.md (agents), README.md
 * (humans) and API.md (PHP API).
 *
 *   Abilities.module.php   registry, run pipeline (access → input → handler → output → log)
 *   Abilities.config.php   settings (AbilitiesConfig)
 *   classes/               Ability, AbilityException, SchemaValidator (namespace Abilities)
 *   api/                   ApiRouter endpoints → /api/abilities/…
 *
 * Abilities are defined in files, one per ability, returning a definition array:
 *
 *   site/abilities/articles/search.php        → site/articles-search
 *   site/modules/Shop/abilities/refund.php    → shop/refund
 *
 * or in code with $abilities->register() / a hook after Abilities::discover.
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET  /api/abilities/                          abilities the current user may run
 *   GET  /api/abilities/{namespace}/{name}/       one ability's description
 *   POST /api/abilities/{namespace}/{name}/run/   run it with the JSON body as input
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property bool $logCalls Write every run to the "abilities" log
 *
 * @method array getSources() Folders with ability files: [['dir' => path, 'namespace' => string]] (hookable)
 * @method array discover() All abilities by name; hook after to add or remove (hookable)
 * @method mixed run(Ability|string $ability, array $input = [], string $via = 'php') Run an ability (hookable)
 *
 */
class Abilities extends WireData implements Module, ConfigurableModule {

	/** Folder name for ability files, in site/ and in each site module */
	const folder = 'abilities';

	/** @var array<string, Ability>|null Loaded abilities by name (null: not discovered yet) */
	protected ?array $abilities = null;

	/** @var array<string, array> Definitions from register() calls before discovery, by name */
	protected array $registered = [];

	public static function getModuleInfo(): array {
		return [
			'title' => 'Abilities',
			'version' => 100,
			'summary' => 'Registry of typed, permission-checked actions, exposed over PHP, REST, OpenAPI and MCP',
			'author' => 'Ivan Milincic',
			'icon' => 'bolt',
			'singular' => true,
			// Autoload so OpenApi can collect getOpenApi(); init() only registers the class loader.
			'autoload' => true,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'Auth', 'ApiRouter'],
		];
	}

	public function init(): void {
		// classes/Foo.php → \Abilities\Foo
		$this->wire()->classLoader->addNamespace('Abilities', __DIR__ . '/classes');
	}

	// ─────────────────────────────────────────────────────────────────
	// Registry
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Get an ability by name, or null
	 */
	public function getAbility(string $name): ?Ability {
		return $this->getAll()[$name] ?? null;
	}

	/**
	 * Whether an ability exists (regardless of the current user's access)
	 */
	public function hasAbility(string $name): bool {
		return isset($this->getAll()[$name]);
	}

	/**
	 * All abilities, by name, sorted by name
	 *
	 * @return array<string, Ability>
	 */
	public function getAll(): array {
		if ($this->abilities === null) {
			$this->abilities = []; // guard against recursion from hooks
			$this->abilities = $this->discover();
			ksort($this->abilities);
		}
		return $this->abilities;
	}

	/**
	 * Abilities the user (default: current user) may run
	 *
	 * @param array $filter Optional: ['mcp' => true] only abilities exposed to MCP,
	 *   ['readOnly' => true] only read-only ones, ['category' => 'content']
	 * @return array<string, Ability>
	 */
	public function getAllowed(?User $user = null, array $filter = []): array {
		$out = [];
		foreach ($this->getAll() as $name => $ability) {
			if (isset($filter['mcp']) && ($ability->mcp !== false) !== (bool) $filter['mcp']) continue;
			if (isset($filter['readOnly']) && ($ability->annotations['readOnly'] ?? false) !== (bool) $filter['readOnly']) continue;
			if (isset($filter['category']) && $ability->category !== $filter['category']) continue;
			if (!$ability->isAllowed($user)) continue;
			$out[$name] = $ability;
		}
		return $out;
	}

	/**
	 * Register an ability in code
	 *
	 * Call it any time before the abilities are used (e.g. in a module's init() or ready()),
	 * or add abilities with a hook after Abilities::discover. A registered ability replaces
	 * a file-based one with the same name.
	 *
	 * @param string $name {namespace}/{name}, lowercase kebab-case
	 * @param array $definition Same keys as an ability file
	 * @throws WireException When the definition is invalid
	 */
	public function register(string $name, array $definition): Ability {
		$ability = $this->wire(new Ability($name, $definition, 'code'));
		$this->registered[$name] = $definition;
		if ($this->abilities !== null) {
			$this->abilities[$name] = $ability;
			ksort($this->abilities);
		}
		return $ability;
	}

	/**
	 * Folders with ability files: site/abilities/ and abilities/ in each installed site module
	 *
	 * @return array List of ['dir' => absolute path with trailing slash, 'namespace' => string]
	 */
	public function ___getSources(): array {
		$config  = $this->wire()->config;
		$modules = $this->wire()->modules;
		$sources = [['dir' => $config->paths->site . self::folder . '/', 'namespace' => 'site']];

		foreach ($modules as $module) {
			$name = $module->className();
			if (!$modules->isInstalled($name)) continue;
			$file = $modules->getModuleFile($name);
			if (!$file || !str_starts_with($file, $config->paths->siteModules)) continue;
			$dir = dirname($file) . '/' . self::folder . '/';
			if (is_dir($dir)) $sources[] = ['dir' => $dir, 'namespace' => self::namespaceOf($name)];
		}
		return $sources;
	}

	/**
	 * Load all abilities: files from getSources(), then register() calls
	 *
	 * Invalid definitions are skipped and logged (in debug mode they throw).
	 * Hook after to add, replace or remove abilities: $event->return is name => Ability.
	 *
	 * @return array<string, Ability>
	 */
	public function ___discover(): array {
		$abilities = [];
		foreach ($this->getSources() as $source) {
			if (!is_dir($source['dir'])) continue;
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source['dir'], \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $info) {
				/** @var \SplFileInfo $info */
				if (!$info->isFile() || $info->getExtension() !== 'php') continue;
				$relative = substr($info->getPathname(), strlen($source['dir']), -4);
				// Files and folders starting with "_" or "." are helpers, not abilities
				if (preg_match('~(^|/)[_.]~', $relative)) continue;
				$name = $source['namespace'] . '/' . str_replace('/', '-', strtolower($relative));
				$this->addFromCallback($abilities, $name, $info->getPathname(), fn() => self::loadFile($info->getPathname()));
			}
		}
		foreach ($this->registered as $name => $definition) {
			$this->addFromCallback($abilities, $name, 'code', fn() => $definition);
		}
		return $abilities;
	}

	/**
	 * Add one ability to the list, logging (or in debug mode, throwing) invalid definitions
	 */
	protected function addFromCallback(array &$abilities, string $name, string $source, callable $definition): void {
		try {
			$data = $definition();
			if (!is_array($data)) throw new WireException("Ability '$name' ($source): the file must return a definition array");
			$abilities[$name] = $this->wire(new Ability($name, $data, $source));
		} catch (\Throwable $e) {
			if ($this->wire()->config->debug) throw $e;
			$this->wire()->log->error('Abilities: ' . $e->getMessage());
		}
	}

	/**
	 * Include an ability file in its own scope (no $this), with the ProcessWire API variables
	 */
	protected static function loadFile(string $file): mixed {
		return (static function () {
			extract(wire()->fuel()->getArray(), EXTR_SKIP);
			return include func_get_arg(0);
		})($file);
	}

	/**
	 * "ProjectTracking" → "project-tracking", "MyAPIClient" → "my-api-client"
	 */
	public static function namespaceOf(string $moduleName): string {
		$name = preg_replace('/([a-z0-9])([A-Z])/', '$1-$2', $moduleName);
		$name = preg_replace('/([A-Z]+)([A-Z][a-z])/', '$1-$2', $name);
		return strtolower($name);
	}

	// ─────────────────────────────────────────────────────────────────
	// Running
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Run an ability as the current user
	 *
	 * 1. Access: 401 for guests, 403 for other users without permission.
	 * 2. Input: validated against the input schema, defaults filled in (422 with errors).
	 * 3. Handler: JsonApiException, WirePermissionException and Wire404Exception keep their
	 *    meaning; other exceptions become a generic 500 and are logged.
	 * 4. Output: validated against the output schema when one is set (logged; throws in debug mode).
	 * 5. Logged to the "abilities" log when the logCalls setting is on.
	 *
	 * @param Ability|string $ability Ability or its name
	 * @param array $input Input as decoded from JSON (objects as associative arrays)
	 * @param string $via Caller for the log: php, rest, mcp, …
	 * @return mixed The handler's result
	 * @throws AbilityException
	 */
	public function ___run(Ability|string $ability, array $input = [], string $via = 'php'): mixed {
		$name = is_string($ability) ? $ability : $ability->name;
		try {
			$result = $this->runChecked($ability, $input);
			$this->logCall($name, $via, 'ok');
			return $result;
		} catch (AbilityException $e) {
			$this->logCall($name, $via, $e->error);
			throw $e;
		}
	}

	protected function runChecked(Ability|string $ability, array $input): mixed {
		if (is_string($ability)) {
			$name = $ability;
			$ability = $this->getAbility($name);
			if (!$ability) throw new AbilityException("Unknown ability '$name'", 'not_found', 404);
		}

		if (!$ability->isAllowed()) {
			throw $this->wire()->user->isLoggedin()
				? new AbilityException('You are not allowed to use this ability', 'forbidden', 403)
				: new AbilityException('Authentication required', 'unauthenticated', 401);
		}

		$errors = SchemaValidator::validate($input, $ability->inputSchema);
		if ($errors) throw new AbilityException('Invalid input', 'invalid_input', 422, $errors);

		try {
			$result = $ability->execute($input);
		} catch (AbilityException $e) {
			throw $e;
		} catch (JsonApiException $e) {
			$status = (int) $e->getCode();
			$error  = match (true) {
				$status === 401 => 'unauthenticated',
				$status === 403 => 'forbidden',
				$status === 404 => 'not_found',
				$status === 400, $status === 422 => 'invalid_input',
				default => 'failed',
			};
			throw new AbilityException($e->getMessage(), $error, $status ?: 500, $e->errors);
		} catch (WirePermissionException $e) {
			throw new AbilityException('Access denied', 'forbidden', 403);
		} catch (Wire404Exception $e) {
			throw new AbilityException($e->getMessage() ?: 'Not found', 'not_found', 404);
		} catch (\Throwable $e) {
			$this->wire()->log->error("Ability $ability->name: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
			if ($this->wire()->config->debug) throw $e;
			throw new AbilityException('The ability failed', 'failed', 500);
		}

		if ($ability->outputSchema) {
			$copy = json_decode(json_encode($result), true);
			$errors = SchemaValidator::validate($copy, $ability->outputSchema);
			if ($errors) {
				$message = "Ability $ability->name returned invalid output: " . json_encode($errors);
				if ($this->wire()->config->debug) throw new AbilityException($message, 'invalid_output', 500, $errors);
				$this->wire()->log->error($message);
			}
		}

		return $result;
	}

	protected function logCall(string $name, string $via, string $outcome): void {
		if (!$this->get('logCalls')) return;
		$user = $this->wire()->user;
		/** @var Auth|null $auth */
		$auth = $this->wire()->modules->get('Auth');
		$client = $auth ? $auth->getApiClient() : null;
		$this->wire()->log->save('abilities', "$name via $via by $user->name" . ($client ? " ($client)" : '') . ": $outcome");
	}

	// ─────────────────────────────────────────────────────────────────
	// OpenAPI
	// ─────────────────────────────────────────────────────────────────

	/**
	 * OpenAPI contribution: a typed "run" operation per ability the current user may run
	 *
	 * The generic /api/abilities/{namespace}/{name}/run/ route is documented by ApiRouter;
	 * these concrete paths add each ability's input and output schema.
	 */
	public function getOpenApi(): array {
		/** @var Auth $auth */
		$auth  = $this->wire()->modules->get('Auth');
		$root  = rtrim($this->wire()->config->urls->root, '/');
		$paths = [];

		foreach ($this->getAllowed() as $ability) {
			$output = $ability->outputSchema ? SchemaValidator::toJson($ability->outputSchema) : new \stdClass();
			$paths["$root/api/abilities/$ability->name/run/"] = [
				'post' => [
					'tags'        => ['Abilities'],
					'operationId' => 'ability_' . str_replace(['/', '-'], '_', $ability->name),
					'summary'     => $ability->label,
					'description' => $ability->description,
					'security'    => $auth->getOpenApiSecurity('ApiRouter', 'POST', !$ability->isPublic()),
					'requestBody' => [
						'required' => true,
						'content'  => ['application/json' => ['schema' => SchemaValidator::toJson($ability->inputSchema)]],
					],
					'responses'   => [
						'200' => ['description' => 'Result', 'content' => ['application/json' => ['schema' => [
							'type' => 'object', 'properties' => ['result' => $output],
						]]]],
						'401' => ['$ref' => '#/components/responses/AbilityError'],
						'403' => ['$ref' => '#/components/responses/AbilityError'],
						'422' => ['$ref' => '#/components/responses/AbilityError'],
					],
				],
			];
		}

		return [
			'tags'       => [['name' => 'Abilities', 'description' => 'Typed actions from the Abilities registry']],
			'paths'      => $paths,
			'components' => [
				'schemas'   => [
					'AbilityError' => [
						'type' => 'object',
						'required' => ['success', 'error', 'message'],
						'properties' => [
							'success' => ['type' => 'boolean', 'const' => false],
							'error'   => ['type' => 'string', 'enum' => ['not_found', 'unauthenticated', 'forbidden', 'invalid_input', 'invalid_output', 'failed']],
							'message' => ['type' => 'string'],
							'errors'  => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Input path => message'],
						],
					],
				],
				'responses' => [
					'AbilityError' => [
						'description' => 'Ability error',
						'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/AbilityError']]],
					],
				],
			],
		];
	}
}
