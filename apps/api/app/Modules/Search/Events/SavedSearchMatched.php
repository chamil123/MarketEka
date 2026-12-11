<?php

declare(strict_types=1);

namespace App\Modules\Search\Events;

/**
 * New ads match a member's saved search (K-4-12): its daily digest, for the notification centre
 * and the email with it. Never the ads' text: how many, the search's name and its page.
 */
final readonly class SavedSearchMatched
{
    public function __construct(
        public int $memberId,
        /** The saved search's public id. */
        public string $searchId,
        /** How many ads came on the site since the last digest. */
        public int $found,
        /** The search in words, in the member's language ("“axio” · Cars · Kandy"). */
        public string $name,
        /** Its results page on the website, without the language. */
        public string $path,
    ) {}
}
