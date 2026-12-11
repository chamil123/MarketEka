<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Models\LegalDocument;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;

final class LegalDocumentController
{
    /**
     * The terms of use or the privacy notice in force, in the request's language.
     *
     * The body is plain text: paragraphs separated by a blank line, headings starting with "## ",
     * list items with "- ".
     *
     * @unauthenticated
     *
     * @throws ApiException not_found when no version is published yet
     */
    public function __invoke(string $kind): JsonResponse
    {
        $document = LegalDocument::current(LegalDocumentKind::from($kind))
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
        $locale = Locale::current();

        $summary = $document->text('summary', $locale);

        return response()->json([
            'data' => [
                'kind' => $document->kind,
                'version' => (int) $document->version,
                'title' => (string) $document->text('title', $locale),
                'body' => (string) $document->text('body', $locale),
                // What changed since the previous version; null for a first version.
                'summary' => $summary === null ? null : (string) $summary,
                'published_at' => $document->published_at?->toIso8601ZuluString(),
            ],
        ]);
    }
}
