<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Messaging\Actions\Blocks;
use App\Shared\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The members a member has blocked (K-4-07): seen in one list, and unblocked from it without
 * opening a conversation. The blocked are never told either way.
 */
final class BlocksController
{
    public function __construct(
        private readonly Blocks $blocks,
        private readonly Members $members,
    ) {}

    /**
     * The members this member has blocked, the latest first.
     */
    public function index(Request $request): JsonResponse
    {
        $rows = [];
        foreach (Blocks::listOf(self::me($request)) as $id => $at) {
            $member = $this->members->find($id);
            if ($member === null) {
                continue;
            }
            $rows[] = [
                // The member's public id: unblock with DELETE /me/blocks/{id}.
                'id' => $member->publicId,
                // The name they chose, or null.
                'name' => $member->displayName,
                'member_since' => $member->memberSince?->toIso8601ZuluString(),
                // When the member blocked them (UTC).
                'blocked_at' => CarbonImmutable::parse($at, 'UTC')->toIso8601ZuluString(),
            ];
        }

        return response()->json([
            /** @var list<array{id: string, name: string|null, member_since: string|null, blocked_at: string}> */
            'data' => $rows,
        ]);
    }

    /**
     * Unblocks a member: conversations with them open again, unless they have blocked this member
     * too. Unblocking someone not blocked changes nothing.
     *
     * @throws ApiException not_found
     */
    public function destroy(Request $request, string $id): Response
    {
        $other = $this->members->findByPublicId($id) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        $this->blocks->unblockMember(self::me($request), $other->id);

        return response()->noContent();
    }

    private static function me(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
