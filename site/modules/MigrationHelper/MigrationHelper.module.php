<?php

namespace ProcessWire;

/**
 * MigrationHelper
 *
 * Config migrations without the module prefix. A module's migrations/ folder has the same
 * structure and file format as RockMigrations/, but the file name is the full, global name:
 *
 *   site/modules/Shop/RockMigrations/fields/price.php   → field shop_price  (RockMigrations)
 *   site/modules/Shop/migrations/fields/price.php       → field price       (this module)
 *   site/modules/Shop/migrations/permissions/shop-manage.php → permission shop-manage
 *
 * Both folders can be used side by side. Names are global, so two modules may define the same
 * field or template: it is created once and only one file sets it up (the owner, see below);
 * the other definitions are skipped.
 *
 *   MigrationHelper.module.php   discovery, ownership, create and migrate (this file)
 *   RockMigrations/              afterAssets.php and beforeData.php: run this module's two passes
 *                                inside RockMigrations' config migration run
 *
 * Folder
 * ─────────────────────────────────────────────────────────────────────
 *   migrations/fields/{name}.php        return field settings ('type' required), as RockMigrations
 *   migrations/templates/{name}.php     return template settings
 *   migrations/permissions/{name}.php   return the title (string) or ['title' => …]
 *   migrations/roles/{name}.php         return the role's permissions (list)
 *   migrations/{beforeAssets|afterAssets|beforeData|afterData}.php   hook files
 *
 *   'renamedFrom' => 'old_name' (or a list) in any item file renames an existing item to the
 *   file's name before it is created, keeping its data, ids and access.
 *
 * Ownership
 * ─────────────────────────────────────────────────────────────────────
 *   1. A RockMigrations/ config file of the site or of an installed module that produces the
 *      same name owns it; every migrations/ definition is skipped.
 *   2. An existing field or template stays with the module that created it (its tag), so a
 *      module added later never takes over another module's field.
 *   3. Otherwise the first migrations/ file owns it: modules in alphabetical order.
 *   Skipped definitions are logged in the RockMigrations log (with a warning when a field's
 *   type differs from the owner's). When the owning module is uninstalled, the next definition
 *   takes over on the next run.
 *
 * Run order (inside one RockMigrations config migration run)
 * ─────────────────────────────────────────────────────────────────────
 *   RockMigrations beforeAssets → RockMigrations creates its items →
 *   migrations/ beforeAssets, renames, create items, migrations/ afterAssets →
 *   migrations/ beforeData, item settings, migrations/ afterData →
 *   RockMigrations sets its item settings → RockMigrations afterData
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 */
class MigrationHelper extends WireData implements Module {

	/** Folder name in each site module */
	const folder = 'migrations';

	/** Item folders, in the order items are created */
	const types = ['permissions', 'roles', 'fields', 'templates'];

	/** Hook files in the root of the folder */
	const hookFiles = ['beforeAssets', 'afterAssets', 'beforeData', 'afterData'];

	/** Definitions of the current run, set by migrateAssets() for migrateData() */
	protected ?array $current = null;

	public static function getModuleInfo(): array {
		return [
			'title' => 'MigrationHelper',
			'version' => 100,
			'summary' => 'Config migrations in a module\'s migrations/ folder, with names that are not prefixed',
			'author' => 'Ivan Milincic',
			'icon' => 'database',
			'singular' => true,
			'autoload' => true,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations'],
		];
	}

	public function init(): void {
		// Watch migrations/ folders so a change triggers a run. Priority false: RockMigrations
		// only detects the change and never runs these files itself (it would prefix the names).
		$rm = $this->rm();
		foreach ($this->getSources() as $dir) $rm->watch($dir, false, ['recursive' => true]);

		// after RockMigrations' own hook, which creates the module's RockMigrations/ items
		$this->addHookBefore('Modules::install', $this, 'hookModuleInstall', ['priority' => 200]);
	}

	// ─── Run ──────────────────────────────────────────────────────────────

	/**
	 * First pass: hook files beforeAssets, renames, create every owned item, afterAssets
	 *
	 * Called from RockMigrations/afterAssets.php of this module. With $module, only that
	 * module's items are migrated (on its install); ownership still looks at all modules.
	 *
	 * @param string|null $module Module name, or null for all installed modules
	 *
	 */
	public function migrateAssets(?string $module = null): void {
		$rm = $this->rm();
		$definitions = $this->getDefinitions($module);
		$this->current = $definitions;
		$sources = $this->hookSources($module);

		$rm->log('--- MigrationHelper: create assets (' . count($definitions) . ' items) ---');
		$this->runHookFiles('beforeAssets', $sources);

		foreach ($definitions as $d) {
			if ($d['owner'] !== null) {
				$rm->log("  Skip {$d['type']} {$d['name']} ({$d['url']}): defined by {$d['owner']}");
				if ($d['warning']) $rm->log("  WARNING: {$d['warning']}");
				continue;
			}
			$this->rename($d);
			$this->create($d);
		}

		$this->runHookFiles('afterAssets', $sources);
	}

	/**
	 * Second pass: hook files beforeData, settings of every owned item, afterData
	 *
	 * Called from RockMigrations/beforeData.php of this module.
	 *
	 * @param string|null $module Module name, or null for all installed modules
	 *
	 */
	public function migrateData(?string $module = null): void {
		$rm = $this->rm();
		$definitions = $this->current ?? $this->getDefinitions($module);
		$this->current = null;
		$sources = $this->hookSources($module);

		$rm->log('--- MigrationHelper: migrate data ---');
		$this->runHookFiles('beforeData', $sources);

		foreach ($definitions as $d) {
			if ($d['owner'] !== null) continue;
			$this->setData($d);
		}

		$this->runHookFiles('afterData', $sources);
	}

	/**
	 * Run both passes for one module before it is installed (its schema must exist first)
	 *
	 */
	public function hookModuleInstall(HookEvent $event): void {
		if ($this->wire()->config->noConfigMigrations) return;
		$name = (string) $event->arguments(0);
		if ($name === $this->className()) return;
		$file = $this->wire()->modules->getModuleFile($name);
		if (!$file || !is_dir(dirname($file) . '/' . self::folder)) return;
		$this->migrateAssets($name);
		$this->migrateData($name);
	}

	// ─── Discovery ────────────────────────────────────────────────────────

	/**
	 * migrations/ folders of installed site modules, by module name, alphabetical
	 *
	 * @param string|null $extra Also include this module, installed or not
	 * @return array [moduleName => absolute path]
	 *
	 */
	public function getSources(?string $extra = null): array {
		$modules = $this->wire()->modules;
		$sources = [];
		foreach (glob($this->wire()->config->paths->siteModules . '*/' . self::folder, GLOB_ONLYDIR) ?: [] as $dir) {
			$name = basename(dirname($dir));
			if ($name !== $extra && !$modules->isInstalled($name)) continue;
			$sources[$name] = $dir;
		}
		ksort($sources, SORT_STRING | SORT_FLAG_CASE);
		return $sources;
	}

	/**
	 * Every item definition in migrations/ folders, with its owner resolved
	 *
	 * Each definition: type (fields|templates|permissions|roles), name, module, file, url,
	 * config (array), owner (null when this file sets the item up, else the url of the file
	 * that does) and warning (string|null).
	 *
	 * @param string|null $module Only return this module's definitions (ownership still uses all)
	 * @return array
	 *
	 */
	public function getDefinitions(?string $module = null): array {
		$rockMigrations = $this->rockMigrationsNames($module);
		$all = [];
		$byKey = [];

		foreach ($this->getSources($module) as $moduleName => $dir) {
			foreach (self::types as $type) {
				foreach (glob("$dir/$type/*.php") ?: [] as $file) {
					$name = basename($file, '.php');
					if (str_starts_with($name, '.') || str_starts_with($name, '_')) continue;
					$all[] = [
						'type' => $type,
						'name' => $name,
						'module' => $moduleName,
						'file' => $file,
						'url' => $this->toUrl($file),
						'config' => $this->loadConfig($file, $type),
						'owner' => null,
						'warning' => null,
					];
					$byKey["$type:$name"][] = array_key_last($all);
				}
			}
		}

		foreach ($byKey as $key => $indexes) {
			// 1. a RockMigrations/ file, 2. the module that created the existing item (its tag),
			// 3. the first module alphabetically
			$owner = $rockMigrations[$key] ?? null;
			if ($owner === null) {
				$first = $all[$indexes[0]];
				$tags = $this->existingTags($first['type'], $first['name']);
				$ownerIndex = $indexes[0];
				foreach ($indexes as $i) {
					if (in_array(strtolower($all[$i]['module']), $tags, true)) {
						$ownerIndex = $i;
						break;
					}
				}
				$owner = $all[$ownerIndex];
			}
			foreach ($indexes as $i) {
				if ($all[$i]['file'] === $owner['file']) continue;
				$all[$i]['owner'] = $owner['url'];
				$all[$i]['warning'] = $this->conflict($all[$i], $owner);
			}
		}

		if ($module === null) return $all;
		return array_values(array_filter($all, fn($d) => $d['module'] === $module));
	}

	/**
	 * File that sets up the given item: a migrations/ file, or null when none does
	 *
	 * @param string $type fields|templates|permissions|roles
	 * @param string $name Item name
	 * @return string|null Absolute path
	 *
	 */
	public function definitionFile(string $type, string $name): ?string {
		foreach ($this->getDefinitions() as $d) {
			if ($d['type'] === $type && $d['name'] === $name && $d['owner'] === null) return $d['file'];
		}
		return null;
	}

	/**
	 * Lowercase tags of an existing field or template (the module that created it), else []
	 *
	 */
	protected function existingTags(string $type, string $name): array {
		if ($type !== 'fields' && $type !== 'templates') return [];
		$item = $this->getItem($type, $name);
		if (!$item) return [];
		return array_values(array_filter(preg_split('/\s+/', strtolower((string) $item->tags))));
	}

	/**
	 * Names RockMigrations config files produce, as "type:name" => ['url', 'config']
	 *
	 * site/RockMigrations/{type}/{name}.php → name; a module's → {module}_{name} (lowercase).
	 *
	 */
	protected function rockMigrationsNames(?string $extra): array {
		$config = $this->wire()->config;
		$modules = $this->wire()->modules;
		$names = [];
		$dirs = ['' => $config->paths->site . 'RockMigrations'];
		foreach (glob($config->paths->siteModules . '*/RockMigrations', GLOB_ONLYDIR) ?: [] as $dir) {
			$module = basename(dirname($dir));
			if ($module !== $extra && !$modules->isInstalled($module)) continue;
			$dirs[$module] = $dir;
		}
		foreach ($dirs as $module => $dir) {
			$prefix = $module === '' ? '' : strtolower($module) . '_';
			foreach (self::types as $type) {
				foreach (glob("$dir/$type/*.php") ?: [] as $file) {
					$name = basename($file, '.php');
					if (str_starts_with($name, '.')) continue;
					$names["$type:$prefix$name"] = ['url' => $this->toUrl($file), 'file' => $file, 'config' => null];
				}
			}
		}
		return $names;
	}

	/**
	 * Warning for a skipped definition that differs from its owner in a way that matters
	 *
	 */
	protected function conflict(array $d, array $owner): ?string {
		if ($d['type'] !== 'fields') return null;
		$ownerConfig = $owner['config'] ?? $this->loadConfig($owner['file'], 'fields');
		$a = $d['config']['type'] ?? null;
		$b = $ownerConfig['type'] ?? null;
		$strip = fn(string $t) => strtolower(preg_replace('/^Fieldtype/i', '', $t));
		if ($a === null || $b === null || $strip($a) === $strip($b)) return null;
		return "field {$d['name']} is type $b in {$owner['url']} but $a in {$d['url']}";
	}

	/**
	 * Read an item file as an array, like RockMigrations does
	 *
	 */
	protected function loadConfig(string $file, string $type): array {
		$config = $this->wire()->files->render($file, [], [
			'allowedPaths' => [
				$this->wire()->config->paths->siteModules,
				$this->wire()->config->paths->site . 'RockMigrations',
			],
		]);
		if ($type === 'permissions' && is_string($config)) $config = ['title' => $config];
		if (!is_array($config)) {
			if ($type === 'roles' || $type === 'templates') return [];
			throw new WireException('Not an array: ' . $this->toUrl($file));
		}

		// 'text*Language' → textLanguage when multi-language is installed, else text
		if (isset($config['type']) && is_string($config['type'])) {
			$suffix = $this->wire()->languages ? 'Language' : '';
			$config['type'] = str_ireplace('*language', $suffix, $config['type']);
		}
		return $config;
	}

	// ─── Items ────────────────────────────────────────────────────────────

	/**
	 * Rename an existing item listed in 'renamedFrom' to the file's name
	 *
	 */
	protected function rename(array $d): void {
		$from = (array) ($d['config']['renamedFrom'] ?? []);
		if (!count($from) || $this->getItem($d['type'], $d['name'])) return;
		foreach ($from as $old) {
			$item = $this->getItem($d['type'], (string) $old);
			if (!$item) continue;
			if ($item instanceof Template) {
				$fieldgroup = $item->fieldgroup;
				if ($fieldgroup && $fieldgroup->name === $item->name) {
					$fieldgroup->name = $d['name'];
					$fieldgroup->save();
				}
			} elseif ($item instanceof Page) {
				$item->of(false);
			}
			$item->name = $d['name'];
			$item->save();
			$this->rm()->log("  Renamed {$d['type']} $old to {$d['name']}");
			return;
		}
	}

	/**
	 * Create the item without its settings (they are set in migrateData())
	 *
	 */
	protected function create(array $d): void {
		$rm = $this->rm();
		$config = $d['config'];
		$name = $d['name'];
		switch ($d['type']) {
			case 'fields':
				if (empty($config['type'])) throw new WireException("No 'type' in {$d['url']}");
				$rm->createField($name, $config['type']);
				$rm->setFieldData($name, ['tags' => $d['module']]);
				break;
			case 'templates':
				$rm->createTemplate($name, false);
				$rm->setTemplateData($name, ['tags' => $d['module']]);
				break;
			case 'permissions':
				$rm->createPermission($name, $config['title'] ?? $name);
				break;
			case 'roles':
				$rm->createRole($name);
				break;
		}
	}

	/**
	 * Apply the item's settings
	 *
	 */
	protected function setData(array $d): void {
		$rm = $this->rm();
		$config = $d['config'];
		unset($config['renamedFrom']);
		switch ($d['type']) {
			case 'fields':
				$rm->setFieldData($d['name'], $config);
				break;
			case 'templates':
				if (count($config)) $rm->setTemplateData($d['name'], $config);
				break;
			case 'roles':
				$permissions = array_values(array_filter($config, 'is_int', ARRAY_FILTER_USE_KEY));
				$rm->setRolePermissions($d['name'], $permissions);
				break;
		}
	}

	/**
	 * Existing field, template, permission or role, or null
	 *
	 */
	protected function getItem(string $type, string $name): Field|Template|Page|null {
		$item = match ($type) {
			'fields' => $this->wire()->fields->get($name),
			'templates' => $this->wire()->templates->get($name),
			'permissions' => $this->wire()->permissions->get($name),
			'roles' => $this->wire()->roles->get($name),
			default => null,
		};
		if ($item instanceof Page && !$item->id) return null;
		return $item ?: null;
	}

	// ─── Helpers ──────────────────────────────────────────────────────────

	/**
	 * Run hook files ({folder}/{type}.php) of the given sources
	 *
	 */
	protected function runHookFiles(string $type, array $sources): void {
		foreach ($sources as $dir) {
			$file = "$dir/$type.php";
			if (!is_file($file)) continue;
			$this->rm()->log('  ' . $this->toUrl($file));
			(static function (string $file) { require $file; })($file);
		}
	}

	/**
	 * Folders whose hook files run with these definitions
	 *
	 */
	protected function hookSources(?string $module): array {
		$sources = $this->getSources($module);
		if ($module !== null) return array_intersect_key($sources, [$module => true]);
		return $sources;
	}

	protected function toUrl(string $file): string {
		return str_replace($this->wire()->config->paths->root, '/', $file);
	}

	protected function rm(): RockMigrations {
		return $this->wire()->modules->get('RockMigrations');
	}
}
