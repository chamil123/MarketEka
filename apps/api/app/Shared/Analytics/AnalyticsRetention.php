<?php

declare(strict_types=1);

namespace App\Shared\Analytics;

use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;
use Illuminate\Support\Facades\DB;

/**
 * Product analytics events are kept 13 months (08 §14, 11 `activity_events`), then only how many
 * of each there were each day (`activity_daily`), added up before the rows go. Safe to run again:
 * a day counted in two runs is added to, never counted twice, because its rows go once counted.
 */
final readonly class AnalyticsRetention implements RetentionTask
{
    public function rules(): array
    {
        return [
            'activity_events' => static function (): int {
                $before = Retention::before('activity_events');
                $days = DB::table('activity_events')->where('occurred_at', '<', $before)
                    ->selectRaw('DATE(occurred_at) AS day, name, COUNT(*) AS events')
                    ->groupByRaw('DATE(occurred_at), name')->get();

                foreach ($days as $day) {
                    $key = ['day' => (string) $day->day, 'name' => (string) $day->name];
                    $existing = DB::table('activity_daily')->where($key)->value('events');
                    if ($existing === null) {
                        DB::table('activity_daily')->insert([...$key, 'events' => (int) $day->events]);
                    } else {
                        DB::table('activity_daily')->where($key)->update(['events' => (int) $existing + (int) $day->events]);
                    }
                }

                return Retention::delete(DB::table('activity_events')->where('occurred_at', '<', $before));
            },
        ];
    }
}
