<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Messaging\Contracts\UnreadMessages;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Http\Resources\NotificationResource;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * The member's notification centre (K-2-22, NTF-01; 09 §5.7): what happened to their ads and
 * their account, the newest first, each written in the request's language with the page to open.
 */
final class MyNotificationsController
{
    private const int PAGE = 20;

    /**
     * The member's notifications, the newest first, 20 a page; of one group when `group` is given.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            // ads (their ads, appeals), messages (unread chat) or account (warnings, suspensions, blocks).
            'group' => ['sometimes', 'nullable', Rule::in(['ads', 'messages', 'alerts', 'account'])],
        ]);
        $types = isset($data['group'])
            ? array_values(array_map(static fn (NoticeType $t): string => $t->value, array_filter(NoticeType::cases(), static fn (NoticeType $t): bool => $t->group() === $data['group'])))
            : null;

        $notices = self::mine($request)
            ->when($types !== null, static fn (Builder $query) => $query->whereIn('type', (array) $types))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PAGE);

        return NotificationResource::collection($notices);
    }

    /**
     * How many notifications the member has not read, for the bell.
     */
    public function unread(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'count' => (int) self::mine($request)->whereNull('read_at')->count(),
        ]]);
    }

    /**
     * What the navigation shows the member, in one request (K-4-01): unread notifications, for the
     * bell, and unread chat messages, for Messages. `messages` is 0 while chat is off.
     */
    public function badges(Request $request, UnreadMessages $chat, Features $features): JsonResponse
    {
        return response()->json(['data' => [
            'notifications' => (int) self::mine($request)->whereNull('read_at')->count(),
            'messages' => $features->enabled('chat') ? $chat->count((int) $request->user()?->getAuthIdentifier()) : 0,
        ]]);
    }

    /**
     * Marks every notification read: the member opened the notification centre.
     */
    public function readAll(Request $request): JsonResponse
    {
        self::mine($request)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['count' => 0]]);
    }

    /**
     * Marks one notification read.
     *
     * @throws ApiException not_found
     */
    public function read(Request $request, string $id): NotificationResource
    {
        $notice = self::mine($request)->where('public_id', $id)->first() ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($notice->read_at === null) {
            $notice->forceFill(['read_at' => now()])->save();
        }

        return new NotificationResource($notice);
    }

    /** @return Builder<MemberNotification> */
    private static function mine(Request $request): Builder
    {
        return MemberNotification::query()->where('user_id', (int) $request->user()?->getAuthIdentifier());
    }
}
