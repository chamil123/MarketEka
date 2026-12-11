<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Trust\Contracts\LegalChannel;
use App\Modules\Trust\Contracts\LegalRequestKind;
use App\Modules\Trust\Contracts\LegalRequests;
use App\Modules\Trust\Contracts\LegalRequestStatus;
use App\Modules\Trust\Contracts\LegalTarget;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Models\LegalRequest;
use App\Modules\Trust\Models\LegalRequestTarget;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The legal request procedure (K-4-20, TRS-12). See the contract for what each step does.
 */
final readonly class EloquentLegalRequests implements LegalRequests
{
    /** The rule an ad taken down under a legal request carries (data/policy: not appealed, minor). */
    public const string RULE = 'L01';

    private const int AUTHORITY_MIN = 3;

    private const int AUTHORITY_MAX = 200;

    private const int REFERENCE_MAX = 100;

    private const int TEXT_MIN = 10;

    private const int TEXT_MAX = 5000;

    private const int REASON_MIN = 10;

    public function __construct(
        private Members $members,
        private ListingStates $ads,
        private Conversations $conversations,
        private Moderation $moderation,
        private DataRequests $copies,
        private Markets $markets,
        private AuditLog $audit,
    ) {}

    public function list(TableQuery $query): TableResult
    {
        $requests = LegalRequest::query()->withCount('targets');
        $status = LegalRequestStatus::tryFrom((string) $query->filter('status'));
        if ($status !== null) {
            $requests->where('status', $status->value);
        }
        $kind = LegalRequestKind::tryFrom((string) $query->filter('kind'));
        if ($kind !== null) {
            $requests->where('kind', $kind->value);
        }
        if ($query->sort === null || $query->sort === 'due_at') {
            // Open ones first: they are the work.
            $requests->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END");
        }
        $query->applySort($requests, ['due_at' => 'due_at', 'received_at' => 'received_at']);

        return $query->paginate($requests, static fn (LegalRequest $request): array => [
            ...self::row($request),
            'targets' => (int) $request->getAttribute('targets_count'),
        ]);
    }

    public function find(string $publicId): ?array
    {
        $request = LegalRequest::query()->where('public_id', $publicId)->first();
        if ($request === null) {
            return null;
        }
        $targets = $request->targets()->orderBy('id')->get();
        $copies = DataRequest::query()->whereIn('id', $targets->pluck('data_request_id')->filter()->all())->pluck('public_id', 'id');

        return [
            ...self::row($request),
            'received_via' => $request->received_via->value,
            'scope' => $request->scope,
            'staff_id' => $request->staff_id,
            'handled_by' => $request->handled_by,
            'handled_at' => $request->handled_at?->toIso8601ZuluString(),
            'response_summary' => $request->response_summary,
            'created_at' => $request->created_at->toIso8601ZuluString(),
            'targets' => $targets->map(static fn (LegalRequestTarget $target): array => [
                'id' => $target->id,
                'type' => $target->target_type->value,
                'target_id' => $target->target_id,
                'reference' => $target->reference,
                'acted_at' => $target->acted_at?->toIso8601ZuluString(),
                'acted_by' => $target->acted_by,
                'copy' => $target->data_request_id === null ? null : ($copies[$target->data_request_id] ?? null),
            ])->values()->all(),
        ];
    }

    public function open(array $input, int $staffId): string
    {
        $kind = LegalRequestKind::tryFrom($input['kind']) ?? throw ValidationException::withMessages(['kind' => __('trust::errors.legal_kind')]);
        $channel = LegalChannel::tryFrom($input['received_via']) ?? throw ValidationException::withMessages(['received_via' => __('trust::errors.legal_channel')]);
        $authority = self::text($input['authority'], 'authority', self::AUTHORITY_MIN, self::AUTHORITY_MAX, 'legal_authority', singleLine: true);
        $reference = self::text($input['reference'], 'reference', 1, self::REFERENCE_MAX, 'legal_reference', singleLine: true);
        $scope = self::text($input['scope'], 'scope', self::TEXT_MIN, self::TEXT_MAX, 'legal_scope');
        $received = $this->receivedAt($input['received_at']);
        $hold = ($input['hold_until'] ?? null) === null || trim((string) $input['hold_until']) === ''
            ? $this->endOfDay(CarbonImmutable::now($this->timezone())->addDays(max(1, (int) config('moderation.legal_requests.hold_days', 180)))->toDateString())
            : $this->holdUntil((string) $input['hold_until']);

        $targets = [];
        $unknown = [];
        foreach ($input['targets'] as $named) {
            $type = LegalTarget::tryFrom($named['type']) ?? throw ValidationException::withMessages(['targets' => __('trust::errors.legal_target_type')]);
            $ref = trim($named['reference']);
            if ($ref === '') {
                continue;
            }
            $id = $this->resolve($type, $ref);
            if ($id === null) {
                $unknown[] = $ref;

                continue;
            }
            $targets[$type->value.':'.$id] = ['type' => $type, 'id' => $id, 'reference' => $ref];
        }
        if ($unknown !== []) {
            throw ValidationException::withMessages(['targets' => __('trust::errors.legal_target_unknown', ['refs' => implode(', ', $unknown)])]);
        }
        if ($targets === []) {
            throw ValidationException::withMessages(['targets' => __('trust::errors.legal_targets')]);
        }

        return DB::transaction(function () use ($kind, $channel, $authority, $reference, $scope, $received, $hold, $targets, $staffId): string {
            $request = LegalRequest::query()->create([
                'kind' => $kind,
                'authority' => $authority,
                'reference' => $reference,
                'received_via' => $channel,
                'received_at' => $received,
                'scope' => $scope,
                'status' => LegalRequestStatus::Open,
                'due_at' => $received->addHours($kind->answerHours()),
                'hold_until' => $hold,
                'staff_id' => $staffId,
            ]);
            foreach ($targets as $target) {
                $this->name($request, $target['type'], $target['id'], $target['reference']);
            }
            $this->audit->record('trust.legal.opened', 'legal_request', $request->id, after: [
                'request' => $request->public_id,
                'kind' => $kind->value,
                'authority' => $authority,
                'reference' => $reference,
                'hold_until' => $hold->toIso8601ZuluString(),
                'targets' => array_values(array_map(static fn (array $target): string => $target['type']->value.':'.$target['reference'], $targets)),
            ], actor: Actor::staff($staffId));

            return $request->public_id;
        });
    }

    public function addTarget(string $publicId, string $type, string $reference, int $staffId): void
    {
        $request = $this->openRequest($publicId);
        $target = LegalTarget::tryFrom($type) ?? throw ValidationException::withMessages(['type' => __('trust::errors.legal_target_type')]);
        $reference = trim($reference);
        $id = $reference === '' ? null : $this->resolve($target, $reference);
        if ($id === null) {
            throw ValidationException::withMessages(['reference' => __('trust::errors.legal_target_unknown', ['refs' => $reference === '' ? '—' : $reference])]);
        }
        if ($request->targets()->where('target_type', $target->value)->where('target_id', $id)->exists()) {
            throw ValidationException::withMessages(['reference' => __('trust::errors.legal_target_named')]);
        }

        DB::transaction(function () use ($request, $target, $id, $reference, $staffId): void {
            $this->name($request, $target, $id, $reference);
            $this->audit->record('trust.legal.target_added', 'legal_request', $request->id, after: ['request' => $request->public_id, 'target' => $target->value.':'.$reference], actor: Actor::staff($staffId));
        });
    }

    public function hold(string $publicId, string $until, int $staffId, string $reason): void
    {
        $request = $this->request($publicId);
        $hold = $this->holdUntil($until);
        $reason = self::reason($reason);

        $before = $request->hold_until?->toIso8601ZuluString();
        $request->forceFill(['hold_until' => $hold])->save();
        $this->audit->record('trust.legal.hold_set', 'legal_request', $request->id, before: ['hold_until' => $before], after: ['request' => $request->public_id, 'hold_until' => $hold->toIso8601ZuluString()], reason: $reason, actor: Actor::staff($staffId));
    }

    public function release(string $publicId, int $staffId, string $reason): void
    {
        $request = $this->request($publicId);
        $reason = self::reason($reason);

        $before = $request->hold_until?->toIso8601ZuluString();
        $request->forceFill(['hold_until' => null])->save();
        $this->audit->record('trust.legal.hold_released', 'legal_request', $request->id, before: ['hold_until' => $before], after: ['request' => $request->public_id], reason: $reason, actor: Actor::staff($staffId));
    }

    public function takeDown(string $publicId, int $targetId, int $staffId, string $sentence): void
    {
        $request = $this->openRequest($publicId);
        $target = $this->target($request, $targetId, LegalTarget::Ad);

        DB::transaction(function () use ($request, $target, $staffId, $sentence): void {
            // Through Moderation: the status machine's history, the decision record, the seller's notice.
            $this->moderation->remove($target->reference, $staffId, self::RULE, $sentence, $this->note($request));
            $target->forceFill(['acted_at' => now(), 'acted_by' => $staffId])->save();
            $this->audit->record('trust.legal.taken_down', 'legal_request', $request->id, after: ['request' => $request->public_id, 'ad' => $target->reference, 'rule_code' => self::RULE], actor: Actor::staff($staffId));
        });
    }

    public function disclose(string $publicId, int $targetId, int $staffId): string
    {
        $request = $this->openRequest($publicId);
        $target = $this->target($request, $targetId, LegalTarget::Member);

        return DB::transaction(function () use ($request, $target, $staffId): string {
            $copy = $this->copies->disclose($target->target_id, Actor::staff($staffId), $this->note($request), $request->due_at);
            $target->forceFill(['acted_at' => now(), 'acted_by' => $staffId, 'data_request_id' => $copy->id])->save();
            $this->audit->record('trust.legal.copy_asked', 'legal_request', $request->id, after: ['request' => $request->public_id, 'member' => $target->reference, 'copy' => $copy->public_id], actor: Actor::staff($staffId));

            return $copy->public_id;
        });
    }

    public function close(string $publicId, LegalRequestStatus $outcome, string $summary, int $staffId): void
    {
        $request = $this->openRequest($publicId);
        if ($outcome === LegalRequestStatus::Open) {
            throw new ApiException('legal_request_closed', 'trust::errors.legal_closed', 409);
        }
        $summary = self::text($summary, 'response_summary', self::TEXT_MIN, self::TEXT_MAX, 'legal_summary');

        $request->forceFill(['status' => $outcome, 'handled_by' => $staffId, 'handled_at' => now(), 'response_summary' => $summary])->save();
        $this->audit->record("trust.legal.{$outcome->value}", 'legal_request', $request->id, before: ['status' => LegalRequestStatus::Open->value], after: ['request' => $request->public_id, 'status' => $outcome->value], reason: $summary, actor: Actor::staff($staffId));
    }

    public function takedowns(TableQuery $query): TableResult
    {
        $rows = LegalRequestTarget::query()
            ->join('legal_requests', 'legal_requests.id', '=', 'legal_request_targets.legal_request_id')
            ->where('legal_request_targets.target_type', LegalTarget::Ad->value)
            ->whereNotNull('legal_request_targets.acted_at')
            ->select(['legal_request_targets.*', 'legal_requests.public_id as request_id', 'legal_requests.authority', 'legal_requests.reference as request_reference'])
            ->orderByDesc('legal_request_targets.acted_at');
        $query->applySort($rows, [], 'legal_request_targets.id');

        return $query->paginate($rows, static fn (LegalRequestTarget $target): array => [
            'request' => (string) $target->getAttribute('request_id'),
            'authority' => (string) $target->getAttribute('authority'),
            'reference' => (string) $target->getAttribute('request_reference'),
            'ad' => $target->reference,
            'ad_id' => $target->target_id,
            'acted_at' => (string) $target->acted_at?->toIso8601ZuluString(),
            'acted_by' => $target->acted_by,
        ]);
    }

    public function waiting(): int
    {
        return LegalRequest::query()->where('status', LegalRequestStatus::Open->value)->count();
    }

    /**
     * @return array{id: string, kind: string, authority: string, reference: string, status: string, received_at: string, due_at: string, overdue: bool, hold_until: string|null, held: bool}
     */
    private static function row(LegalRequest $request): array
    {
        return [
            'id' => $request->public_id,
            'kind' => $request->kind->value,
            'authority' => $request->authority,
            'reference' => $request->reference,
            'status' => $request->status->value,
            'received_at' => $request->received_at->toIso8601ZuluString(),
            'due_at' => $request->due_at->toIso8601ZuluString(),
            'overdue' => $request->overdue(),
            'hold_until' => $request->hold_until?->toIso8601ZuluString(),
            'held' => $request->holding(),
        ];
    }

    private function name(LegalRequest $request, LegalTarget $type, int $id, string $reference): void
    {
        LegalRequestTarget::query()->create([
            'legal_request_id' => $request->id,
            'target_type' => $type,
            'target_id' => $id,
            'reference' => $reference,
            'created_at' => now(),
        ]);
    }

    /** The record's id, from the public reference staff entered; null when there is none. */
    private function resolve(LegalTarget $type, string $reference): ?int
    {
        if (strlen($reference) > 26) {
            return null;
        }

        return match ($type) {
            LegalTarget::Member => $this->members->findByPublicId($reference)?->id,
            LegalTarget::Ad => $this->ads->find($reference)?->listingId,
            LegalTarget::Conversation => $this->conversations->findByPublicId($reference)?->id,
        };
    }

    /** @throws ApiException not_found */
    private function request(string $publicId): LegalRequest
    {
        return LegalRequest::query()->where('public_id', $publicId)->first() ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    /** @throws ApiException not_found, legal_request_closed */
    private function openRequest(string $publicId): LegalRequest
    {
        $request = $this->request($publicId);
        if ($request->status !== LegalRequestStatus::Open) {
            throw new ApiException('legal_request_closed', 'trust::errors.legal_closed', 409);
        }

        return $request;
    }

    /** @throws ApiException not_found, legal_target_done */
    private function target(LegalRequest $request, int $targetId, LegalTarget $type): LegalRequestTarget
    {
        $target = $request->targets()->whereKey($targetId)->where('target_type', $type->value)->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($target->acted_at !== null && ($type === LegalTarget::Ad || $this->copyOpen($target))) {
            throw new ApiException('legal_target_done', 'trust::errors.legal_done', 409);
        }

        return $target;
    }

    /** A member's copy can be prepared again once the last one has expired; not while one is waiting or ready. */
    private function copyOpen(LegalRequestTarget $target): bool
    {
        $copy = $target->data_request_id === null ? null : DataRequest::query()->find($target->data_request_id);

        return $copy !== null && ($copy->completed_at === null || $copy->ready());
    }

    /** The internal note on the decision and the copy: which request, from whom. */
    private function note(LegalRequest $request): string
    {
        return Text::truncate("Legal request {$request->public_id} ({$request->authority}, {$request->reference})", 480);
    }

    private function timezone(): string
    {
        return $this->markets->default()->timezone;
    }

    /** @throws ValidationException received_at */
    private function receivedAt(string $value): CarbonImmutable
    {
        try {
            $moment = CarbonImmutable::parse(trim($value), $this->timezone());
        } catch (Throwable) {
            throw ValidationException::withMessages(['received_at' => __('trust::errors.legal_received')]);
        }
        if (trim($value) === '' || $moment->isFuture()) {
            throw ValidationException::withMessages(['received_at' => __('trust::errors.legal_received')]);
        }

        return $moment->utc();
    }

    /** @throws ValidationException hold_until: from tomorrow to `hold_max_days` ahead */
    private function holdUntil(string $date): CarbonImmutable
    {
        $max = max(1, (int) config('moderation.legal_requests.hold_max_days', 730));
        $today = CarbonImmutable::now($this->timezone())->startOfDay();
        $error = ValidationException::withMessages(['hold_until' => __('trust::errors.legal_hold', ['max' => $max])]);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($date)) !== 1) {
            throw $error;
        }
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', trim($date), $this->timezone());
        } catch (Throwable) {
            throw $error;
        }
        if (! $day instanceof CarbonImmutable || $day->lte($today) || $day->gt($today->addDays($max))) {
            throw $error;
        }

        return $this->endOfDay($day->toDateString());
    }

    /** The end of that day in Sri Lanka, in UTC. */
    private function endOfDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $this->timezone())->endOfDay()->utc();
    }

    /** @throws ValidationException reason */
    private static function reason(string $reason): string
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < self::REASON_MIN) {
            throw ValidationException::withMessages(['reason' => __('trust::errors.reason_required')]);
        }

        return $reason;
    }

    /** @throws ValidationException $field */
    private static function text(string $value, string $field, int $min, int $max, string $message, bool $singleLine = false): string
    {
        $value = Text::normalize($value, $singleLine);
        $length = Text::length($value);
        if ($length < $min || $length > $max) {
            throw ValidationException::withMessages([$field => __("trust::errors.{$message}", ['min' => $min, 'max' => $max])]);
        }

        return $value;
    }
}
