<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\CannedReplyEditor;
use App\Modules\Catalogue\Models\CannedReply;
use App\Modules\Catalogue\Models\RuleCode;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type CannedReplyData from CannedReplyEditor
 */
final class EloquentCannedReplyEditor implements CannedReplyEditor
{
    private const string KEY = '/^[a-z][a-z0-9_]{1,39}$/';

    public function __construct(private readonly CatalogueChanges $changes) {}

    public function table(TableQuery $query): TableResult
    {
        $replies = CannedReply::query();
        $query->applySearch($replies, ['key', 'text_en', 'text_si', 'text_ta']);

        $rule = $query->filter('rule');
        if ($rule === 'any') {
            $replies->whereNull('rule_code');
        } elseif (is_string($rule) && preg_match('/^[A-Z]\d{2}$/', $rule) === 1) {
            $replies->where('rule_code', $rule);
        }
        if (in_array($status = $query->filter('status'), ['active', 'retired'], true)) {
            $replies->where('status', $status);
        }
        $query->applySort($replies, ['position' => 'position', 'updated' => 'updated_at']);

        return $query->paginate($replies, self::data(...));
    }

    public function find(int $id): ?array
    {
        $reply = CannedReply::query()->find($id);

        return $reply === null ? null : self::data($reply);
    }

    public function create(array $input, int $staffId): int
    {
        $input['key'] = strtolower(trim(is_string($input['key'] ?? null) ? $input['key'] : ''));
        $key = $this->changes->validate($input, [
            'key' => ['required', 'string', 'regex:'.self::KEY, Rule::unique('canned_replies', 'key')],
        ])['key'];

        $reply = new CannedReply(['key' => (string) $key, 'status' => 'active', ...$this->texts($input)]);
        $this->changes->save($reply, 'canned_reply', $staffId);

        return $reply->id;
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $reply = CannedReply::query()->findOrFail($id);
        $status = $this->changes->validate($input, ['status' => ['required', Rule::in(['active', 'retired'])]])['status'];
        $reply->fill([...$this->texts($input), 'status' => $status]);
        $this->changes->save($reply, 'canned_reply', $staffId);
    }

    /**
     * The sentence in each language, on one line, 10 to 500 characters (a note to the seller's
     * bounds), the rule it goes with, and its order.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function texts(array $input): array
    {
        $input['rule_code'] = is_string($input['rule_code'] ?? null) && trim($input['rule_code']) !== '' ? strtoupper(trim($input['rule_code'])) : null;
        $rules = [
            'position' => ['required', 'integer', 'min:0', 'max:999'],
            // An ad's rule: account rules have no note to a seller.
            'rule_code' => ['nullable', Rule::in(RuleCode::query()->where('decision', '!=', 'account')->pluck('code')->all())],
        ];
        foreach (Locale::codes() as $code) {
            $name = "text_{$code}";
            $input[$name] = Text::normalize(is_string($input[$name] ?? null) ? $input[$name] : '', singleLine: true);
            $rules[$name] = ['required', 'string', 'min:10', 'max:500'];
        }

        $data = $this->changes->validate($input, $rules);
        $data['position'] = (int) $data['position'];
        $data['rule_code'] = $data['rule_code'] ?? null;

        return $data;
    }

    /** @return CannedReplyData */
    private static function data(CannedReply $reply): array
    {
        return [
            'id' => $reply->id,
            'key' => $reply->key,
            'rule_code' => $reply->rule_code,
            'text_en' => $reply->text_en,
            'text_si' => $reply->text_si,
            'text_ta' => $reply->text_ta,
            'position' => $reply->position,
            'status' => $reply->status,
            'updated_at' => $reply->updated_at?->toIso8601ZuluString(),
        ];
    }
}
