<?php

declare(strict_types=1);

namespace App\Shared\Support;

use RuntimeException;
use SplFileObject;

/**
 * Reads a UTF-8 CSV file with a header row into a list of associative rows (strings).
 */
final class Csv
{
    /**
     * @return list<array<string, string>>
     */
    public static function read(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("CSV file not found: {$path}");
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);

        $header = null;
        $rows = [];
        foreach ($file as $line) {
            if (! is_array($line) || $line === [null]) {
                continue;
            }
            /** @var list<string|null> $line */
            if ($header === null) {
                $header = array_map(static fn (?string $h): string => trim((string) preg_replace('/^\x{FEFF}/u', '', (string) $h)), $line);

                continue;
            }
            if (count($line) !== count($header)) {
                throw new RuntimeException("{$path}: a row has ".count($line).' columns, the header has '.count($header));
            }
            $rows[] = array_combine($header, array_map(static fn (?string $v): string => (string) $v, $line));
        }

        return $rows;
    }
}
