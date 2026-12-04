<?php

namespace ProcessWire;

/**
 * Disconnect an app
 *
 * Revokes a connection of the current user (superusers: anyone's). The app must be approved
 * again to connect.
 */

// site/modules/Oauth/api/connections/[id].delete.php → DELETE /api/oauth/connections/{id}/

$apiRouter->requireLogin();
/** @var Oauth $apiModule */
if (!$apiModule->disconnect((int) $params['id'])) throw new ApiRouterException('Connection not found', 404);
return ['disconnected' => true];
