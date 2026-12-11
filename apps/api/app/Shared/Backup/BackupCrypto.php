<?php

declare(strict_types=1);

namespace App\Shared\Backup;

use RuntimeException;

/**
 * Encrypts a backup as a stream (K-1-06), with libsodium's secretstream (XChaCha20-Poly1305): every
 * chunk is authenticated, and the last one is marked, so a file cut short, changed or made with
 * another key is refused, never restored half-way.
 *
 * File: "KSHB1\n", the stream's 24-byte header, then chunks of [4-byte length][ciphertext].
 */
final class BackupCrypto
{
    public const string MAGIC = "KSHB1\n";

    private const int CHUNK = 1 << 20;

    /** A new key, as BACKUP_KEY holds it. */
    public static function newKey(): string
    {
        return base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen());
    }

    /** The key from its base64 form; an error says what is wrong, never the key. */
    public static function key(?string $base64): string
    {
        $key = is_string($base64) ? base64_decode($base64, true) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('BACKUP_KEY is missing or is not a key from `php artisan backup:key`: no backup is made without one.');
        }

        return $key;
    }

    /**
     * @param  resource  $in
     * @param  resource  $out
     */
    public static function encrypt($in, $out, string $key): void
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        self::write($out, self::MAGIC.$header);

        $chunk = self::read($in);
        do {
            $next = self::read($in);
            $tag = $next === '' ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $sealed = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
            self::write($out, pack('N', strlen($sealed)).$sealed);
            $chunk = $next;
        } while ($chunk !== '');
    }

    /**
     * @param  resource  $in
     * @param  resource  $out
     *
     * @throws RuntimeException a file that is not a backup, was changed or cut short, or another key
     */
    public static function decrypt($in, $out, string $key): void
    {
        $head = fread($in, strlen(self::MAGIC) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        if (! is_string($head) || ! str_starts_with($head, self::MAGIC)) {
            throw new RuntimeException('Not a Marketeka backup.');
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(substr($head, strlen(self::MAGIC)), $key);

        while (true) {
            $length = fread($in, 4);
            if (! is_string($length) || strlen($length) !== 4) {
                throw new RuntimeException('The backup ends before its last part: it was cut short.');
            }
            $size = (int) unpack('N', $length)[1];
            $sealed = $size > 0 ? (string) stream_get_contents($in, $size) : '';
            if (strlen($sealed) !== $size) {
                throw new RuntimeException('The backup ends before its last part: it was cut short.');
            }
            $opened = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $sealed);
            if ($opened === false) {
                throw new RuntimeException('The backup was changed, or was made with another key.');
            }
            [$plain, $tag] = $opened;
            self::write($out, $plain);
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                return;
            }
        }
    }

    /** @param resource $in */
    private static function read($in): string
    {
        $data = '';
        while (strlen($data) < self::CHUNK && ! feof($in)) {
            $part = fread($in, self::CHUNK - strlen($data));
            if ($part === false || $part === '') {
                break;
            }
            $data .= $part;
        }

        return $data;
    }

    /** @param resource $out */
    private static function write($out, string $data): void
    {
        if ($data !== '' && fwrite($out, $data) !== strlen($data)) {
            throw new RuntimeException('Could not write the backup.');
        }
    }
}
