<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * What a member reports (TRS-01).
 *
 * - A conversation (K-4-07): the other side's conduct in it, judged by a moderator who reads it.
 * - An ad (K-4-08): what it sells or says, judged against the posting rules; its seller is the
 *   member reported.
 * - A member (K-2-13), from their profile: their conduct as a whole.
 */
enum ReportTarget: string
{
    case Conversation = 'conversation';
    case Ad = 'ad';
    case Member = 'member';
}
