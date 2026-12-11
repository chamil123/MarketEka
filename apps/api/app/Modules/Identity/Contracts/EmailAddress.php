<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * An email address a member signs in with or hears from (ACC-03, K-1-12), kept lower-cased
 * (11 §3: `users.email` is unique and lower-cased).
 *
 * Accepts an ordinary address with a domain that has a dot, up to 190 characters. Addresses with
 * letters outside ASCII and addresses at an IP address are refused [A].
 */
final readonly class EmailAddress
{
    public const int MAX = 190;

    private function __construct(public string $address) {}

    public static function parse(string $input): ?self
    {
        $address = mb_strtolower(trim($input));
        if ($address === '' || strlen($address) > self::MAX || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $domain = substr($address, (int) strrpos($address, '@') + 1);

        return str_contains($domain, '.') && ! str_starts_with($domain, '[') ? new self($address) : null;
    }

    /** The part after the @. */
    public function domain(): string
    {
        return substr($this->address, (int) strrpos($this->address, '@') + 1);
    }
}
