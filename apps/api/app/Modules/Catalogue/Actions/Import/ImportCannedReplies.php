<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Models\CannedReply;
use RuntimeException;

/**
 * Loads moderators' canned replies from data/policy/out/policy.json (K-L-04). Idempotent: a reply
 * is matched by its key; one that left the pack is retired, never deleted.
 */
final class ImportCannedReplies
{
    public function __invoke(string $policyJson): ImportResult
    {
        $policy = json_decode((string) file_get_contents($policyJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($policy) || ! isset($policy['canned_replies']) || ! is_array($policy['canned_replies'])) {
            throw new RuntimeException("{$policyJson} has no canned_replies");
        }

        $result = new ImportResult('canned_replies');
        /** @var array<string, CannedReply> $existing */
        $existing = CannedReply::query()->get()->keyBy('key')->all();
        $seen = [];

        foreach (array_values($policy['canned_replies']) as $position => $row) {
            $row = (array) $row;
            $key = (string) $row['key'];
            $reply = $existing[$key] ?? new CannedReply(['key' => $key]);
            $rule = trim((string) ($row['rule_code'] ?? ''));
            $reply->fill([
                'rule_code' => $rule === '' ? null : $rule,
                'text_en' => (string) $row['text_en'],
                'text_si' => (string) $row['text_si'],
                'text_ta' => (string) $row['text_ta'],
                'position' => $position,
                'status' => 'active',
            ]);

            $wasCreated = ! $reply->exists;
            $wasChanged = $reply->isDirty();
            $reply->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$key] = true;
        }

        foreach ($existing as $key => $reply) {
            if (! isset($seen[$key]) && $reply->status !== 'retired') {
                $reply->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }
}
