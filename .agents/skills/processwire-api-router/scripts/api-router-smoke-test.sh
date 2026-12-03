#!/usr/bin/env bash
# End-to-end test of ApiRouter routing, over HTTPS.
#
# Usage: api-router-smoke-test.sh <base-url>     e.g. https://pw.ddev.site
#
# Creates temporary endpoints in site/api/zz-art*/ and a temporary installed module
# (ZzArtModule) plus an uninstalled one (ZzArtOff), refreshes routes, checks routing,
# methods, params, overrides, privacy rules, errors, CSRF and the OpenAPI listing, then
# removes everything, even when a step fails. Run from the ProcessWire root. PW_PHP
# overrides the PHP command ("ddev exec php" is used automatically when .ddev/ exists).

set -uo pipefail

BASE="${1:?Usage: api-router-smoke-test.sh <base-url>}"; BASE="${BASE%/}"
USER_NAME="zz-art-$$"; EMAIL="$USER_NAME@example.com"; PASS="Art-$(date +%s)-Test9"

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi

TMP="$(mktemp -d)"; JAR="$TMP/cookies.txt"; FAIL=0
MOD=site/modules/ZzArtModule; OFF=site/modules/ZzArtOff; SITE=site/api
pw() { echo "$1" | $PW_PHP index.php --at-stdin 2>&1; }

cleanup() {
	pw "if(\$modules->isInstalled('ZzArtModule')) \$modules->uninstall('ZzArtModule');
		\$u = \$users->get('name=$USER_NAME'); if(\$u->id) \$users->delete(\$u); echo 'ok';" >/dev/null
	rm -rf "$MOD" "$OFF" "$SITE"/zz-art* "$SITE"/auth/zz-art-hijack.php
	rmdir "$SITE/auth" 2>/dev/null
	pw "\$modules->refresh(); echo 'Cleanup done, routes left: ' . count(\$modules->get('ApiRouter')->getRoutes());" | tail -1
	rm -rf "$TMP"
}
trap cleanup EXIT

ok()  { echo "  ok    $1"; }
bad() { echo "  FAIL  $1"; FAIL=1; }
# t <label> <expected status> <python expression on d, or ""> -- curl args…
t() {
	local label="$1" want="$2" expr="$3"; shift 4
	local got; got=$(curl -sk -b "$JAR" -c "$JAR" -o "$TMP/body" -D "$TMP/headers" -w '%{http_code}' "$@")
	if [[ "$got" != "$want" ]]; then bad "$label: expected $want, got $got $(head -c 200 "$TMP/body")"; return; fi
	if [[ -z "$expr" ]]; then ok "$label ($got)"; return; fi
	python3 - "$TMP/body" "$TMP/headers" "$expr" <<'PY' && ok "$label ($got)" || bad "$label"
import json, sys
raw = open(sys.argv[1]).read(); headers = open(sys.argv[2]).read().lower()
try: d = json.loads(raw)
except Exception: d = raw
try: result = eval(sys.argv[3])
except Exception as e: print('   ', type(e).__name__, e); sys.exit(1)
if not result: print('    got:', raw[:300]); sys.exit(1)
PY
}

echo "== Fixtures"
mkdir -p "$MOD/api/products" "$MOD/api/reports" "$OFF/api" "$SITE/zz-art/[name]" "$SITE/zz-art-module" "$SITE/auth"
cat > "$MOD/ZzArtModule.module.php" <<'EOF'
<?php namespace ProcessWire;
class ZzArtModule extends WireData implements Module {
	public static function getModuleInfo() { return ['title' => 'Zz ApiRouter test', 'version' => 1]; }
	public function hello() { return 'from module'; }
}
EOF
cat > "$MOD/api/index.php" <<'EOF'
<?php namespace ProcessWire;
/** Module root */
return ['where' => 'module index', 'module' => $apiModule?->hello()];
EOF
cat > "$MOD/api/items.get.php" <<'EOF'
<?php namespace ProcessWire;
/** List items */
return ['method' => $method, 'hasPages' => $pages instanceof Pages, 'hasThis' => isset($this), 'hasFile' => isset($file)];
EOF
cat > "$MOD/api/items.post.php" <<'EOF'
<?php namespace ProcessWire;
/** Create an item */
if (!isset($body['title'])) throw new ApiRouterException('Validation failed', 422, ['title' => 'Required']);
$apiRouter->json(['created' => $body['title'], 'viaPost' => $input->post->title], 201);
EOF
printf '<?php namespace ProcessWire;\n/** Get a product */\nreturn ["id" => $params["id"]];\n' > "$MOD/api/products/[id].php"
printf '<?php namespace ProcessWire;\nreturn ["where" => "reports index"];\n' > "$MOD/api/reports/index.php"
printf '<?php namespace ProcessWire;\nreturn ["where" => "module ping"];\n' > "$MOD/api/ping.php"
printf '<?php namespace ProcessWire;\nreturn ["leak" => true];\n' > "$MOD/api/_private.php"
cat > "$MOD/api/_openapi.php" <<'EOF'
<?php namespace ProcessWire;
return ['items' => ['get' => ['summary' => 'List items (from _openapi)'], 'post' => ['requestBody' => ['title' => 'string']]],
        'products/[id]' => ['pathParameters' => ['id' => 'integer']],
        'hook' => ['method' => 'post', 'requestBody' => ['From' => 'string', 'Body' => 'string']]];
EOF
cat > "$MOD/api/hook.form.php" <<'EOF'
<?php namespace ProcessWire;
/** Incoming webhook (form data) */
return ['body' => $body, 'files' => array_map(fn($l) => array_map(fn($f) => $f['name'], $l), $files)];
EOF
printf '<?php namespace ProcessWire;\nreturn ["via" => "form"];\n' > "$MOD/api/dup.form.php"
printf '<?php namespace ProcessWire;\nreturn ["via" => "post"];\n' > "$MOD/api/dup.post.php"
printf '<?php namespace ProcessWire;\nclass ZzArtOff extends WireData implements Module { public static function getModuleInfo() { return ["title" => "Zz off", "version" => 1]; } }\n' > "$OFF/ZzArtOff.module.php"
printf '<?php namespace ProcessWire;\nreturn ["secret" => "MUST NOT BE REACHABLE"];\n' > "$OFF/api/secret.php"
printf '<?php namespace ProcessWire;\n/** Site hello */\nreturn ["hello" => "world", "user" => $user->name];\n' > "$SITE/zz-art.php"
printf '<?php namespace ProcessWire;\nreturn ["hello" => $params["name"]];\n' > "$SITE/zz-art/[name].get.php"
printf '<?php namespace ProcessWire;\nreturn ["comments" => $params["name"]];\n' > "$SITE/zz-art/[name]/comments.php"
printf '<?php namespace ProcessWire;\nreturn ["where" => "site override"];\n' > "$SITE/zz-art-module/ping.php"
printf '<?php namespace ProcessWire;\nthrow new \\RuntimeException("SECRET-DETAIL /var/www");\n' > "$SITE/zz-art-crash.php"
printf '<?php namespace ProcessWire;\necho "plain text";\n' > "$SITE/zz-art-echo.php"
printf '<?php namespace ProcessWire;\n$apiRouter->requireLogin();\nreturn ["ok" => true];\n' > "$SITE/zz-art-login.php"
printf '<?php namespace ProcessWire;\nreturn ["hijacked" => true];\n' > "$SITE/auth/zz-art-hijack.php"
cat > "$SITE/zz-art-form.php" <<'EOF'
<?php namespace ProcessWire;
return ['body' => $body, 'post' => $input->post->name,
	'files' => array_map(fn($list) => array_map(fn($f) => [$f['name'], $f['ok'], is_uploaded_file($f['tmp_name'])], $list), $files)];
EOF
OUT="$(pw "\$modules->refresh(); if(!\$modules->isInstalled('ZzArtModule')) \$modules->install('ZzArtModule');
	\$modules->get('ApiRouter')->refreshRoutes();
	\$u = \$users->add('$USER_NAME'); \$u->of(false); \$u->email = '$EMAIL'; \$u->pass = '$PASS'; \$u->addRole('superuser'); \$u->save();
	echo 'ROUTES ' . count(\$modules->get('ApiRouter')->getRoutes());")"
echo "$OUT" | grep -q 'ROUTES' && ok "fixtures ($(echo "$OUT" | grep -o 'ROUTES [0-9]*'))" || { bad "fixtures: $OUT"; exit 1; }

A="$BASE/api"
echo "== Routing (guest)"
t "site endpoint" 200 "d['hello'] == 'world'" -- "$A/zz-art/"
t "no trailing slash" 200 "d['hello'] == 'world'" -- "$A/zz-art"
t "[name].get.php" 200 "d['hello'] == 'ivan'" -- "$A/zz-art/ivan/"
t "[name]/comments.php" 200 "d['comments'] == 'ivan'" -- "$A/zz-art/ivan/comments/"
t "POST to GET-only file -> 405 + Allow" 405 "'allow: get, head' in headers" -- -X POST "$A/zz-art/ivan/"
t "module index + \$apiModule" 200 "d['module'] == 'from module'" -- "$A/zz-art-module/"
t "isolated scope with API vars" 200 "d['hasPages'] and not d['hasThis'] and not d['hasFile'] and d['method'] == 'GET'" -- "$A/zz-art-module/items/"
t "HEAD on GET file" 200 "" -- -I "$A/zz-art-module/items/"
t "PUT -> 405 + Allow" 405 "'allow: post, get, head' in headers" -- -X PUT "$A/zz-art-module/items/"
t "[id].php param" 200 "d['id'] == '42'" -- "$A/zz-art-module/products/42/"
t "folder/index.php" 200 "d['where'] == 'reports index'" -- "$A/zz-art-module/reports/"
t "site/api overrides module file" 200 "d['where'] == 'site override'" -- "$A/zz-art-module/ping/"
t "_private.php not routable" 404 "" -- "$A/zz-art-module/_private/"
t "_openapi.php not routable" 404 "" -- "$A/zz-art-module/_openapi/"
t "uninstalled module not routable" 404 "" -- "$A/zz-art-off/secret/"
t "reserved /api/auth/ not hijacked" 404 "'hijacked' not in str(d)" -- "$A/auth/zz-art-hijack/"
t "unknown route -> JSON 404" 404 "d['success'] is False" -- "$A/zz-art-nope/"
t "crash -> generic 500" 500 "d['message'] == 'Server error' and 'SECRET' not in str(d)" -- "$A/zz-art-crash/"
t "echoed output passes through" 200 "d == 'plain text'" -- "$A/zz-art-echo/"
t "requireLogin as guest -> 401" 401 "" -- "$A/zz-art-login/"

echo "== Request formats (JSON for data, multipart POST for uploads)"
printf 'file one' > "$TMP/one.txt"; printf 'file two' > "$TMP/two.txt"
t "POST JSON keeps types" 200 "d['body'] == {'name': 'Ana', 'qty': 3, 'ok': True, 'none': None} and d['post'] == 'Ana'" -- -X POST -H 'Content-Type: application/json' -d '{"name":"Ana","qty":3,"ok":true,"none":null}' "$A/zz-art-form/"
t "PATCH JSON" 200 "d['body'] == {'name': 'Ana'}" -- -X PATCH -H 'Content-Type: application/json' -d '{"name":"Ana"}' "$A/zz-art-form/"
t "application/merge-patch+json" 200 "d['body'] == {'name': 'Ana'}" -- -X PATCH -H 'Content-Type: application/merge-patch+json' -d '{"name":"Ana"}' "$A/zz-art-form/"
t "POST multipart upload: files[] + nested file + text field" 200 "d['body'] == {'description': 'Docs'} and d['files']['files'] == [['one.txt', True, True], ['two.txt', True, True]] and d['files']['doc.cv'][0][0] == 'one.txt'" -- -X POST -F description=Docs -F "files[]=@$TMP/one.txt" -F "files[]=@$TMP/two.txt" -F "doc[cv]=@$TMP/one.txt" "$A/zz-art-form/"
t "urlencoded -> 415" 415 "'JSON' in d['message']" -- -X POST -d 'name=Ana' "$A/zz-art-form/"
t "PUT multipart -> 415" 415 "'POST' in d['message']" -- -X PUT -F "file=@$TMP/one.txt" "$A/zz-art-form/"
t "no body -> empty \$body" 200 "d['body'] == [] and d['files'] == []" -- -X POST "$A/zz-art-form/"

echo "== .form endpoints (POST, form data only)"
t ".form accepts urlencoded (strings)" 200 "d['body'] == {'From': '+1555', 'Body': 'Hi', 'n': '3'}" -- -X POST -d 'From=%2B1555&Body=Hi&n=3' "$A/zz-art-module/hook/"
t ".form accepts multipart + file" 200 "d['body'] == {'From': 'x'} and d['files'] == {'file': ['one.txt']}" -- -X POST -F From=x -F "file=@$TMP/one.txt" "$A/zz-art-module/hook/"
t ".form rejects JSON -> 415" 415 "'form data' in d['message']" -- -X POST -H 'Content-Type: application/json' -d '{"From":"x"}' "$A/zz-art-module/hook/"
t ".form GET -> 405, Allow: POST" 405 "'allow: post' in headers" -- "$A/zz-art-module/hook/"
t ".form + .post conflict -> .form used" 200 "d['via'] == 'form'" -- -X POST -d 'a=1' "$A/zz-art-module/dup/"
t "regular endpoint rejects urlencoded, hints .form" 415 "'.form' in d['message']" -- -X POST -d 'name=Ana' "$A/zz-art-form/"

echo "== Logged in"
curl -sk -c "$JAR" -b "$JAR" -o "$TMP/login.json" -X POST -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}" "$BASE/api/auth/login/"
TOKEN="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["csrf"]["tokenValue"])' "$TMP/login.json" 2>/dev/null)"
[[ -n "$TOKEN" ]] && ok "logged in" || bad "login"
t "requireLogin logged in" 200 "d['ok'] is True" -- "$A/zz-art-login/"
t "POST JSON body + CSRF -> 201" 201 "d['created'] == 'New' and d['viaPost'] == 'New'" -- -X POST -H "X-CSRF-Token: $TOKEN" -H 'Content-Type: application/json' -d '{"title":"New"}' "$A/zz-art-module/items/"
t "POST without CSRF -> 403" 403 "" -- -X POST -H 'Content-Type: application/json' -d '{"title":"New"}' "$A/zz-art-module/items/"
t "ApiRouterException -> 422 with errors" 422 "d['errors'] == {'title': 'Required'}" -- -X POST -H "X-CSRF-Token: $TOKEN" -H 'Content-Type: application/json' -d '{}' "$A/zz-art-module/items/"
t "invalid JSON -> 400" 400 "" -- -X POST -H "X-CSRF-Token: $TOKEN" -H 'Content-Type: application/json' -d '{nope' "$A/zz-art-module/items/"

echo "== OpenAPI"
if curl -sk -b "$JAR" -o "$TMP/spec.json" -w '%{http_code}' "$BASE/api/openapi/" | grep -q 200; then
	python3 - "$TMP/spec.json" <<'PY' && ok "routes in the spec (methods, docblocks, _openapi.php, path params)" || bad "routes in the spec"
import json, sys
p = json.load(open(sys.argv[1]))['paths']
checks = {
  'plain file documented as GET only': set(p['/api/zz-art/']) == {'get'},
  'docblock summary': p['/api/zz-art/']['get'].get('summary') == 'Site hello',
  'method files': set(p['/api/zz-art-module/items/']) == {'get', 'post'},
  '_openapi summary': p['/api/zz-art-module/items/']['get']['summary'] == 'List items (from _openapi)',
  'path param typed': p['/api/zz-art-module/products/{id}/']['get']['parameters'][0]['schema']['type'] == 'integer',
  'private files absent': not any('_private' in k or 'zz-art-off' in k for k in p),
  '.form documented as form data': set(p['/api/zz-art-module/hook/']['post']['requestBody']['content']) == {'application/x-www-form-urlencoded', 'multipart/form-data'} and set(p['/api/zz-art-module/hook/']) == {'post'},
  'request body is JSON': set(p['/api/zz-art-module/items/']['post']['requestBody']['content']) == {'application/json'},
  'security set': all('security' in op for k, ops in p.items() if 'zz-art' in k for op in ops.values()),
}
bad = [k for k, v in checks.items() if not v]
if bad: print('    failed:', bad); sys.exit(1)
PY
else
	echo "  skip  OpenAPI (module not installed or spec not accessible)"
fi

echo
if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; fi
exit $FAIL
