<?php

declare(strict_types=1);

namespace App\Shared\Privacy;

use App\Shared\Audit\Actor;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\Events\DataExportReady;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use DateTimeInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/**
 * A member's own data (K-4-18, ACC-07; 12 §3 "self-service export and deletion, tracked with a
 * due date"): a copy of everything Marketeka keeps about them, and closing their account.
 *
 * Every module's part comes through `PersonalData` (tagged), so this kernel names no module.
 * Closing takes the account off the site at once; its data is erased `closed_accounts` later
 * (config/retention.php; 11 §3), by the retention job (`retention:run`, K-4-19), unless a legal
 * hold keeps the account (K-4-20). The same copy can be prepared for an authority under a legal
 * request (a disclosure): the member is not told. Each step goes into the audit log, a staff
 * member's with a reason.
 */
final class DataRequests
{
    public function __construct(
        private readonly Container $app,
        private readonly AuditLog $audit,
        private readonly Holds $holds,
    ) {}

    /** @return list<PersonalData> */
    public function parts(): array
    {
        $parts = [];
        foreach ($this->app->tagged(PersonalData::TAG) as $part) {
            if ($part instanceof PersonalData) {
                $parts[] = $part;
            }
        }

        return $parts;
    }

    /**
     * A copy of the member's data is asked for. It is prepared in the queue; the member is told
     * when it is ready (`DataExportReady`).
     *
     * @throws ApiException data_request_open (409): a copy is still being prepared
     */
    public function export(int $memberId, Locale $locale, Actor $actor, ?string $note = null): DataRequest
    {
        $open = DataRequest::query()->where('user_id', $memberId)->where('type', DataRequestType::Export->value)
            ->where('status', DataRequestStatus::Open->value)->exists();
        if ($open) {
            throw new ApiException('data_request_open', 'privacy.data_request_open', 409);
        }

        $request = DataRequest::query()->create([
            'user_id' => $memberId,
            'type' => DataRequestType::Export,
            'status' => DataRequestStatus::Open,
            'locale' => $locale,
            'source' => $actor->type === ActorType::Staff ? DataRequest::FROM_STAFF : DataRequest::FROM_MEMBER,
            'staff_id' => $actor->type === ActorType::Staff ? $actor->id : null,
            'note' => $note,
            'due_at' => now()->addDays((int) config('privacy.answer_days')),
        ]);
        $this->audit->record('privacy.export.requested', 'user', $memberId, after: ['request' => $request->public_id], reason: $note, actor: $actor);
        PrepareDataExport::dispatch($request->id)->afterCommit();

        return $request;
    }

    /**
     * The same copy of a member's data, for an authority under a legal request (K-4-20). Only staff
     * ask for it, with the request's reference as the note; the member is not told, and it is not
     * in their account or in the data-request tracker. It is written in English, for the authority.
     *
     * @throws ApiException data_request_open (409): a copy for an authority is still being prepared
     */
    public function disclose(int $memberId, Actor $actor, string $note, DateTimeInterface $due): DataRequest
    {
        $open = DataRequest::query()->where('user_id', $memberId)->where('type', DataRequestType::Disclosure->value)
            ->where('status', DataRequestStatus::Open->value)->exists();
        if ($open) {
            throw new ApiException('data_request_open', 'privacy.data_request_open', 409);
        }

        $request = DataRequest::query()->create([
            'user_id' => $memberId,
            'type' => DataRequestType::Disclosure,
            'status' => DataRequestStatus::Open,
            'locale' => Locale::English,
            'source' => DataRequest::FROM_STAFF,
            'staff_id' => $actor->type === ActorType::Staff ? $actor->id : null,
            'note' => $note,
            'due_at' => $due,
        ]);
        $this->audit->record('privacy.disclosure.requested', 'user', $memberId, after: ['request' => $request->public_id], reason: $note, actor: $actor);
        PrepareDataExport::dispatch($request->id)->afterCommit();

        return $request;
    }

    /**
     * Writes the copy: one JSON file of every module's part and a note in the member's language,
     * zipped. The member is told when it is theirs, never when it is for an authority.
     */
    public function prepare(DataRequest $request): void
    {
        if (! $request->type->isCopy() || $request->status !== DataRequestStatus::Open) {
            return;
        }

        $sections = [];
        foreach ($this->parts() as $part) {
            $sections = [...$sections, ...$part->export($request->user_id)];
        }
        $document = [
            'marketeka' => [
                'request' => $request->public_id,
                'prepared_at' => now()->toIso8601ZuluString(),
                'times' => 'UTC',
                'prices' => 'whole rupees',
            ],
            ...$sections,
        ];

        $key = 'data-exports/'.$request->public_id.'.zip';
        $bytes = $this->writeZip($key, $document, $request->locale);

        $request->forceFill([
            'status' => DataRequestStatus::Done,
            'completed_at' => now(),
            'file_key' => $key,
            'file_bytes' => $bytes,
            'file_expires_at' => Retention::until('data_copies'),
        ])->save();
        if ($request->type === DataRequestType::Disclosure) {
            $this->audit->record('privacy.disclosure.ready', 'user', $request->user_id, after: ['request' => $request->public_id, 'bytes' => $bytes], actor: Actor::system());

            return;
        }
        $this->audit->record('privacy.export.ready', 'user', $request->user_id, after: ['request' => $request->public_id, 'bytes' => $bytes], actor: Actor::system());
        event(new DataExportReady($request->user_id, $request->public_id));
    }

    /**
     * The copy, as a download. The member's own or, for a request received outside the website,
     * a staff member's with a reason; or, under a legal request, the copy for the authority. Each
     * is audited by the caller.
     *
     * @throws ApiException export_not_ready (409), export_expired (410)
     */
    public function download(DataRequest $request): StreamedResponse
    {
        if (! $request->type->isCopy() || $request->status !== DataRequestStatus::Done) {
            throw new ApiException('export_not_ready', 'privacy.export_not_ready', 409);
        }
        if (! $request->ready() || ! $this->disk()->exists((string) $request->file_key)) {
            throw new ApiException('export_expired', 'privacy.export_expired', 410);
        }
        $request->forceFill(['downloaded_at' => now()])->save();

        $name = 'marketeka-data-'.$request->completed_at?->format('Y-m-d').'.zip';

        return $this->disk()->download((string) $request->file_key, $name, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * The account closes: every module stops acting for it and showing it, at once. Its data is
     * erased `closed_accounts` later (config/retention.php).
     *
     * @throws ApiException account_closing (409): the account is already closed
     */
    public function close(int $memberId, Locale $locale, Actor $actor, ?string $note = null): DataRequest
    {
        return DB::transaction(function () use ($memberId, $locale, $actor, $note): DataRequest {
            // An account closes once: a second request finds it closing or erased.
            $closing = DataRequest::query()->where('user_id', $memberId)->where('type', DataRequestType::Deletion->value)
                ->lockForUpdate()->exists();
            if ($closing) {
                throw new ApiException('account_closing', 'privacy.account_closing', 409);
            }

            $request = DataRequest::query()->create([
                'user_id' => $memberId,
                'type' => DataRequestType::Deletion,
                'status' => DataRequestStatus::Open,
                'locale' => $locale,
                'source' => $actor->type === ActorType::Staff ? DataRequest::FROM_STAFF : DataRequest::FROM_MEMBER,
                'staff_id' => $actor->type === ActorType::Staff ? $actor->id : null,
                'note' => $note,
                'due_at' => Retention::until('closed_accounts'),
            ]);
            foreach ($this->parts() as $part) {
                $part->close($memberId);
            }
            $this->audit->record('privacy.account.closed', 'user', $memberId, after: ['request' => $request->public_id, 'erase_on' => $request->due_at->toIso8601ZuluString()], reason: $note, actor: $actor);

            return $request;
        });
    }

    /**
     * Erases the closed accounts whose time has come. One under a legal hold waits, still closed,
     * until the hold ends (K-4-20). Returns how many.
     */
    public function eraseDue(): int
    {
        $due = DataRequest::query()->where('type', DataRequestType::Deletion->value)->where('status', DataRequestStatus::Open->value)
            ->where('due_at', '<=', now())->whereNotIn('user_id', $this->holds->members())->orderBy('due_at')->get();
        $erased = 0;
        $failure = null;
        foreach ($due as $request) {
            try {
                $this->erase($request);
                $erased++;
            } catch (Throwable $e) {
                // The others are still erased; this one is tried again at the next run.
                $failure ??= $e;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }

        return $erased;
    }

    /** Every module deletes or anonymises its part of the closed account; the summary is counts only. */
    public function erase(DataRequest $request): void
    {
        $summary = DB::transaction(function () use ($request): array {
            $summary = [];
            foreach ($this->parts() as $part) {
                $summary[$part->name()] = $part->erase($request->user_id);
            }
            $request->forceFill(['status' => DataRequestStatus::Done, 'completed_at' => now(), 'summary' => $summary])->save();

            return $summary;
        });
        $this->audit->record('privacy.account.erased', 'user', $request->user_id, after: ['request' => $request->public_id, 'rows' => $summary], actor: Actor::system());
    }

    /** Deletes the copies whose time is up. Returns how many. */
    public function forgetExpiredFiles(): int
    {
        $expired = DataRequest::query()->whereNotNull('file_key')->where('file_expires_at', '<=', now())->get();
        foreach ($expired as $request) {
            $this->disk()->delete((string) $request->file_key);
            $request->forceFill(['file_key' => null])->save();
        }

        return $expired->count();
    }

    /**
     * The tracker (back office): members' requests, open ones first, by due date. Filters: status,
     * type. Copies for authorities are not in it: they are on their legal request.
     *
     * @return TableResult<DataRequest>
     */
    public function list(TableQuery $query): TableResult
    {
        $requests = DataRequest::query()->whereIn('type', DataRequestType::members());
        $status = DataRequestStatus::tryFrom((string) $query->filter('status'));
        if ($status !== null) {
            $requests->where('status', $status->value);
        }
        $type = DataRequestType::tryFrom((string) $query->filter('type'));
        if ($type !== null && in_array($type->value, DataRequestType::members(), true)) {
            $requests->where('type', $type->value);
        }
        if ($query->sort === null || $query->sort === 'due_at') {
            // Open ones first: they are the work.
            $requests->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END");
        }
        $query->applySort($requests, ['due_at' => 'due_at', 'created_at' => 'created_at']);

        return $query->paginate($requests, static fn (DataRequest $request): DataRequest => $request);
    }

    public function find(string $publicId): ?DataRequest
    {
        return DataRequest::query()->where('public_id', $publicId)->first();
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk((string) config('privacy.export.disk'));
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function writeZip(string $key, array $document, Locale $locale): int
    {
        // A name no one can guess, created only if it does not exist yet.
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'kx-data-'.bin2hex(random_bytes(16)).'.zip';
        try {
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('The data export could not be zipped.');
            }
            $zip->addFromString('marketeka-data.json', json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            // The same sections as spreadsheets, for members who have no way to read JSON.
            foreach (CsvTables::of($document) as $name => $csv) {
                $zip->addFromString('csv/'.$name, $csv);
            }
            $zip->addFromString('README.txt', implode("\n\n", (array) trans('privacy.readme', [], $locale->value))."\n");
            $zip->close();

            $stream = fopen($path, 'rb');
            if ($stream === false) {
                throw new RuntimeException('The data export could not be read back.');
            }
            try {
                $this->disk()->writeStream($key, $stream);
            } finally {
                fclose($stream);
            }

            return (int) filesize($path);
        } finally {
            @unlink($path);
        }
    }
}
