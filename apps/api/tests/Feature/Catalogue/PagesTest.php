<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportPages;
use App\Modules\Catalogue\Models\Page;
use App\Shared\Settings\Settings;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

/**
 * The help centre and the about page (K-4-21, ADM-05): pages in three languages, first loaded from
 * the policy pack, then kept by staff. The API gives the list without bodies and one page with its
 * body, in the request's language; a retired page is not found.
 */
function pagesApi(string $path = '', string $locale = 'en'): TestResponse
{
    return test()->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => $locale])->getJson("/api/v1/pages{$path}");
}

it('lists the help pages in their order, in the request\'s language, without their bodies', function (): void {
    pagesApi('?group=help')->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('data.0', [
            'key' => 'posting',
            'group' => 'help',
            'title' => 'Posting an ad',
            'summary' => 'How to post, how long an ad runs, and how to change it.',
        ])
        ->assertJsonPath('data.4.key', 'account')
        ->assertJsonPath('data.5.key', 'payments');
    pagesApi('?group=help', 'si')->assertJsonPath('data.0.title', 'දැන්වීමක් පළ කිරීම');
    pagesApi('?group=help', 'ta')->assertJsonPath('data.2.title', 'விளம்பரங்களைக் கண்டு விற்பவர்களைத் தொடர்புகொள்ளுதல்');

    pagesApi('?group=about')->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'about');
    pagesApi()->assertJsonCount(7, 'data')->assertJsonPath('data.0.key', 'about');
    pagesApi('?group=news')->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
});

it('shows one page with its body, as plain text in blocks', function (): void {
    $page = pagesApi('/decisions', 'si')->assertOk()->json('data');

    expect($page['key'])->toBe('decisions')
        ->and($page['group'])->toBe('help')
        ->and($page['title'])->toBe('දැන්වීමක් ආපසු එවූ විට හෝ ඉවත් කළ විට')
        ->and($page['body'])->toContain("\n\n## අභියාචනා\n\n")
        ->and($page['body'])->toContain('- ඉවත් කිරීම:')
        ->and($page['updated_at'])->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/');

    pagesApi('/about')->assertOk()->assertJsonPath('data.title', 'About Marketeka');
    pagesApi('/careers')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('hides a retired page, and loads the pack again without changing anything', function (): void {
    Page::query()->where('key', 'reporting')->update(['status' => 'retired']);
    CatalogueCache::bump();

    pagesApi('/reporting')->assertNotFound();
    pagesApi('?group=help')->assertJsonCount(5, 'data');

    // The pack brings it back (catalogue:import --force starts again from data/).
    $policy = config('catalogue.seed_path').'/policy/out/policy.json';
    expect((app(ImportPages::class))($policy)->toArray())->toBe(['table' => 'pages', 'created' => 0, 'updated' => 1, 'unchanged' => 6, 'retired' => 0])
        ->and((app(ImportPages::class))($policy)->toArray())->toBe(['table' => 'pages', 'created' => 0, 'updated' => 0, 'unchanged' => 7, 'retired' => 0]);
});

it('gives the website the contact address once an administrator sets one', function (): void {
    $meta = fn () => $this->withHeaders(['Origin' => '', 'Referer' => ''])->getJson('/api/v1/meta')->assertOk();

    $meta()->assertJsonPath('data.contact_email', null);

    app(Settings::class)->update(['contact_email' => '  Help@Example.LK '], staffMember()->id);
    $meta()->assertJsonPath('data.contact_email', 'help@example.lk');

    expect(fn () => app(Settings::class)->update(['contact_email' => 'not an address'], staffMember()->id))
        ->toThrow(ValidationException::class);
    app(Settings::class)->update(['contact_email' => null], staffMember()->id);
    $meta()->assertJsonPath('data.contact_email', null);
});
