<?php

namespace ProcessWire;

/**
 * MigrationHelper, second pass: apply the settings of every module's migrations/ items
 *
 * Runs before RockMigrations applies the settings of RockMigrations/ items and before any
 * afterData.php, so those can rely on migrations/ items being complete.
 */

if (!wire()->modules->isInstalled('MigrationHelper')) return;
wire()->modules->get('MigrationHelper')->migrateData();
