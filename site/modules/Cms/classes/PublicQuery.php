<?php

namespace Cms;

use ProcessWire\ApiRouterException;
use ProcessWire\Field;
use ProcessWire\Selector;
use ProcessWire\Selectors;
use ProcessWire\Template;
use ProcessWire\Wire;

/**
 * Filters and sort for the public collection endpoint, from query parameters
 *
 *   ?category=news             field filter: any field of the item template (equals)
 *   ?q=chair                   title contains
 *   ?selector=price<100        ProcessWire selector, checked like JsonApi's
 *   ?sort=-date,title          fields of the item template or created, modified, published, sort, name, id
 *
 * The endpoint always adds parent= and template= itself, as separate AND conditions, so a
 * selector can only narrow the collection's items, never reach other pages.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class PublicQuery extends Wire {

	/** Query parameters that are not field filters ("it": ProcessWire's rewritten request path) */
	const reservedParams = ['limit', 'start', 'sort', 'fields', 'selector', 'q', 'lang', 'pretty', 'it'];

	/** Selector keywords that change access or status: never from clients */
	const forbiddenKeys = ['include', 'check_access', 'status', 'access'];

	/** Page properties that may be sorted and filtered by besides the template's fields */
	const nativeProperties = ['id', 'name', 'created', 'modified', 'published', 'sort'];

	protected Template $template;

	public function __construct(Template $template) {
		parent::__construct();
		$this->template = $template;
	}

	/**
	 * Selector string from q, field filters and selector; "" when none
	 *
	 * @throws ApiRouterException 400
	 */
	public function filters(array $query): string {
		$sanitizer = $this->wire()->sanitizer;
		$parts = [];

		$q = trim((string) ($query['q'] ?? ''));
		if ($q !== '') $parts[] = 'title%=' . $sanitizer->selectorValue($q);

		foreach ($query as $key => $value) {
			if (!is_string($key) || in_array($key, self::reservedParams, true) || is_array($value)) continue;
			$field = $this->allowedField($key);
			if (!$field) throw new ApiRouterException("Unknown filter '$key'", 400);
			$parts[] = $field->name . '=' . $sanitizer->selectorValue((string) $value);
		}

		$raw = trim((string) ($query['selector'] ?? ''));
		if ($raw !== '') $parts[] = $this->checkSelector($raw);

		return implode(', ', array_filter($parts, fn($part) => $part !== ''));
	}

	/**
	 * "-date,title" → "-date, sort=title"; $default when empty
	 *
	 * @throws ApiRouterException 400
	 */
	public function sort(string $sort, string $default): string {
		$value = trim($sort) !== '' ? $sort : $default;
		$parts = array_filter(array_map('trim', explode(',', $value)));
		foreach ($parts as $part) {
			$name = explode('.', ltrim($part, '-'))[0];
			if (!preg_match('/^-?[a-z_][a-z0-9_.]*$/i', $part) || (!in_array($name, self::nativeProperties, true) && !$this->allowedField($name))) {
				throw new ApiRouterException("Invalid sort '$part'", 400);
			}
		}
		return count($parts) ? implode(', sort=', $parts) : 'sort';
	}

	/**
	 * A field of the item template the current user may view, or null
	 *
	 */
	protected function allowedField(string $name): ?Field {
		$field = $this->template->fieldgroup->getField($name, true); // with template context
		if (!$field) return null;
		if ($field->type instanceof \ProcessWire\FieldtypePassword) return null;
		if ($field->useRoles && !$this->wire()->user->isSuperuser() && !$field->viewable()) return null;
		return $field;
	}

	/**
	 * A client selector without access keywords, limit/start/sort, or fields the user can't see
	 *
	 * @throws ApiRouterException 400
	 */
	protected function checkSelector(string $raw): string {
		if (preg_match('/(^|[,(|\s])\s*(' . implode('|', self::forbiddenKeys) . ')\s*[<>=!%*^$~&]/i', $raw, $m)) {
			throw new ApiRouterException("Selector may not use '$m[2]'", 400);
		}
		try {
			$selectors = $this->wire(new Selectors($raw));
		} catch (\Throwable $e) {
			throw new ApiRouterException('Invalid selector', 400);
		}
		foreach ($selectors as $selector) {
			/** @var Selector $selector */
			foreach ($selector->fields() as $name) {
				$base = explode('.', (string) $name)[0];
				if (in_array($base, ['limit', 'start', 'sort'], true)) continue;
				if (in_array($base, self::nativeProperties, true) || $base === 'title') continue;
				if (!$this->allowedField($base)) throw new ApiRouterException("Selector may not use '$base'", 400);
			}
		}
		return trim(preg_replace('/(^|,)\s*(limit|start|sort)\s*=[^,]*/i', '', $raw) ?? '', " ,");
	}
}
