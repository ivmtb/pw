#!/usr/bin/env bash
# Test of the PageActivityLog module: PHP API, endpoints and access, entries hidden from
# JsonApi and children(), entries deleted with their page.
#
# Usage: page-activity-log-smoke-test.sh [base-url]   (default https://pw.ddev.site)
#
# Creates a basic-page under home, zz-pal-reader / zz-pal-writer users and roles and a
# zz-pal-admin superuser, and
# deletes them at the end, even when a step fails. Run from the ProcessWire root. PW_PHP
# overrides the PHP command ("ddev exec php" is used automatically when .ddev/ exists).

set -uo pipefail

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi
BASE="${1:-https://pw.ddev.site}"
PASS="Zz-pal-$RANDOM$RANDOM!"
TMP=$(mktemp -d)
FAIL=0
PAGE=""

pw() { $PW_PHP index.php --at-stdin 2>&1; }
check() { # label expected actual
	if [[ "$3" == "$2" ]]; then echo "  ok    $1"; else echo "  FAIL  $1 (expected $2, got $3)"; FAIL=1; fi
}
cleanup() {
	pw >/dev/null <<PHP
\$users->setCurrentUser(\$users->find('roles=superuser')->first());
\$p = \$pages->get((int) '$PAGE'); if (\$p->id) \$pages->delete(\$p, true);
foreach (['zz-pal-reader', 'zz-pal-writer', 'zz-pal-admin'] as \$n) {
	if (\$users->get(\$n)->id) \$users->delete(\$users->get(\$n));
	if (\$roles->get(\$n)->id) \$roles->delete(\$roles->get(\$n));
}
PHP
	rm -rf "$TMP"
}
trap cleanup EXIT

echo "PHP checks"
OUT=$(pw <<PHP
if (!\$modules->isInstalled('PageActivityLog')) { echo "  FAIL  PageActivityLog is not installed\n"; return; }
\$users->setCurrentUser(\$users->find('roles=superuser')->first());
\$t = function (string \$label, bool \$ok) { echo (\$ok ? '  ok    ' : '  FAIL  ') . "\$label\n"; };
foreach (['zz-pal-reader' => ['page-view', 'pageactivitylog_view'], 'zz-pal-writer' => ['page-view', 'pageactivitylog_view', 'pageactivitylog_add']] as \$name => \$perms) {
	\$r = \$roles->get(\$name); if (!\$r->id) \$r = \$roles->add(\$name);
	foreach (\$perms as \$perm) \$r->addPermission(\$perm);
	\$r->save();
	\$u = \$users->get(\$name); if (!\$u->id) \$u = \$users->add(\$name);
	\$u->of(false); \$u->pass = '$PASS'; \$u->addRole(\$name); \$u->save();
}
\$a = \$users->get('zz-pal-admin'); if (!\$a->id) \$a = \$users->add('zz-pal-admin');
\$a->of(false); \$a->pass = '$PASS'; \$a->addRole('superuser'); \$a->save();
\$p = \$pages->add('basic-page', 1, ['title' => 'zz PageActivityLog smoke test']);
echo "PAGE=\$p->id\n";
\$e = \$p->addActivity('  Seeded by the smoke test  ');
\$t('addActivity trims and saves', \$e->id > 0 && \$e->pageactivitylog_message === 'Seeded by the smoke test');
\$t('entry has its created date', abs(\$e->created - \$pages->getFresh(\$p->id)->created) < 60);
\$t('activities() finds it', \$p->activities()->getTotal() === 1);
\$t('children() hides entries', \$p->children()->count() === 0);
\$thrown = function (callable \$fn) { try { \$fn(); return false; } catch (WireException \$x) { return true; } };
\$t('empty message rejected', \$thrown(fn() => \$p->addActivity('  ')));
\$t('entry under an entry rejected', \$thrown(fn() => \$e->addActivity('x')));
\$users->setCurrentUser(\$users->getGuestUser());
\$t('guest cannot view entries', !\$pages->get(\$e->id)->viewable() && \$pages->find('template=pageactivitylog_entry')->count() === 0);
PHP
)
echo "$OUT" | grep -v '^PAGE='
grep -q FAIL <<<"$OUT" && FAIL=1
PAGE=$(sed -n 's/^PAGE=//p' <<<"$OUT")
if [[ -z "$PAGE" ]]; then echo "  FAIL  test page not created"; exit 1; fi

URL="$BASE/api/page-activity-log/$PAGE/"
code() { curl -sk -o "$TMP/body" -w '%{http_code}' "$@"; }
login() {
	rm -f "$TMP/jar"
	curl -sk -c "$TMP/jar" -b "$TMP/jar" -H 'Content-Type: application/json' \
		-d "{\"login\":\"$1\",\"password\":\"$PASS\"}" "$BASE/api/auth/login/" |
		sed -n 's/.*"tokenValue":"\([^"]*\)".*/\1/p'
}
post() { code -b "$TMP/jar" -H "X-CSRF-Token: $1" -H 'Content-Type: application/json' -d "$2" "$URL"; }

echo "Endpoints"
check "guest GET → 401" 401 "$(code "$URL")"
T=$(login zz-pal-reader)
check "reader GET → 200" 200 "$(code -b "$TMP/jar" "$URL")"
check "reader POST → 403" 403 "$(post "$T" '{"message":"hi"}')"
T=$(login zz-pal-writer)
check "writer POST → 201" 201 "$(post "$T" '{"message":"Called the client"}')"
ENTRY=$(sed -n 's/^{"id":\([0-9]*\).*/\1/p' "$TMP/body")
grep -q '"createdUser":{"id"' "$TMP/body" && grep -q '"created":"20' "$TMP/body" && echo "  ok    POST returns the entry" || { echo "  FAIL  POST body: $(cat "$TMP/body")"; FAIL=1; }
check "empty message → 422" 422 "$(post "$T" '{"message":"  "}')"
check "number message → 422" 422 "$(post "$T" '{"message":42}')"
check "limit=1&start=1 → 200" 200 "$(code -b "$TMP/jar" "$URL?limit=1&start=1")"
grep -q '"total":2,"start":1,"limit":1' "$TMP/body" && grep -q 'Seeded by the smoke test' "$TMP/body" && echo "  ok    paging, newest first" || { echo "  FAIL  paging body: $(cat "$TMP/body")"; FAIL=1; }
check "limit=500 → 422" 422 "$(code -b "$TMP/jar" "$URL?limit=500")"
check "missing page → 404" 404 "$(code -b "$TMP/jar" "$BASE/api/page-activity-log/999999999/")"
check "JsonApi children" 200 "$(code -b "$TMP/jar" "$BASE/api/pw/pages/$PAGE/children/?status=all")"
grep -q '"total":0' "$TMP/body" && echo "  ok    entries not in JsonApi children" || { echo "  FAIL  JsonApi children: $(cat "$TMP/body")"; FAIL=1; }
code -b "$TMP/jar" "$BASE/api/pw/pages/?template=pageactivitylog_entry" >/dev/null
grep -q '"total":0' "$TMP/body" && echo "  ok    entries not in JsonApi find" || { echo "  FAIL  JsonApi find: $(cat "$TMP/body")"; FAIL=1; }

check "writer DELETE entry → 403" 403 "$(code -b "$TMP/jar" -H "X-CSRF-Token: $T" -X DELETE "$URL$ENTRY/")"
T=$(login zz-pal-admin)
check "superuser DELETE entry of another page → 404" 404 "$(code -b "$TMP/jar" -H "X-CSRF-Token: $T" -X DELETE "$BASE/api/page-activity-log/1/$ENTRY/")"
check "superuser DELETE entry → 200" 200 "$(code -b "$TMP/jar" -H "X-CSRF-Token: $T" -X DELETE "$URL$ENTRY/")"
check "deleted entry gone → 404" 404 "$(code -b "$TMP/jar" -H "X-CSRF-Token: $T" -X DELETE "$URL$ENTRY/")"
code -b "$TMP/jar" "$URL" >/dev/null
grep -q '"total":1' "$TMP/body" && echo "  ok    one entry left" || { echo "  FAIL  after delete: $(cat "$TMP/body")"; FAIL=1; }

echo "Delete with page"
OUT=$(pw <<PHP
\$users->setCurrentUser(\$users->find('roles=superuser')->first());
\$ids = \$pages->get($PAGE)->activities(100)->explode('id');
\$pages->delete(\$pages->get($PAGE));
\$left = \$pages->count('id=' . implode('|', \$ids) . ', include=all, check_access=0');
echo (\$left === 0 && \$pages->count('id=$PAGE, include=all, check_access=0') === 0 ? '  ok    ' : '  FAIL  ') . "page without recursive deletes its entries\n";
PHP
)
echo "$OUT"; grep -q FAIL <<<"$OUT" && FAIL=1
PAGE=""

if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; fi
exit $FAIL
