<?php

declare(strict_types=1);

use App\Shared\I18n\Locale;

/*
|--------------------------------------------------------------------------
| Interface languages
|--------------------------------------------------------------------------
|
| English, Sinhala and Tamil (08-product-requirements-document.md), defined by
| App\Shared\I18n\Locale. Expanded by the trilingual framework (backlog K-1-08).
*/

return [
    'supported' => Locale::codes(),
    'fallback' => Locale::fallback()->value,
];
