<?php

declare(strict_types=1);

use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\Stats\ListingStatistics;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use App\Modules\Listings\Models\ListingMedia;
use App\Modules\Listings\Models\ListingMonthlyStat;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Modules\Search\Models\Favourite;
use App\Modules\Trust\Models\Appeal;
use App\Modules\Trust\Models\ModerationDecision;
use App\Modules\Trust\Models\Report;
use App\Modules\Trust\Models\Sanction;
use App\Shared\Audit\AuditEntry;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Support\Facades\Storage;

/**
 * The retention job (K-4-19; 12 §1.10, 11 §16 point 4): one configuration file of periods, every
 * module's rules applied each night, and a summary in the audit log, counts only.
 */

/** An ad that moved to a status at a time, as the status machine records it. */
function retentionAd(User $seller, ListingStatus $status, DateTimeInterface $at, array $state = []): Listing
{
    $ad = Listing::factory()->create(['user_id' => $seller->id, 'status' => $status, 'contact_phone_ids' => [7], 'private_values' => null, ...$state]);
    ListingStatusChange::query()->create(['listing_id' => $ad->id, 'from_status' => 'live', 'to_status' => $status->value, 'actor_type' => 'system', 'created_at' => $at]);

    return $ad;
}

function retentionRun(): AuditEntry
{
    test()->artisan('retention:run')->assertSuccessful();

    return AuditEntry::query()->where('action', 'retention.run')->latest('id')->firstOrFail();
}

beforeEach(function (): void {
    Storage::fake('media');
    Storage::fake('local');
    $this->seller = User::factory()->withPhone('+94771234567')->create();
});

it('has one rule for every period in the file, and a period for every rule', function (): void {
    $rules = [];
    foreach (app()->tagged(RetentionTask::TAG) as $task) {
        $rules = [...$rules, ...array_keys($task->rules())];
    }

    expect($rules)->toHaveCount(count(array_unique($rules)))
        ->and(collect($rules)->sort()->values()->all())->toBe(collect(Retention::keys())->sort()->values()->all());
    foreach (Retention::keys() as $key) {
        expect(Retention::period($key)->totalSeconds)->toBeGreaterThan(0);
    }
    expect(fn () => Retention::before('no_such_rule'))->toThrow(InvalidArgumentException::class);
});

it('deletes what is past its period, keeps the rest, and records counts in the audit log', function (): void {
    OtpChallenge::query()->insert([
        ['destination_hash' => 'a', 'code_hash' => 'x', 'purpose' => 'sign_in', 'expires_at' => now()->subDays(31), 'created_at' => now()->subDays(31)],
        ['destination_hash' => 'b', 'code_hash' => 'x', 'purpose' => 'sign_in', 'expires_at' => now()->subDays(2), 'created_at' => now()->subDays(2)],
    ]);
    OutboundMessageLog::query()->insert([
        ['channel' => 'sms', 'template' => 'otp', 'class' => 'transactional', 'destination_hash' => 'a', 'status' => 'sent', 'provider' => 'log', 'created_at' => now()->subMonths(13)],
        ['channel' => 'sms', 'template' => 'otp', 'class' => 'transactional', 'destination_hash' => 'b', 'status' => 'sent', 'provider' => 'log', 'created_at' => now()->subMonths(11)],
    ]);

    $entry = retentionRun();

    expect(OtpChallenge::query()->pluck('destination_hash')->all())->toBe(['b'])
        ->and(OutboundMessageLog::query()->pluck('destination_hash')->all())->toBe(['b'])
        ->and($entry->actor_type->value)->toBe('system')
        ->and($entry->after['done']['otp_challenges'])->toBe(1)
        ->and($entry->after['done']['outbound_messages'])->toBe(1)
        ->and($entry->after['done']['member_sessions'])->toBe(0)
        ->and($entry->after['failed'])->toBe([])
        ->and($entry->after['unapplied'])->toBe([]);

    // Run again: nothing more to do.
    expect(retentionRun()->after['done']['otp_challenges'])->toBe(0);
});

it('goes on when a rule fails, and says which', function (): void {
    config(['retention.periods.broken' => '1 days']);
    app()->bind('retention.broken', fn () => new class implements RetentionTask
    {
        public function rules(): array
        {
            return ['broken' => static fn (): int => throw new RuntimeException('disk full')];
        }
    });
    app()->tag(['retention.broken'], RetentionTask::TAG);
    OtpChallenge::query()->insert(['destination_hash' => 'a', 'code_hash' => 'x', 'purpose' => 'sign_in', 'expires_at' => now()->subDays(40), 'created_at' => now()->subDays(40)]);

    $this->artisan('retention:run')->assertFailed();

    $entry = AuditEntry::query()->where('action', 'retention.run')->sole();
    expect($entry->after['failed'])->toBe(['broken'])
        ->and($entry->after['done']['otp_challenges'])->toBe(1);
});

it('deletes a conversation 24 months after its last message, unless a report about it is open', function (): void {
    $buyer = User::factory()->withPhone('+94777654321')->create();
    $ad = Listing::factory()->create(['user_id' => $this->seller->id]);
    $make = function (int $buyerId, int $listingId, DateTimeInterface $last): Conversation {
        $conversation = Conversation::query()->create(['listing_id' => $listingId, 'buyer_id' => $buyerId, 'seller_id' => $this->seller->id, 'last_message_at' => $last]);
        Message::query()->create(['conversation_id' => $conversation->id, 'sender_id' => $buyerId, 'body' => 'Is it available?', 'created_at' => $last]);

        return $conversation;
    };
    $old = $make($buyer->id, $ad->id, now()->subMonths(25));
    $reported = $make($buyer->id, Listing::factory()->create(['user_id' => $this->seller->id])->id, now()->subMonths(25));
    $recent = $make($buyer->id, Listing::factory()->create(['user_id' => $this->seller->id])->id, now()->subMonths(23));
    Report::query()->create(['reporter_id' => $buyer->id, 'target_type' => 'conversation', 'target_id' => $reported->id, 'subject_id' => $this->seller->id, 'reason' => 'scam']);

    expect(retentionRun()->after['done']['conversations'])->toBe(1)
        ->and(Conversation::query()->pluck('id')->sort()->values()->all())->toBe([$reported->id, $recent->id])
        ->and(Message::query()->where('conversation_id', $old->id)->count())->toBe(0);

    // Once the case is closed, the held one goes too.
    Report::query()->update(['status' => 'actioned']);
    retentionRun();
    expect(Conversation::query()->pluck('id')->all())->toBe([$recent->id]);
});

it('deletes an ended ad\'s photo files after 90 days and anonymises the ad after 24 months', function (): void {
    $sold = retentionAd($this->seller, ListingStatus::Sold, now()->subMonths(25));
    $photo = ListingMedia::query()->create(['user_id' => $this->seller->id, 'listing_id' => $sold->id, 'status' => 'ready', 'upload_type' => 'image/jpeg', 'upload_bytes' => 1000, 'storage_key' => 'photos/a.jpg', 'screen_key' => 'photos/a-s.jpg', 'medium_key' => 'photos/a-m.jpg', 'thumb_key' => 'photos/a-t.jpg', 'phash' => 'ffee']);
    Storage::disk('media')->put('photos/a.jpg', 'x');
    $removed = retentionAd($this->seller, ListingStatus::Removed, now()->subMonths(25));
    $expiredLately = retentionAd($this->seller, ListingStatus::Expired, now()->subDays(30));
    $live = Listing::factory()->create(['user_id' => $this->seller->id, 'status' => ListingStatus::Live]);

    $done = retentionRun()->after['done'];

    expect($done['ended_ad_photos'])->toBe(1)
        ->and($done['ended_ads'])->toBe(1)
        ->and(Storage::disk('media')->exists('photos/a.jpg'))->toBeFalse()
        ->and($photo->refresh()->storage_key)->toBeNull()
        ->and($photo->medium_key)->toBeNull()
        ->and($photo->phash)->toBe('ffee');
    $sold->refresh();
    expect($sold->title)->toBe('')
        ->and($sold->description)->toBe('')
        ->and($sold->contact_phone_ids)->toBe([])
        ->and($sold->anonymised_at)->not->toBeNull()
        ->and($sold->price_minor)->toBe(485_000_000)
        ->and($sold->attribute_values['vehicle_model'])->toBe('axio');
    // A removed ad keeps its text as the evidence of the decision, for the decision's 3 years.
    expect($removed->refresh()->title)->toBe('Toyota Axio 2017')
        ->and($expiredLately->refresh()->title)->toBe('Toyota Axio 2017')
        ->and($live->refresh()->title)->toBe('Toyota Axio 2017');

    $this->travel(12)->months();
    retentionRun();
    expect($removed->refresh()->anonymised_at)->not->toBeNull();
});

it('rolls the figures up to months after 24 months, and the seller\'s totals stay the same', function (): void {
    $ad = Listing::factory()->create(['user_id' => $this->seller->id, 'status' => ListingStatus::Live]);
    $old = now()->subMonths(26)->startOfMonth();
    ListingDailyStat::query()->insert([
        ['listing_id' => $ad->id, 'date' => $old->toDateString(), 'views' => 5, 'reveals' => 1, 'whatsapp_clicks' => 0, 'chats' => 1, 'favourites' => 1],
        ['listing_id' => $ad->id, 'date' => $old->addDays(3)->toDateString(), 'views' => 7, 'reveals' => 0, 'whatsapp_clicks' => 2, 'chats' => 0, 'favourites' => 0],
        ['listing_id' => $ad->id, 'date' => now()->subDays(2)->toDateString(), 'views' => 4, 'reveals' => 0, 'whatsapp_clicks' => 0, 'chats' => 0, 'favourites' => 0],
    ]);
    $before = app(ListingStatistics::class)->of($ad->id);

    expect(retentionRun()->after['done']['daily_stats'])->toBe(2);

    expect(ListingDailyStat::query()->count())->toBe(1)
        ->and(ListingMonthlyStat::query()->sole()->only(['views', 'reveals', 'whatsapp_clicks', 'chats', 'favourites']))
        ->toBe(['views' => 12, 'reveals' => 1, 'whatsapp_clicks' => 2, 'chats' => 1, 'favourites' => 1]);
    app()->forgetInstance(ListingStatistics::class);
    expect(app(ListingStatistics::class)->of($ad->id))->toBe($before);
});

it('forgets a saved ad 90 days after it ended', function (): void {
    $buyer = User::factory()->withPhone('+94777654321')->create();
    $long = retentionAd($this->seller, ListingStatus::Sold, now()->subDays(91));
    $lately = retentionAd($this->seller, ListingStatus::Sold, now()->subDays(10));
    foreach ([$long, $lately] as $ad) {
        Favourite::query()->insert(['user_id' => $buyer->id, 'listing_id' => $ad->id, 'listing_public_id' => $ad->public_id, 'created_at' => now()->subMonths(4)]);
    }

    expect(retentionRun()->after['done']['favourites_of_ended_ads'])->toBe(1)
        ->and(Favourite::query()->pluck('listing_id')->all())->toBe([$lately->id]);
});

it('keeps decisions 3 years and sanctions 5 years after they end, never one in force', function (): void {
    $ad = retentionAd($this->seller, ListingStatus::Removed, now()->subYears(4));
    $decision = ModerationDecision::query()->create(['listing_id' => $ad->id, 'seller_id' => $this->seller->id, 'decision' => 'remove', 'rule_code' => 'P01', 'risk_signals' => [], 'staff_id' => 1, 'created_at' => now()->subYears(4)]);
    Appeal::query()->create(['decision_id' => $decision->id, 'listing_id' => $ad->id, 'user_id' => $this->seller->id, 'original_staff_id' => 1, 'text' => 'It was mine.', 'status' => 'upheld', 'created_at' => now()->subYears(4)]);
    $recent = ModerationDecision::query()->create(['listing_id' => $ad->id, 'seller_id' => $this->seller->id, 'decision' => 'approve', 'risk_signals' => [], 'staff_id' => 1, 'created_at' => now()->subYears(2)]);
    $ended = Sanction::query()->create(['user_id' => $this->seller->id, 'type' => 'suspension', 'reason' => 'Scam ads.', 'staff_id' => 1, 'decision_id' => $decision->id, 'starts_at' => now()->subYears(6), 'ends_at' => now()->subYears(6)->addDays(7), 'created_at' => now()->subYears(6)]);
    $ban = Sanction::query()->create(['user_id' => $this->seller->id, 'type' => 'ban', 'reason' => 'Scam ads.', 'staff_id' => 1, 'starts_at' => now()->subYears(6), 'created_at' => now()->subYears(6)]);

    $done = retentionRun()->after['done'];

    expect($done['moderation_decisions'])->toBe(1)
        ->and(ModerationDecision::query()->pluck('id')->all())->toBe([$recent->id])
        ->and(Appeal::query()->count())->toBe(0)
        ->and($done['sanctions'])->toBe(1)
        ->and(Sanction::query()->pluck('id')->all())->toBe([$ban->id])
        ->and(Sanction::query()->find($ended->id))->toBeNull();
});

it('ends idle devices and app tokens after 90 days', function (): void {
    $session = MemberSession::query()->create(['user_id' => $this->seller->id, 'kind' => 'web', 'device_label' => 'Chrome on Android', 'device_hash' => 'x', 'last_active_at' => now()->subDays(91)]);
    $token = $this->seller->createToken('app');
    $token->accessToken->forceFill(['last_used_at' => now()->subDays(91)])->save();

    $done = retentionRun()->after['done'];

    expect($done['member_sessions'])->toBe(1)
        ->and($done['app_tokens'])->toBe(1)
        ->and(MemberSession::query()->find($session->id))->toBeNull();
});
