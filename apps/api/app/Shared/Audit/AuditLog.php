<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Writes and reads the audit log (11 §13, 12 "Audit"): every staff action and every
 * security-relevant event. Who, what, on what, before and after, when, from where.
 *
 *     $audit->record('catalogue.category.updated', 'category', $category->id,
 *         before: ['name_en' => 'Cars'], after: ['name_en' => 'Cars and vans']);
 *
 * Actions are `module.subject.verb` in the past tense, lower case (`staff.signed_in`). Each has
 * a label in en, si and ta in the back office's translations (backoffice::audit.actions).
 * Never put secrets in `before` or `after`: passwords, codes, tokens, TOTP secrets.
 */
final class AuditLog
{
    /** Keys whose values are never written, wherever they appear in before or after. */
    private const array SECRET_KEYS = ['password', 'password_confirmation', 'totp_secret', 'code', 'token', 'remember_token', 'secret'];

    /**
     * @param  array<string, mixed>|null  $before  the changed fields as they were
     * @param  array<string, mixed>|null  $after  the changed fields as they are now
     * @param  string|null  $reason  required by the caller for sensitive actions (12: ban, refund, role change, export)
     */
    public function record(
        string $action,
        ?string $subjectType = null,
        int|string|null $subjectId = null,
        ?array $before = null,
        ?array $after = null,
        ?string $reason = null,
        ?Actor $actor = null,
    ): AuditEntry {
        if (preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $action) !== 1) {
            throw new InvalidArgumentException("Audit action [{$action}] must look like module.subject.verb");
        }

        $actor ??= Actor::current();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : app(Request::class);

        return AuditEntry::query()->create([
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId === null ? null : (string) $subjectId,
            'before' => $before === null ? null : self::withoutSecrets($before),
            'after' => $after === null ? null : self::withoutSecrets($after),
            'reason' => $reason,
            'ip' => $request?->ip(),
            'user_agent' => $request === null ? null : (mb_substr((string) $request->userAgent(), 0, 512) ?: null),
            'request_id' => $request === null ? null : AssignRequestId::current($request),
            'created_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    /**
     * Entries for the viewer, newest first. Filters: `actor_type`, `actor_id`, `action` (an
     * action, or a prefix ending in a dot such as `staff.`), `subject_type`, `subject_id`, and
     * `from` / `to` (dates, Y-m-d, in UTC).
     *
     * @return TableResult<AuditEntry>
     */
    public function table(TableQuery $query): TableResult
    {
        /** @var Builder<AuditEntry> $entries */
        $entries = AuditEntry::query();

        foreach (['actor_type', 'actor_id', 'subject_type', 'subject_id'] as $column) {
            if (($value = $query->filter($column)) !== null) {
                $entries->where($column, $value);
            }
        }

        $action = $query->filter('action');
        if ($action !== null && preg_match('/^[a-z0-9_.]+$/', $action) === 1) {
            // "staff." = every action starting with it: a range, so the index is used ('/' follows '.')
            str_ends_with($action, '.')
                ? $entries->where('action', '>=', $action)->where('action', '<', substr($action, 0, -1).'/')
                : $entries->where('action', $action);
        }

        foreach (['from' => '>=', 'to' => '<'] as $filter => $operator) {
            $date = $query->filter($filter);
            if ($date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
                $day = CarbonImmutable::createFromFormat('Y-m-d', $date, 'UTC')?->startOfDay();
                if ($day !== null) {
                    $entries->where('created_at', $operator, $filter === 'to' ? $day->addDay() : $day);
                }
            }
        }

        return $query->paginate($entries->orderByDesc('id'), static fn (AuditEntry $entry): AuditEntry => $entry);
    }

    /** Whether any entry has an action starting with the prefix ("catalogue."), by this kind of actor. */
    public function has(string $actionPrefix, ?ActorType $actor = null): bool
    {
        return AuditEntry::query()
            ->where('action', '>=', $actionPrefix)
            ->where('action', '<', substr($actionPrefix, 0, -1).chr(ord(substr($actionPrefix, -1)) + 1))
            ->when($actor !== null, static fn ($q) => $q->where('actor_type', $actor?->value))
            ->exists();
    }

    public function find(int $id): ?AuditEntry
    {
        return AuditEntry::query()->find($id);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function withoutSecrets(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SECRET_KEYS, true)) {
                $values[$key] = '[hidden]';
            } elseif (is_array($value)) {
                $values[$key] = self::withoutSecrets($value);
            }
        }

        return $values;
    }
}
