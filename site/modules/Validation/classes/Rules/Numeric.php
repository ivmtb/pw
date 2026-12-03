<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rule;
use Somnambulist\Components\Validation\Rules\Contracts\ModifyValue;

/**
 * numeric: an int or float. Numeric strings are cast ("12" → 12, "12.5" → 12.5), "" to null
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Numeric extends Rule implements ModifyValue {

	protected string $message = 'rule.numeric';

	public function modifyValue(mixed $value): mixed {
		if ($value === '') return null;
		if (is_string($value) && is_numeric($value)) return $value + 0;
		return $value;
	}

	public function check(mixed $value): bool {
		return (is_int($value) || is_float($value)) && is_finite((float) $value);
	}
}
