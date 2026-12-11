<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Shared\Features\Features;
use App\Shared\I18n\Locale;
use App\Shared\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Feature flags (super administrators, `flags.manage`) and settings (administrators,
 * `settings.manage`), K-1-23, ADM-09. Both take effect at once and go into the audit log.
 */
final class PlatformController
{
    public function __construct(
        private readonly Features $features,
        private readonly Settings $settings,
        private readonly StaffAccounts $accounts,
        private readonly LocalTimes $times,
    ) {}

    public function flags(): Response
    {
        $flags = $this->features->all();
        $names = $this->accounts->names(array_values(array_filter(array_column($flags, 'updated_by'))));

        return Inertia::render('platform/Flags', [
            'flags' => array_map(fn (array $flag): array => [
                'key' => $flag['key'],
                'enabled' => $flag['enabled'],
                'default' => $flag['default'],
                'public' => $flag['public'],
                'changed_at' => $flag['updated_at'] === null ? null : $this->times->dateTime($flag['updated_at']),
                'changed_by' => $flag['updated_by'] === null ? null : ($names[$flag['updated_by']] ?? null),
                'url' => route('backoffice.flags.update', $flag['key'], false),
            ], $flags),
        ]);
    }

    public function updateFlag(Request $request, string $key): RedirectResponse
    {
        $keys = array_column($this->features->all(), 'key');
        if (! in_array($key, $keys, true)) {
            abort(404);
        }
        // A kill switch is a sensitive action: it needs a reason (12).
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $this->features->set($key, (bool) $data['enabled'], self::staffId($request), trim($data['reason']));

        return redirect()->route('backoffice.flags.index')->with('status', ['tone' => 'success', 'message' => __('backoffice::ui.platform.flag_saved')]);
    }

    public function settings(): Response
    {
        $values = [];
        foreach ($this->settings->all() as $setting) {
            if ($setting['type'] === 'trilingual') {
                foreach (Locale::codes() as $code) {
                    $values["{$setting['key']}_{$code}"] = is_array($setting['value']) ? ($setting['value'][$code] ?? '') : '';
                }
            } else {
                $values[$setting['key']] = $setting['value'];
            }
        }

        return Inertia::render('platform/Settings', [
            'settings' => array_map(static fn (array $s): array => ['key' => $s['key'], 'type' => $s['type'], 'min' => $s['min'], 'max' => $s['max'], 'default' => $s['default']], $this->settings->all()),
            'values' => (object) $values,
            'urls' => ['submit' => route('backoffice.settings.update', absolute: false)],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $input */
        $input = $request->except(['_token']);
        $this->settings->update($input, self::staffId($request));

        return redirect()->route('backoffice.settings.edit')->with('status', ['tone' => 'success', 'message' => __('backoffice::ui.platform.saved')]);
    }

    private static function staffId(Request $request): int
    {
        return CurrentStaff::of($request)->id ?? abort(403);
    }
}
