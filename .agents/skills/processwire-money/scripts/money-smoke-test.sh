#!/usr/bin/env bash
# Test of the Money module: rounding, arithmetic, VAT, document totals, allocation,
# formatting, errors and the Pdf integration.
#
# Usage: money-smoke-test.sh
#
# The checks run through ProcessWire (AgentTools --at-stdin) with explicit options, so they
# pass with any module settings, and change nothing. Run from the ProcessWire root. PW_PHP
# overrides the PHP command ("ddev exec php" is used automatically when .ddev/ exists).

set -uo pipefail

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi

FAIL=0
echo "PHP checks"
OUT=$(cat <<'PHP' | $PW_PHP index.php --at-stdin 2>&1
error_reporting(E_ALL);
if (!$modules->isInstalled('Money')) { echo "  FAIL  Money module is not installed\n"; return; }
$m = $modules->get('Money');
$t = function (string $label, bool $ok, $got = null) {
	echo ($ok ? '  ok    ' : '  FAIL  ') . $label . ($ok ? '' : ' → ' . json_encode($got)) . "\n";
};
$throws = function (callable $fn): string {
	try { $fn(); return ''; } catch (WireException $e) { return $e->getMessage(); }
};
$up = $m->rounding !== 'halfEven';

// Amounts and rounding
$t('decimal rounds to the minor unit', $m->decimal('19.999', 'EUR') === '20.00', $m->decimal('19.999', 'EUR'));
$t('0.1 + 0.2 as float → "0.30"', $m->decimal(0.1 + 0.2, 'EUR') === '0.30', $m->decimal(0.1 + 0.2, 'EUR'));
$t('null and "" are 0', $m->decimal(null, 'EUR') === '0.00' && $m->decimal('', 'EUR') === '0.00');
$t('JPY has no decimals', $m->decimal('1500.5', 'JPY') === ($up ? '1501' : '1500'), $m->decimal('1500.5', 'JPY'));
$t('KWD has 3 decimals', $m->decimal('1', 'KWD') === '1.000', $m->decimal('1', 'KWD'));
$t('lowercase currency accepted', $m->currencyOf('rsd') === 'RSD');
$t('half rounding per setting', $m->decimal('0.125', 'EUR') === ($up ? '0.13' : '0.12'), $m->decimal('0.125', 'EUR'));
$t('negative rounds away from zero (half up)', !$up || $m->decimal('-0.125', 'EUR') === '-0.13', $m->decimal('-0.125', 'EUR'));
$t('multiply rounds once', $m->multiply('0.335', 3, 'EUR') === '1.01', $m->multiply('0.335', 3, 'EUR'));
$t('percent', $m->percent('250.00', '7.5', 'EUR') === '18.75', $m->percent('250.00', '7.5', 'EUR'));
$t('sum', $m->sum(['0.10', '0.20', 0.3], 'EUR') === '0.60', $m->sum(['0.10', '0.20', 0.3], 'EUR'));
$t('compare', $m->compare('1.10', '1.1') === 0 && $m->compare('2', '10') === -1);
$t('of() returns brick Money', (string) $m->of('5', 'EUR') === 'EUR 5.00', (string) $m->of('5', 'EUR'));

// Allocation
$t('split adds up exactly', $m->split('100.00', 3, 'EUR') === ['33.34', '33.33', '33.33'], $m->split('100.00', 3, 'EUR'));
$t('allocate keeps keys', $m->allocate('10', ['a' => 1, 'b' => 1, 'c' => 1], 'EUR') === ['a' => '3.34', 'b' => '3.33', 'c' => '3.33']);
$t('allocate by ratio', $m->allocate('100', [70, 30], 'EUR') === ['70.00', '30.00']);

// VAT
$t('tax', $m->tax('100', 20, 'EUR') === '20.00');
$t('gross', $m->gross('100', 20, 'EUR') === '120.00');
$t('net from gross', $m->net('9.99', 20, 'EUR') === ($up ? '8.32' : '8.33'), $m->net('9.99', 20, 'EUR'));
$t('taxIncluded', $m->taxIncluded('9.99', 20, 'EUR') === ($up ? '1.67' : '1.66'), $m->taxIncluded('9.99', 20, 'EUR'));
$t('net + taxIncluded = gross', $m->sum([$m->net('17.98', 10, 'EUR'), $m->taxIncluded('17.98', 10, 'EUR')], 'EUR') === '17.98');

// Document totals
$items = array_fill(0, 3, ['quantity' => 1, 'price' => '0.33', 'taxRate' => 20]);
$doc = $m->totals($items, ['currency' => 'EUR', 'taxRounding' => 'document']);
$line = $m->totals($items, ['currency' => 'EUR', 'taxRounding' => 'line']);
$t('document: VAT from summed base', $doc['tax'] === '0.20' && $doc['total'] === '1.19', $doc);
$t('line: VAT summed per line', $line['tax'] === '0.21' && $line['total'] === '1.20', $line);
$x = $m->totals([
	['quantity' => 2, 'price' => '45', 'taxRate' => '20.00'],
	['quantity' => '1.5', 'price' => '10', 'discount' => 10, 'taxRate' => 10],
	['price' => 15],
], ['currency' => 'EUR', 'taxRounding' => 'document']);
$t('lines net with quantity and discount', $x['lines'][1]['net'] === '13.50', $x['lines']);
$t('rates normalized and sorted', array_column($x['rates'], 'rate') === ['0', '10', '20'], $x['rates']);
$t('totals add up', $x['net'] === '118.50' && $x['tax'] === '19.35' && $x['total'] === '137.85', $x);
$t('rates in JSON stay a list', str_starts_with(json_encode($x['rates']), '[{'), json_encode($x['rates']));
$in = $m->totals([['quantity' => 2, 'price' => '9.99', 'discount' => 10, 'taxRate' => 20]], ['currency' => 'EUR', 'pricesIncludeTax' => true]);
$t('prices include tax: total is the gross', $in['total'] === '17.98' && $in['tax'] === '3.00' && $in['net'] === '14.98', $in);
$cn = $m->totals([['quantity' => -1, 'price' => '10', 'taxRate' => 20]], ['currency' => 'EUR']);
$t('credit note (negative quantity)', $cn['total'] === '-12.00', $cn);
$t('empty items', $m->totals([], ['currency' => 'EUR'])['total'] === '0.00');

// Formatting
$f = ['decimalPoint' => ',', 'thousandsSep' => '.', 'currencyDisplay' => 'code', 'currencyPosition' => 'after'];
$t('format', $m->format('1234567.891', 'EUR', $f) === '1.234.567,89 EUR', $m->format('1234567.891', 'EUR', $f));
$t('format negative', $m->format('-0.5', 'EUR', $f) === '-0,50 EUR', $m->format('-0.5', 'EUR', $f));
$t('format multibyte separator', $m->format('1234567', 'EUR', ['thousandsSep' => "\u{00A0}"] + $f) === "1\u{00A0}234\u{00A0}567,00 EUR");
$s = $m->format('1234.5', 'USD', ['decimalPoint' => '.', 'thousandsSep' => ',', 'currencyDisplay' => 'symbol', 'currencyPosition' => 'before']);
$t('format symbol before', $s === '$ 1,234.50', $s);
$t('format JPY', $m->format(1500, 'JPY', $f) === '1.500 JPY', $m->format(1500, 'JPY', $f));
$t('format no currency', $m->format('5', 'EUR', ['currencyDisplay' => 'none'] + $f) === '5,00');

// Errors
$t('localized input rejected', str_contains($throws(fn() => $m->decimal('1,5')), 'not an exact decimal'));
$t('unknown currency rejected', str_contains($throws(fn() => $m->decimal('1', 'XXY')), 'unknown currency'));
$t('negative tax rate rejected', $throws(fn() => $m->totals([['price' => 1, 'taxRate' => -5]])) !== '');
$t('bad taxRounding rejected', $throws(fn() => $m->totals([], ['taxRounding' => 'x'])) !== '');
$t('INF rejected', $throws(fn() => $m->decimal(INF)) !== '');
$t('of() does not convert currencies', $throws(fn() => $m->of($m->of('1', 'EUR'), 'USD')) !== '');

// Pdf integration
if ($modules->isInstalled('Pdf')) {
	$p = $modules->get('Pdf')->totals([['quantity' => 3, 'price' => '0.335', 'taxRate' => 20]], 'EUR');
	$t('Pdf::totals() uses Money', $p['net'] === '1.01' && isset($p['rates']), $p);
}
PHP
)
echo "$OUT"
grep -qE "FAIL|Deprecated|Warning|ERROR" <<<"$OUT" && FAIL=1
grep -qE "^  (ok|FAIL)" <<<"$OUT" || { echo "  FAIL  PHP checks did not run"; FAIL=1; }

if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; exit 1; fi
