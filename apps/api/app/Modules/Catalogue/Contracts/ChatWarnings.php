<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * The chat's safety warnings (MSG-04, K-4-05, data/policy): what each says in three languages,
 * who sees it, and what sets it off. For Messaging, which finds them in messages and shows them.
 */
interface ChatWarnings
{
    /**
     * Warnings in force, in the pack's order.
     *
     * @return list<ChatWarningData>
     */
    public function active(): array;
}
