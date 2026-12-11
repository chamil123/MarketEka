# Back office

Staff screens: Laravel + Inertia 3 + React 19 + Tailwind 4 (`10-technical-architecture.md` §14). The module is `app/Modules/BackOffice`; the React code is in `resources/js`. In production it runs on its own subdomain (`STAFF_DOMAIN`), under `/staff` (`STAFF_PATH`).

## Staff accounts and sign-in (Identity)

- Staff are `staff_users`, not members. They sign in on the `staff` guard with a password (Argon2id) and then a TOTP code. Both steps are mandatory (12). The first sign-in sets the authenticator app up.
- Roles hold explicit grants (`permission_role`), inserted by the staff migration. `tests/Feature/Identity/StaffRolesTest.php` checks them against `08` §10. A new permission needs three things:
  - a `StaffPermission` case;
  - a migration that grants it;
  - the test's table updated.
- Every permission is a Gate ability with the same name. Protect every route with `can:<permission>`, and check again in the action when the rule depends on the record.
- Sessions are kept apart from members' sessions:
  - their own store and table (`staff_sessions`);
  - their own cookies (`marketeka_staff`, `marketeka_staff_xsrf`, path `/staff`, SameSite=Strict);
  - signed out after 30 minutes without a request.

  `Identity\Auth\ScopedSessionManager` makes the staff store "the session" during a back-office request, so `session()`, redirects with errors and Inertia's flash all use it.
- The first super administrator is made on the server: `php artisan staff:create you@marketeka.com --name="…" --role=super_administrator`. Never send a password or a code by chat or SMS (BR11).

## Adding a screen

1. Add the route in `app/Modules/BackOffice/routes/staff.php`, inside `auth:staff`, behind `can:<permission>`. Name it `backoffice.<area>.<action>`.
2. Write a controller in `BackOffice/Http/Controllers`. Get data only through other modules' `Contracts\` (`StaffAccounts`, later `Moderation`, `CatalogueEditor`…); BackOffice owns no tables and queries none.
   - A list takes a `App\Shared\Table\TableQuery::fromRequest($request, sortable: [...], filterable: [...])`. It hands that to the module, which applies it with `applySearch`, `applySort` and `paginate`, and returns a `TableResult`.
   - Format times on the server with `BackOffice\Http\LocalTimes` (the market's time zone, the page's language).
   - Pass every URL the page needs as a prop (`route('…', absolute: false)`); the path prefix is configurable.
3. Add the page in `resources/js/pages/<area>/<Name>.tsx`, built from the kit:
   - `kit/DataTable` (search, filters, sort, numbered pages; its state is the URL). Give `rowHref` when each row has its own page: it adds the Actions column with an "Open" eye. A status is a `kit/Badge` with `statusTone(status)`, never colour alone;
   - `kit/FormBuilder` (fields, Laravel's errors; `tiles` is one choice from a grid of pictures, such as a category's icon);
   - `kit/ConfirmDialog` (with `requireReason` for sensitive actions).
4. Add the menu entry in `BackOffice/Http/Navigation.php` with the same permission, and its icon and colour in `resources/js/lib/navIcons.ts` (icons are `kit/Icon`, drawn in the kit: add a shape there rather than an icon library). The home page shows a card for every entry the staff member may open.
   - The shell's own links are the shared prop `shell_urls`; a page passes its links as `urls`. Never share a prop under a name a page also uses: the page's would replace it (this once left Sign out without an address on edit screens).
5. Put every string in `app/Modules/BackOffice/lang/{en,si,ta}/ui.php`, and use it as `t('ui.…')`. Never write English in a component.

## Catalogue editors

Places (`locations.manage`), categories and their form fields, and fields (attributes) with their options (`catalogue.manage`). They live in `BackOffice/Http/Controllers/Catalogue` and call the Catalogue contracts `PlaceEditor`, `CategoryEditor` and `AttributeEditor`.

- **Fixed once made**, because ads, links and search use them: slugs and keys, a place's level and parent, a category's parent, an attribute's type and what it depends on, an option's value. Labels, help, order, rules and status can change.
- **New categories start hidden** with their parent's rules, and can copy another category's fields. Staff make a category active once its form is right.
- Validation messages name fields with the Catalogue module's own names (`catalogue::fields`). Pages use the same names as labels (`t.fields`, `fieldLabel()` in `lib/catalogue.ts`), so a form and its errors agree.
- Every save is audited (`catalogue.<subject>.created|updated`, with only the changed fields) and calls `CatalogueCache::bump()`, so the public API shows the change at once.
- The category page previews the saved posting form (K-1-22, `components/FormPreview.tsx`), in any language and for each ad type. Each change is checked through `backoffice.categories.preview`, which uses `AttributeRules::check()`, the same engine as the API. The preview draws; it never decides validity itself.

## Moderation

The queue and console (`/staff/moderation`, K-2-19, K-2-20) read ads through Listings' `ListingReview` and decide through Trust's `Moderation`, which calls Listings' `ListingLifecycle`.
- **Queues (K-2-17):** Trust's risk rules put each ad sent for review in a queue (`listings.review_queue`): high risk, new sellers, the rest. The list works them in that order, oldest first in each; an ad the rules have not read yet counts as high risk. The console shows what the rules found through Trust's `RiskSignals`, as sentences built on the server in the staff member's language. The rules only hold an ad; a person decides.
- **Decisions (K-2-19)** go through Trust's `Moderation` (`approve`, `returnToSeller`, `remove`, each with an optional internal note), which records them and calls `ListingLifecycle`. Never call `ListingLifecycle` from a screen to decide: the decision would not be recorded.
- **Appeals and second looks** (`/staff/moderation/appeals`, `/staff/moderation/checks`) use Trust's `Appeals` and `DecisionChecks`. Whoever made a decision never decides its appeal or check: the contract refuses it, and the screen says so instead of offering the buttons. `DecisionSummary` shows a decision the same way on both.
- **Permissions:** seeing needs `ads.view`; deciding needs `ads.moderate`.
- **Returns and removals** name a rule from Catalogue's `RuleCodes`. A return takes a rule the seller can fix (`returns()`); a removal, one for what cannot be published or for the account (`removes()`).
- **The note** is for the seller, a full sentence. Listings checks both the rule and the note.
- **After a decision** the console opens the next ad waiting. An ad already decided by someone else is not decided again.
- Private fields (chassis number, IMEI) never reach the console.

## Members (K-2-21)

The member screens (`/staff/members`) read members through Identity's `MemberDirectory` and act through Trust's `Sanctions` (warn, suspend, ban, lift) and Identity's `MemberStanding` (sign out everywhere). Permissions are 08 §10's: `users.view` to look, `users.sanction` to warn and suspend, `users.ban` to ban and to lift a ban, `users.sessions_reset` to sign out. Opening a member is audited. Never change a member's status directly: Trust's sanctions decide it, and Identity and Listings follow.

## Reports (K-4-08)

The reports queue (`/staff/moderation/reports`) reads and decides through Trust's `ReportDesk`. Everything needs `reports.handle`, because a report shows members' private messages; "Remove the ad" also needs `ads.moderate`.
- One row is one case: the open reports on one conversation or ad about one member. A decision closes them all, and each reporter is told whether action was taken, never what.
- The conversation comes from Messaging's `Conversations::transcript` (the latest `ReportDesk::TRANSCRIPT` messages), never from its tables. Opening a report is audited (`trust.report.viewed`).
- Act on the member through their page (Sanctions), then record "Action taken" with the rule. A reported ad is removed through the desk, which uses Moderation: never remove it another way, or the decision, its strike and the appeal are lost.

## Rules the screens keep

- **No edit controls for a seller's ad**: no title, description, price, photos or phone (BR6, FR-T3). Staff approve, return with a rule code, or remove with a rule code. `ShellTest` fails if a back-office route uses PUT, PATCH or DELETE; when an edit screen for staff-owned data is needed (categories, places), it posts to a named action route.
- **Every staff action is audited**:
  - call `App\Shared\Audit\AuditLog::record('module.subject.verb', $subjectType, $subjectId, before:, after:, reason:, actor: Actor::staff($id))`;
  - add the action's label to `BackOffice/lang/{en,si,ta}/audit.php` (`AuditLogTest` checks every `record()` call has one);
  - put only the changed fields in `before` and `after`, never secrets.
- **Sensitive actions need a reason**: ban, refund, role change, data export, suspension (12). Validate it on the server (`required|min:10`), pass it to `record()`, and ask for it with `ConfirmDialog requireReason`.
- **A second person** approves refunds and role changes (12). Build those as a request plus an approval by another staff member, never as one click.
- Never link to or reveal a member's private data without a permission check. Opening a member's profile without a decision is a pattern the weekly audit review looks for (12).

## Audit log

- `audit_logs` is append-only:
  - `AuditEntry` and its query builder refuse updates and deletes;
  - in production, `DB_AUDIT_CONNECTION=audit` uses a database user with only `INSERT` and `SELECT` on the table (see `.env.example`).
- On MySQL it is partitioned by month. `audit:partitions` (scheduled monthly) keeps three months ready. Filter by date (`from`, `to`) so queries read only the months they need.

## Tests

- Helpers in `tests/Pest.php`:
  - `staffMember(StaffRole ...)` makes an account with TOTP set up;
  - `signInAsStaff($staff)` signs it in;
  - `totpNow()` gives the current code.
- Assert pages with `assertInertia(fn (AssertableInertia $page) => $page->component('area/Name')->where(...))`. Validation errors and flashed messages are in the next page's props (`errors.*`, `flash.status`).
- Front end: `npm run check` in `apps/api` (TypeScript, Vitest for `resources/js/lib`, and a production build).
