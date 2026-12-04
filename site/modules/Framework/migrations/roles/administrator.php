<?php

namespace ProcessWire;

/**
 * Role administrator
 *
 * The project owner on the client's side: everything a superuser can do in the apps and the
 * API, without the ProcessWire admin (only superusers open it, hooks/admin-superusers-only.php).
 * This file only creates the role; Framework::syncAdministrator() gives it every permission and
 * full access to every template and access-controlled field, including those of features
 * added later, except what is withheld (Framework::administratorNever and the "Withhold from
 * administrators" settings). Never give it to AI agent users.
 */
return [
	'page-view',
	'office-use',
];
