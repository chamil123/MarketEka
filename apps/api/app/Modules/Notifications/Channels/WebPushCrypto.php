<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * The cryptography of web push (K-4-13), with PHP's OpenSSL only:
 *
 *   - RFC 8291: each message is encrypted for the browser that subscribed (its public key and its
 *     auth secret), so the push service carries it without being able to read it (aes128gcm,
 *     RFC 8188, as one record);
 *   - RFC 8292 (VAPID): each request is signed with our key, so a push service takes messages for
 *     our subscriptions from us alone;
 *   - P-256 keys are made from 32 random bytes, so no OpenSSL configuration file is needed.
 *
 * Checked against RFC 8291's worked example (tests/Unit/Notifications/WebPushCryptoTest.php).
 */
final class WebPushCrypto
{
    /** The size of the one record a message is (RFC 8188); push services take 4096 bytes at most. */
    private const int RECORD_SIZE = 4096;

    /** The largest message that fits: 4096 bytes, less the header (86), the tag (16) and the delimiter (1). */
    public const int MAX_PAYLOAD = 3993;

    // DER around a P-256 key: a public key (SubjectPublicKeyInfo), and a private key (RFC 5915)
    // without its public half, which OpenSSL works out.
    private const string PUBLIC_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private const string PRIVATE_PREFIX = '30310201010420';

    private const string PRIVATE_SUFFIX = 'a00a06082a8648ce3d030107';

    // The order of P-256: a private key is a number from 1 to below it.
    private const string ORDER = 'ffffffff00000000ffffffffffffffffbce6faada7179e84f3b9cac2fc632551';

    /**
     * A new P-256 key pair: the private key (32 bytes) and the public key (65 bytes, uncompressed).
     *
     * @return array{private: string, public: string}
     */
    public static function newKeyPair(): array
    {
        $order = (string) hex2bin(self::ORDER);
        do {
            $private = random_bytes(32);
        } while ($private === str_repeat("\0", 32) || strcmp($private, $order) >= 0);

        return ['private' => $private, 'public' => self::publicOf($private)];
    }

    /** The public key (65 bytes, uncompressed) of a private key (32 bytes). */
    public static function publicOf(string $private): string
    {
        $details = openssl_pkey_get_details(self::privateKey($private));
        $x = $details['ec']['x'] ?? null;
        $y = $details['ec']['y'] ?? null;
        if (! is_string($x) || ! is_string($y)) {
            throw new RuntimeException('Not a P-256 private key');
        }

        return "\x04".str_pad($x, 32, "\0", STR_PAD_LEFT).str_pad($y, 32, "\0", STR_PAD_LEFT);
    }

    /** Whether these bytes are a public key on P-256, as a browser's subscription gives it. */
    public static function isPublicKey(string $point): bool
    {
        return strlen($point) === 65 && $point[0] === "\x04" && openssl_pkey_get_public(self::pem('PUBLIC KEY', (string) hex2bin(self::PUBLIC_PREFIX).$point)) !== false;
    }

    /**
     * The body of a push message (RFC 8291 §4): one aes128gcm record for this browser.
     *
     * @param  string  $browserKey  the subscription's p256dh (65 bytes)
     * @param  string  $authSecret  the subscription's auth secret (16 bytes)
     * @param  string|null  $salt  16 random bytes; given only by tests
     * @param  array{private: string, public: string}|null  $sender  our one-time key pair; given only by tests
     */
    public static function encrypt(string $payload, string $browserKey, string $authSecret, ?string $salt = null, ?array $sender = null): string
    {
        if (strlen($payload) > self::MAX_PAYLOAD) {
            throw new RuntimeException('Push message too long');
        }
        if (! self::isPublicKey($browserKey) || strlen($authSecret) !== 16) {
            throw new RuntimeException('Not a browser push key');
        }
        $salt ??= random_bytes(16);
        $sender ??= self::newKeyPair();

        $browser = openssl_pkey_get_public(self::pem('PUBLIC KEY', (string) hex2bin(self::PUBLIC_PREFIX).$browserKey));
        $shared = $browser === false ? false : openssl_pkey_derive($browser, self::privateKey($sender['private']), 32);
        if ($shared === false) {
            throw new RuntimeException('Key agreement failed');
        }

        $ikm = self::hkdf($authSecret, $shared, "WebPush: info\0".$browserKey.$sender['public'], 32);
        $key = self::hkdf($salt, $ikm, "Content-Encoding: aes128gcm\0", 16);
        $nonce = self::hkdf($salt, $ikm, "Content-Encoding: nonce\0", 12);

        $tag = '';
        // The last (and only) record ends with the delimiter 0x02, and no padding.
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed');
        }

        return $salt.pack('N', self::RECORD_SIZE).chr(strlen($sender['public'])).$sender['public'].$cipher.$tag;
    }

    /**
     * The Authorization header of a request to a push service (RFC 8292 §3): a token signed with
     * our private key for the endpoint's origin, valid until $expires, with how to reach us; and
     * our public key, the one the browser subscribed with.
     */
    public static function vapid(string $endpoint, string $subject, string $publicKey, string $privateKey, int $expires): string
    {
        $url = parse_url($endpoint);
        if (! is_array($url) || ! isset($url['scheme'], $url['host'])) {
            throw new RuntimeException('Not a push endpoint');
        }
        $audience = $url['scheme'].'://'.$url['host'].(isset($url['port']) ? ':'.$url['port'] : '');

        $signed = self::base64url((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']))
            .'.'.self::base64url((string) json_encode(['aud' => $audience, 'exp' => $expires, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($signed, $der, self::privateKey($privateKey), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signing failed');
        }

        return 'vapid t='.$signed.'.'.self::base64url(self::joseSignature((string) $der)).', k='.self::base64url($publicKey);
    }

    public static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** The bytes of base64url text (with or without padding), or null when it is not base64url. */
    public static function fromBase64url(string $text): ?string
    {
        $text = rtrim($text, '=');
        if (preg_match('/^[A-Za-z0-9_-]*$/', $text) !== 1) {
            return null;
        }
        $bytes = base64_decode(strtr($text, '-_', '+/').str_repeat('=', (4 - strlen($text) % 4) % 4), true);

        return $bytes === false ? null : $bytes;
    }

    /** HKDF with SHA-256 (RFC 5869) for at most 32 bytes: one block of output. */
    private static function hkdf(string $salt, string $ikm, string $info, int $length): string
    {
        $prk = hash_hmac('sha256', $ikm, $salt, true);

        return substr(hash_hmac('sha256', $info."\x01", $prk, true), 0, $length);
    }

    /** An ECDSA signature from DER (a sequence of two integers) to the 64 bytes JWS uses: r, then s. */
    private static function joseSignature(string $der): string
    {
        $offset = 2;
        $signature = '';
        foreach (['r', 's'] as $_) {
            if (($der[$offset] ?? '') !== "\x02") {
                throw new RuntimeException('Not an ECDSA signature');
            }
            $length = ord($der[$offset + 1]);
            $signature .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $signature;
    }

    private static function privateKey(string $private): OpenSSLAsymmetricKey
    {
        $key = strlen($private) === 32
            ? openssl_pkey_get_private(self::pem('EC PRIVATE KEY', hex2bin(self::PRIVATE_PREFIX).$private.hex2bin(self::PRIVATE_SUFFIX)))
            : false;
        if ($key === false) {
            throw new RuntimeException('Not a P-256 private key');
        }

        return $key;
    }

    private static function pem(string $label, string $der): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }
}
