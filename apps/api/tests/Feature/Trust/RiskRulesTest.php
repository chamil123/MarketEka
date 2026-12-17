<?php

declare(strict_types=1);

use App\Modules\Catalogue\Models\Category;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Listings\Models\Listing;
use App\Modules\Trust\Actions\AssessListing;
use App\Modules\Trust\Models\RiskEvent;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditEntry;

/**
 * The risk rules at posting (K-2-17, TRS-03): every ad sent for review is read against them. A
 * rule that fires holds the ad for a person and puts it in a queue; none rejects an ad. Only with
 * the `auto_approve` flag on does an ad nothing fired on go live without a person.
 */
function eventsOf(Listing $ad): array
{
    return RiskEvent::query()->where('subject_type', 'listing')->where('subject_id', $ad->id)->orderBy('id')->get()
        ->map(static fn (RiskEvent $event): array => [$event->rule, $event->rule_code])->all();
}

function slugOf(string $categoryKey): string
{
    return (string) Category::query()->where('key', $categoryKey)->value('slug');
}

it('puts a clean ad of an established seller in the standard queue, and leaves it for a person', function (): void {
    $ad = sentForReview(establishedSeller());

    expect($ad->status)->toBe(ListingStatus::PendingReview)
        ->and($ad->review_queue)->toBe(ReviewQueue::Standard)
        ->and($ad->risk_score)->toBe(0)
        ->and(eventsOf($ad))->toBe([]);
});

it('approves a clean ad by the rules when switched on, naming the system in the history and the audit log', function (): void {
    config(['features.auto_approve.default' => true]);

    $ad = sentForReview(establishedSeller());

    expect($ad->status)->toBe(ListingStatus::Live)
        ->and($ad->expires_at)->not->toBeNull()
        ->and($ad->statusHistory->last()->actor_type)->toBe(ActorType::System)
        ->and(AuditEntry::query()->where('action', 'listings.listing.approved_by_rules')->where('subject_id', (string) $ad->id)->where('actor_type', 'system')->exists())->toBeTrue();
});

it('never approves by the rules an ad a rule held, or one in a category a person always checks', function (): void {
    config(['features.auto_approve.default' => true]);

    $held = sentForReview(establishedSeller(), ['description' => 'Comes with an air rifle and a scope.']);
    $pet = sentForReview(establishedSeller(), ['title' => 'Labrador puppies'], slugOf('animals.pets'));

    expect($held->status)->toBe(ListingStatus::PendingReview)
        ->and($held->review_queue)->toBe(ReviewQueue::HighRisk)
        ->and($pet->status)->toBe(ListingStatus::PendingReview)
        ->and($pet->review_queue)->toBe(ReviewQueue::Standard);
});

it('holds an ad with a screening term as high risk, with the rule the term points to', function (): void {
    $ad = sentForReview(establishedSeller(), ['description' => "Selling with an AIR  RIFLE in the boot.\nකසිප්පු බෝතල් දෙකක් ද ඇත."]);

    $terms = RiskEvent::query()->where('subject_id', $ad->id)->where('rule', 'screening_term')->get()
        ->map(static fn (RiskEvent $event): array => [$event->rule_code, $event->context['term'], $event->context['field'], $event->context['match']])->all();

    expect($ad->review_queue)->toBe(ReviewQueue::HighRisk)
        // Each rule counts once in the score, however many terms it found.
        ->and($ad->risk_score)->toBe(50)
        // The match is the seller's words, cased as written, with the text's spaces tidied.
        ->and($terms)->toContain(['P01', 'air rifle', 'description', 'AIR RIFLE'], ['P02', 'කසිප්පු', 'description', 'කසිප්පු']);
});

it('does not hold ordinary words that only look like a term', function (): void {
    $ad = sentForReview(establishedSeller(), [
        'title' => 'Royal Enfield Bullet 350',
        'description' => 'Serviced at Gunasekara Motors, Nayana Road. Begun riding in 2019.',
    ]);

    expect(eventsOf($ad))->toBe([])->and($ad->review_queue)->toBe(ReviewQueue::Standard);
});

it('holds contact details and links that reach review without the posting form', function (): void {
    $ad = sentForReview(establishedSeller(), ['description' => 'Call 077 123 4567, or see www.example.lk/cars for more.']);

    $found = RiskEvent::query()->where('subject_id', $ad->id)->orderBy('id')->get()
        ->map(static fn (RiskEvent $event): array => [$event->rule, $event->rule_code, $event->context['match']])->all();

    expect($found)->toBe([
        ['contact_in_text', 'C06', '077 123 4567'],
        ['link_in_text', 'C06', 'www.example.lk/cars'],
    ])->and($ad->review_queue)->toBe(ReviewQueue::HighRisk)
        ->and($ad->risk_score)->toBe(70);
});

it('holds a price outside the category\'s range, which the seller confirmed', function (): void {
    $ad = sentForReview(establishedSeller(), ['price_minor' => 100_000]);

    $event = RiskEvent::query()->where('subject_id', $ad->id)->sole();
    expect([$event->rule, $event->rule_code])->toBe(['price_outside_range', 'C05'])
        ->and($event->context)->toEqual(['price_minor' => 100_000, 'min_minor' => 5_000_000, 'max_minor' => 50_000_000_000, 'currency' => 'LKR']);
});

it('holds a burst of new ads from one seller', function (): void {
    $seller = establishedSeller();
    $ads = [];
    foreach (range(1, 5) as $n) {
        $ads[] = sentForReview($seller, ['title' => "Toyota Axio 201{$n}", 'price_minor' => 400_000_000 + $n]);
        $this->travel(1)->minutes();
    }

    expect($ads[3]->review_queue)->toBe(ReviewQueue::Standard)
        ->and($ads[4]->review_queue)->toBe(ReviewQueue::HighRisk)
        ->and(RiskEvent::query()->where('subject_id', $ads[4]->id)->sole()->context)->toEqual(['count' => 5, 'minutes' => 10]);
});

it('holds the ads of a seller whose other ad staff removed in the strike window', function (): void {
    $seller = establishedSeller();
    $removed = sentForReview($seller, ['title' => 'Air gun']);
    app(ListingStateMachine::class)->remove($removed->public_id, staffMember(StaffRole::Moderator)->id, 'P01', 'An imitation firearm, which the rules do not allow.');

    $this->travel(30)->days();
    $soon = sentForReview($seller, ['title' => 'Toyota Premio 2016']);
    $this->travel(200)->days();
    $later = sentForReview($seller, ['title' => 'Toyota Allion 2015']);

    expect($soon->review_queue)->toBe(ReviewQueue::HighRisk)
        ->and(RiskEvent::query()->where('subject_id', $soon->id)->sole()->context)->toEqual(['count' => 1, 'days' => 180])
        ->and($later->review_queue)->toBe(ReviewQueue::Standard);
});

it('puts new sellers in launch categories in their own queue, and not elsewhere', function (): void {
    $newAccount = User::factory()->create();
    $car = sentForReview($newAccount);
    $sofa = sentForReview($newAccount, ['title' => 'Teak sofa set'], slugOf('home.furniture'));
    $neverPosted = sentForReview(User::factory()->create(['created_at' => now()->subDays(60)]), ['title' => 'iPhone 13', 'price_minor' => 15_000_000], slugOf('mobiles.phones'));

    expect($car->review_queue)->toBe(ReviewQueue::NewSeller)
        ->and($car->risk_score)->toBe(20)
        ->and(RiskEvent::query()->where('subject_id', $car->id)->sole()->context)->toEqual(['reason' => 'new_account', 'days' => 0])
        ->and($sofa->review_queue)->toBe(ReviewQueue::Standard)
        ->and($neverPosted->review_queue)->toBe(ReviewQueue::NewSeller)
        ->and(RiskEvent::query()->where('subject_id', $neverPosted->id)->sole()->context)->toEqual(['reason' => 'first_ad', 'days' => 60]);
});

it('holds an ad whose photo is also on an ad of another account, and says where (K-7-07)', function (): void {
    // Made-up perceptual hashes: the car, the same car saved again (3 of 64 bits differ), and two other photos.
    [$car, $carAgain, $interior, $other] = ['a5a5a5a5a5a5a5a5', 'a5a5a5a5a5a5a5a2', '0f0f3c3cf0f0c3c3', '3c3c0ff0c3c3f00f'];
    $owner = establishedSeller();
    $original = sentWithPhotos($owner, [$car, $interior], ['title' => 'Toyota Aqua 2015']);
    $this->travel(2)->days();

    $copy = sentWithPhotos(establishedSeller(), [$carAgain, $other], ['title' => 'Toyota Aqua 2015 urgent sale']);
    // The owner's own photos on another of their ads are not this rule's business (the same-account check, K-2-16).
    $ownAgain = sentWithPhotos($owner, [$interior], ['title' => 'Toyota Aqua 2015 interior parts']);

    $event = RiskEvent::query()->where('subject_id', $copy->id)->sole();
    expect($copy->review_queue)->toBe(ReviewQueue::HighRisk)
        ->and($copy->risk_score)->toBe(40)
        // Still an ad waiting for a person: the rule holds, it never rejects.
        ->and($copy->status)->toBe(ListingStatus::PendingReview)
        ->and([$event->rule, $event->rule_code])->toBe(['photo_reused', 'C04'])
        ->and($event->context)->toEqual(['photos' => 1, 'ads' => 1, 'accounts' => 1, 'removed' => 0, 'examples' => $original->public_id, 'days' => 365])
        ->and(eventsOf($original))->toBe([])
        ->and(eventsOf($ownAgain))->toBe([]);
});

it('names the ads staff removed first, never compares plain photos, and looks back only so far (K-7-07)', function (): void {
    [$car, $plain] = ['a5a5a5a5a5a5a5a5', '0000000000000001'];
    $scam = sentWithPhotos(establishedSeller(), [$car, $plain], ['title' => 'Toyota Aqua 2015 pay advance']);
    app(ListingStateMachine::class)->remove($scam->public_id, staffMember(StaffRole::Moderator)->id, 'F03', 'Uses another seller\'s photos and name.');
    $this->travel(1)->days();
    $other = sentWithPhotos(establishedSeller(), [$car], ['title' => 'Toyota Aqua 2015']);
    $this->travel(1)->days();

    // A white wall is on thousands of ads: it says nothing.
    $wall = sentWithPhotos(establishedSeller(), [$plain], ['title' => 'Honda Fit 2014']);
    $again = sentWithPhotos(establishedSeller(), [$car], ['title' => 'Aqua 2015 quick sale']);

    expect(eventsOf($wall))->toBe([])
        ->and(RiskEvent::query()->where('subject_id', $again->id)->sole()->context)
        ->toEqual(['photos' => 1, 'ads' => 2, 'accounts' => 2, 'removed' => 1, 'examples' => "{$scam->public_id},{$other->public_id}", 'days' => 365]);

    // After the look-back time, the old photos are no longer compared.
    $this->travel(400)->days();
    $muchLater = sentWithPhotos(establishedSeller(), [$car], ['title' => 'Toyota Aqua 2015 one owner']);

    expect(eventsOf($muchLater))->toBe([]);
});

it('counts a deleted ad that has the photo, but names only ads staff can open (K-7-07)', function (): void {
    $car = 'a5a5a5a5a5a5a5a5';
    $deleted = sentWithPhotos(establishedSeller(), [$car], ['title' => 'Toyota Aqua 2015']);
    $kept = sentWithPhotos(establishedSeller(), [$car], ['title' => 'Toyota Aqua 2015 hybrid']);
    // Deleted by its seller, or with their account: its photo is evidence until retention removes it.
    $deleted->delete();

    $again = sentWithPhotos(establishedSeller(), [$car], ['title' => 'Aqua 2015 quick sale']);

    expect(RiskEvent::query()->where('subject_id', $again->id)->sole()->context)
        ->toEqual(['photos' => 1, 'ads' => 2, 'accounts' => 2, 'removed' => 0, 'examples' => $kept->public_id, 'days' => 365]);
});

it('switches the photo rule off from configuration (K-7-07)', function (): void {
    config(['risk.rules.photo_reused.enabled' => false]);
    sentWithPhotos(establishedSeller(), ['a5a5a5a5a5a5a5a5']);

    $copy = sentWithPhotos(establishedSeller(), ['a5a5a5a5a5a5a5a5']);

    expect(eventsOf($copy))->toBe([])->and($copy->review_queue)->toBe(ReviewQueue::Standard);
});

it('reads an ad again each time it is sent for review, and only once each time', function (): void {
    $seller = establishedSeller();
    $ad = sentForReview($seller, ['description' => 'Comes with an air rifle.']);
    $events = count(eventsOf($ad));
    app(AssessListing::class)->assess($ad->id);
    expect(count(eventsOf($ad)))->toBe($events)->and($ad->refresh()->review_queue)->toBe(ReviewQueue::HighRisk);

    app(ListingStateMachine::class)->returnToSeller($ad->public_id, staffMember(StaffRole::Moderator)->id, 'C03', 'Take the air rifle out of the description.');
    $ad->refresh()->update(['description' => 'One owner, full service record.']);
    app(ListingStateMachine::class)->submit($ad->refresh(), $seller->id);

    expect($ad->refresh()->review_queue)->toBe(ReviewQueue::Standard)
        ->and($ad->risk_score)->toBe(0)
        ->and(count(eventsOf($ad)))->toBe($events);
});

it('leaves an ad alone once a moderator has decided it', function (): void {
    config(['features.auto_approve.default' => true]);
    $ad = sentForReview(establishedSeller(), ['description' => 'Comes with an air rifle.']);
    app(ListingStateMachine::class)->approve($ad->public_id, staffMember(StaffRole::Moderator)->id);
    $events = count(eventsOf($ad));

    // As if the queue ran late: the ad is decided, so the rules do nothing.
    Listing::query()->whereKey($ad->id)->update(['review_queue' => null]);
    app(AssessListing::class)->assess($ad->id);

    expect(count(eventsOf($ad)))->toBe($events)
        ->and($ad->refresh()->status)->toBe(ListingStatus::Live)
        ->and(AuditEntry::query()->where('action', 'listings.listing.approved_by_rules')->exists())->toBeFalse();
});

it('switches a rule off from configuration', function (): void {
    config(['risk.rules.screening_term.enabled' => false]);

    $ad = sentForReview(establishedSeller(), ['description' => 'Comes with an air rifle.']);

    expect(eventsOf($ad))->toBe([])->and($ad->review_queue)->toBe(ReviewQueue::Standard);
});

it('deletes risk events after 12 months', function (): void {
    $ad = sentForReview(establishedSeller(), ['description' => 'Comes with an air rifle.']);
    $this->travel(13 * 30)->days();

    $this->artisan('retention:run')->assertSuccessful();

    expect(eventsOf($ad))->toBe([]);
});
