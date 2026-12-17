# API v1

One versioned REST API (`/api/v1`) serves the Next.js site and, later, the mobile apps (`10-technical-architecture.md` §13). The back office calls the same module actions through Inertia; it does not use this API.

## Routes

- Module endpoints go in `app/Modules/<Module>/routes/api.php`. The module's provider serves them under `/api/v1` with the `api` middleware and names them `api.v1.*`. Endpoints that belong to no module go in `routes/api.php`.
- Name every route, for example `api.v1.identity.me`. Scramble turns the name into the OpenAPI operation id.
- Signed-in endpoints use `auth:sanctum` then `member-session` (K-1-14: it keeps the member's device list and refuses a device signed out elsewhere). The website uses Sanctum cookie sessions; the apps use bearer tokens on the same routes (K-4-24). Never build a member route that needs a cookie, the session or the website's Origin: an app has none of them. A new member journey gets a step in `tests/Feature/Api/AppClientTest.php`, which calls with a token only. App devices register for alerts with `PUT /me/push/app` (a Firebase token, `push_subscriptions.kind` app); web push never sends to them. Mark public endpoints with `@unauthenticated` in the controller's PHPDoc.
- Sensitive changes (phone number, account deletion) add `recently-verified`: the member confirms it is them with a fresh code first (`POST /me/verify-again`).
- Inject services in the controller's constructor, not in the action's parameters: Scramble can read a class parameter as part of the request body.
- A seller changes an ad through a draft with `listing_id` (K-2-14): the same wizard endpoints, then `POST /posting/drafts/{id}/submit` applies it. Never add an endpoint that edits an ad's content directly.
- URLs the API hands out for files (photo uploads and links, K-2-03) are signed routes (`signed:relative`), built on `APP_URL`, and drop `EnsureFrontendRequestsAreStateful`: they are used without cookies, so they must neither need a CSRF token nor start a session. Clients use them as given; on R2 they are the storage's own URLs.

## Responses

- Return API Resources, wrapped in `data`, and **cast every value** (`(int)`, `(string)`, enums). Without casts, Scramble reads types from the database, and `openapi.json` then differs between machines.
- Use `App\Shared\I18n\Locale` and other enums for closed sets; they appear as enums in the TypeScript types.
- PHPDoc summaries and comments above array keys become the API documentation, so write them for the reader.
- Prices are whole rupees (`int`). Times are ISO 8601 in UTC (`toIso8601ZuluString()`).
- Never rely on the order of keys in a JSON object: MySQL reorders the keys of JSON columns. Compare with `toEqual`, not `toBe`, in tests of objects read from JSON columns.
- Reference data (categories, forms, places) is cached with `CatalogueCache::remember()`. Anything that changes it must call `CatalogueCache::bump()`.
- The cache restores only the classes in `config/cache.php` `serializable_classes`. Cache plain arrays, or add the class there; otherwise the value comes back as `__PHP_Incomplete_Class` on the database and Redis stores (tests use the array store, which hides it).
- Laravel keeps a controller on its route, so its services can outlive a request (always under Octane). Keep no request data in them; read the catalogue through Catalogue's contracts, which follow its version.
- **Writes a client may repeat** on a weak signal (a chat message, K-4-02) take a `client_key` from the device, unique per sender in the database. The same key again answers what was stored the first time (200, not 201), counts against no limit and announces nothing.
- **Live events** (Reverb, K-4-01) say only what changed: an id and a word (`conversation.changed`: `{conversation, what}`). Never broadcast text, names or anything the API would check before showing; the client asks the API for it. Broadcast on private channels only, after commit (`ShouldDispatchAfterCommit`), and authorise them through `POST /api/v1/broadcasting/auth` (Messaging's `BroadcastAuthController`, with the member session). Client events stay refused (`REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=none`).

## Errors

- Never build error JSON by hand. Throw, and `App\Shared\Http\ApiErrors` renders this shape:

  ```json
  { "error": { "code": "...", "message": "...", "request_id": "...", "fields": {} } }
  ```

  Validation exceptions, authorisation failures and HTTP exceptions are mapped automatically.
- For a domain failure, throw `App\Shared\Http\ApiException('otp_expired', 'identity::errors.otp_expired', 410)`. The code is stable and meant for programs. The message is a translation key that exists in en, si and ta.
  An `ApiException` under 500 is an answer, not a fault, so it is not logged (`bootstrap/app.php`). A 5xx one is. If a refusal needs a trace (abuse, security), log it yourself with its context, without personal data.
- The language comes from `X-Locale`, then `Accept-Language` (`SetLocaleFromRequest`). Every response carries `X-Request-Id`.

## Limits and switches

- **Rate limits** are named in `config/limits.php`, with their starting values and what they count by (ip, user, subject).
  - Protect a route with `throttle:<name>`; every `/api/v1` route already counts against `api`.
  - In code, call `App\Shared\Limits\Limits::hit($name, $request, $subject)`.
  - Never write `throttle:60,1` or a bare `RateLimiter` call, and never hard-code a limit.
  - A new limit needs its sentence in `lang/{en,si,ta}/limits.php` (`LimitsTest` checks this).
- **Feature flags** are defined in `config/features.php`, with their labels in `lang/*/features.php`.
  - Close a route with `feature:<key>` (503 `feature_off`).
  - In code, ask `Features::enabled($key)`.
  - Public flags reach the website through `GET /api/v1/meta`.
- **Settings** are defined in `config/settings.php` and read with `Settings::get()` or `->text()`. Never read them from `.env` at runtime.
- **Risk rules** (Trust, K-2-17) take their weights, thresholds, queues and on/off switches from `config/risk.php`. The screening terms are data (`data/policy`), not configuration.
- **Chat safety warnings** (Messaging, K-4-05) are data too: their texts, who sees each and their trigger words are in the policy pack, read through Catalogue's `ChatWarnings`. Never write a trigger word in code. Members' words are matched by one matcher, `App\Shared\I18n\Terms`, for screening terms and chat alike; a change to how a word is matched changes both, so run both suites (`tests/Unit/Trust/TextScreenTest.php`, `tests/Feature/Messaging/ChatWarningPrecisionTest.php`). A warning never holds or changes a message.
- **Notification preferences** (K-4-14): a notice reaches email or push only through `Notifications\Actions\Inbox::notify`, which reads `NotificationPreferences` (per kind of notice and channel, and quiet hours); never send a notice to a member another way. A new `NoticeType` needs its kind (`NoticeType::kind()`). Notices about the account are never a choice. Marketing is consent, not a preference: Identity's `ConsentLedger`, read by the Notifier at send time (BR10); never add a marketing switch to the notification preferences.
- **Web push** (K-4-13): a notice reaches devices through `Notifications\Actions\PushDevices`, which sends through the Notifier's `push` channel; never post to a push service another way. The API calls only the hosts in `messaging.push.services`: an endpoint comes from a browser, so never widen that list to a pattern that could reach our own network. A push opens only a path on our website.
- **One reading of a search** (K-4-12): a results page's parameters become a search only through Search's `SearchAddress`, for the results page and for a saved search's digest alike, so an alert finds what the page would. Never build a `SearchQuery` from a request another way.
- **Trust facts** (K-4-09): what others are shown about a member (phone verified, member since, how they answer buyers) comes from Identity's `TrustFacts`, for many members at once; never work it out again in a resource. How a seller answers is computed by Messaging every night and shown only with enough conversations and the `reply_facts` flag on (`response` is then null).
- **Business teams** (K-5-02): who works for a business is Business's (`business_members`, invitations in `business_invitations`, the number only as a keyed hash). Identity and Listings never read them: Business tells Identity through `Affiliations` (`join`, `leave`), which gives a team member the business's badge in `TrustFacts` (`verifiedBusiness`, `shop`) and a trader's kind, and announces `MemberAffiliationChanged` for Listings. Only the owner manages the team (`ManageTeam`); an invitation answers the same whether or not the number has an account, and nothing is sent to a number without one. A team's size is `members.team.max_members`, or the plan's `team_members` once `plan_limits` is on (`App\Shared\Limits\PlanAllowance`, which Billing implements).
- **Blocks and reports** (K-4-07): a block is between two members (Messaging's `Blocks`), checked by every write in chat; the one blocked only ever reads `member_unavailable`. Reports are Trust's (`Reports`, `ReportReason`); another module reaches a conversation only through Messaging's `Conversations` contract. A new report reason names the rule codes it points to, says whether it is severe, and needs its label in three languages for each list it is in (`reasons`, `ad_reasons`, `member_reasons`). Staff read and decide reports through Trust's `ReportDesk` (K-4-08); a message's text leaves Messaging only through `Conversations::transcript`, for the back office. A reporter is told whether action was taken, never what.
- **Messages we write for a member to send** (the WhatsApp message on an ad, K-4-04) are in their language, from the lang files, and name the ad without a link to it (D21): members are taught to doubt links in messages.
- **Retention** (K-4-19): a period lives only in `config/retention.php`; read it with `App\Shared\Retention\Retention` (`before`, `until`, `days`), never a constant or another config key. A table that keeps data for a period gets a rule in its module's `RetentionTask` (tagged `RetentionTask::TAG`), named by the period's key, with a test; never schedule `model:prune` for it. Rules delete in chunks (`Retention::delete`), are safe to run again, and ask `Holds` before deleting anything a case may need: `without()` for conversations and ads, and `members()` (the members a legal hold keeps whole, K-4-20) for anything that belongs to a member. Append-only tables leave only through `expire()`, from a retention rule.
- **Product analytics** (K-4-25): an event is kept only if `config/analytics.php` names it, with only the properties it allows; never add a property that can hold words, a number, an address, an account or an ad's id. `POST /api/v1/events` stays outside the cookie session (no CSRF, nothing about the sender). Read them through `App\Shared\Analytics`; they reach the health dashboard through `AnalyticsHealth`.
- **Health figures** (K-4-22): a module's figures for the back office's health dashboard come from its `App\Shared\Health\HealthFigures` (`over($from, $to)`, `now()`), tagged `HealthFigures::TAG`; the back office reads `Health`, never a module's tables. A new figure gets its label and help in `BackOffice/lang/*/health.php`, a place in `HealthController::SECTIONS`, and a test. Counts and shares only: never a member's details.
- **Members' personal data** (K-4-18): every module that keeps data about a member implements `App\Shared\Privacy\PersonalData` (`export`, `close`, `erase`) and tags it in its provider's `register()` (`$this->app->tag([…], PersonalData::TAG)`). A new table of member data goes into its module's part, with a test. Never delete or copy a member's data another way: a copy, a closing and an erasure all run through `DataRequests` (Shared), which audits each step. Downloading a copy and closing the account sit behind `recently-verified`. A copy leaves out other people's reports about the member and staff notes.
- **Ad figures** (K-4-16, K-4-17): an ad's views, reveals, WhatsApp clicks, chats and saves are counted only through Listings' `AdStats` (`count($listingId, AdStat::…)`), from any module that depends on Listings; never write `listing_daily_stats` another way, and never add a counter column to `listings`. Count after the thing happened (a new conversation, a logged reveal, a heart actually added or removed), once. `AdStats` never throws: a failed count is reported and dropped. In production the counts wait in Valkey and `listings:stats-flush` writes them each minute (`STATS_BUFFER=redis`); tests write at once (`direct`). The seller reads them through `ListingStatistics` (preload the page's ids first).
- **Moderation after a decision** (Trust, K-2-19): the days to appeal, the share of approvals by the rules that is sampled, and which severities need a second moderator are in `config/moderation.php`. Which rules can be appealed is data (`rule_codes.appealable`).

## The contract

`openapi.json` is generated from the code and committed. The Next.js site's types are generated from that file.

```bash
composer openapi                            # after any API change: regenerate apps/api/openapi.json
cd ../web && npm run api:types && npm run check   # regenerate the site's types and type-check them
```

Two checks fail the build when the sides disagree:
- `tests/Feature/Api/OpenApiContractTest.php` fails when the code changed but `openapi.json` did not.
- `npm run check:contract` in apps/web fails when the types are stale.

Never edit `openapi.json` or `schema.d.ts` by hand.
