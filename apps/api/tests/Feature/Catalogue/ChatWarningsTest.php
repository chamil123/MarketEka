<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportChatWarnings;
use App\Modules\Catalogue\Contracts\ChatWarningAudience;
use App\Modules\Catalogue\Contracts\ChatWarningDetect;
use App\Modules\Catalogue\Contracts\ChatWarnings;
use App\Modules\Catalogue\Models\ChatWarning;
use App\Shared\I18n\Locale;

/**
 * The chat's safety warnings from the policy pack (K-4-05): loaded by `catalogue:import` with their
 * audience and trigger words, read by Messaging, retired (never deleted) when they leave the pack.
 */
function chatWarningsPack(): array
{
    return json_decode((string) file_get_contents(config('catalogue.seed_path').'/policy/out/policy.json'), true);
}

function chatWarningsFile(array $pack): string
{
    $file = tempnam(sys_get_temp_dir(), 'policy');
    file_put_contents($file, json_encode($pack));

    return $file;
}

it('loads the five warnings with who sees them and what sets them off, and loading again changes nothing', function (): void {
    $warnings = app(ChatWarnings::class)->active();

    expect(array_map(static fn ($w): array => [$w->key, $w->shownTo, $w->detect], $warnings))->toBe([
        ['first_contact', ChatWarningAudience::Both, ChatWarningDetect::First],
        ['advance_payment', ChatWarningAudience::Buyer, ChatWarningDetect::Terms],
        ['receipt_image', ChatWarningAudience::Seller, ChatWarningDetect::Terms],
        ['link', ChatWarningAudience::Recipient, ChatWarningDetect::Link],
        ['code_request', ChatWarningAudience::Recipient, ChatWarningDetect::Terms],
    ]);

    $advance = $warnings[1];
    expect($advance->terms)->toContain(['lang' => 'en', 'term' => 'advance'], ['lang' => 'latn', 'term' => 'aththikaram'], ['lang' => 'si', 'term' => 'අත්තිකාරම'], ['lang' => 'ta', 'term' => 'முற்பண'])
        ->and($advance->text(Locale::Sinhala))->toBe(chatWarningsPack()['chat_warnings'][1]['text_si'])
        ->and($warnings[0]->terms)->toBe([]);

    $again = (new ImportChatWarnings)(config('catalogue.seed_path').'/policy/out/policy.json');
    expect($again->toArray())->toMatchArray(['created' => 0, 'updated' => 0, 'unchanged' => 5, 'retired' => 0]);
});

it('retires a warning that left the pack, and refuses one that is not whole', function (): void {
    $pack = chatWarningsPack();
    $pack['chat_warnings'] = array_values(array_filter($pack['chat_warnings'], static fn (array $w): bool => $w['key'] !== 'code_request'));

    expect((new ImportChatWarnings)(chatWarningsFile($pack))->retired)->toBe(1);
    CatalogueCache::bump();
    expect(array_map(static fn ($w): string => $w->key, app(ChatWarnings::class)->active()))->not->toContain('code_request')
        ->and(ChatWarning::query()->where('key', 'code_request')->value('status'))->toBe('retired');

    $bad = chatWarningsPack();
    $bad['chat_warnings'][1]['shown_to'] = 'everyone';
    expect(fn () => (new ImportChatWarnings)(chatWarningsFile($bad)))->toThrow(RuntimeException::class, 'shown_to');

    $bad = chatWarningsPack();
    $bad['chat_warnings'][1]['terms'] = [];
    expect(fn () => (new ImportChatWarnings)(chatWarningsFile($bad)))->toThrow(RuntimeException::class, 'terms exactly when');
});
