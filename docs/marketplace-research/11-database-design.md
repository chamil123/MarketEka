# 11 — Database design

Version 1.0, 25 Nov 2026. Target: **MySQL 8.4 LTS** (owner's decision, 25 Nov 2026; `10-technical-architecture.md` §3.3). Section 1a says how to read the few places where the design was first written with MySQL features in mind. This is a design; **no schema exists and none has been created**. Column lists show the important columns, not every column.

## 1. Conventions

| Topic | Rule |
|---|---|
| Keys | `bigint unsigned` auto-increment primary keys. A separate public identifier (short, non-sequential) on ads, users and businesses for URLs and APIs, so counts cannot be guessed |
| Time | `datetime`, always stored in UTC; shown in the market's time zone |
| Money | Integer minor units (`amount_minor bigint`) plus `currency char(3)`; never floating point |
| Text in three languages | Reference data (categories, attributes, options, locations) has `name_en`, `name_si`, `name_ta`. User text is stored as written, with a detected `lang` |
| Phone numbers | E.164 text; unique where it identifies an account |
| Status fields | Short text with a `CHECK` constraint; every change also written to a history table |
| Deletion | Ads and accounts are soft-deleted (`deleted_at`), then purged or anonymised by the retention job. Reference data is retired, never deleted |
| Markets | `market_id` on listings, locations, categories, plans and orders (one market at launch: `lk`) |
| Ownership | Each table belongs to one module; other modules use that module's interface |
| Append-only | `audit_logs`, `ledger_entries`, `listing_status_history`, `consents`, `moderation_decisions`: no updates or deletes, enforced by permissions and tests |
| Indexes | Listed per table. Every foreign key is indexed. MySQL has no partial indexes, so indexes for "live" rows lead with `status` |

**Retention** is stated per table. The periods are proposals **[R]** to be confirmed with a lawyer: the Personal Data Protection Act requires data to be kept no longer than necessary and the period to be stated in the privacy notice, but sets no fixed periods [O]. Tax and accounting retention periods were not researched [NV].

## 1a. Reading this design for MySQL

| Where the text says | In MySQL |
|---|---|
| A list column (aliases, allowed types, contact phone ids) | A `JSON` array; a multi-valued index where it must be searched |
| "unique … where …" or "partial" index | A unique or ordinary index on the columns plus a generated column that is `NULL` when the row should not count (MySQL allows many `NULL`s in a unique index), or a composite index leading with `status` |
| `CHECK` constraints | Supported and enforced since MySQL 8.0.16 |
| Text similarity on titles | Not available. Duplicate checks use `content_hash` (a hash of the normalised title and key attributes) and image fingerprints |
| Partitioned tables | Range partitioning by month is supported, but **a partitioned InnoDB table cannot have foreign keys**. The partitioned tables here (`messages`, `audit_logs`, `activity_events`, `outbound_messages`) keep their references as plain indexed columns, checked by the application |
| `vector` column (Future) | MySQL's vector support was not verified [NV]; use the search engine's vector feature or a separate store when that feature is built |
| Character set | `utf8mb4` with a Unicode collation, required for Sinhala and Tamil |

## 2. Entity-relationship diagram (core)

```mermaid
erDiagram
    MARKETS ||--o{ LOCATIONS : has
    MARKETS ||--o{ CATEGORIES : has
    USERS ||--o| USER_PROFILES : has
    USERS ||--o{ USER_IDENTITIES : "signs in with"
    USERS ||--o{ USER_PHONES : owns
    USERS ||--o{ USER_VERIFICATIONS : requests
    USERS ||--o{ CONSENTS : gives
    USERS ||--o{ LISTINGS : posts
    BUSINESSES ||--o{ BUSINESS_MEMBERS : employs
    USERS ||--o{ BUSINESS_MEMBERS : "works in"
    BUSINESSES ||--o{ LISTINGS : owns
    CATEGORIES ||--o{ CATEGORIES : parent
    CATEGORIES ||--o{ CATEGORY_ATTRIBUTES : uses
    ATTRIBUTES ||--o{ CATEGORY_ATTRIBUTES : "used by"
    ATTRIBUTES ||--o{ ATTRIBUTE_OPTIONS : offers
    CATEGORIES ||--o{ LISTINGS : contains
    LOCATIONS ||--o{ LOCATIONS : parent
    LOCATIONS ||--o{ LISTINGS : "located in"
    LISTINGS ||--o{ LISTING_MEDIA : shows
    LISTINGS ||--o{ LISTING_STATUS_HISTORY : records
    LISTINGS ||--o{ LISTING_PRICE_HISTORY : records
    LISTINGS ||--o{ FAVOURITES : "saved in"
    USERS ||--o{ FAVOURITES : saves
    USERS ||--o{ SAVED_SEARCHES : keeps
    LISTINGS ||--o{ CONVERSATIONS : about
    CONVERSATIONS ||--o{ MESSAGES : contains
    LISTINGS ||--o{ CONTACT_REVEALS : logs
    LISTINGS ||--o{ REPORTS : "reported in"
    LISTINGS ||--o{ MODERATION_DECISIONS : "decided by"
    LISTINGS ||--o{ REVIEWS : "leads to"
    USERS ||--o{ REVIEWS : writes
    LISTINGS ||--o{ LISTING_PROMOTIONS : boosted
    PRODUCTS ||--o{ ORDER_ITEMS : sold
    ORDERS ||--o{ ORDER_ITEMS : contains
    ORDERS ||--o{ PAYMENTS : "paid by"
    ORDERS ||--o| INVOICES : billed
    BUSINESSES ||--o{ SUBSCRIPTIONS : holds
    PLANS ||--o{ SUBSCRIPTIONS : defines
    USERS ||--o{ NOTIFICATIONS : receives
    LISTINGS ||--o{ AI_RESULTS : analysed
```

## 3. Identity module

### `users`
- **Purpose:** one row per person with an account.
- **Columns:** `id`, `public_id`, `market_id`, `display_name`, `email` (nullable, unique, lower-cased), `email_verified_at`, `primary_phone_id`, `locale` (en/si/ta), `kind` (private/trader), `status` (active/suspended/banned/deleted), `trust_level` (0–3, computed), `last_seen_at`, `created_at`, `deleted_at`.
- **Relationships:** has one profile, many identities, phones, listings; may belong to businesses.
- **Indexes:** unique `public_id`; unique `email` where not null; `status`; `created_at`.
- **Constraints:** `kind` and `status` checked; at least one sign-in identity.
- **Retention:** kept while the account is active. On deletion: personal fields are anonymised after 30 days (a period that lets fraud reports be linked); the row and id remain so that ads' history, reports and invoices stay consistent.
- **As built (27 Nov 2026, K-1-11):**
  - `public_id` is a ULID.
  - Members have no password column: they sign in by code; Google and email come with K-1-12.
- **As built (K-1-12):** `email` is kept lower-cased and set only once a code to it (or Google) proved it, with `email_verified_at`. A member who signs up by email or Google has no `primary_phone_id` until they add a number; their first number becomes the primary one. A banned account's address joins its numbers in `blocked_numbers` (as a keyed hash) when its data is erased.
  - `market_id` stays empty while there is one market.
  - `primary_phone_id` and `market_id` are plain numbers, with no foreign key across modules.
- **As built (K-4-18):** closing sets `status` to deleted at once. 30 days later (the retention job, K-4-19) the name, its script, the email and `primary_phone_id` are emptied, and the profile, identities, phones, sessions and tokens are deleted. The row and its `public_id` stay, so others' chats, reports and the audit log still point somewhere.
- **As built (K-5-02):** `business_id` (nullable, indexed, a plain number with no foreign key across modules): the business whose team the member works in, for team members only. An owner's business is found through their business verification. Written only through Identity's `Affiliations`. Joining a team sets `kind` to trader; leaving sets it back to private unless the member's own business verification was approved or withdrawn [A].

### `user_profiles`
- **Purpose:** optional public details.
- **Columns:** `user_id` (PK, FK), `avatar_media_id`, `about`, `district_id`, `city_id`, `response_time_minutes` (computed), `response_rate` (computed), `rating_avg`, `rating_count`.
- **Indexes:** PK only. **Retention:** with the user.
- **As built (27 Nov 2026, K-1-13):** `user_id` and `district_id` only; the other columns come with their features. The member's name stays on `users`, with `display_name_script`.

### `user_identities`
- **Purpose:** how a user signs in (phone, Google, email).
- **Columns:** `id`, `user_id`, `provider`, `provider_uid`, `created_at`, `last_used_at`.
- **Indexes/constraints:** unique (`provider`, `provider_uid`). **Retention:** with the user.
- **As built (K-1-12):** `provider` is `phone` (the E.164 number), `email` (the address) or `google` (Google's account id, `sub`); `last_used_at` says which way the member last came in.

### `user_phones`
- **Purpose:** phone numbers a user has proved they control; the only numbers allowed on ads (BR5).
- **Columns:** `id`, `user_id`, `e164`, `verified_at`, `verified_via` (whatsapp/sms), `is_primary`, `released_at`.
- **Indexes/constraints:** unique `e164` where `released_at` is null; `user_id`.
  - As built: a stored generated column `active_e164` carries the unique index, because MySQL has no partial index.
- **Retention:** released numbers kept hashed for 12 months to stop a banned number rejoining, then deleted.
- **As built (K-4-18):** a closed account's numbers are deleted when its data is erased. Only a banned account's numbers are kept, as keyed hashes (HMAC with the app key), in `blocked_numbers` (`hash` PK, `until`, `created_at`; Identity) for 5 years, the period §11 gives for sanctions [A]. Other released numbers are not kept: nothing needs them [A]. A blocked number cannot open an account (`account_closed`) or be added to one (`phone_taken`). Pruned daily.

### `member_reply_stats` (added, K-4-09)
- **Purpose:** how a member answers the buyers who write to them, for their trust facts (TRS-05).
- **Columns:** `user_id` (PK), `conversations`, `replied`, `typical_seconds` (the median time to a first answer; null when none was answered), `computed_at`.
- **Written** every night by Messaging (`messaging:reply-facts`), which replaces the whole table: the conversations buyers started in the last 90 days, each given 24 hours to be answered, blocked ones left out. Owned by Identity, so that every module that shows a member can read it.
- **Retention:** recomputed every night; a member with no conversation in the window has no row.

### `otp_challenges`
- **Purpose:** one-time codes.
- **Columns:** `id`, `destination_hash`, `channel`, `code_hash`, `purpose`, `attempts`, `expires_at`, `consumed_at`, `ip`, `device_id`, `cost_minor`.
- **Indexes:** (`destination_hash`, `created_at`); `expires_at`.
- **Retention:** 30 days, then deleted (kept that long for abuse analysis and cost reconciliation).
- **As built (K-4-19):** deleted by the retention job 30 days after the code was sent.

### `sessions` and `personal_access_tokens`
- **Purpose:** web sessions (in Valkey, mirrored summary here for the "active sessions" screen) and app tokens.
- **Columns:** `id`, `user_id`, `device_label`, `ip`, `user_agent`, `last_active_at`, `revoked_at`.
- **Retention:** 90 days after last activity.
- **As built (K-1-14):** `member_sessions`, one row per website session or app token.
  - `public_id`, `kind` (web/app), `token_id`, `device_hash` (a keyed hash of a long-lived browser cookie or the app's device id), `device_label`, `ip`, `user_agent`, `last_active_at`, `reverified_at`, `revoked_at`.
  - It works whatever the session store is: the session holds the row's id, and a revoked row ends the session at its next request.
  - Pruned daily, 90 days after the last activity.

### `devices` (R2)
- **Purpose:** a device fingerprint to detect ban evasion and bulk fake accounts.
- **Columns:** `id`, `fingerprint_hash`, `first_seen_at`, `last_seen_at`, `risk_flags json`; link table `device_users`.
- **Retention:** 12 months after last seen. Needs a data protection impact assessment before use [O].

### `user_verifications`
- **Purpose:** identity or business document checks.
- **Columns:** `id`, `user_id`, `business_id` (nullable), `type` (id/business), `document_type`, `document_media_ids`, `status` (pending/approved/rejected), `reviewed_by`, `reviewed_at`, `rejection_reason`, `expires_at`.
- **Indexes:** (`status`, `created_at`); `user_id`.
- **Retention:** the decision row is kept while the badge is shown. **The document images are deleted 30 days after the decision**; only the outcome, document type and the last four characters of the number remain. Holding copies of identity cards is a liability with no continuing purpose.
- **As built (K-5-01, business papers only):**
  - Columns: `public_id`, `subject_name` (the business name staff check against the paper), `document_type` (business_registration, incorporation, trade_licence) [A], `document_last4`, `documents` (JSON: each photo's file and state, processing/ready/failed) instead of `document_media_ids`, `status` (pending, approved, rejected, revoked: badge withdrawn, withdrawn: account closed while waiting), `rejection_reason` (unreadable, mismatch, not_accepted, expired, incomplete) [A], `note` (staff's words to the member), `documents_deleted_at`. `business_id` is a plain number (no foreign key across modules). `expires_at` exists and is not used yet [A].
  - The photos are cleaned by `ImageProcessor` before staff see them; only the cleaned copy is kept, on a private disk.
  - The 30 days are `verification_documents` in config/retention.php, counted from `reviewed_at`; a legal hold on the member keeps them. Closing the account deletes every photo at once; erasure deletes the rows. The member's copy lists the rows, not the photos [A].
- **As built (K-5-10, a member's identity):** `type` identity, with no `business_id`; `document_type` national_id, passport or driving_licence [A]; `subject_name` is the name on the paper as the member gave it, seen by staff only and never shown to others; of the number only `document_last4` is kept (the number is not stored anywhere). One check waits at a time, and an approved identity is not checked again until it is withdrawn. The audit entries (`identity.id_check.*`) do not carry the name. The photos follow the same 30 days. The "ID checked" mark is read from an approved row while the flag `identity_verification` is on.

### `consents`
- **Purpose:** proof of what the user agreed to (PDPA).
- **Columns:** `id`, `user_id`, `purpose` (terms, privacy, marketing_sms, marketing_whatsapp, marketing_email, analytics…), `document_version`, `granted` (bool), `channel`, `ip`, `created_at`.
- **Constraints:** append-only; the current state is the latest row per purpose.
- **Retention:** life of the account plus 6 years [A — to confirm with a lawyer].
- **As built (K-1-13):**
  - Purposes: `terms`, `privacy`, `age_18`, `marketing_whatsapp`, `marketing_sms`, `marketing_email`.
  - `document_id` points at the accepted version in `legal_documents` (`kind`, `version`, `status` draft/published, title, body and summary in en/si/ta, `published_at`, `published_by`).
  - A published version cannot change or be deleted.
  - The model and its query builder refuse updates and deletes.
- **As built (K-4-18):** closing an account appends a "no" for each marketing purpose that was "yes", with channel `system` (the CHECK allows `web`, `app`, `system`). The rows stay after the account's data is erased: they are the proof of what was agreed.

### `roles`, `permissions`, `staff_users`
- **Purpose:** back-office accounts, separate from members.
- **Columns (`staff_users`):** `id`, `name`, `email`, `password_hash`, `totp_secret` (encrypted), `status`, `last_login_at`.
- **Retention:** staff rows are never deleted while their audit entries exist.
- **As built (27 Nov 2026):**
  - `password` (Argon2id) under Laravel's column name, not `password_hash`.
  - Added columns: `locale`, `totp_confirmed_at`, `totp_last_step` (a code works once) and `last_login_ip`.
  - Grants are in `permission_role`, role assignments in `role_staff_user`.
  - Staff sessions are kept in `staff_sessions`, apart from members' `sessions`.

## 4. Catalogue module

### `markets`
- **Purpose:** one row per country.
- **Columns:** `id`, `code` (lk), `name`, `currency`, `timezone`, `default_locale`, `locales`.

### `locations`
- **Purpose:** the place tree.
- **Columns:** `id`, `market_id`, `parent_id`, `level` (province/district/city/area), `name_en`, `name_si`, `name_ta`, `slug`, `aliases json`, `lat`, `lng`, `postcode`, `path` (materialised, for example `/1/12/345/`), `live_listing_count`, `status`.
- **Indexes:** unique (`market_id`, `slug`); `parent_id`; `path` (prefix); multi-valued index on `aliases`.
- **Seed:** 9 provinces, 25 districts, 2,154 cities from an MIT-licensed dataset [V], reviewed before use.
- **Retention:** permanent; retired, not deleted.

### `categories`
- **Purpose:** the category tree and its rules (`07` §6).
- **Columns:** `id`, `market_id`, `parent_id`, `slug`, `name_en/si/ta`, `path`, `position`, `icon`, `allowed_ad_types json`, `review_mode`, `required_verification`, `price_required`, `price_min_minor`, `price_max_minor`, `free_active_ads_private`, `ad_lifetime_days`, `photo_min`, `photo_max`, `safety_notice_id`, `seo_text_en/si/ta`, `status`.
- **Indexes:** unique (`market_id`, `slug`); `parent_id`; `path`.
- **Retention:** permanent; retired, not deleted.

### `attributes`
- **Purpose:** reusable attribute definitions (Brand, Mileage).
- **Columns:** `id`, `key` (unique, immutable), `label_en/si/ta`, `type`, `unit`, `allowed_units json`, `help_en/si/ta`, `is_private`, `status`.

### `attribute_options`
- **Purpose:** values for select types, including dependent ones (models under brands).
- **Columns:** `id`, `attribute_id`, `parent_option_id` (nullable), `value` (stable key), `label_en/si/ta`, `aliases json`, `position`, `status`.
- **Indexes:** unique (`attribute_id`, `parent_option_id`, `value`); `parent_option_id`.

### `category_attributes`
- **Purpose:** which attributes a category uses and how.
- **Columns:** `id`, `category_id`, `attribute_id`, `is_required`, `required_for_types json`, `is_filterable`, `is_sortable`, `show_on_card`, `validation json`, `visible_when json`, `group`, `position`, `inherited` (bool), `status`.
- **Indexes/constraints:** unique (`category_id`, `attribute_id`).

### `safety_notices`, `pages`, `search_synonyms`, `rule_codes`
- **Purpose:** trilingual content managed by staff: safety text per category; static pages; search dictionary (`term`, `equivalents json`, `scope`); the published moderation rules (`code`, `title_*`, `explanation_*`, `fix_hint_*`).
- **Retention:** permanent, versioned by `updated_at` and the audit log.
- **As built (K-3-04, `search_synonyms`):**
  - `market_id`, `term` (unique in its market, compared byte for byte on MySQL), `equivalents json` (1 to 30 words, stored unescaped so a search in Sinhala or Tamil finds them), `scope` (category, general, brand, model, place: it only sorts the list), `status` (active/retired).
  - First loaded from `data/catalogue/out/synonyms.json`, then kept in the back office; read by Search through `Catalogue\Contracts\SearchSynonyms`, cached with the catalogue.
- **As built (K-4-10, `safety_notices`):** `key`, `title_*` (the heading of its page in the safety centre), `short_*`, `checklist_*` (JSON lists) in three languages, `status`. Loaded by `catalogue:import` from `data/policy`; categories point to one by `safety_notice_id`. Since K-4-21 staff edit the wording in the back office (Content → Safety advice), audited.
- **As built (K-2-18, `rule_codes`):**
  - `code`, `group` with its name in three languages, `decision` (remove/return/account), `severity` (minor/major/severe).
  - `title_*`, `explanation_*`, `fix_hint_*` in three languages.
  - `applies_to` (category keys; empty: all), `detect`, `basis` (for staff), `position`, `status` (active/retired).
  - Loaded by `catalogue:import` from `data/policy`. Since K-4-21 staff edit the wording (title, explanation, fix hint, with a reason) in the back office; what a rule does stays with the pack.
- **As built (K-4-21, `pages`):**
  - `key` (unique: the page's address, lower-case letters, digits and hyphens, fixed once made), `group` (help: `/{lang}/help/{key}`; about: `/{lang}/about`).
  - `title_*`, `summary_*` (one line for the help centre) and `body_*` (plain text in blocks: paragraphs, "## " headings, "- " lists) in three languages, all required.
  - `position`, `status` (active/retired; nothing is deleted).
  - First loaded by `catalogue:import` from `data/policy/out/policy.json`, then kept in the back office (`content.manage`), every change audited (`catalogue.page.*`). Read through `Catalogue\Contracts\Pages`, cached with the catalogue.
- **As built (K-2-17, `screening_terms`, added to this module):** `rule_code`, `lang` (en, latn for romanised, si, ta), `term` (lower case in Latin letters; compared byte for byte on MySQL), `status` (active/retired). Unique (`rule_code`, `lang`, `term`). Loaded by `catalogue:import` from `data/policy`, retired when a term leaves the pack. Read by the risk rules through `ScreeningTerms`.
- **As built (K-4-05, `chat_warnings`, added to this module):**
  - `key` (unique), `shown_to` (both, buyer, seller, or recipient: the one who received the message), `detect` (first: the top of every conversation; link; terms).
  - `text_en`, `text_si`, `text_ta`; `terms json`: the trigger words, `[{lang, term}]` with `lang` en, latn, si or ta, matched by `App\Shared\I18n\Terms` as the screening terms are. Only a `terms` warning has them.
  - `position`, `status` (active/retired). On MySQL, CHECK constraints keep `shown_to`, `detect` and `status` to their values.
  - Loaded by `catalogue:import` from `data/policy`. A warning that leaves the pack is retired, never deleted, because messages keep the keys of those they set off. Read by Messaging through `ChatWarnings`, cached with the catalogue.

## 5. Listings module

### `listings`
- **Purpose:** the ads. The busiest table.
- **Columns:**
  - Identity: `id`, `public_id`, `market_id`, `user_id`, `business_id` (nullable), `category_id`, `ad_type`.
  - Content: `title`, `description`, `lang`, `slug`.
  - Price: `price_minor`, `currency`, `price_period` (for rent), `is_negotiable`.
  - Fixed facets: `condition`, `seller_kind`.
  - Place: `province_id`, `district_id`, `city_id`, `lat`, `lng` (approximate).
  - Dynamic: `attributes json` (validated against the category definition; keys are attribute keys, values are option keys or numbers), `private_attributes json` (encrypted column: chassis number, IMEI).
  - Contact: `contact_phone_ids json`, `allow_chat`, `allow_whatsapp`.
  - Lifecycle: `status` (draft, pending_review, live, returned, paused, sold, expired, removed), `published_at`, `expires_at`, `sold_at`, `renewed_count`.
  - Quality and risk: `quality_score`, `risk_score`, `content_hash`, `cover_media_id`, `media_count`.
  - Counters: `view_count`, `reveal_count`, `chat_count`, `favourite_count`. **As built (K-4-16): not added.** The figures are the sums of `listing_daily_stats` [A].
  - `created_at`, `updated_at`, `deleted_at`.
- **Relationships:** user, business, category, locations, media, histories, conversations, reports, promotions.
- **Indexes:**
  - unique `public_id`;
  - (`user_id`, `status`);
  - (`business_id`, `status`) where `business_id` is not null;
  - (`status`, `category_id`, `city_id`, `published_at`) — category browsing fallback;
  - (`status`, `expires_at`) — expiry job;
  - indexed generated columns for the few attributes the back office filters on (brand, model, year); all other attribute filtering happens in the search engine;
  - FULLTEXT (ngram parser) on `title` — basic fallback search; its behaviour on Sinhala and Tamil is not verified [NV];
  - (`content_hash`, `user_id`) — duplicate detection.
- **Constraints:** `status` and `ad_type` checked; `price_minor >= 0`; `expires_at > published_at`; foreign keys restrict deletion.
- **Scale:** designed for 1 million live and 10 million total rows unpartitioned. Beyond that, range-partition by `created_at` year; live ads stay fast through the status-leading indexes.
- **As built (K-4-19):** `anonymised_at` marks an ended ad anonymised 24 months after it ended (the last move of its status history, or its deletion): title, description, slug, contact numbers and private details emptied. An ad removed under a rule waits for its decision's 3 years [A]. The link to the seller stays while reports and decisions about the ad may name them [A].
- **Retention:** live while active. Sold, expired or removed ads leave search at once and are kept 24 months for disputes, fraud investigation and price statistics, then **anonymised** (seller link, contact data and text removed; category, attributes, price, place and dates kept for price guidance) [R].

### `listing_media`
- **Purpose:** photos, and later video.
- **Columns:** `id`, `listing_id`, `kind` (image/video), `storage_key`, `width`, `height`, `bytes`, `phash` (perceptual hash), `position`, `status` (uploaded/processed/rejected), `moderation_flags json`.
- **Indexes:** (`listing_id`, `position`); `phash` (for duplicate search).
- **Retention:** files deleted from storage 90 days after the ad is sold, expired or removed; rows with `phash` kept as long as the listing row (so re-used scam photos are still recognised).
- **As built (K-2-03):**
  - Extra columns:
    - `public_id` (ULID) and `user_id`;
    - `draft_id`: a photo belongs to its draft until the ad is posted (K-2-08 sets `listing_id`);
    - `upload_type` and `upload_bytes`: what the client declared;
    - `thumb_key`;
    - `rejection`: the reason;
    - `processed_at`.
  - Statuses are `waiting` (upload URL given), `uploaded` (queued), `ready` and `rejected`.
  - `phash` is 16 hexadecimal digits (dHash).
  - Deleting a row deletes its files. A discarded draft leaves its photos without a draft (`nullOnDelete`); `model:prune` deletes them, uploads never confirmed and rejected photos, with their files, after 24 hours.
- **As built (K-7-05, 17 Dec 2026):** `quality json`, null for photos processed before: `brightness`, `light`, `contrast` and `sharpness`, measured from image statistics as the photo is processed. Numbers, not a verdict: the limits that turn them into advice to the seller are configuration (`config/media.php`, `photos.advice`). `moderation_flags` is still unused.
- **As built (K-7-07, 17 Dec 2026):** the `phash` index and the kept rows now serve the risk rule `photo_reused` too: a photo of an ad sent for review is compared with the photos other accounts put on ads in the last 365 days.

### `listing_status_history`
- **Purpose:** every status change with who and why. Append-only.
- **Columns:** `id`, `listing_id`, `from_status`, `to_status`, `actor_type` (user/staff/system), `actor_id`, `rule_code`, `note`, `created_at`.
- **Indexes:** (`listing_id`, `created_at`). **Retention:** as the listing.

### `listing_price_history`
- **Purpose:** price changes, for price-drop alerts and statistics.
- **Columns:** `id`, `listing_id`, `price_minor`, `changed_at`. **Retention:** as the listing.

### `listing_drafts`
- **Purpose:** unfinished ads, so a seller can resume on another device.
- **Columns:** `id`, `user_id`, `category_id`, `payload json`, `step`, `updated_at`.
- **Retention:** deleted 30 days after the last change.
- **As built (K-2-02):** with `public_id` (ULID) and `ad_type`; `payload.attributes` holds the values given so far.
- **As built (K-2-14):**
  - `listing_id` (unique, nullable): a draft that changes an existing ad, filled from it.
  - The ad's photos join such a draft and stay the ad's; `payload.removed_media` lists those the seller took out, deleted when the change is saved.

**As built when an ad is posted (K-2-08, 28 Nov 2026):**
- Fixed facets are filled from the category's fields by key, the same in every category:
  - `condition` from `condition`;
  - `price_period` from `rent_period` (property: night, day, month, year) or `rate_period` (vehicle rentals: hour, day, week, month, km).
  - The values also stay in `attribute_values`.
- Fields marked private in the catalogue (chassis number, IMEI) go to `private_values` (encrypted), never to `attribute_values`.
- `province_id` is the district's parent. `lat`/`lng` are the town's point, never the seller's.
- `content_hash` is SHA-256 of the category and the title: lower case, letters and digits only, in any script. It is used with the photos' `phash` by the same-account duplicate check (K-2-16).
- `slug` is the title in Latin letters, or the category's slug when the title has none (Sinhala, Tamil).
- `cover_media_id` is the first photo and `media_count` the number of photos.

**As built for `listings` (K-2-01, 27 Nov 2026):**
- `attributes` and `private_attributes` are named `attribute_values` and `private_values`: Eloquent models use the name `attributes` themselves.
- `lang` is `text_script` (sinh, taml, latn, mixed), as for all user text.
- Member, category, place and market are plain numbers, with no foreign key across modules.
- The FULLTEXT ngram index is created on MySQL only.
- The indexed generated columns for brand, model and year wait for the moderation console that filters on them.

**As built (K-2-15):** `reminded_days`: the last reminder sent before the ad ends (5, then 1), cleared when its lifetime starts again.

**As built (K-5-07):** `reserved_at` (the seller marked the item reserved for a buyer; the ad stays live and searchable, labelled so), `auto_renew` (bool: a trader's live ad runs again by itself when it ends) and `auto_renewals` (how many times it did; reset when the switch is set, at most `listings.auto_renew.max`, 12). Both flags are cleared when the ad is sold, removed or deleted. `listing_drafts` gains `submit_at` (indexed: when to send it for review; set by PUT …/schedule) and `schedule_error` (the code of the refusal when that failed).

**As built (K-2-21):** `held_at`: the ad is off the site while its seller's account is suspended or banned, with its status untouched.

**As built (K-2-17):** `review_queue` (high_risk, new_seller, standard; null until the risk rules have read the ad), next to `risk_score` (0–100). Both are set by Trust through `ListingRisk::rank()` each time the ad is sent for review, and cleared by the status machine when it is sent again. Index (`status`, `review_queue`).

### `listing_daily_stats`
- **Purpose:** seller analytics, pre-aggregated.
- **Columns:** `listing_id`, `date`, `views`, `search_impressions`, `reveals`, `chats`, `whatsapp_clicks`, `favourites`, `shares`. Primary key (`listing_id`, `date`).
- **Retention:** 24 months, then rolled up to monthly.
- **As built (K-4-19):** `listing_monthly_stats` (`listing_id`, `month` as the month's first day, the same five figures; PK both). The retention job moves whole months of daily rows into it; the seller's totals add both tables.
- **As built (K-4-16, K-4-17):** `listing_id`, `date` (Sri Lanka's day), `views`, `reveals`, `whatsapp_clicks` (the call and WhatsApp apart), `chats`, `favourites` (signed: saves less removals, so the sum is the saves now). PK (`listing_id`, `date`), index `date`. No `search_impressions` or `shares` yet (K-5-08). Written only through Listings' `AdStats`, in batches from Valkey in production (`listings:stats-flush`, every minute). The roll-up to months comes with the retention job (K-4-19).

## 6. Search and buyer module

### `favourites`
- **Columns:** `user_id`, `listing_id`, `created_at`, `price_at_save_minor`. PK (`user_id`, `listing_id`). Index on `listing_id`.
- **Retention:** until removed or the account is deleted; rows for ads gone more than 90 days are purged.
- **As built (K-4-19):** the retention job removes a saved ad 90 days after the ad ended (sold, expired, removed or deleted), asking Listings' `EndedAds`.
- **As built (K-4-11):** as listed, plus `listing_public_id`, so the website can ask which ads are saved without reading the ads, and an index on (`user_id`, `created_at`) for the list. No foreign keys across modules. The purges come with the retention job (K-4-19).
- **As built (K-5-16, price-drop alerts):** `price_alerted_minor` (the lowest price the member was told of; null until the first alert) and `price_alerted_at`. A member is told when the ad's price is below `COALESCE(price_alerted_minor, price_at_save_minor)`, at most once in 24 hours per row.

### `saved_searches`
- **Purpose:** a stored query and its alert settings (search alerts are a property of the saved search, not a separate table).
- **Columns:** `id`, `user_id`, `name`, `category_id`, `location_id`, `radius_km`, `keywords`, `filters json`, `alert_channels json`, `alert_frequency` (instant/daily/off), `last_matched_at`, `last_notified_at`.
- **Indexes:** `user_id`; (`category_id`, `location_id`) for the matcher.
- **Retention:** until deleted; alerts stop and the row is removed after 12 months with no opens.

- **As built (K-4-12):** `id`, `public_id`, `user_id`, `address json` (the API's search parameters: words, category, item, place, kind of ad and seller, price and the category's filters; page and order left out), `address_hash` (unique with `user_id`: one page saved once), `path` (the results page on the website, for the alert's link), `alerts` (daily/off), `last_notified_at`, `last_matched_at`, timestamps. Index (`alerts`, `last_notified_at`) for the digest. `last_opened_at` (10 Dec 2026): when it was last opened from the list; a search not opened, changed or alerting for 12 months is deleted by the retention job. No `category_id`, `location_id` or `radius_km`: the digest runs the saved search itself (10 §7, as built). Radius comes with BUY-08.

### `search_alert_deliveries`
- **Purpose:** what was sent, to avoid repeats.
- **Columns:** `id`, `saved_search_id`, `listing_ids json`, `channel`, `sent_at`. **Retention:** 90 days.
- **As built (K-4-12):** as listed (`listing_ids` are the ads' public ids, up to 5 named), plus `found` (how many were new); `channel` is `notice` (the centre, and email with it). Pruned after 90 days.

### `recently_viewed`
- **Columns:** `user_id`, `listing_id`, `viewed_at`. Capped at 50 per user. **Retention:** 90 days.
- **As built (K-4-15):** with `listing_public_id`, as in `favourites`. PK (`user_id`, `listing_id`): an ad once, its time moved forward when opened again. The 51st view lets the oldest go; rows older than 90 days are pruned daily (`model:prune`, 04:15). A guest's views are not stored here: they stay on their device until they sign in.

### `search_index_queue` (added, K-3-02)
- **Purpose:** the ads whose change has not reached the search index yet. It is a work queue, not a record of anything.
- **Columns:**
  - `listing_id` (primary key);
  - `token` (a new ULID at each change, so a change made while the ad is being indexed keeps its row);
  - `changed_at` (the oldest change still waiting; the index's lag is the age of the oldest row).
- **Indexes:** `changed_at`; `token` unique.
- **Retention:** a row is deleted as soon as the engine has applied the change.

## 7. Messaging module

### `conversations`
- **Purpose:** one thread per (ad, buyer).
- **Columns:** `id`, `listing_id`, `buyer_id`, `seller_id`, `business_id`, `status` (open/blocked/closed), `last_message_at`, `buyer_unread`, `seller_unread`, `assigned_member_id` (R2), `lead_status` (R2).
- **Indexes/constraints:** unique (`listing_id`, `buyer_id`); (`seller_id`, `last_message_at` desc); (`buyer_id`, `last_message_at` desc); (`business_id`, `lead_status`).
- **As built (K-4-01):**
  - The columns as listed, without `assigned_member_id` and `lead_status` (R2), plus `public_id` (a ULID, the only id the API shows).
  - The unread counts are kept on the row: a message adds one to the other side's count, and opening the conversation sets one's own to 0. The inbox sums them for its badge.
  - Indexes as listed, without (`business_id`, `lead_status`). The counts are unsigned. On MySQL, a CHECK constraint keeps `status` to open, blocked or closed.
- **As built (K-4-09):** `first_reply_at`, when the seller first answered (set by their first message; filled from the messages for conversations from before), and an index on `created_at` for the nightly reply facts.
- **As built (K-5-04):**
  - `business_id` is filled when a buyer starts a conversation about the ad of someone in a verified, open business's team, while business accounts are on: the business's team then answers it as the seller's side. It stays null for conversations from before, and stays set if the seller later leaves the team (the team then no longer answers it) [A]. New index (`business_id`, `last_message_at`).
  - `assigned_member_id` and `lead_status` were not added: a lead is more than a conversation (a buyer may only see the number or open WhatsApp), so leads have their own table in Business, `business_leads`, which points at the conversation by its public id [A].
  - `sender_id` is the team member who wrote. `seller_unread` is the whole seller's side's count, and `first_reply_at` is set by the first answer from anyone on that side.

### `messages`
- **Purpose:** chat messages.
- **Columns:** `id`, `conversation_id`, `sender_id`, `kind` (text/offer/image/system/warning), `body`, `media_id`, `meta json` (offer amount; which warning fired), `flags json`, `created_at`, `read_at`.
- **Indexes:** (`conversation_id`, `id`).
- **Scale:** range-partition by month when the table passes roughly 50 million rows.
- **Retention:** 24 months after the conversation's last message, then deleted [R]. Messages in a reported conversation are held until the case closes. Users are told that reported conversations can be read by moderators.
- **As built (K-4-19):** the retention job deletes a conversation with its messages 24 months after the last message (or after it began, if none came), unless an open report holds it.
- **As built (K-4-01):**
  - The columns as listed, without `media_id` (images come later), plus `public_id` (a ULID) and `text_script` (the script the body was written in, for its `lang` attribute).
  - `conversation_id` is a plain indexed column, not a foreign key, so the table can be partitioned later. On MySQL, a CHECK constraint keeps `kind` to the five listed. Only `text` messages are written so far.
  - Not partitioned yet. The retention job is not built yet.
- **As built (K-4-02):**
  - `delivered_at`: when the message first reached the other side's app (their inbox or the conversation), for the "Delivered" mark. Reading sets it too.
  - `client_key`: the sending device's key for the message, unique per (`conversation_id`, `sender_id`, `client_key`). A message sent again after a lost answer is stored once. Null when a client sends none.
  - **For partitioning:** MySQL requires every unique key of a partitioned table to include the partition column. When `messages` is partitioned by month, this key and the `public_id` key must include `created_at`, or move to a small table of their own [A].
- **As built (K-4-05):** `meta.warnings` holds the keys of the chat warnings the message set off when it was stored (for example `["advance_payment", "link"]`); `meta` is null when there are none. Which of them each reader sees, and in which language, is worked out when they read. Warnings are not separate `warning` messages.
- **As built (K-5-12, photos):** `kind` `image`, with an empty `body` and `meta.image` holding the sizes of the large and the small file (`width`, `height`, `thumb_width`, `thumb_height`). The files are not in the database: they are on a private disk at `chat/{conversation public id}/{message public id}.webp` and `…-t.webp`, written by `ImageProcessor` (WebP, no metadata, no original). The retention job deletes a conversation's folder with the conversation. A buyer's photo has `meta.warnings` `["receipt_image"]`.
- **As built (K-5-13, offers):** `kind` `offer`, with an empty `body` and `meta.offer` = `amount_minor`, `currency`, `status` (`open`, `accepted`, `declined`, `replaced`) and `answered_at`; and `kind` `offer_answer`, with `meta.answer` = the offer's public id, `status` (`accepted` or `declined`) and the amount. The offer row's `meta` is updated when it is answered or replaced. No money is recorded anywhere else: an offer is a message.

### `contact_reveals`
- **As built (K-4-03):**
  - The columns as listed. `ip_hash` and `viewer_fingerprint` are keyed HMAC-SHA-256 hashes (of the address, and of the device cookie when there is one).
  - Pruned after 12 months.
  - A repeat by the same viewer within a day is not written again.
- **Purpose:** each time a phone number was shown or WhatsApp was opened: rate limiting, lead counts, and eligibility to review.
- **Columns:** `id`, `listing_id`, `viewer_user_id` (nullable), `viewer_fingerprint`, `kind` (phone/whatsapp), `ip_hash`, `created_at`.
- **Indexes:** (`listing_id`, `created_at`); (`viewer_user_id`, `created_at`).
- **Retention:** 12 months.

### `user_blocks`
- **Columns:** `blocker_id`, `blocked_id`, `created_at`. PK both. **Retention:** with the accounts.
- **As built (K-4-07):** as listed, with an index on `blocked_id`. While a row exists either way between two members, their conversations have `status` `blocked`; unblocking sets them back to `open` when no row remains.

## 8. Trust module

### `reports`
- **Purpose:** complaints about an ad, a user or a message.
- **Columns:** `id`, `reporter_id`, `target_type`, `target_id`, `reason_code`, `details`, `status` (open/actioned/dismissed), `handled_by`, `handled_at`, `outcome_note`.
- **Indexes:** (`status`, `created_at`); (`target_type`, `target_id`).
- **Retention:** 3 years (evidence for repeat offending and for authorities).
- **As built (K-4-07):**
  - The columns as listed, plus `public_id` (a ULID, the reference the reporter sees), `subject_id` (the member whose conduct is reported, for "reports against" in the console), `details_script`, `created_at` and `updated_at`.
  - `target_type` is `conversation` (K-4-07), `ad` (K-4-08) or `member` (K-2-13: from their profile; `target_id` and `subject_id` are then both the member); `message` is allowed by its CHECK on MySQL, for later. `reason_code` is `reason`: one of Trust's `ReportReason`. Each reason names the rule codes it points to.
  - Indexes as listed, plus (`subject_id`, `created_at`) and (`reporter_id`, `created_at`).
  - Pruned 3 years after it was made, unless still open.
- **As built (K-4-08):** `rule_code`, the rule a moderator found broken when they acted on it (null while open, and when no rule was broken). `outcome_note` is the moderator's internal note, never shown to members. An index on (`target_type`, `target_id`, `subject_id`, `status`): the queue reads the open reports on one thing about one member together, and a decision closes them all.

### `moderation_decisions`
- **As built (K-2-19):** the columns as listed, plus `seller_id`. `queue` is the ad's `review_queue` when it was decided (null for a live ad removed); `risk_signals` is `[{rule, rule_code}]` from `risk_events`; `staff_id` null means the risk rules approved it. Append-only (the model refuses updates and deletes). Written in the same transaction as the status change.
- **Purpose:** every review decision. Append-only.
- **Columns:** `id`, `listing_id`, `queue`, `decision` (approve/return/remove), `rule_code`, `note_to_seller`, `internal_note`, `staff_id` (null if automatic), `risk_signals json`, `seconds_in_queue`, `created_at`.
- **Indexes:** (`listing_id`, `created_at`); (`staff_id`, `created_at`); `rule_code`.
- **Retention:** 3 years.
- **As built (K-4-19):** the retention job deletes decisions older than 3 years with their appeals and second looks, through `expire()`, the append-only builder's one way out; a sanction that named one forgets it. A decision with an open appeal or second look waits.

### `appeals`
- **Columns:** `id`, `decision_id`, `user_id`, `text`, `status`, `reviewed_by` (must differ from the original moderator — constraint), `outcome`, `created_at`.
- **As built (K-2-19):** `decision_id` unique (one appeal per decision); `listing_id`; `original_staff_id`, so that the constraint `reviewed_by <> original_staff_id` is a CHECK on MySQL; `status` open, upheld, overturned or withdrawn; `outcome_note` (what the seller reads) instead of `outcome`; `decided_at`. Whether a rule can be appealed is `rule_codes.appealable` (from the policy pack: all but L01 and A02).

### `decision_checks` (added, K-2-19)
- **Purpose:** second looks at a decision by someone other than whoever made it: a removal under a severe rule (`second_review`), or an approval by the risk rules (`sample`, 5% [A]).
- **Columns:** `id`, `decision_id` (unique), `listing_id`, `kind`, `original_staff_id` (null for the rules), `status` (open, confirmed, reversed, closed), `checked_by` (CHECK: never `original_staff_id`), `note`, `created_at`, `checked_at`.
- **Indexes:** (`status`, `kind`, `created_at`); `listing_id`. **Retention:** with the decisions, 3 years.

### `risk_rules` and `risk_events`
- **Purpose:** configurable rules (condition, weight, action: hold/flag/block) and each time one fired.
- **Columns (`risk_events`):** `id`, `rule_id`, `subject_type`, `subject_id`, `score`, `context json`, `created_at`.
- **Retention:** events 12 months.
- **As built (K-2-17):**
  - No `risk_rules` table: the rules are code with their weights, thresholds and switches in `config/risk.php`, and every rule only holds (none blocks). A table waits for a back-office editor of the rules.
  - `risk_events` has `rule` (the rule's key) instead of `rule_id`, and `rule_code`: the published rule it points to (P01, C06), or null. `subject_type` is `listing` for now; `context` holds what was found (the field and the words, the price and range, the counts).
  - Indexes (`subject_type`, `subject_id`, `created_at`), (`rule`, `created_at`), `created_at`. Pruned daily after 12 months.

### `sanctions`
- **Purpose:** warnings, suspensions, bans.
- **Columns:** `id`, `user_id`, `type`, `rule_code`, `reason`, `starts_at`, `ends_at`, `staff_id`, `lifted_by`.
- **Retention:** 5 years, including a hash of the banned phone numbers and document numbers.
- **As built (K-2-21):** `type` warning, posting_block, suspension or ban; `staff_id` null for automatic ones (a block from strikes, a suspension after a severe removal), which point at `decision_id`; `lifted_at` and `lift_reason` (lifted with `lifted_by` null: it ended on its date). Strikes are not stored: they are worked out from `moderation_decisions`. The account's state is applied in Identity (`users.status`, `users.posting_blocked_until`) and Listings (`listings.held_at`). The hashed list of banned numbers waits for account deletion (K-4-18): until then the numbers stay on the banned account.
- **As built (K-4-19):** the retention job deletes a sanction 5 years after it ended or was lifted, and a warning 5 years after it was given; a ban or suspension in force is never deleted.

### `reviews` (R2)
- **Purpose:** ratings of a seller by someone who was in contact about an ad.
- **Columns:** `id`, `listing_id`, `reviewer_id`, `seller_id`, `business_id`, `rating` (1–5), `tags json`, `body`, `status` (published/hidden/removed), `seller_reply`, `replied_at`, `evidence` (conversation id or reveal id), `created_at`.
- **Constraints:** unique (`listing_id`, `reviewer_id`); `reviewer_id <> seller_id`; an evidence reference is required.
- **Indexes:** (`seller_id`, `status`, `created_at`).
- **Retention:** while the seller's account exists; the reviewer's name is anonymised if they delete their account.
- **As built (K-5-09):** also `public_id`, `text_script` and `reply_script` (the scripts of the words and of the answer), `hold_reason` (new_account, burst or same_seller: the check that held it for a person), `rule_code`, `decided_by`, `decided_at` (a staff decision), `report_count`, `reported_at` (set when it enters the staff's queue), `updated_at`. `status` is published, held or hidden: a review its writer deletes is deleted, so there is no "removed". The evidence is two columns: `evidence_kind` (chat or reveal) and `evidence_id`. `reviewer_id` is nullable: emptied when the writer's account is erased. More indexes: (`reviewer_id`, `created_at`), (`status`, `created_at`), `reported_at`. CHECKs on MySQL for the status, the rating, the evidence kind and `reviewer_id <> seller_id`. Erasing a seller's account deletes the reviews about their ads. Who reported a review is not stored: a cache key for 90 days stops a second count by the same member [A].

### `legal_requests`
- **Purpose:** requests from police or courts, and takedown orders.
- **Columns:** `id`, `authority`, `reference`, `received_at`, `scope`, `status`, `handled_by`, `response_summary`, `hold_until`.
- **Retention:** 7 years [A — to confirm with a lawyer].
- **As built (K-4-20):** also `public_id`, `kind` (disclosure, takedown, preservation), `received_via` (email, letter, in_person), `due_at` (received plus 24 hours, 48 hours or 7 days by kind [A]), `staff_id` (who entered it), `handled_at`; `status` open, answered or refused. What a request names is in `legal_request_targets` (`legal_request_id`, `target_type` member, ad or conversation, `target_id`, `reference` as entered, `acted_at`, `acted_by`, `data_request_id` for the copy prepared for the authority; unique per request and target). An ad taken down under it has `acted_at`: the takedown log. Every request holds what it names from the start, 180 days by default [A]. The retention job deletes a request 7 years after it was answered or refused, never while its hold lasts.

## 9. Business module (R2)

### `businesses`
- **Columns:** `id`, `public_id`, `market_id`, `owner_user_id`, `name`, `slug`, `type` (company/sole_proprietor/partnership/individual_trader), `registration_no`, `category_focus`, `logo_media_id`, `about_en/si/ta`, `phones`, `whatsapp`, `address`, `city_id`, `opening_hours json`, `verification_status`, `verified_at`, `status`.
- **Indexes:** unique `slug`; `owner_user_id`; (`verification_status`).
- **Retention:** while active; 24 months after closure, then anonymised except invoices.

- **As built (K-5-01):** `id`, `public_id`, `market_id`, `owner_user_id` (unique: one business per member for now [A]), `name`, `slug`, `type` (sole_proprietorship, partnership, company) [A], `registration_no`, `city_id`, `verification_status` (none, pending, verified, rejected, revoked: a copy of Identity's decision), `verified_at`, `status` (active, closed). The shop page's columns come with K-5-03. `slug` is not unique: the shop page's address will carry the public id, as an ad's does [A]. Closing the owner's account closes the business; erasing it deletes the business and its members until invoices exist (K-6-05), which will keep what tax law needs [A].

### `business_members`
- **Columns:** `id`, `business_id`, `user_id`, `role` (owner/manager/agent), `invited_by`, `status`, `joined_at`.
- **Constraints:** unique (`business_id`, `user_id`); exactly one owner.
- **As built (K-5-01):** `id`, `business_id`, `user_id`, `role`, `created_at`; the owner's row only. Invitations and `status` come with K-5-02.
- **As built (K-5-02):** also `invited_by` (null for the owner). `user_id` is unique: a member belongs to one business at a time [A]. `created_at` is the day they joined; there is no `joined_at` or `status`, because a membership that ends is deleted and the audit log keeps the history [A]. Rows are deleted with the business. One owner per business is kept by the code (the owner's row is written when they apply and never changed), not by a constraint [A].

### `business_invitations` (K-5-02)
- **Purpose:** an invitation to a business's team, sent to a phone number, waiting for whoever holds the number.
- **As built:** `id`, `public_id` (ULID), `business_id` (deleted with the business), `phone_hash` (keyed hash of the E.164 number, `Destination::hash`; never the number itself), `phone_masked` (`077 ••• 4567`, for the owner's list), `role` (manager, agent), `invited_by`, `status` (pending, accepted, declined, cancelled), `expires_at` (sent plus `members.team.invitation_days`, 7 [A]), `responded_at`, `user_id` (who accepted or declined), timestamps. "Expired" is not stored: a pending invitation past `expires_at` is expired [A].
- **Indexes:** unique `public_id`; (`phone_hash`, `status`) to find a member's invitations; (`business_id`, `status`); `invited_by`; `user_id`. On MySQL, CHECK constraints keep `role` and `status` to their values.
- **Retention:** deleted 30 days after it was answered or cancelled, or after the expiry of one never answered (`team_invitations`, config/retention.php) [A], unless a legal hold keeps the owner or the member who answered. Erasing an account deletes the invitations it sent and answered.

### `business_leads` (K-5-04)
- **Purpose:** the lead inbox (BIZ-05): one row per business, ad and buyer, whichever ways the buyer got in touch.
- **As built:** `id`, `public_id` (ULID), `business_id` (deleted with the business), `listing_id`, `seller_id` (the team member whose ad it is), `buyer_id`, `conversation_ref` (the conversation's public id, once the buyer wrote), `chat_first_at`, `chat_last_at`, `phone_first_at`, `phone_last_at`, `whatsapp_first_at`, `whatsapp_last_at`, `status` (new, contacted, closed), `assigned_member_id`, `waiting_since` (the buyer's oldest message without an answer), `answered_at` (the first answer from the business's side), `alerted_at` (when the team was last told of a wait), `last_activity_at`, timestamps. Members are plain numbers with no foreign key across modules. Only signed-in buyers make rows; nothing was filled from before K-5-04 [A].
- **Indexes:** unique `public_id`; unique (`business_id`, `listing_id`, `buyer_id`); (`business_id`, `status`, `last_activity_at`); (`business_id`, `assigned_member_id`); (`business_id`, `seller_id`); `buyer_id`; `conversation_ref`; `waiting_since`; `last_activity_at`. On MySQL, a CHECK constraint keeps `status` to its values.
- **Retention:** deleted 12 months after its last activity (`leads`, config/retention.php) [A], unless a legal hold keeps its buyer or seller. Erasing an account deletes the leads where the member is the buyer or the seller and clears the leads given to them. A member who leaves a team has the leads given to them cleared, and the leads on their own ads deleted [A].

### `business_branches`
- **Columns:** `id`, `business_id`, `name`, `city_id`, `address`, `phone`, `lat`, `lng`.
- **As built (K-5-03):** `id`, `business_id` (deleted with the business), `name`, `city_id`, `address`, `position`, timestamps. No `phone`, `lat` or `lng` [A]: buyers reach a shop through Marketeka (chat, revealed numbers, the WhatsApp button), so a branch carries no number, and the town places it on the map well enough. The shop's own columns on `businesses`: `about` and `about_script` (its text and detected script), `logo_key` (the cleaned WebP on the media disk), `hours` (json, a day's opening and closing time or null), `whatsapp_phone_id` (one of the owner's verified numbers).

### `import_jobs` and `import_rows`
- **Purpose:** bulk uploads with row-by-row results.
- **Columns:** `id`, `business_id`, `user_id`, `file_key`, `status`, `total`, `succeeded`, `failed`; rows carry the payload and the error.
- **Retention:** files 30 days; job summaries 12 months.
- **As built (K-5-06):** `import_jobs`: `id`, `public_id`, `business_id` (deleted with the business), `user_id` (who uploaded it; the drafts are theirs), `category_id`, `ad_type`, `file_name`, `format` (csv, xlsx), `status` (checked, imported), `total`, `ready`, `failed`, `created` (drafts made), `ignored_columns` (json: headings that named no column), `imported_at`, timestamps. No `file_key`: the file is read once and not kept [A]; its rows are. `import_rows`: `id`, `import_job_id` (cascade), `line` (its line in the file; unique per job), `cells` (json, by column key), `errors` (json, what to fix by column, in the language of the upload; null when right), `draft_ref` (the draft's public id; Listings owns drafts), `created_at`. Retention: rows 30 days after the upload (`import_rows`), jobs 12 months (`import_jobs`) [A]; erasing the member deletes both. On MySQL, CHECK constraints keep `status` and `format` to their values.

### `api_clients` (R3)
- **Columns:** `id`, `business_id`, `name`, `token_hash`, `scopes`, `rate_limit`, `last_used_at`, `revoked_at`.

## 10. Billing module (R2)

### `products`
- **Purpose:** what can be bought: boosts and plan periods.
- **Columns:** `id`, `market_id`, `code` (bump, top_7d, urgent_7d, featured_7d, plan_pro_1m…), `kind` (boost/plan/credits), `name_en/si/ta`, `duration_days`, `placement`, `status`.

### `prices`
- **Purpose:** effective-dated prices, optionally per category group.
- **Columns:** `id`, `product_id`, `category_id` (nullable), `amount_minor`, `currency`, `effective_from`, `effective_to`.
- **Constraint:** no overlapping periods for the same product and category. A price that an order was charged at is never changed; a new row is added (BR9).

### `plans` and `subscriptions`
- **Purpose:** business plan definitions (limits and features as `features json`) and each business's current and past periods.
- **Columns (`subscriptions`):** `id`, `business_id`, `plan_id`, `starts_at`, `ends_at`, `status` (active/expired/cancelled), `auto_renew` (false until `PAY-06`), `source_order_id`.
- **Indexes:** (`business_id`, `ends_at`); partial on active.

### `orders` and `order_items`
- **Columns (`orders`):** `id`, `public_id`, `user_id`, `business_id`, `status` (pending/paid/failed/cancelled/refunded), `subtotal_minor`, `tax_minor`, `total_minor`, `currency`, `idempotency_key` (unique), `promo_code_id`, `created_at`, `paid_at`. As built (K-6-13): `pay_by` (null: the gateway's page or nothing to pay; `bank_transfer`) and `pay_reference` (unique; what the member writes on a bank transfer). A bank transfer staff recorded is a row in `payments` with `gateway` = `bank_transfer`, the bank's own reference as `gateway_reference`, and who recorded it and the day in `raw_callback`.
- **Columns (`order_items`):** `id`, `order_id`, `product_id`, `listing_id` (nullable), `unit_price_minor`, `quantity`, `starts_at`, `ends_at`.

### `payments`
- **Purpose:** each attempt with a gateway.
- **Columns:** `id`, `order_id`, `gateway`, `gateway_reference` (unique per gateway), `method`, `amount_minor`, `currency`, `status`, `raw_callback json` (card data never present; hosted checkout), `fee_minor`, `created_at`, `confirmed_at`.
- **Indexes:** `order_id`; unique (`gateway`, `gateway_reference`).

### `refunds`
- **Columns:** `id`, `payment_id`, `amount_minor`, `reason`, `status`, `requested_by`, `approved_by` (must differ from the requester), `gateway_reference`, `created_at`.

### `invoices`
- **Columns:** `id`, `order_id`, `number` (gapless sequence per market and year), `issued_at`, `buyer_name`, `buyer_tax_no`, `lines json`, `tax_lines json`, `total_minor`, `pdf_key`.
- **Constraints:** immutable after issue; corrections by credit note.

### `ledger_entries`
- **Purpose:** append-only record of money events (sale, fee, refund, credit top-up, credit spend). The single source for revenue reports.
- **Columns:** `id`, `order_id`, `payment_id`, `account` (revenue/gateway_fee/tax/credits_liability), `direction`, `amount_minor`, `currency`, `occurred_at`.

### `listing_promotions`
- **Purpose:** which boost is active on which ad and when; read by search to fill paid slots.
- **Columns:** `id`, `listing_id`, `product_id`, `order_item_id`, `starts_at`, `ends_at`, `status`, `impressions`, `clicks`.
- **Indexes:** partial (`product_id`, `ends_at`) where active; `listing_id`.

### `promo_codes`, `credit_wallets`, `credit_transactions` (R2 / R3)
- Credits are prepaid units for our own services only; not transferable and not redeemable for cash. Whether this needs any licence should be confirmed with a lawyer [NV].

- **As built (K-6-01, K-6-02):**
  - `products` with `kind` (boost, plan), `placement` (bump, top, urgent, featured), `plan_id`, `duration_days`, `status` (active, retired), `position`; no name columns: names are translations by `code`, since each product is code (`config/billing.php`). `plans` with `code`, `features json`, `status`, `position`.
  - `prices` without `effective_to`: a price runs until the next row of the same product and group starts, so periods cannot overlap; rows are never updated, and only one that has not started may be deleted. `created_by` is the staff member. `category_id` is a top category, or null for every ad.
  - `orders` also have `discount_minor`, `offer` (`staff_grant`, `launch_offer`), `granted_by`, `grant_reason` and `cancelled_at`; on MySQL a CHECK keeps `total = subtotal - discount + tax`. `order_items` keep `price_id`, the price row sold at.
  - `payments.status` is `confirmed`, `failed` or `mismatch` (another amount than the order's: nothing delivered).
  - `ledger_entries` accounts are `gateway`, `revenue`, `tax`, `gateway_fee`; directions `debit`, `credit`. Append-only.
  - `listing_promotions` also keep `placement`, `category_id` and `district_id` (the slots are counted from them) and `status` (`scheduled`, `active`, `ended`, `cancelled`). What is shown is on `listings` (Listings' columns `bumped_at`, `top_until`, `urgent_until`, `featured_until`).

- **As built (K-6-10):** `promo_codes` (`code` unique per market, upper case; `percent_off` or `amount_off_minor`, one of them; `products` json of product codes or null for all; `starts_at`, `ends_at`; `max_uses`, `per_member`; `note`; `created_by`; `stopped_at`, `stopped_by`): never edited, only stopped. A use is an order with its `promo_code_id`, paid or pending (index `orders (promo_code_id, status)`). Free credits are `credit_grants` (`public_id`, `user_id`, `product_id`, `units`, `used`, `source` launch or staff, `key` unique for once-only grants, `granted_by`, `reason`, `expires_at`) with append-only `credit_transactions` (`credit_grant_id`, `order_id`, `kind` grant, spend or return, `units`). `credit_wallets` is left for the paid wallet (R3).

- **As built (K-6-09):** a business plan is an `order_items` row of a plan product, for the order's `business_id`, from `starts_at` to `ends_at`; there is no separate subscriptions table. `order_items.reminded_days` keeps the last reminder sent before a plan's end (14, then 3) [A]. Index on `orders (business_id, status)` and `order_items.ends_at`.

- **As built (K-6-03, K-6-04, K-6-05, K-6-11):**
  - `invoices` also keep `market_id`, `payment_id` (the payment that paid the order), `kind` (`invoice`, `credit_note`), `corrects_id` (the invoice that a credit note corrects), `year`, `sequence`, `subtotal_minor`, `discount_minor`, `tax_minor` and `currency`.
    - Numbers are unique per market (`INV-2026-000001`, `CN-2026-000001`), and each series has its own sequence.
    - The next number is taken from `invoice_numbers` (`market_id`, `series`, `year`, `last`) under a lock, in the transaction that pays the order, so a number is never skipped or used twice.
    - Rows are never updated. `pdf_key` stays empty: a PDF is drawn from the row when the member asks for it, and not kept [A].
  - `refunds` also keep:
    - `public_id`, `order_id` and `currency`;
    - `decision_reason`, `decided_at` and `gateway_message`;
    - `status`: `requested`, `refunded`, `failed` or `rejected`.

    On MySQL, CHECKs keep the statuses and `approved_by <> requested_by`. ~~Only a whole payment is refunded~~: parts too (below).
- **As built (K-6-08, partial refunds, 11 Dec 2026):**
  - `refunds.cause`: `staff`, or `not_delivered` (the fair-delivery rule; `requested_by` is then null, no staff member asked). `refunds.order_item_id`: the boost given back. One refund is open (`requested` or `failed`) per payment at a time; amounts are whole rupees, at most what is left of the payment.
  - `invoices.refund_id` (unique): one credit note per refund. A part refund's note has one line, "(part refunded)", for its amount.
  - `listing_promotions.status` adds `waiting` (the ad is away; `waiting_since`, `remaining_minutes`) and `refunded`; `extended_minutes` counts time added after outages. Index (`status`, `waiting_since`).
  - `billing_outages`: `public_id`, `what` (`site`, `search`), `starts_at`, `ends_at` (CHECK `ends_at > starts_at`), `reason`, `recorded_by` (staff), `boosts_extended`, `bumps_repeated`, `created_at`. Never updated after the counts are written; kept with the billing records.
  - `billing_reconciliations` holds one row per daily check: `gateway`, `from`, `to`, `orders_checked`, `recovered` (payments recorded from the gateway's records), `fees`, `problems` (json: the order, the kind and the detail), `status`, `started_at` and `finished_at`.
  - `payments.fee_minor` is written by the daily check from the gateway's records, once.

**Retention for all billing tables:** 7 years [A]. The legal period for accounting records was not researched; confirm with an accountant before launch.

## 11. Notifications module

### `notifications`
- **Columns:** `id`, `user_id`, `type`, `data json`, `read_at`, `created_at`. Index (`user_id`, `read_at`, `created_at`).
- **Retention:** 6 months.
- **As built (K-2-22):** with `public_id` (ULID) for the API. The text is not stored: `type` and `data` (the ad's id and title, a rule code, a date) are written out in the reader's language when read (`notifications::inbox`). Pruned daily after 6 months.
- **As built (K-4-01 second part):** type `message_received`, with `data` holding the conversation's public id, the sender's display name and the ad's title, never the message's text. At most one unread per conversation; reading the conversation marks it read.

### `notification_preferences`
- **Columns:** `user_id`, `type`, `channel`, `enabled`. PK all three.
- **As built (K-4-14):** `type` is the kind of notice (`ads`, `messages`, `alerts`; the account's notices are not a choice) and `channel` is `email` or `push`, with `updated_at`. A row exists only for a switch the member changed: no row means on. Beside it, `notification_settings` (`user_id` PK, `quiet_hours`, `updated_at`): one row once the member changes quiet hours, otherwise they are on. They are deleted when the account closes (K-4-18).

### `push_subscriptions`
- **Columns:** `id`, `user_id`, `endpoint`, `keys`, `device_label`, `last_ok_at`, `failed_count`. Removed after repeated failures.
- **As built (K-4-13):** with `public_id` (the Notifier's destination, so logs hold no endpoint), `device_id` (the sign-in's public id, unique: one subscription a device), `endpoint_hash` (unique: one browser once), and `keys` as `p256dh` and `auth`, stored encrypted. Removed when the push service says it is gone, after 3 failures in a row, when the device is signed out (daily, and at the next push), and when a member has more than 10 [A].

### `outbound_messages`
- **Purpose:** every SMS, WhatsApp message and email: delivery status and cost.
- **Columns:** `id`, `user_id`, `channel`, `template`, `class` (transactional/marketing), `destination_hash`, `status`, `provider`, `provider_ref`, `cost_minor`, `created_at`.
- **Retention:** 12 months (bodies are not stored; OTPs never).
- **As built (K-4-19):** deleted by the retention job 12 months after the message was sent.

## 12. AI module (R3)

### `ai_results`
- **Purpose:** each AI call tied to its subject, with what a person did with it.
- **Columns:** `id`, `subject_type`, `subject_id`, `task` (draft/moderate/translate/image_check), `model`, `input_tokens`, `output_tokens`, `cost_micro_usd`, `output json`, `confidence`, `human_outcome` (accepted/edited/rejected/overridden), `created_at`.
- **Indexes:** (`subject_type`, `subject_id`); (`task`, `created_at`).
- **Retention:** 12 months, then aggregated. Inputs are not stored beyond the subject they came from.

### `listing_translations` (R3)
- **Columns:** `listing_id`, `lang`, `title`, `description`, `source` (machine), `source_hash`, `created_at`. PK (`listing_id`, `lang`).

### `listing_embeddings` (Future)
- **Columns:** `listing_id`, `kind` (text/image), `embedding vector(n)`. HNSW index. Added only when a feature needs it.

## 13. Shared tables

### `audit_logs`
- **Purpose:** every staff action and every security-relevant event. Append-only; the application's database user has no update or delete right on it.
- **Columns:** `id`, `actor_type`, `actor_id`, `action`, `subject_type`, `subject_id`, `before json`, `after json`, `ip`, `user_agent`, `created_at`.
- **Indexes:** (`subject_type`, `subject_id`, `created_at`); (`actor_type`, `actor_id`, `created_at`); `action`.
- **Scale:** partitioned by month from the start.
- **Retention:** 3 years, then archived to cold storage for a further 4.
- **As built (27 Nov 2026):**
  - Added `reason` (sensitive actions need one, 12) and `request_id`.
  - The primary key is (`id`, `created_at`), because MySQL needs the partitioning column in every unique key.
  - Partitions are monthly by `RANGE COLUMNS(created_at)`; `audit:partitions` adds them three months ahead.
  - In production, writes go through a database user with only `INSERT` and `SELECT` on the table.

### `activity_events`
- **Purpose:** product analytics events (`08` §14).
- **Columns:** `id`, `occurred_at`, `name`, `user_id` (nullable), `anon_id`, `listing_id`, `category_id`, `props json`.
- **Scale:** partitioned by month; may move to a separate analytics store when large.
- **Retention:** raw 13 months, then only aggregates.
- **As built (K-4-25):** `name`, `occurred_at`, `received_at`, `platform` (web/app), `anon_id` (a random id of one browser tab), `user_id` (kept empty [A]), `value` (the event's measure: a vital, a position, a count of results), `props` json (only what `config/analytics.php` allows). No `listing_id`: an event names no ad [A]. Indexes (`name`, `occurred_at`) and `occurred_at`; not partitioned yet. Aggregates: `activity_daily` (`day`, `name`, `events`), written by the retention job before the rows go.

### `data_requests`
- **Purpose:** export and deletion requests with due dates (one month to answer [O]).
- **Columns:** `id`, `user_id`, `type`, `status`, `due_at`, `completed_at`, `file_key`.
- **As built (K-4-18):**
  - `public_id` (ULID), `type` (export/deletion), `status` (open/done), `locale` (the copy's README), `source` (member/staff), `staff_id` and `note` (who entered it and how it came), `due_at`, `completed_at`, `file_key`, `file_bytes`, `file_expires_at`, `downloaded_at`, `summary` (json: rows erased per module, never the data); index (`status`, `due_at`).
  - An export is due in 30 days and usually done in minutes. Its file is deleted 7 days after it is ready; the row stays.
  - A deletion is due on the day the data is erased, 30 days after closing; one per account.
  - Owned by Shared (`App\Shared\Privacy`), so every module's part can be run from one place.

### `feature_flags`, `settings`
- Runtime switches and configuration, changed through the back office and audited.
- **As built (27 Nov 2026):**
  - `feature_flags` (`key`, `enabled`, `updated_by`) and `settings` (`key`, `value json`, `updated_by`) hold only changes.
  - Each flag's or setting's definition and default live in `config/features.php` and `config/settings.php`, so adding one needs no data migration.

### `search_query_counts` (Search, K-3-09)
- **Purpose:** popular searches for suggestions, and zero-result searches (08 §14).
- **Columns:** `id`, `market_id`, `day`, `query_key` (the words in the search key), `text` (as last typed, lower case), `script`, `searches`, `found`, `found_by` (different searchers that day who found ads; added 10 Dec 2026), timestamps. Unique on market, day and key.
- **Not stored:** who searched (no user, address, device or session). Searchers are told apart for a day by a keyed hash kept only in the cache. Words with 5 or more digits in a row, an email or a link, or over 6 words or 60 letters, are not recorded.
- **Retention:** 13 months, then deleted (`model:prune`, daily).

## 14. Search index — not a table

The Meilisearch index is a **derived copy** of live listings (`10` §7). It is rebuilt from MySQL on demand and holds no data that exists nowhere else. It must not contain private attributes, phone numbers or email addresses.

**As built (K-3-01, 28 Nov 2026):**
- The index is `listings_<market>` (`listings_lk`). It holds the ads search may show: live, not held, not deleted.
- **Searchable fields**, in the romanised key:
  - `key_title`;
  - `key_labels`: the category path, the town, district and province with their aliases, and the chosen options, in en, si and ta;
  - `key_text`: the description, cut to 2,000 characters, and the short text fields.
- **Other fields:** `public_id`, `title` as written, `category_id`, `top_category_id`, `ad_type`, `condition`, `seller_kind`, `province_id`, `district_id`, `city_id`, `price_minor`, `currency`, `price_period`, `negotiable`, `attr` (the public field values: a measure in its first unit, a multi-select as a list), `_geo`, `published_at` (Unix seconds), `quality`, `cover_media_id`, `media_count`.
- **Never in it:** the seller, contact numbers, or private fields.
- **Ranking (K-3-08):** `fresh_day` (the day of `published_at` in the market's time zone, `20261130`) and `quality` (`listings.quality_score`). `rankingRules`: words, sort, typo, proximity, attribute, exactness, `fresh_day:desc`, `quality:desc`, `published_at:desc`.
- **Facets (K-3-06):** counted on `ad_type`, `seller_kind`, `category_id`, `top_category_id` and the `attr.<field>` of the category's filterable fields. Settings: `faceting.maxValuesPerFacet` 300, sorted by count; `pagination.maxTotalHits` 1,000.

## 15. Performance design

| Concern | Approach |
|---|---|
| Hot reads (results, ad page) | Served from the search index and edge cache; the database is hit for the ad page on a cache miss only |
| Counters on `listings` | Incremented in Valkey and flushed in batches, so a popular ad does not cause row-lock contention. As built (K-4-17): the counts go to one Valkey hash and are written to `listing_daily_stats` every minute, in one transaction; there are no counter columns on `listings` |
| Attribute filtering | Done in the search engine. A few indexed generated columns serve the back office and the fallback path |
| Large tables | `messages`, `audit_logs`, `activity_events`, `outbound_messages` partitioned by month; old partitions dropped by the retention job (fast, no bloat) |
| Connection use | A connection pooler between the application and MySQL |
| Reporting | Runs on a read replica once one exists; never on the primary at peak |
| Migrations | Expand, backfill, contract; no long locks on `listings` |

## 16. Data protection built into the schema

1. Personal data is concentrated in a few tables (`users`, `user_profiles`, `user_phones`, `messages`, `user_verifications`), which makes export and deletion tractable.
   - As built (K-4-18): each module that keeps member data has one `App\Shared\Privacy\PersonalData` part (`export`, `close`, `erase`), tagged in its provider. A copy and an erasure run every part, so a new table of member data is added to its module's part.
2. Sensitive columns (`private_attributes`, `totp_secret`, document numbers) are encrypted at the application level with a key held outside the database.
3. Analytics and logs store hashes of phone numbers and IP addresses, not the values.
4. A nightly **retention job** applies the periods above and writes a summary to the audit log. The schedule is one configuration file, quoted in the privacy notice.
   - As built (K-4-19): `config/retention.php` holds every period; `retention:run` (21:00 UTC, 02:30 in Sri Lanka) runs each module's `RetentionTask`, rule by rule, and writes one `retention.run` audit entry with the count per rule, the rules that failed and any period no rule applies. A record under an open report, appeal or second look is held (`HoldsRecords`, Trust). Append-only tables (moderation decisions; later the audit log and consents) leave only through `expire()`, for rows past their period.
5. A legal hold (`legal_requests.hold_until`) suspends deletion for the records it names.
   - As built (K-4-20): a named ad or conversation is held through `HoldsRecords::held()`; a named member is held whole through `HoldsRecords::members()`. While the hold lasts, their closed account is not erased, and the retention rules leave out their ads, conversations, signed-in devices, the numbers they saw, reports about them, decisions on their ads and their sanctions. Search records and notices follow their periods [A].

## 17. Open points

- Retention periods need a lawyer's and an accountant's confirmation (`18-open-questions-and-decisions.md`).
- Whether `devices` fingerprinting is acceptable under the PDPA needs an impact assessment.
- Spatial types: not needed while radius search is served by the search engine; revisit MySQL's spatial types for map browsing (R3).
