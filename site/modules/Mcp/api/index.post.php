<?php

namespace ProcessWire;

/**
 * MCP server
 *
 * Model Context Protocol over Streamable HTTP (stateless, JSON responses only). Send one
 * JSON-RPC 2.0 message per request: initialize, ping, tools/list or tools/call.
 * Notifications get 202 with no body. Authenticate with a personal API key
 * (Authorization: Bearer pwk_…); the user needs the mcp-use permission.
 */

// site/modules/Mcp/api/index.post.php → POST /api/mcp/
// GET (server-sent event stream) is not offered, so ApiRouter answers it with 405, as the spec allows.

/** @var Mcp $apiModule */
[$status, $response] = $apiModule->handleHttp($body);

if ($response === null) {
	while (ob_get_level()) ob_end_clean();
	http_response_code($status);
	return;
}

$apiRouter->json($response, $status);
