<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rule;
use Somnambulist\Components\Validation\Rules\Contracts\ModifyValue;

/**
 * integer (alias number): a whole number. Numeric strings ("12") are cast to int, "" to null
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Integer extends Rule implements ModifyValue {

	protected string $message = 'rule.integer';

	public function modifyValue(mixed $value): mixed {
		if ($value === '') return null;
		if (is_string($value) || is_float($value)) {
			$int = filter_var($value, FILTER_VALIDATE_INT);
			if ($int !== false) return $int;
		}
		return $value;
	}

	public function check(mixed $value): bool {
		return is_int($value);
	}
}
