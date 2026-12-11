<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * One row of the append-only audit log (11 §13). Written only through AuditLog::record().
 *
 * The application cannot change or delete entries (12): this model refuses to, and in production
 * the database user of the `audit` connection has only INSERT and SELECT on the table
 * (config/database.php; the grant is in .env.example).
 *
 * @property int $id
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $reason
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string|null $request_id
 * @property CarbonImmutable $created_at
 */
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class AuditEntry extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'audit_logs';

    protected $guarded = ['id'];

    public function getConnectionName(): ?string
    {
        $connection = config('database.audit_connection');
        if (is_string($connection) && $connection !== '') {
            return $connection;
        }
        // Production writes through a user that may only insert and read (12 §1.9); without it the
        // application's own user could change entries. Said loudly, once per process [A].
        static $warned = false;
        if (! $warned && app()->isProduction()) {
            $warned = true;
            Log::critical('DB_AUDIT_CONNECTION is not set: the audit log is written with the application\'s own database user');
        }

        return parent::getConnectionName();
    }

    protected static function booted(): void
    {
        $refuse = static function (): never {
            throw new LogicException('The audit log is append-only: entries cannot be changed or deleted.');
        };

        self::updating($refuse);
        self::deleting($refuse);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'actor_id' => 'integer',
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
