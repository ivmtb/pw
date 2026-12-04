<?php

namespace ProcessWire;

/**
 * Role cms-ai-agent
 *
 * Marks a user as an AI agent for websites and lets it connect to the websites' MCP servers
 * (cms-mcp-use). What it may edit comes from website-editor (or website-admin) on the same
 * user and its Websites field: an Acme agent is a dedicated user with website-editor,
 * cms-ai-agent and only Acme ticked. Never give it to a person. Its calls are in the "mcp" log.
 */
return [
	'cms-mcp-use',
];
