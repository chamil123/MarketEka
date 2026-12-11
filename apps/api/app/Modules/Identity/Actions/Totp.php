<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use PragmaRX\Google2FA\Google2FA;

/**
 * Time-based one-time codes (RFC 6238: 6 digits, 30-second steps, SHA-1), as authenticator apps
 * expect them.
 */
final class Totp
{
    private readonly Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
    }

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /**
     * The time step the code belongs to, if it is valid now (give or take the configured window)
     * and newer than $lastStep. Null otherwise, including for a code already used.
     */
    public function verify(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code, ?int $lastStep): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        $step = $this->google2fa->verifyKeyNewer($secret, $code, $lastStep ?? 0, (int) config('staff.totp.window', 1));

        return is_int($step) ? $step : null;
    }

    /** The code for a moment, for tests and for checking the clock of a server. */
    public function codeAt(#[\SensitiveParameter] string $secret, int $unixTime): string
    {
        return $this->google2fa->oathTotp($secret, intdiv($unixTime, 30));
    }

    public function uri(string $account, #[\SensitiveParameter] string $secret): string
    {
        return $this->google2fa->getQRCodeUrl((string) config('staff.totp.issuer', 'Marketeka'), $account, $secret);
    }

    public function qrSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }
}
