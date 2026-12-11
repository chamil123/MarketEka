<?php

declare(strict_types=1);

namespace App\Shared\Http;

use RuntimeException;

/**
 * A failure a module reports to the API client on purpose, with a stable machine-readable code
 * (for example "otp_expired"). The message must be a translation key or already translated text.
 *
 * Rendered by ApiErrors in the standard error format.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $fields  per-field messages, as for validation errors
     * @param  array<string, string|int>  $params  placeholders of the message
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $fields = [],
        public readonly array $params = [],
    ) {
        parent::__construct($message);
    }
}
