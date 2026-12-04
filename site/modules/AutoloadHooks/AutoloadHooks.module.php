<?php

namespace ProcessWire;

/**
 * AutoloadHooks
 *
 * Attaches hooks defined in files, one hook per file, returning a definition array:
 *
 *   site/hooks/pages-saved.php                 → site/pages-saved
 *   site/hooks/pages/saved.php                 → site/pages-saved
 *   site/modules/Shop/hooks/order-paid.php     → shop/order-paid
 *
 * A module's hooks are attached while the module is installed, even when the module itself
 * is not autoload. Files and folders starting with "_" or "." are skipped. See AGENTS.md
 * (agents) and README.md (humans).
 *
 *   AutoloadHooks.module.php   discovery, cache and attaching (this file)
 *   AutoloadHooks.config.php   settings page: lists the hooks (AutoloadHooksConfig)
 *
 * Hook file:
 *
 *   return [
 *     'hook'     => 'Pages::saved(template=article)',  // string, CSV or array (required)
 *     'handler'  => function (HookEvent $event) {},    // callable (required)
 *     'type'     => 'after',                           // before|after|method|property (default after)
 *     'priority' => 100,                               // lower runs first (default 100)
 *     'when'     => 'init',                            // init|ready: when to attach (default init)
 *   ];
 *
 * Discovery and cache
 * ─────────────────────────────────────────────────────────────────────
 * Hook files are discovered on Modules → Refresh (and on module install/uninstall) and the
 * definitions (without handlers) are cached. Each request attaches the hooks from the cache and
 * includes a hook file only when its hook first fires. With $config->debug on, files are
 * discovered on every request, so new and changed files work immediately.
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @method array getSources() Folders with hook files: [['dir' => path, 'namespace' => string, 'module' => string]] (hookable)
 * @method array discover() All hook definitions by id; hook after to change or remove (hookable)
 *
 */
class AutoloadHooks extends WireData implements Module, ConfigurableModule {

	/** Folder name for hook files, in site/ and in each site module */
	const folder = 'hooks';

	/** WireCache key for the discovered definitions */
	const cacheKey = 'AutoloadHooks.hooks';

	/** Allowed keys in a hook file */
	const keys = ['hook', 'handler', 'type', 'priority', 'when'];

	/** Allowed values for 'type' */
	const types = ['before', 'after', 'method', 'property'];

	/** Allowed values for 'when' */
	const stages = ['init', 'ready'];

	/** @var array<string, array>|null Definitions without handlers, by id (null: not loaded yet) */
	protected ?array $hooks = null;

	/** @var array<string, callable|false> Handlers loaded in this request, by id (false: failed to load) */
	protected array $handlers = [];

	/** @var array<string, string> ProcessWire hook ids (CSV) by hook file id, for attached hooks */
	protected array $attached = [];

	public static function getModuleInfo(): array {
		return [
			'title' => 'Autoload Hooks',
			'version' => 101,
			'summary' => 'Attaches hooks defined in files in site/hooks/ and in site modules\' hooks/ folders',
			'author' => 'Ivan Milincic',
			'icon' => 'plug',
			'singular' => true,
			'autoload' => true,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	public function init(): void {
		// The set of sources changes on refresh and when a module is installed or uninstalled
		$clear = fn() => $this->clearCache();
		$this->addHookAfter('Modules::refresh', $clear);
		$this->addHookAfter('Modules::install', $clear);
		$this->addHookAfter('Modules::uninstall', $clear);
		$this->attach('init');
	}

	public function ready(): void {
		$this->attach('ready');
	}

	public function ___uninstall(): void {
		$this->clearCache();
	}

	// ─────────────────────────────────────────────────────────────────
	// Definitions and cache
	// ─────────────────────────────────────────────────────────────────

	/**
	 * All hook definitions (without handlers), by id
	 *
	 * Each item: ['id', 'hook' => string[], 'type', 'priority', 'when', 'file', 'module'].
	 * 'file' is relative to the ProcessWire root, 'module' is the module name or '' for site/hooks/.
	 *
	 * @return array<string, array>
	 */
	public function getAll(): array {
		if ($this->hooks !== null) return $this->hooks;
		$cache = $this->wire()->cache;
		$debug = $this->wire()->config->debug;

		$cached = $cache->get(self::cacheKey);
		if (!$debug && is_array($cached)) return $this->hooks = $cached;

		$this->hooks = []; // guard against recursion from hooks
		$hooks = [];
		foreach ($this->discover() as $id => $definition) {
			$this->handlers[$id] = $definition['handler'];
			unset($definition['handler']);
			$hooks[$id] = $definition;
		}
		// In debug mode this runs on every request: write only when something changed
		if ($hooks !== $cached) $cache->save(self::cacheKey, $hooks, WireCache::expireNever);
		return $this->hooks = $hooks;
	}

	/**
	 * Discover the hook files again and cache them (the settings page uses this)
	 *
	 * Already attached hooks stay attached for the rest of this request.
	 *
	 * @return array<string, array> Same as getAll()
	 */
	public function refresh(): array {
		$this->clearCache();
		return $this->getAll();
	}

	/**
	 * Delete the cached definitions, so the next request discovers the hook files again
	 */
	public function clearCache(): void {
		$this->wire()->cache->delete(self::cacheKey);
		$this->hooks = null;
	}

	/**
	 * The handler of a hook file, or null when the file can't be loaded
	 *
	 * Includes the file on first use in a request.
	 */
	public function getHandler(string $id): ?callable {
		if (!array_key_exists($id, $this->handlers)) $this->handlers[$id] = $this->loadHandler($id);
		return $this->handlers[$id] ?: null;
	}

	/**
	 * ProcessWire hook ids (CSV, for $wire->removeHook()) of an attached hook file, or ''
	 */
	public function getAttachedId(string $id): string {
		return $this->attached[$id] ?? '';
	}

	/**
	 * Folders with hook files: hooks/ in each installed site module, then site/hooks/
	 *
	 * Site hooks come last, so at equal priority they run after module hooks.
	 *
	 * @return array List of ['dir' => absolute path with trailing slash, 'namespace' => string, 'module' => string]
	 */
	public function ___getSources(): array {
		$config  = $this->wire()->config;
		$modules = $this->wire()->modules;
		$sources = [];

		$dirs = glob($config->paths->siteModules . '*/' . self::folder, GLOB_ONLYDIR) ?: [];
		sort($dirs);
		foreach ($dirs as $dir) {
			$name = $this->moduleInDir(dirname($dir));
			if ($name === '' || !$modules->isInstalled($name)) continue;
			$sources[] = ['dir' => "$dir/", 'namespace' => self::namespaceOf($name), 'module' => $name];
		}

		$sources[] = ['dir' => $config->paths->site . self::folder . '/', 'namespace' => 'site', 'module' => ''];
		return $sources;
	}

	/**
	 * Load all hook definitions from getSources()
	 *
	 * Runs only when the cache is rebuilt (every request in debug mode). Invalid definitions
	 * are skipped and logged (in debug mode they throw). Hook after to change or remove
	 * definitions: $event->return is id => definition. Every definition must keep its 'file':
	 * handlers are loaded from it on cached requests. To add a hook in code, use $wire->addHook*().
	 *
	 * @return array<string, array> id => ['id', 'hook', 'handler', 'type', 'priority', 'when', 'file', 'module']
	 */
	public function ___discover(): array {
		$hooks = [];
		foreach ($this->getSources() as $source) {
			if (!is_dir($source['dir'])) continue;
			$files = [];
			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source['dir'], \FilesystemIterator::SKIP_DOTS));
			foreach ($iterator as $info) {
				/** @var \SplFileInfo $info */
				if (!$info->isFile() || $info->getExtension() !== 'php') continue;
				$relative = substr($info->getPathname(), strlen($source['dir']), -4);
				// Files and folders starting with "_" or "." are helpers, not hooks
				if (preg_match('~(^|/)[_.]~', $relative)) continue;
				$files[$relative] = $info->getPathname();
			}
			ksort($files); // stable order: the file system doesn't guarantee one
			foreach ($files as $relative => $file) {
				$id = $source['namespace'] . '/' . str_replace('/', '-', strtolower($relative));
				try {
					$hooks[$id] = $this->normalize($id, self::loadFile($file), $file, $source['module']);
				} catch (\Throwable $e) {
					if ($this->wire()->config->debug) throw $e;
					$this->wire()->log->error('AutoloadHooks: ' . $e->getMessage());
				}
			}
		}
		return $hooks;
	}

	/**
	 * Validate a hook file's definition and fill in defaults
	 *
	 * @param string $file Absolute path
	 * @throws WireException When the definition is invalid
	 */
	protected function normalize(string $id, mixed $data, string $file, string $module): array {
		$file  = str_replace($this->wire()->config->paths->root, '', $file);
		$where = "Hook '$id' (/$file)";
		if (!is_array($data)) throw new WireException("$where: the file must return a definition array");

		$unknown = array_diff(array_keys($data), self::keys);
		if ($unknown) throw new WireException("$where: unknown key(s) " . implode(', ', $unknown) . '. Allowed: ' . implode(', ', self::keys));

		$hook = $data['hook'] ?? null;
		// Not split on commas: selectors can contain them. ProcessWire splits CSV itself.
		if (is_string($hook)) $hook = [$hook];
		if (!is_array($hook)) throw new WireException("$where: 'hook' must be a string or an array of strings");
		$hook = array_values(array_filter(array_map(fn($h) => is_string($h) ? trim($h) : '', $hook), 'strlen'));
		if (!$hook) throw new WireException("$where: 'hook' is required, e.g. 'Pages::saved'");

		if (!is_callable($data['handler'] ?? null)) throw new WireException("$where: 'handler' must be a callable, e.g. function (HookEvent \$event) {}");

		$type = $data['type'] ?? 'after';
		if (!in_array($type, self::types, true)) throw new WireException("$where: 'type' must be one of " . implode(', ', self::types));

		$when = $data['when'] ?? 'init';
		if (!in_array($when, self::stages, true)) throw new WireException("$where: 'when' must be one of " . implode(', ', self::stages));

		$priority = $data['priority'] ?? 100;
		if (!is_int($priority) && !is_float($priority)) throw new WireException("$where: 'priority' must be a number");

		return [
			'id' => $id,
			'hook' => $hook,
			'handler' => $data['handler'],
			'type' => $type,
			'priority' => $priority,
			'when' => $when,
			'file' => $file,
			'module' => $module,
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Attaching
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Attach the hooks for one stage (init or ready)
	 *
	 * Each hook gets a small wrapper that loads the hook file's handler when it first fires.
	 */
	protected function attach(string $stage): void {
		$wire = $this->wire();
		foreach ($this->getAll() as $id => $hook) {
			if ($hook['when'] !== $stage || isset($this->attached[$id])) continue;
			// The handler's return value is passed on: path hooks (URL hooks) and new methods
			// answer with it; ProcessWire ignores it for before/after hooks
			$handler = function (HookEvent $event) use ($id) {
				$handler = $this->getHandler($id);
				return $handler ? $handler($event) : null;
			};
			$options = ['priority' => $hook['priority']];
			$this->attached[$id] = match ($hook['type']) {
				'before' => $wire->addHookBefore($hook['hook'], $handler, null, $options),
				'after' => $wire->addHookAfter($hook['hook'], $handler, null, $options),
				'method' => $wire->addHookMethod($hook['hook'], $handler, null, $options),
				'property' => $wire->addHookProperty($hook['hook'], $handler, null, $options),
			};
		}
	}

	/**
	 * Include a cached hook's file and return its handler, or false
	 *
	 * A missing or invalid file, or a definition that changed since it was cached, means the
	 * cache is stale: it is cleared so the next request discovers the files again.
	 */
	protected function loadHandler(string $id): callable|false {
		$cached = $this->getAll()[$id] ?? null;
		try {
			if (!$cached) throw new WireException("Hook '$id' is not registered");
			$file = $this->wire()->config->paths->root . $cached['file'];
			if (!is_file($file)) throw new WireException("Hook '$id': file /$cached[file] not found. Refresh modules.");
			$definition = $this->normalize($id, self::loadFile($file), $file, $cached['module']);
			foreach (['hook', 'type', 'priority', 'when'] as $key) {
				if ($definition[$key] === $cached[$key]) continue;
				$this->wire()->log->save('autoload-hooks', "Hook '$id': '$key' changed since the hooks were cached; using the cached value until the next request");
				$this->clearCache();
				break;
			}
			return $definition['handler'];
		} catch (\Throwable $e) {
			$this->clearCache();
			if ($this->wire()->config->debug) throw $e;
			$this->wire()->log->error('AutoloadHooks: ' . $e->getMessage());
			return false;
		}
	}

	// ─────────────────────────────────────────────────────────────────
	// Helpers
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Name of the installable module in a site module folder, or ''
	 *
	 * The folder name when it is a module (the usual case), otherwise the first installed
	 * module whose file is in the folder.
	 */
	protected function moduleInDir(string $dir): string {
		$modules = $this->wire()->modules;
		$name = basename($dir);
		if ($modules->isInstalled($name)) return $name;
		foreach (glob("$dir/*.module{,.php}", GLOB_BRACE) ?: [] as $file) {
			$name = preg_replace('/\.module(\.php)?$/', '', basename($file));
			if ($modules->isInstalled($name)) return $name;
		}
		return '';
	}

	/**
	 * Include a hook file in its own scope (no $this), with the ProcessWire API variables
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
}
