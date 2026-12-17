<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Models\BusinessLead;
use App\Modules\Listings\Contracts\AdCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A lead as a member of the business's team sees it (K-5-04, 09 §5.10): the ad, the buyer by the
 * name they chose (never their number), how and when they got in touch, where it stands, who it is
 * given to, and whether the buyer waits for an answer.
 */
final class LeadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{lead: BusinessLead, ad: AdCard|null, buyer: string|null, seller: array{id: string, name: string|null, you: bool}|null, assignee: array{id: string, name: string|null, you: bool}|null, sources: list<array{source: string, first_at: string, last_at: string}>, waiting_minutes: int|null, overdue: bool, can_change_status: bool} $row */
        $row = $this->resource;
        $lead = $row['lead'];
        $ad = $row['ad'];

        return [
            'id' => (string) $lead->public_id,
            /** @var 'new'|'contacted'|'closed' New until the business answers or someone marks it; contacted once answered; closed when the team is done with it. */
            'status' => (string) $lead->status->value,
            /** @var array{id: string, slug: string, title: string, text_lang: string|null, photo: string|null, shown: bool, available: bool}|null The ad as it is now: its cover's thumbnail (null without photos or once its page is gone), `shown` its page can be opened, `available` it is live. Null when the ad was deleted. */
            'ad' => $ad === null ? null : [
                'id' => (string) $ad->publicId,
                'slug' => (string) $ad->slug,
                'title' => (string) $ad->title,
                'text_lang' => $ad->textLang,
                'photo' => $ad->photo,
                'shown' => (bool) $ad->shown,
                'available' => (bool) $ad->available,
            ],
            // The buyer's name as they chose to show it; null when they gave none ("A Marketeka member"). Never their number.
            'buyer' => $row['buyer'] === null ? null : (string) $row['buyer'],
            /** @var array{id: string, name: string|null, you: bool}|null The team member whose ad it is. */
            'seller' => $row['seller'],
            /** @var array{id: string, name: string|null, you: bool}|null Who the lead is given to; null: no one. */
            'assignee' => $row['assignee'],
            /** @var list<array{source: 'chat'|'phone'|'whatsapp', first_at: string, last_at: string}> How the buyer got in touch: chat, the number shown, WhatsApp opened; each with its first and last time. */
            'sources' => $row['sources'],
            // When the lead began.
            'started_at' => $lead->created_at->toIso8601ZuluString(),
            // The latest contact or answer.
            'last_activity_at' => $lead->last_activity_at->toIso8601ZuluString(),
            // The buyer's message waits for an answer.
            'unanswered' => $row['waiting_minutes'] !== null,
            // For how many minutes the buyer has waited; null when nothing waits.
            'waiting_minutes' => $row['waiting_minutes'] === null ? null : (int) $row['waiting_minutes'],
            // The buyer has waited at least `unanswered_minutes` (an hour): shown as late.
            'overdue' => (bool) $row['overdue'],
            // The conversation's id (/messages/{id}), once the buyer wrote; null for a number seen or WhatsApp opened only.
            'conversation' => $lead->conversation_ref === null ? null : (string) $lead->conversation_ref,
            // The member may change its status: the owner and managers, the person it is given to, or the agent whose ad it is while it is given to no one.
            'can_change_status' => (bool) $row['can_change_status'],
        ];
    }
}
