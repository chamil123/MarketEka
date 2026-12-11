<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * Members as staff look them up (K-2-21, ADM-03; 09 §6 "users: search by phone, email, id"). For
 * the back office only, behind users.view; opening a member is audited by the screen.
 */
interface MemberDirectory
{
    /**
     * Members. Search: a phone number however it is written, or the name, email or public id.
     * Filters: `status`, `kind`. Sorts: `created_at` (newest first by default), `last_seen_at`.
     *
     * @return TableResult<array{id: int, public_id: string, name: string|null, phone: string|null, kind: string, status: string, created_at: string|null, last_seen_at: string|null}>
     */
    public function search(TableQuery $query): TableResult;

    /**
     * One member, with every number they have held and how many devices are signed in.
     *
     * @return array{id: int, public_id: string, name: string|null, email: string|null, kind: string, status: string, locale: string, created_at: string|null, last_seen_at: string|null, posting_blocked_until: string|null, sessions: int, phones: list<array{number: string, verified: bool, primary: bool, released: bool}>}|null
     */
    public function profile(string $publicId): ?array;
}
