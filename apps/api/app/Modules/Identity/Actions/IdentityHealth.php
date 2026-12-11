<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Models\User;
use App\Shared\Health\Health;
use App\Shared\Health\HealthFigures;
use App\Shared\Retention\Retention;
use Carbon\CarbonImmutable;

/**
 * Members' figures for the health dashboard (K-4-22, ADM-08): new accounts, and how sign-in codes
 * fare: sent, used, and by which channel. Codes are kept 30 days (config/retention.php), so a
 * period reaching further back has no code figures.
 */
final class IdentityHealth implements HealthFigures
{
    public function over(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $figures = [
            'members.joined' => User::query()->where('created_at', '>=', $from)->where('created_at', '<', $to)->count(),
        ];

        // A day's grace: the nightly job deletes codes a little after their 30 days.
        if ($from < Retention::before('otp_challenges')->subDay()) {
            return [...$figures, 'codes.sent' => null, 'codes.not_sent' => null, 'codes.used' => null, 'codes.used_share' => null, 'codes.whatsapp_share' => null];
        }

        $codes = OtpChallenge::query()->where('purpose', OneTimeCodes::SIGN_IN)
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->selectRaw('channel, COUNT(*) AS sent, SUM(CASE WHEN consumed_at IS NULL THEN 0 ELSE 1 END) AS used')
            ->groupBy('channel')->get();
        $sent = 0;
        $used = 0;
        $notSent = 0;
        $whatsapp = 0;
        foreach ($codes as $row) {
            $channel = $row->getAttribute('channel');
            $count = (int) $row->getAttribute('sent');
            if ($channel === null) {
                // No channel delivered it (otp_not_sent).
                $notSent += $count;

                continue;
            }
            $sent += $count;
            $used += (int) $row->getAttribute('used');
            if ($channel === 'whatsapp') {
                $whatsapp += $count;
            }
        }

        return [
            ...$figures,
            'codes.sent' => $sent,
            'codes.not_sent' => $notSent,
            'codes.used' => $used,
            // Codes delivered that were typed in: the sign-in success the dashboard watches.
            'codes.used_share' => Health::share($used, $sent),
            'codes.whatsapp_share' => Health::share($whatsapp, $sent),
        ];
    }

    public function now(): array
    {
        return [];
    }
}
