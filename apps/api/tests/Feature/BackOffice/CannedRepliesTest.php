<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Catalogue\Models\CannedReply;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Models\Listing;
use App\Shared\Audit\AuditEntry;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Canned replies (K-L-04): moderators' ready notes to sellers in the three languages, from the
 * policy pack, kept by content managers. The moderation console offers them with the seller's
 * language, so the seller reads the note in theirs whatever the moderator reads.
 */
function replyByKey(string $key): CannedReply
{
    return CannedReply::query()->where('key', $key)->firstOrFail();
}

it('loads the pack\'s replies, each in three languages, with its rule or for any rule', function (): void {
    $replies = app(CannedReplies::class)->active();

    expect($replies)->toHaveCount(17)
        ->and(collect($replies)->where('rule_code', 'C04')->pluck('key')->all())->toBe(['c04_contact', 'c04_not_own', 'c04_unrelated'])
        ->and(collect($replies)->whereNull('rule_code')->pluck('key')->all())->toBe(['any_not_allowed', 'any_unclear'])
        ->and(collect($replies)->firstWhere('key', 'c06_text')['text']['si'])->toMatch('/\p{Sinhala}/u')
        ->and(collect($replies)->firstWhere('key', 'c06_text')['text']['ta'])->toMatch('/\p{Tamil}/u');
});

it('offers them in the moderation console with the language the seller reads', function (): void {
    $seller = User::factory()->create(['locale' => 'ta']);
    $ad = app(ListingStateMachine::class)->submit(Listing::factory()->create(['user_id' => $seller->id]), $seller->id);
    signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get("/staff/moderation/{$ad->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('moderation/Review')
        ->where('ad.seller.locale', 'ta')
        ->where('replies', fn ($replies) => count($replies) === 17 && $replies[3]['key'] === 'c04_contact' && isset($replies[3]['text']['ta']))
        ->where('t.moderation.decide.use_reply', 'Use'));

    // The note the moderator sends is the reply as written, in the seller's language.
    $note = replyByKey('c04_contact')->text_ta;
    $this->post("/staff/moderation/{$ad->public_id}/return", ['rule_code' => 'C04', 'reason' => $note])->assertRedirect();
    $this->assertDatabaseHas('moderation_decisions', ['listing_id' => $ad->id, 'rule_code' => 'C04', 'note_to_seller' => $note]);
});

it('lets content managers add, change and retire replies, audited, and only for an ad\'s rules', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/content/replies')->assertForbidden();

    $staff = signInAsStaff(staffMember(StaffRole::ContentManager));
    $this->get('/staff/content/replies?filter[rule]=C04')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('content/replies/Index')
        ->where('replies.total', 3)
        ->where('rules', fn ($rules) => collect($rules)->pluck('value')->contains('C04') && ! collect($rules)->pluck('value')->contains('A01')));

    $texts = ['text_en' => 'The photos are too dark to see the item.', 'text_si' => 'භාණ්ඩය දැකීමට ඡායාරූප ඉතා අඳුරු ය.', 'text_ta' => 'பொருளைப் பார்க்க முடியாத அளவு புகைப்படங்கள் இருண்டவை.', 'position' => 5];

    // An account rule sends no note to a seller; a note is a sentence; a key is plain.
    $this->post('/staff/content/replies/new', ['key' => 'c04_dark', 'rule_code' => 'A01', ...$texts]);
    expect(staffErrorsOn('/staff/content/replies/new'))->toHaveKey('rule_code');
    $this->post('/staff/content/replies/new', ['key' => 'c04_dark', 'rule_code' => 'C04', ...$texts, 'text_si' => 'අඳුරු']);
    expect(staffErrorsOn('/staff/content/replies/new'))->toHaveKey('text_si');
    $this->post('/staff/content/replies/new', ['key' => 'Dark photos', 'rule_code' => 'C04', ...$texts]);
    expect(staffErrorsOn('/staff/content/replies/new'))->toHaveKey('key');

    $this->post('/staff/content/replies/new', ['key' => 'c04_dark', 'rule_code' => 'c04', ...$texts])->assertRedirect();
    $reply = replyByKey('c04_dark');
    expect($reply->rule_code)->toBe('C04')
        ->and(AuditEntry::query()->where('action', 'catalogue.canned_reply.created')->where('actor_id', $staff->id)->exists())->toBeTrue()
        ->and(collect(app(CannedReplies::class)->active())->pluck('key'))->toContain('c04_dark');

    $this->post("/staff/content/replies/{$reply->id}", [...$texts, 'rule_code' => '', 'status' => 'retired'])->assertRedirect();
    expect(replyByKey('c04_dark')->rule_code)->toBeNull()
        ->and(collect(app(CannedReplies::class)->active())->pluck('key'))->not->toContain('c04_dark')
        ->and(AuditEntry::query()->where('action', 'catalogue.canned_reply.updated')->sole()->after)->toMatchArray(['rule_code' => null, 'status' => 'retired']);
});
