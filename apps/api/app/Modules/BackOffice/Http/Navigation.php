<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffPermission;

/**
 * The back office's menu. A screen appears only for staff who hold its permission; the route
 * checks the same permission on the server. Labels are `ui.nav.<key>` translations.
 * Screens are added here as their backlog items arrive (moderation, categories, places...).
 */
final class Navigation
{
    /** @var array<string, list<array{key: string, route: string, permission: StaffPermission|null}>> */
    private const array GROUPS = [
        'overview' => [
            ['key' => 'home', 'route' => 'backoffice.home', 'permission' => null],
            ['key' => 'health', 'route' => 'backoffice.health', 'permission' => StaffPermission::HealthView],
            ['key' => 'transparency', 'route' => 'backoffice.transparency', 'permission' => StaffPermission::HealthView],
        ],
        'moderation' => [
            ['key' => 'moderation_queue', 'route' => 'backoffice.moderation.index', 'permission' => StaffPermission::AdsView],
            ['key' => 'moderation_appeals', 'route' => 'backoffice.moderation.appeals.index', 'permission' => StaffPermission::AdsView],
            ['key' => 'moderation_checks', 'route' => 'backoffice.moderation.checks.index', 'permission' => StaffPermission::AdsView],
            ['key' => 'moderation_reports', 'route' => 'backoffice.moderation.reports.index', 'permission' => StaffPermission::ReportsHandle],
            ['key' => 'moderation_reviews', 'route' => 'backoffice.moderation.reviews.index', 'permission' => StaffPermission::ReportsHandle],
        ],
        'people' => [
            ['key' => 'members', 'route' => 'backoffice.members.index', 'permission' => StaffPermission::UsersView],
            ['key' => 'businesses', 'route' => 'backoffice.businesses.index', 'permission' => StaffPermission::BusinessesVerify],
            ['key' => 'identity_checks', 'route' => 'backoffice.identity_checks.index', 'permission' => StaffPermission::BusinessesVerify],
            ['key' => 'data_requests', 'route' => 'backoffice.data_requests.index', 'permission' => StaffPermission::DataRequestsHandle],
            ['key' => 'legal_requests', 'route' => 'backoffice.legal_requests.index', 'permission' => StaffPermission::LegalHandle],
        ],
        'billing' => [
            ['key' => 'orders', 'route' => 'backoffice.billing.orders', 'permission' => StaffPermission::BillingOrders],
            ['key' => 'refunds', 'route' => 'backoffice.billing.refunds', 'permission' => StaffPermission::BillingOrders],
            ['key' => 'outages', 'route' => 'backoffice.billing.outages', 'permission' => StaffPermission::BillingOrders],
            ['key' => 'revenue', 'route' => 'backoffice.billing.revenue', 'permission' => StaffPermission::BillingPrices],
            ['key' => 'prices', 'route' => 'backoffice.billing.prices', 'permission' => StaffPermission::BillingPrices],
            ['key' => 'promos', 'route' => 'backoffice.billing.promos', 'permission' => StaffPermission::BillingPromos],
        ],
        'catalogue' => [
            ['key' => 'categories', 'route' => 'backoffice.categories.index', 'permission' => StaffPermission::CatalogueManage],
            ['key' => 'attributes', 'route' => 'backoffice.attributes.index', 'permission' => StaffPermission::CatalogueManage],
            ['key' => 'places', 'route' => 'backoffice.places.index', 'permission' => StaffPermission::LocationsManage],
            ['key' => 'synonyms', 'route' => 'backoffice.synonyms.index', 'permission' => StaffPermission::CatalogueManage],
        ],
        'content' => [
            ['key' => 'legal', 'route' => 'backoffice.legal.index', 'permission' => StaffPermission::ContentManage],
            ['key' => 'pages', 'route' => 'backoffice.pages.index', 'permission' => StaffPermission::ContentManage],
            ['key' => 'safety_notices', 'route' => 'backoffice.safety_notices.index', 'permission' => StaffPermission::ContentManage],
            ['key' => 'rule_texts', 'route' => 'backoffice.rule_texts.index', 'permission' => StaffPermission::ContentManage],
            ['key' => 'canned_replies', 'route' => 'backoffice.canned_replies.index', 'permission' => StaffPermission::ContentManage],
        ],
        'administration' => [
            ['key' => 'accounts', 'route' => 'backoffice.accounts.index', 'permission' => StaffPermission::StaffManage],
            ['key' => 'settings', 'route' => 'backoffice.settings.edit', 'permission' => StaffPermission::SettingsManage],
            ['key' => 'flags', 'route' => 'backoffice.flags.index', 'permission' => StaffPermission::FlagsManage],
            ['key' => 'audit', 'route' => 'backoffice.audit.index', 'permission' => StaffPermission::AuditView],
            ['key' => 'retention', 'route' => 'backoffice.retention.index', 'permission' => StaffPermission::AuditView],
        ],
    ];

    /**
     * @return list<array{key: string, items: list<array{key: string, href: string}>}>
     */
    public static function for(StaffMember $staff): array
    {
        $groups = [];
        foreach (self::GROUPS as $group => $items) {
            $visible = [];
            foreach ($items as $item) {
                if ($item['permission'] === null || $staff->can($item['permission'])) {
                    $visible[] = ['key' => $item['key'], 'href' => route($item['route'], absolute: false)];
                }
            }
            if ($visible !== []) {
                $groups[] = ['key' => $group, 'items' => $visible];
            }
        }

        return $groups;
    }
}
