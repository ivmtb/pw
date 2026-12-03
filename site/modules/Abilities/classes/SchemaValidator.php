<?php

namespace Abilities;

/**
 * Validates values against the JSON Schema subset abilities use, and fills in defaults
 *
 * Supported keywords: type (string or list), enum, const, properties, required,
 * additionalProperties (bool or schema), items, minItems, maxItems, uniqueItems, minLength,
 * maxLength, pattern, minimum, maximum, exclusiveMinimum, exclusiveMaximum, format (email,
 * uri, date-time, date), oneOf, anyOf, default (applied to missing object properties).
 * Unknown keywords (description, title, examples, …) are ignored.
 *
 * Values are PHP arrays as decoded by json_decode($json, true): a JSON object is an
 * associative array, an empty object is [].
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class SchemaValidator {

	/**
	 * Validate a value and apply defaults in place
	 *
	 * @param mixed $value Value to validate; defaults are added to it
	 * @param array $schema JSON Schema
	 * @param string $path Path of the value, used as error key ('' for the root)
	 * @return array Errors: path => message (empty when valid)
	 */
	public static function validate(mixed &$value, array $schema, string $path = ''): array {
		$errors = [];
		self::check($value, $schema, $path, $errors);
		return $errors;
	}

	protected static function check(mixed &$value, array $schema, string $path, array &$errors): void {
		$key = $path === '' ? '(input)' : $path;

		if (isset($schema['oneOf']) || isset($schema['anyOf'])) {
			$options = $schema['oneOf'] ?? $schema['anyOf'];
			$matched = false;
			foreach ($options as $option) {
				$copy = $value;
				$optionErrors = [];
				self::check($copy, (array) $option, $path, $optionErrors);
				if (!$optionErrors) { $value = $copy; $matched = true; break; }
			}
			if (!$matched) { $errors[$key] = 'Does not match any allowed form'; return; }
		}

		if (array_key_exists('const', $schema) && $value !== $schema['const']) {
			$errors[$key] = 'Must be ' . json_encode($schema['const']);
			return;
		}
		if (isset($schema['enum']) && !in_array($value, (array) $schema['enum'], true)) {
			$errors[$key] = 'Must be one of: ' . implode(', ', array_map('json_encode', (array) $schema['enum']));
			return;
		}

		if (isset($schema['type'])) {
			$types = (array) $schema['type'];
			$type  = self::typeOf($value, $types);
			if ($type === null) {
				$errors[$key] = 'Expected ' . implode(' or ', $types) . ', got ' . self::describe($value);
				return;
			}
		} else {
			$type = self::typeOf($value, ['object', 'array', 'string', 'integer', 'number', 'boolean', 'null']);
		}

		switch ($type) {
			case 'object':
				self::checkObject($value, $schema, $path, $errors);
				break;
			case 'array':
				self::checkArray($value, $schema, $path, $errors);
				break;
			case 'string':
				self::checkString($value, $schema, $key, $errors);
				break;
			case 'integer':
			case 'number':
				if (isset($schema['minimum']) && $value < $schema['minimum']) $errors[$key] = "Must be at least {$schema['minimum']}";
				if (isset($schema['maximum']) && $value > $schema['maximum']) $errors[$key] = "Must be at most {$schema['maximum']}";
				if (isset($schema['exclusiveMinimum']) && $value <= $schema['exclusiveMinimum']) $errors[$key] = "Must be greater than {$schema['exclusiveMinimum']}";
				if (isset($schema['exclusiveMaximum']) && $value >= $schema['exclusiveMaximum']) $errors[$key] = "Must be less than {$schema['exclusiveMaximum']}";
				if ($type === 'integer' && is_float($value)) $value = (int) $value;
				break;
		}
	}

	protected static function checkObject(mixed &$value, array $schema, string $path, array &$errors): void {
		$properties = (array) ($schema['properties'] ?? []);
		$prefix     = $path === '' ? '' : "$path.";

		foreach ((array) ($schema['required'] ?? []) as $name) {
			if (!array_key_exists($name, $value)) $errors[$prefix . $name] = 'Required';
		}

		foreach ($properties as $name => $propSchema) {
			$propSchema = (array) $propSchema;
			if (!array_key_exists($name, $value)) {
				if (array_key_exists('default', $propSchema)) $value[$name] = $propSchema['default'];
				continue;
			}
			self::check($value[$name], $propSchema, $prefix . $name, $errors);
		}

		$additional = $schema['additionalProperties'] ?? true;
		foreach ($value as $name => &$item) {
			if (array_key_exists($name, $properties)) continue;
			if ($additional === false) {
				$errors[$prefix . $name] = 'Unknown property' . ($properties ? '. Allowed: ' . implode(', ', array_keys($properties)) : '');
			} elseif (is_array($additional) || is_object($additional)) {
				self::check($item, (array) $additional, $prefix . $name, $errors);
			}
		}
		unset($item);
	}

	protected static function checkArray(mixed &$value, array $schema, string $path, array &$errors): void {
		$key   = $path === '' ? '(input)' : $path;
		$count = count($value);
		if (isset($schema['minItems']) && $count < $schema['minItems']) $errors[$key] = "Needs at least {$schema['minItems']} items";
		if (isset($schema['maxItems']) && $count > $schema['maxItems']) $errors[$key] = "Allows at most {$schema['maxItems']} items";
		if (!empty($schema['uniqueItems']) && count(array_unique(array_map('serialize', $value))) !== $count) {
			$errors[$key] = 'Items must be unique';
		}
		if (isset($schema['items'])) {
			foreach ($value as $i => &$item) self::check($item, (array) $schema['items'], ($path === '' ? '' : "$path.") . $i, $errors);
			unset($item);
		}
	}

	protected static function checkString(string $value, array $schema, string $key, array &$errors): void {
		$length = mb_strlen($value);
		if (isset($schema['minLength']) && $length < $schema['minLength']) $errors[$key] = $schema['minLength'] == 1 ? 'Must not be empty' : "Needs at least {$schema['minLength']} characters";
		if (isset($schema['maxLength']) && $length > $schema['maxLength']) $errors[$key] = "Allows at most {$schema['maxLength']} characters";
		if (isset($schema['pattern']) && !preg_match('~' . str_replace('~', '\~', $schema['pattern']) . '~u', $value)) {
			$errors[$key] = "Must match the pattern {$schema['pattern']}";
		}
		$valid = match ($schema['format'] ?? '') {
			'email'     => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
			'uri'       => filter_var($value, FILTER_VALIDATE_URL) !== false,
			'date-time' => (bool) preg_match('/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d(:\d\d(\.\d+)?)?(Z|[+-]\d\d:?\d\d)?$/i', $value),
			'date'      => (bool) preg_match('/^\d{4}-\d\d-\d\d$/', $value),
			default     => true,
		};
		if (!$valid) $errors[$key] = "Must be a valid {$schema['format']}";
	}

	/**
	 * The first of the allowed types the value has, or null
	 */
	protected static function typeOf(mixed $value, array $types): ?string {
		foreach ($types as $type) {
			$ok = match ($type) {
				'object'  => is_array($value) && ($value === [] || !array_is_list($value)),
				'array'   => is_array($value) && array_is_list($value),
				'string'  => is_string($value),
				'integer' => is_int($value) || (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX),
				'number'  => is_int($value) || is_float($value),
				'boolean' => is_bool($value),
				'null'    => $value === null,
				default   => false,
			};
			if ($ok) return $type;
		}
		return null;
	}

	protected static function describe(mixed $value): string {
		return match (true) {
			$value === null    => 'null',
			is_bool($value)    => 'boolean',
			is_int($value)     => 'integer',
			is_float($value)   => 'number',
			is_string($value)  => 'string',
			is_array($value)   => array_is_list($value) && $value !== [] ? 'array' : 'object',
			default            => get_debug_type($value),
		};
	}

	/**
	 * Copy of a schema that encodes to valid JSON Schema: empty "properties" become {}
	 */
	public static function toJson(array $schema): array {
		foreach ($schema as $key => $value) {
			if ($key === 'properties') {
				$props = [];
				foreach ((array) $value as $name => $prop) $props[$name] = (object) self::toJson((array) $prop);
				$schema[$key] = (object) $props;
			} elseif (in_array($key, ['items', 'additionalProperties'], true) && (is_array($value) || is_object($value))) {
				$schema[$key] = (object) self::toJson((array) $value);
			} elseif (in_array($key, ['oneOf', 'anyOf', 'allOf'], true)) {
				$schema[$key] = array_map(fn($s) => (object) self::toJson((array) $s), (array) $value);
			}
		}
		return $schema;
	}
}
