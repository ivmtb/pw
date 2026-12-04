<?php

namespace ProcessWire;

/**
 * A website's MCP server
 *
 * Model Context Protocol over Streamable HTTP (stateless, JSON responses only), like the
 * system server at /api/mcp/ but with this website's tools only: its pages, collection items
 * and menus. Authenticate with the personal API key of an agent user (Authorization: Bearer
 * pwk_…) with cms-mcp-use (role cms-ai-agent) and website-editor or website-admin for this
 * website. Unknown websites, and websites the user can't manage, are 404.
 */

// site/modules/Cms/api/mcp/[site].post.php → POST /api/cms/mcp/{site}/

/** @var Cms $apiModule */
/** @var Mcp|null $mcp */
$mcp = $modules->isInstalled('Mcp') ? $modules->get('Mcp') : null;
if (!$mcp) throw new ApiRouterException('The MCP module is not installed', 404);

$website = $user->isLoggedin() ? $apiModule->websitesFor()->get('name=' . $sanitizer->pageName($params['site'])) : null;
if ($user->isLoggedin() && (!$website || !$website->id)) throw new ApiRouterException('Website not found', 404);

// Not logged in: the handler answers 401 with WWW-Authenticate
[$status, $response] = $mcp->handleHttp($body, $website && $website->id ? $apiModule->mcpServer($website) : null);

if ($response === null) {
	while (ob_get_level()) ob_end_clean();
	http_response_code($status);
	return;
}

$apiRouter->json($response, $status);
