<?php

declare(strict_types=1);

namespace App\Shared\I18n;

/**
 * The writing system of a piece of text (used to tag user text and to route search queries).
 */
enum Script: string
{
    case Sinhala = 'sinh';
    case Tamil = 'taml';
    case Latin = 'latn';
    case Mixed = 'mixed';
    case None = 'none';

    /** The interface language a text in this script most likely is, if any. */
    public function locale(): ?Locale
    {
        return match ($this) {
            self::Sinhala => Locale::Sinhala,
            self::Tamil => Locale::Tamil,
            self::Latin => Locale::English,
            default => null,
        };
    }
}
