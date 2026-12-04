<?php

namespace ProcessWire;

/**
 * Cms config migration hook: runs before the module's fields, templates and roles exist
 *
 * Notes whether the cms-user role is new in this migration, so afterData.php hands it to
 * existing website editors exactly once (the migration that introduces it).
 */

wire()->config->set('cmsUserRoleIsNew', !wire()->roles->get('cms-user')->id);
