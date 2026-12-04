<?php

namespace ProcessWire;

/**
 * Revoke a token
 *
 * OAuth token revocation (RFC 7009, form data): token = an access or refresh token. The
 * connection stops working. Unknown tokens are accepted silently, as the RFC requires.
 */

// site/modules/Oauth/api/revoke.form.php → POST /api/oauth/revoke/

/** @var Oauth $apiModule */
$apiModule->revoke((string) ($body['token'] ?? ''));
return ['revoked' => true];
