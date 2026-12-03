<?php namespace ProcessWire;

/**
 * API docs with Swagger UI (https://github.com/swagger-api/swagger-ui)
 *
 * @var string $title    API title (HTML-encoded)
 * @var string $specJson OpenAPI document, encoded safely for a <script> block
 * @var string $csrfJson CSRF token as a JS string literal ("" when there is no session)
 * @var string $version  Swagger UI version from the CDN
 */

?><!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= $title ?></title>
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@<?= $version ?>/swagger-ui.css" crossorigin="anonymous">
	<style>body { margin: 0; background: #fff; }</style>
</head>
<body>
	<div id="swagger-ui"></div>
	<script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@<?= $version ?>/swagger-ui-bundle.js" crossorigin="anonymous"></script>
	<script>
	(() => {
		const csrf = <?= $csrfJson ?>;
		window.ui = SwaggerUIBundle({
			spec: <?= $specJson ?>,
			dom_id: '#swagger-ui',
			deepLinking: true,
			persistAuthorization: false,
			tryItOutEnabled: false,
			// "Try it out" uses the visitor's session; state-changing requests need the CSRF header
			requestInterceptor: (req) => {
				req.credentials = 'same-origin';
				if (csrf && !['GET', 'HEAD', 'OPTIONS'].includes((req.method || 'GET').toUpperCase())) {
					req.headers['X-CSRF-Token'] = csrf;
				}
				return req;
			},
		});
	})();
	</script>
</body>
</html>
