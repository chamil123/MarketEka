<?php

declare(strict_types=1);

// Errors of the Notifications module's API (K-4-13).
return [
    // A browser whose push service we do not send to, or whose keys are not a browser's.
    'push_unsupported' => 'Alerts cannot be turned on in this browser. You still get them in Notifications and by email.',
];
