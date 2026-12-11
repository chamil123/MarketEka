<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/** What sets off a chat warning (K-4-05). */
enum ChatWarningDetect: string
{
    /** The start of a conversation: shown at its top, not under a message. */
    case First = 'first';

    /** A web address in the message (App\Shared\I18n\ContactDetails::link). */
    case Link = 'link';

    /** One of the warning's trigger words (App\Shared\I18n\Terms). */
    case Terms = 'terms';
}
