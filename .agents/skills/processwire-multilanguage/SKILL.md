---
name: processwire-multilanguage
description: Workflows for multi-language content and wording in this headless ProcessWire site - the ?lang request language (Auth), adding a language, making fields multi-language, translating field/template labels and options in migration files, translating __() strings in endpoints, modules, emails and PDFs (site/languages/{name}.csv), and front ends that send ?lang or edit every translation (?translations=1). Use when adding or removing a language, making a field (or title) translatable, translating labels, messages or email/PDF wording, deploying translations, building a language switcher or translation tabs in Office/PWA, or debugging a response in the wrong language, a 400 Unknown language, an empty or untranslated value, or translations missing after deploy.
---

# ProcessWire multi-language workflows

## Source of truth

- "Request language" in `site/modules/Auth/AGENTS.md`: how `?lang` is applied to every API.
- "Languages" in `site/modules/JsonApi/AGENTS.md`: reading and writing multi-language values,
  `?translations=1`, `languages` in `GET /api/pw/`.
- `site/RockMigrations/beforeAssets.php` (installs LanguageSupport and the languages) and
  `site/modules/Framework/migrations/afterData.php` (imports `site/languages/{name}.csv`).
- ProcessWire: `wire/modules/LanguageSupport/API.md`, `LanguagePorter.php` (CSV export/import).

If this skill disagrees with those, they win; update this skill.

## The rules

- **The request decides the language, nothing else.** `?lang={name}` (a language page name:
  `default`, `es`, …), or the default language without it. No `Accept-Language` or other
  headers, and never the user's saved language. The same URL gives the same language to a
  guest, a session and an API key. An unknown name (names are exact: `ES` is unknown) → `400`.
- **Auth applies it to every API** (JsonApi, ApiRouter and everything routed through it:
  `site/api/`, module endpoints, Abilities, Mcp; OpenApi; `/api/auth/me|session|login/`).
  Endpoint code never reads `?lang`, never reads headers for a language, and never sets
  `$user->language`. `$user->language`, formatted values, `getLabel()` and `__()` already
  follow it. `lang` is a reserved query parameter name.
- **The user's saved language is a preference, not a source.** `/api/auth/me/` returns it as
  `user.language`; front ends read it and send it as `?lang`. Auth sets the request language
  with `setQuietly()`, so saving the user never stores it.
- **Everything is in files.** Languages, multi-language field types and translated labels are
  in migration files; translations of code strings are in `site/languages/{name}.csv`. The
  admin is only for trying things out and for translating on dev before exporting.
- **Content stays in each environment's database.** Translated page values are content, not
  schema: they are entered through the API or admin, never in migration files.
- **No language-specific URLs.** This site is headless: LanguageSupportPageNames is not
  installed and page names are not translated.

Run PHP and the CLI from the ProcessWire root. In DDEV, prefix with `ddev exec`.

---

## 1. Add (or remove) a language

1. Add a line to `site/RockMigrations/beforeAssets.php`. The name is what clients send as
   `?lang`: lowercase, short and stable (`de`, `fr`, `pt-br`). The title is shown in language
   switchers, written in that language:

   ```php
   $rm->addLanguage('de', 'Deutsch');
   ```

2. Run `ddev exec php site/modules/RockMigrations/migrate.php`. Existing multi-language fields
   get a column for the new language automatically; their values are empty until translated.
3. Verify: `GET /api/pw/` lists it under `languages`, `?lang=de` no longer returns `400`, and the
   OpenAPI `Lang` parameter lists it.
4. Translate labels (workflow 3) and code strings (workflow 4) for it.

Removing a language deletes all its translated values on every environment: ask the user,
take a snapshot (`ddev snapshot --name before-remove-de`), then in `afterData.php`
`$rm->deleteLanguage('de');`, and remove the `addLanguage()` line. The default language can't
be removed.

## 2. Make a field multi-language

Only text-like fields have language versions: `text`, `textarea` (also rich text) and
`pageTitle` (the `title` field). Others (integers, dates, page references, options, files)
have one value for all languages; options have translated titles (workflow 3), files have
translated descriptions.

- **New field:** use the language type in its file: `'type' => 'textLanguage'`,
  `'textareaLanguage'`, `'pageTitleLanguage'`.
- **Existing field:** changing `type` converts the stored data. Existing values become the
  default language's values; other languages start empty. Still: ask the user first and take
  a snapshot (`ddev snapshot --name before-multilang-{field}`). Then change `type` in the
  field's file and run the migration.
- **`title`** is a core field without a file yet. Create `site/RockMigrations/fields/title.php`
  with `'type' => 'pageTitleLanguage'` (export it first with the migrations skill's
  `export.php field title` to keep its other settings).
- **Empty translations:** by default an empty translation falls back to the default
  language's value on read. To keep it empty, set `'langBlankInherit' => 1` on the field.
  `?translations=1` always returns stored values without fallback.

After the change, the field descriptor in `?schema=1` has `multilanguage: true`, and the
OpenAPI schema types its value as `string | {language: string}`.

## 3. Translate labels, descriptions and options in migration files

ProcessWire stores translations of field and template settings by language **ID**
(`label1318`). IDs differ between environments, so never write an ID: look it up by name in
the file (languages already exist when field and template files run, because
`beforeAssets.php` runs first):

```php
<?php

namespace ProcessWire;

/**
 * Field: price
 */
$es = wire()->languages?->get('es');
$es = $es && $es->id ? $es->id : null;

return [
	'type' => 'decimal',
	'label' => 'Price',
	'description' => 'Net price per unit.',
] + ($es ? [
	"label$es" => 'Precio',
	"description$es" => 'Precio neto por unidad.',
] : []);
```

- Works for `label`, `description`, `notes` and `placeholder` on fields; `label` on templates
  (`"label$es" => 'Producto'`); and labels in a template's field context
  (`'fields' => ['price' => ['label' => 'Unit price', "label$es" => 'Precio unitario']]`).
- **Options fields** take translated titles by language **name**, no ID lookup:

  ```php
  'optionsLang' => [
  	'default' => [1 => 'open|Open', 2 => 'closed|Closed'],
  	'es'      => [1 => 'open|Abierto', 2 => 'closed|Cerrado'],
  ],
  ```

- With several languages, build the suffix map once at the top of the file
  (`foreach (['es', 'de'] as $n) …`) and keep one block per language.
- Result: `?schema=1&lang=es` returns the Spanish labels; Office forms show them.

## 4. Translate code strings (`__()`) in endpoints, modules, emails and PDFs

1. **Write the string in English with ProcessWire's translation functions.** In plain PHP files
   (endpoints, abilities, hooks, mail and PDF templates): `__('Invoice sent')`,
   `_x('Open', 'status')`, `_n('%d item', '%d items', $n)`. In classes: `$this->_('…')`,
   `$this->_x()`, `$this->_n()`. The string must be a literal (the translator parses the file),
   and placeholders go through `sprintf()`: `sprintf(__('Hello %s'), $name)`. Each file is its
   own textdomain, so the same string in two files is translated twice.
2. **Translate on dev.** In the admin: Setup → Languages → {language} → *Site translation files*
   → *Find files to translate*, pick the files, enter translations. Or in a script with
   `$language->translator`: `addFileToTranslate($file)`, `setTranslation($textdomain, $text,
   $translation)`, `saveTextdomain($textdomain)`.
3. **Export to a file:**

   ```bash
   ddev exec php .agents/skills/processwire-multilanguage/scripts/export-translations.php      # all languages
   ddev exec php .agents/skills/processwire-multilanguage/scripts/export-translations.php es
   ```

   It writes `site/languages/{name}.csv` (translated phrases of every registered `/site/` file,
   via ProcessWire's LanguagePorter) and overwrites it. Commit the CSV.
4. **Apply everywhere:** `site/modules/Framework/migrations/afterData.php` imports each
   `site/languages/{name}.csv` on every `migrate.php` run. A changed CSV alone doesn't trigger
   the automatic run on the next request: run `migrate.php` (deploys always do).

- The CSV is the source. Translations entered in the admin on staging or production are not
  in git and are overwritten by the next import for the same phrases: translate on dev,
  export, deploy.
- Each row is keyed by a hash of the English text. **Changing the English text drops its
  translation**: translate the new text and export again.
- `site/assets/files/` (where ProcessWire keeps the live translation files) is gitignored on
  purpose; don't commit it.

**What follows the request language automatically**, when built during an API request:
`__()` in endpoints and abilities, Mailer templates and subjects, Pdf templates, `getLabel()`
of fields and templates, option titles, file descriptions, formatted values.

**Outside a request** (cron jobs, CLI scripts, hooks that send an email to *another* user),
the language is the default unless you set it. Switch around the work and restore:

```php
$user = wire()->user;
$previous = $user->language;
$user->setQuietly('language', $recipient->language ?: wire()->languages->getDefault());
try {
	$data['lang'] = $user->language->name;
	$mailer->template('invoice', $data)->to($recipient->email)->send();
} finally {
	$user->setQuietly('language', $previous);
}
```

Mailer's `lang` data only sets `<html lang>`; the wording comes from `__()` in the template.

**Validation messages** (`422` errors) are English only for now (`messages/en.php`). Where a
translated message matters, pass it per call: `['email:unique' => __('This email is already
registered')]` (`processwire-validation` skill).

## 5. Front ends (Office, PWA, external sites)

- **One place adds `?lang`:** the shared fetch helper appends `lang` to every request when the
  app isn't in the default language. Feature code never adds it:

  ```ts
  const url = new URL(CORE + path);
  if (lang !== 'default') url.searchParams.set('lang', lang);
  ```

- **Which language:** the app's choice (switcher, stored per device). Its initial value is
  `me.user.language?.name` from `/api/auth/me/`, else `default`. The list of languages comes
  from `languages` in `GET /api/pw/` (`name` for `?lang`, `title` to show).
- **Query cache:** include the language in TanStack Query keys (or clear the cache on switch),
  so a switch refetches instead of showing cached values in the old language.
- **Editing translations (`page-form`):** read with `?schema=1&translations=1` (plus `?lang` for
  the labels). Fields with `multilanguage: true` get one input per language (tabs), their value
  is `{ "default": "…", "es": "…" }`; send that object back in the PATCH. Without
  `translations`, a plain string is saved in the `?lang` language only.
- **External or public consumers** just add `?lang=es` to their URLs. They decide the language
  themselves (for example from the visitor's browser) and send it explicitly.

## 6. Test

```bash
U=https://<site>.ddev.site
curl -s "$U/api/auth/session/?lang=es"      # 200
curl -s "$U/api/auth/session/?lang=xx"      # 400 Unknown language 'xx'
curl -s "$U/api/pw/" -b cookies.txt | jq .languages
curl -s "$U/api/pw/pages/1042/?lang=es" -b cookies.txt | jq .fields
curl -s "$U/api/pw/pages/1042/?translations=1" -b cookies.txt | jq .fields
```

Check that:
- no `?lang` gives the default language even for a user whose saved language is another one;
- a plain-string PATCH with `?lang=es` changes only the Spanish value;
- the output of `?translations=1` sent back unchanged as a PATCH changes nothing;
- after a migration on a fresh database, `__()` strings are translated (CSV imported).

Endpoints behind login can be tested in-process instead: set `$_GET['lang']` before including
`index.php`, make a user current with `$users->setCurrentUser()`, call
`$modules->get('Auth')->authorizeApiRequest('JsonApi')`, then call JsonApi's PHP methods.

## 7. Debug

| Symptom | Check |
|---|---|
| `400 Unknown language 'xx'` | Name must match a language page name exactly (lowercase). `GET /api/pw/` lists them. Without LanguageSupport every `?lang` is unknown |
| Response in the default language although the user picked another | The client didn't send `?lang` (by design, the saved language is not used): check the fetch helper |
| Response in the wrong language in an endpoint | Code set `$user->language`, or read it before Auth ran. Remove that code |
| Value in Spanish is the English text | The Spanish value is empty and the field inherits the default (`langBlankInherit`). `?translations=1` shows the stored values |
| Field is a plain string with `?translations=1` | The field isn't a language type (workflow 2), or it is the page's top-level `title` / a reference title, which stay strings |
| `__()` string not translated on staging/production | CSV not committed, `migrate.php` not run after deploy, or the English text changed (hash no longer matches): re-translate and export |
| Label not translated | Migration file has no `"label$es"` for that item, or the language lookup returned nothing (language missing in `beforeAssets.php`) |
| Label translated on dev only | It was entered in the admin: move it into the migration file (workflow 3) |
| Email or PDF from a cron job in the wrong language | No request language outside a request: switch the language around the work (workflow 4) |
| `422` messages in English | Validation messages are English only; pass translated messages per call |
