<?php

namespace Mcp;

use Abilities\Ability;

/**
 * One MCP server served by the Mcp module's JSON-RPC handler (Mcp::handleHttp())
 *
 * The system server (POST /api/mcp/) serves the application's tools; other modules serve
 * their own tool sets on their own endpoints (the Cms module: one server per website at
 * POST /api/cms/mcp/{site}/). Each server decides who may connect (a permission) and which
 * abilities are its tools, so agents of one server never see the tools of another.
 *
 * An ability belongs to a server through its "mcp" option: 'mcp' => ['server' => 'cms'].
 * Without it, it belongs to the system server.
 *
 * Copyright 2026 by Ivan Milincic
 *
 */
class Server {

	/**
	 * @param string $id Identifies the server in logs and serverInfo: "system", "cms:acme"
	 * @param string $permission Needed to connect (403 without it)
	 * @param string $title Shown in MCP clients (serverInfo.title)
	 * @param \Closure(): string $instructions Instructions for the model (initialize)
	 * @param \Closure(Ability): bool $includes Whether an MCP ability is a tool of this server
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $permission,
		public readonly string $title,
		public readonly \Closure $instructions,
		public readonly \Closure $includes,
	) {}

	/** The server an ability belongs to: its mcp['server'], or "system" */
	public static function of(Ability $ability): string {
		$server = is_array($ability->mcp) ? ($ability->mcp['server'] ?? 'system') : 'system';
		return is_string($server) && $server !== '' ? $server : 'system';
	}
}
