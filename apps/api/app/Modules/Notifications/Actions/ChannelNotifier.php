<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Contracts\ConsentLedger;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Channels\ChannelDriver;
use App\Modules\Notifications\Channels\ChannelFailed;
use App\Modules\Notifications\Channels\ChannelGone;
use App\Modules\Notifications\Channels\LogDriver;
use App\Modules\Notifications\Channels\MailDriver;
use App\Modules\Notifications\Channels\WebPushDriver;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Shared\I18n\ContactDetails;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Delivery;
use App\Shared\Messaging\Destination;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * The Notifier skeleton (K-1-24): renders a message from its template in the person's language,
 * hands it to the channel's driver, and logs it with its status and cost (11 §11). It refuses:
 *
 *   - marketing without recorded consent (BR10). The consent ledger arrives with K-1-13; until
 *     then no marketing message is sent at all;
 *   - a link in a WhatsApp message or SMS (BR11: we never send links by chat or SMS), short
 *     ones too (wa.me/…, bit.ly/…);
 *   - any message in production through the `log` or `array` driver: those write the text,
 *     one-time codes included, where people can read it (security review, 9 Dec 2026);
 *   - a template that does not exist in the language asked for;
 *   - a web push (K-4-13) that would open anything but a page of our own website.
 *
 * A push is the notice itself, already written in the member's language by the notification
 * centre: its title, its text and the page it opens, as JSON for the website's service worker.
 */
final class ChannelNotifier implements Notifier
{
    public function __construct(private readonly ConsentLedger $consents) {}

    public function send(OutboundMessage $message): Delivery
    {
        $driver = self::driver($message->channel);
        $hash = Destination::hash($message->destination);

        if (app()->isProduction() && in_array($driver->name(), ['log', 'array'], true)) {
            Log::critical('A message channel has no provider in production: nothing is sent', ['channel' => $message->channel->value]);

            return $this->log($message, $hash, 'refused', $driver->name(), failure: 'no_provider');
        }

        // Marketing only to a member who said yes on this channel, read now (BR10).
        if ($message->class === MessageClass::Marketing && ($message->userId === null || ! $this->consents->marketingAllowed($message->userId, $message->channel))) {
            return $this->log($message, $hash, 'refused', $driver->name(), failure: 'no_consent');
        }

        if ($message->channel === Channel::Push) {
            $text = self::push($message);
            if ($text === null) {
                return $this->log($message, $hash, 'refused', $driver->name(), failure: 'not_our_page');
            }
        } else {
            $key = "notifications::messages.{$message->template}";
            $text = __($key, array_map('strval', $message->params), $message->locale->value);
            if (! is_string($text) || $text === $key) {
                return $this->log($message, $hash, 'refused', $driver->name(), failure: 'unknown_template');
            }
        }
        if ($message->channel->refusesLinks() && self::hasLink($text)) {
            return $this->log($message, $hash, 'refused', $driver->name(), failure: 'contains_link');
        }

        try {
            $reference = $driver->deliver($message->channel, $message->destination, $text);
        } catch (ChannelGone) {
            return $this->log($message, $hash, 'failed', $driver->name(), failure: 'gone');
        } catch (ChannelFailed $e) {
            Log::warning('Message not delivered', ['channel' => $message->channel->value, 'template' => $message->template, 'provider' => $driver->name(), 'error' => $e->getMessage()]);

            return $this->log($message, $hash, 'failed', $driver->name(), failure: 'provider_error');
        }

        return $this->log($message, $hash, 'sent', $driver->name(), $reference, (int) config("messaging.channels.{$message->channel->value}.cost", 0));
    }

    /** A web address, or any "name.tld/" short link (wa.me/…, bit.ly/…, t.me/…). */
    private static function hasLink(string $text): bool
    {
        return ContactDetails::link($text) || preg_match('~\b[a-z0-9-]+\.[a-z]{2,}/~i', $text) === 1;
    }

    private function log(OutboundMessage $message, string $hash, string $status, string $provider, ?string $reference = null, int $cost = 0, ?string $failure = null): Delivery
    {
        $row = OutboundMessageLog::query()->create([
            'user_id' => $message->userId,
            'channel' => $message->channel->value,
            'template' => $message->template,
            'class' => $message->class->value,
            'destination_hash' => $hash,
            'status' => $status,
            'provider' => $provider,
            'provider_ref' => $reference,
            'failure' => $failure,
            'cost_minor' => $cost,
            'created_at' => now(),
        ]);

        return new Delivery($status === 'sent', $provider, $reference, $cost, $failure, $row->id);
    }

    /**
     * A push's message: the notice's title and text, and the page it opens. Null unless that page
     * is a path on our website ("/si/messages/01J…"): never another site (BR11's spirit).
     */
    private static function push(OutboundMessage $message): ?string
    {
        $url = (string) ($message->params['url'] ?? '');
        $title = (string) ($message->params['title'] ?? '');
        if ($title === '' || preg_match('~^/(?![/\\\\])[^\s\\\\]*$~', $url) !== 1) {
            return null;
        }

        return (string) json_encode([
            'title' => $title,
            'body' => (string) ($message->params['text'] ?? ''),
            'url' => $url,
            // A newer notice about the same page replaces the one still showing.
            'tag' => (string) ($message->params['tag'] ?? $url),
            'lang' => $message->locale->value,
            // Without sound or vibration: the member's quiet hours (K-4-14).
            'silent' => (bool) ($message->params['silent'] ?? false),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    private static function driver(Channel $channel): ChannelDriver
    {
        $name = (string) config("messaging.channels.{$channel->value}.driver", 'log');

        return match ($name) {
            'log' => new LogDriver,
            'array' => new ArrayDriver,
            'mail' => new MailDriver,
            'webpush' => new WebPushDriver,
            default => throw new InvalidArgumentException("Unknown message driver [{$name}] for {$channel->value} (config/messaging.php)"),
        };
    }
}
