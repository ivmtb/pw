<?php

namespace Abilities;

use ProcessWire\User;
use ProcessWire\Wire;
use ProcessWire\WireException;

/**
 * One ability: a named action with typed input, a permission and a handler
 *
 * Created by the Abilities module from a definition array (an ability file or
 * Abilities::register()). Run it through the module so permission, validation and
 * logging always apply: $abilities->run('site/articles-search', ['q' => 'pw']).
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Ability extends Wire {

	/** Name pattern: {namespace}/{name}, both lowercase kebab-case */
	const namePattern = '/^[a-z0-9]+(?:-[a-z0-9]+)*\/[a-z0-9]+(?:-[a-z0-9]+)*$/';

	/** Keys a definition may have */
	const definitionKeys = ['label', 'description', 'category', 'permission', 'public', 'input', 'output', 'annotations', 'mcp', 'execute'];

	/** Annotation keys (MCP: {key}Hint) */
	const annotationKeys = ['readOnly', 'destructive', 'idempotent', 'openWorld'];

	public readonly string $name;
	public readonly string $label;
	public readonly string $description;
	public readonly string $category;
	public readonly array $inputSchema;
	public readonly ?array $outputSchema;
	public readonly array $annotations;
	/** False, or MCP options: ['name' => tool name, 'title' => tool title] */
	public readonly array|false $mcp;
	/** File that defined the ability, or "code" */
	public readonly string $source;

	protected mixed $permission;
	protected bool $public;
	/** @var callable */
	protected $execute;

	/**
	 * @param string $name {namespace}/{name}
	 * @param array $definition See Abilities AGENTS.md: label, description, permission|public, input, output, annotations, mcp, execute
	 * @param string $source File path or "code"
	 * @throws WireException When the definition is invalid
	 */
	public function __construct(string $name, array $definition, string $source = 'code') {
		parent::__construct();
		$fail = fn(string $message) => throw new WireException("Ability '$name' ($source): $message");

		if (!preg_match(self::namePattern, $name)) $fail('name must be "namespace/name" in lowercase kebab-case');
		if ($extra = array_diff(array_keys($definition), self::definitionKeys)) $fail('unknown keys: ' . implode(', ', $extra));
		foreach (['label', 'description'] as $key) {
			if (!is_string($definition[$key] ?? null) || trim($definition[$key]) === '') $fail("'$key' is required");
		}
		if (!is_callable($definition['execute'] ?? null)) $fail("'execute' must be a callable");

		$public = ($definition['public'] ?? false) === true;
		$permission = $definition['permission'] ?? null;
		if (!$public && !is_string($permission) && !is_array($permission) && !is_callable($permission)) {
			$fail("set 'permission' (permission name, list of names, or callable) or 'public' => true");
		}

		$input = $definition['input'] ?? ['type' => 'object', 'properties' => []];
		if (!is_array($input) || ($input['type'] ?? null) !== 'object') $fail("'input' must be a JSON Schema with type 'object'");
		$output = $definition['output'] ?? null;
		if ($output !== null && !is_array($output)) $fail("'output' must be a JSON Schema");

		$annotations = [];
		foreach ((array) ($definition['annotations'] ?? []) as $key => $value) {
			if (!in_array($key, self::annotationKeys, true)) $fail("unknown annotation '$key'");
			$annotations[$key] = (bool) $value;
		}

		$mcp = $definition['mcp'] ?? false;
		if ($mcp === true) $mcp = [];
		if ($mcp !== false && !is_array($mcp)) $fail("'mcp' must be true, false or an array of options");

		$this->name         = $name;
		$this->label        = trim($definition['label']);
		$this->description  = trim($definition['description']);
		$this->category     = (string) ($definition['category'] ?? explode('/', $name)[0]);
		$this->inputSchema  = $input;
		$this->outputSchema = $output;
		$this->annotations  = $annotations;
		$this->mcp          = $mcp;
		$this->source       = $source;
		$this->permission   = $permission;
		$this->public       = $public;
		$this->execute      = $definition['execute'];
	}

	/**
	 * Whether the user (default: current user) may run this ability
	 *
	 * Superusers may run every ability. A permission name is checked with $user->hasPermission();
	 * a list requires all of them; a callable receives the user and returns a bool.
	 */
	public function isAllowed(?User $user = null): bool {
		if ($this->public) return true;
		$user ??= $this->wire()->user;
		if ($user->isSuperuser()) return true;
		if (is_string($this->permission)) return $user->hasPermission($this->permission);
		if (is_callable($this->permission)) return (bool) ($this->permission)($user, $this);
		foreach ($this->permission as $name) {
			if (!$user->hasPermission((string) $name)) return false;
		}
		return true;
	}

	/**
	 * Whether this ability is public (no permission needed)
	 */
	public function isPublic(): bool {
		return $this->public;
	}

	/**
	 * Run the handler without checks
	 *
	 * Use Abilities::run() instead: it checks access, validates input and output, and logs.
	 *
	 * @internal
	 */
	public function execute(array $input): mixed {
		return ($this->execute)($input, $this);
	}

	/**
	 * Description for clients: REST listing, MCP tools, OpenAPI
	 */
	public function toArray(): array {
		return array_filter([
			'name'        => $this->name,
			'label'       => $this->label,
			'description' => $this->description,
			'category'    => $this->category,
			'input'       => SchemaValidator::toJson($this->inputSchema),
			'output'      => $this->outputSchema ? SchemaValidator::toJson($this->outputSchema) : null,
			'annotations' => $this->annotations ?: null,
		], fn($v) => $v !== null);
	}
}
