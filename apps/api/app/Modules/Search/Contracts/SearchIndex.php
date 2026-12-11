<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

/**
 * How the search index is doing (K-3-02): for `search:status`, the lag alert and, later, the
 * back office's system page.
 */
interface SearchIndex
{
    public function status(): IndexStatus;
}
