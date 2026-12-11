<?php

declare(strict_types=1);

namespace App\Shared\I18n;

/**
 * The interface languages. Every user-facing string exists in all three.
 */
enum Locale: string
{
    case English = 'en';
    case Sinhala = 'si';
    case Tamil = 'ta';

    public static function fallback(): self
    {
        return self::English;
    }

    /**
     * @return list<self>
     */
    public static function all(): array
    {
        return self::cases();
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_map(static fn (self $locale): string => $locale->value, self::cases());
    }

    /** The language's name in its own script, for language switches: English, සිංහල, தமிழ். */
    public function nativeName(): string
    {
        return match ($this) {
            self::English => 'English',
            self::Sinhala => 'සිංහල',
            self::Tamil => 'தமிழ்',
        };
    }

    public static function current(): self
    {
        return self::tryFrom(app()->getLocale()) ?? self::fallback();
    }
}
