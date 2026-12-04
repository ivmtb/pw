<?php

namespace ProcessWire;

/**
 * Permission mcp-use
 *
 * Needed to connect to the MCP server at /api/mcp/. Which tools a user then sees still
 * depends on each tool's own permission and on template access.
 */
return [
	'title' => 'Use the MCP server (/api/mcp/)',
	'renamedFrom' => 'mcp_use',
];
