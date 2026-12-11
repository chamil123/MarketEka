<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Where an ad photo is in the pipeline (K-2-03).
 */
enum PhotoStatus: string
{
    /** An upload URL was given; the file has not been confirmed. */
    case Waiting = 'waiting';

    /** The upload is confirmed and queued for processing. */
    case Uploaded = 'uploaded';

    /** A clean master and thumbnail are stored. */
    case Ready = 'ready';

    /** Not kept, with the reason (not a photo, too large, too small, unreadable). */
    case Rejected = 'rejected';
}
