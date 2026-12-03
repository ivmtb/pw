<?php

namespace ProcessWire;

/**
 * Runs before the fields and templates are created
 *
 * Languages: LanguageSupport, multi-language fields (LanguageSupportFields) and the site's
 * languages. Runs first so field files can use multi-language types ('text*Language').
 * The API picks the language per request with ?lang={name}, default language without it
 * (Auth module, see site/modules/Auth/AGENTS.md).
 */

$rm = rockmigrations();

$rm->addLanguageSupport();
$rm->installModule('LanguageSupportFields');
$rm->addLanguage('es', 'Español');
