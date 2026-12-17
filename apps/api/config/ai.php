<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| AI (10 §9; D29: ad details suggested from photos)
|--------------------------------------------------------------------------
|
| The photo reader is our own service (apps/vision): an open model in a container on the private
| network, with no paid AI service and no key. It returns scores; what is good enough to suggest
| is decided here. Starting values [A], to tune after the evaluation
| (docs/marketplace-research/AI-PHOTO-SUGGESTIONS.md §9). Both the `ai` and the `ai_suggestions`
| flags must be on, and VISION_URL set, for anything to run.
*/

return [

    'suggestions' => [
        // A label is suggested when its score is at least this, and ahead of the next by the margin.
        'min_confidence' => (float) env('AI_SUGGESTIONS_MIN_CONFIDENCE', 0.45),
        'min_margin' => (float) env('AI_SUGGESTIONS_MIN_MARGIN', 0.15),
        // And the photo must fit the label's sentence on its own (SigLIP's sigmoid "match", 0 to 1):
        // otherwise a photo with no car in it still names a "best" body type. A plain picture
        // scores 0.0000, a crude drawing of a car about 0.03 (12 Dec 2026); set from real photos in §9.
        'min_match' => (float) env('AI_SUGGESTIONS_MIN_MATCH', 0.001),
        // Photos read per run: the first ones, cover first (480 px each).
        'max_photos' => 4,
        // A run waits this long after the first photo is ready, so a burst of photos is one run.
        'delay_seconds' => 15,
        // How long the website is told "pending" after a run is queued, if it never finishes.
        'pending_seconds' => 120,
        // The queue: after photo processing on the same workers (`--queue=default,ai`).
        'connection' => env('AI_QUEUE_CONNECTION'),
        'queue' => env('AI_QUEUE', 'ai'),
    ],

    'service' => [
        // Empty: the photo reader is off, whatever the flags say.
        'url' => env('VISION_URL', ''),
        'token' => env('VISION_TOKEN', ''),
        // Most readings take under a second (the texts are cached). The first for a category after the
        // service starts embeds all its labels: about 20 s for cars on a PC (12 Dec 2026), more on the
        // server's ARM cores. The job's own limit (SuggestDraftValues::$timeout, 75 s) stays above this
        // and below the queue's retry_after (90 s).
        'timeout' => (int) env('VISION_TIMEOUT', 60),
    ],

];
