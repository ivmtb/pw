<?php

namespace Validation\Rules;

/**
 * Picks the message for min, max and between by the kind of value
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
trait SizeMessage {

	protected function sizeMessage(mixed $value, string $key): string {
		$numericRule = $this->attribute()?->rules()->hasAnyOf('numeric', 'integer', 'number', 'float');
		return match (true) {
			is_int($value), is_float($value), $numericRule && is_numeric($value) => $key,
			is_string($value) => "$key.string",
			$this->isUploadedFileValue($value) => "$key.file",
			is_array($value) => "$key.array",
			default => $key,
		};
	}
}
