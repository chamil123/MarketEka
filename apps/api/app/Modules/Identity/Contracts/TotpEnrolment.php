<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * What a staff member needs to add their account to an authenticator app.
 */
final readonly class TotpEnrolment
{
    public function __construct(
        // Base32 secret, shown for typing in by hand.
        public string $secret,
        // otpauth:// URI that the QR code encodes.
        public string $uri,
        // The QR code as an inline SVG document.
        public string $qrSvg,
    ) {}
}
