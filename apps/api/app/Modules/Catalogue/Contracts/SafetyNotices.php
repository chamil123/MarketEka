<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * Safety advice (data/policy, BUY-07): for each topic, a title, a short warning and a checklist.
 * Shown on a category's ad pages ("Before you pay: see the vehicle and the registration book",
 * 09 §5.4), at the top of a conversation about one of its ads (K-4-10), and in the safety centre,
 * a page each (09 §3 `/{lang}/safety`).
 */
interface SafetyNotices
{
    /**
     * The advice for a category's ads.
     *
     * @return array{key: string, title: string, short: string, checklist: list<string>}|null null when the category has none
     */
    public function forCategory(int $categoryId, Locale $locale): ?array;

    /**
     * Every active topic, in the policy pack's order, for the safety centre.
     *
     * @return list<array{key: string, title: string, short: string}>
     */
    public function all(Locale $locale): array;

    /**
     * One topic, for its page in the safety centre.
     *
     * @return array{key: string, title: string, short: string, checklist: list<string>}|null
     */
    public function find(string $key, Locale $locale): ?array;
}
