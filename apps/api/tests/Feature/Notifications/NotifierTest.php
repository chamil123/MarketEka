<?php

declare(strict_types=1);

use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Destination;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;

/**
 * The Notifier skeleton (K-1-24, 10 §12): one interface for every module, a driver per channel,
 * and a log of every send with its status and cost, never its text.
 */
function otpMessage(Channel $channel = Channel::Sms, Locale $locale = Locale::English, MessageClass $class = MessageClass::Transactional, string $template = 'otp'): OutboundMessage
{
    return new OutboundMessage($channel, '+94771234567', $template, ['code' => '482913'], $locale, $class, userId: 5);
}

it('sends through the channel\'s driver and logs the send without its text', function (): void {
    $delivery = app(Notifier::class)->send(otpMessage());

    expect($delivery->sent)->toBeTrue()
        ->and($delivery->costMinor)->toBe(85)
        ->and(ArrayDriver::$sent)->toBe([['channel' => 'sms', 'destination' => '+94771234567', 'text' => 'Your Marketeka code is 482913. Never share this code. We never ask for it.']]);

    $log = OutboundMessageLog::query()->sole();
    expect($log->only(['user_id', 'channel', 'template', 'class', 'status', 'provider', 'cost_minor']))->toBe([
        'user_id' => 5, 'channel' => 'sms', 'template' => 'otp', 'class' => 'transactional', 'status' => 'sent', 'provider' => 'array', 'cost_minor' => 85,
    ])->and($log->destination_hash)->toBe(Destination::hash('+94771234567'))
        ->and(json_encode($log->toArray()))->not->toContain('482913')
        ->and(json_encode($log->toArray()))->not->toContain('771234567');
});

it('writes in the person\'s language, within one SMS in Sinhala and Tamil', function (): void {
    foreach ([Locale::Sinhala, Locale::Tamil] as $locale) {
        app(Notifier::class)->send(otpMessage(locale: $locale));
        $text = (string) end(ArrayDriver::$sent)['text'];

        // A Unicode SMS holds 70 UTF-16 units (10 §12).
        expect(strlen((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')) / 2)->toBeLessThanOrEqual(70, "{$locale->value}: {$text}")
            ->and($text)->toContain('482913');
    }
});

it('logs a provider failure and says so, without throwing', function (): void {
    ArrayDriver::$failing = ['whatsapp'];

    $delivery = app(Notifier::class)->send(otpMessage(Channel::WhatsApp));

    expect($delivery->sent)->toBeFalse()
        ->and($delivery->failure)->toBe('provider_error')
        ->and(OutboundMessageLog::query()->sole()->status)->toBe('failed');
});

it('refuses marketing without consent, and any unknown template', function (): void {
    $marketing = app(Notifier::class)->send(otpMessage(class: MessageClass::Marketing));
    $unknown = app(Notifier::class)->send(otpMessage(template: 'no_such_template'));

    expect($marketing->failure)->toBe('no_consent')
        ->and($unknown->failure)->toBe('unknown_template')
        ->and(ArrayDriver::$sent)->toBe([])
        ->and(OutboundMessageLog::query()->pluck('status')->all())->toBe(['refused', 'refused']);
});

it('never sends a link by SMS or WhatsApp (BR11)', function (): void {
    app('translator')->addLines(['messages.promo' => 'See www.example.com now'], 'en', 'notifications');

    $delivery = app(Notifier::class)->send(otpMessage(template: 'promo'));

    expect($delivery->failure)->toBe('contains_link')->and(ArrayDriver::$sent)->toBe([]);
});
