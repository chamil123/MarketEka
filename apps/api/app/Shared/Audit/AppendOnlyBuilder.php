<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use DateTimeInterface;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * The query builder of append-only models (AuditEntry, Identity's Consent): inserts and reads
 * only. Bulk updates and deletes, which skip model events, are refused here as well. For the audit
 * log, the database user's grants are the final guard (12).
 *
 * One way out, for the retention job only (K-4-19): `expire()` deletes the rows the query finds
 * that are older than a moment, the end of their period in config/retention.php. A row can never
 * be changed, and never deleted while it is within its period.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
final class AppendOnlyBuilder extends Builder
{
    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): int
    {
        self::refuse();
    }

    public function delete(): mixed
    {
        self::refuse();
    }

    public function forceDelete(): mixed
    {
        self::refuse();
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<array-key, mixed>|string  $uniqueBy
     * @param  array<array-key, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        self::refuse();
    }

    /**
     * @param  Expression|string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function increment($column, $amount = 1, array $extra = []): int
    {
        self::refuse();
    }

    /**
     * @param  Expression|string  $column
     * @param  float|int  $amount
     * @param  array<string, mixed>  $extra
     */
    public function decrement($column, $amount = 1, array $extra = []): int
    {
        self::refuse();
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function incrementEach(array $columns, array $extra = []): int
    {
        self::refuse();
    }

    /**
     * @param  array<string, float|int|numeric-string>  $columns
     * @param  array<string, mixed>  $extra
     */
    public function decrementEach(array $columns, array $extra = []): int
    {
        self::refuse();
    }

    /** Emptying the table is deleting every entry (security review, 9 Dec 2026). */
    public function truncate(): never
    {
        self::refuse();
    }

    /**
     * Deletes the rows the query finds whose `$column` is before `$before`: records past their
     * retention period (K-4-19). Called only by retention rules, with Retention::before().
     */
    public function expire(string $column, DateTimeInterface $before): int
    {
        return $this->toBase()->where($column, '<', $before)->delete();
    }

    private static function refuse(): never
    {
        throw new LogicException('These records are append-only (audit log, consent ledger): rows cannot be changed or deleted.');
    }
}
