<?php

declare(strict_types=1);

use App\Modules\Notifications\Channels\WebPushCrypto;

/*
 * Web push cryptography (K-4-13): RFC 8291's worked example (§5), and VAPID tokens (RFC 8292)
 * that a push service would accept.
 */

const RFC8291 = [
    'plaintext' => 'When I grow up, I want to be a watermelon',
    'as_private' => 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw',
    'as_public' => 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8',
    'ua_public' => 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4',
    'auth_secret' => 'BTBZMqHH6r4Tts7J_aSIgg',
    'salt' => 'DGv6ra1nlYgDCS1FRnbzlw',
    'body' => 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
];

function rfcBytes(string $key): string
{
    return (string) WebPushCrypto::fromBase64url(RFC8291[$key]);
}

it('encrypts exactly as the worked example of RFC 8291', function (): void {
    $body = WebPushCrypto::encrypt(
        RFC8291['plaintext'],
        rfcBytes('ua_public'),
        rfcBytes('auth_secret'),
        rfcBytes('salt'),
        ['private' => rfcBytes('as_private'), 'public' => rfcBytes('as_public')],
    );

    expect(WebPushCrypto::base64url($body))->toBe(RFC8291['body']);
});

it('finds the public half of a private key, and makes new pairs on P-256', function (): void {
    expect(WebPushCrypto::publicOf(rfcBytes('as_private')))->toBe(rfcBytes('as_public'));

    $pair = WebPushCrypto::newKeyPair();
    expect(strlen($pair['private']))->toBe(32)
        ->and(WebPushCrypto::isPublicKey($pair['public']))->toBeTrue()
        ->and(WebPushCrypto::publicOf($pair['private']))->toBe($pair['public'])
        ->and(WebPushCrypto::newKeyPair()['private'])->not->toBe($pair['private']);
});

it('tells a browser key from bytes that are not one', function (): void {
    expect(WebPushCrypto::isPublicKey(rfcBytes('ua_public')))->toBeTrue()
        ->and(WebPushCrypto::isPublicKey("\x04".str_repeat("\x01", 64)))->toBeFalse()
        ->and(WebPushCrypto::isPublicKey(substr(rfcBytes('ua_public'), 0, 33)))->toBeFalse()
        ->and(WebPushCrypto::fromBase64url('not base64!'))->toBeNull()
        ->and(WebPushCrypto::fromBase64url('BTBZMqHH6r4Tts7J_aSIgg=='))->toBe(rfcBytes('auth_secret'));
});

it('refuses a message too long for one record', function (): void {
    WebPushCrypto::encrypt(str_repeat('a', WebPushCrypto::MAX_PAYLOAD + 1), rfcBytes('ua_public'), rfcBytes('auth_secret'));
})->throws(RuntimeException::class);

it('signs a VAPID token for the push service, with our public key beside it', function (): void {
    $pair = WebPushCrypto::newKeyPair();
    $header = WebPushCrypto::vapid('https://fcm.googleapis.com/fcm/send/abc:def', 'https://marketeka.com', $pair['public'], $pair['private'], 1_900_000_000);

    expect($header)->toMatch('/^vapid t=[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+, k=[A-Za-z0-9_-]+$/');
    preg_match('/^vapid t=([^,]+), k=(.+)$/', $header, $m);
    [$head, $claims, $signature] = explode('.', $m[1]);

    expect(json_decode((string) WebPushCrypto::fromBase64url($head), true))->toBe(['typ' => 'JWT', 'alg' => 'ES256'])
        ->and(json_decode((string) WebPushCrypto::fromBase64url($claims), true))->toBe(['aud' => 'https://fcm.googleapis.com', 'exp' => 1_900_000_000, 'sub' => 'https://marketeka.com'])
        ->and(WebPushCrypto::fromBase64url($m[2]))->toBe($pair['public']);

    // The signature is r and s, 32 bytes each (JWS), and verifies with the public key.
    $raw = (string) WebPushCrypto::fromBase64url($signature);
    expect(strlen($raw))->toBe(64);
    $integer = static function (string $bytes): string {
        $bytes = ltrim($bytes, "\0");
        if ($bytes === '' || ord($bytes[0]) > 0x7F) {
            $bytes = "\0".$bytes;
        }

        return "\x02".chr(strlen($bytes)).$bytes;
    };
    $sequence = $integer(substr($raw, 0, 32)).$integer(substr($raw, 32));
    $der = "\x30".chr(strlen($sequence)).$sequence;
    $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode((string) hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$pair['public']), 64, "\n")."-----END PUBLIC KEY-----\n";

    expect(openssl_verify($head.'.'.$claims, $der, $pem, OPENSSL_ALGO_SHA256))->toBe(1);
});
