<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\ConsentLedger;
use App\Modules\Identity\Contracts\ConsentPurpose;
use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Contracts\LegalDocuments;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Testing\TestResponse;

/**
 * The consent ledger (K-1-13, ACC-06, 06 §9): versioned terms of use and privacy notice that each
 * member accepts, the age declaration, and marketing per channel, off until the member turns it
 * on and read at send time (BR10). Rows are only ever added.
 */
function publishDocument(LegalDocumentKind $kind, int $staffId = 1, ?string $summary = null): int
{
    $documents = app(LegalDocuments::class);
    $text = [];
    foreach (['en' => 'Terms', 'si' => 'නියම', 'ta' => 'விதிமுறைகள்'] as $locale => $word) {
        $text["title_{$locale}"] = "{$word} ({$kind->value})";
        $text["body_{$locale}"] = "## {$word}\n\nText of the {$kind->value} in {$locale}.";
        if ($summary !== null) {
            $text["summary_{$locale}"] = "{$summary} ({$locale})";
        }
    }
    $id = $documents->draft($kind, $text, $staffId);
    $documents->publish($id, $staffId, 'Approved by the owner');

    return $id;
}

function acceptDocuments(array $versions, ?bool $age = true): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/consents/accept', ['versions' => $versions, ...($age === null ? [] : ['age_confirmed' => $age])]);
}

it('asks for nothing while no document is published', function (): void {
    signInMemberByCode()->assertOk()->assertJsonPath('data.pending_documents', []);

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/consents')->assertOk()->assertJsonPath('data', [
        'pending' => [],
        'documents' => [],
        'marketing' => ['whatsapp' => false, 'sms' => false, 'email' => false, 'push' => false],
        'age_confirmed' => false,
    ]);
    $this->getJson('/api/v1/legal/terms')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('asks a member to accept the published terms and privacy notice, with the age declaration', function (): void {
    publishDocument(LegalDocumentKind::Terms);
    publishDocument(LegalDocumentKind::Privacy);

    signInMemberByCode()->assertOk()->assertJsonPath('data.pending_documents', ['terms', 'privacy']);

    acceptDocuments(['terms' => 1, 'privacy' => 1], age: null)
        ->assertUnprocessable()->assertJsonPath('error.fields.age_confirmed.0', 'Confirm that you are 18 or older.');
    acceptDocuments(['terms' => 1, 'privacy' => 1])->assertOk()
        ->assertJsonPath('data.pending', [])
        ->assertJsonPath('data.age_confirmed', true)
        ->assertJsonPath('data.documents.0.kind', 'terms')
        ->assertJsonPath('data.documents.0.accepted_version', 1);

    $user = User::query()->sole();
    expect(Consent::query()->orderBy('id')->get()->map(fn (Consent $c) => [$c->purpose->value, $c->granted, $c->channel])->all())
        ->toBe([['terms', true, 'web'], ['privacy', true, 'web'], ['age_18', true, 'web']])
        ->and(app(ConsentLedger::class)->acceptedCurrentDocuments($user->id))->toBeTrue();
});

it('asks again for a new version, showing what changed, without asking the age again', function (): void {
    publishDocument(LegalDocumentKind::Terms);
    signInMemberByCode();
    acceptDocuments(['terms' => 1])->assertOk();

    publishDocument(LegalDocumentKind::Terms, summary: 'Fees for business accounts');

    $this->withHeaders(fromWebsite(['X-Locale' => 'ta']))->getJson('/api/v1/me/consents')->assertOk()
        ->assertJsonPath('data.pending', ['terms'])
        ->assertJsonPath('data.documents.0.version', 2)
        ->assertJsonPath('data.documents.0.accepted_version', 1)
        ->assertJsonPath('data.documents.0.summary', 'Fees for business accounts (ta)');

    // The page was opened on version 1: a newer one came meanwhile.
    acceptDocuments(['terms' => 1], age: null)->assertStatus(409)->assertJsonPath('error.code', 'document_changed');
    acceptDocuments(['terms' => 2], age: null)->assertOk()->assertJsonPath('data.pending', []);
    expect(Consent::query()->where('purpose', 'age_18')->count())->toBe(1);
});

it('shows the document in force, in the reader\'s language, never a draft', function (): void {
    publishDocument(LegalDocumentKind::Privacy);
    app(LegalDocuments::class)->draft(LegalDocumentKind::Privacy, [], 1);

    $this->withHeaders(['X-Locale' => 'si'])->getJson('/api/v1/legal/privacy')->assertOk()
        ->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.title', 'නියම (privacy)')
        ->assertJsonPath('data.body', "## නියම\n\nText of the privacy in si.")
        ->assertJsonPath('data.summary', null);
    $this->getJson('/api/v1/legal/cookies')->assertNotFound();
});

it('keeps marketing off until the member turns it on, per channel, and the Notifier reads it at send time', function (): void {
    signInMemberByCode();
    $user = User::query()->sole();
    $promo = fn (Channel $channel) => app(Notifier::class)->send(new OutboundMessage($channel, '+94771234567', 'otp', ['code' => '000000'], Locale::English, MessageClass::Marketing, $user->id));

    expect($promo(Channel::WhatsApp)->failure)->toBe('no_consent');

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/consents/marketing', ['channel' => 'whatsapp', 'granted' => true])->assertOk()
        ->assertJsonPath('data.marketing', ['whatsapp' => true, 'sms' => false, 'email' => false, 'push' => false]);
    expect($promo(Channel::WhatsApp)->sent)->toBeTrue()
        ->and($promo(Channel::Sms)->failure)->toBe('no_consent');

    // Withdrawn: a new row, and the very next message is refused.
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/consents/marketing', ['channel' => 'whatsapp', 'granted' => false])->assertOk();
    expect($promo(Channel::WhatsApp)->failure)->toBe('no_consent')
        ->and(Consent::query()->where('purpose', ConsentPurpose::MarketingWhatsApp->value)->pluck('granted')->all())->toBe([true, false])
        ->and(collect(ArrayDriver::$sent)->where('channel', 'whatsapp')->count())->toBe(2); // the sign-in code and one promotion
});

it('never changes or deletes a consent', function (): void {
    signInMemberByCode();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/consents/marketing', ['channel' => 'sms', 'granted' => true])->assertOk();
    $consent = Consent::query()->sole();

    expect(fn () => $consent->forceFill(['granted' => false])->save())->toThrow(LogicException::class)
        ->and(fn () => $consent->delete())->toThrow(LogicException::class)
        ->and(fn () => Consent::query()->update(['granted' => false]))->toThrow(LogicException::class)
        ->and(fn () => Consent::query()->delete())->toThrow(LogicException::class)
        ->and(Consent::query()->sole()->granted)->toBeTrue();
});
