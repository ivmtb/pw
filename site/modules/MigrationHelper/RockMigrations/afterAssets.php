<?php

namespace ProcessWire;

/**
 * MigrationHelper, first pass: create the items of every module's migrations/ folder
 *
 * RockMigrations runs this hook file after it created the items of all RockMigrations/
 * folders, so both kinds exist before any settings are applied.
 */

if (!wire()->modules->isInstalled('MigrationHelper')) return;
wire()->modules->get('MigrationHelper')->migrateAssets();
