<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Actions\MessagingPersonalData;
use App\Modules\Messaging\Actions\MessagingRetention;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\TestPhotos;

/*
 * Photos in chat (K-5-12, MSG-06), while `chat_images` is on: a member sends a photo once the
 * other side has written; it is cleaned of metadata and location and kept on a private disk; only
 * the people in the conversation can open it, and staff through a report of that conversation; a
 * photo from the buyer shows the seller the warning that payment slips can be faked; the photos
 * are deleted with the conversation.
 */

const PHOTO_SELLER = '+94771234567';
const PHOTO_BUYER = '+94770000001';

beforeEach(function (): void {
    Storage::fake('local');
    config(['features.chat_images.default' => true]);
    $this->seller = User::factory()->withPhone(PHOTO_SELLER)->create(['display_name' => 'Chathura P.', 'created_at' => now()->subYear()]);
    $this->buyer = User::factory()->withPhone(PHOTO_BUYER)->create(['display_name' => 'Nimal', 'created_at' => now()->subYear()]);
    $this->ad = chatAd($this->seller);
});

/** @param  array<string, mixed>  $extra */
function sendChatPhoto(string $conversation, ?UploadedFile $photo = null, array $extra = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->post("/api/v1/conversations/{$conversation}/images", [
        'photo' => $photo ?? UploadedFile::fake()->createWithContent('slip.jpg', TestPhotos::jpegWithGps()),
        ...$extra,
    ], ['Accept' => 'application/json']);
}

/** A conversation the seller has answered; the buyer is signed in. */
function answeredChat(object $test): string
{
    actAs(PHOTO_BUYER);
    $id = (string) startChat($test->ad, 'Is it still available?')->json('data.id');
    actAs(PHOTO_SELLER);
    chatSend($id, 'Yes, it is.')->assertCreated();
    actAs(PHOTO_BUYER);

    return $id;
}

it('is closed while the chat_images flag is off, and photos already sent stay readable', function (): void {
    $id = answeredChat($this);
    $message = sendChatPhoto($id)->assertCreated()->json('data.id');

    config(['features.chat_images.default' => false]);
    sendChatPhoto($id)->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
    test()->withHeaders(fromWebsite())->get("/api/v1/conversations/{$id}/messages/{$message}/image")->assertOk();
});

it('refuses a photo until the other side has written', function (): void {
    actAs(PHOTO_BUYER);
    $id = (string) startChat($this->ad, 'Is it still available?')->json('data.id');

    sendChatPhoto($id)->assertStatus(409)->assertJsonPath('error.code', 'image_too_early');
    expect(Message::query()->where('kind', 'image')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('chat'))->toBe([]);
});

it('stores a cleaned photo privately, as one message, and stores it once when sent again', function (): void {
    $id = answeredChat($this);
    $key = str_repeat('k', 32);

    $sent = sendChatPhoto($id, extra: ['client_key' => $key])->assertCreated()
        ->assertJsonPath('data.kind', 'image')
        ->assertJsonPath('data.body', '')
        ->assertJsonPath('data.from_me', true)
        ->assertJsonPath('data.client_key', $key);
    $message = Message::query()->where('kind', 'image')->sole();
    expect($sent->json('data.image.width'))->toBeGreaterThan(0)
        ->and($sent->json('data.image.thumb_width'))->toBeLessThanOrEqual(480)
        ->and($message->text_script)->toBeNull();

    $files = Storage::disk('local')->allFiles("chat/{$id}");
    sort($files);
    expect($files)->toBe(["chat/{$id}/{$message->public_id}-t.webp", "chat/{$id}/{$message->public_id}.webp"]);
    foreach ($files as $file) {
        expect(Storage::disk('local')->get($file))->not->toContain(TestPhotos::latitudeBytes())->not->toContain('Exif');
    }
    // Nothing on the public disk.
    expect(Storage::disk((string) config('media.disk'))->allFiles('chat'))->toBe([]);

    sendChatPhoto($id, extra: ['client_key' => $key])->assertOk()->assertJsonPath('data.id', $message->public_id);
    expect(Message::query()->where('kind', 'image')->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles("chat/{$id}"))->toHaveCount(2)
        // The buyer's first message and the photo wait for the seller: the second try added nothing.
        ->and(Conversation::query()->sole()->seller_unread)->toBe(2);

    // The inbox says the last message is a photo, with no words.
    expect(chatInbox()->json('data.0.last_message'))->toMatchArray(['kind' => 'image', 'body' => '', 'from_me' => true]);
});

it('refuses a file that is not a photo, and one that is too small', function (): void {
    $id = answeredChat($this);

    sendChatPhoto($id, UploadedFile::fake()->createWithContent('slip.pdf', '%PDF-1.7 not a photo'))->assertUnprocessable()
        ->assertJsonPath('error.code', 'photo_rejected')
        ->assertJsonPath('error.fields.photo.0', 'Send a photo: JPEG, PNG or WebP.');
    sendChatPhoto($id, UploadedFile::fake()->createWithContent('dot.jpg', TestPhotos::jpeg(TestPhotos::image(40, 40))))->assertUnprocessable()
        ->assertJsonPath('error.code', 'photo_rejected');
    expect(Message::query()->where('kind', 'image')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('chat'))->toBe([]);
});

it('lets only the people in the conversation open the photo', function (): void {
    $id = answeredChat($this);
    $message = sendChatPhoto($id)->assertCreated()->json('data.id');
    $url = "/api/v1/conversations/{$id}/messages/{$message}/image";

    $mine = test()->withHeaders(fromWebsite())->get($url)->assertOk();
    expect($mine->headers->get('Content-Type'))->toBe('image/webp')
        ->and($mine->headers->get('Cache-Control'))->toContain('private');
    $small = test()->withHeaders(fromWebsite())->get($url.'?size=thumb')->assertOk();
    expect(strlen((string) $small->getContent()))->toBeLessThanOrEqual(strlen((string) $mine->getContent()));

    actAs(PHOTO_SELLER);
    test()->withHeaders(fromWebsite())->get($url)->assertOk();

    // A text message has no photo.
    $text = Message::query()->where('kind', 'text')->firstOrFail()->public_id;
    test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}/messages/{$text}/image")->assertNotFound();

    User::factory()->withPhone('+94770000009')->create();
    actAs('+94770000009');
    test()->withHeaders(fromWebsite())->getJson($url)->assertNotFound();

    app('auth')->forgetGuards();
    test()->flushSession();
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson($url)->assertUnauthorized();
});

it('warns the seller that a slip can be faked under a buyer\'s photo, and nobody under a seller\'s', function (): void {
    $id = answeredChat($this);
    sendChatPhoto($id)->assertCreated()->assertJsonPath('data.warnings', []);
    actAs(PHOTO_SELLER);
    sendChatPhoto($id)->assertCreated()->assertJsonPath('data.warnings', []);

    $seen = test()->withHeaders([...fromWebsite(), 'X-Locale' => 'en'])->getJson("/api/v1/conversations/{$id}")->assertOk()->json('data.messages');
    $photos = array_values(array_filter($seen, static fn (array $m): bool => $m['kind'] === 'image'));
    expect($photos)->toHaveCount(2)
        ->and(array_column($photos[0]['warnings'], 'key'))->toBe(['receipt_image'])
        ->and($photos[0]['warnings'][0]['text'])->toContain('can be fake')
        ->and($photos[1]['warnings'])->toBe([]);

    actAs(PHOTO_BUYER);
    $mine = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}")->json('data.messages');
    expect(array_merge(...array_column($mine, 'warnings')))->toBe([]);
});

it('counts photos against their own limit', function (): void {
    config(['limits.limits.chat_images' => [['max' => 1, 'per' => 3600, 'by' => 'user']]]);
    $id = answeredChat($this);

    sendChatPhoto($id)->assertCreated();
    sendChatPhoto($id)->assertStatus(429);
});

it('shows staff the photo through a report of its conversation only', function (): void {
    $id = answeredChat($this);
    $message = sendChatPhoto($id)->assertCreated()->json('data.id');
    actAs(PHOTO_SELLER);
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'conversation', 'id' => $id, 'reason' => 'scam', 'details' => 'A fake bank slip.'])->assertSuccessful();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $case = null;
    $this->get('/staff/moderation/reports')->assertOk()->assertInertia(function (Page $page) use (&$case): void {
        $case = basename((string) $page->toArray()['props']['reports']['rows'][0]['url']);
    });
    $address = "/staff/moderation/reports/{$case}/photos/{$message}";
    $this->get("/staff/moderation/reports/{$case}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('conversation.messages.2.image_url', $address)
        ->where('conversation.messages.2.text', '')
        ->where('conversation.messages.0.image_url', null));
    $photo = $this->get($address)->assertOk();
    expect($photo->headers->get('Content-Type'))->toBe('image/webp')
        ->and($photo->headers->get('Cache-Control'))->toContain('no-store');

    $text = Message::query()->where('kind', 'text')->firstOrFail()->public_id;
    $this->get("/staff/moderation/reports/{$case}/photos/{$text}")->assertNotFound();

    signInAsStaff(staffMember(StaffRole::Support));
    $this->get($address)->assertForbidden();
});

it('deletes the photos with the conversation, and names a photo in the member\'s copy without the file', function (): void {
    $id = answeredChat($this);
    sendChatPhoto($id)->assertCreated();

    $copy = app(MessagingPersonalData::class)->export($this->buyer->id);
    expect(collect($copy['conversations'][0]['messages'])->where('kind', 'image')->values()->all()[0])->toMatchArray(['from' => 'you', 'kind' => 'image', 'text' => '']);

    $rule = app(MessagingRetention::class)->rules()['conversations'];
    expect($rule())->toBe(0)->and(Storage::disk('local')->allFiles("chat/{$id}"))->toHaveCount(2);

    $this->travel(25)->months();
    expect($rule())->toBe(1)
        ->and(Storage::disk('local')->allFiles('chat'))->toBe([])
        ->and(Message::query()->count())->toBe(0);
});
