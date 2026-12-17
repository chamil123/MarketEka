<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * What a staff member may do in the back office. Permissions are explicit grants, held by roles
 * (08 §10) and checked on the server; each is also a Gate ability with the same name, so routes
 * use `can:audit.view`. No role bypasses the checks and none bypasses the audit log.
 *
 * Grants per role are rows in `permission_role`, inserted by the staff migration and checked
 * against 08 §10 by tests/Feature/Identity/StaffRolesTest.php. R2 adds payments and refunds.
 */
enum StaffPermission: string
{
    // Moderation
    case AdsView = 'ads.view';
    case AdsModerate = 'ads.moderate';
    case ReportsHandle = 'reports.handle';

    // Members
    case UsersView = 'users.view';
    case UsersSanction = 'users.sanction';          // warn and suspend
    case UsersBan = 'users.ban';
    case UsersSessionsReset = 'users.sessions_reset';
    case BusinessesVerify = 'businesses.verify';     // a business's papers and its badge (K-5-01)

    // Billing (K-6-01, K-6-02)
    case BillingPrices = 'billing.prices';           // publish and withdraw prices (BR9)
    case BillingGrant = 'billing.grant';             // give an ad a boost free, with a reason
    case BillingOrders = 'billing.orders';           // see orders
    case BillingPromos = 'billing.promos';           // publish and stop promo codes (K-6-10)
    case BillingRefunds = 'billing.refunds';         // approve or reject a refund another staff member asked for (K-6-11)
    case BillingPayments = 'billing.payments';       // record a bank transfer that reached our account (K-6-13)

    // Content
    case CatalogueManage = 'catalogue.manage';      // categories, attributes, options
    case LocationsManage = 'locations.manage';
    case ContentManage = 'content.manage';          // safety notices, pages, search synonyms

    // Administration
    case StaffManage = 'staff.manage';
    case SettingsManage = 'settings.manage';
    case HealthView = 'health.view';                  // the marketplace health dashboard (K-4-22)

    // Super administration
    case FlagsManage = 'flags.manage';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';
    case DataRequestsHandle = 'data_requests.handle';
    case LegalHandle = 'legal.handle';                // requests from authorities, takedowns, legal holds (K-4-20)

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $p): string => $p->value, self::cases());
    }
}
