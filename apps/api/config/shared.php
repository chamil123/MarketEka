<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tables outside the modules
|--------------------------------------------------------------------------
|
| shared     Owned by the shared kernel (app/Shared): 11-database-design.md §13.
| framework  Created by Laravel itself (cache, queues, migrations).
|
| Every table any migration creates must appear here or in config/modules.php.
*/

return [

    'tables' => [
        // activity_daily: product analytics' daily counts, kept once the events are gone (K-4-25)
        'shared' => ['audit_logs', 'activity_events', 'activity_daily', 'data_requests', 'feature_flags', 'settings'],
        'framework' => ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'],
    ],

];
