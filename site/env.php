<?php namespace ProcessWire;

/**
 * Environment loader
 *
 * Reads KEY=VALUE pairs from the .env file in the project root (next to index.php)
 * into getenv(), $_ENV and $_SERVER, and provides env() for reading them in config.php.
 *
 * - Variables already set by the server/OS take precedence over .env values.
 * - Lines starting with # are comments; values may be wrapped in single or double quotes.
 * - env() converts "true", "false", "null" and "" (empty) to true, false, null and null.
 *
 * Copyright 2026
 *
 */

if(!defined("PROCESSWIRE")) die();

/**
 * Load a .env file into the environment
 *
 * @param string $file Path to .env file
 * @return bool False if the file does not exist
 *
 */
function loadEnvFile($file) {
	if(!is_file($file) || !is_readable($file)) return false;
	$lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	foreach($lines as $line) {
		$line = trim($line);
		if($line === '' || strpos($line, '#') === 0) continue;
		if(strpos($line, 'export ') === 0) $line = trim(substr($line, 7));
		$pos = strpos($line, '=');
		if($pos === false) continue;
		$name = trim(substr($line, 0, $pos));
		$value = trim(substr($line, $pos + 1));
		if($name === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) continue;
		$quote = $value !== '' ? $value[0] : '';
		if(($quote === '"' || $quote === "'") && substr($value, -1) === $quote && strlen($value) > 1) {
			$value = substr($value, 1, -1);
			if($quote === '"') $value = str_replace(array('\\n', '\\"'), array("\n", '"'), $value);
		} else if(($p = strpos($value, ' #')) !== false) {
			$value = rtrim(substr($value, 0, $p)); // inline comment on unquoted value
		}
		if(getenv($name) !== false) continue; // real environment wins
		putenv("$name=$value");
		$_ENV[$name] = $value;
		$_SERVER[$name] = $value;
	}
	return true;
}

/**
 * Get an environment variable
 *
 * @param string $name
 * @param mixed $default Returned when the variable is not set or empty
 * @return mixed
 *
 */
function env($name, $default = null) {
	$value = array_key_exists($name, $_ENV) ? $_ENV[$name] : getenv($name);
	if($value === false) return $default;
	switch(strtolower($value)) {
		case 'true': return true;
		case 'false': return false;
		case 'null':
		case '': return $default;
	}
	return $value;
}
