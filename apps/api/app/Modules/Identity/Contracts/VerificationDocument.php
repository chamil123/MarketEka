<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\I18n\Locale;

/**
 * The papers a business may send to be verified (K-5-01, BIZ-01) [A]: the business registration
 * certificate a Divisional Secretariat or Provincial Council issues to a sole proprietor or a
 * partnership, the Registrar of Companies' certificate of incorporation, or a local authority's
 * trade licence. For a member's own identity (K-5-10, ACC-08) [A]: the national identity card,
 * a passport or a driving licence. Their names are in identity::verification.documents.
 */
enum VerificationDocument: string
{
    case BusinessRegistration = 'business_registration';
    case Incorporation = 'incorporation';
    case TradeLicence = 'trade_licence';
    case NationalId = 'national_id';
    case Passport = 'passport';
    case DrivingLicence = 'driving_licence';

    /**
     * The papers accepted for a business.
     *
     * @return list<self>
     */
    public static function forBusiness(): array
    {
        return [self::BusinessRegistration, self::Incorporation, self::TradeLicence];
    }

    /**
     * The papers accepted for a member's identity (K-5-10).
     *
     * @return list<self>
     */
    public static function forIdentity(): array
    {
        return [self::NationalId, self::Passport, self::DrivingLicence];
    }

    /**
     * @param  list<self>  $documents
     * @return list<string>
     */
    public static function valuesOf(array $documents): array
    {
        return array_map(static fn (self $document): string => $document->value, $documents);
    }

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
