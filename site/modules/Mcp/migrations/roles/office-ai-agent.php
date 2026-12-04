<?php

namespace ProcessWire;

/**
 * Role office-ai-agent
 *
 * Marks a user as an AI agent of the application (the system MCP server, POST /api/mcp/) and
 * lets it connect (mcp-use). What the agent may do comes from the project's other roles on
 * the same user (sales, accounting…). Give agents their own users, never a person's. Its
 * calls are in the "mcp" log.
 */
return [
	'mcp-use',
];
