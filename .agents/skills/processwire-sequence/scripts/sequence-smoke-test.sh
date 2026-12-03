#!/usr/bin/env bash
# Test of the Sequence module: patterns, periods, next/issue/peek/setCurrent, rollback on a
# failed save, errors, and concurrency (parallel PHP processes must never share a number).
#
# Usage: sequence-smoke-test.sh [processes] [numbers-per-process]   (default 6 × 25)
#
# Uses throwaway series named smoke-<random> and deletes their rows at the end, so real
# counters are untouched. Run from the ProcessWire root. PW_PHP overrides the PHP command
# ("ddev exec php" is used automatically when .ddev/ exists).

set -uo pipefail

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi
PROCS="${1:-6}"
EACH="${2:-25}"
S="smoke-$RANDOM$RANDOM"

FAIL=0
echo "PHP checks"
OUT=$( { echo "\$S = '$S';"; cat <<'PHP'; } | $PW_PHP index.php --at-stdin 2>&1
error_reporting(E_ALL);
if (!$modules->isInstalled('Sequence')) { echo "  FAIL  Sequence module is not installed\n"; return; }
$q = $modules->get('Sequence');
$t = function (string $label, bool $ok, $got = null) {
	echo ($ok ? '  ok    ' : '  FAIL  ') . $label . ($ok ? '' : ' → ' . json_encode($got)) . "\n";
};
$throws = function (callable $fn): string {
	try { $fn(); return ''; } catch (WireException $e) { return $e->getMessage(); }
};
$y = ['pattern' => '{Y}-{n:5}'];

// Patterns
$t('format padded', $q->format('{Y}-{n:5}', 42, '2026-06-01') === '2026-00042', $q->format('{Y}-{n:5}', 42, '2026-06-01'));
$t('format prefix, {y}, {m}', $q->format('R-{y}{m}/{n}', 7, '2026-03-15') === 'R-2603/7');
$t('format longer than padding', $q->format('{n:2}', 1234) === '1234');
$t('period yearly', $q->period('{Y}-{n}', strtotime('2026-12-31')) === '2026');
$t('period monthly', $q->period('{y}{m}-{n}', strtotime('2026-03-01')) === '2026-03');
$t('period never', $q->period('INV{n:6}', time()) === '');
$t('pattern without {n} rejected', str_contains($throws(fn() => $q->validatePattern('{Y}-')), '{n}'));
$t('unknown token rejected', str_contains($throws(fn() => $q->validatePattern('{Y}-{d}-{n}')), 'unknown token'));
$t('invalid name rejected', str_contains($throws(fn() => $q->next('bad name')), 'invalid series'));
$t('invalid date rejected', str_contains($throws(fn() => $q->next($GLOBALS['S'] ?? 'x', ['date' => 'not a date'])), 'invalid date'));

// Numbers
$a = $q->next($S, $y + ['date' => '2026-12-31']);
$b = $q->next($S, $y + ['date' => '2026-01-02']);
$c = $q->next($S, $y + ['date' => '2027-01-01']);
$t('first number is 1', $a === '2026-00001', $a);
$t('same year continues', $b === '2026-00002', $b);
$t('new year restarts', $c === '2027-00001', $c);
$t('date sets the year, not today', $q->current($S, $y + ['date' => '2026-05-05']) === 2);
$t('peek does not take', $q->peek($S, $y + ['date' => '2026-07-01']) === '2026-00003' && $q->peek($S, $y + ['date' => '2026-07-01']) === '2026-00003');
$t('name is case-insensitive', $q->current(strtoupper($S), $y + ['date' => '2026-01-01']) === 2);

// issue(): rollback gives the number back
$got = null;
$n = $q->issue($S, function (string $number, int $value) use (&$got) { $got = [$number, $value]; }, $y + ['date' => '2026-02-01']);
$t('issue returns and passes the number', $n === '2026-00003' && $got === ['2026-00003', 3], [$n, $got]);
try {
	$q->issue($S, function () { throw new WireException('save failed'); }, $y + ['date' => '2026-02-01']);
	$t('issue rethrows', false);
} catch (WireException $e) {
	$t('issue rethrows', $e->getMessage() === 'save failed');
}
$t('failed save leaves no gap', $q->next($S, $y + ['date' => '2026-02-01']) === '2026-00004');
$t('no transaction left open', !$database->inTransaction());

// issue() joins the caller's transaction
$database->beginTransaction();
$q->next($S, $y + ['date' => '2026-02-01']);
$database->rollBack();
$t('joins caller transaction (rolled back with it)', $q->current($S, $y + ['date' => '2026-02-01']) === 4);

// setCurrent()
$q->setCurrent($S, 41, $y + ['date' => '2026-01-01']);
$t('setCurrent: next is value + 1', $q->next($S, $y + ['date' => '2026-01-01']) === '2026-00042');
$t('setCurrent lower rejected', str_contains($throws(fn() => $q->setCurrent($S, 5, $y + ['date' => '2026-01-01'])), 'would repeat'));
$q->setCurrent($S, 5, $y + ['date' => '2026-01-01', 'force' => true]);
$t('setCurrent lower with force', $q->current($S, $y + ['date' => '2026-01-01']) === 5);
$t('setCurrent negative rejected', $throws(fn() => $q->setCurrent($S, -1, $y)) !== '');

// Never-resetting pattern and the settings line
$t('never-resetting series', $q->next("$S.x", ['pattern' => 'X{n:3}']) === 'X001' && $q->next("$S.x", ['pattern' => 'X{n:3}']) === 'X002');
$saved = $q->series;
$q->series = "# comment\n$S.y = S-{n}";
$t('settings line wins over code pattern', $q->patternOf("$S.y", ['pattern' => 'C-{n}']) === 'S-{n}');
$q->series = $saved;
$t('peek without pattern uses the last one', $q->peek("$S.x") === 'X003', $q->peek("$S.x"));
$t('counters() lists the series', count($q->counters($S)) === 2, $q->counters($S));
PHP
)
echo "$OUT"
grep -qE "FAIL|Deprecated|Warning|ERROR|Fatal" <<<"$OUT" && FAIL=1
grep -qE "^  (ok|FAIL)" <<<"$OUT" || { echo "  FAIL  PHP checks did not run"; FAIL=1; }

echo "Concurrency ($PROCS processes × $EACH numbers)"
PAR="$S.par"
WORKER="\$q = \$modules->get('Sequence'); for (\$i = 0; \$i < $EACH; \$i++) echo \$q->next('$PAR', ['pattern' => '{n}']), \"\\n\";"
NUMS=$(for i in $(seq "$PROCS"); do echo "$WORKER" | $PW_PHP index.php --at-stdin 2>&1 & done; wait)
TOTAL=$((PROCS * EACH))
GOT=$(grep -cE '^[0-9]+$' <<<"$NUMS")
UNIQUE=$(grep -E '^[0-9]+$' <<<"$NUMS" | sort -n | uniq | wc -l)
MAX=$(grep -E '^[0-9]+$' <<<"$NUMS" | sort -n | tail -1)
if [[ "$GOT" -eq "$TOTAL" && "$UNIQUE" -eq "$TOTAL" && "$MAX" -eq "$TOTAL" ]]; then
	echo "  ok    $TOTAL numbers, all unique, 1..$TOTAL without gaps"
else
	echo "  FAIL  got $GOT numbers, $UNIQUE unique, max ${MAX:-none} (expected $TOTAL)"
	grep -vE '^[0-9]+$' <<<"$NUMS" | head -5
	FAIL=1
fi

echo "Cleanup"
echo "\$q = \$database->prepare(\"DELETE FROM sequence WHERE name LIKE :n\"); \$q->execute([':n' => '$S%']); echo '  removed ', \$q->rowCount(), \" rows\n\";" | $PW_PHP index.php --at-stdin 2>&1

if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; exit 1; fi
