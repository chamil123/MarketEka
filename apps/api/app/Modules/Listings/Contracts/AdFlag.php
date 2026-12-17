<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * What a seller, or their business's team, may switch on an ad without changing what it says
 * (K-5-07): neither is reviewed, and neither changes its status.
 */
enum AdFlag: string
{
    /** The item is held for a buyer (BIZ-08): the ad stays on the site, labelled "Reserved". */
    case Reserved = 'reserved';
    /** A business's ad runs again by itself when it ends (BIZ-09; BR3: free). */
    case AutoRenew = 'auto_renew';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $flag): string => $flag->value, self::cases());
    }
}
