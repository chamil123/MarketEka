<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\I18n\Locale;

/**
 * The papers a business may send to be verified (K-5-01, BIZ-01) [A]: the business registration
 * certificate a Divisional Secretariat or Provincial Council issues to a sole proprietor or a
 * partnership, the Registrar of Companies' certificate of incorporation, or a local authority's
 * trade licence. Their names are in identity::verification.documents.
 */
enum VerificationDocument: string
{
    case BusinessRegistration = 'business_registration';
    case Incorporation = 'incorporation';
    case TradeLicence = 'trade_licence';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $document): string => $document->value, self::cases());
    }

    /** Its name: "Business registration certificate". */
    public function label(?Locale $locale = null): string
    {
        return (string) __("identity::verification.documents.{$this->value}", [], ($locale ?? Locale::current())->value);
    }
}
