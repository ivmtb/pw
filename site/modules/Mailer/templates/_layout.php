<?php

namespace ProcessWire;

/**
 * Mailer layout: the shell around every email's body
 *
 * Table-based (Outlook), 600 px wide, CSS in <style> (inlined by Mailer; the <style> stays for
 * clients that read media queries). Override it for a site with site/mail/_layout.php.
 *
 * Variables:
 *   $content    string  body HTML from the template
 *   $subject    string
 *   $preheader  string  inbox preview text (hidden in the email)
 *   $brand      array   name, url, logo, accent, footer (module settings)
 *   $data       array   the template's data (`lang` sets <html lang>)
 *
 * @var Mailer $mailer
 * @var string $content
 * @var string $subject
 * @var string $preheader
 * @var array $brand
 * @var array $data
 */

$accent = $brand['accent'];
$lang = $mailer->e($data['lang'] ?? 'en');
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title><?= $mailer->e($subject) ?></title>
<style>
	body { margin: 0; padding: 0; width: 100%; background-color: #f4f4f5; -webkit-text-size-adjust: 100%; }
	table { border-collapse: collapse; }
	img { border: 0; line-height: 100%; outline: none; text-decoration: none; }
	.wrapper { width: 100%; background-color: #f4f4f5; }
	.container { width: 600px; max-width: 600px; }
	.header { padding: 32px 32px 16px 32px; font-family: Arial, Helvetica, sans-serif; font-size: 18px; font-weight: bold; color: #18181b; }
	.header a { color: #18181b; text-decoration: none; }
	.card { background-color: #ffffff; border: 1px solid #e4e4e7; border-radius: 8px; }
	.content { padding: 32px; font-family: Arial, Helvetica, sans-serif; font-size: 16px; line-height: 24px; color: #27272a; }
	.content h1 { margin: 0 0 16px 0; font-size: 22px; line-height: 30px; font-weight: bold; color: #18181b; }
	.content h2 { margin: 24px 0 8px 0; font-size: 18px; line-height: 26px; font-weight: bold; color: #18181b; }
	.content p { margin: 0 0 16px 0; }
	.content a { color: <?= $accent ?>; text-decoration: underline; }
	.content ul, .content ol { margin: 0 0 16px 0; padding-left: 24px; }
	.content .muted { color: #71717a; font-size: 14px; line-height: 20px; }
	.button { margin: 8px 0 24px 0; }
	.button-cell { border-radius: 6px; }
	.content a.button-link { display: inline-block; padding: 12px 24px; border: 1px solid; border-radius: 6px; font-family: Arial, Helvetica, sans-serif; font-size: 16px; font-weight: bold; line-height: 20px; color: #ffffff; text-decoration: none; }
	.summary { width: 100%; margin: 0 0 24px 0; background-color: #fafafa; border: 1px solid #e4e4e7; border-radius: 6px; }
	.summary-label { padding: 10px 16px; font-size: 14px; line-height: 20px; color: #71717a; border-bottom: 1px solid #e4e4e7; }
	.summary-value { padding: 10px 16px; font-size: 14px; line-height: 20px; color: #18181b; text-align: right; border-bottom: 1px solid #e4e4e7; }
	.strong .summary-label, .strong .summary-value { font-size: 16px; font-weight: bold; color: #18181b; }
	.footer { padding: 24px 32px 40px 32px; font-family: Arial, Helvetica, sans-serif; font-size: 12px; line-height: 18px; color: #71717a; text-align: center; }
	.preheader { display: none; max-height: 0; max-width: 0; overflow: hidden; opacity: 0; mso-hide: all; font-size: 1px; line-height: 1px; color: #f4f4f5; }
	@media only screen and (max-width: 620px) {
		.container { width: 100% !important; }
		.header { padding: 24px 16px 12px 16px !important; }
		.content { padding: 24px 20px !important; }
		.footer { padding: 20px 16px 32px 16px !important; }
	}
</style>
</head>
<body>
<?php if ($preheader !== ''): ?>
<div class="preheader" data-text="off"><?= $mailer->e($preheader) ?>&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;&#8199;&#847;</div>
<?php endif ?>
<table role="presentation" class="wrapper" width="100%" cellpadding="0" cellspacing="0" border="0">
	<tr>
		<td align="center">
			<table role="presentation" class="container" width="600" cellpadding="0" cellspacing="0" border="0">
				<tr>
					<td class="header">
						<?php
						$name = $mailer->e($brand['name']);
						$mark = $brand['logo'] !== ''
							? '<img src="' . $mailer->e($brand['logo']) . '" alt="' . $name . '" height="32" style="height: 32px; width: auto;">'
							: $name;
						echo $brand['url'] !== '' ? '<a href="' . $mailer->e($brand['url']) . '">' . $mark . '</a>' : $mark;
						?>
					</td>
				</tr>
				<tr>
					<td class="card">
						<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
							<tr>
								<td class="content">
<?= $content ?>
								</td>
							</tr>
						</table>
					</td>
				</tr>
				<?php if ($brand['footer'] !== ''): ?>
				<tr>
					<td class="footer"><?= $mailer->lines($brand['footer']) ?></td>
				</tr>
				<?php endif ?>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
