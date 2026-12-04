#!/usr/bin/env bash
# Create a new site module with the Blueprint structure (site/modules/Blueprint/AGENTS.md).
#
# Usage: new-module.sh <ModuleName> ["One-line summary"]
#
# Writes site/modules/<ModuleName>/ with the module class, an empty migrations/ folder
# (MigrationHelper: file name = item name, no prefix), and AGENTS.md / README.md stubs. Add api/, abilities/,
# hooks/, classes/ and <ModuleName>.config.php when the module needs them (see the
# processwire-blueprint skill). Does not install the module. Run from the ProcessWire root.

set -euo pipefail

NAME="${1:?Usage: new-module.sh <ModuleName> [\"One-line summary\"]}"
SUMMARY="${2:-TODO: one-line summary}"

if [[ ! -f index.php || ! -d site/modules ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ ! "$NAME" =~ ^[A-Z][A-Za-z0-9]+$ ]]; then echo "Module name must be PascalCase letters/digits, e.g. ProjectTracking." >&2; exit 2; fi
DIR="site/modules/$NAME"
if [[ -e "$DIR" ]]; then echo "$DIR already exists." >&2; exit 1; fi

# ProjectTracking → project-tracking (URL and ability/hook namespace)
KEBAB=$(echo "$NAME" | sed -E 's/([a-z0-9])([A-Z])/\1-\2/g; s/([A-Z]+)([A-Z][a-z])/\1-\2/g' | tr 'A-Z' 'a-z')
YEAR=$(date +%Y)
AUTHOR=$(sed -n 's/^ \* @author //p' site/modules/Blueprint/Blueprint.module.php | head -1)
AUTHOR="${AUTHOR:-TODO: author}"
SUMMARY_PHP=${SUMMARY//\'/\\\'}

mkdir -p "$DIR/migrations"

cat > "$DIR/$NAME.module.php" <<EOF
<?php

namespace ProcessWire;

/**
 * $NAME
 *
 * $SUMMARY
 *
 *   $NAME.module.php   module class (this file)
 *   migrations/        schema: fields, templates, roles, permissions (+ hook files)
 *
 * Copyright $YEAR by $AUTHOR
 *
 * @author $AUTHOR
 *
 */
class $NAME extends WireData implements Module {

	// Schema names used in code, defined in migrations/: const template_item = 'my_item';

	public static function getModuleInfo(): array {
		return [
			'title' => '$NAME',
			'version' => 100,
			'summary' => '$SUMMARY_PHP',
			'author' => '$AUTHOR',
			'icon' => 'cube',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2', 'RockMigrations', 'MigrationHelper'],
		];
	}

	public function init(): void {
		// classes/Foo.php → \\$NAME\\Foo
		\$this->wire()->classLoader->addNamespace('$NAME', __DIR__ . '/classes');
	}
}
EOF

cat > "$DIR/AGENTS.md" <<EOF
# $NAME

$SUMMARY

Structure and rules: \`site/modules/Blueprint/AGENTS.md\`.

## Schema

Files in \`migrations/\`, file name = name (no prefix). Constants: \`$NAME::field_…\`, \`$NAME::template_…\`.

| Item | Name | Notes |
|---|---|---|

## Endpoints

\`api/\` → \`/api/$KEBAB/…\`, documented at \`/api/openapi/ui/\`.

## Abilities and hooks

\`abilities/{name}.php\` → \`$KEBAB/{name}\`, \`hooks/{name}.php\` → \`$KEBAB/{name}\`.
EOF

cat > "$DIR/README.md" <<EOF
# $NAME

$SUMMARY

## Install

Modules → Refresh, then install **$NAME**. Its fields, templates, roles and permissions are
created from \`migrations/\` (RockMigrations + MigrationHelper).

## Settings

None.
EOF

echo "Created $DIR (API/ability/hook namespace: $KEBAB)"
find "$DIR" | sort
