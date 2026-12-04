<?php

namespace ProcessWire;

/**
 * Role office-ai-user
 *
 * Lets a person connect their own AI app (Claude, ChatGPT…) to the application's MCP server
 * (mcp-use), through OAuth: the app then acts as that person, with their other roles. Different
 * from office-ai-agent, which marks a dedicated agent user; the mcp log tells OAuth apps apart
 * by name (via=…).
 */
return [
	'mcp-use',
];
