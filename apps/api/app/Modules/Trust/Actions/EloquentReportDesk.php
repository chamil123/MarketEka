<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\ReportDesk;
use App\Modules\Trust\Contracts\ReportReason;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Modules\Trust\Events\ReportClosed;
use App\Modules\Trust\Models\Report;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EloquentReportDesk implements ReportDesk
{
    /** Longest internal note, in letters (as on the moderation console). */
    private const int NOTE_MAX = 1000;

    /** Reports of one case shown at most, the newest. */
    private const int HISTORY = 50;

    public const string ACTIONED = 'actioned';

    public const string DISMISSED = 'dismissed';

    public function __construct(
        private readonly Conversations $conversations,
        private readonly ListingStates $ads,
        private readonly RuleCodes $rules,
        private readonly Moderation $moderation,
        private readonly AuditLog $audit,
        private readonly Members $members,
    ) {}

    public function waitingList(TableQuery $query): TableResult
    {
        $severe = ReportReason::severeValues();
        $marks = implode(',', array_fill(0, count($severe), '?'));
        $cases = Report::query()
            ->where('status', Report::OPEN)
            ->select(['target_type', 'target_id', 'subject_id'])
            ->selectRaw('MIN(public_id) as case_id, COUNT(*) as reports, MIN(created_at) as first_at, MAX(created_at) as last_at')
            ->selectRaw("MAX(CASE WHEN reason IN ({$marks}) THEN 1 ELSE 0 END) as severe", $severe)
            ->groupBy('target_type', 'target_id', 'subject_id');
        $target = ReportTarget::tryFrom((string) $query->filter('target'));
        if ($target !== null) {
            $cases->where('target_type', $target->value);
        }
        if ($query->sort === null || $query->sort === 'priority') {
            // Severe first, then the longest waiting (MODERATION.md §2).
            $cases->orderByDesc('severe')->orderBy('first_at');
        }
        $query->applySort($cases, ['first_at' => 'first_at', 'reports' => 'reports'], 'case_id');

        return $query->paginate($cases, function (Report $case): array {
            $reasons = $this->open($case->target_type, $case->target_id, $case->subject_id)->distinct()->orderBy('reason')->pluck('reason')->all();

            return [
                'id' => (string) $case->getAttribute('case_id'),
                'target' => $case->target_type,
                'target_id' => $case->target_id,
                'subject_id' => $case->subject_id,
                'reasons' => array_values(array_map(strval(...), $reasons)),
                'reports' => (int) $case->getAttribute('reports'),
                'severe' => (int) $case->getAttribute('severe') === 1,
                'first_at' => self::iso($case->getAttribute('first_at')),
                'last_at' => self::iso($case->getAttribute('last_at')),
            ];
        });
    }

    public function waiting(): int
    {
        $cases = Report::query()->where('status', Report::OPEN)->select(['target_type', 'target_id', 'subject_id'])->groupBy('target_type', 'target_id', 'subject_id');

        return DB::query()->fromSub($cases->toBase(), 'cases')->count();
    }

    public function find(string $publicId): ?array
    {
        $report = Report::query()->where('public_id', $publicId)->first();
        if ($report === null) {
            return null;
        }
        $all = Report::query()
            ->where('target_type', $report->target_type)->where('target_id', $report->target_id)->where('subject_id', $report->subject_id)
            ->orderByDesc('id')->limit(self::HISTORY)->get();

        return [
            'id' => $report->public_id,
            'target' => $report->target_type,
            'target_id' => $report->target_id,
            'subject_id' => $report->subject_id,
            'open' => $this->open($report->target_type, $report->target_id, $report->subject_id)->exists(),
            'reports' => $all->map(static fn (Report $one): array => [
                'id' => $one->public_id,
                'reporter_id' => $one->reporter_id,
                'reason' => $one->reason,
                'details' => $one->details,
                'details_script' => $one->details_script,
                'message' => $one->message_ref,
                'status' => $one->status,
                'rule_code' => $one->rule_code,
                'outcome_note' => $one->outcome_note,
                'handled_by' => $one->handled_by,
                'handled_at' => $one->handled_at?->toIso8601ZuluString(),
                'created_at' => $one->created_at->toIso8601ZuluString(),
            ])->values()->all(),
        ];
    }

    public function against(int $memberId): array
    {
        $reports = Report::query()->where('subject_id', $memberId);

        return [
            'open' => (clone $reports)->where('status', Report::OPEN)->count(),
            'year' => (clone $reports)->where('created_at', '>=', now()->subYear())->count(),
            'actioned' => (clone $reports)->where('status', self::ACTIONED)->count(),
        ];
    }

    public function dismiss(string $publicId, int $staffId, ?string $note): int
    {
        return $this->close($publicId, $staffId, self::DISMISSED, null, self::note($note));
    }

    public function action(string $publicId, int $staffId, string $ruleCode, ?string $note): int
    {
        $note = self::note($note);

        return $this->close($publicId, $staffId, self::ACTIONED, $this->rule($ruleCode), $note);
    }

    public function removeAd(string $publicId, int $staffId, string $ruleCode, string $noteToSeller, ?string $internalNote): int
    {
        $internalNote = self::note($internalNote);
        $report = $this->report($publicId);
        $ad = $report->target_type === ReportTarget::Ad->value ? $this->ads->findById($report->target_id) : null;
        if ($ad === null) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if (! $this->open($report->target_type, $report->target_id, $report->subject_id)->exists()) {
            throw new ApiException('report_decided', 'trust::errors.report_decided', 409);
        }

        return DB::transaction(function () use ($publicId, $staffId, $ruleCode, $noteToSeller, $internalNote, $ad): int {
            // Moderation checks the rule (one for what cannot be published) and the seller's sentence,
            // records the decision with its strike, and moves the ad through Listings.
            $this->moderation->remove($ad->publicId, $staffId, $ruleCode, $noteToSeller, $internalNote);

            return $this->close($publicId, $staffId, self::ACTIONED, strtoupper(trim($ruleCode)), $internalNote);
        });
    }

    /**
     * Closes every open report of the case, audits the decision once and tells each reporter.
     *
     * @throws ApiException not_found, report_decided
     */
    private function close(string $publicId, int $staffId, string $status, ?string $ruleCode, ?string $note): int
    {
        return DB::transaction(function () use ($publicId, $staffId, $status, $ruleCode, $note): int {
            $report = $this->report($publicId);
            $open = $this->open($report->target_type, $report->target_id, $report->subject_id)->lockForUpdate()->get();
            if ($open->isEmpty()) {
                throw new ApiException('report_decided', 'trust::errors.report_decided', 409);
            }
            Report::query()->whereKey($open->modelKeys())->update([
                'status' => $status,
                'handled_by' => $staffId,
                'handled_at' => now(),
                'rule_code' => $ruleCode,
                'outcome_note' => $note,
                'updated_at' => now(),
            ]);
            $this->audit->record(
                "trust.report.{$status}",
                'report',
                $report->public_id,
                before: ['status' => Report::OPEN],
                after: array_filter(['status' => $status, 'rule_code' => $ruleCode, 'reports' => $open->count()], static fn (mixed $value): bool => $value !== null),
                reason: $note,
                actor: Actor::staff($staffId),
            );

            $target = $this->publicIdOf($report);
            foreach ($open as $one) {
                event(new ReportClosed($one->id, $one->public_id, $one->reporter_id, $one->target_type, $target, $status === self::ACTIONED));
            }

            return $open->count();
        });
    }

    /** @throws ApiException not_found */
    private function report(string $publicId): Report
    {
        return Report::query()->where('public_id', $publicId)->first() ?? throw new ApiException('not_found', 'errors.not_found', 404);
    }

    /**
     * The open reports of one case.
     *
     * @return Builder<Report>
     */
    private function open(string $targetType, int $targetId, int $subjectId): Builder
    {
        return Report::query()->where('target_type', $targetType)->where('target_id', $targetId)->where('subject_id', $subjectId)->where('status', Report::OPEN);
    }

    /** What was reported, by its public id, for the reporters' notices; '' when it is gone. */
    private function publicIdOf(Report $report): string
    {
        return match (ReportTarget::tryFrom($report->target_type)) {
            ReportTarget::Conversation => $this->conversations->find($report->target_id)->publicId ?? '',
            ReportTarget::Ad => $this->ads->findById($report->target_id)->publicId ?? '',
            ReportTarget::Member => $this->members->find($report->target_id)->publicId ?? '',
            null => '',
        };
    }

    /** @throws ValidationException rule_code */
    private function rule(string $code): string
    {
        $code = strtoupper(trim($code));
        if ($code === '' || $this->rules->find($code) === null) {
            throw ValidationException::withMessages(['rule_code' => __('trust::errors.report_rule')]);
        }

        return $code;
    }

    /** @throws ValidationException note */
    private static function note(?string $note): ?string
    {
        $note = Text::normalize($note ?? '');
        if (Text::length($note) > self::NOTE_MAX) {
            throw ValidationException::withMessages(['note' => __('trust::errors.report_note', ['max' => self::NOTE_MAX])]);
        }

        return $note === '' ? null : $note;
    }

    private static function iso(mixed $time): string
    {
        // An aggregate comes back as the database wrote it: a UTC time without its zone.
        return is_string($time) ? CarbonImmutable::parse($time, 'UTC')->toIso8601ZuluString() : '';
    }
}
