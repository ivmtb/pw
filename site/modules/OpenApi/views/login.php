<?php namespace ProcessWire;

/**
 * Shown on the docs page when the visitor must log in first
 *
 * @var string $title    API title (HTML-encoded)
 * @var string $loginUrl Admin login URL that returns to the docs (HTML-encoded)
 */

?><!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= $title ?></title>
	<style>
		:root { color-scheme: light dark; }
		body { font: 16px/1.5 system-ui, sans-serif; max-width: 32rem; margin: 15vh auto; padding: 0 1rem; }
	</style>
</head>
<body>
	<h1><?= $title ?></h1>
	<p>Log in to view the API documentation.</p>
	<p><a href="<?= $loginUrl ?>">Log in</a></p>
</body>
</html>
