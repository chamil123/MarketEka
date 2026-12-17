<?php

declare(strict_types=1);

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportRuleCodes;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Catalogue\Contracts\RuleDecision;
use App\Modules\Catalogue\Models\RuleCode;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use Illuminate\Validation\ValidationException;

/**
 * The published posting rules (K-2-18, BR7): loaded from data/policy, read in three languages, and
 * required by every staff return or removal, with a rule that fits the decision.
 */
function policyJson(): string
{
    return config('catalogue.seed_path').'/policy/out/policy.json';
}

it('loads the 45 rules of the policy pack, and loading again changes nothing', function (): void {
    expect(RuleCode::query()->count())->toBe(45);

    $again = (new ImportRuleCodes)(policyJson());
    expect($again->toArray())->toMatchArray(['created' => 0, 'updated' => 0, 'unchanged' => 45, 'retired' => 0]);

    $c04 = app(RuleCodes::class)->find('C04');
    expect($c04?->decision)->toBe(RuleDecision::Return)
        ->and($c04?->returns())->toBeTrue()
        ->and($c04?->removes())->toBeFalse()
        ->and(app(RuleCodes::class)->find('P01')?->removes())->toBeTrue()
        ->and(app(RuleCodes::class)->find('A01')?->removes())->toBeTrue()
        ->and(app(RuleCodes::class)->find('G01')?->appliesTo)->toBe(['animals.pets', 'animals.farm']);

    // The pack's appeals rules: every decision can be appealed, but L01 and A02 (K-2-19), and a hidden review (R, K-5-09).
    $closed = array_values(array_map(static fn ($rule) => $rule->code, array_filter(app(RuleCodes::class)->all(), static fn ($rule) => ! $rule->appealable)));
    expect($closed)->toBe(['A02', 'R01', 'R02', 'R03', 'R04', 'L01']);
});

it('retires a rule that left the pack, and still reads it for old decisions', function (): void {
    $policy = json_decode((string) file_get_contents(policyJson()), true);
    $policy['rule_codes'] = array_values(array_filter($policy['rule_codes'], static fn (array $rule): bool => $rule['code'] !== 'C09'));
    $file = tempnam(sys_get_temp_dir(), 'policy');
    file_put_contents($file, json_encode($policy));

    expect((new ImportRuleCodes)($file)->retired)->toBe(1);
    CatalogueCache::bump();

    $codes = array_map(static fn ($rule) => $rule->code, app(RuleCodes::class)->all());
    expect($codes)->not->toContain('C09')->toHaveCount(44)
        ->and(app(RuleCodes::class)->find('C09')?->active)->toBeFalse();
});

it('publishes the rules by group in the language of the request', function (): void {
    $response = $this->getJson('/api/v1/rules', ['X-Locale' => 'si'])->assertOk();

    expect(array_column($response->json('data'), 'key'))->toBe(['P', 'G', 'C', 'D', 'F', 'A', 'R', 'L'])
        ->and($response->json('data.0.name'))->toBe('තහනම් භාණ්ඩ')
        ->and($response->json('data.0.rules.0.code'))->toBe('P01')
        ->and($response->json('data.0.rules.0.title'))->toBe('ආයුධ සහ පුපුරණ ද්‍රව්‍ය')
        ->and($response->json('data.0.rules.0.decision'))->toBe('remove');
    $content = collect($response->json('data'))->firstWhere('key', 'C');
    expect(collect($content['rules'])->firstWhere('code', 'C04')['fix_hint'])->toBeString()->not->toBe('');
});

it('takes a staff return or removal only with a published rule that fits it', function (): void {
    $lifecycle = app(ListingLifecycle::class);
    $ad = Listing::factory()->create(['status' => ListingStatus::PendingReview]);
    $reason = 'The photos show a different car from the one described.';

    $error = static function (callable $decide): string {
        try {
            $decide();
        } catch (ValidationException $e) {
            return (string) ($e->errors()['rule_code'][0] ?? '');
        }

        return '';
    };

    expect($error(fn () => $lifecycle->returnToSeller($ad->public_id, 1, 'Z99', $reason)))->toBe('Name the published rule, such as C04.')
        ->and($error(fn () => $lifecycle->returnToSeller($ad->public_id, 1, 'P01', $reason)))->toContain('Rule P01 is for ads that cannot be published')
        ->and($error(fn () => $lifecycle->remove($ad->public_id, 1, 'C04', $reason)))->toContain('Rule C04 is for something the seller can fix');

    $lifecycle->returnToSeller($ad->public_id, 1, 'C05', $reason);
    expect($ad->refresh()->status)->toBe(ListingStatus::Returned);
});
