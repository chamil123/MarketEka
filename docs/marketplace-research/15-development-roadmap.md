# 15 — Development roadmap

Version 1.0, 25 Nov 2026. Feature ids refer to `FEATURE-CATALOG.md`; the ticket-level list is `IMPLEMENTATION-BACKLOG.md`.

## 1. Assumptions behind every estimate

All estimates are **[A]**. They are judgement, not measurement: no code exists and the team has not been confirmed.

| Assumption | Value |
|---|---|
| Who builds it | **Claude Code, directed and reviewed by the owner** (owner's decision, 25 Nov 2026). The developer-week figures below were estimated for 2 experienced human developers and are kept as a measure of the amount of work, not as a calendar |
| Designer | 1, half time |
| Tester | 1, half time from Phase 2 |
| Product owner | 1, making decisions within a day or two |
| Operations staff | Moderators and support hired before the closed beta (not counted in development effort) |
| Unit | Developer-weeks (dw): one developer working one week |
| Uncertainty | ±30% on each phase; more on Phases 7–9 |
| Not included | Legal fees, marketing, content translation, field sales, moderation and support staff |

With Claude Code writing the code, the calendar is set mainly by the owner's time to review, test and decide, by outside lead times (sender IDs, gateway account, app stores), and by the staff work that no tool does: loading partners' stock, moderating, supporting. The week numbers below have **not** been re-estimated for that way of working. The order of phases, the dependencies and the gates do not change.

## 2. Summary

| Roadmap phase | Release | Calendar | Developer-weeks | Cumulative week |
|---|---|---|---|---|
| 0 Research and planning | — | 4 weeks | 4 (spikes) | 4 |
| 1 Foundation | MVP | 6 weeks | 12 | 10 |
| 2 Core classified functionality | MVP | 8 weeks | 16 | 18 |
| 3 Search and discovery | MVP | 5 weeks | 10 | 23 |
| 4 Buyer and seller features | MVP | 7 weeks | 14 | 30 |
| Hardening, closed beta, launch | MVP | 3 weeks | 6 | **33 — public MVP** |
| 5 Business and dealer features | R2 | 6 weeks | 12 | 39 |
| 6 Payments and monetization | R2 | 5 weeks | 10 | **44 — R2** |
| 7 AI and automation | R3 | 6 weeks | 12 | 50 |
| 8 Advanced marketplace features | R3 | 10 weeks | 20 | **60 — R3** |
| 9 Scaling and international expansion | Future | Continuing | Not estimated | — |

**MVP: about 33 weeks (7½ months) and about 62 developer-weeks, counting Phase 0. R2: about 10 months (22 more developer-weeks). R3: about 14 months (32 more).** Applying ±30%, the MVP falls between about 5½ and 10 months.

```mermaid
gantt
    title Roadmap (weeks from start, estimates)
    dateFormat  X
    axisFormat  %s
    section Plan
    Phase 0 Research and planning      :p0, 0, 4
    section MVP
    Phase 1 Foundation                 :p1, 4, 10
    Phase 2 Core classifieds           :p2, 10, 18
    Phase 3 Search and discovery       :p3, 18, 23
    Phase 4 Buyer and seller features  :p4, 23, 30
    Hardening, beta, launch            :h1, 30, 33
    section R2
    Phase 5 Business and dealers       :p5, 33, 39
    Phase 6 Payments                   :p6, 39, 44
    section R3
    Phase 7 AI and automation          :p7, 44, 50
    Phase 8 Advanced features          :p8, 50, 60
```

## 3. Dependencies between phases

```mermaid
flowchart LR
    P0[0 Research] --> P1[1 Foundation]
    P1 --> P2[2 Core classifieds]
    P2 --> P3[3 Search]
    P2 --> P4[4 Buyer and seller]
    P3 --> P4
    P4 --> L((MVP launch))
    L --> P5[5 Business]
    P5 --> P6[6 Payments]
    L --> P6
    P6 --> P7[7 AI]
    P4 --> P7
    P6 --> P8[8 Advanced]
    P7 --> P8
    P8 --> P9[9 Scale]
```

External dependencies with long lead times — **start in Phase 0**: SMS sender-ID registration (about three weeks [V]); WhatsApp Business account; payment gateway account; legal advice on data protection and payments; translation of the interface and rules into Sinhala and Tamil.

## 4. The phases

Complexity: L low, M medium, H high. Priority: P1 must, P2 should, P3 could.

### Phase 0 — Research and planning (4 weeks)

| | |
|---|---|
| **Purpose** | Remove the unknowns that could invalidate the plan, before building |
| **Modules** | None built; prototypes and spikes only |
| **Work** | 1. Close the research gaps by hand: ikman prices, photo limit, posting form; riyasewana and patpat; Google Play and Reddit (`18`). 2. Interviews: 15 dealers, 10 agents, 20 private sellers and buyers. 3. Clickable prototype of posting, ad page and chat in three languages; test with 15 people. 4. **Search spike**: 5,000 realistic ads in three scripts plus romanised text in Meilisearch and Typesense. 5. **AI language test**: a few hundred real ads through two or three vendors, scored by native readers. 6. Latency test to Singapore and Bangalore from three mobile networks. 7. Legal: the owner has decided not to engage a lawyer or accountant now. Terms, privacy notice and posting rules are drafted without counsel, and questions Q19–Q28 in `18` stay open. 8. Apply for sender IDs, WhatsApp Business, gateway account. 9. Review the location seed data; draft the category tree and attribute lists with a native speaker of each language. 10. Brand name, trademark and domain check. 11. Posting rules and rule codes drafted |
| **Dependencies** | Owner decisions D1–D6 in `18` |
| **Complexity** | M |
| **Priority** | P1 |
| **Effort** | 4 weeks; about 4 dw of spikes plus product, design and legal time |
| **Risks** | Skipping it to "start coding"; interviews contradict the positioning (that is a result, not a failure) |
| **Acceptance** | A go / no-go note signed by the owner; search engine chosen on test results; hosting region chosen; written answers from a gateway; prototype test findings applied |
| **Testing** | The spikes are the tests; results recorded |

### Phase 1 — Foundation (6 weeks, 12 dw)

| | |
|---|---|
| **Modules** | Identity, Catalogue, Shared kernel, Back office shell, Platform |
| **Features** | Project skeleton with module boundaries and architecture tests; CI/CD, staging, production; `ACC-01` phone OTP (WhatsApp then SMS), `ACC-02` Google, `ACC-03` email, `ACC-04` profile, `ACC-06` consent ledger, `ACC-10` staff accounts with 2FA; trilingual framework and language switch; design system components; `ADM-01` categories, attributes, options, locations editor; `ADM-04` audit log; `ADM-09` flags and settings; `PLT-05` error tracking, logs, backups; `PLT-03` API v1 skeleton with sign-in for the Next.js site, the API description and generated types; `TRS-11` session list and login alerts; bot challenge and rate-limit framework; location seed imported |
| **Dependencies** | Phase 0 decisions; sender IDs approved |
| **Complexity** | M |
| **Priority** | P1 |
| **Risks** | OTP delivery reliability; over-building the foundation |
| **Acceptance** | A user signs in by OTP on staging in all three languages; staff create a category with attributes and see the generated form preview; a staff action appears in the audit log; a restore from backup works; the pipeline deploys with no downtime |
| **Testing** | Unit and feature tests for auth, limits and permissions; architecture tests; OTP abuse tests; restore drill |

### Phase 2 — Core classified functionality (8 weeks, 16 dw)

| | |
|---|---|
| **Modules** | Listings, Trust (moderation), Back office |
| **Features** | `LST-01` generated posting wizard; `LST-02` photo pipeline (client resize, direct upload, re-encode, metadata removal, perceptual hash); `LST-03` drafts; `LST-04` cost and expiry box; `LST-05` manage ads; `LST-06` lifecycle and expiry reminders; `LST-07` ad types; `LST-08` trilingual labels; `LST-09` same-account duplicate check; `LST-14` vehicle and property specifics; ad page; `ACC-05` seller profile; `TRS-02` moderation queue with rule codes, return-and-fix, appeal; `TRS-03` first risk rules; `TRS-04` prohibited and gated categories; `ADM-02` moderation console; `ADM-03` user management; `PAY-01` price page; `NTF-01` in-app notifications, `NTF-03` email, `NTF-04` SMS framework |
| **Dependencies** | Phase 1 |
| **Complexity** | H (the generated form and the media pipeline are the hardest parts of the MVP) |
| **Priority** | P1 |
| **Risks** | Dynamic forms becoming a framework project; image handling on weak connections; rule set too strict or too loose |
| **Acceptance** | A car ad with 6 photos is posted in under 3 minutes on a mid-range phone on mobile data; an uploaded photo with GPS data is stored without it; a moderator returns an ad with a rule code and the seller fixes and resubmits without retyping; a moderator has no control that edits ad content; staff add an attribute and it appears in the form with no deployment |
| **Testing** | Form generation tests per attribute type; upload tests with oversized, mislabelled and malicious files; lifecycle tests with a moving clock; permission tests; usability test of posting with 5 people per language |

### Phase 3 — Search and discovery (5 weeks, 10 dw)

| | |
|---|---|
| **Modules** | Search, Catalogue, SEO |
| **Features** | `SRC-01` typo-tolerant search; `SRC-02` normalisation, romanised key, synonym dictionary and `ADM-10` its editor; `SRC-03` generated facets with counts; `SRC-04` location filter; `SRC-05` sorting; `SRC-16` autocomplete; `SRC-11` similar ads; home and results pages; `SEO-01` server rendering, canonical and hreflang; `SEO-02` structured data; `SEO-03` sitemaps; `SEO-04` landing pages with index rules; `SEO-05` sold and expired handling; edge caching; fallback search from the database |
| **Dependencies** | Phase 2 (ads to index); Phase 0 engine choice |
| **Complexity** | H (language handling) |
| **Priority** | P1 |
| **Risks** | Sinhala and Tamil relevance below expectation; SSR pages too heavy |
| **Acceptance** | The search acceptance cases in `08` §15 pass; an approved ad is searchable within 10 seconds and gone within 10 seconds of being marked sold; results render server-side and pass the performance budget; structured data validates; the index rebuilds from the database with search staying up |
| **Testing** | A relevance test set of at least 200 queries across scripts, run on every change; load test of search; crawl test with a headless crawler; Core Web Vitals lab runs |

### Phase 4 — Buyer and seller features (7 weeks, 14 dw)

| | |
|---|---|
| **Modules** | Messaging, Search (saved), Trust, Notifications, Platform |
| **Features** | `MSG-01` real-time chat; `MSG-02` phone reveal with limits and logging; `MSG-03` WhatsApp link; `MSG-04` chat safety (badges, link handling, advance-payment and receipt warnings in three languages); `MSG-07` block and report; `BUY-01` favourites; `SRC-06` saved searches; `SRC-07` alerts by email and web push; `SRC-10` recently viewed; `BUY-07` safety guidance per category; `TRS-01` reports; `TRS-05` trust facts; `TRS-12` legal request procedure; `BIZ-04` basic ad statistics for all; `NTF-02` web push; `NTF-06` preferences; `ACC-07` export and delete; `ADM-05` pages and notices; `ADM-08` health dashboard; `PLT-01` PWA; API v1 completed for mobile use; retention job |
| **Dependencies** | Phases 2 and 3 |
| **Complexity** | M–H (real-time chat; alert matching) |
| **Priority** | P1 |
| **Risks** | Warnings ignored or annoying; alert volume; chat abuse |
| **Acceptance** | The remaining acceptance criteria in `08` §15; chat messages arrive within a second on mobile data; each warning triggers on its test phrases in all three languages and not on a set of harmless phrases; a saved search produces one digest, not many; export and delete complete and follow the retention rules |
| **Testing** | Chat load and reconnection tests; warning precision tests with native-speaker phrase lists; notification preference and consent tests; data export and deletion tests; accessibility audit |

### Hardening, closed beta, launch (3 weeks, 6 dw)

Penetration test and fixes; load test at ten times expected launch traffic; restore drill; moderator and support training; concierge loading of partner businesses' ads; closed beta with those businesses; fixes; public launch in the three focus districts. **Launch gate:** all of `08` §15, no open high-severity security finding, at least 3,000 real live ads [A], review time under 30 minutes in staffed hours.

### Phase 5 — Business and dealer features (6 weeks, 12 dw)

| | |
|---|---|
| **Modules** | Business, Trust, Search |
| **Features** | `BIZ-01` business accounts and verification; `BIZ-02` shop pages; `BIZ-03` team roles; `BIZ-05` lead inbox; `BIZ-06` and `LST-12` bulk tools and CSV import; `BIZ-08` inventory status; `BIZ-09` and `LST-11` auto-renew and scheduling; full `BIZ-04` analytics; `ACC-08` optional ID verification; `TRS-06` reviews and ratings; `TRS-07` device signals; `TRS-13` transparency page; `SRC-08` radius search; `BUY-02` compare; `BUY-03` price-drop alerts; `BUY-04` offers in chat; `BUY-08` distance; `MSG-05` quick replies; `MSG-06` images in chat; `NTF-05` WhatsApp alerts; Services category |
| **Dependencies** | MVP live with real businesses giving feedback |
| **Complexity** | M |
| **Priority** | P1 for business tools and reviews; P2 for the buyer extras |
| **Risks** | Building tools dealers did not ask for; review abuse; verification workload |
| **Acceptance** | A dealer imports 40 vehicles from a spreadsheet with clear row errors; two staff answer leads from one inbox; a review can be written only after real contact and the seller can reply; verification documents are deleted 30 days after the decision |
| **Testing** | Import tests with messy real files; role and permission tests; review-fraud scenarios; privacy test on document deletion; usability sessions with five dealers |

### Phase 6 — Payments and monetization (5 weeks, 10 dw)

| | |
|---|---|
| **Modules** | Billing, Search (paid slots), Back office |
| **Features** | `PAY-02` boosts with labelled slots and results pages; `PAY-03` checkout through the gateway, invoices; `PAY-04` business plans as prepaid periods; `PAY-11` promo codes and launch credits; `PAY-12` refunds with two-person approval; `ADM-06` plans and prices; `ADM-07` finance screens; daily reconciliation; tax lines |
| **Dependencies** | Gateway account live; refund terms confirmed; accountant's advice; Phase 5 for plans |
| **Complexity** | M–H (money must be exact) |
| **Priority** | P1 |
| **Risks** | Callback and reconciliation errors; charging before traffic justifies it; gateway monthly cap |
| **Acceptance** | A boost shows price, placement and dates before payment and activates only on the verified server callback; a repeated callback does not activate twice; a failed payment activates nothing; reconciliation matches the gateway to the rupee for a test month; an invoice is issued with a gapless number; a refund needs two different staff |
| **Testing** | Sandbox tests of every payment outcome; idempotency and double-submit tests; ledger balance tests; penetration test of the billing flows before go-live |

### Phase 7 — AI and automation (6 weeks, 12 dw)

| | |
|---|---|
| **Modules** | AI, Listings, Trust |
| **Features** | AI gateway with budget cap and kill switch; `AI-01` listing draft from photos with a mandatory check step; `AI-02` image quality checks; `AI-05` and `TRS-08` moderation pre-screen sorting the queue; `AI-04` cross-account duplicate detection; `AI-06` and `LST-13` translation on demand; `AI-03` price guidance where at least 30 comparable ads exist; `TRS-09` rule-based seller risk score; `MSG-08` reply drafts for businesses |
| **Dependencies** | A repeat of the Phase 0 language test on current models; enough real ads to evaluate against; processor contracts with AI vendors |
| **Complexity** | H (quality, not code, is the difficulty) |
| **Priority** | P2 |
| **Risks** | Poor Sinhala or Tamil output; invented details; cost creep; over-trusting automated moderation |
| **Acceptance** | In a blind test, native readers rate at least 80% of drafts "usable with small edits" in each language [A — threshold to confirm], else the feature ships only in the languages that pass; no AI output is published without a person's confirmation; with the kill switch off every flow still works; monthly AI spend stays under the cap; the pre-screen's missed-scam rate on a labelled set is measured and reported |
| **Testing** | Evaluation sets per language and task, re-run on every model or prompt change; schema-validation tests; cost tests; fallback tests |

### Phase 8 — Advanced marketplace features (10 weeks, 20 dw)

| | |
|---|---|
| **Modules** | Platform, Billing, Business, Search, partners |
| **Features** | `PLT-02` Android and iOS apps (Expo) on the existing API; `PAY-05` credits wallet; `PAY-06` automatic renewal; `PAY-07` directly sold banners; `PAY-08` extra-listing fees for businesses; `BIZ-07` feed and partner API; `BUY-05` viewing requests; `BUY-06` inspection booking with partner garages; finance partner leads; `SRC-09` map browsing for property; `LST-10` short video; `SRC-15` personalised ranking; `SRC-12` natural-language search as an experiment; Jobs category only if gating can be staffed |
| **Dependencies** | R2 revenue and usage data to choose among these; partner agreements; app-store accounts |
| **Complexity** | H (breadth; partnerships) |
| **Priority** | P2–P3; **choose from this list by evidence, do not build all of it** |
| **Risks** | Spreading thin; app-store review delays; partner dependence |
| **Acceptance** | Per feature, written when the feature is selected. The apps: feature parity for browsing, posting, chat and alerts; push notifications; crash-free sessions above 99.5% |
| **Testing** | Device matrix tests; API contract tests; partner integration tests in sandbox |

### Phase 9 — Scaling and international expansion (continuing)

| | |
|---|---|
| **Features** | Read replicas, table partitioning, worker pool separation, search cluster when signals require (`10` §16); 99.9% availability practices; `PAY-10` protected payment through a licensed partner **only after the legal gate**; `PAY-09` lead-based pricing; conversational and image search if evidence supports them; a second market using the market model |
| **Dependencies** | Profitability or funding; legal clearance for payments; a market study for any new country |
| **Complexity** | H |
| **Priority** | P3 |
| **Risks** | Expanding before the home market is dense and paying for itself |
| **Acceptance** | Each scaling step is triggered by a measured signal and verified by a load test. A second market launches only with its own location tree, categories, language review, payment provider and legal review |
| **Testing** | Load and failover tests; disaster-recovery exercise; localisation review by native speakers |

## 5. Milestones and decision gates

| Gate | When | Question | If the answer is no |
|---|---|---|---|
| G0 | End of Phase 0 | Do interviews and tests support the positioning, search and legal assumptions? | Revise the plan before building |
| G1 | End of Phase 3 | Do the Next.js public pages meet the performance budget? | Reduce client JavaScript and use static generation before going further |
| G2 | Closed beta | Are there 3,000+ real ads and is posting under 3 minutes? | Delay public launch; fix supply or posting |
| G3 | 3 months after launch | Do 40% of depth-category ads get a contact within 7 days? | Narrow focus; do not start charging |
| G4 | Before Phase 6 go-live | Is there enough traffic for a boost to be worth buying? | Keep boosts free and labelled; sell plans only |
| G5 | Before Phase 7 | Do current AI models pass the language test? | Ship only what passes; defer the rest |
| G6 | Before any second market | Is the home market paying for itself? | Stay home |

## 6. The first development milestone

**Milestone 1 (end of Phase 1, about week 10):** a deployed staging site where a person signs in with a Sri Lankan mobile number in Sinhala, Tamil or English, and staff define a category with attributes and see its generated posting form — with CI, backups, error tracking and the audit log working.

It is the right first milestone because it proves the three riskiest foundations together: OTP delivery in Sri Lanka, the trilingual framework, and the data-driven category system on which everything else is generated.

## 7. What is deliberately late, and why

| Item | Phase | Reason |
|---|---|---|
| Payments | 6 | No value before traffic; charging early breaks trust |
| Reviews | 5 | Need activity to mean anything |
| AI | 7 | Language quality unverified; trust work is cheaper and has stronger evidence |
| Native apps | 8 | A fast web app serves the same users; apps double the surface to maintain |
| Jobs | 8 or later | Fraud and regulatory exposure |
| Protected payment | 9 | Legal and gateway questions open |
