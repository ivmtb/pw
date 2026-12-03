<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rule;
use Somnambulist\Components\Validation\Rules\Contracts\ModifyValue;

/**
 * float: a number, cast to float (12 and "12.5" are accepted), "" to null
 *
 * Named Decimal because "Float" is a reserved word in PHP.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Decimal extends Rule implements ModifyValue {

	protected string $message = 'rule.float';

	public function modifyValue(mixed $value): mixed {
		if ($value === '') return null;
		if (is_int($value) || (is_string($value) && is_numeric($value))) return (float) $value;
		return $value;
	}

	public function check(mixed $value): bool {
		return is_float($value) && is_finite($value);
	}
}
