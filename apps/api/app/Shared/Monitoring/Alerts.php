<?php

declare(strict_types=1);

namespace App\Shared\Monitoring;

use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Tells the people on call that something needs them now (K-1-05): a critical log line every time,
 * and an email to config('monitoring.emails') at most once in `repeat_minutes` per kind of alert,
 * through the Notifier like every message. In English: the people on call read the logs in English [A].
 */
final class Alerts
{
    public function __construct(private readonly Notifier $notifier) {}

    /**
     * @param  string  $key  the kind of alert, such as backup_failed: one email per kind and period
     * @param  array<string, scalar|null>  $context  for the log only
     * @return bool whether the people on call were emailed this time
     */
    public function raise(string $key, string $summary, array $context = []): bool
    {
        Log::critical($summary, ['alert' => $key, ...$context]);

        $emails = (array) config('monitoring.emails', []);
        $minutes = max(1, (int) config('monitoring.repeat_minutes', 60));
        if ($emails === [] || ! Cache::add("monitoring:alert:{$key}", true, $minutes * 60)) {
            return false;
        }

        foreach ($emails as $email) {
            $this->notifier->send(new OutboundMessage(Channel::Email, (string) $email, 'ops_alert', [
                'summary' => $summary,
                'key' => $key,
                'minutes' => $minutes,
                'time' => now()->setTimezone('Asia/Colombo')->format('Y-m-d H:i').' (Asia/Colombo)',
            ], Locale::English));
        }

        return true;
    }
}
