<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Identity\Contracts\LegalDocumentKind;
use App\Modules\Identity\Contracts\LegalDocuments;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The terms of use and the privacy notice, in versions (K-1-13). Content managers draft a version,
 * change it while it is a draft, and publish it with a reason; after that it never changes.
 */
final class LegalDocumentsController
{
    public function __construct(
        private readonly LegalDocuments $documents,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['version', 'updated_at'], filterable: ['kind', 'status'], defaultSort: 'updated_at', defaultDirection: 'desc');

        return Inertia::render('legal/Index', [
            'documents' => $this->documents->table($query)->map(fn (array $row): array => [
                ...$row,
                'published_at' => $this->local($row['published_at']),
                'updated_at' => $this->local($row['updated_at']),
                'url' => route('backoffice.legal.edit', $row['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'kinds' => LegalDocumentKind::values(),
            'create' => array_map(
                static fn (LegalDocumentKind $kind): array => ['kind' => $kind->value, 'url' => route('backoffice.legal.create', $kind->value, false)],
                LegalDocumentKind::cases(),
            ),
        ]);
    }

    /** A new version, filled with the newest version's text. */
    public function create(string $kind): Response|RedirectResponse
    {
        $latest = $this->documents->latest(LegalDocumentKind::from($kind));

        // One draft at a time: open the waiting one.
        if ($latest !== null && $latest['status'] === 'draft') {
            return redirect()->route('backoffice.legal.edit', $latest['id']);
        }

        return Inertia::render('legal/Form', [
            'document' => null,
            'kind' => $kind,
            'values' => self::values($latest, withSummary: false),
            'version' => ($latest['version'] ?? 0) + 1,
            'urls' => [
                'submit' => route('backoffice.legal.store', $kind, false),
                'back' => route('backoffice.legal.index', absolute: false),
            ],
        ]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        $id = $this->documents->draft(LegalDocumentKind::from($kind), $request->only(self::fields()), self::staffId($request));

        return redirect()->route('backoffice.legal.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::legal.drafted')]);
    }

    public function edit(int $id): Response
    {
        $document = $this->documents->find($id) ?? abort(404);

        return Inertia::render('legal/Form', [
            'document' => [
                'id' => $document['id'],
                'version' => $document['version'],
                'status' => $document['status'],
                'published_at' => $this->local($document['published_at']),
                'acceptances' => trans_choice('backoffice::legal.acceptances', $document['acceptances'], ['count' => $document['acceptances']]),
            ],
            'kind' => $document['kind'],
            'values' => self::values($document, withSummary: true),
            'version' => $document['version'],
            'urls' => [
                'submit' => route('backoffice.legal.update', $id, false),
                'publish' => route('backoffice.legal.publish', $id, false),
                'back' => route('backoffice.legal.index', absolute: false),
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->documents->find($id) ?? abort(404);
        $this->documents->update($id, $request->only(self::fields()), self::staffId($request));

        return redirect()->route('backoffice.legal.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::legal.saved')]);
    }

    public function publish(Request $request, int $id): RedirectResponse
    {
        $this->documents->find($id) ?? abort(404);
        $this->documents->publish($id, self::staffId($request), (string) $request->input('reason', ''));

        return redirect()->route('backoffice.legal.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::legal.published')]);
    }

    /** @return list<string> */
    private static function fields(): array
    {
        $fields = [];
        foreach (['title', 'body', 'summary'] as $field) {
            foreach (Locale::codes() as $locale) {
                $fields[] = "{$field}_{$locale}";
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>|null  $document
     * @return array<string, string>
     */
    private static function values(?array $document, bool $withSummary): array
    {
        $values = [];
        foreach (self::fields() as $field) {
            $keep = $withSummary || ! str_starts_with($field, 'summary_');
            $values[$field] = $keep && is_string($document[$field] ?? null) ? $document[$field] : '';
        }

        return $values;
    }

    private function local(?string $iso): ?string
    {
        return $iso === null ? null : $this->times->dateTime(CarbonImmutable::parse($iso));
    }

    private static function staffId(Request $request): int
    {
        return CurrentStaff::of($request)->id ?? abort(403);
    }
}
