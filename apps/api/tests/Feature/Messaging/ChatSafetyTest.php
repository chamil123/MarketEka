<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\ChatWarnings;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Models\Message;
use App\Shared\I18n\Locale;
use Illuminate\Testing\TestResponse;

/**
 * Chat safety (MSG-04, FR-M4, K-4-05): the policy pack's warnings under the messages that set
 * them off, each to the side it is meant for and in their language; the safety line at the top;
 * "New member" on a young account. A warning only warns: the message is stored and shown as written.
 */
beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.', 'created_at' => now()->subYear()]);
    $this->buyer = User::factory()->withPhone('+94770000001')->create(['display_name' => 'Nimal', 'created_at' => now()->subDays(3)]);
    $this->ad = chatAd($this->seller);
});

function chatWarningText(string $key, Locale $locale): string
{
    foreach (app(ChatWarnings::class)->active() as $warning) {
        if ($warning->key === $key) {
            return $warning->text($locale);
        }
    }
    throw new RuntimeException("no warning {$key}");
}

function viewConversation(string $id, string $locale = 'en'): TestResponse
{
    return test()->withHeaders([...fromWebsite(), 'X-Locale' => $locale])->getJson("/api/v1/conversations/{$id}");
}

/** @return list<list<string>> the keys of the warnings under each message, oldest first */
function warningKeys(TestResponse $response): array
{
    return array_map(static fn (array $m): array => array_column($m['warnings'], 'key'), $response->json('data.messages'));
}

it('warns the buyer about an advance, whoever mentions it, and stores the message as written', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs('+94771234567');
    $reply = chatSend($id, 'Yes. Please pay an advance of Rs. 5,000 to reserve it.')->assertCreated();
    // The seller wrote it, and is not the one who would pay: nothing for them.
    expect($reply->json('data.warnings'))->toBe([])
        ->and($reply->json('data.body'))->toBe('Yes. Please pay an advance of Rs. 5,000 to reserve it.')
        ->and(Message::query()->latest('id')->first()->meta)->toBe(['warnings' => ['advance_payment']]);

    actAs('+94770000001');
    viewConversation($id, 'si')->assertOk()
        ->assertJsonPath('data.messages.0.warnings', [])
        ->assertJsonPath('data.messages.1.warnings', [['key' => 'advance_payment', 'text' => chatWarningText('advance_payment', Locale::Sinhala)]]);

    // The buyer offering one is warned too, at once, in the answer to their own message.
    chatSend($id, 'Can I pay in advance and collect it on Sunday?')->assertCreated()
        ->assertJsonPath('data.warnings.0.key', 'advance_payment');
});

it('warns the seller about receipts and transfers, and the one who receives a link or a request for a code', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'I sent the money, here is the bank slip')->json('data.id');
    chatSend($id, 'Tell me the OTP you received, then verify at https://pay-lk.example/x');

    actAs('+94771234567');
    expect(warningKeys(viewConversation($id)))->toBe([['receipt_image'], ['link', 'code_request']]);
    viewConversation($id, 'ta')->assertJsonPath('data.messages.1.warnings.1.text', chatWarningText('code_request', Locale::Tamil));

    // The buyer, who wrote them: the receipt warning is the seller's, the link and the code the receiver's.
    actAs('+94770000001');
    expect(warningKeys(viewConversation($id)))->toBe([[], []]);

    // The seller asking for a code: now the buyer is the one warned.
    actAs('+94771234567');
    chatSend($id, 'ඔයාට ආපු කෝඩ් එක කියන්න');
    actAs('+94770000001');
    expect(warningKeys(viewConversation($id))[2])->toBe(['code_request']);
});

it('opens every conversation with the safety line, and labels a new member', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    viewConversation($id, 'ta')->assertOk()
        ->assertJsonPath('data.safety', chatWarningText('first_contact', Locale::Tamil))
        ->assertJsonPath('data.other.new_member', false);

    // The buyer joined 3 days ago: the seller sees the label.
    actAs('+94771234567');
    viewConversation($id)->assertJsonPath('data.other.new_member', true);
    chatInbox()->assertJsonPath('data.0.other.new_member', true);

    config(['chat.new_member_days' => 2]);
    viewConversation($id)->assertJsonPath('data.other.new_member', false);
});
