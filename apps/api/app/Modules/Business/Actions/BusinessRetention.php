<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessLead;
use App\Modules\Business\Models\ImportJob;
use App\Modules\Business\Models\ImportRow;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Database\Eloquent\Builder;

/**
 * Businesses' periods (K-4-19; 11 §9).
 *
 * - team_invitations: an invitation to a team (K-5-02), 30 days after it ended: answered,
 *   cancelled, or past its expiry without an answer [A]. One sent or answered by a member a legal
 *   hold keeps whole waits.
 * - leads: a business's lead (K-5-04), 12 months after its last contact or answer [A]. One whose
 *   buyer or seller a legal hold keeps whole waits.
 * - import_rows: the rows of a stock file (K-5-06), 30 days after the upload; import_jobs: the
 *   file's summary, 12 months after it. Those of a member a legal hold keeps whole wait.
 */
final readonly class BusinessRetention implements RetentionTask
{
    public function __construct(private Holds $holds) {}

    public function rules(): array
    {
        return [
            'team_invitations' => fn (): int => Retention::delete(self::endedInvitations($this->holds->members())),
            'leads' => fn (): int => Retention::delete(self::oldLeads($this->holds->members())),
            'import_rows' => fn (): int => Retention::delete(self::oldImportRows($this->holds->members())),
            'import_jobs' => fn (): int => Retention::delete(ImportJob::query()->where('created_at', '<', Retention::before('import_jobs'))->whereNotIn('user_id', $this->holds->members())),
        ];
    }

    /**
     * @param  list<int>  $held
     * @return Builder<ImportRow>
     */
    private static function oldImportRows(array $held): Builder
    {
        return ImportRow::query()->where('created_at', '<', Retention::before('import_rows'))
            ->whereNotIn('import_job_id', ImportJob::query()->select('id')->whereIn('user_id', $held === [] ? [0] : $held));
    }

    /**
     * @param  list<int>  $held
     * @return Builder<BusinessLead>
     */
    private static function oldLeads(array $held): Builder
    {
        return BusinessLead::query()->where('last_activity_at', '<', Retention::before('leads'))
            ->whereNotIn('buyer_id', $held)->whereNotIn('seller_id', $held);
    }

    /**
     * @param  list<int>  $held
     * @return Builder<BusinessInvitation>
     */
    private static function endedInvitations(array $held): Builder
    {
        $before = Retention::before('team_invitations');

        return BusinessInvitation::query()
            ->where(static fn (Builder $query) => $query
                ->where(static fn (Builder $query) => $query->where('status', '!=', BusinessInvitation::PENDING)->where('responded_at', '<', $before))
                ->orWhere(static fn (Builder $query) => $query->where('status', BusinessInvitation::PENDING)->where('expires_at', '<', $before)))
            ->whereNotIn('invited_by', $held)
            ->where(static fn (Builder $query) => $query->whereNull('user_id')->orWhereNotIn('user_id', $held));
    }
}
