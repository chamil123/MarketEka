<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Modules of the modular monolith
|--------------------------------------------------------------------------
|
| Source: docs/marketplace-research/10-technical-architecture.md §5 (modules
| and dependency graph) and 11-database-design.md (table ownership).
|
| depends_on  The only modules this module may reference. A reference may only
|             point at the other module's Contracts\ or Events\ namespace.
|             Enforced by tests/Architecture/ModuleBoundariesTest.php.
|             Edges added beyond the diagram in 10 §5.1 are marked "added".
| tables      Tables the module owns. Only its own migrations may create them,
|             and no other module may query them (10 §5.2 rule 5).
|
| Keep this file free of env() calls: it is read before configuration is cached.
*/

return [

    'Identity' => [
        'purpose' => 'Accounts, phone OTP, sessions, consent, staff accounts',
        'depends_on' => [
            'Catalogue', // added: a member's district and the market's time zone (ACC-04, K-1-13)
        ],
        'tables' => [
            'users', 'user_profiles', 'user_identities', 'user_phones', 'otp_challenges', 'sessions',
            'personal_access_tokens', 'password_reset_tokens', 'devices', 'user_verifications', 'consents',
            'roles', 'permissions', 'staff_users',
            'permission_role', 'role_staff_user', // added: the grants and role assignments (08 §10)
            'staff_sessions', // added: staff sessions kept apart from members' sessions
            'legal_documents', // added: the versioned terms and privacy notice that consents point to (K-1-13)
            'member_sessions', // added: members' signed-in devices, for the session list and alerts (K-1-14)
            'member_reply_stats', // added: how a member answers buyers, computed by Messaging every night (K-4-09)
            'blocked_numbers', // added: keyed hashes of an erased banned account's numbers (K-4-18)
        ],
    ],

    'Catalogue' => [
        'purpose' => 'Markets, locations, categories, attributes, safety notices, pages, synonyms, rule codes',
        'depends_on' => [],
        'tables' => [
            'markets', 'locations', 'categories', 'attributes', 'attribute_options', 'category_attributes',
            'safety_notices', 'pages', 'search_synonyms', 'rule_codes',
            'units', // added: unit labels in three languages (km, perches), used by attributes
            'screening_terms', // added: words from the policy pack that hold an ad for review (K-2-17)
            'chat_warnings', // added: the chat's safety warnings, their audience and trigger words (K-4-05)
            'canned_replies', // added: moderators' ready notes to sellers in three languages (K-L-04)
            'category_icons', // added: the category icon set, flat colour drawings staff choose from (K-1-09)
        ],
    ],

    'Listings' => [
        'purpose' => 'Ads, media, drafts, lifecycle, statistics',
        'depends_on' => ['Catalogue', 'Identity'],
        'tables' => [
            'listings', 'listing_media', 'listing_status_history', 'listing_price_history', 'listing_drafts',
            'listing_daily_stats', 'listing_monthly_stats',
        ],
    ],

    'Search' => [
        'purpose' => 'Indexing, queries, favourites, saved searches and alerts',
        // added: Catalogue (facets, places) and Identity (a saved search belongs to a user)
        'depends_on' => ['Listings', 'Catalogue', 'Identity'],
        // added: search_index_queue, the changed ads waiting to reach the index (K-3-02);
        // search_query_counts, daily counts of searched words for suggestions (K-3-09)
        'tables' => ['favourites', 'saved_searches', 'search_alert_deliveries', 'recently_viewed', 'search_index_queue', 'search_query_counts'],
    ],

    'Messaging' => [
        'purpose' => 'Chat, contact reveals, blocks',
        // added: Catalogue (the policy pack's chat warnings and their trigger words, K-4-05)
        'depends_on' => ['Listings', 'Identity', 'Catalogue'],
        'tables' => ['conversations', 'messages', 'contact_reveals', 'user_blocks'],
    ],

    'Trust' => [
        'purpose' => 'Risk rules, moderation, reports, appeals, sanctions, reviews, legal requests',
        // added: Identity (sanctions apply to accounts), Catalogue (rule codes, gated categories)
        'depends_on' => ['Listings', 'Messaging', 'Identity', 'Catalogue'],
        'tables' => [
            'reports', 'moderation_decisions', 'appeals', 'risk_rules', 'risk_events', 'sanctions', 'reviews',
            'legal_requests', 'legal_request_targets', // added: targets, the takedown log and the holds (K-4-20)
            'decision_checks', // added: second looks at severe removals and sampled approvals by the rules (K-2-19)
        ],
    ],

    'Business' => [
        'purpose' => 'Business accounts, shops, teams, leads, imports (R2)',
        // added: Identity (members are users), Catalogue (category focus, branches' places);
        // Messaging (K-5-04): the lead inbox listens to its messages and numbers shown. Messaging
        // does not depend on Business: it asks App\Shared\Teams\TeamAccess, which Business binds.
        'depends_on' => ['Listings', 'Identity', 'Catalogue', 'Messaging'],
        'tables' => [
            'businesses', 'business_members', 'business_branches', 'import_jobs', 'import_rows', 'api_clients',
            'business_invitations', // added: invitations to a business's team, by a hash of the number (K-5-02)
            'business_leads', // added: the lead inbox, one lead per business, ad and buyer (K-5-04)
        ],
    ],

    'Billing' => [
        'purpose' => 'Products, prices, orders, payments, invoices, ledger, promotions (R2)',
        // added: Identity (the buyer is a user); Catalogue (the market and its currency, and prices
        // per top category: a Top ad costs more for vehicles and property, 13 §4.1)
        'depends_on' => ['Listings', 'Business', 'Identity', 'Catalogue'],
        // added: credit_grants, free boosts given to a member (K-6-10); credit_wallets stays for
        // the paid wallet (R3, PAY-05); invoice_numbers, the gapless counter (K-6-05);
        // billing_reconciliations, the daily check against the gateway (K-6-04); billing_outages,
        // the times the site did not work, given back to the boosts running then (K-6-08)
        'tables' => [
            'products', 'prices', 'plans', 'subscriptions', 'orders', 'order_items', 'payments', 'refunds',
            'invoices', 'ledger_entries', 'listing_promotions', 'promo_codes', 'credit_wallets',
            'credit_grants', 'credit_transactions', 'invoice_numbers', 'billing_reconciliations', 'billing_outages',
        ],
    ],

    'Notifications' => [
        'purpose' => 'Channels, preferences, push subscriptions, outbound message log',
        // added: every module whose events it turns into notifications (10 §5.2 rule 3), and
        // Catalogue: the market's time zone for dates, and rule titles, in notices (K-2-22)
        'depends_on' => ['Identity', 'Catalogue', 'Listings', 'Search', 'Messaging', 'Trust', 'Business', 'Billing'],
        // added: notification_settings, a member's quiet hours (K-4-14)
        'tables' => ['notifications', 'notification_preferences', 'notification_settings', 'push_subscriptions', 'outbound_messages'],
    ],

    'AI' => [
        'purpose' => 'AI gateway, jobs and results (R3)',
        // added: Catalogue (attribute definitions for drafts)
        'depends_on' => ['Listings', 'Catalogue'],
        'tables' => ['ai_results', 'listing_translations', 'listing_embeddings'],
    ],

    'BackOffice' => [
        'purpose' => 'Staff screens (Laravel + Inertia + React); calls other modules through their contracts',
        // added: everything staff manage; nothing may depend on BackOffice
        'depends_on' => ['Identity', 'Catalogue', 'Listings', 'Search', 'Messaging', 'Trust', 'Business', 'Billing', 'Notifications', 'AI'],
        'tables' => [],
    ],

];
