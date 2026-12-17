<?php

declare(strict_types=1);

use App\Modules\AI\Jobs\SuggestDraftValues;
use App\Modules\AI\Models\AiResult;
use App\Shared\Features\Features;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * Details suggested from a draft's photos (D29), end to end with the photo reader faked: queued
 * once a burst of photos is ready, read, chosen, kept with what the seller did with them, and
 * offered to the seller's own draft only. Off by default: nothing runs and every flow works.
 */
const READER = 'http://vision.test';

function readerAnswer(): array
{
    return [
        'model' => 'siglip-base-patch16-224/onnx-int8', 'photos' => 2, 'ms' => 900,
        'fields' => [
            'vehicle_brand' => [['label' => 'Toyota', 'score' => 0.7], ['label' => 'Honda', 'score' => 0.1]],
            'vehicle_model' => [['label' => 'Toyota Aqua', 'score' => 0.62], ['label' => 'Toyota Vitz', 'score' => 0.2]],
            'body_type' => [['label' => 'Hatchback', 'score' => 0.4], ['label' => 'Saloon / sedan', 'score' => 0.35]],
            'colour' => [['label' => 'Silver', 'score' => 0.81], ['label' => 'Grey', 'score' => 0.1]],
        ],
    ];
}

function suggestionsOn(): void
{
    config(['ai.service.url' => READER, 'ai.service.token' => 'secret-token']);
    app(Features::class)->set('ai', true, staffMember()->id, 'Trying suggestions from photos.');
    app(Features::class)->set('ai_suggestions', true, staffMember()->id, 'Trying suggestions from photos.');
}

function suggestionsOf(string $draft): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft}/suggestions");
}

beforeEach(function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
    $this->draft = test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');
});

it('does nothing while the flags are off: no run, and the website is told "off"', function (): void {
    Bus::fake([SuggestDraftValues::class]);
    Http::fake();
    config(['ai.service.url' => READER]);

    uploadPhoto($this->draft);

    Bus::assertNotDispatched(SuggestDraftValues::class);
    Http::assertNothingSent();
    suggestionsOf($this->draft)->assertOk()->assertExactJson(['data' => ['status' => 'off', 'photos' => 0, 'fields' => []]]);
});

it('does nothing without a photo reader configured, whatever the flags say', function (): void {
    suggestionsOn();
    config(['ai.service.url' => '']);
    Bus::fake([SuggestDraftValues::class]);

    uploadPhoto($this->draft);

    Bus::assertNotDispatched(SuggestDraftValues::class);
    suggestionsOf($this->draft)->assertOk()->assertJsonPath('data.status', 'off');
});

it('queues one run for a burst of photos, on the AI queue, after a pause, and says "pending" meanwhile', function (): void {
    suggestionsOn();
    Bus::fake([SuggestDraftValues::class]);

    uploadPhoto($this->draft);
    uploadPhoto($this->draft);
    uploadPhoto($this->draft);

    Bus::assertDispatchedTimes(SuggestDraftValues::class, 1);
    Bus::assertDispatched(SuggestDraftValues::class, fn (SuggestDraftValues $job): bool => $job->draftPublicId === $this->draft
        && $job->queue === 'ai' && $job->delay === 15);
    suggestionsOf($this->draft)->assertOk()->assertJsonPath('data.status', 'pending');
});

it('reads the photos and offers what they suggest, with what follows from the model, without scores', function (): void {
    suggestionsOn();
    Http::fake([READER.'/v1/classify' => Http::response(readerAnswer())]);

    uploadPhoto($this->draft);

    Http::assertSent(function (Request $request): bool {
        $spec = json_decode((string) collect($request->data())->firstWhere('name', 'spec')['contents'], true);
        $images = collect($request->data())->where('name', 'images[]');

        return $request->url() === READER.'/v1/classify'
            && $request->hasHeader('Authorization', 'Bearer secret-token')
            && $images->count() === 1
            && in_array('Toyota', $spec['fields']['vehicle_brand']['labels'], true)
            && ! in_array('Other', $spec['fields']['vehicle_brand']['labels'], true)
            && in_array('Toyota Aqua', $spec['fields']['vehicle_model']['labels'], true);
    });
    suggestionsOf($this->draft)->assertOk()->assertExactJson(['data' => [
        'status' => 'ready',
        'photos' => 1,
        'fields' => [
            'vehicle_brand' => ['value' => 'toyota', 'source' => 'photo'],
            'colour' => ['value' => 'silver', 'source' => 'photo'],
            'vehicle_model' => ['value' => 'toyota_aqua', 'source' => 'photo'],
            'fuel' => ['value' => 'hybrid', 'source' => 'implied'],
            'transmission' => ['value' => 'automatic', 'source' => 'implied'],
            'body_type' => ['value' => 'hatchback', 'source' => 'implied'],
        ],
    ]]);

    $result = AiResult::query()->sole();
    expect($result->subject_type)->toBe('draft')
        ->and($result->subject_id)->toBe($this->draft)
        ->and($result->task)->toBe('draft')
        ->and($result->model)->toBe('siglip-base-patch16-224/onnx-int8')
        ->and($result->cost_micro_usd)->toBe(0)
        ->and((float) $result->confidence)->toBe(0.71)
        ->and($result->output['fields']['vehicle_brand']['score'])->toBe(0.7)
        ->and($result->human_outcome)->toBeNull();
});

it('says "none" when nothing in the photos was clear enough', function (): void {
    suggestionsOn();
    Http::fake([READER.'/v1/classify' => Http::response(['model' => 'm', 'photos' => 1, 'fields' => [
        'vehicle_brand' => [['label' => 'Toyota', 'score' => 0.3], ['label' => 'Honda', 'score' => 0.25]],
    ]])]);

    uploadPhoto($this->draft);

    suggestionsOf($this->draft)->assertOk()->assertExactJson(['data' => ['status' => 'none', 'photos' => 1, 'fields' => []]]);
    expect(AiResult::query()->sole()->output['fields'])->toBe([]);
});

it('never fails a photo when the photo reader is down, and the website is told "none"', function (): void {
    suggestionsOn();
    Http::fake([READER.'/v1/classify' => Http::response(['detail' => 'down'], 503)]);

    $photo = uploadPhoto($this->draft);

    expect($photo['status'])->toBe('ready')
        ->and(AiResult::query()->count())->toBe(0);
    suggestionsOf($this->draft)->assertOk()->assertJsonPath('data.status', 'none');
});

it('reads nothing for a category whose fields a photo cannot show', function (): void {
    suggestionsOn();
    Http::fake();
    $land = test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'land-sale', 'ad_type' => 'sell'])->assertCreated()->json('data.id');

    uploadPhoto($land);

    Http::assertNothingSent();
    suggestionsOf($land)->assertOk()->assertJsonPath('data.status', 'none');
});

it('keeps each member\'s suggestions to themselves', function (): void {
    suggestionsOn();
    $this->travel(31)->seconds();
    signInMemberByCode('+94771111111')->assertOk();
    $this->app['auth']->forgetGuards();

    suggestionsOf($this->draft)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    suggestionsOf('01JNOTADRAFT0000000000000A')->assertNotFound();
});

it('records what the seller did with each suggestion once they save the details', function (): void {
    suggestionsOn();
    Http::fake([READER.'/v1/classify' => Http::response(readerAnswer())]);
    uploadPhoto($this->draft);

    // Kept the brand and the transmission; chose another model and its fuel and body; another colour isn't a field of CAR_VALUES.
    saveDraft($this->draft, ['details' => carDetails()])->assertOk();

    $result = AiResult::query()->sole();
    expect($result->output['outcome'])->toBe([
        'vehicle_brand' => 'accepted',
        'colour' => 'rejected',
        'vehicle_model' => 'edited',
        'fuel' => 'edited',
        'transmission' => 'accepted',
        'body_type' => 'edited',
    ])->and($result->human_outcome)->toBe('edited');

    $this->artisan('ai:suggestions-report', ['--days' => 7])
        ->expectsOutputToContain('1 drafts read, 0 with nothing to suggest')
        ->assertSuccessful();
});

it('deletes runs after twelve months', function (): void {
    AiResult::query()->create(['subject_type' => 'draft', 'subject_id' => 'old', 'task' => 'draft', 'model' => 'm', 'output' => [], 'created_at' => now()->subMonths(13)]);
    AiResult::query()->create(['subject_type' => 'draft', 'subject_id' => 'new', 'task' => 'draft', 'model' => 'm', 'output' => []]);

    $this->artisan('retention:run')->assertSuccessful();

    expect(AiResult::query()->pluck('subject_id')->all())->toBe(['new']);
});
