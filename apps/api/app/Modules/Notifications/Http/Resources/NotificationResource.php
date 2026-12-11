<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Resources;

use App\Modules\Notifications\Actions\NoticeText;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One item of the member's notification centre (K-2-22, 09 §5.7): what happened and what to do,
 * written in the request's language, and the website page it points to.
 *
 * @mixin MemberNotification
 */
final class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MemberNotification $notice */
        $notice = $this->resource;
        $written = app(NoticeText::class)->of($notice->type, $notice->data, Locale::current());

        return [
            'id' => (string) $notice->public_id,
            // What it is about.
            'type' => $notice->type,
            // The notification centre's filter: ads, messages or account.
            'group' => $notice->type->group(),
            'title' => (string) $written['title'],
            'text' => (string) $written['text'],
            // The website page it points to, without the language: /account/ads/{id}, /messages/{id}, /account.
            'path' => (string) $written['path'],
            'read' => $notice->read_at !== null,
            'created_at' => $notice->created_at->toIso8601ZuluString(),
        ];
    }
}
