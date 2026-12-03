#!/usr/bin/env bash
# Test of the Spreadsheet module: XLSX/CSV writing and reading, column types, Pages as rows,
# formula safety, encodings, format detection, and import (dry run, commit, rollback).
#
# Usage: spreadsheet-smoke-test.sh
#
# The checks run through ProcessWire (AgentTools --at-stdin) with explicit options, so they
# pass with any module settings, and save nothing (the rollback check writes cache rows in a
# transaction that is rolled back). Run from the ProcessWire root. PW_PHP overrides the PHP
# command ("ddev exec php" is used automatically when .ddev/ exists).

set -uo pipefail

if [[ ! -f index.php ]]; then echo "Run from the ProcessWire root (where index.php is)." >&2; exit 2; fi
if [[ -z "${PW_PHP:-}" ]]; then [[ -d .ddev ]] && PW_PHP="ddev exec php" || PW_PHP="php"; fi

FAIL=0
echo "PHP checks"
OUT=$(cat <<'PHP' | $PW_PHP index.php --at-stdin 2>&1
error_reporting(E_ALL);
if (!$modules->isInstalled('Spreadsheet')) { echo "  FAIL  Spreadsheet module is not installed\n"; return; }
$s = $modules->get('Spreadsheet');
$t = function (string $label, bool $ok, $got = null) {
	echo ($ok ? '  ok    ' : '  FAIL  ') . $label . ($ok ? '' : ' → ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n";
};
$throws = function (callable $fn): string {
	try { $fn(); return ''; } catch (WireException $e) { return $e->getMessage(); }
};
$dir = $files->tempDir('SpreadsheetTest')->get();
$tmp = function (string $name, string $contents) use ($dir) { file_put_contents($dir . $name, $contents); return $dir . $name; };
$rows = fn(string $file, array $o = []) => iterator_to_array($s->read($file, $o));
$xlsxOpt = ['dateFormat' => 'dd.mm.yyyy', 'dateTimeFormat' => 'dd.mm.yyyy hh:mm'];
$csvOpt = ['format' => 'csv', 'csvDelimiter' => ',', 'csvDecimalPoint' => '.'];

$data = [
	['name' => 'Ana', 'code' => '00123', 'qty' => 3, 'total' => '1234.50', 'day' => '2026-12-03', 'at' => '2026-12-03 14:30', 'paid' => true, 'note' => '=HYPERLINK("x")'],
	['name' => 'Đorđe Čavić', 'code' => '7', 'qty' => '2.5', 'total' => '-3.00', 'day' => 1764763200, 'at' => null, 'paid' => false, 'note' => '-oops'],
];
$cols = [
	'name' => 'Name',
	'code' => ['label' => 'Code', 'type' => 'string'],
	'qty' => ['label' => 'Qty', 'type' => 'number'],
	'total' => ['label' => 'Total', 'type' => 'money', 'currency' => 'EUR'],
	'day' => ['label' => 'Day', 'type' => 'date'],
	'at' => ['label' => 'At', 'type' => 'datetime'],
	'paid' => ['label' => 'Paid', 'type' => 'boolean'],
	'note' => 'Note',
	['label' => 'Upper', 'value' => fn($r) => mb_strtoupper($r['name'])],
];

// XLSX round trip
$x = $s->write($data, $cols, $xlsxOpt + ['sheet' => 'Test: list?']);
$t('write() returns an .xlsx path', str_ends_with($x, '.xlsx') && is_file($x), $x);
$t('detectFormat xlsx', $s->detectFormat($x) === 'xlsx');
$r = $rows($x);
$t('lines start at 2 (header is 1)', array_keys($r) === [2, 3], array_keys($r));
$a = $r[2]; $b = $r[3];
$t('Unicode kept', $b['Name'] === 'Đorđe Čavić', $b['Name']);
$t('string column keeps leading zeros', $a['Code'] === '00123', $a['Code']);
$t('money as number, read back exact', $a['Total'] === '1234.5' && $b['Total'] === -3, [$a['Total'], $b['Total']]);
$t('date column: date only', $a['Day'] === '2026-12-03' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $b['Day']) === 1, [$a['Day'], $b['Day']]);
$t('datetime column', $a['At'] === '2026-12-03 14:30:00' && $b['At'] === null, [$a['At'], $b['At']]);
$t('boolean as Yes/No', $a['Paid'] === 'Yes' && $b['Paid'] === 'No', [$a['Paid'], $b['Paid']]);
$t('XLSX: formula text stays text', $a['Note'] === '=HYPERLINK("x")', $a['Note']);
$t('value callable', $a['Upper'] === 'ANA', $a['Upper']);
$zip = new \ZipArchive(); $zip->open($x);
$xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
$wb = (string) $zip->getFromName('xl/workbook.xml');
$styles = (string) $zip->getFromName('xl/styles.xml');
$zip->close();
$t('number column writes numbers', $a['Qty'] === 3 && $b['Qty'] === '2.5' && preg_match('/<c r="C3"[^>]*><v>2.5<\/v>/', $xml) === 1, [$a['Qty'], $b['Qty']]);
$t('XLSX: no formula cells', !str_contains($xml, '<f>'));
$t('XLSX: header frozen', str_contains($xml, 'state="frozen"') && str_contains($xml, 'ySplit="1"'));
$t('XLSX: autofilter over data', str_contains($xml, '<autoFilter ref="A1:I3"/>'), $xml);
$t('XLSX: column widths set', substr_count($xml, '<col ') === 9);
$t('XLSX: sheet name cleaned', str_contains($wb, 'name="Test  list"'), $wb);
$t('XLSX: date and money formats', str_contains($styles, 'dd.mm.yyyy') && str_contains($styles, '#,##0.00 &quot;EUR&quot;'), $styles);

// CSV
$c = $s->write($data, $cols, $csvOpt);
$text = file_get_contents($c);
$t('CSV has a UTF-8 BOM', str_starts_with($text, "\xEF\xBB\xBF"));
$t('detectFormat csv', $s->detectFormat($c) === 'csv');
$t('CSV: formula text guarded', str_contains($text, "\"'=HYPERLINK(\"\"x\"\")\"") && str_contains($text, "'-oops"), $text);
$t('CSV: money with currency decimals', str_contains($text, ',1234.50,') && str_contains($text, ',-3.00,'), $text);
$t('CSV: dates ISO', str_contains($text, ',2026-12-03,"2026-12-03 14:30:00",'), $text);
$eu = file_get_contents($s->write($data, $cols, ['csvDelimiter' => ';', 'csvDecimalPoint' => ','] + $csvOpt));
$t('CSV: semicolon and decimal comma', str_contains($eu, ';1234,50;') && str_contains($eu, ';2,5;'), $eu);
$cr = $rows($c);
$t('CSV read back', $cr[2]['Code'] === '00123' && $cr[3]['Name'] === 'Đorđe Čavić', $cr);
$t('CSV delimiter detected', $rows($tmp('semi.csv', "A;B\n1;x\n"))[2] === ['A' => '1', 'B' => 'x']);
$t('CSV tab detected', $rows($tmp('tab.csv', "A\tB\n1\tx\n"))[2] === ['A' => '1', 'B' => 'x']);
$win = $tmp('win.csv', iconv('UTF-8', 'Windows-1250', "Ime;Grad\nĐorđe;Čačak\n"));
$t('Windows-1250 CSV converted', $rows($win, ['csvEncoding' => 'Windows-1250'])[2] === ['Ime' => 'Đorđe', 'Grad' => 'Čačak'], $rows($win, ['csvEncoding' => 'Windows-1250']));

// Reading details
$f = $tmp('read.csv', "  Full  Name ,E-MAIL,,Qty\n  Ana\u{00A0} ,a@x.rs,ignored,\n,,,\nBob,b@x.rs,,2\n");
$rr = $rows($f, ['columns' => ['full name' => 'name', 'e-mail' => 'email']]);
$t('header mapping ignores case and spaces', array_keys($rr[2]) === ['name', 'email', 'Qty'], $rr);
$t('values trimmed, empty → null', $rr[2]['name'] === 'Ana' && $rr[2]['Qty'] === null, $rr[2]);
$t('empty rows skipped, line numbers kept', array_keys($rr) === [2, 4], array_keys($rr));
$t('headers()', $s->headers($f) === ['Full  Name', 'E-MAIL', 'Qty'], $s->headers($f));
$t('old .xls rejected', str_contains($throws(fn() => $s->detectFormat($tmp('old.bin', "\xD0\xCF\x11\xE0xxxx"))), '.xls'));
$t('missing sheet rejected', $throws(fn() => $rows($x, ['sheet' => 5])) !== '');
$t('unknown column type rejected', str_contains($throws(fn() => $s->write([], ['a' => ['type' => 'nope']])), 'unknown column type'));
$t('ods cannot be written', $throws(fn() => $s->write([], ['a' => 'A'], ['format' => 'ods'])) !== '');

// Pages as rows
$p = $users->get('name=guest');
$pr = $rows($s->write([$p], ['name' => 'Name', 'roles' => 'Roles', 'id' => ['label' => 'ID', 'type' => 'integer'], 'created' => ['label' => 'Created', 'type' => 'date']], $xlsxOpt));
$t('Page rows: fields, PageArray, ints, dates', $pr[2]['Name'] === 'guest' && $pr[2]['Roles'] === 'guest' && $pr[2]['ID'] === $p->id && $pr[2]['Created'] === date('Y-m-d', $p->created), $pr);
$e = $rows($s->write([], ['a' => 'A', 'b' => 'B'], $xlsxOpt));
$t('empty export has only the header', $e === [] && $s->headers($s->write([], ['a' => 'A', 'b' => 'B'], $xlsxOpt)) === ['A', 'B']);

// Import
$opts = [
	'columns' => ['Name' => 'name', 'E-mail' => 'email', 'Qty' => 'qty'],
	'rules' => ['name' => 'required|max:20', 'email' => 'required|email', 'qty' => 'integer|min:0'],
	'distinct' => ['email'],
];
$bad = $tmp('bad.csv', "Name;e-mail;Qty\nAna;ana@x.rs;3\n;bad;x\n\nBob; ANA@x.rs ;2\n");
$rep = $s->import($bad, $opts);
$t('dry run: counts', $rep['ok'] === false && $rep['rows'] === 3 && $rep['valid'] === 1 && $rep['invalid'] === 2, $rep);
$t('dry run: errors per line and field', $rep['errors'][0]['line'] === 3 && isset($rep['errors'][0]['errors']['name'], $rep['errors'][0]['errors']['email'], $rep['errors'][0]['errors']['qty']), $rep['errors']);
$t('distinct within the file', ($rep['errors'][1] ?? null) === ['line' => 5, 'errors' => ['email' => 'Same value as line 2']], $rep['errors']);
$t('maxErrors limits the list', count($s->import($bad, $opts + ['maxErrors' => 1])['errors']) === 1);
$miss = $s->import($tmp('miss.csv', "Name,Qty\nAna,1\n"), $opts);
$t('missing required column', $miss['ok'] === false && str_contains($miss['message'], 'E-mail'), $miss);
$good = $tmp('good.csv', "Name,E-mail,Qty\nAna,ana@x.rs,3\nBob,bob@x.rs,\nCid,cid@x.rs,7\n");
$dry = $s->import($good, $opts);
$t('dry run of a valid file saves nothing', $dry['ok'] && !$dry['committed'] && $dry['saved'] === 0 && $dry['rows'] === 3, $dry);
$t('commit needs save', $throws(fn() => $s->import($good, $opts + ['commit' => true])) !== '');
$saved = [];
$com = $s->import($good, $opts + ['commit' => true, 'save' => function ($d, $l) use (&$saved) { $saved[$l] = $d; }]);
$t('commit saves every row', $com['ok'] && $com['committed'] && $com['saved'] === 3, $com);
$t('save gets validated, cast data', $saved[2] === ['name' => 'Ana', 'email' => 'ana@x.rs', 'qty' => 3] && $saved[3]['qty'] === null, $saved);
$t('bad file is not committed', $s->import($bad, $opts + ['commit' => true, 'save' => fn() => null])['committed'] === false);
$key = 'spreadsheet-smoke-' . getmypid();
$rb = $s->import($good, $opts + ['commit' => true, 'save' => function ($d, $l) use ($cache, $key) {
	$cache->save("$key-$l", 'x');
	if ($l === 4) throw new WireException('Stop here');
}]);
$t('failed save rolls back', !$rb['ok'] && $rb['saved'] === 0 && $rb['errors'][0] === ['line' => 4, 'errors' => ['_row' => 'Stop here']] && $cache->get("$key-2") === null, $rb);
$cache->delete("$key-*");
$pre = $s->import($good, $opts + ['prepare' => function ($r, $l) { if ($l === 3) throw new WireException('Unknown group'); $r['name'] = strtoupper($r['name']); return $r; }]);
$t('prepare changes rows and fails rows', $pre['invalid'] === 1 && $pre['errors'][0]['errors'] === ['_row' => 'Unknown group'], $pre);
$t('maxRows rejects large files', !$s->import($good, $opts + ['maxRows' => 2])['ok']);
$t('file without data rows', !$s->import($tmp('h.csv', "Name,E-mail\n"), $opts)['ok']);
$xi = $s->write([['name' => 'Ana', 'email' => 'a@x.rs', 'qty' => 1]], ['name' => 'Name', 'email' => 'E-mail', 'qty' => 'Qty'], $xlsxOpt);
$t('import from XLSX', $s->import($xi, $opts)['ok']);
PHP
)
echo "$OUT"
grep -qE "FAIL|Deprecated|Warning|ERROR|Fatal" <<<"$OUT" && FAIL=1
grep -qE "^  (ok|FAIL)" <<<"$OUT" || { echo "  FAIL  PHP checks did not run"; FAIL=1; }

if [[ $FAIL -eq 0 ]]; then echo "All checks passed."; else echo "Some checks FAILED."; exit 1; fi
