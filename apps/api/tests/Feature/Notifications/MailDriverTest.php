<?php

declare(strict_types=1);

use App\Modules\Notifications\Channels\ChannelFailed;
use App\Modules\Notifications\Channels\MailDriver;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Support\Facades\Config;
use Symfony\Component\Mailer\Transport\ArrayTransport;
use Symfony\Component\Mime\Email;

/**
 * Email through Laravel's mailer (EMAIL_MESSAGE_DRIVER=mail, then MAIL_* in .env): the template's
 * first line is the subject, the whole text the plain body; still logged without its text.
 */
beforeEach(function (): void {
    Config::set('messaging.channels.email.driver', 'mail');
    Config::set('mail.default', 'array');
});

/** @return list<Email> */
function mailedMessages(): array
{
    /** @var ArrayTransport $transport */
    $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();

    return array_map(static fn ($sent) => $sent->getOriginalMessage(), $transport->messages()->all());
}

it('emails a sign-in code, its first line as the subject', function (): void {
    $delivery = app(Notifier::class)->send(new OutboundMessage(Channel::Email, 'owner@example.com', 'otp_email', ['code' => '482913'], Locale::English, MessageClass::Transactional));

    $sent = mailedMessages();
    expect($delivery->sent)->toBeTrue()
        ->and($delivery->provider)->toBe('mail')
        ->and($sent)->toHaveCount(1)
        ->and($sent[0]->getTo()[0]->getAddress())->toBe('owner@example.com')
        ->and($sent[0]->getSubject())->toBe('Your Marketeka code is 482913')
        ->and($sent[0]->getTextBody())->toContain('Never share this code')
        ->and(json_encode(OutboundMessageLog::query()->sole()->toArray()))->not->toContain('482913');
});

it('writes the subject in the person\'s language', function (): void {
    app(Notifier::class)->send(new OutboundMessage(Channel::Email, 'owner@example.com', 'otp_email', ['code' => '482913'], Locale::Sinhala, MessageClass::Transactional));

    expect(mailedMessages()[0]->getSubject())->toContain('482913')->not->toBe('Your Marketeka code is 482913');
});

it('sends email only', function (): void {
    expect(fn () => (new MailDriver)->deliver(Channel::Sms, '+94771234567', 'Your code'))->toThrow(ChannelFailed::class);
});

it('records a mail server that refuses as a failed send, not an error page', function (): void {
    Config::set('mail.mailers.broken', ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]);
    Config::set('mail.default', 'broken');

    $delivery = app(Notifier::class)->send(new OutboundMessage(Channel::Email, 'owner@example.com', 'otp_email', ['code' => '482913'], Locale::English, MessageClass::Transactional));

    expect($delivery->sent)->toBeFalse()
        ->and($delivery->failure)->toBe('provider_error');
});
