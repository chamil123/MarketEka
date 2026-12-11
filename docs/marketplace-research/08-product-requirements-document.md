# 08 — Product requirements document (PRD)

Version 1.0, 25 Nov 2026. Working name: **Marketeka** (marketeka.com). Status: draft for the owner's decisions in `18-open-questions-and-decisions.md`.

Feature ids refer to `FEATURE-CATALOG.md`. Evidence for every "why" is in documents 01–06.

## 1. Product vision

A classifieds marketplace for Sri Lanka where **you can see who you are dealing with, and what it will cost, before you start** — in Sinhala, Tamil or English, on any phone.

It is not a copy of ikman with more features. ikman is feature-complete for a contact-only classifieds site (`COMPETITOR-MATRIX.md`). Marketeka competes on conduct: clear costs, explained decisions, visible seller facts, and protection inside the conversation, where the documented scams happen.

## 2. Product objectives

| # | Objective | Measured by | First target [A] |
|---|---|---|---|
| O1 | Sellers can post quickly and know the cost and duration first | Median time from "Post" to submitted; share of started ads that are submitted | Under 3 minutes; over 60% |
| O2 | Sellers get responses | Share of ads with at least one chat or phone reveal within 7 days | Over 40% in depth categories |
| O3 | Buyers can judge a seller | Share of ad views where the trust panel is on screen (always); report rate; confirmed scam ads per 10,000 live ads | Scam rate falling quarter on quarter |
| O4 | Moderation is fast and explained | Median review time in staffed hours; share of rejections with a rule code (must be 100%); appeal overturn rate | Under 30 minutes; 100%; under 15% |
| O5 | The site is fast on a modest phone | Core Web Vitals at the 75th percentile on mobile | LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1 |
| O6 | The business can pay for itself | Revenue per live business account; share of running costs covered | Running costs covered within 12 months of R2 |

Targets are starting assumptions; they are reset from real data after launch.

## 3. Target audiences

| Group | Why they matter |
|---|---|
| Private sellers of phones, electronics, vehicles and household goods | The bulk of ads; they choose the fastest, safest-feeling place |
| Buyers on mobile data, in any of three languages | The audience sellers come for |
| Vehicle dealers and sale-yards | Many listings each; they pay for tools; they bring supply early |
| Property agents and owners, including owners living abroad | High ad value; the group with the most fee complaints about the market leader [C] |
| Phone and electronics shops | Category where scams hurt honest shops; verification helps them most |

## 4. Personas

### Buyers

| Persona | Situation | Needs | Fears |
|---|---|---|---|
| **Nimali, 29, Maharagama** — first car | Budget Rs. 6–7 million; searches on her phone at night; reads Sinhala, types romanised | Filter by year, mileage, registered owner; compare three cars; know if the seller is a dealer | Odometer fraud; open papers; wasting a Sunday on a car that is not as described |
| **Kajan, 24, Jaffna** — used phone | Reads Tamil; pays cash; cannot travel to Colombo | Sellers near him; Tamil interface; warranty stated | Paying an advance and being blocked (the police-warned scam [O]) |
| **Ruwan, 41, Kurunegala** — builder | Buys cement, roofing sheets, tools often | Verified suppliers; delivery stated | The third-party delivery scam [O] |

### Private sellers

| Persona | Situation | Needs | Fears |
|---|---|---|---|
| **Chathura, 35, Kandy** — selling his motorbike | Posts once every few years | Post in minutes from the phone; know it is free and for how long | A surprise fee; an unexplained rejection; spam calls |
| **Dilani, 52, in Melbourne** — selling family land in Galle | No Sri Lankan SIM | Sign in by email; pay by foreign card if she boosts; a local contact number for her brother | Being blocked from abroad [C]; agents pestering her |

### Business sellers

| Persona | Situation | Needs | Fears |
|---|---|---|---|
| **Fazil, car sale owner, Negombo** — 40 vehicles | Two staff answer enquiries | Upload stock quickly; one inbox; mark sold; see which ads get calls; a verified badge | Paying for promotion with no proof it ran [C]; ads delisted without reason [C] |
| **Sanduni, property agent, Colombo** — 60 listings | Listings change weekly | Bulk edit and renew; a branded page; leads by listing | Hidden charges per ad [C] |
| **Mohamed, phone shop, Pettah** | Stock turns daily | Fast repeat posting; warranty shown; reviews | Being lumped in with scammers |

### Staff

| Persona | Needs |
|---|---|
| **Moderator** | A queue sorted by risk; one-click decisions with rule codes; the seller's history beside the ad |
| **Support agent** | Find a user or ad in seconds; see what the user saw; issue refunds within set limits |
| **Administrator** | Manage categories, attributes, locations, prices, notices; see marketplace health |

## 5. Core user journeys

Detailed screens are in `09-user-journeys-and-ux-architecture.md`.

1. **Post an ad** — choose category → see "free, runs 60 days" → photos → generated form → place and contact → preview → submit → status and expected review time → published or returned with a reason.
2. **Find and contact** — search or browse → filters → ad page with seller facts → chat, call or WhatsApp → safety reminders in context.
3. **Follow up** — save the ad or the search → alert when a matching ad appears.
4. **Manage ads** — see views and contacts → edit, pause, mark sold, renew.
5. **Report** — report an ad or a person → acknowledgement → outcome notice.
6. **Become a business** (R2) — apply → documents → verified badge, shop page, team, tools.
7. **Buy a boost or plan** (R2) — price, placement and dates shown → pay → receipt → results page.

## 6. Releases

| Release | Brief's name | Roadmap phases (`15-development-roadmap.md`) | Purpose |
|---|---|---|---|
| **MVP** | MVP | 1–4 | A trustworthy, fast, trilingual classifieds site with no charges |
| **R2** | Phase 2 | 5–6 | Business tools, reviews, paid boosts and plans |
| **R3** | Phase 3 | 7–8 | AI assistance, price guidance, partner services, mobile apps |
| **Future** | Advanced / Future | 9 and beyond | Protected payment, conversational search, other markets |

## 7. Functional requirements

The full list with ids is `FEATURE-CATALOG.md`. The MVP requirements are stated here in testable form.

### 7.1 Accounts (MVP)

- FR-A1 A person can sign in with a Sri Lankan mobile number by one-time code, sent by WhatsApp with SMS fallback (`ACC-01`).
- FR-A2 A person can sign in with Google or with email (`ACC-02`, `ACC-03`).
- FR-A3 Posting an ad requires a verified phone number or, for users abroad, a verified email plus a contact number verified by its owner.
- FR-A4 A user can choose language, district, notification channels and marketing consent, and can see and withdraw each consent (`ACC-06`).
- FR-A5 A user can download their data and delete their account (`ACC-07`).
- FR-A6 Every seller has a public profile showing: member since, what is verified, live ads, seller kind (Private / Trader) (`ACC-05`, `TRS-05`).

### 7.2 Listings (MVP)

- FR-L1 The posting form is generated from the category definition (`LST-01`).
- FR-L2 Before any field is filled, the form states the cost (free) and the date the ad will expire (`LST-04`).
- FR-L3 Up to 10 photos, reduced in size on the phone before upload, reorderable; location data in photos is removed (`LST-02`).
- FR-L4 An unfinished ad is saved automatically and can be resumed on another device (`LST-03`).
- FR-L5 A seller can edit, pause, mark as sold, renew and delete an ad (`LST-05`).
- FR-L6 An ad expires after the category's lifetime; the seller is reminded 5 days and 1 day before; renewal is free (`LST-06`).
- FR-L7 An ad identical or near-identical to another live ad of the same account is refused with an explanation (`LST-09`).
- FR-L8 Sold and expired ads leave search at once; their pages follow the rules in `12-security-performance-and-seo.md` §3.6 (`SEO-05`).

### 7.3 Search and discovery (MVP)

- FR-S1 Keyword search tolerates spelling mistakes and works in Sinhala, Tamil, English and romanised Sinhala and Tamil (`SRC-01`, `SRC-02`).
- FR-S2 Filters are generated from the category's attributes and show counts (`SRC-03`).
- FR-S3 Results can be limited by province, district and city, and sorted by relevance, newest and price (`SRC-04`, `SRC-05`).
- FR-S4 A signed-in user can save a search and receive alerts by email and web push (`SRC-06`, `SRC-07`).
- FR-S5 Favourites, recently viewed and similar ads are available (`BUY-01`, `SRC-10`, `SRC-11`).

### 7.4 Contact and messaging (MVP)

- FR-M1 A seller chooses per ad which contact methods to offer: chat (always on), phone, WhatsApp (`MSG-02`, `MSG-03`).
- FR-M2 A phone number is shown only after a "show number" action that is rate-limited and logged (`MSG-02`).
- FR-M3 Chat is real-time, shows the other person's trust facts at the top, and offers block and report (`MSG-01`, `MSG-07`).
- FR-M4 Chat shows a warning when advance payment, a payment receipt or a link is detected, in the reader's language (`MSG-04`).

### 7.5 Trust and safety (MVP)

- FR-T1 Every ad and conversation has a report action with reasons (`TRS-01`).
- FR-T2 New ads are reviewed according to risk; every rejection carries a rule code, a plain reason and a way to fix and resubmit; one appeal is available (`TRS-02`).
- FR-T3 Staff cannot change a seller's text, price or contact numbers; they can only approve, return or remove.
- FR-T4 Prohibited categories and items are blocked; gated categories require extra fields and manual review (`TRS-04`).
- FR-T5 Users are told of new sign-ins and can end other sessions (`TRS-11`).

### 7.6 Administration (MVP)

- FR-D1 Staff manage categories, attributes, options, locations, synonyms, safety notices and static pages without a developer (`ADM-01`, `ADM-05`, `ADM-10`).
- FR-D2 A moderation console with risk-sorted queues, seller history and decision shortcuts (`ADM-02`).
- FR-D3 User search, warnings, suspensions and bans with reasons (`ADM-03`).
- FR-D4 Every staff action is recorded in an append-only audit log (`ADM-04`).
- FR-D5 A health dashboard: new ads, review times, response rates, reports, sign-ups (`ADM-08`).

### 7.7 Requirements arriving in R2, R3 and later

Summarised here; detail in the catalogue.

- **R2**: business accounts and verification, shop pages, team members, lead inbox, bulk tools, full analytics; reviews and ratings; optional ID verification; radius search; compare; price-drop alerts; offers in chat; boosts, plans, checkout, invoices, refunds; WhatsApp alerts; Services category.
- **R3**: AI listing drafts, image checks, AI pre-screening, translation on demand, price guidance; credits wallet; automatic renewal billing; banners; inspection and finance partners; map browsing for property; short video; native apps; Jobs category if the gating can be staffed.
- **Future**: protected payment (pay and collect) through a licensed partner; lead-based pricing; conversational and image search; AI support; additional countries.

## 8. Non-functional requirements

| Area | Requirement |
|---|---|
| Performance | Mobile, 75th percentile: LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1. Search results in under 300 ms at the server. First load of an ad page under 150 KB of JavaScript (compressed) |
| Low data | Images served in modern formats at the size of the screen; no autoplay video; a "data saver" option |
| Availability | 99.5% monthly at MVP (about 3.6 hours of downtime a month allowed); 99.9% from R2 |
| Capacity | Designed for 1 million live ads and 10 million stored ads without re-architecture (`10-technical-architecture.md` §16) |
| Security | OWASP Top 10 controls; staff 2FA; details in `12-security-performance-and-seo.md` |
| Privacy | PDPA duties from 1 Jan 2027 [O]: consent ledger, retention schedule, export and delete, breach procedure |
| Accessibility | WCAG 2.2 level AA for public pages; works with screen readers in all three languages; 44-pixel touch targets |
| Localisation | Every string translatable; no text in images; Sinhala and Tamil fonts tested on low-end Android |
| Browser support | Last two versions of Chrome, Safari, Firefox, Samsung Internet; Android 9 and later; iOS 15 and later |
| Recovery | Database point-in-time recovery; an independent nightly copy with a different provider; restore rehearsed every quarter; recovery point ≤ 24 hours worst case, recovery time ≤ 4 hours |
| Maintainability | One codebase, one deployment; automated tests on every change; a new developer productive within a week |
| Observability | Error tracking, uptime checks, queue and search lag alerts from day one |

## 9. Feature prioritisation

Scoring and the full matrix are in `17-feature-priority-matrix.md`. The rule applied:

1. Things without which it is not a classifieds site (post, search, contact).
2. Things that fix a weakness with strong evidence and cost little (clear costs, explained moderation, chat warnings, seller facts).
3. Things the law requires from 1 Jan 2027 (consent, retention, export and delete).
4. Everything else waits for evidence from real users.

Deliberately **not** in the MVP: payments, boosts, business tools, reviews, AI, native apps, Jobs, Services. Reasons: payments have no value before traffic; reviews need activity; AI needs a language test; Jobs and Services need policing that a new team cannot staff.

## 10. User roles and permissions

| Role | Can do |
|---|---|
| Guest | Browse, search, view ads; see a phone number after a bot check and within a low limit |
| Member | Everything a guest can, plus post, chat, save, report, review (R2) |
| Business owner (R2) | Manage the business profile, team, plan, billing; all business ads |
| Business manager (R2) | Manage ads and leads; no billing |
| Business agent (R2) | Answer leads; manage own ads |
| Moderator | Review ads and reports; warn and suspend; cannot see payment data or change roles |
| Support | View users and ads; reset sessions; refunds within a limit (R2); cannot moderate |
| Finance (R2) | Payments, invoices, refunds; no moderation |
| Content manager | Categories, attributes, locations, notices, pages, synonyms |
| Administrator | All of the above, staff accounts, settings; the health dashboard (K-4-22, [A]) |
| Super administrator | Administrator plus feature flags, roles and audit-log access; at most two people |

Staff permissions are explicit grants checked on the server; no role bypasses the audit log.

## 11. Business rules

| # | Rule |
|---|---|
| BR1 | One person, one account. A phone number belongs to one account at a time |
| BR2 | Posting is free for everyone at launch, with no limit on live ads (owner's decision, 25 Nov 2026). Per-category limits and paid packages exist as settings and are switched on only when the site has grown, with 30 days' notice |
| BR3 | An ad runs 60 days (rentals 30) and can be renewed free |
| BR4 | The same item may not be advertised twice at the same time by the same account |
| BR5 | Contact numbers on an ad must be verified by the account |
| BR6 | Staff never edit ad content. They approve, return with a reason, or remove with a reason |
| BR7 | Every rejection and removal names a published rule |
| BR8 | Paid placements are always labelled and sit in fixed slots; they are never mixed into organic results unlabelled |
| BR9 | No price change takes effect without 30 days' notice on the price page (lesson from Mercari [O]) |
| BR10 | No sales calls or marketing messages without recorded consent |
| BR11 | We never send links by chat or SMS and never ask for a one-time code |
| BR12 | A review (R2) is allowed only between accounts that were in contact about that ad |
| BR13 | Minimum age 18 |
| BR14 | Marketeka does not hold, forward or guarantee payments between users until `PAY-10` has passed its legal gate |

## 12. Monetization requirements

- MR1 A public price page exists from the MVP, even while everything is free (`PAY-01`).
- MR2 (R2) Before payment, a boost shows price, placement, start and end; after payment, a receipt and a results page (`PAY-02`, `PAY-03`).
- MR3 (R2) Business plans are sold as prepaid periods; nothing renews automatically without explicit opt-in (`PAY-04`).
- MR4 (R2) Invoices carry tax lines that can be switched on by date (`06` §9, item 23).
- MR5 (R2) Refund rules are published; a refund request gets a decision within 5 working days [A — to confirm against the gateway's refund terms].
- Model and proposed prices: `13-business-model-and-monetization.md`.

## 13. Trust and safety requirements

The seven-layer system in `05-advanced-feature-research.md` §E. MVP must include layers 1–3, 5 and 6 in full and the basics of 4 and 7. Policy documents required before launch: posting rules with rule codes, prohibited items list, safety advice per depth category, moderation and appeal procedure, law-enforcement request procedure.

## 14. Analytics requirements

| Question | Events needed |
|---|---|
| Where do sellers give up when posting? | Step entered / completed, per category and device |
| Do ads get responses? | Ad view, phone reveal, chat start, WhatsApp click, save, share |
| Does search work? | Query, language and script detected, filters used, results count, zero-result queries, click position |
| Is moderation fair and fast? | Submitted, decided, rule code, appealed, overturned |
| Are warnings read? | Warning shown, dismissed, "report" pressed afterwards |
| Is it fast for real users? | Web vitals from real devices, by page type and network |

Rules: first-party analytics only at MVP; no third-party advertising trackers; events carry an account id only for signed-in users; raw events kept 13 months, then aggregated (`11-database-design.md`). **As built (K-4-25):** the events of this table (ad responses and moderation were counted already), sent by the website to the API only, with no account at all [A] and a random id per browser tab; none when the browser asks not to be tracked; kept 13 months, then daily counts.

## 15. Acceptance criteria for the MVP

The MVP is accepted when all of these are demonstrated on a mid-range Android phone on mobile data:

1. A new user signs in by OTP and posts a car ad with 6 photos in under 3 minutes, having seen "free" and the expiry date before entering anything.
2. The same flow works fully in Sinhala and in Tamil.
3. Searching "wahana", "වාහන" and "vehicle" each return vehicle ads; searching "toyta axio" returns Toyota Axio ads.
4. A buyer filters cars by brand, model, year range, mileage range, fuel and "registered owner", then saves the search, and receives an alert when a matching ad is approved.
5. A buyer opens a chat; a message containing "advance" (or its Sinhala or Tamil equivalents) triggers the warning; a link in chat is not clickable.
6. A rejected ad shows a rule code and reason in the seller's language and can be corrected and resubmitted without retyping.
7. A moderator cannot edit an ad's text or phone number.
8. A user downloads their data and deletes their account; their ads and messages follow the retention rules.
9. Staff add a new subcategory with two attributes, and it appears in posting, filters and the ad page without a deployment.
10. Core Web Vitals targets in section 8 are met on the home page, a results page and an ad page in a lab test and in field data from the beta.
11. A restore from backup into a clean environment succeeds.
12. An independent security review finds no high-severity issue open.

Acceptance criteria for later releases are listed per phase in `15-development-roadmap.md`.
