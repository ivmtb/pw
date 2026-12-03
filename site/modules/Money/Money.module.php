<?php

namespace ProcessWire;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Brick\Money\Currency;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\Money as BrickMoney;

/**
 * Money
 *
 * Exact money arithmetic for business modules: amounts, VAT, document totals, allocation and
 * formatting, with brick/money. Amounts go in and come out as decimal strings ("1234.50"),
 * the same as FieldtypeDecimal values and JsonApi output, so floats never touch money.
 * Utility module: no schema, no endpoints.
 *
 *   Money.module.php   module class (this file)
 *   Money.config.php   settings: default currency, rounding, VAT rounding, formatting
 *   composer.json      brick/money, used only to update vendor/
 *   vendor/            brick/money + brick/math, committed
 *
 * Usage
 * ─────────────────────────────────────────────────────────────────────
 *   $money = $modules->get('Money');
 *   $money->decimal('19.999');                       // "20.00" (default currency, its scale)
 *   $money->multiply('12.90', 3);                    // "38.70"
 *   $money->tax('100.00', 20);                       // "20.00"
 *   $money->net('120.00', 20);                       // "100.00" (from a price that includes VAT)
 *   $money->split('100.00', 3);                      // ["33.34", "33.33", "33.33"]
 *   $totals = $money->totals($items);                // net, tax per rate, total of line items
 *   $money->format('1234.5', 'EUR');                 // "1.234,50 EUR" (settings)
 *   $page->total = $totals['total']; $page->save();  // FieldtypeDecimal takes the string as is
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $currency Default ISO 4217 currency code, e.g. 'EUR', 'RSD'
 * @property string $rounding 'halfUp' (commercial, default) or 'halfEven' (banker's)
 * @property string $taxRounding 'document' (VAT per rate from the summed base, EN 16931) or 'line' (VAT per line, summed)
 * @property string $decimalPoint Decimal point used by format()
 * @property string $thousandsSep Thousands separator used by format()
 * @property string $currencyDisplay 'code' (EUR), 'symbol' (€) or 'none'
 * @property string $currencyPosition 'after' (1.234,50 EUR) or 'before' (EUR 1.234,50)
 *
 */
class Money extends WireData implements Module, ConfigurableModule {

	/** @var array<string, string> Currency symbols looked up by symbol() */
	protected array $symbols = [];

	public static function getModuleInfo(): array {
		return [
			'title' => 'Money',
			'version' => 100,
			'summary' => 'Exact money arithmetic: amounts, VAT, document totals, allocation and formatting (brick/money)',
			'author' => 'Ivan Milincic',
			'icon' => 'money',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	public function __construct() {
		parent::__construct();
		$this->loadVendor();
	}

	// ─── Amounts ──────────────────────────────────────────────────────────

	/**
	 * A brick/money Money object, rounded to the currency's minor unit
	 *
	 * For the library's full API (comparisons, conversion, allocation with remainders).
	 * The other methods of this module return decimal strings.
	 *
	 * @param mixed $amount Decimal string ("1234.50"), int, float, BigNumber or Money; null and '' are 0
	 * @param string|null $currency ISO code, default: module setting
	 * @return BrickMoney
	 * @throws WireException Invalid amount or unknown currency
	 *
	 */
	public function of(mixed $amount, ?string $currency = null): BrickMoney {
		if ($amount instanceof BrickMoney) {
			if ($currency === null || $amount->getCurrency()->is($this->currencyOf($currency))) return $amount;
			throw new WireException('Money: of() does not convert ' . $amount->getCurrency() . ' to ' . $this->currencyOf($currency));
		}
		$currency = $this->currencyOf($currency);
		return BrickMoney::of($this->round($amount, $currency), $currency);
	}

	/**
	 * Amount rounded to the currency's minor unit, as a decimal string
	 *
	 * For saving to a FieldtypeDecimal field and for API output: "1234.50", "-3.00", "500" (JPY).
	 *
	 * @param mixed $amount
	 * @param string|null $currency ISO code, default: module setting
	 * @return string
	 * @throws WireException Invalid amount or unknown currency
	 *
	 */
	public function decimal(mixed $amount, ?string $currency = null): string {
		return (string) $this->round($amount, $this->currencyOf($currency));
	}

	/**
	 * Sum of amounts, each rounded to the minor unit first
	 *
	 * @param iterable $amounts
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function sum(iterable $amounts, ?string $currency = null): string {
		$currency = $this->currencyOf($currency);
		$sum = BigDecimal::zero();
		foreach ($amounts as $amount) $sum = $sum->plus($this->round($amount, $currency));
		return (string) $this->round($sum, $currency);
	}

	/**
	 * Amount × factor, rounded once at the end (quantity × unit price, exchange rate…)
	 *
	 * @param mixed $amount
	 * @param mixed $factor Decimal string, int or float, e.g. a quantity "2.5"
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function multiply(mixed $amount, mixed $factor, ?string $currency = null): string {
		return (string) $this->round($this->number($amount)->multipliedBy($this->number($factor)), $this->currencyOf($currency));
	}

	/**
	 * Percentage of an amount: `percent('250.00', 10)` → "25.00" (discounts, commissions, deposits)
	 *
	 * @param mixed $amount
	 * @param mixed $percent e.g. 10, "7.5"
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function percent(mixed $amount, mixed $percent, ?string $currency = null): string {
		return (string) $this->round($this->ofPercent($amount, $percent), $this->currencyOf($currency));
	}

	/**
	 * Compare two amounts: -1 when $a < $b, 0 when equal, 1 when $a > $b
	 *
	 * @param mixed $a
	 * @param mixed $b
	 * @return int
	 *
	 */
	public function compare(mixed $a, mixed $b): int {
		return $this->number($a)->compareTo($this->number($b));
	}

	/**
	 * Split an amount into parts that add up to it exactly: `split('100.00', 3)` → ["33.34", "33.33", "33.33"]
	 *
	 * The leftover minor units go to the first parts (installments, shared costs).
	 *
	 * @param mixed $amount
	 * @param int $parts At least 1
	 * @param string|null $currency
	 * @return string[]
	 *
	 */
	public function split(mixed $amount, int $parts, ?string $currency = null): array {
		if ($parts < 1) throw new WireException('Money: split() needs at least 1 part');
		return $this->allocate($amount, array_fill(0, $parts, 1), $currency);
	}

	/**
	 * Allocate an amount by integer ratios, adding up to it exactly
	 *
	 * `allocate('100.00', [70, 30])` → ["70.00", "30.00"]; `allocate('10.00', [1, 1, 1])` → ["3.34", "3.33", "3.33"].
	 * Keys of $ratios are kept.
	 *
	 * @param mixed $amount
	 * @param int[] $ratios Non-negative, at least one above 0
	 * @param string|null $currency
	 * @return string[]
	 *
	 */
	public function allocate(mixed $amount, array $ratios, ?string $currency = null): array {
		if (!$ratios || array_sum($ratios) <= 0 || min($ratios) < 0) {
			throw new WireException('Money: allocate() needs non-negative ratios with at least one above 0');
		}
		$parts = $this->of($amount, $currency)->allocate(...array_map('intval', array_values($ratios)));
		return array_combine(array_keys($ratios), array_map(fn(BrickMoney $part) => (string) $part->getAmount(), $parts));
	}

	// ─── VAT ──────────────────────────────────────────────────────────────

	/**
	 * VAT on a net amount: `tax('100.00', 20)` → "20.00"
	 *
	 * @param mixed $net
	 * @param mixed $rate Percent, e.g. 20, "8.5"
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function tax(mixed $net, mixed $rate, ?string $currency = null): string {
		$currency = $this->currencyOf($currency);
		return (string) $this->round($this->ofPercent($this->round($net, $currency), $rate), $currency);
	}

	/**
	 * Net amount plus VAT: `gross('100.00', 20)` → "120.00"
	 *
	 * @param mixed $net
	 * @param mixed $rate Percent
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function gross(mixed $net, mixed $rate, ?string $currency = null): string {
		$currency = $this->currencyOf($currency);
		$net = $this->round($net, $currency);
		return (string) $net->plus($this->tax($net, $rate, $currency));
	}

	/**
	 * VAT contained in a price that includes it: `taxIncluded('120.00', 20)` → "20.00"
	 *
	 * @param mixed $gross
	 * @param mixed $rate Percent
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function taxIncluded(mixed $gross, mixed $rate, ?string $currency = null): string {
		$currency = $this->currencyOf($currency);
		return (string) $this->round($this->includedTax($this->round($gross, $currency), $rate), $currency);
	}

	/**
	 * Net amount of a price that includes VAT: `net('120.00', 20)` → "100.00" (retail prices)
	 *
	 * @param mixed $gross
	 * @param mixed $rate Percent
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function net(mixed $gross, mixed $rate, ?string $currency = null): string {
		$currency = $this->currencyOf($currency);
		$gross = $this->round($gross, $currency);
		return (string) $gross->minus($this->taxIncluded($gross, $rate, $currency));
	}

	/**
	 * Totals of invoice, offer or order line items
	 *
	 * Each item: `quantity` (default 1, may be decimal or negative), `price` (unit price, net
	 * unless `pricesIncludeTax`), optional `discount` (percent) and `taxRate` (percent).
	 * Line amounts are rounded to the minor unit. VAT per rate is computed from the summed
	 * base of that rate (`taxRounding` 'document', EN 16931 and e-invoicing systems) or as the
	 * sum of the rounded line VAT ('line'), per the module setting or option.
	 *
	 * All amounts are decimal strings. Rates are normalized ("20", "8.5") and sorted. PHP
	 * turns rate keys like "20" into ints, so a JSON consumer reads `rates` (a list), not `taxes`.
	 *
	 * @param array $items
	 * @param array $options
	 *  - `currency` (string): ISO code, default: module setting
	 *  - `taxRounding` (string): 'document' or 'line', default: module setting
	 *  - `pricesIncludeTax` (bool): item prices include VAT (retail), default false
	 * @return array
	 *  - `lines`: per item key, ['net', 'tax', 'total']
	 *  - `net`: sum of net amounts
	 *  - `rates`: list of ['rate', 'base' (net taxed at the rate), 'tax'], lowest rate first
	 *  - `taxes`: rate => VAT at that rate (for templates)
	 *  - `tax`: sum of VAT
	 *  - `total`: net + tax (amount due)
	 *  - `currency`: ISO code the amounts are rounded for
	 * @throws WireException Invalid amount, rate, option or currency
	 *
	 */
	public function totals(array $items, array $options = []): array {
		$currency = $this->currencyOf($options['currency'] ?? null);
		$taxRounding = $options['taxRounding'] ?? ($this->taxRounding ?: 'document');
		if (!in_array($taxRounding, ['document', 'line'], true)) {
			throw new WireException("Money: taxRounding must be 'document' or 'line', got '$taxRounding'");
		}
		$inclusive = (bool) ($options['pricesIncludeTax'] ?? false);
		$zero = $this->round(0, $currency);

		$lines = [];
		$byRate = []; // rate => ['amount' => summed net (or gross when inclusive), 'net' => Σ line net, 'tax' => Σ line tax]
		foreach ($items as $key => $item) {
			if (!is_array($item)) throw new WireException("Money: line item '$key' must be an array");
			$rate = $this->rateKey($item['taxRate'] ?? 0);
			$amount = $this->number($item['quantity'] ?? 1)->multipliedBy($this->number($item['price'] ?? 0));
			$discount = $this->number($item['discount'] ?? 0);
			if (!$discount->isZero()) $amount = $amount->minus($this->ofPercent($amount, $discount));
			$amount = $this->round($amount, $currency);
			if ($inclusive) {
				$tax = $this->round($this->includedTax($amount, $rate), $currency);
				$net = $amount->minus($tax);
			} else {
				$net = $amount;
				$tax = $this->round($this->ofPercent($net, $rate), $currency);
			}
			$lines[$key] = ['net' => (string) $net, 'tax' => (string) $tax, 'total' => (string) $net->plus($tax)];
			$byRate[$rate] ??= ['amount' => $zero, 'net' => $zero, 'tax' => $zero];
			$byRate[$rate]['amount'] = $byRate[$rate]['amount']->plus($amount);
			$byRate[$rate]['net'] = $byRate[$rate]['net']->plus($net);
			$byRate[$rate]['tax'] = $byRate[$rate]['tax']->plus($tax);
		}
		uksort($byRate, fn($a, $b) => BigDecimal::of($a)->compareTo($b));

		$result = ['lines' => $lines, 'net' => $zero, 'rates' => [], 'taxes' => [], 'tax' => $zero, 'total' => $zero, 'currency' => $currency];
		foreach ($byRate as $rate => $sums) {
			if ($taxRounding === 'line') {
				[$base, $tax] = [$sums['net'], $sums['tax']];
			} elseif ($inclusive) {
				$tax = $this->round($this->includedTax($sums['amount'], $rate), $currency);
				$base = $sums['amount']->minus($tax);
			} else {
				$base = $sums['amount'];
				$tax = $this->round($this->ofPercent($base, $rate), $currency);
			}
			$result['rates'][] = ['rate' => (string) $rate, 'base' => (string) $base, 'tax' => (string) $tax];
			$result['taxes'][$rate] = (string) $tax;
			$result['net'] = $result['net']->plus($base);
			$result['tax'] = $result['tax']->plus($tax);
		}
		$result['total'] = (string) $result['net']->plus($result['tax']);
		$result['net'] = (string) $result['net'];
		$result['tax'] = (string) $result['tax'];
		return $result;
	}

	// ─── Formatting ───────────────────────────────────────────────────────

	/**
	 * Format an amount for display: "1.234,50 EUR", "€ 1,234.50", "-12,00 RSD"
	 *
	 * Rounded to the currency's minor unit, with the separators, currency display and
	 * position from the settings. Front ends format with Intl.NumberFormat instead; this is
	 * for PDFs, emails, exports and messages.
	 *
	 * @param mixed $amount
	 * @param string|null $currency ISO code, default: module setting
	 * @param array $options Override settings for this call: `decimalPoint`, `thousandsSep`,
	 *  `currencyDisplay` ('code', 'symbol', 'none'), `currencyPosition` ('after', 'before'), `decimals` (int)
	 * @return string
	 *
	 */
	public function format(mixed $amount, ?string $currency = null, array $options = []): string {
		$currency = $this->currencyOf($currency);
		$scale = $options['decimals'] ?? $this->scale($currency);
		$value = $this->number($amount)->toScale((int) $scale, $this->roundingMode());
		$number = $this->formatNumber($value, $options['decimalPoint'] ?? $this->decimalPoint ?? ',', $options['thousandsSep'] ?? $this->thousandsSep ?? '.');

		$display = $options['currencyDisplay'] ?? ($this->currencyDisplay ?: 'code');
		$label = match ($display) {
			'none' => '',
			'symbol' => $this->symbol($currency),
			default => $currency,
		};
		if ($label === '') return $number;
		return ($options['currencyPosition'] ?? $this->currencyPosition) === 'before' ? "$label $number" : "$number $label";
	}

	/**
	 * Currency symbol ("€", "$", "£"), or the code when it has no common symbol ("RSD", "CHF")
	 *
	 * @param string|null $currency
	 * @return string
	 *
	 */
	public function symbol(?string $currency = null): string {
		$currency = $this->currencyOf($currency);
		if (isset($this->symbols[$currency])) return $this->symbols[$currency];
		$symbol = $currency;
		if (class_exists('\NumberFormatter')) {
			$formatter = new \NumberFormatter("en@currency=$currency", \NumberFormatter::CURRENCY);
			$symbol = $formatter->getSymbol(\NumberFormatter::CURRENCY_SYMBOL) ?: $currency;
		}
		return $this->symbols[$currency] = $symbol;
	}

	// ─── Currencies and settings ──────────────────────────────────────────

	/**
	 * Validated ISO 4217 code: the given one (case-insensitive) or the default currency
	 *
	 * @param string|null $currency
	 * @return string e.g. 'EUR'
	 * @throws WireException Unknown currency
	 *
	 */
	public function currencyOf(?string $currency = null): string {
		$code = strtoupper(trim((string) ($currency ?? '')));
		if ($code === '') $code = strtoupper(trim((string) $this->currency)) ?: 'EUR';
		try {
			return Currency::of($code)->getCurrencyCode();
		} catch (UnknownCurrencyException $e) {
			throw new WireException("Money: unknown currency '$code'");
		}
	}

	/**
	 * Decimal places of a currency: 2 for EUR and RSD, 0 for JPY, 3 for KWD
	 *
	 * @param string|null $currency
	 * @return int
	 *
	 */
	public function scale(?string $currency = null): int {
		return Currency::of($this->currencyOf($currency))->getDefaultFractionDigits();
	}

	/**
	 * Exact decimal of any accepted amount, not rounded (for your own brick/math arithmetic)
	 *
	 * @param mixed $value Decimal string, int, float, BigNumber or Money; null and '' are 0
	 * @return BigDecimal
	 * @throws WireException Not a number
	 *
	 */
	public function number(mixed $value): BigDecimal {
		if ($value instanceof BrickMoney) return $value->getAmount();
		if ($value === null || $value === '') return BigDecimal::zero();
		if (is_float($value)) {
			if (!is_finite($value)) throw new WireException('Money: amount is not a finite number');
			$value = rtrim(rtrim(sprintf('%.14F', $value), '0'), '.');
		}
		if (is_string($value)) $value = trim($value);
		if (!$value instanceof BigNumber && !is_int($value) && !is_string($value)) {
			throw new WireException('Money: amount must be a decimal string, int, float or BigNumber, got ' . get_debug_type($value));
		}
		try {
			return BigDecimal::of($value);
		} catch (MathException $e) {
			throw new WireException("Money: '$value' is not an exact decimal number (use a dot as decimal point)");
		}
	}

	/**
	 * Rounding mode from the settings
	 *
	 * @return RoundingMode
	 *
	 */
	public function roundingMode(): RoundingMode {
		return $this->rounding === 'halfEven' ? RoundingMode::HALF_EVEN : RoundingMode::HALF_UP;
	}

	// ─── Internals ────────────────────────────────────────────────────────

	/**
	 * Round an amount (exact decimal or fraction) to the currency's minor unit
	 *
	 */
	protected function round(mixed $amount, string $currency): BigDecimal {
		$value = $amount instanceof BigRational ? $amount : $this->number($amount);
		return $value->toScale(Currency::of($currency)->getDefaultFractionDigits(), $this->roundingMode());
	}

	/**
	 * Exact amount × percent / 100, not rounded
	 *
	 */
	protected function ofPercent(mixed $amount, mixed $percent): BigDecimal {
		return $this->number($amount)->multipliedBy($this->number($percent))->exactlyDividedBy(100);
	}

	/**
	 * Exact VAT contained in a gross amount: gross × rate / (100 + rate), not rounded
	 *
	 */
	protected function includedTax(BigDecimal $gross, mixed $rate): BigRational {
		$rate = $this->number($rate);
		return $gross->toBigRational()->multipliedBy($rate)->dividedBy($rate->plus(100));
	}

	/**
	 * Normalized key of a tax rate: 20, "20.00" and 20.0 all give "20"; "8.50" gives "8.5"
	 *
	 */
	protected function rateKey(mixed $rate): string {
		$rate = $this->number($rate);
		if ($rate->isNegative()) throw new WireException("Money: tax rate can't be negative ($rate)");
		return (string) $rate->stripTrailingZeros();
	}

	/**
	 * Group the digits of a rounded decimal without float conversion
	 *
	 */
	protected function formatNumber(BigDecimal $value, string $decimalPoint, string $thousandsSep): string {
		[$int, $fraction] = array_pad(explode('.', (string) $value->abs(), 2), 2, '');
		$int = implode($thousandsSep, array_reverse(array_map('strrev', str_split(strrev($int), 3))));
		$sign = $value->isNegative() ? '-' : '';
		return $sign . $int . ($fraction === '' ? '' : $decimalPoint . $fraction);
	}

	/**
	 * Load brick/money from this module's vendor folder
	 *
	 * @throws WireException When vendor/ is missing
	 *
	 */
	protected function loadVendor(): void {
		if (class_exists(BrickMoney::class)) return;
		$autoload = __DIR__ . '/vendor/autoload.php';
		if (!is_file($autoload)) {
			throw new WireException('Money: vendor/ is missing. Run composer install --no-dev in site/modules/Money/');
		}
		require_once $autoload;
	}
}
