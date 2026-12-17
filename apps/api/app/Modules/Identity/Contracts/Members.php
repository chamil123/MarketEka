<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Looks members up for other modules (Listings: who may post, and with which numbers). */
interface Members
{
    public function find(int $id): ?MemberData;

    /** By the public id the API shows (K-2-13: a seller's profile; K-4-08: reporting a member). */
    public function findByPublicId(string $publicId): ?MemberData;

    /**
     * The public ids of these members whose accounts are active, by id (K-3-16: sellers' profiles
     * in the sitemap). Others are left out.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function activePublicIds(array $ids): array;

    /**
     * The member who holds this number, verified, on an active account (K-5-02: inviting someone
     * to a business's team by their number); null otherwise. Never tell the asker which.
     */
    public function withVerifiedPhone(PhoneNumber $phone): ?MemberData;
}
