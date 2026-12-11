<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Contracts\LegalDocuments;
use App\Modules\Identity\Models\Consent;
use App\Modules\Identity\Models\LegalDocument;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The terms of use and the privacy notice, in versions (K-1-13). One draft per document at a time;
 * a draft starts from the newest version's text; publishing is final and needs a reason, and a
 * version after the first must say what changed, in all three languages, because members read
 * that summary when they are asked to accept again.
 */
final class EloquentLegalDocuments implements LegalDocuments
{
    private const array TEXT_FIELDS = ['title', 'body', 'summary'];

    public function __construct(private readonly AuditLog $audit) {}

    public function table(TableQuery $query): TableResult
    {
        $documents = LegalDocument::query();
        $query->applySearch($documents, ['title_en', 'title_si', 'title_ta']);
        if (($kind = LegalDocumentKind::tryFrom((string) $query->filter('kind'))) !== null) {
            $documents->where('kind', $kind->value);
        }
        if (in_array($status = $query->filter('status'), ['draft', 'published'], true)) {
            $documents->where('status', $status);
        }
        $query->applySort($documents, ['version' => 'version', 'updated_at' => 'updated_at']);

        return $query->paginate($documents, static fn (LegalDocument $d): array => [
            'id' => $d->id,
            'kind' => $d->kind->value,
            'version' => $d->version,
            'status' => $d->status,
            'title_en' => $d->title_en,
            'published_at' => $d->published_at?->toIso8601ZuluString(),
            'updated_at' => $d->updated_at?->toIso8601ZuluString(),
        ]);
    }

    public function find(int $id): ?array
    {
        $d = LegalDocument::query()->find($id);
        if ($d === null) {
            return null;
        }

        return [
            'id' => $d->id,
            'kind' => $d->kind->value,
            'version' => $d->version,
            'status' => $d->status,
            'title_en' => $d->title_en,
            'title_si' => $d->title_si,
            'title_ta' => $d->title_ta,
            'body_en' => $d->body_en,
            'body_si' => $d->body_si,
            'body_ta' => $d->body_ta,
            'summary_en' => $d->summary_en,
            'summary_si' => $d->summary_si,
            'summary_ta' => $d->summary_ta,
            'published_at' => $d->published_at?->toIso8601ZuluString(),
            'updated_at' => $d->updated_at?->toIso8601ZuluString(),
            'acceptances' => Consent::query()->where('document_id', $d->id)->where('granted', true)->count(),
        ];
    }

    public function latest(LegalDocumentKind $kind): ?array
    {
        $id = LegalDocument::query()->where('kind', $kind->value)->orderByDesc('version')->value('id');

        return $id === null ? null : $this->find((int) $id);
    }

    public function draft(LegalDocumentKind $kind, array $input, int $staffId): int
    {
        if (LegalDocument::query()->where('kind', $kind->value)->where('status', 'draft')->exists()) {
            throw ValidationException::withMessages(['kind' => __('identity::legal.draft_exists')]);
        }

        $latest = LegalDocument::query()->where('kind', $kind->value)->orderByDesc('version')->first();
        $start = [];
        foreach (self::fieldNames() as $field) {
            // A new version starts from the last one's text; its summary of changes starts empty.
            $start[$field] = $latest === null || str_starts_with($field, 'summary_') ? null : $latest->getAttribute($field);
        }
        $data = $this->validate([...$start, ...array_filter($input, static fn (mixed $v): bool => $v !== null)]);

        $document = LegalDocument::query()->create([
            ...$data,
            'kind' => $kind,
            'version' => ($latest->version ?? 0) + 1,
            'status' => 'draft',
            'created_by' => $staffId,
            'updated_by' => $staffId,
        ]);
        $this->audit->record('identity.legal.drafted', 'legal_document', $document->id, after: ['kind' => $kind->value, 'version' => $document->version], actor: Actor::staff($staffId));

        return $document->id;
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $document = LegalDocument::query()->findOrFail($id);
        if ($document->status === 'published') {
            throw ValidationException::withMessages(['status' => __('identity::legal.already_published')]);
        }

        $document->fill([...$this->validate($input), 'updated_by' => $staffId]);
        $changed = array_values(array_diff(array_keys($document->getDirty()), ['updated_by']));
        if ($changed === []) {
            return;
        }
        $document->save();
        // The audit keeps which texts changed; the texts themselves are in the version.
        $this->audit->record('identity.legal.updated', 'legal_document', $document->id, after: ['kind' => $document->kind->value, 'version' => $document->version, 'changed' => $changed], actor: Actor::staff($staffId));
    }

    public function publish(int $id, int $staffId, string $reason): void
    {
        $document = LegalDocument::query()->findOrFail($id);
        if ($document->status === 'published') {
            throw ValidationException::withMessages(['status' => __('identity::legal.already_published')]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('validation.required', ['attribute' => __('identity::legal.fields.reason')])]);
        }
        if ($document->version > 1) {
            $missing = [];
            foreach (Locale::cases() as $locale) {
                if ($document->text('summary', $locale) === null) {
                    $missing["summary_{$locale->value}"] = __('identity::legal.summary_required');
                }
            }
            if ($missing !== []) {
                throw ValidationException::withMessages($missing);
            }
        }

        $document->forceFill(['status' => 'published', 'published_at' => now(), 'published_by' => $staffId, 'updated_by' => $staffId])->save();
        $this->audit->record('identity.legal.published', 'legal_document', $document->id, after: ['kind' => $document->kind->value, 'version' => $document->version], reason: $reason, actor: Actor::staff($staffId));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     *
     * @throws ValidationException
     */
    private function validate(array $input): array
    {
        $rules = [];
        foreach (Locale::cases() as $locale) {
            $rules["title_{$locale->value}"] = ['required', 'string', 'max:160'];
            $rules["body_{$locale->value}"] = ['required', 'string', 'max:100000'];
            $rules["summary_{$locale->value}"] = ['nullable', 'string', 'max:1000'];
        }

        $input = array_intersect_key($input, $rules);
        foreach ($input as $field => $value) {
            if (is_string($value)) {
                $input[$field] = Text::normalize($value, singleLine: str_starts_with($field, 'title_'));
            }
        }

        /** @var array<string, string> $names */
        $names = (array) trans('identity::legal.fields');
        /** @var array<string, string|null> $valid */
        $valid = Validator::make($input, $rules, [], $names)->validate();

        return array_map(static fn (?string $v): ?string => $v === '' ? null : $v, $valid);
    }

    /** @return list<string> */
    private static function fieldNames(): array
    {
        $names = [];
        foreach (self::TEXT_FIELDS as $field) {
            foreach (Locale::cases() as $locale) {
                $names[] = "{$field}_{$locale->value}";
            }
        }

        return $names;
    }
}
