<?php

declare(strict_types=1);

namespace App\Shared\Limits;

use Illuminate\Http\Exceptions\ThrottleRequestsException;

/**
 * A named limit was reached (config/limits.php). Rendered as a 429 ApiError with `retry_after` and
 * a message that says which limit and when to try again, in the request's language.
 */
final class TooManyAttempts extends ThrottleRequestsException
{
    public function __construct(
        public readonly string $limit,
        public readonly int $retryAfter,
    ) {
        parent::__construct('Too Many Attempts.', null, ['Retry-After' => $retryAfter]);
    }

    /** The message for people: why, and when to try again. */
    public function describe(?string $locale = null): string
    {
        return Limits::message($this->limit, $this->retryAfter, $locale);
    }
}
