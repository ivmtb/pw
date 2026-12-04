<?php

namespace ProcessWire;

/**
 * Auth
 *
 * Headless authentication module. Single source of truth for all API
 * authentication: CORS, preflight, API keys, login requirements and CSRF.
 *
 * API modules (ApiRouter, JsonApi) call one method before handling a request:
 *
 *   if(!$auth->authorizeApiRequest('JsonApi')) return; // response already sent
 *
 * Auth endpoints
 * ─────────────────────────────────────────────────────────────────────
 *   POST /api/auth/login/    — log in with email or user name + password, returns user data + CSRF token
 *   POST /api/auth/logout/   — destroy the current session (requires X-CSRF-Token)
 *   GET  /api/auth/me/       — current user, roles, permissions and template access, or 401
 *   GET  /api/auth/session/  — return authentication state
 *   GET  /api/auth/csrf/     — return CSRF token name + value
 *
 * Cross-domain front-ends need $config->sessionCookieSameSite = 'None' in
 * /site/config.php so ProcessWire sends its session and challenge cookies
 * with SameSite=None; Secure.
 *
 * @author Ivan Milincic <ivan@milincic.com>
 *
 * @method array getUserData(User $user) Data returned for the user by /api/auth/me/ and /api/auth/login/ (hookable)
 * @method User|false|null authenticateBearer(string $token) Other Bearer tokens (OAuth module): User, false (invalid), null (not ours) (hookable)
 * @method string wwwAuthenticate(string $error) WWW-Authenticate header value for 401 responses (hookable)
 */
class Auth extends WireData implements Module, ConfigurableModule {

	/**
	 * API modules that authenticate through this module.
	 *
	 * Keys are the names passed to authorizeApiRequest(); values are admin labels.
	 */
	const apis = [
		'JsonApi'   => 'JSON API (/api/pw/…)',
		'ApiRouter' => 'API Router (/api/{module}/…)',
		'OpenApi'   => 'OpenAPI spec and docs (/api/openapi/…)',
	];

	/** URL path of the auth endpoints, relative to the site root. ApiRouter skips this path. */
	const urlPath = '/api/auth/';

	/** Request header that carries the CSRF token value. */
	const csrfHeader = 'X-CSRF-Token';

	/** Permissions checked per template in getUserData(), keyed by output name. */
	const templatePermissions = [
		'view'        => 'page-view',
		'edit'        => 'page-edit',
		'create'      => 'page-create',
		'addChildren' => 'page-add',
		'delete'      => 'page-delete',
	];

	/** User field holding the SHA-256 hash of the user's personal API key (RockMigrations/fields/api_key.php). */
	const apiKeyField = 'api_key';

	/** Prefix of personal API keys, so they can be told apart from $config->apiKeys and found by secret scanners. */
	const apiKeyPrefix = 'pwk_';

	/** Client name resolved by the last successful validateApiKey() call. */
	protected ?string $apiClient = null;

	/** User authenticated by a personal API key in this request, if any. */
	protected ?User $apiKeyUser = null;

	/** Result of validateApiKey() for this request (null: not checked yet). */
	protected ?bool $apiKeyValid = null;

	/** True when the request sent a personal API key (pwk_…) that doesn't match any user. */
	protected bool $apiKeyRejected = false;

	/** Users' saved languages, keyed by user ID, kept before applyRequestLanguage() replaces them for the request. */
	protected array $profileLanguages = [];

	// ─────────────────────────────────────────────────────────────────
	// Module info & config defaults
	// ─────────────────────────────────────────────────────────────────

	public static function getModuleInfo(): array {
		return [
			'title'        => 'Auth',
			'version'      => 207,
			'summary'      => 'Headless authentication: login endpoints plus CORS, API key, login and CSRF checks for all API modules.',
			'autoload'     => true,
			'singular'     => true,
			'configurable' => true,
			'requires'     => ['ProcessWire>=3.0.173', 'MigrationHelper'], // URL hooks; schema in migrations/
		];
	}

	public static function getDefaultData(): array {
		return [
			'requireApiKey'  => 0,
			'requireLogin'   => ['JsonApi'],
			'publicPaths'    => '',
			'corsOrigins'    => '',
			'corsMethods'    => 'GET, POST, PATCH, PUT, DELETE, OPTIONS',
			'corsHeaders'    => 'Content-Type, Authorization, X-CSRF-Token',
			'corsCredentials' => 0,
			'corsMaxAge'     => 0,
		];
	}

	public function __construct() {
		parent::__construct();
		// Apply defaults so settings work before the module config is first saved.
		foreach (self::getDefaultData() as $key => $value) $this->set($key, $value);
	}

	// ─────────────────────────────────────────────────────────────────
	// Bootstrap
	// ─────────────────────────────────────────────────────────────────

	public function init(): void {
		// Apply CORS and answer OPTIONS preflight for the auth routes.
		// ApiRouter and JsonApi get the same through authorizeApiRequest().
		$authUrl = rtrim($this->wire()->config->urls->root, '/') . self::urlPath;
		if (str_starts_with($this->wire()->input->url(), $authUrl)) {
			if ($this->handleCors()) exit;
		}

		// Admin user edit: replace the API key field with Generate/Revoke controls
		$this->addHookAfter('ProcessPageEdit::buildFormContent', $this, 'hookApiKeyForm');
		$this->addHookAfter('ProcessPageEdit::processInput', $this, 'hookApiKeyProcess');

		foreach (['login', 'logout', 'me', 'session', 'csrf'] as $method) {
			$this->addHook(self::urlPath . "$method/", function (HookEvent $event) use ($method) {
				$this->$method($event);
				// Endpoints send their own output. Returning true tells ProcessWire the
				// request was handled; otherwise it appends its 404 page to the JSON.
				$event->return = true;
			});
		}
	}

	// ─────────────────────────────────────────────────────────────────
	// Public service methods — used by ApiRouter and JsonApi
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Authorize the current request to an API module
	 *
	 * Runs the full pipeline, in this order:
	 *
	 * 1. Sends CORS headers.
	 * 2. Answers an OPTIONS preflight with 204. Preflights carry no credentials,
	 *    so they must be answered before any auth check.
	 * 3. Validates a Bearer token: a key from $config->apiKeys, or a user's personal
	 *    key (pwk_…), which makes that user the current user for this request. An
	 *    invalid personal key is always rejected (401). When "Require API Key" is on,
	 *    a valid key of either kind is required.
	 * 4. When "Require login" is on for `$api`, requires a logged-in user.
	 * 5. For state-changing methods (anything but GET/HEAD/OPTIONS) from a
	 *    logged-in session, requires a valid X-CSRF-Token header, unless the
	 *    request carries a valid API key (a header a cross-site form cannot set).
	 *
	 * When this returns false, the response (204, 401 or 403 JSON) has already
	 * been sent and the caller must stop without further output.
	 *
	 * @param string $api Name of the calling API module, one of the keys in Auth::apis
	 * @return bool True when the request may proceed
	 */
	public function authorizeApiRequest(string $api): bool {
		if ($this->handleCors()) return false;

		$hasApiKey = $this->validateApiKey();

		if ($this->apiKeyRejected) {
			header('WWW-Authenticate: ' . $this->wwwAuthenticate('invalid_token'));
			$this->json(['success' => false, 'message' => 'Invalid API key'], 401);
			return false;
		}

		if ($this->requiresApiKey() && !$hasApiKey) {
			$this->json(['success' => false, 'message' => 'Invalid or missing API key'], 401);
			return false;
		}

		$loggedIn = $this->wire()->user->isLoggedin();

		if ($this->requiresLogin($api) && !$loggedIn && !$this->isPublicRequest()) {
			header('WWW-Authenticate: ' . $this->wwwAuthenticate(''));
			$this->json(['success' => false, 'message' => 'Not authenticated'], 401);
			return false;
		}

		if ($loggedIn && !$hasApiKey && $this->isUnsafeMethod() && !$this->hasValidCsrfToken()) {
			$this->json(['success' => false, 'message' => 'Invalid or missing CSRF token'], 403);
			return false;
		}

		return $this->applyRequestLanguage();
	}

	/**
	 * Set the language for this request: ?lang={name}, or the default language without it
	 *
	 * The language is a property of the request only. A user's saved language (their
	 * profile setting) is never used and never changed: the current user's language is
	 * set quietly, so saving the user can't store it. Called by authorizeApiRequest(),
	 * so every API module (JsonApi, ApiRouter and the modules it routes to, OpenApi)
	 * works in the same language, and by the /me, /session and /login endpoints.
	 *
	 * Without LanguageSupport installed, no ?lang is a no-op and any ?lang is unknown.
	 *
	 * @return bool False when ?lang names an unknown language (400 already sent)
	 */
	public function applyRequestLanguage(): bool {
		$language = $this->getRequestLanguage();
		if ($language === false) {
			$this->json(['success' => false, 'message' => "Unknown language '" . $this->requestedLanguageName() . "'"], 400);
			return false;
		}
		if ($language === null) return true;

		$user = $this->wire()->user;
		if (!array_key_exists($user->id, $this->profileLanguages)) {
			$saved = $user->get('language');
			$this->profileLanguages[$user->id] = $saved instanceof Language && $saved->id ? $saved : null;
		}
		$user->setQuietly('language', $language);
		return true;
	}

	/**
	 * The language requested with ?lang={name}, the default language without it
	 *
	 * @return Language|null|false Null when LanguageSupport is not installed and no ?lang
	 *   was given, false when ?lang names a language that doesn't exist
	 */
	public function getRequestLanguage(): Language|null|false {
		$name      = $this->requestedLanguageName();
		$languages = $this->wire()->languages;
		if ($name === '') return $languages ? $languages->getDefault() : null;
		if (!$languages) return false;
		$language = $languages->get($this->wire()->sanitizer->pageName($name));
		return $language instanceof Language && $language->id && $language->name === $name ? $language : false;
	}

	/**
	 * Raw value of ?lang ('' when absent or empty)
	 */
	protected function requestedLanguageName(): string {
		$value = $this->wire()->input->get('lang');
		return is_string($value) ? trim($value) : '';
	}

	/**
	 * Send Access-Control-* headers using the CORS configuration from this module.
	 *
	 * Call this from any module that needs CORS support before outputting content.
	 */
	public function sendCorsHeaders(): void {
		$origins     = array_filter(array_map('trim', explode("\n", $this->get('corsOrigins') ?? '')));
		// Strip CR/LF to prevent header injection from admin-supplied config values.
		$methods     = str_replace(["\r", "\n"], '', $this->get('corsMethods') ?: 'GET, POST, PATCH, PUT, DELETE, OPTIONS');
		$headers     = str_replace(["\r", "\n"], '', $this->get('corsHeaders') ?: 'Content-Type, Authorization, X-CSRF-Token');
		$credentials = (bool) $this->get('corsCredentials');
		$maxAge      = (int) $this->get('corsMaxAge');
		$wildcard    = in_array('*', $origins, true);

		$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';

		if ($wildcard) {
			header('Access-Control-Allow-Origin: *');
		} else {
			// The response depends on Origin whether or not it matched, so caches
			// must not serve a response for one origin to another.
			header('Vary: Origin', false);
			if ($requestOrigin && in_array($requestOrigin, $origins, true)) {
				header("Access-Control-Allow-Origin: $requestOrigin");
			}
		}

		header("Access-Control-Allow-Methods: $methods");
		header("Access-Control-Allow-Headers: $headers");

		// Browsers hard-reject Allow-Credentials: true combined with Allow-Origin: *.
		if ($credentials && !$wildcard) {
			header('Access-Control-Allow-Credentials: true');
		}

		if ($maxAge > 0) {
			header("Access-Control-Max-Age: $maxAge");
		}
	}

	/**
	 * Validate the request's Bearer token
	 *
	 * Accepts a key from $config->apiKeys (client name via getApiClient()) or a user's
	 * personal key (pwk_…). A personal key makes its user the current user for this request
	 * only (no session is logged in), so roles, permissions and template access apply as for
	 * that user. The result is cached for the request.
	 *
	 * @return bool True when a valid API key is present.
	 */
	public function validateApiKey(): bool {
		if ($this->apiKeyValid !== null) return $this->apiKeyValid;
		$this->apiKeyValid = false;

		$header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
		if (!$header || !preg_match('/^Bearer\s+(\S+)\s*$/i', $header, $matches)) return false;
		$token = $matches[1];

		if (str_starts_with($token, self::apiKeyPrefix)) {
			$user = $this->getApiKeyUser($token);
			if (!$user) {
				$this->apiKeyRejected = true;
				return false;
			}
			$this->wire()->users->setCurrentUser($user);
			$this->apiKeyUser  = $user;
			$this->apiClient   = "user:$user->name";
			return $this->apiKeyValid = true;
		}

		$apiKeys = $this->wire()->config->apiKeys;
		// Use hash_equals for constant-time comparison to prevent timing attacks.
		// Empty keys are skipped so a misconfigured key can never match.
		foreach (is_array($apiKeys) ? $apiKeys : [] as $client => $key) {
			$key = (string) $key;
			if ($key !== '' && hash_equals($key, $token)) {
				$this->apiClient = (string) $client;
				return $this->apiKeyValid = true;
			}
		}

		// Tokens of other modules (OAuth access tokens): a user, rejected, or not theirs
		$user = $this->authenticateBearer($token);
		if ($user instanceof User && $user->id) {
			$this->wire()->users->setCurrentUser($user);
			$this->apiKeyUser = $user;
			$this->apiClient ??= "user:$user->name";
			return $this->apiKeyValid = true;
		}
		if ($user === false) $this->apiKeyRejected = true;

		return false;
	}

	/**
	 * A Bearer token that is neither a personal API key nor a client key: hook after to accept
	 * other tokens (the OAuth module's access tokens). Return the User it acts as, false when it
	 * is yours but invalid or expired (401 invalid_token), or null when it isn't yours.
	 * A hook may set the client name for logs with setApiClient().
	 *
	 * @return User|false|null
	 */
	public function ___authenticateBearer(string $token): User|false|null {
		return null;
	}

	/** Name of the client of this request for logs (set by authenticateBearer hooks) */
	public function setApiClient(string $client): void {
		$this->apiClient = $client;
	}

	/**
	 * WWW-Authenticate header value of 401 responses: "Bearer", with error="…" for a rejected
	 * token. Hook after to add parameters (the OAuth module adds resource_metadata on its
	 * protected resources, so MCP clients find the login flow).
	 *
	 * @param string $error "invalid_token" or ""
	 */
	public function ___wwwAuthenticate(string $error): string {
		return $error !== '' ? "Bearer error=\"$error\"" : 'Bearer';
	}

	// ─────────────────────────────────────────────────────────────────
	// Personal API keys (one per user, stored as a SHA-256 hash)
	// ─────────────────────────────────────────────────────────────────

	/**
	 * The user a personal API key belongs to, or null
	 *
	 * Unpublished (disabled) users and users without the field are never returned.
	 */
	public function getApiKeyUser(string $token): ?User {
		if (!preg_match('/^' . self::apiKeyPrefix . '[A-Za-z0-9]{40}$/', $token)) return null;
		if (!$this->wire()->fields->get(self::apiKeyField)) return null;
		$hash = hash('sha256', $token);
		$user = $this->wire()->users->get(self::apiKeyField . "=$hash, include=all");
		if (!$user instanceof User || !$user->id || $user->isUnpublished()) return null;
		// The selector match is exact already; compare again in constant time
		return hash_equals((string) $user->getUnformatted(self::apiKeyField), $hash) ? $user : null;
	}

	/**
	 * Generate a new personal API key for a user and save its hash
	 *
	 * Replaces the user's previous key. The key is returned once and can't be shown again.
	 *
	 * @return string The new key (pwk_ + 40 characters)
	 * @throws WireException When the API key field is not installed
	 */
	public function generateApiKey(User $user): string {
		$token = $this->newApiKey();
		$this->setApiKeyHash($user, hash('sha256', $token));
		$this->wire()->log->save('auth-api-keys', "Generated API key for user $user->name");
		return $token;
	}

	/**
	 * Remove a user's personal API key
	 */
	public function revokeApiKey(User $user): void {
		$this->setApiKeyHash($user, '');
		$this->wire()->log->save('auth-api-keys', "Revoked API key of user $user->name");
	}

	/**
	 * Whether the user has a personal API key
	 */
	public function hasApiKey(User $user): bool {
		return $user->template->fieldgroup->hasField(self::apiKeyField)
			&& (string) $user->getUnformatted(self::apiKeyField) !== '';
	}

	/**
	 * User authenticated by a personal API key in this request, or null
	 */
	public function getApiKeyRequestUser(): ?User {
		return $this->apiKeyUser;
	}

	protected function newApiKey(): string {
		$chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
		$key = '';
		for ($i = 0; $i < 40; $i++) $key .= $chars[random_int(0, 61)];
		return self::apiKeyPrefix . $key;
	}

	protected function setApiKeyHash(User $user, string $hash): void {
		if (!$user->template->fieldgroup->hasField(self::apiKeyField)) {
			throw new WireException('The ' . self::apiKeyField . ' field is not on the user template. Run the migrations.');
		}
		$of = $user->of();
		$user->of(false);
		$user->set(self::apiKeyField, $hash);
		$user->save(self::apiKeyField, ['quiet' => true]);
		$user->of($of);
	}

	/**
	 * ProcessPageEdit::buildFormContent: show Generate/Revoke controls instead of the hash
	 */
	public function hookApiKeyForm(HookEvent $event): void {
		$page = $event->object->getPage();
		if (!$page instanceof User) return;
		/** @var InputfieldWrapper $form */
		$form = $event->return;
		$field = $form->getChildByName(self::apiKeyField);
		if (!$field) return;

		$has = $this->hasApiKey($page);
		/** @var InputfieldRadios $f */
		$f = $this->wire()->modules->get('InputfieldRadios');
		$f->attr('name', '_api_key_action');
		$f->label = $this->_('API key');
		$f->icon  = 'key';
		$f->description = $has
			? $this->_('This user has an API key. Requests that send it act as this user, with the same roles and access.')
			: $this->_('This user has no API key.');
		$f->notes = $this->_('A new key is shown once, after saving. Store it in the client (for example an MCP client) right away.');
		$f->addOption('', $has ? $this->_('Keep the current key') : $this->_('No key'));
		$f->addOption('generate', $has ? $this->_('Replace with a new key (the old one stops working)') : $this->_('Generate a key'));
		if ($has) $f->addOption('revoke', $this->_('Revoke the key'));
		$f->attr('value', '');
		$f->collapsed = $has ? Inputfield::collapsedNo : Inputfield::collapsedYes;

		$field->getParent()->insertAfter($f, $field);
		$field->getParent()->remove($field);
	}

	/**
	 * ProcessPageEdit::processInput: generate or revoke the key chosen in hookApiKeyForm()
	 */
	public function hookApiKeyProcess(HookEvent $event): void {
		if ((int) $event->arguments(1) > 0) return; // nested wrappers
		$page = $event->object->getPage();
		if (!$page instanceof User || !$page->template->fieldgroup->hasField(self::apiKeyField)) return;

		$action = (string) $this->wire()->input->post('_api_key_action');
		if ($action === 'generate') {
			$token = $this->newApiKey();
			$page->set(self::apiKeyField, hash('sha256', $token));
			$this->wire()->log->save('auth-api-keys', "Generated API key for user $page->name");
			$this->warning(sprintf($this->_('New API key for %1$s: %2$s (copy it now, it is not shown again)'), $page->name, $token), Notice::noGroup);
		} elseif ($action === 'revoke' && $this->hasApiKey($page)) {
			$page->set(self::apiKeyField, '');
			$this->wire()->log->save('auth-api-keys', "Revoked API key of user $page->name");
			$this->message(sprintf($this->_('API key of %s revoked'), $page->name));
		}
	}

	/**
	 * Whether API key authentication is required for all API routes.
	 *
	 * Reads the "requireApiKey" module setting.
	 */
	public function requiresApiKey(): bool {
		return (bool) $this->get('requireApiKey');
	}

	/**
	 * Whether a logged-in user is required for the given API module.
	 *
	 * @param string $api Name of the API module, one of the keys in Auth::apis
	 */
	public function requiresLogin(string $api): bool {
		$apis = $this->get('requireLogin');
		return is_array($apis) && in_array($api, $apis, true);
	}

	/**
	 * Public paths: URL path prefixes exempt from "Require Login" (setting publicPaths)
	 *
	 * One prefix per line, relative to the site root, normalized to start and end with "/"
	 * ("/api/cms/websites/"). Lines that are not a plain path are ignored.
	 *
	 * @return string[]
	 */
	public function publicPaths(): array {
		$out = [];
		foreach (preg_split('/\R/', (string) $this->get('publicPaths')) as $line) {
			$line = trim($line);
			if (!preg_match('#^/[a-zA-Z0-9/_.\-]*$#', $line) || str_contains($line, '..')) continue;
			$out[] = rtrim($line, '/') . '/';
		}
		return array_values(array_unique($out));
	}

	/**
	 * Whether a path (relative to the site root, e.g. "/api/cms/websites/acme/") is under a
	 * public path, so "Require Login" does not apply to it
	 *
	 * Matches whole segments: "/api/cms/websites/" covers "/api/cms/websites/acme/pages/",
	 * not "/api/cms/websites-old/". "Require API Key", CSRF and ProcessWire's page, template
	 * and field access still apply on public paths.
	 *
	 * @param string $path
	 */
	public function isPublicPath(string $path): bool {
		$path = '/' . trim(explode('?', $path, 2)[0], '/') . '/';
		foreach ($this->publicPaths() as $prefix) {
			if (str_starts_with($path, $prefix)) return true;
		}
		return false;
	}

	/**
	 * Whether the current request's path is under a public path
	 *
	 * Uses the raw request path and refuses any that could resolve elsewhere than it reads
	 * (percent-encoding, "..", "//", backslashes), so such requests always need a login.
	 */
	protected function isPublicRequest(): bool {
		if (!count($this->publicPaths())) return false;
		$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
		if ($path === '' || preg_match('#%|\.\.|//|\\\\#', $path)) return false;
		$root = rtrim($this->wire()->config->urls->root, '/');
		if ($root !== '') {
			if (!str_starts_with($path, $root . '/')) return false;
			$path = substr($path, strlen($root));
		}
		return $this->isPublicPath($path);
	}

	/**
	 * Whether the request carries a valid CSRF token in the X-CSRF-Token header.
	 *
	 * The token comes from GET /api/auth/csrf/ or the POST /api/auth/login/ response.
	 * ProcessWire resets CSRF tokens on login, so fetch a new one after logging in.
	 */
	public function hasValidCsrfToken(): bool {
		$header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
		if (!is_string($header) || $header === '') return false;
		$token = (string) $this->wire()->session->CSRF()->getTokenValue();
		return $token !== '' && hash_equals($token, $header);
	}

	/**
	 * Return the client name resolved by the last successful validateApiKey() call.
	 */
	public function getApiClient(): ?string {
		return $this->apiClient;
	}

	/**
	 * Data describing a user for front-ends: who they are (`user`) and what they may do (`access`)
	 *
	 * Everything a dashboard needs to show or hide features using ProcessWire's own
	 * access control. Maps are keyed by name (stable across environments) and are
	 * always JSON objects, never arrays, even when empty. Per-page access depends on
	 * the page and its parents, so also check the `editable`/`deleteable` flags
	 * JsonApi returns with each page.
	 *
	 * Hook after this method to add or remove data:
	 *
	 *   $wire->addHookAfter('Auth::getUserData', function(HookEvent $e) {
	 *     $data = $e->return;
	 *     $data['user']['avatar'] = '...';
	 *     $e->return = $data;
	 *   });
	 *
	 * @param User $user
	 * @return array ['user' => array, 'access' => array]
	 */
	public function ___getUserData(User $user): array {
		$isSuperuser = $user->isSuperuser();
		// The saved preference, not the request language set by applyRequestLanguage()
		$language    = array_key_exists($user->id, $this->profileLanguages) ? $this->profileLanguages[$user->id] : $user->get('language');

		// Superusers have every permission, not only those their roles list
		$permissions = $isSuperuser
			? $this->wire()->permissions->find('include=all')->explode('name')
			: $user->getPermissions()->explode('name');
		sort($permissions);

		// Template access: what the user may do with pages using each template
		$templates = [];
		foreach ($this->wire()->templates as $template) {
			/** @var Template $template */
			if ($template->flags & Template::flagSystem) continue;
			// inherited: the template sets no access rules, so access comes from the
			// page's parents and must be checked per page (JsonApi editable/deleteable)
			$inherited = !$template->useRoles && !$isSuperuser;
			$item = ['label' => $template->getLabel(), 'inherited' => $inherited];
			foreach (self::templatePermissions as $key => $permission) {
				$item[$key] = $inherited ? null : $user->hasPermission($permission, $template);
			}
			$templates[$template->name] = $item;
		}

		// Field access: only fields with access control enabled; others are unrestricted
		$fields = [];
		foreach ($this->wire()->fields as $field) {
			/** @var Field $field */
			if (!$field->useRoles || ($field->flags & Field::flagSystem)) continue;
			$fields[$field->name] = [
				'view' => $isSuperuser || $field->viewable(null, $user),
				'edit' => $isSuperuser || $field->editable(null, $user),
			];
		}

		return [
			'user' => [
				'id'       => $user->id,
				'name'     => $user->name,
				'email'    => (string) $user->email,
				'language' => $language instanceof Page && $language->id
					? ['name' => $language->name, 'title' => (string) $language->getUnformatted('title')]
					: null,
				'created'  => date('c', $user->created),
				'modified' => date('c', $user->modified),
				'fields'   => (object) $this->getUserFields($user),
			],
			'access' => [
				'isSuperuser' => $isSuperuser,
				'roles'       => array_values($user->roles->explode('name')),
				'permissions' => array_values($permissions),
				'templates'   => (object) $templates,
				'fields'      => (object) $fields,
			],
		];
	}

	/**
	 * OpenAPI security requirements for an operation of an API module, from the current settings
	 *
	 * Mirrors authorizeApiRequest(): "Require API Key" (key on every request), "Require Login"
	 * for the API, and CSRF on state-changing requests made with a session (not needed when a
	 * valid API key is sent). Each entry is an alternative; schemes within one entry are all
	 * required. An empty object means anonymous access is allowed.
	 *
	 * @param string $api Name of the API module, one of the keys in Auth::apis
	 * @param string $method HTTP method of the operation
	 * @param bool|null $loginRequired Override "Require Login" (e.g. an endpoint that checks login itself)
	 * @return array List of security requirement objects for the operation's "security" key
	 */
	public function getOpenApiSecurity(string $api, string $method, ?bool $loginRequired = null): array {
		$loginRequired ??= $this->requiresLogin($api);
		$unsafe  = !in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true);
		$session = ['sessionCookie' => []] + ($unsafe ? ['csrfToken' => []] : []);

		if ($this->requiresApiKey()) {
			// The key is always required; with it, CSRF isn't checked
			return [$loginRequired ? ['sessionCookie' => [], 'bearerAuth' => []] : ['bearerAuth' => []]];
		}

		$alternatives = $loginRequired ? [] : [new \stdClass()];
		$alternatives[] = $session;
		if ($unsafe) $alternatives[] = ['sessionCookie' => [], 'bearerAuth' => []]; // a valid key skips CSRF
		return $alternatives;
	}

	/**
	 * Name of the session cookie (ProcessWire uses a separate name on HTTPS)
	 */
	protected function sessionCookieName(): string {
		if (session_status() === PHP_SESSION_ACTIVE && session_name()) return session_name();
		$config = $this->wire()->config;
		return $config->https && $config->sessionCookieSecure
			? ($config->sessionNameSecure ?: $config->sessionName . 's')
			: $config->sessionName;
	}

	/**
	 * OpenAPI contribution: auth endpoints, user/access schemas and security schemes
	 *
	 * Collected by the OpenApi module when it is installed.
	 */
	public function getOpenApi(): array {
		$config  = $this->wire()->config;
		$base    = rtrim($config->urls->root, '/') . self::urlPath;
		$cookie  = $this->sessionCookieName();
		$ref     = fn(string $name) => ['$ref' => "#/components/schemas/$name"];
		$json    = fn(array $schema) => ['content' => ['application/json' => ['schema' => $schema]]];
		$error   = fn(string $description) => ['description' => $description] + $json($ref('Error'));
		$tag     = ['Auth'];

		$action = fn(string $name, string $description, array $values) => [
			'type' => 'object', 'description' => $description, 'required' => array_keys(self::templatePermissions),
			'properties' => array_merge(
				$name === 'template' ? ['label' => ['type' => 'string'], 'inherited' => ['type' => 'boolean', 'description' => 'True when the template sets no access rules: actions are null and access is decided per page']] : [],
				array_map(fn() => $values, self::templatePermissions)
			),
		];

		return [
			'tags' => [['name' => 'Auth', 'description' => 'Login, session, CSRF and the current user\'s access']],
			'paths' => [
				"{$base}login/" => ['post' => [
					'tags' => $tag, 'summary' => 'Log in', 'security' => [new \stdClass()],
					'requestBody' => ['required' => true] + $json([
						'type' => 'object', 'required' => ['login', 'password'],
						'properties' => [
							'login' => ['type' => 'string', 'description' => 'Email address or user name'],
							'password' => ['type' => 'string', 'format' => 'password'],
							'email' => ['type' => 'string', 'deprecated' => true, 'description' => 'Older name for login'],
						],
					]),
					'responses' => [
						'200' => ['description' => 'Logged in. Returns the same data as /me/ plus a new CSRF token'] + $json([
							'allOf' => [$ref('MeResponse'), ['type' => 'object', 'properties' => [
								'success' => ['type' => 'boolean', 'const' => true],
								'csrf'    => $ref('CsrfToken'),
							]]],
						]),
						'400' => $error('Missing credentials'),
						'401' => $error('Invalid credentials'),
						'415' => $error('Content-Type must be application/json'),
					],
				]],
				"{$base}logout/" => ['post' => [
					'tags' => $tag, 'summary' => 'Log out', 'security' => [['sessionCookie' => [], 'csrfToken' => []]],
					'responses' => [
						'200' => ['description' => 'Logged out'] + $json(['type' => 'object', 'properties' => ['success' => ['type' => 'boolean']]]),
						'403' => $error('Invalid or missing CSRF token'),
					],
				]],
				"{$base}me/" => ['get' => [
					'tags' => $tag, 'summary' => 'Current user and access', 'security' => [new \stdClass(), ['sessionCookie' => []]],
					'description' => 'Who the user is and what they may do: roles, permissions, template and field access. 401 when not logged in (same shape, user and access null).',
					'responses' => [
						'200' => ['description' => 'Logged in'] + $json($ref('MeResponse')),
						'401' => ['description' => 'Not logged in'] + $json($ref('MeResponse')),
					],
				]],
				"{$base}session/" => ['get' => [
					'tags' => $tag, 'summary' => 'Whether a user is logged in', 'security' => [new \stdClass(), ['sessionCookie' => []]],
					'responses' => ['200' => ['description' => 'Session state'] + $json(['type' => 'object', 'required' => ['authenticated'], 'properties' => ['authenticated' => ['type' => 'boolean']]])],
				]],
				"{$base}csrf/" => ['get' => [
					'tags' => $tag, 'summary' => 'CSRF token', 'security' => [new \stdClass(), ['sessionCookie' => []]],
					'description' => 'Send the token as the X-CSRF-Token header on POST/PATCH/PUT/DELETE requests made with a logged-in session. It changes on login.',
					'responses' => ['200' => ['description' => 'Token'] + $json($ref('CsrfToken'))],
				]],
			],
			'components' => [
				'securitySchemes' => [
					'sessionCookie' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => $cookie, 'description' => 'ProcessWire session, set by POST ' . "{$base}login/. Cross-origin clients need credentials: 'include'."],
					'bearerAuth'    => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'A personal API key (pwk_…, acts as its user) or a key from $config->apiKeys. Required when "Require API Key" is on'],
					'csrfToken'     => ['type' => 'apiKey', 'in' => 'header', 'name' => self::csrfHeader, 'description' => "Required on state-changing requests with a session. Get it from GET {$base}csrf/ or the login response."],
				],
				'schemas' => [
					'CsrfToken' => ['type' => 'object', 'required' => ['tokenName', 'tokenValue'], 'properties' => [
						'tokenName' => ['type' => 'string'], 'tokenValue' => ['type' => 'string'], 'header' => ['type' => 'string', 'const' => self::csrfHeader],
					]],
					'MeResponse' => ['type' => 'object', 'required' => ['authenticated', 'user', 'access'], 'properties' => [
						'authenticated' => ['type' => 'boolean'],
						'user' => ['oneOf' => [['type' => 'null'], ['type' => 'object', 'required' => ['id', 'name', 'email', 'language', 'created', 'modified', 'fields'], 'properties' => [
							'id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'email' => ['type' => 'string'],
							'language' => ['oneOf' => [['type' => 'null'], ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'title' => ['type' => 'string']]]]],
							'created' => ['type' => 'string', 'format' => 'date-time'], 'modified' => ['type' => 'string', 'format' => 'date-time'],
							'fields' => ['type' => 'object', 'description' => 'Custom fields on the user template', 'additionalProperties' => true],
						]]]],
						'access' => ['oneOf' => [['type' => 'null'], ['type' => 'object', 'required' => ['isSuperuser', 'roles', 'permissions', 'templates', 'fields'], 'properties' => [
							'isSuperuser' => ['type' => 'boolean'],
							'roles'       => ['type' => 'array', 'items' => ['type' => 'string']],
							'permissions' => ['type' => 'array', 'items' => ['type' => 'string']],
							'templates'   => ['type' => 'object', 'description' => 'Keyed by template name', 'additionalProperties' => $action('template', 'What the user may do with pages using this template', ['type' => ['boolean', 'null']])],
							'fields'      => ['type' => 'object', 'description' => 'Keyed by field name; only fields with access control', 'additionalProperties' => [
								'type' => 'object', 'properties' => ['view' => ['type' => 'boolean'], 'edit' => ['type' => 'boolean']],
							]],
						]]]],
					]],
				],
			],
		];
	}

	// ─────────────────────────────────────────────────────────────────
	// Auth endpoints
	// ─────────────────────────────────────────────────────────────────

	/**
	 * POST /api/auth/login/  body (JSON): { "login": "...", "password": "..." }
	 *
	 * `login` is an email address or a user name. `email` is accepted instead of `login`
	 * for older clients.
	 */
	public function login(HookEvent $event): void {
		if (!$this->allowMethod('POST')) return;

		// Requiring a JSON content type forces a CORS preflight for cross-origin
		// requests, so a cross-site form cannot log a browser into another account.
		if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
			$this->json(['success' => false, 'message' => 'Content-Type must be application/json'], 415);
			return;
		}

		$data     = json_decode((string) file_get_contents('php://input'), true);
		$data     = is_array($data) ? $data : [];
		$san      = $this->wire()->sanitizer;
		$login    = $data['login'] ?? $data['email'] ?? null;
		$login    = is_string($login) ? trim($login) : '';
		$password = is_string($data['password'] ?? null) ? $data['password'] : '';

		// An email address (contains "@") or a user name
		$byEmail = str_contains($login, '@');
		$value   = $byEmail ? $san->email($login) : $san->pageName($login);

		if ($value === '' || $password === '') {
			$this->json(['success' => false, 'message' => 'Missing credentials'], 400);
			return;
		}

		// Reject an unknown ?lang before logging in; the language is applied after login
		if ($this->getRequestLanguage() === false) {
			$this->applyRequestLanguage(); // sends the 400
			return;
		}

		$session = $this->wire()->session;
		$user    = $this->wire()->users->get('include=all, ' . ($byEmail ? 'email=' : 'name=') . $san->selectorValue($value));

		// $session->login() applies ProcessWire's login throttle and hooks.
		if (!$user->id || !$session->login($user->name, $password)) {
			$this->json(['success' => false, 'message' => 'Invalid credentials'], 401);
			return;
		}

		$this->applyRequestLanguage();

		// ProcessWire resets CSRF tokens on login, so return the new one.
		$csrf = $session->CSRF();
		$this->json(['success' => true, 'authenticated' => true] + $this->getUserData($this->wire()->user) + [
			'csrf' => ['tokenName' => $csrf->getTokenName(), 'tokenValue' => $csrf->getTokenValue()],
		]);
	}

	/** POST /api/auth/logout/  header: X-CSRF-Token */
	public function logout(HookEvent $event): void {
		if (!$this->allowMethod('POST')) return;

		$session = $this->wire()->session;

		if ($this->wire()->user->isLoggedin() && !$this->hasValidCsrfToken()) {
			$this->json(['success' => false, 'message' => 'Invalid or missing CSRF token'], 403);
			return;
		}

		// Session::logout() also expires the session and challenge cookies.
		$session->logout();
		$this->json(['success' => true]);
	}

	/** GET /api/auth/me/ */
	public function me(HookEvent $event): void {
		if (!$this->allowMethod('GET')) return;
		if (!$this->applyPersonalApiKey()) return;
		if (!$this->applyRequestLanguage()) return;

		$user = $this->wire()->user;

		if (!$user->isLoggedin()) {
			// Same shape as the logged-in response, so clients need no special case
			$this->json(['authenticated' => false, 'user' => null, 'access' => null], 401);
			return;
		}

		$this->json(['authenticated' => true] + $this->getUserData($user));
	}

	/** GET /api/auth/session/ */
	public function session(HookEvent $event): void {
		if (!$this->allowMethod('GET')) return;
		if (!$this->applyPersonalApiKey()) return;
		if (!$this->applyRequestLanguage()) return;
		$this->json(['authenticated' => $this->wire()->user->isLoggedin()]);
	}

	/**
	 * For me/session: a personal API key makes its user current, like on the API routes
	 *
	 * @return bool False when an invalid personal key was sent (401 already sent)
	 */
	protected function applyPersonalApiKey(): bool {
		$this->validateApiKey();
		if (!$this->apiKeyRejected) return true;
		header('WWW-Authenticate: ' . $this->wwwAuthenticate('invalid_token'));
		$this->json(['success' => false, 'message' => 'Invalid API key'], 401);
		return false;
	}

	/** GET /api/auth/csrf/ */
	public function csrf(HookEvent $event): void {
		if (!$this->allowMethod('GET')) return;
		$csrf = $this->wire()->session->CSRF();
		$this->json([
			'tokenName'  => $csrf->getTokenName(),
			'tokenValue' => $csrf->getTokenValue(),
			'header'     => self::csrfHeader,
		]);
	}

	// ─────────────────────────────────────────────────────────────────
	// Internal helpers
	// ─────────────────────────────────────────────────────────────────

	/**
	 * Send CORS headers and answer an OPTIONS preflight.
	 *
	 * @return bool True when the request was a preflight and has been answered (204)
	 */
	protected function handleCors(): bool {
		$this->sendNoCacheHeaders();
		$this->sendCorsHeaders();
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'OPTIONS') return false;
		while (ob_get_level()) ob_end_clean();
		http_response_code(204);
		return true;
	}

	/**
	 * Tell browsers and proxies not to store API responses.
	 *
	 * ProcessWire's session cache limiter lets browsers cache guest GET responses
	 * (`private, max-age=…`). For an API that is wrong: a CSRF token fetched before login
	 * (GET /api/auth/csrf/) came back from the browser cache after a reload and every write
	 * failed with "Invalid or missing CSRF token". Endpoints that should be cached (e.g. a
	 * public file download) can send their own Cache-Control later in the request.
	 */
	protected function sendNoCacheHeaders(): void {
		if (headers_sent()) return;
		header('Cache-Control: no-store, no-cache, must-revalidate, private');
		header('Pragma: no-cache');
		header_remove('Expires');
	}

	/**
	 * Whether the request method can change state (anything but GET, HEAD, OPTIONS).
	 */
	protected function isUnsafeMethod(): bool {
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
		return !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
	}

	/**
	 * Send 405 unless the request uses the given method (HEAD is allowed for GET).
	 *
	 * @return bool True when the method is allowed
	 */
	protected function allowMethod(string $method): bool {
		$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
		if ($requestMethod === $method || ($method === 'GET' && $requestMethod === 'HEAD')) return true;
		header("Allow: $method, OPTIONS");
		$this->json(['success' => false, 'message' => 'Method not allowed'], 405);
		return false;
	}

	/**
	 * Custom fields on the user template as JSON-safe values.
	 *
	 * System fields and fields already in getUserData() (pass, roles, email,
	 * language, admin_theme) are left out.
	 */
	protected function getUserFields(User $user): array {
		$skip = ['pass', 'roles', 'email', 'language', 'admin_theme', self::apiKeyField];
		$out  = [];
		foreach ($user->template->fieldgroup as $field) {
			/** @var Field $field */
			if (in_array($field->name, $skip, true) || ($field->flags & Field::flagSystem)) continue;
			$out[$field->name] = $this->formatValue($user->getUnformatted($field->name));
		}
		return $out;
	}

	/**
	 * Convert a field value to a JSON-safe value.
	 */
	protected function formatValue(mixed $value): mixed {
		if ($value === null || is_scalar($value)) return $value;
		if ($value instanceof Pagefile) return ['url' => $value->httpUrl, 'description' => (string) $value->description];
		if ($value instanceof Page) return $value->id ? ['id' => $value->id, 'name' => $value->name, 'title' => (string) $value->getUnformatted('title')] : null;
		if ($value instanceof WireArray) {
			$items = [];
			foreach ($value as $item) $items[] = $this->formatValue($item);
			return $items;
		}
		if (is_array($value)) return array_map([$this, 'formatValue'], $value);
		if ($value instanceof \Stringable) return (string) $value;
		return null;
	}

	/**
	 * Emit a JSON response and halt further output.
	 *
	 * @param array $data   Response payload.
	 * @param int   $status HTTP status code.
	 */
	protected function json(array $data, int $status = 200): void {
		while (ob_get_level()) ob_end_clean();
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	// ─────────────────────────────────────────────────────────────────
	// Module config UI
	// ─────────────────────────────────────────────────────────────────

	public static function getModuleConfigInputfields(array $data): InputfieldWrapper {
		$data    = array_merge(self::getDefaultData(), $data);
		$modules = wire('modules');
		$wrap    = new InputfieldWrapper();

		// ── Cross-domain cookie check ──────────────────────────────

		$sameSite = (string) wire('config')->sessionCookieSameSite;
		if (strtolower($sameSite) !== 'none') {
			$f = $modules->get('InputfieldMarkup');
			$f->label = __('Cross-domain sessions');
			$f->icon  = 'warning';
			$f->value = '<p>' . sprintf(
				__('%s is currently %s. Front-ends on another domain will not receive the session and challenge cookies. Add this to /site/config.php:'),
				'<code>$config->sessionCookieSameSite</code>',
				'<code>' . htmlspecialchars($sameSite ?: 'Lax') . '</code>'
			) . "</p><pre>\$config->sessionCookieSameSite = 'None';</pre>";
			$wrap->add($f);
		}

		// ── API Key Authentication ─────────────────────────────────

		$fs = $modules->get('InputfieldFieldset');
		$fs->label = __('API Key Authentication');

		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'requireApiKey');
		$f->attr('value', 1);
		$f->label       = __('Require API Key');
		$f->description = __('Require a valid Bearer token for all API routes (ApiRouter, JsonApi).');
		$f->notes       = __('Client keys: $config->apiKeys = ["client" => "secret"]; in site/config.php. Personal keys (one per user, acting as that user): edit the user → API key.');
		if ($data['requireApiKey']) $f->attr('checked', 'checked');
		$fs->add($f);

		$wrap->add($fs);

		// ── Login ──────────────────────────────────────────────────

		$f = $modules->get('InputfieldCheckboxes');
		$f->attr('name', 'requireLogin');
		$f->label       = __('Require Login');
		$f->description = __('APIs that return 401 unless the request belongs to a logged-in ProcessWire user. Unchecked APIs are public, and still limited by page and template access.');
		foreach (self::apis as $name => $label) $f->addOption($name, $label);
		$f->attr('value', is_array($data['requireLogin']) ? $data['requireLogin'] : []);
		$wrap->add($f);

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'publicPaths');
		$f->label       = __('Public paths');
		$f->description = __('URL path prefixes that never require a login, even for the APIs checked above. One per line, relative to the site root; a prefix covers everything below it.');
		$f->notes       = __('Example: /api/cms/websites/ (public website API of the Cms module). Require API Key, CSRF and page/template access still apply.');
		$f->value       = (string) ($data['publicPaths'] ?? '');
		$f->rows        = 3;
		$wrap->add($f);

		// ── CORS ───────────────────────────────────────────────────

		$fs = $modules->get('InputfieldFieldset');
		$fs->label       = __('CORS Settings');
		$fs->description = __('Applied to all API endpoints (Auth, ApiRouter, JsonApi).');

		$f = $modules->get('InputfieldTextarea');
		$f->attr('name', 'corsOrigins');
		$f->label       = __('Allowed Origins');
		$f->description = __('One origin per line. Use * to allow all (not recommended in production).');
		$f->notes       = "https://app.example.com\nhttps://admin.example.com";
		$f->value       = $data['corsOrigins'];
		$f->rows        = 5;
		$fs->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'corsMethods');
		$f->label       = __('Allowed Methods');
		$f->description = __('Comma-separated HTTP methods. OPTIONS is always implied.');
		$f->value       = $data['corsMethods'];
		$fs->add($f);

		$f = $modules->get('InputfieldText');
		$f->attr('name', 'corsHeaders');
		$f->label       = __('Allowed Headers');
		$f->description = __('Comma-separated request headers.');
		$f->value       = $data['corsHeaders'];
		$fs->add($f);

		$f = $modules->get('InputfieldCheckbox');
		$f->attr('name', 'corsCredentials');
		$f->attr('value', 1);
		$f->label       = __('Allow Credentials');
		$f->description = __('Sends Access-Control-Allow-Credentials: true. Cannot be combined with wildcard origin.');
		if ($data['corsCredentials']) $f->attr('checked', 'checked');
		$fs->add($f);

		$f = $modules->get('InputfieldInteger');
		$f->attr('name', 'corsMaxAge');
		$f->label       = __('Preflight Max Age (seconds)');
		$f->description = __('How long browsers may cache the preflight response. Set 0 to omit.');
		$f->value       = $data['corsMaxAge'];
		$f->required    = false;
		$fs->add($f);

		$wrap->add($fs);

		return $wrap;
	}
}
