<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * The safety centre (K-4-10, BUY-07): the policy pack's safety advice, a topic for each kind of
 * ad, in the request's language, each with its title, short advice and checklist. The same advice
 * shows on the category's ad pages and at the top of a conversation about one of its ads.
 */
function safety(string $path = '', string $locale = 'en'): TestResponse
{
    return test()->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => $locale])->getJson("/api/v1/safety{$path}");
}

it('lists every topic, in the pack\'s order, in the request\'s language', function (): void {
    safety()->assertOk()
        ->assertJsonCount(9, 'data')
        ->assertJsonPath('data.0', [
            'key' => 'vehicle',
            'title' => 'Buying a vehicle',
            'short' => 'See the vehicle and the original registration book (CR) yourself, and check that the seller is the registered owner. Never pay an advance.',
        ])
        ->assertJsonPath('data.6.key', 'services')
        ->assertJsonPath('data.7.key', 'general')
        ->assertJsonPath('data.8.key', 'delivery');
    safety('', 'si')->assertJsonPath('data.0.title', 'වාහනයක් මිලදී ගැනීම');
    safety('', 'ta')->assertJsonPath('data.3.title', 'தொலைபேசிகளும் மின்னணுப் பொருட்களும்');
});

it('shows one topic with its checklist, and no topic that does not exist', function (): void {
    safety('/electronics')->assertOk()
        ->assertJsonPath('data.key', 'electronics')
        ->assertJsonPath('data.title', 'Phones and electronics')
        ->assertJsonPath('data.checklist.1', 'Test the item before paying. For a phone, dial *#06# and check that the IMEI matches the box.');
    safety('/lottery')->assertNotFound()->assertJsonPath('error.code', 'not_found');
});

it('gives the advice of the ad\'s category on its page and at the top of a conversation about it', function (): void {
    $seller = User::factory()->withPhone('+94771234567')->create();
    $ad = chatAd($seller);

    test()->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'en'])->getJson("/api/v1/ads/{$ad->public_id}")->assertOk()
        ->assertJsonPath('data.safety.key', 'vehicle')
        ->assertJsonPath('data.safety.title', 'Buying a vehicle');

    actAs('+94770000001');
    $id = startChat($ad, 'Is it still available?')->json('data.id');
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'si'])->getJson("/api/v1/conversations/{$id}")->assertOk()
        ->assertJsonPath('data.safety_notice.key', 'vehicle')
        ->assertJsonPath('data.safety_notice.title', 'වාහනයක් මිලදී ගැනීම')
        ->assertJsonPath('data.safety_notice.short', fn (string $short): bool => preg_match('/\p{Sinhala}/u', $short) === 1);
});
