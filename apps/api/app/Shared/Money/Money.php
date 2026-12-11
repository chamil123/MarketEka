<?php

declare(strict_types=1);

namespace App\Shared\Money;

use InvalidArgumentException;

/**
 * An amount of money in integer minor units (cents), never a float (11 §1). Stored as
 * `amount_minor bigint` plus `currency char(3)`.
 */
final readonly class Money
{
    private function __construct(public int $amountMinor, public Currency $currency) {}

    public static function ofMinor(int $amountMinor, Currency|string $currency = 'LKR'): self
    {
        return new self($amountMinor, is_string($currency) ? Currency::of($currency) : $currency);
    }

    /** Whole major units, e.g. an ad price in rupees. */
    public static function ofMajor(int $amount, Currency|string $currency = 'LKR'): self
    {
        $currency = is_string($currency) ? Currency::of($currency) : $currency;

        return new self($amount * $currency->factor(), $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor + $other->amountMinor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amountMinor - $other->amountMinor, $this->currency);
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amountMinor <=> $other->amountMinor;
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amountMinor === $other->amountMinor;
    }

    public function isZero(): bool
    {
        return $this->amountMinor === 0;
    }

    public function isNegative(): bool
    {
        return $this->amountMinor < 0;
    }

    /** True when there are no minor units (ad prices are whole rupees, 06 §4). */
    public function isWhole(): bool
    {
        return $this->amountMinor % $this->currency->factor() === 0;
    }

    /** The amount in whole major units, rounding half away from zero. */
    public function wholeMajor(): int
    {
        $factor = $this->currency->factor();
        $abs = intdiv(abs($this->amountMinor) + intdiv($factor, 2), $factor);

        return $this->amountMinor < 0 ? -$abs : $abs;
    }

    /**
     * @return array{amount_minor: int, currency: string}
     */
    public function toArray(): array
    {
        return ['amount_minor' => $this->amountMinor, 'currency' => $this->currency->code];
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw new InvalidArgumentException("Cannot combine {$this->currency->code} with {$other->currency->code}");
        }
    }
}
