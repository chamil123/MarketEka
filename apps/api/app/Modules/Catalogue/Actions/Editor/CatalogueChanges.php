<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Text;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What every catalogue edit does (07 §8): validate with field names in the staff member's
 * language, save, record exactly what changed in the audit log, and clear the catalogue cache.
 */
final class CatalogueChanges
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, array $rules): array
    {
        // A list typed one per line comes with blank lines and repeats: tidy it, do not refuse it.
        if (isset($input['aliases']) && is_array($input['aliases'])) {
            $input['aliases'] = self::lines($input['aliases']);
        }

        /** @var array<string, string> $names */
        $names = (array) trans('catalogue::fields');

        return Validator::make($input, $rules, [], $names)->validate();
    }

    /**
     * Saves the model. A new row is recorded as `catalogue.<subject>.created` with its values;
     * a changed one as `catalogue.<subject>.updated` with the changed fields before and after.
     * Nothing is recorded, and the cache is kept, when nothing changed.
     */
    public function save(Model $model, string $subject, int $staffId, ?string $reason = null): void
    {
        $creating = ! $model->exists;
        $changed = array_keys($model->getDirty());

        if (! $creating && $changed === []) {
            return;
        }

        $before = [];
        foreach ($changed as $key) {
            $before[$key] = $model->getOriginal($key);
        }

        $model->save();

        $after = [];
        foreach ($creating ? array_keys($model->getAttributes()) : $changed as $key) {
            if (! in_array($key, ['id', 'created_at', 'updated_at'], true)) {
                $after[$key] = $model->getAttribute($key);
            }
        }
        unset($before['updated_at'], $after['updated_at']);

        $this->audit->record(
            "catalogue.{$subject}.".($creating ? 'created' : 'updated'),
            $subject,
            (int) $model->getKey(),
            before: $creating ? null : self::plain($before),
            after: self::plain($after),
            reason: $reason,
            actor: Actor::staff($staffId),
        );
        CatalogueCache::bump();
    }

    /**
     * Records an action that is not a plain save (a field moved), and clears the cache.
     *
     * @param  array<string, mixed>  $after
     */
    public function record(string $action, string $subject, int $id, int $staffId, array $after = []): void
    {
        $this->audit->record($action, $subject, $id, after: $after === [] ? null : $after, actor: Actor::staff($staffId));
        CatalogueCache::bump();
    }

    /**
     * The non-empty lines, trimmed and normalised, each once.
     *
     * @param  array<array-key, mixed>  $lines
     * @return list<mixed>
     */
    public static function lines(array $lines): array
    {
        $kept = [];
        foreach ($lines as $line) {
            $text = is_string($line) ? Text::normalize($line, singleLine: true) : $line;
            if ($text !== '' && $text !== null && ! in_array($text, $kept, true)) {
                $kept[] = $text;
            }
        }

        return $kept;
    }

    /**
     * Values as JSON can hold them: enums and dates as strings.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function plain(array $values): array
    {
        return array_map(static fn ($value) => match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(DATE_ATOM),
            default => $value,
        }, $values);
    }
}
