<?php

declare(strict_types=1);

namespace App\Modules\Search\Http;

/**
 * How a filter of the results page is drawn and written in the address (K-3-06).
 */
enum FilterKind: string
{
    /** Values to choose from, each with its count: `fuel=petrol,diesel`. */
    case Options = 'options';

    /** A yes: `exchange=1`. */
    case Toggle = 'toggle';

    /** A number between two bounds, either open: `year_made_min=2015&year_made_max=2020`. */
    case Range = 'range';
}
