<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\ImportJob;
use App\Modules\Business\Models\ImportRow;
use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\BulkColumn;
use App\Modules\Listings\Contracts\BulkDrafts;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A business's stock files (K-5-06, LST-12; 09 §5.10 "Ads": CSV import with a preview and
 * row-by-row errors). For everyone in the team of a verified, open business, while
 * `business_accounts` is on.
 *
 * Two steps, so nothing is made before the member has seen what the file holds:
 *
 * 1. `upload()` reads the file (one category and one kind of ad per file [A]) and checks every row
 *    with the posting wizard's own rules (Listings' BulkDrafts). The job and its rows are kept,
 *    each row with what to fix in which column; the file is not [A].
 * 2. `confirm()` makes a draft of each right row, for the member who uploaded the file: their
 *    ads, with their verified numbers. A draft is not an ad: the member adds its photos and posts
 *    it, and it is reviewed like any other. Rows with something to fix are left out; the member
 *    corrects the file and uploads it again.
 *
 * A member sees their own files only [A]: the drafts are theirs. What to fix is kept in the
 * language of the upload [A].
 */
final readonly class StockImports
{
    /** A cell longer than this is cut before it is kept: no column takes that much. */
    private const int CELL_MAX = 6000;

    public function __construct(
        private TeamSeats $seats,
        private BulkDrafts $drafts,
        private SheetReader $reader,
        private Categories $categories,
        private AuditLog $audit,
    ) {}

    /**
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function seat(int $memberId): TeamSeat
    {
        return $this->seats->required($memberId, 'business::errors.import_not_verified');
    }

    /**
     * @return list<BulkColumn>
     *
     * @throws ApiException category_not_found
     */
    public function columns(string $categorySlug, AdType $adType, Locale $locale): array
    {
        return $this->drafts->columns($categorySlug, $adType, $locale);
    }

    /**
     * @throws ApiException as GET /posting/quote; file_unreadable, file_empty, file_too_long, file_no_title (422)
     */
    public function upload(TeamSeat $seat, string $categorySlug, AdType $adType, string $path, string $fileName, string $format, Locale $locale): ImportJob
    {
        $this->drafts->mayPost($seat->memberId, $categorySlug, $adType);
        $category = $this->categories->posting($categorySlug) ?? throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);

        $max = self::maxRows();
        $table = $this->reader->read($path, $format, $max) ?? throw new ApiException('file_unreadable', 'business::errors.file_unreadable', 422);
        if ($table['rows'] === []) {
            throw new ApiException('file_empty', 'business::errors.file_empty', 422);
        }
        if ($table['more']) {
            throw new ApiException('file_too_long', 'business::errors.file_too_long', 422, params: ['max' => $max]);
        }

        $keys = $this->drafts->headings($categorySlug, $adType, $table['headings']);
        if (! in_array('title', $keys, true)) {
            throw new ApiException('file_no_title', 'business::errors.file_no_title', 422);
        }
        $ignored = [];
        foreach ($keys as $i => $key) {
            if ($key === null && $table['headings'][$i] !== '') {
                $ignored[] = Text::truncate(Text::normalize($table['headings'][$i], singleLine: true), 60);
            }
        }

        $rows = [];
        foreach ($table['rows'] as $line => $cells) {
            $byKey = [];
            foreach ($keys as $i => $key) {
                // A column named twice: the first one counts.
                if ($key !== null && ! array_key_exists($key, $byKey)) {
                    $byKey[$key] = Text::truncate((string) ($cells[$i] ?? ''), self::CELL_MAX, '');
                }
            }
            $outcome = $this->drafts->check($seat->memberId, $categorySlug, $adType, $byKey, $locale);
            $rows[] = ['line' => $line, 'cells' => $byKey, 'errors' => $outcome->passed() ? null : $outcome->errors];
        }
        $failed = count(array_filter($rows, static fn (array $row): bool => $row['errors'] !== null));

        return DB::transaction(function () use ($seat, $category, $adType, $fileName, $format, $rows, $failed, $ignored): ImportJob {
            $job = ImportJob::query()->create([
                'business_id' => $seat->business->id,
                'user_id' => $seat->memberId,
                'category_id' => $category->categoryId,
                'ad_type' => $adType,
                'file_name' => Text::truncate(Text::normalize($fileName, singleLine: true), 160, ''),
                'format' => $format,
                'status' => ImportJob::CHECKED,
                'total' => count($rows),
                'ready' => count($rows) - $failed,
                'failed' => $failed,
                'ignored_columns' => $ignored === [] ? null : array_slice($ignored, 0, 30),
            ]);
            foreach ($rows as $row) {
                ImportRow::query()->create(['import_job_id' => $job->id, ...$row, 'created_at' => now()]);
            }

            return $job;
        });
    }

    /**
     * Makes a draft of each right row of a checked file. A row that no longer passes (the category's
     * form changed since) gets what to fix instead.
     *
     * @throws ApiException not_found; import_done (409); as GET /posting/quote
     */
    public function confirm(TeamSeat $seat, string $publicId, Locale $locale): ImportJob
    {
        $job = $this->find($seat, $publicId);
        $slug = $this->categories->postingById($job->category_id)->slug ?? throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);
        $this->drafts->mayPost($seat->memberId, $slug, $job->ad_type);

        $job = DB::transaction(function () use ($job, $seat, $slug, $locale): ImportJob {
            $job = ImportJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($job->status !== ImportJob::CHECKED) {
                throw new ApiException('import_done', 'business::errors.import_done', 409);
            }
            $created = 0;
            $failed = 0;
            foreach ($job->rows as $row) {
                if ($row->errors !== null) {
                    $failed++;

                    continue;
                }
                $outcome = $this->drafts->create($seat->memberId, $slug, $job->ad_type, $row->cells, $locale);
                if ($outcome->draftId !== null) {
                    $row->draft_ref = $outcome->draftId;
                    $created++;
                } else {
                    $row->errors = $outcome->errors;
                    $failed++;
                }
                $row->save();
            }
            $job->fill(['status' => ImportJob::IMPORTED, 'created' => $created, 'failed' => $failed, 'ready' => $created, 'imported_at' => now()])->save();

            return $job;
        });

        $this->audit->record('business.import.created', 'business', $seat->business->id, after: [
            'import' => $job->public_id, 'category' => $slug, 'ad_type' => $job->ad_type->value, 'rows' => $job->total, 'drafts' => $job->created,
        ], actor: Actor::user($seat->memberId));

        return $job->unsetRelation('rows');
    }

    /**
     * The member's own files in this business, the newest first.
     *
     * @return Collection<int, ImportJob>
     */
    public function recent(TeamSeat $seat): Collection
    {
        return ImportJob::query()->where('business_id', $seat->business->id)->where('user_id', $seat->memberId)
            ->orderByDesc('id')->limit((int) config('members.imports.list'))->get();
    }

    /**
     * @throws ApiException not_found
     */
    public function find(TeamSeat $seat, string $publicId): ImportJob
    {
        return ImportJob::query()->where('public_id', $publicId)->where('business_id', $seat->business->id)->where('user_id', $seat->memberId)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    public static function maxRows(): int
    {
        return (int) config('members.imports.max_rows');
    }

    public static function maxBytes(): int
    {
        return (int) config('members.imports.max_bytes');
    }
}
