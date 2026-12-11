<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditEntry;
use App\Shared\Audit\AuditLog;
use App\Shared\Table\TableQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The audit log viewer (ADM-04; super administrators, `audit.view`). Read-only: entries cannot
 * be changed or deleted by anyone (12). Opening the viewer is itself not recorded, to keep the
 * log readable; exports, when they come, are.
 */
final class AuditLogController
{
    private const array FILTERS = ['actor_type', 'actor_id', 'action', 'subject_type', 'subject_id', 'from', 'to'];

    public function __construct(
        private readonly AuditLog $audit,
        private readonly StaffAccounts $accounts,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, filterable: self::FILTERS, defaultDirection: 'desc');
        $page = $this->audit->table($query);
        $names = $this->staffNames($page->rows);

        return Inertia::render('audit/Index', [
            'entries' => $page->map(fn (AuditEntry $entry): array => $this->summary($entry, $names))->toArray(),
            'query' => $query->toArray(),
            'actorTypes' => array_map(static fn (ActorType $type): string => $type->value, ActorType::cases()),
            // Every action with a label, and the module prefixes, for the action filter.
            'actions' => array_keys(Arr::dot((array) trans('backoffice::audit.actions'))),
        ]);
    }

    public function show(int $id): Response
    {
        $entry = $this->audit->find($id) ?? abort(404);
        $names = $this->staffNames([$entry]);

        return Inertia::render('audit/Show', [
            'back' => route('backoffice.audit.index', absolute: false),
            'entry' => [
                ...$this->summary($entry, $names),
                'before' => $entry->before,
                'after' => $entry->after,
                'reason' => $entry->reason,
                'user_agent' => $entry->user_agent,
                'request_id' => $entry->request_id,
                'at_utc' => $entry->created_at->toIso8601ZuluString(),
            ],
        ]);
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function summary(AuditEntry $entry, array $names): array
    {
        return [
            'id' => $entry->id,
            'url' => route('backoffice.audit.show', $entry->id, false),
            'at' => $this->times->dateTime($entry->created_at),
            'actor' => [
                'type' => $entry->actor_type->value,
                'id' => $entry->actor_id,
                'name' => $entry->actor_type === ActorType::Staff && $entry->actor_id !== null ? ($names[$entry->actor_id] ?? null) : null,
            ],
            'action' => $entry->action,
            'subject' => $entry->subject_type === null ? null : [
                'type' => $entry->subject_type,
                'id' => $entry->subject_id,
                'name' => $entry->subject_type === 'staff_user' && $entry->subject_id !== null ? ($names[(int) $entry->subject_id] ?? null) : null,
            ],
            'ip' => $entry->ip,
        ];
    }

    /**
     * @param  list<AuditEntry>  $entries
     * @return array<int, string>
     */
    private function staffNames(array $entries): array
    {
        $ids = [];
        foreach ($entries as $entry) {
            if ($entry->actor_type === ActorType::Staff && $entry->actor_id !== null) {
                $ids[] = $entry->actor_id;
            }
            if ($entry->subject_type === 'staff_user' && $entry->subject_id !== null && ctype_digit($entry->subject_id)) {
                $ids[] = (int) $entry->subject_id;
            }
        }

        return $this->accounts->names($ids);
    }
}
