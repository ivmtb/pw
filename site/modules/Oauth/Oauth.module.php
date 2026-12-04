<?php

namespace ProcessWire;

/**
 * Oauth (title: OAuth)
 *
 * OAuth 2.1 authorization server for the MCP servers (MCP authorization spec): lets clients
 * that only speak OAuth (Claude.ai and ChatGPT connectors…) connect to /api/mcp/ and the
 * websites' /api/cms/mcp/{site}/ as the person who approves it. Optional: without it Auth
 * works with API keys only.
 *
 *   OAuth.module.php    module class (this file): clients, grants, tokens, metadata
 *   api/                ApiRouter endpoints → /api/oauth/…
 *   hooks/              Auth::authenticateBearer, Auth::wwwAuthenticate, /.well-known/ documents
 *
 * Endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   GET  /.well-known/oauth-authorization-server               — server metadata (RFC 8414)
 *   GET  /.well-known/oauth-protected-resource/{mcp path}      — resource metadata (RFC 9728)
 *   POST /api/oauth/register/                                  — dynamic client registration (RFC 7591)
 *   GET  /api/oauth/authorize/                                 — start: redirects to the consent screen
 *   GET  /api/oauth/requests/{id}/                             — consent screen data (login)
 *   POST /api/oauth/requests/{id}/                             — approve or deny (login)
 *   POST /api/oauth/token/                                     — code → tokens, refresh (form)
 *   POST /api/oauth/revoke/                                    — revoke a token (form, RFC 7009)
 *   GET  /api/oauth/connections/                               — the user's connected apps (login)
 *   DELETE /api/oauth/connections/{id}/                        — disconnect one (login)
 *
 * - Authorization code flow with PKCE (S256 only), public clients (no secrets).
 * - Every token is bound to one MCP server (resource indicator, RFC 8707) and only works
 *   on that server's URL: a token for one website can't be used on another, on /api/mcp/ or
 *   on /api/pw/.
 * - Access tokens (pwo_…) live 1 hour, refresh tokens (pwr_…) 30 days and rotate on use.
 *   Only SHA-256 hashes are stored.
 * - The consent screen is in the front end (Office for the system server, the CMS app for a
 *   website), so Core stays headless.
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 */
class Oauth extends WireData implements Module {

	const accessPrefix = 'pwo_';
	const refreshPrefix = 'pwr_';
	const accessTtl = 3600;
	const refreshTtl = 2592000; // 30 days
	const grantTtl = 600;       // authorization requests and codes: 10 minutes
	const scope = 'mcp';
	const publicPath = '/api/oauth/';

	const tableClients = 'oauth_clients';
	const tableGrants = 'oauth_grants';
	const tableTokens = 'oauth_tokens';

	public static function getModuleInfo(): array {
		return [
			'title' => 'OAuth',
			'version' => 100,
			'summary' => 'OAuth 2.1 authorization server for the MCP servers (connectors such as Claude.ai and ChatGPT)',
			'author' => 'Ivan Milincic',
			'icon' => 'key',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'Auth', 'ApiRouter', 'AutoloadHooks', 'Mcp', 'Framework'],
		];
	}

	// ─── URLs and metadata ────────────────────────────────────────────

	/** Issuer: the site's origin ("https://core.example.com") */
	public function issuer(): string {
		$config = $this->wire()->config;
		return ($config->https ? 'https' : 'http') . '://' . $config->httpHost . rtrim($config->urls->root, '/');
	}

	/** Authorization server metadata (RFC 8414) */
	public function serverMetadata(): array {
		$base = $this->issuer() . self::publicPath;
		return [
			'issuer' => $this->issuer(),
			'authorization_endpoint' => $base . 'authorize/',
			'token_endpoint' => $base . 'token/',
			'registration_endpoint' => $base . 'register/',
			'revocation_endpoint' => $base . 'revoke/',
			'response_types_supported' => ['code'],
			'grant_types_supported' => ['authorization_code', 'refresh_token'],
			'code_challenge_methods_supported' => ['S256'],
			'token_endpoint_auth_methods_supported' => ['none'],
			'revocation_endpoint_auth_methods_supported' => ['none'],
			'scopes_supported' => [self::scope],
			'authorization_response_iss_parameter_supported' => true,
		];
	}

	/** Protected resource metadata (RFC 9728) of the MCP server at $path, or null */
	public function resourceMetadata(string $path): ?array {
		$server = $this->serverAt($path);
		if (!$server) return null;
		return [
			'resource' => $this->issuer() . $server['path'],
			'authorization_servers' => [$this->issuer()],
			'scopes_supported' => [self::scope],
			'bearer_methods_supported' => ['header'],
			'resource_name' => $server['title'],
		];
	}

	/**
	 * The MCP server at a path or URL of this site (Mcp::serverAt()), with its normalized path
	 *
	 * @return array{id: string, title: string, permission: string, app: string, path: string}|null
	 */
	public function serverAt(string $pathOrUrl): ?array {
		$path = $pathOrUrl;
		if (preg_match('#^https?://#i', $pathOrUrl)) {
			$parts = parse_url($pathOrUrl);
			$issuer = parse_url($this->issuer());
			if (!$parts || strcasecmp((string) ($parts['host'] ?? ''), (string) $issuer['host']) !== 0) return null;
			if (isset($parts['port']) && ($parts['port'] ?? null) !== ($issuer['port'] ?? null)) return null;
			$path = (string) ($parts['path'] ?? '/');
		}
		if (preg_match('#%|\.\.|//#', $path)) return null;
		$path = '/' . trim($path, '/') . '/';
		/** @var Mcp $mcp */
		$mcp = $this->wire()->modules->get('Mcp');
		$server = $mcp->serverAt($path);
		return $server ? $server + ['path' => $path] : null;
	}

	/** Path of the current request ("/api/cms/mcp/acme/") */
	public function requestPath(): string {
		$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
		return '/' . trim($path, '/') . '/';
	}

	// ─── Clients (dynamic registration) ───────────────────────────────

	/**
	 * Register a client (RFC 7591). Public clients only: redirect URIs must be https, or http on
	 * localhost / 127.0.0.1 (native apps); no fragments.
	 *
	 * @throws OAuthException
	 */
	public function registerClient(array $body): array {
		$uris = $body['redirect_uris'] ?? null;
		if (!is_array($uris) || !$uris || count($uris) > 10) throw new OAuthException('invalid_redirect_uri', 'redirect_uris must list 1 to 10 URIs');
		foreach ($uris as $uri) {
			if (!is_string($uri) || !$this->validRedirectUri($uri)) throw new OAuthException('invalid_redirect_uri', "Not allowed: $uri");
		}
		$method = $body['token_endpoint_auth_method'] ?? 'none';
		if ($method !== 'none') throw new OAuthException('invalid_client_metadata', 'Only public clients (token_endpoint_auth_method "none") are supported');
		foreach ((array) ($body['grant_types'] ?? ['authorization_code']) as $grant) {
			if (!in_array($grant, ['authorization_code', 'refresh_token'], true)) throw new OAuthException('invalid_client_metadata', "Unsupported grant type $grant");
		}
		$name = trim((string) ($body['client_name'] ?? '')) ?: 'Unnamed app';
		$clientUri = (string) ($body['client_uri'] ?? '');
		$clientId = bin2hex(random_bytes(16));
		$this->exec(
			'INSERT INTO ' . self::tableClients . ' (client_id, name, uri, redirect_uris, created) VALUES (:id, :name, :uri, :uris, ' . $this->sqlTime() . ')',
			[':id' => $clientId, ':name' => mb_substr($name, 0, 100), ':uri' => mb_substr($clientUri, 0, 500), ':uris' => json_encode(array_values($uris))]
		);
		return [
			'client_id' => $clientId,
			'client_id_issued_at' => time(),
			'client_name' => $name,
			'redirect_uris' => array_values($uris),
			'grant_types' => ['authorization_code', 'refresh_token'],
			'response_types' => ['code'],
			'token_endpoint_auth_method' => 'none',
		];
	}

	public function client(string $clientId): ?array {
		$row = $this->row('SELECT * FROM ' . self::tableClients . ' WHERE client_id=:id', [':id' => $clientId]);
		if (!$row) return null;
		$row['redirect_uris'] = json_decode((string) $row['redirect_uris'], true) ?: [];
		return $row;
	}

	protected function validRedirectUri(string $uri): bool {
		$parts = parse_url($uri);
		if (!$parts || !empty($parts['fragment']) || empty($parts['scheme']) || empty($parts['host'])) return false;
		if (strtolower($parts['scheme']) === 'https') return true;
		return strtolower($parts['scheme']) === 'http' && in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '[::1]'], true);
	}

	// ─── Authorization (consent) ──────────────────────────────────────

	/**
	 * GET /api/oauth/authorize/: check the request and keep it for the consent screen
	 *
	 * @return string URL to redirect the browser to: the consent screen, or back to the client
	 *   with an error (once its redirect URI is known to be valid)
	 * @throws OAuthException before the redirect URI is trusted (shown, not redirected)
	 */
	public function authorize(array $query): string {
		$this->cleanup();
		$client = $this->client((string) ($query['client_id'] ?? ''));
		if (!$client) throw new OAuthException('invalid_client', 'Unknown client_id');
		$redirect = (string) ($query['redirect_uri'] ?? '');
		if ($redirect === '' && count($client['redirect_uris']) === 1) $redirect = $client['redirect_uris'][0];
		if (!in_array($redirect, $client['redirect_uris'], true)) throw new OAuthException('invalid_request', 'redirect_uri is not registered for this client');

		$state = (string) ($query['state'] ?? '');
		$back = fn(string $error, string $description) => $this->withQuery($redirect, array_filter([
			'error' => $error, 'error_description' => $description, 'state' => $state, 'iss' => $this->issuer(),
		], fn($v) => $v !== ''));

		if (($query['response_type'] ?? '') !== 'code') return $back('unsupported_response_type', 'Only response_type=code');
		$challenge = (string) ($query['code_challenge'] ?? '');
		if (($query['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge)) {
			return $back('invalid_request', 'PKCE with code_challenge_method=S256 is required');
		}
		$server = $this->serverAt((string) ($query['resource'] ?? ''));
		if (!$server) return $back('invalid_target', 'resource must be the URL of an MCP server of this site');
		$scope = trim((string) ($query['scope'] ?? '')) ?: self::scope;
		if ($scope !== self::scope) return $back('invalid_scope', 'Only the "mcp" scope');

		/** @var Framework $framework */
		$framework = $this->wire()->modules->get('Framework');
		$app = $server['app'] === 'cms' ? $framework->cmsUrl() : $framework->officeUrl();
		if (!$app) return $back('server_error', 'The app that shows the consent screen has no URL (OFFICE_URL / CMS_URL)');

		$id = bin2hex(random_bytes(24));
		$this->exec(
			'INSERT INTO ' . self::tableGrants . ' (kind, hash, client_id, redirect_uri, code_challenge, resource, scope, state, expires, used)
			VALUES (\'request\', :hash, :client, :redirect, :challenge, :resource, :scope, :state, ' . $this->sqlTime(self::grantTtl) . ', 0)',
			[':hash' => hash('sha256', $id), ':client' => $client['client_id'], ':redirect' => $redirect, ':challenge' => $challenge,
				':resource' => $server['path'], ':scope' => $scope, ':state' => $state]
		);
		return $app . 'oauth/consent?request=' . $id;
	}

	/**
	 * What the consent screen shows: the app, the server and whether the user may approve
	 *
	 * @throws OAuthException 404 when unknown, expired or already decided
	 */
	public function request(string $id): array {
		$grant = $this->pendingRequest($id);
		$client = $this->client($grant['client_id']);
		$server = $this->serverAt($grant['resource']);
		if (!$client || !$server) throw new OAuthException('invalid_request', 'This request is no longer valid', 404);
		$user = $this->wire()->user;
		return [
			'client' => ['name' => $client['name'], 'uri' => $client['uri'] ?: null, 'redirectHost' => parse_url($grant['redirect_uri'], PHP_URL_HOST)],
			'server' => ['id' => $server['id'], 'title' => $server['title'], 'app' => $server['app'], 'url' => $this->issuer() . $server['path']],
			'user' => ['name' => $user->name],
			'allowed' => $user->hasPermission($server['permission']),
			'expires' => date('c', strtotime($grant['expires'])),
		];
	}

	/**
	 * Approve (a code for the current user) or deny a request
	 *
	 * @return string URL to send the browser back to the client
	 * @throws OAuthException
	 */
	public function decide(string $id, bool $approve): string {
		$grant = $this->pendingRequest($id);
		$this->exec('UPDATE ' . self::tableGrants . ' SET used=1 WHERE id=:id', [':id' => $grant['id']]);
		$base = ['state' => $grant['state'], 'iss' => $this->issuer()];
		if (!$approve) {
			return $this->withQuery($grant['redirect_uri'], array_filter(['error' => 'access_denied', 'error_description' => 'The user denied access'] + $base, fn($v) => $v !== ''));
		}
		$server = $this->serverAt($grant['resource']);
		$user = $this->wire()->user;
		if (!$server || !$user->hasPermission($server['permission'])) {
			throw new OAuthException('access_denied', 'Your account may not connect apps to ' . ($server['title'] ?? 'this server'), 403);
		}
		$code = bin2hex(random_bytes(32));
		$this->exec(
			'INSERT INTO ' . self::tableGrants . ' (kind, hash, client_id, user_id, redirect_uri, code_challenge, resource, scope, state, expires, used)
			VALUES (\'code\', :hash, :client, :user, :redirect, :challenge, :resource, :scope, \'\', ' . $this->sqlTime(self::grantTtl) . ', 0)',
			[':hash' => hash('sha256', $code), ':client' => $grant['client_id'], ':user' => $user->id, ':redirect' => $grant['redirect_uri'],
				':challenge' => $grant['code_challenge'], ':resource' => $grant['resource'], ':scope' => $grant['scope']]
		);
		return $this->withQuery($grant['redirect_uri'], array_filter(['code' => $code] + $base, fn($v) => $v !== ''));
	}

	protected function pendingRequest(string $id): array {
		$grant = preg_match('/^[a-f0-9]{48}$/', $id)
			? $this->row('SELECT * FROM ' . self::tableGrants . " WHERE kind='request' AND hash=:hash AND used=0 AND expires > " . $this->sqlTime(), [':hash' => hash('sha256', $id)])
			: null;
		if (!$grant) throw new OAuthException('invalid_request', 'This request is unknown, expired or already answered. Start again from the app.', 404);
		return $grant;
	}

	// ─── Tokens ───────────────────────────────────────────────────────

	/**
	 * POST /api/oauth/token/: authorization_code (with PKCE) or refresh_token
	 *
	 * @throws OAuthException
	 */
	public function token(array $body): array {
		$this->cleanup();
		$grantType = (string) ($body['grant_type'] ?? '');
		$clientId = (string) ($body['client_id'] ?? '');
		if (!$this->client($clientId)) throw new OAuthException('invalid_client', 'Unknown client_id', 401);

		if ($grantType === 'authorization_code') {
			$code = (string) ($body['code'] ?? '');
			$grant = $this->row('SELECT * FROM ' . self::tableGrants . " WHERE kind='code' AND hash=:hash", [':hash' => hash('sha256', $code)]);
			if (!$grant || $grant['used'] || strtotime($grant['expires']) < time() || $grant['client_id'] !== $clientId) {
				throw new OAuthException('invalid_grant', 'The code is invalid, expired or already used');
			}
			$this->exec('UPDATE ' . self::tableGrants . ' SET used=1 WHERE id=:id', [':id' => $grant['id']]);
			if (($body['redirect_uri'] ?? $grant['redirect_uri']) !== $grant['redirect_uri']) throw new OAuthException('invalid_grant', 'redirect_uri does not match');
			$verifier = (string) ($body['code_verifier'] ?? '');
			$expected = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
			if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) || !hash_equals($grant['code_challenge'], $expected)) {
				throw new OAuthException('invalid_grant', 'code_verifier does not match');
			}
			if (isset($body['resource']) && ($this->serverAt((string) $body['resource'])['path'] ?? null) !== $grant['resource']) {
				throw new OAuthException('invalid_target', 'resource does not match the authorization');
			}
			return $this->issue($clientId, (int) $grant['user_id'], $grant['resource'], $grant['scope']);
		}

		if ($grantType === 'refresh_token') {
			$refresh = (string) ($body['refresh_token'] ?? '');
			$token = $this->row('SELECT * FROM ' . self::tableTokens . ' WHERE refresh_hash=:hash', [':hash' => hash('sha256', $refresh)]);
			if (!$token || $token['revoked'] || strtotime($token['refresh_expires']) < time() || $token['client_id'] !== $clientId) {
				throw new OAuthException('invalid_grant', 'The refresh token is invalid or expired');
			}
			if (isset($body['resource']) && ($this->serverAt((string) $body['resource'])['path'] ?? null) !== $token['resource']) {
				throw new OAuthException('invalid_target', 'resource does not match the token');
			}
			// Rotation: the old pair stops working
			$this->exec('UPDATE ' . self::tableTokens . ' SET revoked=1 WHERE id=:id', [':id' => $token['id']]);
			return $this->issue($clientId, (int) $token['user_id'], $token['resource'], $token['scope'], (int) $token['id']);
		}

		throw new OAuthException('unsupported_grant_type', 'Use authorization_code or refresh_token');
	}

	protected function issue(string $clientId, int $userId, string $resource, string $scope, int $replaces = 0): array {
		$access = self::accessPrefix . bin2hex(random_bytes(32));
		$refresh = self::refreshPrefix . bin2hex(random_bytes(32));
		$this->exec(
			'INSERT INTO ' . self::tableTokens . ' (client_id, user_id, resource, scope, access_hash, access_expires, refresh_hash, refresh_expires, created, revoked)
			VALUES (:client, :user, :resource, :scope, :access, ' . $this->sqlTime(self::accessTtl) . ', :refresh, ' . $this->sqlTime(self::refreshTtl) . ', ' . $this->sqlTime() . ', 0)',
			[':client' => $clientId, ':user' => $userId, ':resource' => $resource, ':scope' => $scope, ':access' => hash('sha256', $access), ':refresh' => hash('sha256', $refresh)]
		);
		return [
			'access_token' => $access,
			'token_type' => 'Bearer',
			'expires_in' => self::accessTtl,
			'refresh_token' => $refresh,
			'scope' => $scope,
		];
	}

	/** POST /api/oauth/revoke/ (RFC 7009): revoke an access or refresh token; unknown tokens are ignored */
	public function revoke(string $token): void {
		$hash = hash('sha256', $token);
		$this->exec('UPDATE ' . self::tableTokens . ' SET revoked=1 WHERE access_hash=:a OR refresh_hash=:r', [':a' => $hash, ':r' => $hash]);
	}

	/**
	 * Auth::authenticateBearer: the user of a valid access token, for its own server only
	 *
	 * @return User|false|null null for tokens that aren't ours, false for invalid ones
	 */
	public function authenticate(string $token): User|false|null {
		if (!str_starts_with($token, self::accessPrefix)) return null;
		$row = $this->row('SELECT t.*, c.name AS client_name FROM ' . self::tableTokens . ' t LEFT JOIN ' . self::tableClients . ' c ON c.client_id=t.client_id WHERE t.access_hash=:hash', [':hash' => hash('sha256', $token)]);
		if (!$row || $row['revoked'] || strtotime($row['access_expires']) < time()) return false;
		// Bound to one MCP server: anywhere else the token is invalid
		if ($row['resource'] !== $this->requestPath()) return false;
		$user = $this->wire()->users->get((int) $row['user_id']);
		if (!$user->id || $user->isUnpublished()) return false;
		if (!$row['last_used'] || strtotime($row['last_used']) < time() - 60) {
			$this->exec('UPDATE ' . self::tableTokens . ' SET last_used=' . $this->sqlTime() . ' WHERE id=:id', [':id' => $row['id']]);
		}
		/** @var Auth $auth */
		$auth = $this->wire()->modules->get('Auth');
		$auth->setApiClient('oauth:' . ($row['client_name'] ?: 'app'));
		return $user;
	}

	// ─── Connected apps ───────────────────────────────────────────────

	/**
	 * Connected apps: active tokens (refresh not expired, not revoked), newest first. The
	 * current user's (or $of's, for the admin's user editor), or everyone's for superusers with $all.
	 */
	public function connections(bool $all = false, ?User $of = null): array {
		$user = $this->wire()->user;
		$owner = $of ?? $user;
		$where = 't.revoked=0 AND t.refresh_expires > ' . $this->sqlTime() . ($all && $user->isSuperuser() ? '' : ' AND t.user_id=' . (int) $owner->id);
		$rows = $this->rows('SELECT t.id, t.user_id, t.resource, t.created, t.last_used, c.name AS client_name, c.uri AS client_uri
			FROM ' . self::tableTokens . ' t LEFT JOIN ' . self::tableClients . " c ON c.client_id=t.client_id WHERE $where ORDER BY t.created DESC");
		$users = $this->wire()->users;
		return array_map(function (array $row) use ($users) {
			$server = $this->serverAt($row['resource']);
			return [
				'id' => (int) $row['id'],
				'app' => $row['client_name'] ?: 'Unnamed app',
				'appUri' => $row['client_uri'] ?: null,
				'server' => $server['title'] ?? $row['resource'],
				'serverId' => $server['id'] ?? null,
				'user' => $users->get((int) $row['user_id'])->name ?: null,
				'connected' => date('c', strtotime($row['created'])),
				'lastUsed' => $row['last_used'] ? date('c', strtotime($row['last_used'])) : null,
			];
		}, $rows);
	}

	/**
	 * Disconnect: revoke a token of the current user (superusers: anyone's), or of $of (the
	 * caller has checked that the current user may manage $of, e.g. UserAdmin)
	 */
	public function disconnect(int $id, ?User $of = null): bool {
		$user = $this->wire()->user;
		$owner = $of ? ' AND user_id=' . (int) $of->id : ($user->isSuperuser() ? '' : ' AND user_id=' . (int) $user->id);
		$sql = 'UPDATE ' . self::tableTokens . ' SET revoked=1 WHERE id=:id' . $owner;
		return $this->exec($sql, [':id' => $id]) > 0;
	}

	// ─── Storage ──────────────────────────────────────────────────────

	/** Remove expired grants, dead tokens and clients nothing uses after 30 days */
	public function cleanup(): void {
		$this->exec('DELETE FROM ' . self::tableGrants . ' WHERE expires < ' . $this->sqlTime(-86400));
		$this->exec('DELETE FROM ' . self::tableTokens . ' WHERE refresh_expires < ' . $this->sqlTime() . ' OR (revoked=1 AND created < ' . $this->sqlTime(-2592000) . ')');
		$this->exec('DELETE c FROM ' . self::tableClients . ' c LEFT JOIN ' . self::tableTokens . ' t ON t.client_id=c.client_id
			WHERE t.id IS NULL AND c.created < ' . $this->sqlTime(-2592000));
	}

	/**
	 * A quoted SQL datetime from PHP's clock, $offset seconds from now. Times are written and
	 * compared with PHP's clock only (never SQL NOW()), so database and PHP time zones can differ.
	 */
	protected function sqlTime(int $offset = 0): string {
		return "'" . date('Y-m-d H:i:s', time() + $offset) . "'";
	}

	protected function exec(string $sql, array $params = []): int {
		$query = $this->wire()->database->prepare($sql);
		$query->execute($params);
		return $query->rowCount();
	}

	protected function row(string $sql, array $params = []): ?array {
		$query = $this->wire()->database->prepare($sql);
		$query->execute($params);
		$row = $query->fetch(\PDO::FETCH_ASSOC);
		return $row ?: null;
	}

	protected function rows(string $sql, array $params = []): array {
		$query = $this->wire()->database->prepare($sql);
		$query->execute($params);
		return $query->fetchAll(\PDO::FETCH_ASSOC);
	}

	protected function withQuery(string $url, array $params): string {
		return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
	}

	// ─── Install ──────────────────────────────────────────────────────

	public function ___install(): void {
		$db = $this->wire()->database;
		$engine = $this->wire()->config->dbEngine ?: 'InnoDB';
		$charset = $this->wire()->config->dbCharset ?: 'utf8mb4';
		$db->exec('CREATE TABLE IF NOT EXISTS ' . self::tableClients . " (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			client_id VARCHAR(64) NOT NULL UNIQUE,
			name VARCHAR(100) NOT NULL,
			uri VARCHAR(500) NOT NULL DEFAULT '',
			redirect_uris TEXT NOT NULL,
			created DATETIME NOT NULL
		) ENGINE=$engine DEFAULT CHARSET=$charset");
		$db->exec('CREATE TABLE IF NOT EXISTS ' . self::tableGrants . " (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			kind VARCHAR(10) NOT NULL,
			hash CHAR(64) NOT NULL UNIQUE,
			client_id VARCHAR(64) NOT NULL,
			user_id INT UNSIGNED NULL,
			redirect_uri TEXT NOT NULL,
			code_challenge VARCHAR(128) NOT NULL,
			resource VARCHAR(500) NOT NULL,
			scope VARCHAR(100) NOT NULL,
			state TEXT NOT NULL,
			expires DATETIME NOT NULL,
			used TINYINT(1) NOT NULL DEFAULT 0,
			INDEX (expires)
		) ENGINE=$engine DEFAULT CHARSET=$charset");
		$db->exec('CREATE TABLE IF NOT EXISTS ' . self::tableTokens . " (
			id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
			client_id VARCHAR(64) NOT NULL,
			user_id INT UNSIGNED NOT NULL,
			resource VARCHAR(500) NOT NULL,
			scope VARCHAR(100) NOT NULL,
			access_hash CHAR(64) NOT NULL UNIQUE,
			access_expires DATETIME NOT NULL,
			refresh_hash CHAR(64) NOT NULL UNIQUE,
			refresh_expires DATETIME NOT NULL,
			created DATETIME NOT NULL,
			last_used DATETIME NULL,
			revoked TINYINT(1) NOT NULL DEFAULT 0,
			INDEX (user_id),
			INDEX (refresh_expires)
		) ENGINE=$engine DEFAULT CHARSET=$charset");
		$this->addPublicPath();
	}

	public function ___uninstall(): void {
		$db = $this->wire()->database;
		foreach ([self::tableTokens, self::tableGrants, self::tableClients] as $table) $db->exec("DROP TABLE IF EXISTS $table");
	}

	/** /api/oauth/ must work without a login even when Auth requires one for ApiRouter */
	public function addPublicPath(): void {
		$modules = $this->wire()->modules;
		/** @var Auth $auth */
		$auth = $modules->get('Auth');
		if ($auth->isPublicPath(self::publicPath)) return;
		$paths = trim((string) ($modules->getConfig('Auth', 'publicPaths') ?? ''));
		$modules->saveConfig('Auth', 'publicPaths', ltrim("$paths\n" . self::publicPath));
	}
}

/**
 * An OAuth error: the code (RFC 6749 / 7591), a description and the HTTP status
 */
class OAuthException extends WireException {
	public string $error;
	public int $status;

	public function __construct(string $error, string $description, int $status = 400) {
		parent::__construct($description, $status);
		$this->error = $error;
		$this->status = $status;
	}

	public function toArray(): array {
		return ['error' => $this->error, 'error_description' => $this->getMessage()];
	}
}
