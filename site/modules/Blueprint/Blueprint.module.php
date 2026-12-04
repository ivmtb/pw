<?php

namespace ProcessWire;

/**
 * Blueprint
 *
 * Reference module for this headless site. Copy it when starting a new module and keep
 * the same structure (see README.md for humans, AGENTS.md for agents):
 *
 *   Blueprint.module.php         module class (this file)
 *   Blueprint.config.php         module settings (BlueprintConfig)
 *   migrations/                  schema: fields, templates, roles, permissions (+ hook files),
 *                                one file per item, file name = name (MigrationHelper)
 *   api/                         ApiRouter endpoints → /api/blueprint/…
 *   abilities/                   abilities → blueprint/… (Abilities module)
 *   hooks/                       hooks → blueprint/… (AutoloadHooks module)
 *   classes/                     PHP classes in namespace Blueprint
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET /api/blueprint/items/  — published Blueprint items the current user can view
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property int $itemsLimit Maximum number of items returned by GET /api/blueprint/items/
 *
 */
class Blueprint extends WireData implements Module, ConfigurableModule {

	/** Schema names used in code, defined in migrations/ (file name = name) */
	const field_summary = 'summary';
	const template_item = 'blueprint_item';
	const template_items = 'blueprint_items';
	const permission_manage = 'blueprint-manage';
	const role_editor = 'blueprint-editor';

	public static function getModuleInfo(): array {
		return [
			'title' => 'Blueprint',
			'version' => 110,
			'summary' => 'Reference module showing the structure every site module should follow',
			'author' => 'Ivan Milincic',
			'icon' => 'book',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations', 'MigrationHelper', 'ApiRouter'],
		];
	}

	public function init(): void {
		// classes/Foo.php → \Blueprint\Foo
		$this->wire()->classLoader->addNamespace('Blueprint', __DIR__ . '/classes');
	}

	/**
	 * Find the items returned by GET /api/blueprint/items/
	 *
	 * @return PageArray
	 *
	 */
	public function findItems(): PageArray {
		$limit = max(1, (int) $this->itemsLimit);
		return $this->wire()->pages->find('template=' . self::template_item . ", sort=-created, limit=$limit");
	}
}
