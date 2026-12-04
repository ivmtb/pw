<?php

namespace ProcessWire;

use Abilities\Ability;
use Abilities\AbilityException;
use Abilities\SchemaValidator;
use Mcp\ContentAbilities;
use Mcp\Server;

/**
 * Mcp
 *
 * Remote MCP servers (Model Context Protocol, Streamable HTTP, stateless) for the people and
 * agents who use the finished site: they connect Claude, ChatGPT or another MCP client with a
 * personal API key and read and write content as that user. The module serves the **system**
 * server (POST /api/mcp/: abilities with 'mcp' => true, plus typed content tools for templates
 * that opt in with an "mcp" setting in their migration file) and runs other modules' servers
 * through the same handler (Mcp::handleHttp($message, $server), classes/Server.php): the Cms
 * module serves one per website. A server only lists its own tools.
 *
 *   Mcp.module.php                JSON-RPC handling, tool list, content abilities hook
 *   Mcp.config.php                settings (McpConfig)
 *   migrations/permissions/       mcp-use: needed to connect to the system server (MigrationHelper)
 *   migrations/roles/             office-ai-agent: marks agent users of the system server
 *   classes/Server.php            one MCP server: id, permission, instructions, which tools
 *   api/index.post.php            POST /api/mcp/
 *   classes/ContentAbilities.php  typed content tools per template
 *   classes/RemoteFile.php        safe download of files added by URL
 *
 * Endpoint
 * ─────────────────────────────────────────────────────────────────────
 *   POST /api/mcp/  — JSON-RPC 2.0 (initialize, ping, tools/list, tools/call)
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $serverTitle Name shown in MCP clients
 * @property string $instructions Extra instructions for the model
 * @property int $maxDownloadMb Maximum size of a file added by URL
 *
 * @method array getTools() MCP tool definitions for the current user (hookable)
 * @method array|null serverAt(string $path) The MCP server at a URL path (for OAuth), hookable
 * @method array|null fieldInputSchema(Field $field, Field $context, int $depth) Input schema of a field in content tools; null leaves it out (hookable)
 *
 */
class Mcp extends WireData implements Module, ConfigurableModule {

	/** Permission to connect to the system server, defined in migrations/permissions/ */
	const permission_use = 'mcp-use';

	/** Role marking agent users of the system server (migrations/roles/) */
	const role_agent = 'office-ai-agent';

	/** The server of the current request */
	protected ?Server $server = null;

	/** Protocol versions this server speaks, newest first */
	const protocolVersions = ['2025-11-25', '2025-06-18', '2025-03-26'];

	/** JSON-RPC error codes */
	const parseError = -32700;
	const invalidRequest = -32600;
	const methodNotFound = -32601;
	const invalidParams = -32602;

	/** Protocol version of the current request */
	protected string $protocolVersion = '2025-03-26';

	/** @var array<string, Ability>|null Tool name => ability for the current user */
	protected ?array $toolMap = null;

	protected ?ContentAbilities $content = null;

	public static function getModuleInfo(): array {
		return [
			'title' => 'MCP',
			'version' => 100,
			'summary' => 'MCP server for site users: typed tools to read and write content, from the Abilities registry',
			'author' => 'Ivan Milincic',
			'icon' => 'plug',
			'singular' => true,
			// Autoload: adds content abilities to the Abilities registry (one hook, nothing else)
			'autoload' => true,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations', 'MigrationHelper', 'Auth', 'ApiRouter', 'JsonApi', 'Abilities'],
		];
	}

	public function init(): void {
		// classes/Foo.php → \Mcp\Foo
		$this->wire()->classLoader->addNamespace('Mcp', __DIR__ . '/classes');
		$this->addHookAfter('Abilities::discover', $this, 'addContentAbilities');
	}

	/**
	 * Abilities::discover: add content abilities of templates with an "mcp" setting
	 */
	public function addContentAbilities(HookEvent $event): void {
		$abilities = $event->return;
		foreach ($this->content()->getDefinitions() as $name => $definition) {
			try {
				$abilities[$name] = $this->wire(new Ability($name, $definition, 'Mcp'));
			} catch (\Throwable $e) {
				if ($this->wire()->config->debug) throw $e;
				$this->wire()->log->error('Mcp: ' . $e->getMessage());
			}
		}
		$event->return = $abilities;
	}

	public function content(): ContentAbilities {
		return $this->content ??= $this->wire(new ContentAbilities($this));
	}

	/**
	 * Input schema of a field in content tools (create/update), or null to leave the field out
	 *
	 * Hook after to support custom fieldtypes (JsonApi::fieldKind() kinds).
	 */
	public function ___fieldInputSchema(Field $field, Field $context, int $depth): ?array {
		return $this->content()->fieldSchema($field, $context, $depth);
	}

	// ─────────────────────────────────────────────────────────────────
	// HTTP
	// ─────────────────────────────────────────────────────────────────

	/**
	 * The MCP server at a URL path, for the OAuth module (protected resources, consent screen):
	 * id, title, the permission to connect, and the app that shows the consent screen
	 * ("office" or "cms"). Null when no server is there. Hook after to add servers (Cms:
	 * hooks/mcp-server-at.php for /api/cms/mcp/{site}/).
	 *
	 * @return array{id: string, title: string, permission: string, app: string}|null
	 */
	public function ___serverAt(string $path): ?array {
		$path = '/' . trim(explode('?', $path, 2)[0], '/') . '/';
		$root = rtrim($this->wire()->config->urls->root, '/');
		if ($path !== "$root/api/mcp/") return null;
		$server = $this->systemServer();
		return ['id' => $server->id, 'title' => $server->title, 'permission' => $server->permission, 'app' => 'office'];
	}

	/**
	 * The system server: the application's tools (abilities without an mcp "server", content
	 * tools), for users with mcp-use
	 */
	public function systemServer(): Server {
		$config = $this->wire()->config;
		return new Server(
			'system',
			self::permission_use,
			trim((string) $this->get('serverTitle')) ?: $config->httpHost,
			fn() => $this->getInstructions(),
			fn(Ability $ability) => Server::of($ability) === 'system',
		);
	}

	/** The server of the current request (the system server outside a request) */
	public function server(): Server {
		return $this->server ??= $this->systemServer();
	}

	/**
	 * Handle one POST to an MCP endpoint (after Auth): /api/mcp/ (system) or another module's
	 *
	 * @param mixed $message Decoded JSON body
	 * @param Server|null $server The server to answer as; null: the system server
	 * @return array{0: int, 1: array|null} HTTP status and JSON body (null: no body)
	 */
	public function handleHttp(mixed $message, ?Server $server = null): array {
		$this->server = $server ?? $this->systemServer();
		$this->toolMap = null;
		$user = $this->wire()->user;
		if (!$user->isLoggedin()) {
			// Auth's header: the OAuth module adds resource_metadata, so clients find the login flow
			/** @var Auth $auth */
			$auth = $this->wire()->modules->get('Auth');
			header('WWW-Authenticate: ' . $auth->wwwAuthenticate(''));
			return [401, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => self::invalidRequest, 'message' => 'Authentication required: send Authorization: Bearer <your API key>']]];
		}
		if (!$user->hasPermission($this->server->permission)) {
			return [403, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => self::invalidRequest, 'message' => 'Your account may not use this MCP server']]];
		}

		$header = (string) ($_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? '');
		if ($header !== '') {
			if (!in_array($header, self::protocolVersions, true)) {
				return [400, ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => self::invalidRequest, 'message' => "Unsupported MCP-Protocol-Version $header"]]];
			}
			$this->protocolVersion = $header;
		}

		if (!is_array($message) || array_is_list($message)) {
			return [400, $this->rpcError(null, self::invalidRequest, 'Expected one JSON-RPC message (batches are not supported)')];
		}
		// Notifications and responses from the client: accepted, nothing to return
		if (!array_key_exists('id', $message) || !isset($message['method'])) return [202, null];

		return [200, $this->handle($message)];
	}

	/**
	 * Handle one JSON-RPC request and return the response
	 */
	public function handle(array $message): array {
		$id = $message['id'];
		if (($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null) || !(is_int($id) || is_string($id))) {
			return $this->rpcError(is_int($id) || is_string($id) ? $id : null, self::invalidRequest, 'Invalid JSON-RPC request');
		}
		$params = $message['params'] ?? [];
		if (!is_array($params)) return $this->rpcError($id, self::invalidParams, 'params must be an object');

		return match ($message['method']) {
			'initialize' => $this->rpcResult($id, $this->initialize($params)),
			'ping'       => $this->rpcResult($id, new \stdClass()),
			'tools/list' => $this->rpcResult($id, ['tools' => $this->getTools()]),
			'tools/call' => $this->callTool($id, $params),
			default      => $this->rpcError($id, self::methodNotFound, "Method not found: {$message['method']}"),
		};
	}

	// ─────────────────────────────────────────────────────────────────
	// MCP methods
	// ─────────────────────────────────────────────────────────────────

	protected function initialize(array $params): array {
		$requested = (string) ($params['protocolVersion'] ?? '');
		$this->protocolVersion = in_array($requested, self::protocolVersions, true) ? $requested : self::protocolVersions[0];

		$config = $this->wire()->config;
		$server = $this->server();
		return [
			'protocolVersion' => $this->protocolVersion,
			'capabilities'    => ['tools' => ['listChanged' => false]],
			'serverInfo'      => array_filter([
				'name'    => 'processwire-' . preg_replace('/[^a-z0-9.-]+/', '-', strtolower($config->httpHost . ($server->id === 'system' ? '' : '-' . $server->id))),
				'title'   => $server->title,
				'version' => (string) self::getModuleInfo()['version'],
			]),
			'instructions'    => ($server->instructions)(),
		];
	}

	/**
	 * Instructions of the system server: who the user is, what content exists, plus the
	 * configured text
	 */
	public function getInstructions(): string {
		$user  = $this->wire()->user;
		$lines = ["You are connected to the content of {$this->wire()->config->httpHost} as user \"$user->name\". Every tool runs with this user's permissions."];
		$types = [];
		foreach ($this->content()->getTemplates() as $name => $ops) {
			$template = $this->wire()->templates->get($name);
			$types[] = '- ' . $template->getLabel() . ' (' . implode(', ', $ops) . ')' . (($d = trim((string) $template->get('mcpDescription'))) ? ": $d" : '');
		}
		if ($types) $lines[] = "Content types:\n" . implode("\n", $types);
		$lines[] = 'Before changing a page, look it up with the matching find_ or get_ tool to get its ID and current values. New pages are saved as unpublished drafts unless you set "published": true. Ask the user before trashing pages or publishing.';
		$extra = trim((string) $this->get('instructions'));
		if ($extra !== '') $lines[] = $extra;
		return implode("\n\n", $lines);
	}

	/**
	 * MCP tool definitions for the current user
	 */
	public function ___getTools(): array {
		$tools = [];
		foreach ($this->getToolMap() as $toolName => $ability) {
			$tool = [
				'name'        => $toolName,
				'title'       => (string) ($ability->mcp['title'] ?? $ability->label),
				'description' => $ability->description,
				'inputSchema' => SchemaValidator::toJson($ability->inputSchema),
			];
			if (($ability->outputSchema['type'] ?? null) === 'object') {
				$tool['outputSchema'] = SchemaValidator::toJson($ability->outputSchema);
			}
			$annotations = ['title' => $tool['title']];
			foreach ($ability->annotations as $key => $value) $annotations[$key . 'Hint'] = $value;
			$tool['annotations'] = $annotations;

			if ($this->protocolVersion < '2025-06-18') unset($tool['title'], $tool['outputSchema']);
			$tools[] = $tool;
		}
		return $tools;
	}

	protected function callTool(int|string $id, array $params): array {
		$name = $params['name'] ?? null;
		$args = $params['arguments'] ?? [];
		if (!is_string($name)) return $this->rpcError($id, self::invalidParams, 'params.name is required');
		if (!is_array($args) || ($args !== [] && array_is_list($args))) return $this->rpcError($id, self::invalidParams, 'params.arguments must be an object');

		$ability = $this->getToolMap()[$name] ?? null;
		if (!$ability) return $this->rpcError($id, self::invalidParams, "Unknown tool: $name");

		/** @var Abilities $abilities */
		$abilities = $this->wire()->modules->get('Abilities');
		try {
			$result = $abilities->run($ability, $args, 'mcp');
			$this->logCall($name, 'ok', $args);
		} catch (AbilityException $e) {
			$this->logCall($name, "error {$e->getCode()} {$e->getMessage()}", $args);
			// Tool errors go back to the model (isError), so it can fix its input and retry
			return $this->rpcResult($id, [
				'content' => [['type' => 'text', 'text' => $this->encode($e->toArray())]],
				'isError' => true,
			]);
		}

		$data = json_decode($this->encode($result), true);
		$out  = ['content' => [['type' => 'text', 'text' => $this->encode($result)]]];
		if ($this->protocolVersion >= '2025-06-18' && is_array($data) && ($data === [] || !array_is_list($data))) {
			$out['structuredContent'] = (object) $data;
		}
		return $this->rpcResult($id, $out);
	}

	/**
	 * Tool name => ability, for abilities with 'mcp' that belong to the current server and that
	 * the current user may run
	 *
	 * Tool name: the ability's mcp['name'], or its name with "/" replaced by "_".
	 * Names must match [A-Za-z0-9_-]{1,64}; duplicates and invalid names are skipped and logged.
	 *
	 * @return array<string, Ability>
	 */
	public function getToolMap(): array {
		if ($this->toolMap !== null) return $this->toolMap;
		/** @var Abilities $abilities */
		$abilities = $this->wire()->modules->get('Abilities');
		$this->toolMap = [];
		$includes = $this->server()->includes;
		foreach ($abilities->getAllowed(null, ['mcp' => true]) as $ability) {
			if (!$includes($ability)) continue;
			$tool = (string) ($ability->mcp['name'] ?? str_replace('/', '_', $ability->name));
			if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $tool) || isset($this->toolMap[$tool])) {
				$this->wire()->log->error("Mcp: skipped ability $ability->name: tool name '$tool' is invalid or already used");
				continue;
			}
			$this->toolMap[$tool] = $ability;
		}
		return $this->toolMap;
	}

	/**
	 * One line per tool call in the "mcp" log: server, tool, outcome and the page it names
	 * (Setup → Logs → mcp; the log's user column is the user, agents carry an *-ai-agent role)
	 */
	protected function logCall(string $tool, string $outcome, array $args): void {
		$target = [];
		foreach (['id', 'page', 'item', 'collection', 'menu', 'template'] as $key) {
			if (isset($args[$key]) && is_scalar($args[$key])) $target[] = "$key=" . mb_substr((string) $args[$key], 0, 80);
		}
		// OAuth clients: which app made the call ("oauth:Claude")
		$client = (string) $this->wire()->modules->get('Auth')->getApiClient();
		if (str_starts_with($client, 'oauth:')) $target[] = 'via=' . substr($client, 6);
		$this->wire()->log->save('mcp', trim("{$this->server()->id} $tool $outcome " . implode(' ', $target)));
	}

	// ─────────────────────────────────────────────────────────────────
	// JSON-RPC helpers
	// ─────────────────────────────────────────────────────────────────

	protected function rpcResult(int|string $id, mixed $result): array {
		return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
	}

	protected function rpcError(int|string|null $id, int $code, string $message): array {
		return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
	}

	protected function encode(mixed $data): string {
		return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
	}
}
