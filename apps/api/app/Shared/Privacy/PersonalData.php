<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

/**
 * A module's part of a member's personal data (K-4-18, ACC-07): for the copy a member asks for,
 * when they close their account, and when its data is erased. Each module that keeps data about
 * members implements it and tags it `PersonalData::TAG` in its service provider; the shared
 * `DataRequests` asks every tagged part, so an upstream module never calls a downstream one.
 *
 * What a module keeps after erasure, and why, is written in 11 (its tables' "Retention").
 */
interface PersonalData
{
    public const string TAG = 'personal-data';

    /** A short name for the audit log's summary of an erasure: "listings". */
    public function name(): string;

    /**
     * Its part of the member's copy: section => rows, in plain values (ids are public ids,
     * times ISO 8601 in UTC). A section with nothing in it is left out.
     *
     * @return array<string, mixed>
     */
    public function export(int $memberId): array;

    /**
     * The member closed their account: stop at once whatever acts for them or shows them (their
     * ads, alerts, devices). Runs in the closing transaction.
     */
    public function close(int $memberId): void;

    /**
     * The closed account's data is due: delete or anonymise this module's part. Safe to run
     * again. Returns how many rows it changed.
     */
    public function erase(int $memberId): int;
}
