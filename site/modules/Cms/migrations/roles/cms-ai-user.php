<?php

namespace ProcessWire;

/**
 * Role cms-ai-user
 *
 * Lets a person connect their own AI app (Claude, ChatGPT…) to the MCP servers of the websites
 * they edit (cms-mcp-use), through OAuth: the app then acts as that person. What it may change
 * comes from their website roles and Websites field. Different from cms-ai-agent, which marks
 * a dedicated agent user; the mcp log tells OAuth apps apart by name (via=…).
 */
return [
	'cms-mcp-use',
];
