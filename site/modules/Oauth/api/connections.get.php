<?php

namespace ProcessWire;

/**
 * List connected apps
 *
 * The current user's apps connected through OAuth (login required): app, MCP server, when
 * connected and last used. Superusers get everyone's with ?all=1.
 */

// site/modules/Oauth/api/connections.get.php → GET /api/oauth/connections/

$apiRouter->requireLogin();
/** @var Oauth $apiModule */
return ['items' => $apiModule->connections($input->get('all') === '1')];
