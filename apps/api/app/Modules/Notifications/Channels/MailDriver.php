<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Shared\Messaging\Channel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends email through Laravel's mailer (config/mail.php: SMTP or a provider's transport, set in
 * .env). The template's first line is the subject; the whole text is the body, as plain text.
 * Email only: a code or a notice by SMS or WhatsApp goes through their own drivers (BR11).
 */
final class MailDriver implements ChannelDriver
{
    public function name(): string
    {
        return 'mail';
    }

    public function deliver(Channel $channel, string $destination, string $text): ?string
    {
        if ($channel !== Channel::Email) {
            throw new ChannelFailed("The mail driver sends email only, not {$channel->value}");
        }

        $subject = trim(strtok($text, "\n") ?: '');

        try {
            $sent = Mail::raw($text, static function (Message $message) use ($destination, $subject): void {
                $message->to($destination)->subject($subject);
            });
        } catch (Throwable $e) {
            // The mail server refused it or could not be reached: logged without the text (12).
            throw new ChannelFailed($e::class.': '.$e->getMessage());
        }

        return $sent?->getMessageId();
    }
}
