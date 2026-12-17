<?php

declare(strict_types=1);

use App\Modules\Business\Actions\BusinessHealth;
use App\Modules\Business\Actions\BusinessPersonalData;
use App\Modules\Business\Actions\BusinessRetention;
use App\Modules\Business\Actions\ManageTeam;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Contracts\LeadStatus;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessLead;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Identity\Models\UserVerification;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Notifications\Actions\NoticeText;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Trust\Models\Report;
use App\Shared\I18n\Locale;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
 * The lead inbox (K-5-04, BIZ-05; 09 §5.10; Phase 5 acceptance in 15): the buyers who chatted, saw
 * the number or opened WhatsApp about a verified business's ads, one lead per ad and buyer, for its
 * team. The owner and managers see and give out every lead; an agent sees those on their own ads
 * and those given to them. Whoever may answer a lead answers its chat as the business: the buyer
 * sees the business, never who in the team wrote. A buyer who waits over an hour is told to the
 * team once per wait.
 */

const LEAD_OWNER = '+94771110001';
const LEAD_AGENT = '+94771110002';
const LEAD_MANAGER = '+94771110003';
const LEAD_BUYER = '+94770000001';

beforeEach(function (): void {
    config(['features.business_accounts.default' => true, 'session.lifetime' => 43_200]);
    $this->owner = User::factory()->withPhone(LEAD_OWNER)->create(['display_name' => 'Nimal Perera', 'kind' => MemberKind::Trader]);
    $this->business = leadShop($this->owner);
    $this->agent = User::factory()->withPhone(LEAD_AGENT)->create(['display_name' => 'Kamal Silva']);
    $this->manager = User::factory()->withPhone(LEAD_MANAGER)->create(['display_name' => 'Sunil Fernando']);
    leadTeammate($this->business, $this->agent, 'agent');
    leadTeammate($this->business, $this->manager, 'manager');
    $this->buyer = User::factory()->withPhone(LEAD_BUYER)->create(['display_name' => 'Ruwan']);
    $this->ad = leadAdOf($this->owner);
    $this->agentAd = leadAdOf($this->agent, ['title' => 'Honda Fit 2014']);
});

/** A verified business with its owner (and Identity's approved verification, for the badge). */
function leadShop(User $owner, string $status = 'verified'): Business
{
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id, 'owner_user_id' => $owner->id, 'name' => 'Lanka Motors',
        'slug' => 'lanka-motors-'.$owner->id, 'type' => BusinessType::Company, 'registration_no' => 'PV/'.$owner->id.'77',
        'verification_status' => $status, 'verified_at' => $status === 'verified' ? now() : null, 'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);
    UserVerification::query()->create([
        'user_id' => $owner->id, 'type' => UserVerification::BUSINESS, 'business_id' => $business->id, 'subject_name' => 'Lanka Motors',
        'document_type' => VerificationDocument::cases()[0], 'documents' => [],
        'status' => $status === 'verified' ? VerificationStatus::Approved : VerificationStatus::Pending,
    ]);

    return $business;
}

function leadTeammate(Business $business, User $member, string $role): void
{
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $member->id, 'role' => $role, 'invited_by' => $business->owner_user_id, 'created_at' => now()]);
    app(Affiliations::class)->join($member->id, $business->id);
}

/** A live ad that shows its seller's number and welcomes WhatsApp. */
function leadAdOf(User $seller, array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => $seller->id, 'title' => 'Toyota Axio 2017', 'status' => ListingStatus::Live,
        'contact_phone_ids' => [UserPhone::query()->where('user_id', $seller->id)->value('id')], 'allow_whatsapp' => true,
        'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state,
    ]);
}

/** Acts as the member without a sign-in code (the session test does the same): many switches stay under the code limits. */
function leadAs(?User $member): void
{
    app('auth')->forgetGuards();
    if ($member !== null) {
        test()->actingAs($member);
    }
}

function leadsOf(string $query = ''): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/leads'.$query);
}

function leadChange(string $id, array $body): TestResponse
{
    return test()->withHeaders(fromWebsite())->patchJson("/api/v1/me/business/leads/{$id}", $body);
}

function leadReveal(Listing $ad, string $kind = 'phone'): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/ads/{$ad->public_id}/contact", ['kind' => $kind]);
}

function leadChat(string $conversation): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$conversation}");
}

function leadFor(Listing $ad, User $buyer): ?BusinessLead
{
    return BusinessLead::query()->where('listing_id', $ad->id)->where('buyer_id', $buyer->id)->first();
}

function unreadMessagesCount(): int
{
    return (int) test()->withHeaders(fromWebsite())->getJson('/api/v1/me/unread')->assertOk()->json('data.messages');
}

it('lets the owner and an agent answer the same buyer, who sees both replies from the business (Phase 5 acceptance)', function (): void {
    actAs(LEAD_BUYER);
    $id = startChat($this->ad, 'Is the Axio still available?')->assertCreated()->json('data.id');
    expect(Conversation::query()->where('public_id', $id)->value('business_id'))->toBe($this->business->id);
    $lead = leadFor($this->ad, $this->buyer);
    expect($lead->status)->toBe(LeadStatus::New)
        ->and($lead->conversation_ref)->toBe($id)
        ->and($lead->waiting_since)->not->toBeNull()
        ->and($lead->seller_id)->toBe($this->owner->id);

    // The owner sees the lead in the inbox: the buyer by the name they chose, never by number.
    actAs(LEAD_OWNER);
    $inbox = leadsOf()->assertOk()
        ->assertJsonPath('data.0.id', $lead->public_id)
        ->assertJsonPath('data.0.status', 'new')
        ->assertJsonPath('data.0.buyer', 'Ruwan')
        ->assertJsonPath('data.0.ad.title', 'Toyota Axio 2017')
        ->assertJsonPath('data.0.sources.0.source', 'chat')
        ->assertJsonPath('data.0.unanswered', true)
        ->assertJsonPath('data.0.overdue', false)
        ->assertJsonPath('data.0.conversation', $id)
        ->assertJsonPath('meta.counts', ['all' => 1, 'new' => 1, 'contacted' => 0, 'closed' => 0])
        ->assertJsonPath('meta.can_assign', true)
        ->assertJsonPath('meta.team.*.name', ['Nimal Perera', 'Sunil Fernando', 'Kamal Silva']);
    expect($inbox->getContent())->not->toContain('770000001')->not->toContain('0770000001');

    // The owner gives it to the agent, and answers first.
    leadChange($lead->public_id, ['assignee' => $this->agent->public_id])->assertOk()
        ->assertJsonPath('data.assignee.name', 'Kamal Silva')
        ->assertJsonPath('data.assignee.you', false);
    chatSend($id, 'Yes, it is. Come and see it.')->assertCreated();
    $lead->refresh();
    expect($lead->status)->toBe(LeadStatus::Contacted)
        ->and($lead->answered_at)->not->toBeNull()
        ->and($lead->waiting_since)->toBeNull();

    // The agent answers the same conversation, and sees the owner's reply as the business's, by name.
    actAs(LEAD_AGENT);
    leadsOf('?assignee=mine')->assertOk()->assertJsonPath('data.0.id', $lead->public_id)->assertJsonPath('data.0.assignee.you', true)
        ->assertJsonPath('meta.can_assign', false)->assertJsonPath('meta.team', []);
    leadChat($id)->assertOk()
        ->assertJsonPath('data.role', 'selling')
        ->assertJsonPath('data.for_team', true)
        ->assertJsonPath('data.business', 'Lanka Motors')
        ->assertJsonPath('data.other.name', 'Ruwan')
        ->assertJsonPath('data.messages.1.by_us', true)
        ->assertJsonPath('data.messages.1.from_me', false)
        ->assertJsonPath('data.messages.1.author', 'Nimal Perera');
    $reply = chatSend($id, 'You can see it on Saturday at our yard.')->assertCreated()
        ->assertJsonPath('data.from_me', true)->assertJsonPath('data.by_us', true)->assertJsonPath('data.author', null)->json('data.id');
    expect(chatInbox('?box=selling')->json('data.*.id'))->toBe([$id]);

    // The buyer sees both replies from the business, and not who in the team wrote them.
    actAs(LEAD_BUYER);
    $chat = leadChat($id)->assertOk()
        ->assertJsonPath('data.role', 'buying')
        ->assertJsonPath('data.for_team', false)
        ->assertJsonPath('data.business', null)
        ->assertJsonPath('data.other.verified_business', 'Lanka Motors')
        ->assertJsonPath('data.messages.*.by_us', [true, false, false])
        ->assertJsonPath('data.messages.*.author', [null, null, null])
        ->assertJsonPath('data.messages.2.id', $reply)
        ->assertJsonPath('data.messages.2.body', 'You can see it on Saturday at our yard.');
    expect($chat->getContent())->not->toContain('Kamal');

    // The seller's side shares one unread count (the first message and this one): the agent
    // reading clears it for the owner.
    chatSend($id, 'Saturday is fine. Thank you!')->assertCreated();
    expect(leadFor($this->ad, $this->buyer)->waiting_since)->not->toBeNull();
    leadAs($this->owner);
    expect(unreadMessagesCount())->toBe(2);
    leadAs($this->agent);
    expect(unreadMessagesCount())->toBe(2);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertSuccessful();
    leadAs($this->owner);
    expect(unreadMessagesCount())->toBe(0);
});

it('keeps one lead per buyer and ad, whether they chatted, saw the number or opened WhatsApp', function (): void {
    leadAs($this->buyer);
    leadReveal($this->ad)->assertOk();
    $this->travel(5)->minutes();
    leadReveal($this->ad, 'whatsapp')->assertOk();
    $this->travel(5)->minutes();
    startChat($this->ad, 'Hello, I called you. Is the price final?')->assertCreated();

    $lead = BusinessLead::query()->sole();
    expect($lead->phone_first_at)->not->toBeNull()
        ->and($lead->whatsapp_first_at->greaterThan($lead->phone_first_at))->toBeTrue()
        ->and($lead->chat_first_at->greaterThan($lead->whatsapp_first_at))->toBeTrue()
        ->and($lead->last_activity_at->equalTo($lead->chat_first_at))->toBeTrue()
        ->and($lead->status)->toBe(LeadStatus::New);

    // The same buyer about another of the team's ads, and another buyer: two leads more.
    leadReveal($this->agentAd, 'whatsapp')->assertOk();
    $other = User::factory()->withPhone('+94770000002')->create(['display_name' => null]);
    leadAs($other);
    leadReveal($this->ad)->assertOk();
    expect(BusinessLead::query()->count())->toBe(3);

    leadAs($this->owner);
    leadsOf()->assertOk()->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.buyer', null)
        ->assertJsonPath('data.0.unanswered', false)
        ->assertJsonPath('data.0.conversation', null);
    leadsOf('?source=chat')->assertJsonPath('data.*.sources.*.source', ['chat', 'phone', 'whatsapp']);
    leadsOf('?source=whatsapp')->assertJsonPath('meta.total', 2);
    leadsOf('?ad='.$this->agentAd->public_id)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.seller.name', 'Kamal Silva');
});

it('makes no lead from a guest, a colleague, a private seller, an unverified business, or while business accounts are off', function (): void {
    // A guest's look at the number has no one to answer.
    leadAs(null);
    leadReveal($this->ad)->assertOk();
    // A colleague's contact with the owner's ad.
    leadAs($this->agent);
    leadReveal($this->ad)->assertOk();
    startChat($this->ad, 'Boss, a buyer asked about this one.')->assertCreated();
    // An ad of a seller in no business.
    leadAs($this->buyer);
    leadReveal(leadAdOf(User::factory()->withPhone('+94775555555')->create()))->assertOk();
    // An ad of a business still waiting for its verification.
    $waiting = User::factory()->withPhone('+94776666666')->create(['kind' => MemberKind::Trader]);
    leadShop($waiting, 'pending');
    $before = startChat(leadAdOf($waiting, ['title' => 'Nissan Leaf 2018']), 'Hello?')->assertCreated()->json('data.id');
    expect(Conversation::query()->where('public_id', $before)->value('business_id'))->toBeNull();
    // While business accounts are off.
    config(['features.business_accounts.default' => false]);
    leadReveal($this->agentAd, 'whatsapp')->assertOk();
    $off = startChat($this->agentAd, 'Hello, is it available?')->assertCreated()->json('data.id');

    expect(BusinessLead::query()->count())->toBe(0)
        ->and(Conversation::query()->where('public_id', $off)->value('business_id'))->toBeNull();
    leadAs($this->owner);
    leadsOf()->assertStatus(503)->assertJsonPath('error.code', 'feature_off');

    // A conversation begun before the business was verified stays the seller's own.
    config(['features.business_accounts.default' => true]);
    Business::query()->where('owner_user_id', $waiting->id)->update(['verification_status' => 'verified', 'verified_at' => now()]);
    leadAs($this->buyer);
    chatSend($before, 'Still there?')->assertCreated();
    expect(BusinessLead::query()->count())->toBe(0);
});

it('shows an agent only the leads on their ads and those given to them', function (): void {
    leadAs($this->buyer);
    $ownerChat = startChat($this->ad, 'Is the Axio still available?')->json('data.id');
    $agentChat = startChat($this->agentAd, 'Is the Fit still available?')->json('data.id');
    $ownerLead = leadFor($this->ad, $this->buyer);
    $agentLead = leadFor($this->agentAd, $this->buyer);

    leadAs($this->agent);
    leadsOf()->assertOk()->assertJsonPath('data.*.id', [$agentLead->public_id])
        ->assertJsonPath('meta.counts.all', 1)
        ->assertJsonPath('data.0.can_change_status', true);
    leadChat($ownerChat)->assertNotFound();
    chatSend($ownerChat, 'Hello from the team')->assertNotFound();
    leadChange($ownerLead->public_id, ['status' => 'closed'])->assertNotFound();
    expect(chatInbox()->json('data.*.id'))->toBe([$agentChat]);
    // An agent gives no lead to anyone.
    leadChange($agentLead->public_id, ['assignee' => $this->manager->public_id])->assertForbidden()->assertJsonPath('error.code', 'not_lead_manager');

    // The manager sees all, and gives the owner's lead to the agent.
    leadAs($this->manager);
    leadsOf()->assertOk()->assertJsonPath('meta.total', 2);
    leadChat($ownerChat)->assertOk()->assertJsonPath('data.for_team', true);
    leadChange($ownerLead->public_id, ['assignee' => $this->agent->public_id])->assertOk();
    // Only to someone in the team.
    leadChange($ownerLead->public_id, ['assignee' => $this->buyer->public_id])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['assignee']]]);
    // The agent's own lead, given to the manager: the agent still sees it, but its status is the manager's.
    leadChange($agentLead->public_id, ['assignee' => $this->manager->public_id])->assertOk();

    leadAs($this->agent);
    leadsOf()->assertJsonPath('meta.total', 2);
    leadsOf('?assignee=mine')->assertJsonPath('data.*.id', [$ownerLead->public_id]);
    leadChat($ownerChat)->assertOk();
    chatSend($ownerChat, 'Yes, it is available. When would you like to see it?')->assertCreated();
    leadChange($ownerLead->public_id, ['status' => 'closed'])->assertOk()->assertJsonPath('data.status', 'closed');
    leadsOf('?status=closed')->assertJsonPath('data.*.id', [$ownerLead->public_id]);
    leadsOf('?assignee='.$this->manager->public_id)->assertJsonPath('data.0.can_change_status', false);
    leadChange($agentLead->public_id, ['status' => 'contacted'])->assertForbidden()->assertJsonPath('error.code', 'lead_not_yours');

    // Taken back from the agent: the owner's lead is gone from their inbox and their chats.
    leadAs($this->owner);
    leadsOf('?assignee=unassigned')->assertJsonPath('meta.total', 0);
    leadChange($ownerLead->public_id, ['assignee' => null])->assertOk()->assertJsonPath('data.assignee', null);
    leadsOf('?assignee=unassigned')->assertJsonPath('data.*.id', [$ownerLead->public_id]);
    leadAs($this->agent);
    leadChat($ownerChat)->assertNotFound();
    leadsOf()->assertJsonPath('data.*.id', [$agentLead->public_id]);
});

it('ends a removed member\'s access at once, and their leads leave the inbox', function (): void {
    leadAs($this->buyer);
    $ownerChat = startChat($this->ad, 'Is the Axio still available?')->json('data.id');
    $agentChat = startChat($this->agentAd, 'Is the Fit still available?')->json('data.id');
    leadFor($this->ad, $this->buyer)->forceFill(['assigned_member_id' => $this->agent->id])->save();

    leadAs($this->agent);
    leadChat($ownerChat)->assertOk();
    app(ManageTeam::class)->remove($this->owner->id, $this->agent->public_id);

    // The same signed-in agent, the very next request.
    leadChat($ownerChat)->assertNotFound();
    chatSend($ownerChat, 'Still here')->assertNotFound();
    leadsOf()->assertNotFound()->assertJsonPath('error.code', 'no_team');
    expect(chatInbox()->json('data.*.id'))->toBe([$agentChat])
        ->and(leadFor($this->ad, $this->buyer)->assigned_member_id)->toBeNull()
        ->and(leadFor($this->agentAd, $this->buyer))->toBeNull();

    // Their own ad's conversation is theirs again: the business's team no longer answers it.
    leadChat($agentChat)->assertOk()->assertJsonPath('data.for_team', false);
    leadAs($this->owner);
    leadChat($agentChat)->assertNotFound();
    leadsOf()->assertJsonPath('meta.total', 1);
});

it('tells the team once a wait, after the configured minutes, and the person the lead is given to alone', function (): void {
    $this->owner->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now()])->save();
    $this->manager->forceFill(['email' => 'sunil@example.com', 'email_verified_at' => now()])->save();
    // The manager chose no email for messages: the notice stays in the centre.
    NotificationPreference::query()->create(['user_id' => $this->manager->id, 'type' => 'messages', 'channel' => 'email', 'enabled' => false, 'updated_at' => now()]);
    $alerts = static fn (User $member): int => MemberNotification::query()->where('user_id', $member->id)->where('type', NoticeType::LeadUnanswered->value)->count();

    leadAs($this->buyer);
    $id = startChat($this->ad, 'Is the Axio still available?')->json('data.id');
    ArrayDriver::reset();

    $this->travel(59)->minutes();
    $this->artisan('business:lead-alerts')->assertSuccessful();
    expect($alerts($this->owner))->toBe(0);

    $this->travel(2)->minutes();
    $this->artisan('business:lead-alerts')->assertSuccessful();
    $this->artisan('business:lead-alerts')->assertSuccessful();
    expect($alerts($this->owner))->toBe(1)
        ->and($alerts($this->manager))->toBe(1)
        ->and($alerts($this->agent))->toBe(0)
        ->and(collect(ArrayDriver::$sent)->pluck('channel')->all())->toBe(['email'])
        ->and(collect(ArrayDriver::$sent)->pluck('destination')->all())->toBe(['nimal@example.com'])
        ->and(collect(ArrayDriver::$sent)->pluck('text')->implode(' '))->not->toContain('Is the Axio still available');

    $notice = MemberNotification::query()->where('user_id', $this->owner->id)->where('type', 'lead_unanswered')->sole();
    $sinhala = app(NoticeText::class)->of(NoticeType::LeadUnanswered, $notice->data, Locale::Sinhala);
    expect($notice->data)->toMatchArray(['conversation' => $id, 'name' => 'Ruwan', 'title' => 'Toyota Axio 2017', 'count' => 60])
        ->and($sinhala['path'])->toBe("/messages/{$id}")
        ->and($sinhala['text'])->toContain('Toyota Axio 2017')
        ->and(app(NoticeText::class)->of(NoticeType::LeadUnanswered, $notice->data, Locale::Tamil)['title'])->not->toBe('')
        ->and(app(NoticeText::class)->of(NoticeType::LeadUnanswered, $notice->data, Locale::English)['title'])->toBe('A buyer is waiting for your answer');

    // The team answers; the buyer writes again: a new wait, told again; given to the agent, to them alone.
    leadAs($this->owner);
    chatSend($id, 'Yes, it is.')->assertCreated();
    leadChange(leadFor($this->ad, $this->buyer)->public_id, ['assignee' => $this->agent->public_id])->assertOk();
    leadAs($this->buyer);
    chatSend($id, 'Can I see it today?')->assertCreated();
    $this->travel(61)->minutes();
    $this->artisan('business:lead-alerts')->assertSuccessful();
    expect($alerts($this->owner))->toBe(1)->and($alerts($this->manager))->toBe(1)->and($alerts($this->agent))->toBe(1);

    // A closed lead waits for no one.
    leadAs($this->agent);
    chatSend($id, 'Yes, come after 4 pm.')->assertCreated();
    leadAs($this->buyer);
    chatSend($id, 'Hello?')->assertCreated();
    leadFor($this->ad, $this->buyer)->forceFill(['status' => LeadStatus::Closed])->save();
    $this->travel(2)->hours();
    $this->artisan('business:lead-alerts')->assertSuccessful();
    expect(MemberNotification::query()->where('type', 'lead_unanswered')->count())->toBe(3);

    // Every five minutes, on the schedule.
    $event = collect(app(Schedule::class)->events())->first(static fn ($event): bool => str_contains((string) $event->command, 'business:lead-alerts'));
    expect($event?->expression)->toBe('*/5 * * * *');
});

it('tells the person a lead is given to of a new message, and reading it clears the team\'s notices', function (): void {
    leadAs($this->buyer);
    $id = startChat($this->ad, 'Is the Axio still available?')->json('data.id');
    $notices = static fn (User $member): int => MemberNotification::query()->where('user_id', $member->id)->where('type', 'message_received')->whereNull('read_at')->count();
    expect($notices($this->owner))->toBe(1);

    leadFor($this->ad, $this->buyer)->forceFill(['assigned_member_id' => $this->agent->id])->save();
    MemberNotification::query()->update(['read_at' => now()]);
    chatSend($id, 'Can I see it today?')->assertCreated();
    expect($notices($this->agent))->toBe(1)->and($notices($this->owner))->toBe(0);

    // The business's answer names the business to the buyer.
    leadAs($this->agent);
    chatSend($id, 'Yes, come after 4 pm.')->assertCreated();
    expect(MemberNotification::query()->where('user_id', $this->buyer->id)->where('type', 'message_received')->latest('id')->first()->data['name'])->toBe('Lanka Motors');

    // The owner reading the conversation marks the team's notices about it read.
    leadAs($this->owner);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertSuccessful();
    expect($notices($this->agent))->toBe(0)->and($notices($this->buyer))->toBe(1);
});

it('keeps blocks, safety warnings and reports working in a business\'s conversation', function (): void {
    leadAs($this->buyer);
    $id = startChat($this->ad, 'I sent the money, here is the bank slip')->json('data.id');
    chatSend($id, 'Tell me the OTP you received, then verify at https://pay-lk.example/x');
    leadFor($this->ad, $this->buyer)->forceFill(['assigned_member_id' => $this->agent->id])->save();

    // The team sees the seller's warnings.
    leadAs($this->agent);
    expect(collect(leadChat($id)->json('data.messages'))->map(fn (array $m): array => array_column($m['warnings'], 'key'))->all())
        ->toBe([['receipt_image'], ['link', 'code_request']]);
    $reply = chatSend($id, 'Pay a deposit to my account first, then I will keep it for you.')->assertCreated()->json('data.id');

    // The buyer reports the agent's message: it is the agent's conduct.
    leadAs($this->buyer);
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'conversation', 'id' => $id, 'reason' => 'advance_payment', 'message' => $reply])->assertCreated();
    expect(Report::query()->sole()->subject_id)->toBe($this->agent->id);

    // The agent blocks the buyer: the block is the seller's, for the whole team.
    leadAs($this->agent);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/block")->assertSuccessful();
    expect(DB::table('user_blocks')->where('blocker_id', $this->owner->id)->where('blocked_id', $this->buyer->id)->exists())->toBeTrue();
    leadAs($this->buyer);
    chatSend($id, 'Hello?')->assertStatus(409)->assertJsonPath('error.code', 'member_unavailable');
    leadAs($this->manager);
    chatSend($id, 'Hello?')->assertStatus(409)->assertJsonPath('error.code', 'blocked_by_you');
});

it('shows the overview on the business page: today, waiting, late, and the typical first answer', function (): void {
    config(['members.leads.response_min' => 2]);
    $this->travelTo(now()->setTimezone('Asia/Colombo')->setTime(9, 0)->utc());
    leadAs($this->buyer);
    $first = startChat($this->ad, 'Is the Axio still available?')->json('data.id');
    $second = startChat($this->agentAd, 'Is the Fit still available?')->json('data.id');
    $other = User::factory()->withPhone('+94770000002')->create();
    leadAs($other);
    startChat($this->ad, 'What is the last price?')->assertCreated();

    leadAs($this->owner);
    $this->travel(10)->minutes();
    chatSend($first, 'Yes, it is.')->assertCreated();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertOk()
        ->assertJsonPath('data.leads', ['today' => 3, 'unanswered' => 2, 'overdue' => 0, 'response_seconds' => null, 'unanswered_minutes' => 60]);

    leadAs($this->agent);
    $this->travel(80)->minutes();
    chatSend($second, 'Yes, come and see it.')->assertCreated();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertOk()
        ->assertJsonPath('data.leads', ['today' => 1, 'unanswered' => 0, 'overdue' => 0, 'response_seconds' => null, 'unanswered_minutes' => 60]);

    leadAs($this->owner);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertOk()
        // Answered after 10 and 90 minutes: the middle is 50 minutes.
        ->assertJsonPath('data.leads', ['today' => 3, 'unanswered' => 1, 'overdue' => 1, 'response_seconds' => 3000, 'unanswered_minutes' => 60]);
    leadsOf()->assertJsonPath('meta.summary.overdue', 1)->assertJsonPath('data.*.overdue', [false, false, true])
        ->assertJsonPath('data.2.waiting_minutes', 90)->assertJsonPath('data.0.waiting_minutes', null);
    expect(app(BusinessHealth::class)->now())->toBe(['contacts.business_leads_waiting' => 1]);

    // Not in a team: the inbox is not theirs; a business not yet verified has none yet.
    leadAs($this->buyer);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business')->assertOk()->assertJsonPath('data.leads', null);
    leadsOf()->assertNotFound()->assertJsonPath('error.code', 'no_team');
    $pending = User::factory()->withPhone('+94776666666')->create(['kind' => MemberKind::Trader]);
    leadShop($pending, 'pending');
    leadAs($pending);
    leadsOf()->assertStatus(409)->assertJsonPath('error.code', 'business_not_verified');
});

it('deletes a lead 12 months after its last contact, and with the buyer\'s erasure; the owner\'s copy has no numbers', function (): void {
    leadAs($this->buyer);
    leadReveal($this->ad)->assertOk();
    startChat($this->agentAd, 'Is the Fit still available?')->assertCreated();
    $old = leadFor($this->ad, $this->buyer);
    $old->forceFill(['last_activity_at' => now()->subMonths(12)->subDay()])->save();

    $data = app(BusinessPersonalData::class);
    $copy = $data->export($this->owner->id);
    expect($copy['business_leads'])->toHaveCount(2)
        ->and($copy['business_leads'][0])->toMatchArray(['buyer' => 'Ruwan', 'ad_title' => 'Toyota Axio 2017', 'status' => 'new'])
        ->and(json_encode($copy))->not->toContain('770000001')
        ->and($data->export($this->buyer->id)['leads_about_you'][0])->toMatchArray(['business' => 'Lanka Motors']);

    expect(app(BusinessRetention::class)->rules()['leads']())->toBe(1)
        ->and(BusinessLead::query()->pluck('listing_id')->all())->toBe([$this->agentAd->id]);

    $data->erase($this->buyer->id);
    expect(BusinessLead::query()->count())->toBe(0);
});
