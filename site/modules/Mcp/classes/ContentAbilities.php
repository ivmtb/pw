<?php

namespace Mcp;

use Abilities\AbilityException;
use ProcessWire\Field;
use ProcessWire\FieldtypePage;
use ProcessWire\JsonApi;
use ProcessWire\Mcp;
use ProcessWire\Page;
use ProcessWire\Pagefiles;
use ProcessWire\Template;
use ProcessWire\User;
use ProcessWire\Wire;
use ProcessWire\WireException;

/**
 * Typed content abilities for templates that opt in to MCP
 *
 * A template opts in with an "mcp" setting in its RockMigrations file:
 *
 *   'mcp' => ['find', 'get', 'create', 'update', 'trash'],
 *   'mcpFields' => ['title', 'body', 'images'],      // optional: only these fields
 *   'mcpDescription' => 'Blog articles',              // optional: what these pages are
 *
 * Each operation becomes an ability "content/{template}-{operation}" with MCP tool name
 * "{operation}_{template}" (find_article, create_article, …). Reading and writing go through
 * JsonApi's service methods, so access control and validation are the same as /api/pw/.
 * Input schemas are built per request for the current user: fields the user can't edit
 * are left out.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class ContentAbilities extends Wire {

	/** Operations a template can opt in to, in tool order */
	const operations = ['find', 'get', 'create', 'update', 'trash'];

	/** Page keys returned to clients (JsonApi returns more) */
	const pageKeys = ['id', 'title', 'name', 'path', 'template', 'published', 'hidden', 'created', 'modified', 'numChildren', 'access', 'parent', 'fields'];

	/** Maximum nesting of repeater fields in input schemas */
	const maxDepth = 2;

	protected Mcp $mcp;

	public function __construct(Mcp $mcp) {
		parent::__construct();
		$this->mcp = $mcp;
	}

	/**
	 * Templates with an "mcp" setting and their operations
	 *
	 * @return array<string, string[]> template name => operations
	 */
	public function getTemplates(): array {
		$out = [];
		foreach ($this->wire()->templates as $template) {
			/** @var Template $template */
			if ($template->flags & Template::flagSystem) continue;
			// Website templates (Cms module) belong to the websites' own MCP servers, never here
			if ($template->name === 'website' || str_starts_with($template->name, 'website_')) continue;
			$ops = $template->get('mcp');
			if (!is_array($ops) || !$ops) continue;
			$ops = array_values(array_intersect(self::operations, $ops));
			if ($ops) $out[$template->name] = $ops;
		}
		return $out;
	}

	/**
	 * Ability definitions for all opted-in templates: ability name => definition
	 */
	public function getDefinitions(): array {
		$definitions = [];
		foreach ($this->getTemplates() as $name => $ops) {
			$template = $this->wire()->templates->get($name);
			foreach ($ops as $op) {
				$definition = $this->{'define' . ucfirst($op)}($template);
				$definition['category'] = 'content';
				$definition['mcp'] = ['name' => $this->toolName($template, $op)];
				$definitions[$this->abilityName($template, $op)] = $definition;
			}
		}
		return $definitions;
	}

	/**
	 * What MCP exposes for one template, for the read-only "MCP" tab in the template editor
	 *
	 * Uses the same rules as the tools themselves (getTemplates(), allows(), field kinds and
	 * Mcp::fieldInputSchema()), so the tab shows what clients actually get.
	 *
	 * @return array{
	 *   enabled: bool,
	 *   operations: string[],
	 *   unknownOperations: string[],
	 *   description: string,
	 *   mcpFields: string[]|null,
	 *   unknownFields: string[],
	 *   tools: array<string, array{tool: string, ability: string, permission: string}>,
	 *   fields: array<int, array{name: string, label: string, kind: string, access: string, restricted: bool}>,
	 *   roles: array<int, array{name: string, mcpUse: bool, superuser: bool, operations: array<string, bool>}>,
	 *   file: string|null
	 * }
	 */
	public function describe(Template $template): array {
		$setting = $template->get('mcp');
		$setting = is_array($setting) ? array_values(array_filter($setting, 'is_string')) : [];
		$ops = $this->getTemplates()[$template->name] ?? [];

		$only = $template->get('mcpFields');
		$only = is_array($only) && $only ? array_values($only) : null;

		$tools = [];
		foreach ($ops as $op) {
			$tools[$op] = [
				'tool' => $this->toolName($template, $op),
				'ability' => $this->abilityName($template, $op),
				'permission' => $this->permissionLabel($op),
			];
		}

		return [
			'enabled' => (bool) $ops,
			'operations' => $ops,
			'unknownOperations' => array_values(array_diff($setting, self::operations)),
			'description' => trim((string) $template->get('mcpDescription')),
			'mcpFields' => $only,
			'unknownFields' => $only ? array_values(array_filter($only, fn($name) => !$template->fieldgroup->hasField($name))) : [],
			'tools' => $tools,
			'fields' => $this->describeFields($template, $only),
			'roles' => $ops ? $this->describeRoles($template, $ops) : [],
			'file' => $this->migrationFile($template),
		];
	}

	/**
	 * Every field of the template and how MCP clients see it:
	 * "write" (read and write), "read" (read-only kind), "excluded" (not in mcpFields)
	 */
	protected function describeFields(Template $template, ?array $only): array {
		$out = [];
		foreach ($template->fieldgroup as $field) {
			/** @var Field $field */
			if (str_starts_with($field->name, 'repeater_')) continue;
			$kind = $this->jsonApi()->fieldKind($field);
			if (in_array($kind, JsonApi::noValueKinds, true)) continue;
			$ctx = $template->fieldgroup->getFieldContext($field) ?: $field;
			if ($only !== null && !in_array($field->name, $only, true)) {
				$access = 'excluded';
			} elseif (in_array($kind, JsonApi::readOnlyKinds, true) || $this->mcp->fieldInputSchema($field, $ctx, 0) === null) {
				$access = 'read';
			} else {
				$access = 'write';
			}
			$out[] = [
				'name' => $field->name,
				'label' => (string) $ctx->getLabel(),
				'kind' => $kind,
				'access' => $access,
				'restricted' => (bool) $field->useRoles,
			];
		}
		return $out;
	}

	/**
	 * Which roles can run each operation: a user with only that role (plus guest), checked
	 * with allows(). Real users combine all their roles.
	 */
	protected function describeRoles(Template $template, array $ops): array {
		$roles = $this->wire()->roles;
		$guest = $roles->getGuestRole();
		$out = [];
		foreach ($roles->find('sort=name') as $role) {
			/** @var \ProcessWire\Role $role */
			if ($role->id === $guest->id) continue;
			$user = $this->wire()->users->newUser();
			$user->roles->add($guest);
			$user->roles->add($role);
			$allowed = [];
			foreach ($ops as $op) $allowed[$op] = $this->allows($op, $user, $template);
			$out[] = [
				'name' => $role->name,
				'mcpUse' => $user->hasPermission(Mcp::permission_use),
				'superuser' => $user->isSuperuser(),
				'operations' => $allowed,
			];
		}
		return $out;
	}

	/**
	 * Migration file that defines the template, relative to the site root, or null
	 *
	 * site/RockMigrations/templates/{name}.php, a module's migrations/templates/{name}.php
	 * (MigrationHelper), or a module's RockMigrations/templates/{file}.php for templates named
	 * {module_name}_{file} (Shop + product.php → shop_product).
	 */
	protected function migrationFile(Template $template): ?string {
		$config = $this->wire()->config;
		$root = $config->paths->root;
		$candidates = [$config->paths->site . "RockMigrations/templates/$template->name.php"];
		$helper = $this->wire()->modules->isInstalled('MigrationHelper') ? $this->wire()->modules->get('MigrationHelper') : null;
		if ($helper) $candidates[] = (string) $helper->definitionFile('templates', $template->name);
		foreach (glob($config->paths->siteModules . '*/RockMigrations/templates/*.php') ?: [] as $file) {
			$module = basename(dirname($file, 3));
			$prefix = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $module)) . '_';
			if ($prefix . basename($file, '.php') === $template->name) $candidates[] = $file;
		}
		foreach ($candidates as $file) {
			if (is_file($file)) return str_replace($root, '', $file);
		}
		return null;
	}

	// ─────────────────────────────────────────────────────────────────
	// Operations
	// ─────────────────────────────────────────────────────────────────

	protected function defineFind(Template $template): array {
		$label = $template->getLabel();
		$names = $this->viewableFieldNames($template);
		return [
			'label' => "Find $label",
			'description' => trim($this->about($template) . " Search and list \"$label\" pages. Returns id, title, path and status of each; "
				. 'add "fields" to include field values. Use get_' . $this->toolSlug($template) . ' for all values of one page.'),
			'permission' => fn(User $user) => $this->allows('find', $user, $template),
			'annotations' => ['readOnly' => true, 'idempotent' => true],
			'input' => [
				'type' => 'object',
				'properties' => array_filter([
					'q' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Text that the title or name contains'],
					'filter' => ['type' => 'string', 'maxLength' => 1000, 'description' => 'Optional ProcessWire selector on field values, e.g. "price<100, featured=1"'],
					'parent' => ['type' => ['integer', 'string'], 'description' => 'Only children of this page (ID or path)'],
					'status' => ['enum' => ['published', 'unpublished', 'all'], 'default' => 'published', 'description' => 'Unpublished pages are only returned to users who can edit them'],
					'sort' => ['type' => 'string', 'default' => '-modified', 'description' => 'Field names, comma separated, "-" for descending, e.g. "-created" or "title"'],
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
					'start' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Offset for paging'],
					'fields' => $names ? ['type' => 'array', 'items' => ['enum' => $names], 'uniqueItems' => true, 'description' => 'Field values to include for each page'] : null,
				]),
				'additionalProperties' => false,
			],
			'output' => [
				'type' => 'object',
				'properties' => [
					'total' => ['type' => 'integer'], 'start' => ['type' => 'integer'], 'limit' => ['type' => 'integer'],
					'items' => ['type' => 'array', 'items' => ['type' => 'object']],
				],
			],
			'execute' => function (array $input) use ($template) {
				$api = $this->jsonApi();
				$fields = $this->allowedFieldNames($template, $input['fields'] ?? []);
				$result = $api->findPages([
					'template' => $template->name,
					'q'        => $input['q'] ?? '',
					'selector' => $input['filter'] ?? '',
					'parent'   => $input['parent'] ?? '',
					'status'   => $input['status'],
					'sort'     => $input['sort'],
					'limit'    => $input['limit'],
					'start'    => $input['start'],
					'fields'   => $fields ?: null,
				]);
				return [
					'total' => $result['total'],
					'start' => $result['start'],
					'limit' => $result['limit'],
					'items' => array_map(fn($item) => $this->shapeSummary($item), $result['items']),
				];
			},
		];
	}

	protected function defineGet(Template $template): array {
		$label = $template->getLabel();
		return [
			'label' => "Get $label",
			'description' => trim($this->about($template) . " One \"$label\" page with all its field values."),
			'permission' => fn(User $user) => $this->allows('get', $user, $template),
			'annotations' => ['readOnly' => true, 'idempotent' => true],
			'input' => [
				'type' => 'object',
				'required' => ['id'],
				'properties' => ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => "ID of the $label page"]],
				'additionalProperties' => false,
			],
			'output' => ['type' => 'object'],
			'execute' => function (array $input) use ($template) {
				$page = $this->pageOf($template, $input['id']);
				return $this->shapePage($this->jsonApi()->getPageData($page, $this->outputFields($template)));
			},
		];
	}

	protected function defineCreate(Template $template): array {
		$label = $template->getLabel();
		$parents = $this->parentHint($template);
		return [
			'label' => "Create $label",
			'description' => trim($this->about($template) . " Create a new \"$label\" page. It is saved unpublished (a draft) unless "
				. '"published" is true. Returns the new page.'),
			'permission' => fn(User $user) => $this->allows('create', $user, $template),
			'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => false],
			// Built for the current user: fields they can't edit are left out
			'input' => $this->writeSchema($template, true, $parents),
			'output' => ['type' => 'object'],
			'execute' => function (array $input) use ($template) {
				$input['parent'] ??= $this->defaultParent($template);
				$input['published'] ??= false;
				$page = $this->savePage($template, null, $input);
				return $this->shapePage($this->jsonApi()->getPageData($page, $this->outputFields($template)));
			},
		];
	}

	protected function defineUpdate(Template $template): array {
		$label = $template->getLabel();
		return [
			'label' => "Update $label",
			'description' => trim($this->about($template) . " Change a \"$label\" page. Only the given values change. Returns the updated page."),
			'permission' => fn(User $user) => $this->allows('update', $user, $template),
			'annotations' => ['readOnly' => false, 'destructive' => false, 'idempotent' => true],
			'input' => $this->writeSchema($template, false, ''),
			'output' => ['type' => 'object'],
			'execute' => function (array $input) use ($template) {
				$page = $this->pageOf($template, $input['id']);
				unset($input['id']);
				$page = $this->savePage($template, $page, $input);
				return $this->shapePage($this->jsonApi()->getPageData($page, $this->outputFields($template)));
			},
		];
	}

	protected function defineTrash(Template $template): array {
		$label = $template->getLabel();
		return [
			'label' => "Trash $label",
			'description' => "Move a \"$label\" page to the trash. An editor can restore it from the trash in the admin.",
			'permission' => fn(User $user) => $this->allows('trash', $user, $template),
			'annotations' => ['readOnly' => false, 'destructive' => true, 'idempotent' => true],
			'input' => [
				'type' => 'object',
				'required' => ['id'],
				'properties' => ['id' => ['type' => 'integer', 'minimum' => 1, 'description' => "ID of the $label page"]],
				'additionalProperties' => false,
			],
			'output' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'trashed' => ['type' => 'boolean']]],
			'execute' => function (array $input) use ($template) {
				$page = $this->pageOf($template, $input['id']);
				$this->jsonApi()->trashPage($page);
				return ['id' => (int) $input['id'], 'trashed' => true];
			},
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Shared with other MCP servers (the Cms module's website tools)
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Create ($page null) or update a page of $template from tool input
	 *
	 * Input: field values by name in the content tools' format (files and images as
	 * {add: [{url, description?}], remove: [basename]}, downloaded before anything is saved),
	 * plus "parent", "published", "hidden", "name", "position". Reads and writes go through
	 * JsonApi, so access, validation and the Cms rules apply.
	 *
	 * @throws AbilityException|\ProcessWire\JsonApiException
	 */
	public function savePage(Template $template, ?Page $page, array $input): Page {
		[$data, $files] = $this->splitInput($template, $input);
		$downloads = $this->downloadFiles($template, $files);
		if ($page === null) {
			$data['template'] = $template->name;
			$page = $this->jsonApi()->createPage($data);
		} elseif ($data) {
			$page = $this->jsonApi()->updatePage($page, $data);
		} elseif (!$files) {
			throw new AbilityException('Nothing to change', 'invalid_input', 422);
		} elseif (!$page->editable()) {
			throw new AbilityException('Access denied', 'forbidden', 403);
		}
		return $this->applyFiles($page, $files, $downloads);
	}

	/**
	 * Typed input schemas of the template's fields the current user may write (as in the
	 * create/update tools), and which are required on create
	 *
	 * @return array{fields: array<string, array>, required: string[]}
	 */
	public function fieldInputSchemas(Template $template): array {
		$fields = [];
		$required = [];
		foreach ($this->writableFields($template) as $field) {
			$ctx = $template->fieldgroup->getFieldContext($field) ?: $field;
			$schema = $this->mcp->fieldInputSchema($field, $ctx, 0);
			if ($schema === null) continue;
			$fields[$field->name] = $schema;
			if ($ctx->required || $field->name === 'title') $required[] = $field->name;
		}
		return ['fields' => $fields, 'required' => $required];
	}

	// ─────────────────────────────────────────────────────────────────
	// Input schemas
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Input schema of create (all writable fields, required ones required) or update (id + optional fields)
	 */
	protected function writeSchema(Template $template, bool $create, string $parentHint): array {
		$properties = [];
		$required = [];

		if (!$create) {
			$properties['id'] = ['type' => 'integer', 'minimum' => 1, 'description' => 'ID of the page to change'];
			$required[] = 'id';
		}

		foreach ($this->writableFields($template) as $field) {
			$ctx = $template->fieldgroup->getFieldContext($field) ?: $field;
			$schema = $this->mcp->fieldInputSchema($field, $ctx, 0);
			if ($schema === null) continue;
			$properties[$field->name] = $schema;
			if ($create && ($ctx->required || $field->name === 'title')) $required[] = $field->name;
		}

		if ($create) {
			$properties['parent'] = ['type' => ['integer', 'string'], 'description' => 'Parent page (ID or path). ' . $parentHint];
		}
		$properties['published'] = ['type' => 'boolean', 'description' => $create
			? 'Publish right away (needs publish permission). Default: false, saved as a draft'
			: 'true publishes, false unpublishes (needs publish permission)'];
		$properties['name'] = ['type' => 'string', 'pattern' => '^[a-z0-9][a-z0-9_.-]*$', 'maxLength' => 128,
			'description' => 'URL name of the page. Default: generated from the title'];

		$schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
		if ($required) $schema['required'] = $required;
		return $schema;
	}

	/**
	 * Input schema of one field, by JsonApi kind (null: not writable here)
	 *
	 * Called through Mcp::fieldInputSchema(), which is hookable for custom fieldtypes.
	 */
	public function fieldSchema(Field $field, Field $ctx, int $depth): ?array {
		$api   = $this->jsonApi();
		$kind  = $api->fieldKind($field);
		$label = $ctx->getLabel() ?: $field->name;
		$about = rtrim(trim($label . ($ctx->description ? '. ' . trim($ctx->description) : '')), '.');
		$with  = fn(array $schema, string $more = '') => $schema + ['description' => trim("$about $more")];

		switch ($kind) {
			case 'text':
			case 'textarea':
				$max = (int) $field->get('maxlength');
				return $with(['type' => 'string'] + ($max > 0 ? ['maxLength' => $max] : []));
			case 'richtext':
				return $with(['type' => 'string'], '(HTML)');
			case 'email':
				return $with(['type' => 'string'], '(email address)');
			case 'url':
				return $with(['type' => 'string'], '(URL)');
			case 'selector':
			case 'module':
				return $with(['type' => ['string', 'null']]);
			case 'integer':
				return $with(array_filter([
					'type' => ['integer', 'null'],
					'minimum' => is_numeric($field->get('min')) ? $field->get('min') + 0 : null,
					'maximum' => is_numeric($field->get('max')) ? $field->get('max') + 0 : null,
				], fn($v) => $v !== null));
			case 'float':
				return $with(['type' => ['number', 'null']]);
			case 'decimal':
				return $with(['type' => ['string', 'number', 'null']], '(decimal number)');
			case 'checkbox':
				return $with(['type' => 'boolean']);
			case 'toggle':
				return $with(['enum' => [true, false, null]]);
			case 'datetime':
				return $with(['type' => ['string', 'null']], '(ISO 8601 date or date-time, e.g. 2026-12-31 or 2026-12-31T14:00:00)');
			case 'options':
				return $this->optionsSchema($field, $about);
			case 'page':
				return $this->pageRefSchema($field, $about);
			case 'file':
			case 'image':
				return $this->filesSchema($field, $kind, $about);
			case 'repeater':
			case 'fieldsetPage':
				return $depth >= self::maxDepth ? null : $this->repeaterSchema($field, $kind, $about, $depth);
		}
		return null; // read-only, layout or custom kinds
	}

	protected function optionsSchema(Field $field, string $about): array {
		$titles = [];
		foreach ($field->type->getOptions($field) as $option) $titles[] = (string) ($option->title ?: $option->value);
		$multiple = in_array('InputfieldHasArrayValue', \ProcessWire\wireClassImplements((string) ($field->get('inputfieldClass') ?: 'InputfieldSelect')), true);
		$item = count($titles) && count($titles) <= 100 ? ['enum' => $titles] : ['type' => ['string', 'integer']];
		return $multiple
			? ['type' => 'array', 'items' => $item, 'description' => "$about (option titles)"]
			: ['anyOf' => [$item, ['type' => 'null']], 'description' => "$about (option title)"];
	}

	protected function pageRefSchema(Field $field, string $about): array {
		$ids = array_merge((array) $field->get('template_ids'), (int) $field->get('template_id') ? [(int) $field->get('template_id')] : []);
		$targets = [];
		$exposed = $this->getTemplates();
		foreach ($ids as $id) {
			$t = $this->wire()->templates->get((int) $id);
			if (!$t) continue;
			$targets[] = in_array('find', $exposed[$t->name] ?? [], true)
				? $t->getLabel() . ' (find them with find_' . $this->toolSlug($t) . ')'
				: $t->getLabel();
		}
		$hint = $targets ? ' Page IDs of: ' . implode(', ', $targets) . '.' : ' Page IDs.';
		$multiple = (int) $field->get('derefAsPage') === FieldtypePage::derefAsPageArray;
		return $multiple
			? ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => "$about.$hint The list replaces all current values."]
			: ['type' => ['integer', 'null'], 'description' => "$about.$hint"];
	}

	protected function filesSchema(Field $field, string $kind, string $about): array {
		$extensions = implode(', ', $this->fieldExtensions($field));
		$max = (int) $field->get('maxFiles');
		$noun = $kind === 'image' ? 'images' : 'files';
		return [
			'type' => 'object',
			'description' => "$about. Add $noun from public URLs ($extensions)"
				. ($max === 1 ? '; holds one file, a new one replaces it' : ($max > 1 ? "; at most $max" : '')) . ', or remove existing ones by file name.',
			'properties' => [
				'add' => ['type' => 'array', 'items' => [
					'type' => 'object',
					'required' => ['url'],
					'properties' => [
						'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Public http(s) URL to download'],
						'description' => ['type' => 'string', 'description' => $kind === 'image' ? 'Alt text / caption' : 'Description'],
					],
					'additionalProperties' => false,
				]],
				'remove' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'File names (basename) to remove, as returned by get'],
			],
			'additionalProperties' => false,
		];
	}

	protected function repeaterSchema(Field $field, string $kind, string $about, int $depth): ?array {
		$template = $field->type->getRepeaterTemplate($field);
		if (!$template) return null;
		$properties = [];
		foreach ($template->fieldgroup as $sub) {
			/** @var Field $sub */
			if (str_starts_with($sub->name, 'repeater_')) continue;
			$ctx = $template->fieldgroup->getFieldContext($sub) ?: $sub;
			$schema = $this->mcp->fieldInputSchema($sub, $ctx, $depth + 1);
			if ($schema !== null && !in_array($this->jsonApi()->fieldKind($sub), ['file', 'image'], true)) $properties[$sub->name] = $schema;
		}
		$fields = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
		if ($kind === 'fieldsetPage') {
			return ['type' => 'object', 'description' => "$about. Only the given values change.",
				'properties' => ['fields' => $fields], 'required' => ['fields'], 'additionalProperties' => false];
		}
		return [
			'type' => 'array',
			'description' => "$about. The full list of items: items with an id are updated, items without one are added, existing items left out are removed.",
			'items' => [
				'type' => 'object',
				'required' => ['fields'],
				'properties' => ['id' => ['type' => 'integer', 'description' => 'ID of an existing item'], 'fields' => $fields],
				'additionalProperties' => false,
			],
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Execution helpers
	// ─────────────────────────────────────────────────────────────────

	/**
	 * A page of this template by ID (404 for other templates, so a tool can't reach other content)
	 */
	protected function pageOf(Template $template, int $id): Page {
		$page = $this->jsonApi()->getPage($id);
		if ($page->template->id !== $template->id) {
			throw new AbilityException("No {$template->getLabel()} page with ID $id", 'not_found', 404);
		}
		return $page;
	}

	/**
	 * Split tool input into a JsonApi body and file operations (file/image fields)
	 *
	 * @return array{0: array, 1: array} [JsonApi body, field name => {add?, remove?}]
	 */
	protected function splitInput(Template $template, array $input): array {
		$data = [];
		$fields = [];
		$files = [];
		foreach ($input as $key => $value) {
			if (in_array($key, ['parent', 'published', 'hidden', 'name', 'position'], true)) { $data[$key] = $value; continue; }
			$field = $template->fieldgroup->getField($key);
			if ($field && in_array($this->jsonApi()->fieldKind($field), ['file', 'image'], true)) {
				$files[$key] = $value;
				continue;
			}
			$fields[$key] = $value;
		}
		if ($fields) $data['fields'] = $fields;
		return [$data, $files];
	}

	/**
	 * Download all files to add before anything is saved, so a bad URL fails the whole call
	 *
	 * @return array field name => list of [path, description]
	 */
	protected function downloadFiles(Template $template, array $files): array {
		$downloads = [];
		$errors = [];
		if (!array_filter(array_column($files, 'add'))) return [];
		$remote = $this->wire(new RemoteFile());
		$dir = $this->wire()->files->tempDir('mcp-' . bin2hex(random_bytes(4)))->get();
		$maxBytes = max(1, (int) $this->mcp->get('maxDownloadMb')) * 1048576;
		foreach ($files as $name => $ops) {
			$field = $template->fieldgroup->getField($name);
			foreach ($ops['add'] ?? [] as $i => $item) {
				try {
					$path = $remote->download($item['url'], $this->fieldExtensions($field), $maxBytes, $dir);
					$downloads[$name][] = [$path, (string) ($item['description'] ?? '')];
				} catch (WireException $e) {
					$errors["$name.add.$i.url"] = $e->getMessage();
				}
			}
		}
		if ($errors) throw new AbilityException('Could not download files', 'invalid_input', 422, $errors);
		return $downloads;
	}

	/**
	 * Add downloaded files and remove the listed ones, then save
	 */
	protected function applyFiles(Page $page, array $files, array $downloads): Page {
		if (!$files) return $page;
		$errors = [];
		$page->of(false);
		foreach ($files as $name => $ops) {
			$field = $page->template->fieldgroup->getField($name);
			if (!$page->editable($name)) { $errors[$name] = 'Not allowed to edit this field'; continue; }
			/** @var Pagefiles $pagefiles */
			$pagefiles = $page->getUnformatted($name);
			foreach ($ops['remove'] ?? [] as $i => $basename) {
				$file = $pagefiles->get((string) $basename);
				$file ? $pagefiles->delete($file) : ($errors["$name.remove.$i"] = "No file '$basename'");
			}
			$max = (int) $field->get('maxFiles');
			foreach ($downloads[$name] ?? [] as [$path, $description]) {
				if ($max === 1) foreach ($pagefiles->getArray() as $old) $pagefiles->delete($old);
				elseif ($max > 1 && $pagefiles->count() >= $max) { $errors[$name] = "Holds at most $max files"; break; }
				$pagefiles->add($path);
				$file = $pagefiles->last();
				if ($description !== '') $file->description = $description;
			}
			$page->trackChange($name);
		}
		if ($errors) throw new AbilityException('Could not update files', 'invalid_input', 422, $errors);
		$page->save();
		$this->wire()->pages->uncache($page);
		return $this->wire()->pages->get($page->id);
	}

	/**
	 * The only page that can hold new pages of this template, or null when there are none or several
	 */
	protected function defaultParent(Template $template): ?int {
		$candidates = $this->parentCandidates($template);
		if (count($candidates) === 1) return $candidates[0]->id;
		$list = implode(', ', array_map(fn(Page $p) => "$p->id ($p->path)", array_slice($candidates, 0, 10)));
		throw new AbilityException(
			$candidates ? "Choose a parent: $list" : "No page can hold new {$template->getLabel()} pages for you",
			'invalid_input', 422, ['parent' => $candidates ? 'Required: several parents are possible' : 'No possible parent']
		);
	}

	/**
	 * Pages the current user may add pages of this template to (from the template's parentTemplates)
	 *
	 * @return Page[]
	 */
	protected function parentCandidates(Template $template): array {
		$ids = array_filter(array_map('intval', (array) $template->parentTemplates));
		if (!$ids) return [];
		$found = $this->wire()->pages->find('template=' . implode('|', $ids) . ', include=unpublished, limit=50');
		return array_values(array_filter($found->getArray(), fn(Page $p) => $p->viewable(false) && $p->addable($template)));
	}

	/**
	 * Ability name of an operation: content/{template}-{op}, "_" → "-"
	 */
	public function abilityName(Template $template, string $op): string {
		return 'content/' . str_replace('_', '-', strtolower($template->name)) . "-$op";
	}

	/**
	 * MCP tool name of an operation: {op}_{template}, "-" → "_"
	 */
	public function toolName(Template $template, string $op): string {
		return "{$op}_" . $this->toolSlug($template);
	}

	/**
	 * Whether the user may run an operation on this template (the tool's permission check)
	 *
	 * find/get: page-view, create: page-edit + create role, update: page-edit,
	 * trash: page-delete; all in the template's context.
	 */
	public function allows(string $op, User $user, Template $template): bool {
		return match ($op) {
			'find', 'get' => $user->hasPermission('page-view', $template),
			'create' => $this->canCreate($user, $template),
			'update' => $user->hasPermission('page-edit', $template),
			'trash' => $user->hasPermission('page-delete', $template),
			default => false,
		};
	}

	/**
	 * Permission an operation checks, for display
	 */
	public function permissionLabel(string $op): string {
		return match ($op) {
			'find', 'get' => 'page-view',
			'create' => 'page-edit + create access',
			'update' => 'page-edit',
			'trash' => 'page-delete',
			default => '',
		};
	}

	/**
	 * Whether the user may create pages of this template: edit access plus, when the template
	 * defines access, the create role ("page-create" is not a role permission in ProcessWire)
	 */
	protected function canCreate(User $user, Template $template): bool {
		if ($user->isSuperuser()) return true;
		if (!$user->hasPermission('page-edit', $template)) return false;
		if (!$template->useRoles) return true;
		foreach ($user->roles as $role) {
			if (in_array($role->id, (array) $template->createRoles)) return true;
		}
		return false;
	}

	protected function parentHint(Template $template): string {
		$candidates = $this->parentCandidates($template);
		if (count($candidates) === 1) return 'Optional: defaults to ' . $candidates[0]->path;
		if (!$candidates) return 'Required.';
		$list = implode(', ', array_map(fn(Page $p) => "$p->id ($p->path)", array_slice($candidates, 0, 10)));
		return "Required. One of: $list";
	}

	// ─────────────────────────────────────────────────────────────────
	// Fields
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Fields of the template exposed to MCP (mcpFields, or all)
	 *
	 * @return Field[]
	 */
	protected function exposedFields(Template $template): array {
		$only = $template->get('mcpFields');
		$out = [];
		foreach ($template->fieldgroup as $field) {
			/** @var Field $field */
			if (is_array($only) && $only && !in_array($field->name, $only, true)) continue;
			if (str_starts_with($field->name, 'repeater_')) continue;
			$kind = $this->jsonApi()->fieldKind($field);
			if (in_array($kind, JsonApi::noValueKinds, true)) continue;
			$out[] = $field;
		}
		return $out;
	}

	/**
	 * @return Field[] Exposed fields the current user may edit and JsonApi can write
	 */
	protected function writableFields(Template $template): array {
		$user = $this->wire()->user;
		return array_values(array_filter($this->exposedFields($template), fn(Field $f) =>
			!in_array($this->jsonApi()->fieldKind($f), JsonApi::readOnlyKinds, true)
			&& ($user->isSuperuser() || !$f->useRoles || $f->editable())
		));
	}

	/**
	 * @return string[] Names of exposed fields the current user may view
	 */
	protected function viewableFieldNames(Template $template): array {
		$user = $this->wire()->user;
		$names = [];
		foreach ($this->exposedFields($template) as $field) {
			if ($user->isSuperuser() || !$field->useRoles || $field->viewable()) $names[] = $field->name;
		}
		return $names;
	}

	/**
	 * Field names for get/create/update output: mcpFields, or all
	 */
	protected function outputFields(Template $template): array {
		$only = $template->get('mcpFields');
		return is_array($only) && $only ? $this->viewableFieldNames($template) : ['*'];
	}

	protected function allowedFieldNames(Template $template, array $requested): array {
		return array_values(array_intersect($requested, $this->viewableFieldNames($template)));
	}

	/**
	 * @return string[] Lowercase extensions a file field accepts
	 */
	protected function fieldExtensions(Field $field): array {
		$ext = preg_split('/[\s,]+/', strtolower((string) $field->get('extensions')), -1, PREG_SPLIT_NO_EMPTY);
		return $ext ?: ($field->type instanceof \ProcessWire\FieldtypeImage ? ['jpg', 'jpeg', 'png', 'gif', 'webp'] : []);
	}

	// ─────────────────────────────────────────────────────────────────
	// Output
	// ─────────────────────────────────────────────────────────────────

	protected function shapePage(array $data): array {
		return array_intersect_key($data, array_flip(self::pageKeys));
	}

	protected function shapeSummary(array $item): array {
		$keep = ['id', 'title', 'path', 'published', 'hidden', 'modified', 'fields'];
		return array_intersect_key($item, array_flip($keep));
	}

	protected function about(Template $template): string {
		$text = trim((string) $template->get('mcpDescription'));
		return $text === '' ? '' : rtrim($text, '.') . '.';
	}

	protected function toolSlug(Template $template): string {
		return str_replace('-', '_', strtolower($template->name));
	}

	protected function jsonApi(): JsonApi {
		/** @var JsonApi $api */
		$api = $this->wire()->modules->get('JsonApi');
		return $api;
	}
}
