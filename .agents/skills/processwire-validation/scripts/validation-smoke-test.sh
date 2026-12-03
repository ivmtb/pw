#!/usr/bin/env bash
# Test of the Validation module: rules, casting, messages, ProcessWire rules and, with a base
# URL, the 422 response of an endpoint.
#
# Usage: validation-smoke-test.sh [base-url]     e.g. https://pw.ddev.site
#
# The PHP checks run through ProcessWire (AgentTools --at-stdin) and change nothing. With a
# base URL, a temporary endpoint site/api/zz-val.post.php is created, called as a guest and
# removed, even when a step fails. Run from the ProcessWire root. PW_PHP overrides the PHP
# command ("ddev exec php" is used automatically when .ddev/ exists).

set -uo pipefail

BASE="${1:-}"; BASE="${BASE%/}"
if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi

FAIL=0
ENDPOINT=site/api/zz-val.post.php
cleanup() { rm -f "$ENDPOINT"; }
trap cleanup EXIT

echo "PHP checks"
OUT=$(cat <<'PHP' | $PW_PHP index.php --at-stdin 2>&1
if (!$modules->isInstalled('Validation')) { echo "  FAIL  Validation module is not installed\n"; return; }
$v = $modules->get('Validation');
$t = function (string $label, bool $ok, $got = null) {
	echo ($ok ? '  ok    ' : '  FAIL  ') . $label . ($ok ? '' : ' → ' . json_encode($got)) . "\n";
};
$err = fn(array $in, array $rules, array $msg = []) => $v->check($in, $rules, $msg);

// Casting and filtering
$d = $v->validate(
	['i' => '3', 'f' => 2, 'n' => '2.5', 'b' => 'yes', 's' => 'x', 'extra' => 1],
	['i' => 'integer', 'f' => 'float', 'n' => 'numeric', 'b' => 'boolean', 's' => 'string', 'missing' => 'string']
);
$t('integer "3" → 3', $d['i'] === 3, $d);
$t('float 2 → 2.0', $d['f'] === 2.0, $d);
$t('numeric "2.5" → 2.5', $d['n'] === 2.5, $d);
$t('boolean "yes" → true', $d['b'] === true, $d);
$t('unknown fields dropped', !array_key_exists('extra', $d), $d);
$t('optional missing field → null', array_key_exists('missing', $d) && $d['missing'] === null, $d);
$d = $v->validate(['e' => ''], ['e' => 'integer', 'o' => 'sometimes|string']);
$t('"" with integer → null', $d['e'] === null, $d);
$t('sometimes: missing field left out', !array_key_exists('o', $d), $d);
$d = $v->validate([], ['a' => 'integer|default:10', 'b' => ['default:x', 'in:x,y']]);
$t('default applied first and cast', $d['a'] === 10 && $d['b'] === 'x', $d);
$t('bool true is not an integer', isset($err(['q' => true], ['q' => 'integer'])['q']));

// Messages
$e = $err([], ['a' => 'required']);
$t('required message', ($e['a'] ?? '') === 'Required', $e);
$e = $err(['s' => 'ab', 'l' => [1, 2, 3], 'n' => 0], ['s' => 'string|min:3', 'l' => 'array|max:2', 'n' => 'integer|min:1']);
$t('min on string counts characters', ($e['s'] ?? '') === 'Needs at least 3 characters', $e);
$t('max on array counts items', ($e['l'] ?? '') === 'Allows at most 2 items', $e);
$t('min on integer compares value', ($e['n'] ?? '') === 'Must be at least 1', $e);
$e = $err(['m' => 'x'], ['m' => 'email'], ['m:email' => 'Custom']);
$t('custom message by field:rule', ($e['m'] ?? '') === 'Custom', $e);

// Nested lists
$e = $err(['items' => [['qty' => 2], ['qty' => 0], []]], ['items.*.qty' => 'required|integer|min:1']);
$t('nested errors keyed by path', array_keys($e) === ['items.1.qty', 'items.2.qty'], $e);

// Closures and rule objects
$e = $err(['c' => 'a'], ['c' => [fn($x) => $x === 'b' ?: 'Wrong']]);
$t('closure message', ($e['c'] ?? '') === 'Wrong', $e);
$e = $err(['c' => 'z'], ['c' => [$v->rule('in')->values(['a', 'b'])]]);
$t('rule object', isset($e['c']), $e);

// ProcessWire rules (home page: id 1, template of the root page)
$home = $pages->get(1);
$tpl = $home->template->name;
$d = $v->validate(['p' => '1'], ['p' => "page:template=$tpl"]);
$t('page: existing → int', $d['p'] === 1, $d);
$e = $err(['p' => 999999999, 'q' => 1], ['p' => 'page', 'q' => 'page:template=zz-none, id>0']);
$t('page: missing and non-matching → Not found', ($e['p'] ?? '') === 'Not found' && ($e['q'] ?? '') === 'Not found', $e);
$e = $err(['n' => $home->name], ['n' => "unique:$tpl,name"]);
$t('unique: taken', ($e['n'] ?? '') === 'Already exists', $e);
$e = $err(['n' => $home->name], ['n' => "unique:$tpl,name,1"]);
$t('unique: own page excepted', $e === [], $e);

// Loud errors
foreach (['unknown rule' => ['a' => 'requird'], 'unique with unknown template' => ['a' => 'unique:zz-none,title']] as $label => $rules) {
	try { $err(['a' => 'x'], $rules); $t("$label throws", false, 'no exception'); }
	catch (\Throwable $ex) { $t("$label throws", true); }
}

// validate() throws ApiRouterException 422
try { $v->validate([], ['a' => 'required']); $t('validate() throws 422', false, 'no exception'); }
catch (ApiRouterException $ex) { $t('validate() throws 422', $ex->getCode() === 422 && $ex->errors === ['a' => 'Required'], [$ex->getCode(), $ex->errors]); }
PHP
)
echo "$OUT"
grep -q "FAIL" <<<"$OUT" && FAIL=1
grep -qE "^  (ok|FAIL)" <<<"$OUT" || { echo "  FAIL  PHP checks did not run"; FAIL=1; }

if [[ -n "$BASE" ]]; then
	echo "HTTP checks ($BASE)"
	cat > "$ENDPOINT" <<'PHP'
<?php namespace ProcessWire;
/** Temporary endpoint of validation-smoke-test.sh */
return $modules->get('Validation')->validate($body, ['email' => 'required|email', 'qty' => 'required|integer|min:1']);
PHP
	$PW_PHP index.php --at-stdin <<<"\$modules->get('ApiRouter')->refreshRoutes(); echo 'ok';" >/dev/null 2>&1
	R=$(curl -sk -X POST -H 'Content-Type: application/json' -d '{"email":"x","qty":0}' -w '\n%{http_code}' "$BASE/api/zz-val/")
	if [[ "$(tail -1 <<<"$R")" == 422 ]] && grep -q '"errors":{"email":"Must be a valid email address","qty":"Must be at least 1"}' <<<"$R"; then
		echo "  ok    invalid body → 422 with errors per field"
	else echo "  FAIL  invalid body: $R"; FAIL=1; fi
	R=$(curl -sk -X POST -H 'Content-Type: application/json' -d '{"email":"a@b.co","qty":"2","junk":1}' -w '\n%{http_code}' "$BASE/api/zz-val/")
	if [[ "$(tail -1 <<<"$R")" == 200 ]] && grep -q '^{"email":"a@b.co","qty":2}$' <<<"$R"; then
		echo "  ok    valid body → 200, cast, unknown fields dropped"
	else echo "  FAIL  valid body (guest access to ApiRouter required): $R"; FAIL=1; fi
	cleanup
	$PW_PHP index.php --at-stdin <<<"\$modules->get('ApiRouter')->refreshRoutes(); echo 'ok';" >/dev/null 2>&1
fi

if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; exit 1; fi
