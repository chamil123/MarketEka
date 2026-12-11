<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * A Sri Lankan mobile number (06 §2), kept in E.164 (+94771234567).
 *
 * Accepts what people type: 077 123 4567, +94 77 123 4567, 0094771234567, 94771234567, with
 * spaces, dashes, dots or brackets. Mobile numbers only (07X, X = 0-8): one-time codes go to
 * Sri Lankan mobiles only at launch, against SMS pumping (12 §1.3). Never infers the operator.
 */
final readonly class PhoneNumber
{
    private function __construct(public string $e164) {}

    public static function parse(string $input): ?self
    {
        $compact = preg_replace('/[\s\-().]/u', '', $input) ?? '';

        return preg_match('/^(?:\+94|0094|94|0)(7[0-8]\d{7})$/', $compact, $m) === 1 ? new self('+94'.$m[1]) : null;
    }

    /** As people write it: 077 123 4567. */
    public function national(): string
    {
        $local = '0'.substr($this->e164, 3);

        return substr($local, 0, 3).' '.substr($local, 3, 3).' '.substr($local, 6);
    }

    /** For messages that should not show the whole number: 077 ••• 4567. */
    public function masked(): string
    {
        $national = $this->national();

        return substr($national, 0, 3).' ••• '.substr($national, -4);
    }
}
