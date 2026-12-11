<?php

declare(strict_types=1);

namespace App\Shared\Money;

use InvalidArgumentException;

/**
 * An ISO 4217 currency and its number of minor units. Only LKR is used at launch (06 §4);
 * a second market adds its currency here, with no schema change (10 §16).
 */
final readonly class Currency
{
    /** @var array<string, int> code => minor units */
    private const array KNOWN = ['LKR' => 2];

    private function __construct(public string $code, public int $minorUnits) {}

    public static function of(string $code): self
    {
        $code = strtoupper($code);

        if (! isset(self::KNOWN[$code])) {
            throw new InvalidArgumentException("Unsupported currency {$code}");
        }

        return new self($code, self::KNOWN[$code]);
    }

    public static function lkr(): self
    {
        return self::of('LKR');
    }

    /** How many minor units make one major unit (100 cents in a rupee). */
    public function factor(): int
    {
        return 10 ** $this->minorUnits;
    }

    public function equals(self $other): bool
    {
        return $this->code === $other->code;
    }
}
