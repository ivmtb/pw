<?php

namespace ProcessWire;

/**
 * Runs after all fields, templates, roles and permissions have their settings
 *
 * Installs the Framework module, which owns P3's own schema in its migrations/ folder (home
 * page settings, shared fields such as summary, user profile fields) and imports the code
 * translations (site/languages/{name}.csv). Installing it runs those migrations; later runs
 * include them automatically.
 *
 * site/RockMigrations/ is for the project's own schema (and its languages, beforeAssets.php).
 */

rockmigrations()->installModule('Framework');
