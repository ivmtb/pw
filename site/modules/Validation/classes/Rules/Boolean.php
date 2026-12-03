<?php

namespace Validation\Rules;

use Somnambulist\Components\Validation\Rule;
use Somnambulist\Components\Validation\Rules\Contracts\ModifyValue;

/**
 * boolean: true/false, cast from 1/0 and the strings "1", "0", "true", "false", "yes",
 * "no", "on", "off", "y", "n" (any case); "" to null
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Boolean extends Rule implements ModifyValue {

	protected string $message = 'rule.boolean';

	public function modifyValue(mixed $value): mixed {
		if ($value === '') return null;
		if ($value === 1) return true;
		if ($value === 0) return false;
		if (!is_string($value)) return $value;
		return match (strtolower($value)) {
			'1', 'true', 'yes', 'on', 'y' => true,
			'0', 'false', 'no', 'off', 'n' => false,
			default => $value,
		};
	}

	public function check(mixed $value): bool {
		return is_bool($value);
	}
}
