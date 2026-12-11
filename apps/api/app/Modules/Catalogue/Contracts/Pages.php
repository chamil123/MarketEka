<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * The help pages and the about page (K-4-21, ADM-05), in one language. Staff keep them in the
 * back office; the first texts come from data/policy. Read from the catalogue cache, which a staff
 * edit or an import forgets.
 */
interface Pages
{
    /**
     * The active pages, in their order, of one group or all.
     *
     * @return list<array{key: string, group: string, title: string, summary: string}>
     */
    public function all(Locale $locale, ?PageGroup $group = null): array;

    /**
     * One active page, with its body.
     *
     * @return array{key: string, group: string, title: string, summary: string, body: string, updated_at: string|null}|null
     */
    public function find(string $key, Locale $locale): ?array;
}
