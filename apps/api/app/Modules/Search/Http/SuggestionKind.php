<?php

declare(strict_types=1);

namespace App\Modules\Search\Http;

/** What a suggestion leads to (K-3-09). */
enum SuggestionKind: string
{
    /** A category ("Cars"). */
    case Category = 'category';

    /** An item a category's form names: a brand or a model ("Toyota Axio" in Cars), with its filters chosen. */
    case Item = 'item';

    /** Words other buyers searched and found ads with. */
    case Query = 'query';
}
