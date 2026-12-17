<?php

declare(strict_types=1);

// A business's team (K-5-02; 08 §10): its roles and what each may do.
return [
    'roles' => [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'agent' => 'Agent',
    ],
    'role_help' => [
        'owner' => 'Runs the business: its profile, shop page, team, plan and billing. Answers and assigns every lead, and manages all its ads.',
        'manager' => 'Sells for the business with its badge, answers and assigns every lead, and manages all its ads; no billing.',
        'agent' => 'Sells for the business with its badge, and answers the leads on their own ads and those given to them; manages their own ads.',
    ],
];
