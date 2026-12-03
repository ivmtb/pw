<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rule;
use Somnambulist\Components\Validation\Rules\Contracts\ModifyValue;
use function ProcessWire\wire;

/**
 * page[:selector]: the ID of a page that exists, that the current user can view and that
 * matches the optional selector
 *
 *   'customer' => 'required|page:template=customer'
 *   'tags.*'   => 'page:template=tag, parent=/tags/'
 *
 * The value is cast to int ("12" → 12). Commas in the selector are fine; for selector
 * values with quotes, pass the rule as an object: $validation->rule('page', $selector).
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Page extends Rule implements ModifyValue {

	protected string $message = 'rule.page';
	protected array $fillableParams = ['selector'];

	/**
	 * Rule strings are split on commas; a selector is joined back together
	 *
	 */
	public function fillParameters(array $params): self {
		if ($params) $this->params['selector'] = trim(implode(',', $params));
		return $this;
	}

	public function modifyValue(mixed $value): mixed {
		if ($value === '') return null;
		if (is_string($value) && ctype_digit($value)) return (int) $value;
		return $value;
	}

	public function check(mixed $value): bool {
		if (!is_int($value) || $value < 1) return false;
		$page = wire()->pages->get($value);
		if (!$page->id || $page->isTrash() || !$page->viewable(false)) return false;
		$selector = (string) $this->parameter('selector', '');
		return $selector === '' || $page->matches($selector);
	}
}
