<?php

/**
 * Export an existing field, template, role or permission as a RockMigrations config migration file
 *
 * Usage (from the ProcessWire root, inside DDEV):
 *   ddev exec php .agents/skills/processwire-migrations/scripts/export.php field summary
 *   ddev exec php .agents/skills/processwire-migrations/scripts/export.php template basic-page --write
 *   ddev exec php .agents/skills/processwire-migrations/scripts/export.php role shop-editor --write=site/modules/Shop/migrations
 *
 * Prints the file to stdout. --write saves it to site/RockMigrations/{type}s/{name}.php (or to
 * the given folder: a module's migrations/ (file name = name) or RockMigrations/ (prefix removed)) and never overwrites an existing file. Only settings that
 * differ from a new item's defaults are exported. Template access is not exported as settings;
 * it is printed as $rm->setTemplateAccess() lines to put in afterData.php.
 *
 * Read-only: changes nothing in the database.
 */

namespace ProcessWire;

[$script, $type, $name] = array_pad($argv, 3, null);
$write = null;
foreach (array_slice($argv, 3) as $arg) {
	if ($arg === '--write') $write = 'site/RockMigrations';
	elseif (str_starts_with($arg, '--write=')) $write = rtrim(substr($arg, 8), '/');
}
$types = ['field' => 'fields', 'template' => 'templates', 'role' => 'roles', 'permission' => 'permissions'];
if (!isset($types[$type]) || !$name) {
	fwrite(STDERR, "Usage: php export.php field|template|role|permission <name> [--write[=path/to/migrations]]\n");
	exit(1);
}

$root = dirname(__DIR__, 4);
chdir($root);
include $root . '/index.php';
/** @var ProcessWire $wire */

/** Settings of $data that differ from $defaults, without ids and runtime keys */
function diffSettings(array $data, array $defaults, array $skip): array {
	$out = [];
	foreach ($data as $key => $value) {
		if (in_array($key, $skip, true) || str_starts_with($key, '_')) continue;
		if (array_key_exists($key, $defaults) && $defaults[$key] == $value) continue;
		if (!array_key_exists($key, $defaults) && ($value === '' || $value === [] || $value === null || $value === 0)) continue;
		$out[$key] = $value;
	}
	return $out;
}

/** PHP short-array export with tabs */
function exportValue(mixed $value, int $depth = 1): string {
	if (!is_array($value)) return var_export($value, true);
	if (!$value) return '[]';
	$tabs = str_repeat("\t", $depth);
	$list = array_is_list($value);
	$out = "[\n";
	foreach ($value as $k => $v) {
		$out .= $tabs . ($list ? '' : var_export($k, true) . ' => ') . exportValue($v, $depth + 1) . ",\n";
	}
	return $out . str_repeat("\t", $depth - 1) . ']';
}

$label = ucfirst($type);
$notes = [];
$access = [];

switch ($type) {
	case 'field':
		$field = $wire->fields->get($name);
		if (!$field) { fwrite(STDERR, "Field '$name' not found\n"); exit(1); }
		$data = $field->getExportData();
		$new = new Field();
		$wire->wire($new);
		$new->name = 'zz_export_defaults'; // never saved, only used to read the type's defaults
		$new->type = $field->type;
		$defaults = $new->getExportData();
		$skip = ['id', 'name', 'type', 'flags', 'tags', 'rockmigrations', 'fileSchema'];
		$config = ['type' => lcfirst(preg_replace('/^Fieldtype/', '', $field->type->className()))]
			+ diffSettings($data, $defaults, $skip);
		if ($field->flags & Field::flagSystem) $notes[] = 'System field: only settings are migrated, it is never created or deleted.';
		break;

	case 'template':
		$template = $wire->templates->get($name);
		if (!$template) { fwrite(STDERR, "Template '$name' not found\n"); exit(1); }
		$data = $template->getExportData();
		$new = new Template();
		$wire->wire($new);
		$defaults = $new->getExportData();
		$accessKeys = ['useRoles', 'roles', 'editRoles', 'addRoles', 'createRoles', 'rolesPermissions'];
		$skip = array_merge(['id', 'name', 'fieldgroups_id', 'fieldgroupFields', 'fieldgroupContexts', 'flags', 'tags', 'ns', 'compile'], $accessKeys);
		$fields = [];
		$contexts = $data['fieldgroupContexts'] ?? [];
		foreach ($data['fieldgroupFields'] as $fieldName) {
			if (!empty($contexts[$fieldName])) $fields[$fieldName] = $contexts[$fieldName];
			else $fields[] = $fieldName;
		}
		$config = ['fields' => $fields] + diffSettings($data, $defaults, $skip);
		if ($template->useRoles) {
			$perms = ['view' => $template->roles, 'edit' => $data['editRoles'] ?? [], 'create' => $data['createRoles'] ?? [], 'add' => $data['addRoles'] ?? []];
			$byRole = [];
			foreach ($perms as $perm => $roles) {
				foreach ($roles as $role) {
					$role = is_object($role) ? $role->name : (string) $role;
					if ($role === 'superuser') continue;
					$byRole[$role][] = $perm;
				}
			}
			foreach ($byRole as $role => $list) {
				$access[] = "\$rm->setTemplateAccess('$name', '$role', '" . implode(', ', $list) . "');";
			}
		}
		if ($template->flags & Template::flagSystem) $notes[] = 'System template: only settings are migrated.';
		break;

	case 'role':
		$role = $wire->roles->get($name);
		if (!$role->id) { fwrite(STDERR, "Role '$name' not found\n"); exit(1); }
		$config = array_values($role->permissions->explode('name'));
		break;

	case 'permission':
		$permission = $wire->permissions->get($name);
		if (!$permission->id) { fwrite(STDERR, "Permission '$name' not found\n"); exit(1); }
		$config = (string) $permission->title;
		break;
}

$doc = " * $label: $name\n *\n * Exported from the database. Review it: remove settings you don't want to manage here.\n";
foreach ($notes as $note) $doc .= " * $note\n";
$file = "<?php\n\nnamespace ProcessWire;\n\n/**\n$doc */\nreturn " . exportValue($config) . ";\n";

echo $file;
if ($access) {
	echo "\n// Template access → add to afterData.php (rm = rockmigrations()):\n// " . implode("\n// ", $access) . "\n";
}

if ($write !== null) {
	// in a module folder RockMigrations adds the "{module}_" prefix itself, so the file name is unprefixed
	$fileName = $name;
	if (preg_match('#site/modules/([^/]+)/RockMigrations$#', $write, $m)) {
		$prefix = strtolower($m[1]) . '_';
		if (!str_starts_with($name, $prefix)) {
			fwrite(STDERR, "\nNot written: '$name' does not start with '$prefix', the prefix RockMigrations adds in {$m[1]}\n");
			exit(1);
		}
		$fileName = substr($name, strlen($prefix));
	}
	$relative = "$write/{$types[$type]}/$fileName.php";
	$dir = $root . '/' . $write . '/' . $types[$type];
	if (is_file("$dir/$fileName.php")) {
		fwrite(STDERR, "\nNot written: $relative already exists\n");
		exit(1);
	}
	if (!is_dir($dir)) mkdir($dir, 0755, true);
	file_put_contents("$dir/$fileName.php", $file);
	fwrite(STDERR, "\nWritten: $relative\n");
}
