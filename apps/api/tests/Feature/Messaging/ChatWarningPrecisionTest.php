<?php

declare(strict_types=1);

use App\Modules\Messaging\Actions\SafetyWarnings;

/**
 * The chat warnings' precision test (K-4-06, 15 Phase 4 acceptance): every phrase the policy pack
 * says should warn sets off its warning, in each language and in romanised spelling; no harmless
 * phrase sets off any. The phrases are data/policy/src/chat_phrases.csv, each marked "claude" (a
 * draft) or "native" (written, corrected or confirmed by a native speaker). Native speakers work on
 * them in the policy pack's review workbook, and `read_review.py` writes their changes back.
 *
 * @return list<array{0: string, 1: string, 2: string}>
 */
function chatTestPhrases(string $expect): array
{
    $pack = json_decode((string) file_get_contents(dirname(__DIR__, 5).'/data/policy/out/policy.json'), true);

    return array_values(array_map(
        static fn (array $row): array => [$row['warning'], $row['lang'], $row['phrase']],
        array_filter($pack['chat_test_phrases'], static fn (array $row): bool => $row['expect'] === $expect),
    ));
}

it('warns on a phrase meant to', function (string $warning, string $lang, string $phrase): void {
    expect(app(SafetyWarnings::class)->detect($phrase))->toContain($warning);
})->with(chatTestPhrases('warn'));

it('stays quiet on a harmless phrase', function (string $none, string $lang, string $phrase): void {
    expect(app(SafetyWarnings::class)->detect($phrase))->toBe([]);
})->with(chatTestPhrases('harmless'));
