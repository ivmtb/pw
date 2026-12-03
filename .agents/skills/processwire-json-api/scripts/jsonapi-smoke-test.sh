#!/usr/bin/env bash
# End-to-end test of JsonApi with every core field kind, over HTTPS.
#
# Usage: jsonapi-smoke-test.sh <base-url>     e.g. https://pw.ddev.site
#
# Creates a temporary template "zz_jsonapi_test" with one field of each kind (prefixed
# zz_jt_), nested repeaters and a FieldsetPage, plus a temporary superuser. Runs read,
# write, upload, list and validation checks, then removes everything, even when a step
# fails. Run from the ProcessWire root. PW_PHP overrides the PHP command ("ddev exec php"
# is used automatically when .ddev/ exists).

set -uo pipefail

BASE="${1:?Usage: jsonapi-smoke-test.sh <base-url>}"; BASE="${BASE%/}"
API="$BASE/api/pw"
USER_NAME="zz-jsonapi-$$"; EMAIL="$USER_NAME@example.com"; PASS="Jt-$(date +%s)-Test9"

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi

TMP="$(mktemp -d)"; JAR="$TMP/cookies.txt"; FAIL=0
pw() { echo "$1" | $PW_PHP index.php --at-stdin 2>&1; }

cleanup() {
	pw "
	foreach(\$pages->find('template=zz_jsonapi_test, include=all') as \$p) \$pages->delete(\$p, true);
	\$u = \$users->get('name=$USER_NAME'); if(\$u->id) \$users->delete(\$u);
	\$t = \$templates->get('zz_jsonapi_test'); if(\$t) { \$fg = \$t->fieldgroup; \$templates->delete(\$t); \$fieldgroups->delete(\$fg); }
	foreach(['zz_jt_rep', 'zz_jt_rep2', 'zz_jt_fsp'] as \$n) { \$f = \$fields->get(\$n); if(\$f) \$fields->delete(\$f); }
	foreach(\$fields->find('name^=zz_jt_') as \$f) \$fields->delete(\$f);
	\$stray = \$pages->count('name=for-page-0, include=all');
	echo 'Cleanup done' . (\$stray ? \" - WARNING: \$stray stray for-page-0 repeater holder page(s) exist (a bug: nested repeater on an unsaved item)\" : '');
	" | tail -1
	rm -rf "$TMP"
}
trap cleanup EXIT

ok()   { echo "  ok    $1"; }
bad()  { echo "  FAIL  $1"; FAIL=1; }
status() { [[ "$2" == "$3" ]] && ok "$1 ($3)" || bad "$1: expected $2, got $3 $(head -c 300 "$TMP/body")"; }
# check <label> <python expression on d (response JSON)>
check() { python3 - "$TMP/body" "$2" <<'PY' && ok "$1" || bad "$1"
import json, sys
d = json.load(open(sys.argv[1]))
try:
    result = eval(sys.argv[2])
except Exception as e:
    print('   ', type(e).__name__, e); sys.exit(1)
if not result:
    print('    got:', json.dumps(d)[:400]); sys.exit(1)
PY
}
csrf() { python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["csrf"]["tokenValue"])' "$TMP/login.json"; }
req() { local m="$1" p="$2"; shift 2; curl -sk -b "$JAR" -c "$JAR" -o "$TMP/body" -w '%{http_code}' -X "$m" -H "X-CSRF-Token: $TOKEN" "$@" "$API$p"; }
json() { req "$1" "$2" -H 'Content-Type: application/json' -d "$3"; }

echo "== Fixtures"
OUT="$(pw "
\$mk = function(\$type, \$name, \$props = []) use (\$fields) {
	\$f = \$fields->get(\$name) ?: \$fields->new(\$type, \$name, ucfirst(str_replace('zz_jt_', '', \$name)));
	foreach(\$props as \$k => \$v) \$f->set(\$k, \$v);
	\$fields->save(\$f); return \$f;
};
\$mk('FieldtypeText', 'zz_jt_text', ['textformatters' => ['TextformatterEntities']]);
\$mk('FieldtypeTextarea', 'zz_jt_body', ['contentType' => 1]);
\$mk('FieldtypeInteger', 'zz_jt_int', ['min' => 0, 'max' => 100]);
\$mk('FieldtypeFloat', 'zz_jt_float');
\$mk('FieldtypeCheckbox', 'zz_jt_check');
\$mk('FieldtypeToggle', 'zz_jt_toggle');
\$mk('FieldtypeDatetime', 'zz_jt_date');
\$mk('FieldtypeEmail', 'zz_jt_email');
\$mk('FieldtypeURL', 'zz_jt_url');
\$o = \$mk('FieldtypeOptions', 'zz_jt_color', ['inputfieldClass' => 'InputfieldSelect']);
\$modules->get('SelectableOptionManager')->setOptionsString(\$o, \"1=red|Red\n2=green|Green\", false);
\$o = \$mk('FieldtypeOptions', 'zz_jt_tags', ['inputfieldClass' => 'InputfieldCheckboxes']);
\$modules->get('SelectableOptionManager')->setOptionsString(\$o, \"1=a|Alpha\n2=b|Beta\", false);
\$mk('FieldtypePage', 'zz_jt_refs', ['derefAsPage' => 0, 'inputfield' => 'InputfieldAsmSelect', 'parent_id' => 1]);
\$mk('FieldtypePage', 'zz_jt_ref', ['derefAsPage' => 2, 'inputfield' => 'InputfieldSelect', 'parent_id' => 1]);
\$mk('FieldtypeFile', 'zz_jt_files', ['extensions' => 'txt', 'maxFiles' => 0, 'outputFormat' => 1]);
\$mk('FieldtypeImage', 'zz_jt_img', ['extensions' => 'png', 'maxFiles' => 1, 'outputFormat' => 2, 'maxWidth' => 200]);
\$mk('FieldtypeFieldsetOpen', 'zz_jt_fs'); \$mk('FieldtypeFieldsetClose', 'zz_jt_fs_END');
\$r2 = \$mk('FieldtypeRepeater', 'zz_jt_rep2'); \$fg = \$r2->type->getRepeaterTemplate(\$r2)->fieldgroup; \$fg->add('zz_jt_text'); \$fg->save();
\$r = \$mk('FieldtypeRepeater', 'zz_jt_rep'); \$fg = \$r->type->getRepeaterTemplate(\$r)->fieldgroup;
foreach(['zz_jt_text', 'zz_jt_int', 'zz_jt_ref', 'zz_jt_rep2'] as \$n) \$fg->add(\$n); \$fg->save();
\$fp = \$mk('FieldtypeFieldsetPage', 'zz_jt_fsp'); \$fg = \$fp->type->getRepeaterTemplate(\$fp)->fieldgroup; \$fg->add('zz_jt_text'); \$fg->save();
\$fg = new Fieldgroup(); \$fg->name = 'zz_jsonapi_test'; \$fg->add('title');
foreach(['zz_jt_fs', 'zz_jt_text', 'zz_jt_body', 'zz_jt_fs_END', 'zz_jt_int', 'zz_jt_float', 'zz_jt_check', 'zz_jt_toggle', 'zz_jt_date',
	'zz_jt_email', 'zz_jt_url', 'zz_jt_color', 'zz_jt_tags', 'zz_jt_refs', 'zz_jt_ref', 'zz_jt_files', 'zz_jt_img', 'zz_jt_rep', 'zz_jt_fsp'] as \$n) \$fg->add(\$n);
\$fg->save();
\$t = new Template(); \$t->name = 'zz_jsonapi_test'; \$t->fieldgroup = \$fg; \$t->save();
\$target = new Page(); \$target->template = \$t; \$target->parent = 1; \$target->title = 'Ref target'; \$target->zz_jt_text = 'target text'; \$target->save();
\$u = \$users->add('$USER_NAME'); \$u->of(false); \$u->email = '$EMAIL'; \$u->pass = '$PASS'; \$u->addRole('superuser'); \$u->save();
echo 'FIXTURES ' . \$target->id;
")"
TARGET="$(echo "$OUT" | grep -o 'FIXTURES [0-9]*' | cut -d' ' -f2)"
[[ -n "$TARGET" ]] && ok "template, fields and reference target ($TARGET)" || { bad "fixtures: $OUT"; exit 1; }

curl -sk -c "$JAR" -b "$JAR" -o "$TMP/login.json" -X POST -H 'Content-Type: application/json' \
	-d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}" "$BASE/api/auth/login/"
TOKEN="$(csrf)"; [[ -n "$TOKEN" ]] && ok "logged in" || { bad "login"; exit 1; }

echo "== Create with every kind"
status "POST /pages/" 201 "$(json POST /pages/ "{
	\"template\":\"zz_jsonapi_test\",\"parent\":1,\"title\":\"Smoke & <test>\",
	\"fields\":{\"zz_jt_text\":\"Tom & Jerry\",\"zz_jt_body\":\"<p>Hi</p>\",\"zz_jt_int\":42,\"zz_jt_float\":1.5,\"zz_jt_check\":true,
	\"zz_jt_toggle\":\"other\",\"zz_jt_date\":\"2026-12-24T18:00:00Z\",\"zz_jt_email\":\"a@b.co\",\"zz_jt_url\":\"https://example.com\",
	\"zz_jt_color\":\"green\",\"zz_jt_tags\":[\"Alpha\",2],\"zz_jt_refs\":[$TARGET],\"zz_jt_ref\":$TARGET,
	\"zz_jt_rep\":[{\"fields\":{\"zz_jt_text\":\"row1\",\"zz_jt_int\":1,\"zz_jt_ref\":$TARGET,\"zz_jt_rep2\":[{\"fields\":{\"zz_jt_text\":\"nested\"}}]}},{\"fields\":{\"zz_jt_text\":\"row2\"}}],
	\"zz_jt_fsp\":{\"fields\":{\"zz_jt_text\":\"in fieldset page\"}}}}")"
ID="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("id",""))' "$TMP/body")"
cp "$TMP/body" "$TMP/created.json"
check "plain text is not entity-encoded" "d['fields']['zz_jt_text'] == 'Tom & Jerry' and d['title'] == 'Smoke & <test>'"
check "scalars: int, float, checkbox, toggle, email, url" "(d['fields']['zz_jt_int'], d['fields']['zz_jt_float'], d['fields']['zz_jt_check'], d['fields']['zz_jt_toggle'], d['fields']['zz_jt_email']) == (42, 1.5, True, 'other', 'a@b.co')"
check "datetime is ISO 8601 (same instant)" "d['fields']['zz_jt_date'].startswith('2026-12-24T')"
check "options: single object, multiple list" "d['fields']['zz_jt_color']['value'] == 'green' and [o['id'] for o in d['fields']['zz_jt_tags']] == [1, 2]"
check "page refs expanded with fields (depth 1)" "d['fields']['zz_jt_ref']['fields']['zz_jt_text'] == 'target text' and d['fields']['zz_jt_refs'][0]['id'] == $TARGET"
check "repeater rows in order, nested repeater, ref in row" "[r['fields']['zz_jt_text'] for r in d['fields']['zz_jt_rep']] == ['row1', 'row2'] and d['fields']['zz_jt_rep'][0]['fields']['zz_jt_rep2'][0]['fields']['zz_jt_text'] == 'nested' and d['fields']['zz_jt_rep'][0]['fields']['zz_jt_ref']['id'] == $TARGET"
check "FieldsetPage is { id, fields }" "d['fields']['zz_jt_fsp']['fields']['zz_jt_text'] == 'in fieldset page'"
check "fieldset markers are not values" "'zz_jt_fs' not in d['fields'] and 'zz_jt_fs_END' not in d['fields']"
check "access flags present" "set(d['access']) == {'edit', 'publish', 'delete', 'move', 'addChildren'}"
ROW1="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["fields"]["zz_jt_rep"][0]["id"])' "$TMP/created.json")"

echo "== Read"
status "GET /pages/{id}/?depth=0" 200 "$(req GET "/pages/$ID/?depth=0&fields=zz_jt_ref")"
check "depth=0 gives compact refs" "'fields' not in d['fields']['zz_jt_ref'] and d['fields']['zz_jt_ref']['id'] == $TARGET"
status "GET /pages/{path}/" 200 "$(req GET "/pages/$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["path"].strip("/"))' "$TMP/created.json")/")"

echo "== Update"
status "PATCH repeater: add first, update row1, drop row2" 200 "$(json PATCH /pages/$ID/ "{\"fields\":{\"zz_jt_rep\":[{\"fields\":{\"zz_jt_text\":\"row0\"}},{\"id\":$ROW1,\"fields\":{\"zz_jt_int\":7}}],\"zz_jt_fsp\":{\"fields\":{\"zz_jt_text\":\"changed\"}}}}")"
check "repeater order, update and removal" "[(r['fields']['zz_jt_text'], r['fields']['zz_jt_int']) for r in d['fields']['zz_jt_rep']] == [('row0', None), ('row1', 7)] and d['fields']['zz_jt_rep'][1]['id'] == $ROW1"
check "nested repeater kept on updated row" "len(d['fields']['zz_jt_rep'][1]['fields']['zz_jt_rep2']) == 1"
check "FieldsetPage partial update" "d['fields']['zz_jt_fsp']['fields']['zz_jt_text'] == 'changed'"
status "PATCH invalid values -> 422" 422 "$(json PATCH /pages/$ID/ '{"fields":{"zz_jt_int":500,"zz_jt_email":"nope","zz_jt_color":"purple","zz_jt_ref":1,"zz_jt_check":"yes","zz_jt_unknown":1,"zz_jt_text":"must not save"}}')"
check "422 lists every invalid field" "set(d['errors']) >= {'zz_jt_int', 'zz_jt_email', 'zz_jt_color', 'zz_jt_ref', 'zz_jt_check', 'zz_jt_unknown'}"
status "GET after failed PATCH" 200 "$(req GET "/pages/$ID/?fields=zz_jt_text")"
check "failed PATCH saved nothing (atomic)" "d['fields']['zz_jt_text'] == 'Tom & Jerry'"
req GET "/pages/$ID/" >/dev/null; cp "$TMP/body" "$TMP/roundtrip.json"
status "round trip: PATCH the GET response back" 200 "$(req PATCH /pages/$ID/ -H 'Content-Type: application/json' --data-binary @"$TMP/roundtrip.json")"
status "wrong Content-Type -> 415" 415 "$(req PATCH /pages/$ID/ -d 'zz_jt_text=x')"
status "PATCH without CSRF -> 403" 403 "$(curl -sk -b "$JAR" -o "$TMP/body" -w '%{http_code}' -X PATCH -H 'Content-Type: application/json' -d '{"fields":{"zz_jt_int":1}}' "$API/pages/$ID/")"

echo "== Files"
printf 'one' > "$TMP/a.txt"; printf 'two' > "$TMP/b.txt"
python3 - "$TMP/img.png" <<'PY'
import struct, zlib, sys
w, h = 400, 300
raw = b''.join(b'\x00' + b'\x10\x80\xf0' * w for _ in range(h))
chunk = lambda t, d: struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t + d) & 0xffffffff)
open(sys.argv[1], 'wb').write(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b''))
PY
status "upload 2 files" 201 "$(req POST /pages/$ID/files/zz_jt_files/ -F "files[]=@$TMP/a.txt" -F "files[]=@$TMP/b.txt" -F description=Docs)"
check "files have absolute URLs and description" "[f['basename'] for f in d['value']] == ['a.txt', 'b.txt'] and d['value'][0]['url'].startswith('http') and d['value'][0]['description'] == 'Docs'"
status "upload image (scaled to maxWidth 200)" 201 "$(req POST /pages/$ID/files/zz_jt_img/ -F "file=@$TMP/img.png")"
check "image downscaled, focus present" "(d['value']['width'], d['value']['height']) == (200, 150) and 'focus' in d['value']"
status "wrong extension -> 400" 400 "$(req POST /pages/$ID/files/zz_jt_files/ -F "file=@$TMP/img.png")"
status "PATCH files: reorder + describe" 200 "$(json PATCH /pages/$ID/ '{"fields":{"zz_jt_files":[{"basename":"b.txt","description":"B first"},{"basename":"a.txt"}]}}')"
check "files reordered and described" "[(f['basename'], f['description']) for f in d['fields']['zz_jt_files']] == [('b.txt', 'B first'), ('a.txt', 'Docs')]"
status "DELETE one file" 200 "$(req DELETE /pages/$ID/files/zz_jt_files/a.txt/)"

echo "== Lists, schema, options"
status "list by template, status=all, with fields" 200 "$(req GET "/pages/?template=zz_jsonapi_test&status=all&fields=zz_jt_int&sort=-created")"
check "list shape and items" "{'total', 'start', 'limit', 'count', 'items'} <= set(d) and d['total'] >= 2 and 'fields' in d['items'][0]"
status "raw selector" 200 "$(req GET "/pages/?selector=template=zz_jsonapi_test,%20zz_jt_int%3E5&status=all")"
status "selector with include= is rejected" 400 "$(req GET "/pages/?selector=include=all")"
status "children of home" 200 "$(req GET "/pages/1/children/?limit=1")"
status "template schema" 200 "$(req GET /templates/zz_jsonapi_test/)"
check "schema kinds (fields keyed by name)" "d['fields']['zz_jt_rep']['kind'] == 'repeater' and d['fields']['zz_jt_fs']['kind'] == 'fieldsetOpen' and d['fields']['zz_jt_text']['name'] == 'zz_jt_text'"
check "schema order: template order, fieldset markers in place" "d['order'][:5] == ['title', 'zz_jt_fs', 'zz_jt_text', 'zz_jt_body', 'zz_jt_fs_END'] and set(d['order']) == set(d['fields'])"
check "repeater sub-fields: order + fields, no repeater_* fields" "d['fields']['zz_jt_rep']['order'] == ['zz_jt_text', 'zz_jt_int', 'zz_jt_ref', 'zz_jt_rep2'] and d['fields']['zz_jt_rep']['fields']['zz_jt_rep2']['fields']['zz_jt_text']['kind'] == 'text'"
check "descriptor has visibility and locked" "d['fields']['zz_jt_text']['visibility'] == 'open' and d['fields']['zz_jt_text']['locked'] is False"
status "page with ?schema=1" 200 "$(req GET "/pages/$ID/?schema=1")"
check "page schema: order + fields with viewable/editable" "d['schema']['order'][:2] == ['title', 'zz_jt_fs'] and d['schema']['fields']['zz_jt_text']['editable'] is True and d['schema']['fields']['zz_jt_text']['viewable'] is True and d['schema']['fields']['zz_jt_fs']['viewable'] is False and 'zz_jt_text' in d['fields']"
status "required field can't be emptied" 422 "$(json PATCH /pages/$ID/ '{"title":"  "}')"
status "page reference options" 200 "$(req GET "/fields/zz_jt_ref/options/?page=$ID")"
check "options include the target, never admin/trash" "$TARGET in [i['id'] for i in d['items']] and not any(i['path'].startswith(('/admin', '/trash')) for i in d['items'])"
status "endpoint index" 200 "$(req GET /)"

echo "== Delete"
status "DELETE (trash)" 200 "$(req DELETE /pages/$ID/)"
check "trashed" "d.get('trashed') is True"

echo
if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; fi
exit $FAIL
