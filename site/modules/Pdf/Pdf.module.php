<?php

namespace ProcessWire;

/**
 * Pdf
 *
 * Generates PDF files from PHP/HTML templates with mPDF, for use by other modules
 * (invoices, offers, reports…). Utility module: no schema, no endpoints.
 *
 *   Pdf.module.php     module class (this file)
 *   Pdf.config.php     defaults: paper format, font, date and number format
 *   composer.json      mpdf/mpdf, used only to update vendor/
 *   vendor/            mPDF, committed (fonts trimmed to DejaVu and Free*)
 *   fonts/             Liberation Sans (Arial-compatible, SIL OFL), the default font
 *   templates/         built-in templates: default, invoice, offer (+ _base.css)
 *
 * Usage
 * ─────────────────────────────────────────────────────────────────────
 *   $pdf = $modules->get('Pdf');
 *   $bytes = $pdf->render('invoice', $data);                    // built-in or site/pdf/ template
 *   $bytes = $pdf->render(__DIR__ . '/pdf/order.php', $data);    // any template file
 *   $pdf->save('offer', $data, $config->paths->cache . 'offer.pdf');
 *   return $pdf->response($bytes, 'invoice-42.pdf');             // from an ApiRouter endpoint
 *
 * Copyright 2026 by Ivan Milincic
 *
 * @author Ivan Milincic
 *
 * @property string $format Default paper format, e.g. 'A4', 'Letter', 'A4-L' (landscape)
 * @property string $font Default font family (mPDF name), e.g. 'liberationsans' (Arial metrics)
 * @property int|float $marginTop Page margin in mm (grows automatically to fit a header)
 * @property int|float $marginRight Page margin in mm
 * @property int|float $marginBottom Page margin in mm (grows automatically to fit a footer)
 * @property int|float $marginLeft Page margin in mm
 * @property int|float $marginHeader Distance from the top edge to the header in mm
 * @property int|float $marginFooter Distance from the bottom edge to the footer in mm
 * @property string $spacing 'compact', 'normal' or 'relaxed': scales margins and paddings in the HTML
 * @property string $dateFormat PHP date() format used by date()
 * @property string $decimalPoint Decimal point used by number() and money()
 * @property string $thousandsSep Thousands separator used by number() and money()
 *
 */
class Pdf extends WireData implements Module, ConfigurableModule {

	public static function getModuleInfo(): array {
		return [
			'title' => 'Pdf',
			'version' => 106,
			'summary' => 'Generates PDFs from PHP/HTML templates with mPDF (invoices, offers, reports)',
			'author' => 'Ivan Milincic',
			'icon' => 'file-pdf-o',
			'singular' => true,
			'autoload' => false,
			'requires' => ['ProcessWire>=3.0.200', 'PHP>=8.2'],
		];
	}

	/**
	 * Render a template to PDF
	 *
	 * The template is a PHP file that outputs HTML + CSS for mPDF. It gets each key of
	 * `$data` as a variable, `$data` itself, `$pdf` (this module, for helpers) and the
	 * ProcessWire API variables. Headers and footers are mPDF tags in the template
	 * (`<htmlpageheader>`, `<htmlpagefooter>`, `@page { header: html_…; }`).
	 *
	 * @param string $template Template name ('invoice': site/pdf/invoice.php, else templates/invoice.php) or path to a .php file
	 * @param array $data Variables for the template
	 * @param array $options mPDF config keys (format, orientation, margin_top, default_font, fontDir, fontdata…) plus
	 *  `margin` (mm: one number for all sides or [top, right, bottom, left]), `spacing` ('compact', 'normal',
	 *  'relaxed' or a factor like 0.8), `title`, `author`, `subject`, `watermark` (text)
	 * @return string PDF file contents
	 * @throws WireException When the template is not found or mPDF is not installed
	 *
	 */
	public function render(string $template, array $data = [], array $options = []): string {
		return $this->fromHtml($this->renderHtml($template, $data), $options);
	}

	/**
	 * Render a template to PDF and write it to a file
	 *
	 * @param string $template Template name or path, as for render()
	 * @param array $data Variables for the template
	 * @param string $file Target file path; its directory is created if missing
	 * @param array $options As for render()
	 * @return string The file path
	 *
	 */
	public function save(string $template, array $data, string $file, array $options = []): string {
		$dir = dirname($file);
		if (!is_dir($dir)) $this->wire()->files->mkdir($dir, true);
		if (file_put_contents($file, $this->render($template, $data, $options)) === false) {
			throw new WireException("Pdf: cannot write $file");
		}
		$this->wire()->files->chmod($file);
		return $file;
	}

	/**
	 * Convert an HTML string to PDF
	 *
	 * @param string $html Full HTML document or fragment (CSS in <style>)
	 * @param array $options As for render()
	 * @return string PDF file contents
	 *
	 */
	public function fromHtml(string $html, array $options = []): string {
		$meta = [];
		foreach (['title', 'author', 'subject', 'watermark'] as $key) {
			if (array_key_exists($key, $options)) {
				$meta[$key] = (string) $options[$key];
				unset($options[$key]);
			}
		}

		$spacing = $this->spacingFactor($options['spacing'] ?? null);
		unset($options['spacing']);
		if ($spacing !== 1.0) $html = $this->scaleSpacing($html, $spacing);

		$mpdf = $this->mpdf($options);
		if (isset($meta['title'])) $mpdf->SetTitle($meta['title']);
		if (isset($meta['author'])) $mpdf->SetAuthor($meta['author']);
		if (isset($meta['subject'])) $mpdf->SetSubject($meta['subject']);
		if (isset($meta['watermark']) && $meta['watermark'] !== '') {
			$mpdf->SetWatermarkText($meta['watermark'], 0.08);
			$mpdf->showWatermarkText = true;
		}

		$mpdf->WriteHTML($html);
		return $mpdf->OutputBinaryData();
	}

	/**
	 * Render a template to HTML without converting it (for previews and debugging)
	 *
	 * @param string $template Template name or path, as for render()
	 * @param array $data Variables for the template
	 * @return string
	 *
	 */
	public function ___renderHtml(string $template, array $data = []): string {
		$file = $this->templateFile($template);
		$vars = $this->wire('all')->getArray();
		$vars['pdf'] = $this;
		$vars['data'] = $data;
		foreach ($data as $key => $value) {
			if ($key === 'pdf' || $key === 'data') continue;
			if (is_string($key) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $key)) $vars[$key] = $value;
		}

		ob_start();
		try {
			(static function (string $__file, array $__vars) {
				extract($__vars);
				include $__file;
			})($file, $vars);
		} catch (\Throwable $e) {
			ob_end_clean();
			throw $e;
		}
		return (string) ob_get_clean();
	}

	/**
	 * Set PDF response headers and return the bytes, for ApiRouter endpoints
	 *
	 * ApiRouter sends a returned string as is: `return $pdf->response($bytes, 'invoice.pdf');`
	 *
	 * @param string $bytes PDF contents from render() or fromHtml()
	 * @param string $filename File name shown to the user
	 * @param bool $download true: save dialog (attachment), false: open in browser (inline)
	 * @return string The same bytes
	 *
	 */
	public function response(string $bytes, string $filename = 'document.pdf', bool $download = false): string {
		$ascii = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'document.pdf';
		header('Content-Type: application/pdf');
		header('Content-Disposition: ' . ($download ? 'attachment' : 'inline')
			. '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
		header('Content-Length: ' . strlen($bytes));
		header('Cache-Control: private, no-store');
		return $bytes;
	}

	/**
	 * Create a configured mPDF instance, for cases render() does not cover
	 *
	 * (several templates in one file, imported PDF pages, bookmarks…)
	 *
	 * @param array $options mPDF config keys. `fontDir` (string|array) and `fontdata` are added to mPDF's own.
	 *  `margin`: one number (mm) for all sides or [top, right, bottom, left]
	 * @return \Mpdf\Mpdf
	 *
	 */
	public function mpdf(array $options = []): \Mpdf\Mpdf {
		$this->loadVendor();

		// Module fonts (fonts/) next to mPDF's own; options can add more
		$fontVariables = (new \Mpdf\Config\FontVariables())->getDefaults();
		$fontDirs = array_merge([__DIR__ . '/fonts'], (new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir']);
		$fontData = [
			// Liberation Sans (SIL OFL): same metrics as Arial, Latin, Cyrillic, Greek
			'liberationsans' => [
				'R' => 'LiberationSans-Regular.ttf',
				'B' => 'LiberationSans-Bold.ttf',
				'I' => 'LiberationSans-Italic.ttf',
				'BI' => 'LiberationSans-BoldItalic.ttf',
			],
		] + $fontVariables['fontdata'];
		$options['fontDir'] = array_merge((array) ($options['fontDir'] ?? []), $fontDirs);
		$options['fontdata'] = ($options['fontdata'] ?? []) + $fontData;
		// CSS font-family: Arial / Helvetica → Liberation Sans (Arial itself can't be redistributed)
		$options['fonttrans'] = ($options['fonttrans'] ?? []) + [
			'arial' => 'liberationsans',
			'helvetica' => 'liberationsans',
			'arimo' => 'liberationsans',
		] + $fontVariables['fonttrans'];

		if (isset($options['margin'])) {
			$m = array_values((array) $options['margin']);
			[$top, $right, $bottom, $left] = match (count($m)) {
				1 => [$m[0], $m[0], $m[0], $m[0]],
				2 => [$m[0], $m[1], $m[0], $m[1]],
				3 => [$m[0], $m[1], $m[2], $m[1]],
				default => [$m[0], $m[1], $m[2], $m[3]],
			};
			$options += ['margin_top' => $top, 'margin_right' => $right, 'margin_bottom' => $bottom, 'margin_left' => $left];
			unset($options['margin']);
		}

		$tempDir = $this->wire()->config->paths->cache . 'Pdf/';
		if (!is_dir($tempDir)) $this->wire()->files->mkdir($tempDir, true);

		$config = array_merge([
			'mode' => 'utf-8',
			'format' => $this->format ?: 'A4',
			'default_font' => $this->font ?: 'liberationsans',
			'default_font_size' => 10,
			'margin_top' => $this->mm($this->marginTop, 15),
			'margin_right' => $this->mm($this->marginRight, 15),
			'margin_bottom' => $this->mm($this->marginBottom, 15),
			'margin_left' => $this->mm($this->marginLeft, 15),
			'margin_header' => $this->mm($this->marginHeader, 10),
			'margin_footer' => $this->mm($this->marginFooter, 10),
			// Top/bottom margins grow to fit the header/footer, so they never overlap the content
			'setAutoTopMargin' => 'stretch',
			'setAutoBottomMargin' => 'stretch',
			'autoMarginPadding' => 4,
			'tempDir' => $tempDir,
			// vendor/ keeps only the DejaVu and Free* fonts (composer.json trim-fonts): Latin,
			// Cyrillic, Greek. Don't let mPDF switch to fonts for other scripts (CJK, Arabic…).
			'autoScriptToLang' => false,
			'autoLangToFont' => false,
			'useSubstitutions' => true,
			'backupSubsFont' => ['dejavusans', 'freesans', 'freeserif'],
			'backupSIPFont' => 'freesans',
		], $options);

		return new \Mpdf\Mpdf($config);
	}

	/**
	 * Spacing setting or option as a factor
	 *
	 * @param string|int|float|null $spacing 'compact' (0.75), 'normal' (1), 'relaxed' (1.3), a factor, or null for the setting
	 * @return float
	 *
	 */
	public function spacingFactor(string|int|float|null $spacing = null): float {
		$spacing ??= $this->spacing ?: 'normal';
		if (is_numeric($spacing)) return max(0.1, min(3.0, (float) $spacing));
		return match ($spacing) {
			'compact' => 0.75,
			'relaxed' => 1.3,
			default => 1.0,
		};
	}

	/**
	 * Multiply every margin and padding length (mm, pt, px) in the HTML's CSS by a factor
	 *
	 * Applies to <style> blocks and style attributes. Page margins (`margin-header` etc.) and
	 * font sizes are left alone.
	 *
	 * @param string $html
	 * @param float $factor
	 * @return string
	 *
	 */
	public function scaleSpacing(string $html, float $factor): string {
		return preg_replace_callback(
			'/\b((?:margin|padding)(?:-(?:top|right|bottom|left))?\s*:\s*)([^;}"\'<]+)/i',
			fn(array $m) => $m[1] . preg_replace_callback(
				'/(\d*\.?\d+)(mm|pt|px)\b/',
				fn(array $n) => round((float) $n[1] * $factor, 2) . $n[2],
				$m[2],
			),
			$html,
		) ?? $html;
	}

	/**
	 * A margin setting as a number of mm
	 *
	 */
	protected function mm(mixed $value, float $default): float {
		return is_numeric($value) && $value >= 0 ? (float) $value : $default;
	}

	/**
	 * Resolve a template name or path to a file
	 *
	 * A value with a `/` or ending in `.php` is a file path. A name is looked up in
	 * `site/pdf/{name}.php` (site templates, which override built-ins) and then in this
	 * module's `templates/{name}.php`.
	 *
	 * @param string $template
	 * @return string Absolute file path
	 * @throws WireException When no file is found
	 *
	 */
	public function templateFile(string $template): string {
		if (str_contains($template, '/') || str_ends_with($template, '.php')) {
			if (is_file($template)) return $template;
			throw new WireException("Pdf: template file not found: $template");
		}
		if (!preg_match('/^[a-zA-Z0-9_-]+$/', $template)) {
			throw new WireException("Pdf: invalid template name: $template");
		}
		foreach ($this->templateDirs() as $dir) {
			if (is_file("$dir$template.php")) return "$dir$template.php";
		}
		throw new WireException("Pdf: template not found: $template");
	}

	/**
	 * Names of available templates (site/pdf/ and built-in), without partials starting with `_`
	 * and sample data files (`{name}.sample.php`)
	 *
	 * @return array Name => file path
	 *
	 */
	public function templates(): array {
		$templates = [];
		foreach ($this->templateDirs() as $dir) {
			foreach (glob($dir . '*.php') ?: [] as $file) {
				$name = basename($file, '.php');
				if ($name[0] === '_' || str_contains($name, '.') || isset($templates[$name])) continue;
				$templates[$name] = $file;
			}
		}
		ksort($templates);
		return $templates;
	}

	/**
	 * Sample data for a template, used by the preview in the module settings
	 *
	 * Read from `{name}.sample.php` next to the template file, which returns an array.
	 *
	 * @param string $template Template name or path
	 * @return array Empty array when the template has no sample file
	 *
	 */
	public function sampleData(string $template): array {
		$file = preg_replace('/\.php$/', '.sample.php', $this->templateFile($template));
		if (!is_file($file)) return [];
		$data = (static fn(string $__file) => include $__file)($file);
		return is_array($data) ? $data : [];
	}

	/**
	 * Send a template rendered with its sample data to the browser and exit
	 *
	 * Used by the preview buttons in the module settings (superusers / module-admin only).
	 *
	 * @param string $template Template name
	 * @param bool $html true: send the HTML before conversion instead of the PDF
	 *
	 */
	public function preview(string $template, bool $html = false): never {
		$data = $this->sampleData($template);
		$out = $html ? $this->renderHtml($template, $data) : $this->render($template, $data, ['title' => "Preview: $template"]);
		while (ob_get_level() > 0) ob_end_clean();
		if ($html) {
			header('Content-Type: text/html; charset=utf-8');
			echo $out;
		} else {
			echo $this->response($out, "$template-preview.pdf");
		}
		exit;
	}

	/**
	 * Folders searched for template names, highest priority first
	 *
	 * @return array
	 *
	 */
	public function templateDirs(): array {
		return [
			$this->wire()->config->paths->site . 'pdf/',
			__DIR__ . '/templates/',
		];
	}

	// ── Template helpers ───────────────────────────────────────────────────

	/**
	 * The built-in base stylesheet (templates/_base.css) as a <style> element
	 *
	 * @return string
	 *
	 */
	public function baseCss(): string {
		return "<style>\n" . file_get_contents(__DIR__ . '/templates/_base.css') . "\n</style>";
	}

	/**
	 * HTML-escape a value for templates
	 *
	 * @param mixed $value
	 * @return string
	 *
	 */
	public function e(mixed $value): string {
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}

	/**
	 * Escape a multi-line value and keep its line breaks
	 *
	 * @param mixed $value
	 * @return string
	 *
	 */
	public function lines(mixed $value): string {
		return nl2br($this->e(trim((string) $value)), false);
	}

	/**
	 * Format a number with the configured separators
	 *
	 * @param float|int|string|null $value
	 * @param int $decimals
	 * @return string
	 *
	 */
	public function number(float|int|string|null $value, int $decimals = 2): string {
		return number_format((float) $value, $decimals, $this->decimalPoint ?? ',', $this->thousandsSep ?? '.');
	}

	/**
	 * Format an amount with an optional currency code or symbol after it
	 *
	 * @param float|int|string|null $value
	 * @param string $currency e.g. 'EUR', 'RSD', '€'
	 * @return string
	 *
	 */
	public function money(float|int|string|null $value, string $currency = ''): string {
		$amount = $this->number($value, 2);
		return $currency === '' ? $amount : "$amount $currency";
	}

	/**
	 * Format a date (timestamp, date string or DateTimeInterface) with the configured format
	 *
	 * @param int|string|\DateTimeInterface|null $value Empty value returns ''
	 * @param string|null $format PHP date() format, default: module setting
	 * @return string
	 *
	 */
	public function date(int|string|\DateTimeInterface|null $value, ?string $format = null): string {
		if ($value === null || $value === '' || $value === 0) return '';
		$format = $format ?: ($this->dateFormat ?: 'd.m.Y');
		if ($value instanceof \DateTimeInterface) return $value->format($format);
		$ts = is_int($value) || ctype_digit($value) ? (int) $value : strtotime($value);
		return $ts === false ? (string) $value : date($format, $ts);
	}

	/**
	 * Totals for invoice/offer line items
	 *
	 * Each item: `quantity`, `price` (net unit price), optional `discount` (percent) and
	 * `taxRate` (percent). Business modules that already store totals should pass their own
	 * numbers to the template instead.
	 *
	 * @param array $items
	 * @return array `lines` (per item: net, tax, total), `net`, `taxes` (rate => amount), `tax`, `total`
	 *
	 */
	public function totals(array $items): array {
		$result = ['lines' => [], 'net' => 0.0, 'taxes' => [], 'tax' => 0.0, 'total' => 0.0];
		foreach ($items as $key => $item) {
			$qty = (float) ($item['quantity'] ?? 1);
			$price = (float) ($item['price'] ?? 0);
			$discount = (float) ($item['discount'] ?? 0);
			$rate = (float) ($item['taxRate'] ?? 0);
			$net = round($qty * $price * (1 - $discount / 100), 2);
			$tax = round($net * $rate / 100, 2);
			$result['lines'][$key] = ['net' => $net, 'tax' => $tax, 'total' => $net + $tax];
			$result['net'] += $net;
			$result['tax'] += $tax;
			$rateKey = (string) $rate;
			$result['taxes'][$rateKey] = ($result['taxes'][$rateKey] ?? 0) + $tax;
		}
		$result['total'] = $result['net'] + $result['tax'];
		ksort($result['taxes'], SORT_NUMERIC);
		return $result;
	}

	/**
	 * Load mPDF from this module's vendor folder
	 *
	 * @throws WireException When vendor/ is missing
	 *
	 */
	protected function loadVendor(): void {
		if (class_exists(\Mpdf\Mpdf::class)) return;
		$autoload = __DIR__ . '/vendor/autoload.php';
		if (!is_file($autoload)) {
			throw new WireException('Pdf: mPDF is missing from site/modules/Pdf/vendor/.');
		}
		require_once $autoload;
	}
}
