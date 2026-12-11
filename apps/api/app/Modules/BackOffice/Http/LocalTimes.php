<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\I18n\Locale;
use App\Shared\Time\LocalTime;
use Carbon\CarbonInterface;

/**
 * Times for back-office pages, in the market's time zone (Asia/Colombo) and the page's language,
 * formatted on the server with the shared helper so every screen shows them the same way.
 */
final class LocalTimes
{
    public function __construct(private readonly Markets $markets) {}

    public function dateTime(CarbonInterface $moment): string
    {
        return LocalTime::dateTime($moment, Locale::current(), $this->markets->default()->timezone);
    }
}
