<?php

declare(strict_types=1);

namespace App\Modules\Search\Http;

/**
 * What a search that found nothing could leave out to find ads (K-3-10, 09 §5.2), each offered
 * with how many it would find.
 */
enum RelaxKind: string
{
    /** The words: everything in the chosen category and place. */
    case Words = 'words';

    /** The filters: the category's fields, the kind of ad, the seller, the price. */
    case Filters = 'filters';

    /** The place: all of Sri Lanka. */
    case Place = 'place';

    /** The category, and with it the filters that belong to its form. */
    case Category = 'category';
}
