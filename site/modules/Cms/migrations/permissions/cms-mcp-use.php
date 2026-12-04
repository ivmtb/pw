<?php

namespace ProcessWire;

/**
 * Permission cms-mcp-use
 *
 * Connect to a website's MCP server (POST /api/cms/mcp/{site}/). Separate from mcp-use (the
 * application's system server), so website agents and application agents never share tools.
 * Given by the cms-ai-agent role.
 */
return [
	'title' => 'Use the websites\' MCP servers (AI agents)',
];
