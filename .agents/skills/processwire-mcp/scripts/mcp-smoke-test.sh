#!/usr/bin/env bash
# End-to-end test of the MCP server (/api/mcp/) with a temporary user and personal API key.
#
# Usage: mcp-smoke-test.sh <base-url> [role ...]
#   base-url  e.g. https://pw.ddev.site
#   role      extra roles for the temporary user, e.g. the role that edits the content types
#             under test. The user always gets a temporary role with mcp_use.
#
# Checks: auth failures (no key, bad key, no mcp_use), initialize, notification (202), GET (405),
# tools/list, and an isError tool result for invalid input. Prints the tool names the user sees.
# Read-only: no tool that writes is called. Deletes the user and role afterwards.
#
# Run from the ProcessWire root. Set PW_PHP to override the PHP command;
# "ddev exec php" is used automatically when .ddev/ exists.

set -uo pipefail

BASE="${1:?Usage: mcp-smoke-test.sh <base-url> [role ...]}"
BASE="${BASE%/}"
shift
ROLES="$*"
USER_NAME="zz-mcptest-$$"
ROLE_NAME="zz-mcptest-$$"

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then
	if [[ -d .ddev ]]; then PW_PHP="ddev exec php"; else PW_PHP="php"; fi
fi

TMP="$(mktemp -d)"
FAIL=0

pw() { echo "$1" | $PW_PHP index.php --at-stdin 2>&1; }

cleanup() {
	pw "
\$u = \$users->get('name=$USER_NAME'); if(\$u->id) \$users->delete(\$u);
\$r = \$roles->get('$ROLE_NAME'); if(\$r->id) \$roles->delete(\$r);
echo 'Deleted test user and role';" | tail -1
	rm -rf "$TMP"
}
trap cleanup EXIT

check() { # check <label> <expected> <actual>
	if [[ "$2" == "$3" ]]; then echo "  ok    $1 ($3)"; else echo "  FAIL  $1: expected $2, got $3"; FAIL=1; fi
}

rpc() { # rpc <key or ""> <json>  -> prints status, body in $TMP/body
	local auth=()
	[[ -n "$1" ]] && auth=(-H "Authorization: Bearer $1")
	curl -sk -o "$TMP/body" -w '%{http_code}' -X POST "$BASE/api/mcp/" \
		-H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
		-H 'MCP-Protocol-Version: 2025-06-18' "${auth[@]}" -d "$2"
}

body_has() { grep -q -- "$1" "$TMP/body"; }

echo "== Creating $USER_NAME (roles: guest $ROLE_NAME $ROLES)"
OUT="$(pw "
if(!\$permissions->get('mcp_use')->id) { echo 'ERROR: permission mcp_use missing (install Mcp, run migrations)'; return; }
\$role = \$roles->add('$ROLE_NAME'); \$role->of(false); \$role->addPermission('page-view'); \$role->addPermission('mcp_use'); \$role->save();
\$u = \$users->add('$USER_NAME'); \$u->of(false); \$u->pass = bin2hex(random_bytes(16)); \$u->addRole(\$role);
foreach(array_filter(explode(' ', '$ROLES')) as \$name) { \$r = \$roles->get(\$name); if(!\$r->id) { echo \"ERROR: role \$name does not exist\"; return; } \$u->addRole(\$r); }
\$u->save();
echo 'KEY=' . \$modules->get('Auth')->generateApiKey(\$u);
")"
KEY="$(echo "$OUT" | grep -o 'KEY=pwk_[A-Za-z0-9]*' | cut -d= -f2)"
if [[ -z "$KEY" ]]; then echo "$OUT" | tail -3; exit 1; fi
echo "  created, key ${KEY:0:8}…"

echo "== Auth"
check "no key -> 401" 401 "$(rpc "" '{"jsonrpc":"2.0","id":1,"method":"ping"}')"
check "invalid pwk_ key -> 401" 401 "$(rpc "pwk_AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA" '{"jsonrpc":"2.0","id":1,"method":"ping"}')"
check "valid key -> ping 200" 200 "$(rpc "$KEY" '{"jsonrpc":"2.0","id":1,"method":"ping"}')"

echo "== Protocol"
check "initialize" 200 "$(rpc "$KEY" '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-06-18","capabilities":{},"clientInfo":{"name":"smoke","version":"1"}}}')"
body_has '"protocolVersion":"2025-06-18"' && echo "  ok    protocol version negotiated" || { echo "  FAIL  protocolVersion missing"; FAIL=1; }
check "notification -> 202" 202 "$(rpc "$KEY" '{"jsonrpc":"2.0","method":"notifications/initialized"}')"
check "GET -> 405" 405 "$(curl -sk -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $KEY" "$BASE/api/mcp/")"
check "unknown method -> 200" 200 "$(rpc "$KEY" '{"jsonrpc":"2.0","id":2,"method":"nope/nope"}')"
body_has '"code":-32601' && echo "  ok    -32601 method not found" || { echo "  FAIL  expected -32601"; FAIL=1; }

echo "== Tools"
check "tools/list" 200 "$(rpc "$KEY" '{"jsonrpc":"2.0","id":3,"method":"tools/list"}')"
TOOLS="$(grep -o '"name":"[A-Za-z0-9_-]*","title"' "$TMP/body" | cut -d'"' -f4 | tr '\n' ' ')"
echo "  tools: ${TOOLS:-(none)}"
FIRST="$(echo "$TOOLS" | awk '{print $1}')"
if [[ -n "$FIRST" ]]; then
	check "tools/call with an unknown argument" 200 "$(rpc "$KEY" "{\"jsonrpc\":\"2.0\",\"id\":4,\"method\":\"tools/call\",\"params\":{\"name\":\"$FIRST\",\"arguments\":{\"zz_unknown\":1}}}")"
	body_has '"isError":true' && echo "  ok    isError result for invalid input" || { echo "  FAIL  expected isError"; FAIL=1; }
fi
check "unknown tool -> 200" 200 "$(rpc "$KEY" '{"jsonrpc":"2.0","id":5,"method":"tools/call","params":{"name":"zz_no_such_tool","arguments":{}}}')"
body_has '"code":-32602' && echo "  ok    -32602 unknown tool" || { echo "  FAIL  expected -32602"; FAIL=1; }

echo "== Without mcp_use"
pw "\$r = \$roles->get('$ROLE_NAME'); \$r->of(false); \$r->removePermission('mcp_use'); \$r->save();" > /dev/null
check "no mcp_use -> 403" 403 "$(rpc "$KEY" '{"jsonrpc":"2.0","id":1,"method":"ping"}')"

echo
if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; fi
exit $FAIL
