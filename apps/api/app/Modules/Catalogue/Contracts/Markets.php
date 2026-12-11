<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Looks up markets. One market (lk) at launch; the default comes from config/markets.php.
 */
interface Markets
{
    /** The market this installation serves by default. */
    public function default(): MarketData;

    public function find(string $code): ?MarketData;
}
