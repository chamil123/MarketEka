<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\PageGroup;
use App\Modules\Catalogue\Contracts\Pages;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The help centre and the about page (K-4-21, ADM-05; 09 §3 `/{lang}/help`, `/{lang}/about`), in
 * the request's language. Staff keep the texts in the back office.
 */
final class PagesController
{
    public function __construct(private readonly Pages $pages) {}

    /**
     * The pages, in their order, without their bodies: the help centre lists the `help` group.
     *
     * @unauthenticated
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            /** Only the pages of this group: `help` or `about`. */
            'group' => ['sometimes', Rule::enum(PageGroup::class)],
        ]);

        return response()->json([
            'data' => $this->pages->all(Locale::current(), isset($data['group']) ? PageGroup::from((string) $data['group']) : null),
        ]);
    }

    /**
     * One page. Its body is plain text: a blank line between paragraphs, "## " before a heading,
     * "- " before a list item (as the terms and the privacy notice).
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404)
     */
    public function show(string $key): JsonResponse
    {
        $page = $this->pages->find($key, Locale::current()) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        return response()->json([
            'data' => $page,
        ]);
    }
}
