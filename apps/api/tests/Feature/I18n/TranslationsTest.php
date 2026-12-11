<?php

declare(strict_types=1);

/**
 * Every user-facing string exists in English, Sinhala and Tamil (08, CLAUDE.md). For each PHP
 * translation file under lang/en and app/Modules/<Module>/lang/en, the Sinhala and Tamil files
 * must have the same keys and placeholders, and must actually be written in their script.
 */

/**
 * @return array<string, mixed>
 */
function translationFile(string $path): array
{
    /** @var array<string, mixed> $lines */
    $lines = require $path;

    return $lines;
}

/**
 * @param  array<string, mixed>  $lines
 * @return array<string, string>
 */
function flattenLines(array $lines, string $prefix = ''): array
{
    $flat = [];
    foreach ($lines as $key => $value) {
        if (is_array($value)) {
            $flat += flattenLines($value, "{$prefix}{$key}.");
        } else {
            $flat["{$prefix}{$key}"] = (string) $value;
        }
    }

    return $flat;
}

/**
 * @return list<string>
 */
function englishTranslationFiles(): array
{
    $files = array_merge(
        glob(lang_path('en/*.php')) ?: [],
        glob(app_path('Modules/*/lang/en/*.php')) ?: [],
    );

    // one separator, so '/en/' can be swapped for '/si/' on Windows too
    return array_map(static fn (string $file): string => str_replace('\\', '/', $file), $files);
}

it('has at least one translation file to check', function (): void {
    expect(englishTranslationFiles())->not->toBeEmpty();
});

it('has every string in Sinhala and Tamil, with the same placeholders', function (): void {
    $problems = [];

    foreach (englishTranslationFiles() as $englishFile) {
        $english = flattenLines(translationFile($englishFile));

        foreach (['si' => '/[\x{0D80}-\x{0DFF}]/u', 'ta' => '/[\x{0B80}-\x{0BFF}]/u'] as $locale => $script) {
            $file = str_replace('/lang/en/', "/lang/{$locale}/", $englishFile);
            $name = basename(dirname($englishFile, 2)).'/'.$locale.'/'.basename($englishFile);

            if (! is_file($file)) {
                $problems[] = "{$name}: file missing";

                continue;
            }

            $translated = flattenLines(translationFile($file));

            foreach (array_diff_key($english, $translated) as $key => $_) {
                $problems[] = "{$name}: missing '{$key}'";
            }
            foreach (array_diff_key($translated, $english) as $key => $_) {
                $problems[] = "{$name}: '{$key}' is not in English";
            }

            foreach (array_intersect_key($translated, $english) as $key => $text) {
                preg_match_all('/:[a-z_]+/', $english[$key], $want);
                preg_match_all('/:[a-z_]+/', $text, $have);
                $wantList = $want[0];
                $haveList = $have[0];
                sort($wantList);
                sort($haveList);
                if ($wantList !== $haveList) {
                    $problems[] = "{$name}: '{$key}' placeholders differ from English";
                }
                if (trim($text) === '') {
                    $problems[] = "{$name}: '{$key}' is empty";
                } elseif (preg_match('/\p{L}/u', $english[$key]) === 1 && preg_match($script, $text) !== 1) {
                    $problems[] = "{$name}: '{$key}' is not written in its script";
                }
            }
        }
    }

    expect($problems)->toBe([], implode(PHP_EOL, $problems));
});
