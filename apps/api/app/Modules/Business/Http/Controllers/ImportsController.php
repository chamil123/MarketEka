<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\StockImports;
use App\Modules\Business\Http\Resources\ImportJobResource;
use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Listings\Contracts\BulkColumn;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A business's stock files (K-5-06, LST-12; 09 §5.10): a team member uploads a CSV or Excel file
 * of ads for one category, sees every row checked, and then has a draft made of each right row.
 * A draft is not an ad: they add its photos and post it, and it is reviewed like any other. Only
 * for a verified business's team, while the `business_accounts` flag is on.
 */
final class ImportsController
{
    public function __construct(private readonly StockImports $imports) {}

    /**
     * The columns a file for this category and kind of ad may have: the heading to use (`key`),
     * its name, whether every row must fill it, and what a cell may hold. A heading may also be
     * the column's name in any of the three languages.
     *
     * @throws ApiException no_team (404), business_not_verified (409), category_not_found (404)
     */
    public function columns(Request $request): JsonResponse
    {
        $data = $request->validate([
            // The category's web address.
            'category' => ['required', 'string', 'max:96'],
            'ad_type' => ['required', Rule::enum(AdType::class)],
        ]);
        $this->imports->seat(self::member($request));
        $columns = $this->imports->columns((string) $data['category'], AdType::from((string) $data['ad_type']), Locale::current());

        return response()->json([
            /** @var list<array{key: string, label: string, required: bool, kind: 'text'|'number'|'year'|'choice'|'choices'|'yes_no'|'date'|'price'|'place', choices: list<string>, more_choices: int, units: list<string>}> `kind`: choice is one of `choices` (the first of them; `more_choices` counts the rest), choices several separated by ";", yes_no "yes" or "no", date 2026-12-31, price as typed in posting ("48.5 lakhs"), place a district's or town's name. A number may be followed by one of `units` ("2 acres"); the first is assumed. */
            'data' => array_map(static fn (BulkColumn $column): array => [
                'key' => $column->key,
                'label' => $column->label,
                'required' => $column->required,
                'kind' => $column->kind,
                'choices' => $column->choices,
                'more_choices' => $column->moreChoices,
                'units' => $column->units,
            ], $columns),
            'meta' => [
                // The most rows one file may have, and its largest size in bytes.
                'max_rows' => StockImports::maxRows(),
                'max_bytes' => StockImports::maxBytes(),
            ],
        ]);
    }

    /**
     * The member's own stock files, the newest first, without their rows.
     *
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return ImportJobResource::collection($this->imports->recent($this->imports->seat(self::member($request))));
    }

    /**
     * Reads a file and checks every row, making nothing yet. Send it as `multipart/form-data`:
     * a .csv file (UTF-8) or an Excel workbook (.xlsx, its first sheet), the first line being the
     * headings. The answer lists every row with what to fix; POST …/{id}/confirm then makes the
     * drafts of the right rows.
     *
     * @throws ValidationException file, category, ad_type
     * @throws ApiException no_team (404), business_not_verified (409); as GET /posting/quote; file_unreadable, file_empty, file_too_long, file_no_title (422)
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.(int) ceil(StockImports::maxBytes() / 1024)],
            // The category's web address: one category per file.
            'category' => ['required', 'string', 'max:96'],
            'ad_type' => ['required', Rule::enum(AdType::class)],
        ]);
        $seat = $this->imports->seat(self::member($request));
        /** @var UploadedFile $file */
        $file = $data['file'];
        $path = (string) $file->getRealPath();
        // A workbook is a ZIP, whatever the file is called.
        $format = @file_get_contents($path, false, null, 0, 4) === "PK\x03\x04" ? 'xlsx' : 'csv';

        $job = $this->imports->upload($seat, (string) $data['category'], AdType::from((string) $data['ad_type']), $path, (string) $file->getClientOriginalName(), $format, Locale::current());

        return (new ImportJobResource($job->load('rows')))->response()->setStatusCode(201);
    }

    /**
     * One of the member's stock files, with its rows.
     *
     * @throws ApiException no_team (404), business_not_verified (409), not_found
     */
    public function show(Request $request, string $id): ImportJobResource
    {
        return new ImportJobResource($this->imports->find($this->imports->seat(self::member($request)), $id)->load('rows'));
    }

    /**
     * Makes a draft of each right row of a checked file, for the member, with their verified
     * numbers as the contact. Rows with something to fix are left out. Once only: a second call
     * answers `import_done`.
     *
     * @throws ApiException no_team (404), business_not_verified (409), not_found, import_done (409); as GET /posting/quote
     */
    public function confirm(Request $request, string $id): ImportJobResource
    {
        $job = $this->imports->confirm($this->imports->seat(self::member($request)), $id, Locale::current());

        return new ImportJobResource($job->load('rows'));
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
