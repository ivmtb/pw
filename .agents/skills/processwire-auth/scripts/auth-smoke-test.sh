#!/usr/bin/env bash
# End-to-end test of the Auth module with a temporary user.
#
# Usage: auth-smoke-test.sh <base-url> [role]
#   base-url  e.g. https://pw.ddev.site (HTTPS: session cookies are Secure)
#   role      role to give the temporary user (default: guest)
#
# Run from the ProcessWire root. Set PW_PHP to override the PHP command;
# "ddev exec php" is used automatically when .ddev/ exists.

set -uo pipefail

BASE="${1:?Usage: auth-smoke-test.sh <base-url> [role]}"
BASE="${BASE%/}"
ROLE="${2:-guest}"
USER_NAME="zz-authtest-$$"
EMAIL="$USER_NAME@example.com"
PASS="Smoke-$(date +%s)-Test9"

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then
	if [[ -d .ddev ]]; then PW_PHP="ddev exec php"; else PW_PHP="php"; fi
fi

TMP="$(mktemp -d)"
JAR="$TMP/cookies.txt"
FAIL=0

pw() { echo "$1" | $PW_PHP index.php --at-stdin 2>&1; }

cleanup() {
	pw "\$u = \$users->get('name=$USER_NAME'); if(\$u->id) { \$users->delete(\$u); echo 'Deleted test user'; }" | tail -1
	rm -rf "$TMP"
}
trap cleanup EXIT

check() { # check <label> <expected-status> <actual-status>
	if [[ "$2" == "$3" ]]; then echo "  ok    $1 ($3)"; else echo "  FAIL  $1: expected $2, got $3"; FAIL=1; fi
}

req() { # req <method> <path> [curl args...]  -> prints status, body in $TMP/body
	local method="$1" path="$2"; shift 2
	curl -sk -b "$JAR" -c "$JAR" -o "$TMP/body" -w '%{http_code}' -X "$method" "$@" "$BASE$path"
}

echo "== Creating $USER_NAME with role '$ROLE'"
OUT="$(pw "
\$role = \$roles->get('$ROLE');
if(!\$role->id) { echo 'ERROR: role $ROLE does not exist'; return; }
\$u = \$users->add('$USER_NAME');
\$u->of(false); \$u->email = '$EMAIL'; \$u->pass = '$PASS'; \$u->addRole(\$role); \$u->save();
echo 'Created user ' . \$u->id;
")"
echo "  $OUT" | tail -1
if [[ "$OUT" != *"Created user"* ]]; then FAIL=1; exit 1; fi

echo "== Guest"
check "GET /api/auth/me/ as guest" 401 "$(req GET /api/auth/me/)"
check "OPTIONS preflight" 204 "$(req OPTIONS /api/auth/login/)"
check "GET /api/auth/logout/ (wrong method)" 405 "$(req GET /api/auth/logout/)"

echo "== Login"
check "POST /api/auth/login/ wrong password" 401 "$(req POST /api/auth/login/ -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"password\":\"wrong\"}")"
check "POST /api/auth/login/" 200 "$(req POST /api/auth/login/ -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"password\":\"$PASS\"}")"
TOKEN="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["csrf"]["tokenValue"])' "$TMP/body" 2>/dev/null)"
[[ -n "$TOKEN" ]] && echo "  ok    CSRF token in login response" || { echo "  FAIL  no CSRF token in login response"; FAIL=1; }

echo "== /api/auth/me/"
check "GET /api/auth/me/" 200 "$(req GET /api/auth/me/)"
python3 -m json.tool "$TMP/body" 2>/dev/null || cat "$TMP/body"

echo "== CSRF + logout"
check "POST /api/auth/logout/ without CSRF" 403 "$(req POST /api/auth/logout/)"
check "POST /api/auth/logout/ with CSRF" 200 "$(req POST /api/auth/logout/ -H "X-CSRF-Token: $TOKEN")"
check "GET /api/auth/me/ after logout" 401 "$(req GET /api/auth/me/)"

echo
if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; fi
exit $FAIL
