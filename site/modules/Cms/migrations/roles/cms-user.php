<?php

namespace ProcessWire;

/**
 * Role cms-user
 *
 * Lets a person open the CMS app (cms-use). What they can edit comes from website-admin or
 * website-editor and their Websites field. Take it away to cut someone off the CMS without
 * touching anything else. Never give it to AI agent users (they get cms-ai-agent).
 */
return [
	'cms-use',
];
