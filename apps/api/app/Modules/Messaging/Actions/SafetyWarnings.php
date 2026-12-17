<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Catalogue\Contracts\ChatWarningAudience;
use App\Modules\Catalogue\Contracts\ChatWarningData;
use App\Modules\Catalogue\Contracts\ChatWarningDetect;
use App\Modules\Catalogue\Contracts\ChatWarnings;
use App\Modules\Messaging\Models\Conversation;
use App\Shared\I18n\ContactDetails;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Terms;
use App\Shared\I18n\Text;

/**
 * The chat's safety warnings (MSG-04, FR-M4, K-4-05), from the policy pack (Catalogue).
 *
 * A message is read once, when it is stored: the keys of the warnings it sets off are kept with it
 * (`meta.warnings`), so a later change of the trigger words does not change what was shown. Each
 * reader is shown, under the message and in their language, the warnings meant for them: an
 * advance payment to the buyer, a receipt or a transfer to the seller, a link or a request for a
 * code to whoever received it. The message itself is never changed or held: a warning only warns.
 */
final class SafetyWarnings
{
    /** The policy pack's warning about payment slips and screenshots (data/policy, `receipt_image`). */
    public const string RECEIPT = 'receipt_image';

    public function __construct(private readonly ChatWarnings $warnings) {}

    /**
     * The warnings a message sets off, by key, in the pack's order.
     *
     * @return list<string>
     */
    public function detect(string $text): array
    {
        $text = Text::normalize($text);
        $found = [];
        foreach ($this->warnings->active() as $warning) {
            $hit = match ($warning->detect) {
                ChatWarningDetect::Link => ContactDetails::link($text),
                ChatWarningDetect::Terms => Terms::anyIn($text, $warning->terms),
                ChatWarningDetect::First => false,
            };
            if ($hit) {
                $found[] = $warning->key;
            }
        }

        return $found;
    }

    /**
     * The warnings a photo sets off (K-5-12, MSG-06): the receipt warning, while the pack has it.
     * A photo is not read: any photo from a buyer may be a payment slip, and slips can be faked.
     *
     * @return list<string>
     */
    public function forImage(): array
    {
        foreach ($this->warnings->active() as $warning) {
            if ($warning->key === self::RECEIPT) {
                return [$warning->key];
            }
        }

        return [];
    }

    /**
     * What one member is shown under a message that set off `$keys`, in their language.
     *
     * @param  list<string>  $keys
     * @return list<array{key: string, text: string}>
     */
    public function shown(array $keys, Conversation $conversation, int $senderId, int $memberId, Locale $locale): array
    {
        if ($keys === []) {
            return [];
        }
        $shown = [];
        foreach ($this->warnings->active() as $warning) {
            if (in_array($warning->key, $keys, true) && self::isFor($warning, $conversation, $senderId, $memberId)) {
                $shown[] = ['key' => $warning->key, 'text' => $warning->text($locale)];
            }
        }

        return $shown;
    }

    /** The line at the top of every conversation (the pack's `first` warning), or null. */
    public function opening(Locale $locale): ?string
    {
        foreach ($this->warnings->active() as $warning) {
            if ($warning->detect === ChatWarningDetect::First) {
                return $warning->text($locale);
            }
        }

        return null;
    }

    /**
     * Sides, not people (K-5-04): a business's team member reads as the seller, and a message from
     * the seller's side was received by the buyer, not by the sender's colleagues.
     */
    private static function isFor(ChatWarningData $warning, Conversation $conversation, int $senderId, int $memberId): bool
    {
        return match ($warning->shownTo) {
            ChatWarningAudience::Both => true,
            ChatWarningAudience::Buyer => $conversation->isBuyer($memberId),
            ChatWarningAudience::Seller => ! $conversation->isBuyer($memberId),
            ChatWarningAudience::Recipient => $conversation->isBuyer($memberId) !== $conversation->isBuyer($senderId),
        };
    }
}
