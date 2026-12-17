# Modules

This application is a modular monolith. The design is in `docs/marketplace-research/10-technical-architecture.md` §5 and the tables in `11-database-design.md`. The module list, each module's allowed dependencies and its tables are in `config/modules.php`. `tests/Architecture/ModuleBoundariesTest.php` fails the build when a rule below is broken.

## Layout of a module

```
app/Modules/Listings/
  ListingsServiceProvider.php   extends App\Shared\Modules\ModuleServiceProvider; registered automatically
  Contracts/                    PUBLIC: interfaces, readonly DTOs and enums other modules may use
  Events/                       PUBLIC: domain events (ListingApproved, ...)
  Actions/                      one class per use case; implements a contract when other modules need it
  Models/                       Eloquent models for this module's own tables only
  Http/                         controllers, form requests, API resources; routes in routes/api.php (served under /api/v1)
  Listeners/  Jobs/  Policies/
  Database/Migrations/  Database/Factories/  Database/Seeders/
  lang/                         translations (en, si, ta), namespace = module name in lower case
```

Tests go in `tests/Feature/<Module>/` and `tests/Unit/<Module>/`, not inside the module folder, so `php artisan make:test` and Pest work unchanged.

## Rules

1. **A module may reference another module only if `config/modules.php` lists it in `depends_on`, and only through its `Contracts\` or `Events\` namespace.** Never import another module's models, actions or HTTP classes, and never query another module's tables.
2. Refer to another module's records by id. For example, a listing stores `user_id`, but there is no Eloquent relation to Identity's `User`. Fetch what you need through that module's contract.
3. Downstream modules react to upstream ones by listening to their events. Upstream modules never call downstream ones: Listings does not call Notifications; Notifications listens to `Listings\Events`.
4. **Each table has one owning module** (`tables` in `config/modules.php`). Only that module's migrations create or alter it. Tables outside the modules are listed in `config/shared.php`.
5. `app/Shared` (the shared kernel: audit, i18n, money, base classes) depends on no module. It may define an interface that a module implements and binds (`Messaging\Notifier` by Notifications, `Limits\PlanAllowance` by Billing, `Teams\TeamAccess` by Business), so that upstream modules can use a downstream capability without a dependency edge.
6. Nothing depends on `BackOffice`.
7. Adding a dependency edge or a module is an architecture change. Update `config/modules.php`, say why in a comment, and keep the graph acyclic. The test checks this.
8. Every PHP file starts with `declare(strict_types=1);`. Pint enforces it.

## A business's conversations (K-5-04)

On the seller's side of a business's conversation (`conversations.business_id`), the team answers: the owner and managers every lead, an agent the leads on their own ads and those given to them. Business decides who, through `App\Shared\Teams\TeamAccess`; Messaging asks it in one place, `Messaging\Actions\ConversationAccess` (may this member read and write, which conversations they see, who hears of a change).
- Never decide access from `buyer_id` and `seller_id` alone in Messaging: use `ConversationAccess`.
- Think in sides, not people: `Conversation::isBuyer()`, `partyOf()` and `fromOtherSide()`. The unread count, "read", blocks and safety warnings belong to the seller's side; `sender_id` stays the team member who wrote.
- The buyer is never shown who in the team wrote.

## A business's ads (K-5-05)

The team's tools for its ads (pause, put back, mark sold, renew, new prices; `/me/business/ads`) live in Business, but the ads are Listings': Business decides whose ads a member manages (`TeamSeat::adSellers()`: the owner and managers the whole team's, an agent their own) and hands those sellers to `Listings\Contracts\TeamAds`. Listings checks every ad against them under its lock and moves it through `ListingStateMachine::moveForTeam()`.
- Never change an ad's status or price for the team outside `TeamAds`: the history names the team member who moved it, and a price follows the same rule as posting (`Listings\Actions\PriceCheck`).
- The team never changes an ad's words or photos: those stay the seller's, through an edit and review.
- Listings never asks Business who is in a team; Business passes the seller ids.

## A business's stock files (K-5-06)

A stock file's rows become drafts, never ads: Business reads the file (`SheetReader`) and keeps the job and its rows (`import_jobs`, `import_rows`), and Listings' `BulkDrafts` checks each row and makes the draft.
- A row is checked only by the posting wizard's rules: `DraftSteps::checkDetails` and `AttributeRules`. Never check a field or a price again in Business.
- An import never submits, approves or publishes anything: the member adds the photos and posts each draft, which is reviewed as usual.

## Ads' figures over a period (K-5-08)

Counting is `Listings\Contracts\AdStats`; reading a period is `Listings\Contracts\AdFigures` (`report()` for sellers, `between()` for one ad). Business's analytics pass the sellers from `TeamSeat::adSellers()`; Billing's boost results pass the boosted ad's id.
- Never read `listing_daily_stats` outside Listings, and never count a figure anywhere but `AdStats`.
- A contact is a number shown, a WhatsApp opened or a chat (`FigureCounts::contacts()`): use it, do not add the three again.

## Reviews of sellers (K-5-09)

Trust keeps the reviews (`reviews`): `Trust\Actions\ReviewDesk` for members, `Trust\Contracts\ReviewModeration` for the back office. Proof of a real contact comes from `Messaging\Contracts\ContactHistory`; the rating that other modules show comes from `App\Shared\Reviews\SellerRatings` (Trust implements it; Listings and Business cannot depend on Trust).
- Never read `reviews` outside Trust, and never work out an average anywhere but `SellerRatings`.
- A review needs a `ContactProof`: never let one be written without it, and never accept a seller or ad id from the client as proof.
- Staff publish, keep or hide (with an R rule code and a reason); nothing changes a review's words or rating (BR6). Limits and checks are in `config/reviews.php`.

## Photos in chat (K-5-12)

- Flag `chat_images`. Only Messaging's `ChatImages` reads or writes the files (private disk `chat.images.disk`); nothing else builds their paths, and they never get a public URL.
- A photo is stored only through `Chat::sendImage()`, which runs it through `App\Shared\Media\ImageProcessor`. Never store an upload as it came.
- Other modules get a photo's bytes only through `Messaging\Contracts\Conversations::image()`. The back office uses it inside a report case; do not add a list or a search of chat photos for staff.

## Offers in chat (K-5-13)

- Flag `chat_offers`. An offer is a message (`Chat::offer()`, `Chat::answerOffer()`), never a payment (BR14): it must not change an ad, create an order, or reach Billing.

## Bank transfers for plans (K-6-13)

- A bank transfer is a payment **source**, never the gateway in use: `Billing\Gateways\BankTransfer` (`bank_transfer` in `payments.gateway`). `Gateways::current()` never returns it; `Gateways::named()` always knows it, so such a payment can be refunded whatever gateway is set.
- Staff record a transfer through Billing's `Orders::confirmBankTransfer()` only. It goes through `RecordPayment`, like a gateway's callback: do not write a second path to "paid".
- Only the order's exact total pays it; one bank reference pays one order. Marketeka's account comes from `billing.bank_transfer` (env), never from code or a text.

## Transparency figures (K-5-19)

- Counts for the public note come from Trust's `TransparencyFigures` contract. It returns counts only: never add a member, an ad or a staff member to it.
- The back office screen names the figures; a new figure needs its label in en, si and ta (`backoffice::transparency`, a test compares the three).

## Advice on dark or blurred photos (K-7-05)

- `App\Shared\Media\ImageQuality` measures a photo from image statistics (no model). Only `ProcessPhoto` asks for it (`ImageRules::measuringQuality()`), for a new photo of an ad; logos, verification papers and chat photos are not measured.
- The numbers are stored (`listing_media.quality`), never a verdict. The limits are `config/media.php` (`photos.advice`) and are applied when the photo is shown (`PhotoResource`), so a limit changes without reading photos again.
- It is advice to the seller in their language. Never reject a photo, hold an ad or lower anything for it.

## Photos reused across accounts (K-7-07)

- A risk rule like the others (`RiskRule::PhotoReused`, `config/risk.php`): it holds the ad for a person and never rejects it.
- Trust asks Listings through `ListingRisk::photosOnOtherAccounts()`; Trust never reads `listing_media`. The answer is counts and public ids of ads (`ReusedPhotos`), never a photo or a member.
- A new risk rule needs: a case in `RiskRule`, its `detail` documented in `RiskSignal`, its settings in `config/risk.php`, and its sentence in en, si and ta (`backoffice::moderation.risk.found`), which `ModerationController::signal()` must build (the `match` fails the static check otherwise).

## The seller risk score (K-7-10)

- Trust's `SellerRisk` contract: points from the rules in `config/risk.php` (`seller`), with every line that counted. It is worked out when asked and stored nowhere.
- **It informs staff; nothing acts on it.** Do not use it to hold an ad, change an account, sort a queue or show anything to a member without a decision recorded in `18-open-questions-and-decisions.md`.
- A new factor needs: a case in `SellerRiskFactor`, its points in configuration, and its line in en, si and ta (`backoffice::members.risk.factors`). Read other modules through their contracts only.

## Reference data

The catalogue (categories, fields, options, units, safety notices) and the places are first loaded from the repository's `data/` packs with `php artisan catalogue:import`:
- The import is idempotent, and a row that leaves the seed is retired, not deleted.
- `CatalogueSeeder` runs it and `DatabaseSeeder` calls it.
- Tests get the real catalogue from it, seeded once per run (`tests/TestCase.php`).

Two sources, one at a time:
- **Before staff edit anything** (development, tests, a fresh database): change the data in `data/<pack>/src`, rebuild the pack, and re-import.
- **Once staff have edited the catalogue in the back office** (K-1-19, K-1-20): the database is the source of truth. `catalogue:import` refuses to run, because it would overwrite their edits; `--force` exists only to start again from `data/`.

Ad field values are checked in one place: `Catalogue\Contracts\AttributeRules`.
- `check()` validates and normalises an ad's values for a category and ad type.
- `filters()` reads a results page's filters.
- `form()` / `formOf()` give the form definition.
Listings, Search and the back office use it. Never re-implement a field rule elsewhere, in PHP or TypeScript; the website asks `POST /api/v1/categories/{slug}/form/check`.

Never edit the tables by hand: use the pack, or the back office (which validates, audits and clears the cache through `Catalogue\Contracts\{PlaceEditor,CategoryEditor,AttributeEditor}`).

## Checks

```bash
composer check          # pint --test, phpstan (level 6), all tests
composer arch           # architecture tests only
```

Production runs MySQL 8.4; tests run on SQLite by default. Before changing migrations or JSON columns, also run the suite on MySQL:

```bash
docker run -d --name marketeka-mysql -e MYSQL_ROOT_PASSWORD=local -e MYSQL_DATABASE=marketeka_test -p 127.0.0.1:13306:3306 mysql:8.4
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=13306 DB_DATABASE=marketeka_test DB_USERNAME=root DB_PASSWORD=local vendor/bin/pest
```

On Windows, port 3307 is often reserved by Hyper-V; 13306 works.

MySQL refuses a table or index name over 64 characters; SQLite does not. Laravel names an index after its table, columns and kind, so an index on three or four columns of a long table can pass every SQLite test and then stop the migration on the server. Give such an index a short name as its second argument. `tests/Feature/Platform/MySqlNameLimitsTest.php` checks every name on the normal test run.
