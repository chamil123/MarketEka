<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Models\ContactReveal;
use App\Modules\Messaging\Models\Conversation;
use App\Shared\Health\Health;
use App\Shared\Health\HealthFigures;
use Carbon\CarbonImmutable;

/**
 * Contact figures for the health dashboard (K-4-22, ADM-08; 08 §2 O2): conversations started,
 * numbers shown and WhatsApp opened, and the share of new conversations the seller answered.
 */
final class MessagingHealth implements HealthFigures
{
    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $conversations = Conversation::query()->where('created_at', '>=', $from)->where('created_at', '<', $to);
        $started = (clone $conversations)->count();
        $reveals = ContactReveal::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('kind, COUNT(*) AS total')->groupBy('kind')->pluck('total', 'kind');

        return [
            'contacts.conversations' => $started,
            // Answered by the seller so far, of those started in the period.
            'contacts.answered_share' => Health::share((clone $conversations)->whereNotNull('first_reply_at')->count(), $started),
            'contacts.numbers_shown' => (int) ($reveals['phone'] ?? 0),
            'contacts.whatsapp_opened' => (int) ($reveals['whatsapp'] ?? 0),
        ];
    }

    public function now(): array
    {
        return [];
    }
}
