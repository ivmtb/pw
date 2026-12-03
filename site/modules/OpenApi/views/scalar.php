<?php namespace ProcessWire;

/**
 * API docs with Scalar (https://github.com/scalar/scalar)
 *
 * The spec is embedded, so the page needs no extra request. Privacy: telemetry is off,
 * no proxy is configured (requests go straight to this site), developer tools are hidden
 * and nothing is persisted in localStorage.
 *
 * @var string $title    API title (HTML-encoded)
 * @var string $specJson OpenAPI document, encoded safely for a <script> block
 * @var string $csrfJson CSRF token as a JS string literal ("" when there is no session)
 * @var string $version  Scalar version from the CDN
 */

?><!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= $title ?></title>
</head>
<body>
	<div id="app"></div>
	<script src="https://cdn.jsdelivr.net/npm/@scalar/api-reference@<?= $version ?>/dist/browser/standalone.js" crossorigin="anonymous"></script>
	<script>
	(() => {
		const csrf = <?= $csrfJson ?>;
		Scalar.createApiReference('#app', {
			content: <?= $specJson ?>,
			telemetry: false,
			showDeveloperTools: 'never',
			persistAuth: false,
			hideClientButton: false,
			// Code examples default to browser JavaScript fetch (other languages stay selectable)
			defaultHttpClient: { targetKey: 'js', clientKey: 'fetch' },
			authentication: {
				preferredSecurityScheme: [['sessionCookie', 'csrfToken']],
				securitySchemes: { csrfToken: { value: csrf } },
			},
			// "Try it" uses the visitor's session; state-changing requests need the CSRF header
			onBeforeRequest: ({ request }) => {
				if (csrf && !['GET', 'HEAD', 'OPTIONS'].includes((request.method || 'GET').toUpperCase())) {
					request.headers.set('X-CSRF-Token', csrf);
				}
			},
		});
	})();
	</script>
</body>
</html>
