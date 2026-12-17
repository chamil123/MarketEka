# Marketeka — a classifieds marketplace for Sri Lanka

## Executive summary

Research date: **25 Nov 2026**. Status: a research and design blueprint. **No application code, database or infrastructure has been created.** "Marketeka" is the project's name; the owner reports the domain is available. A trademark check has not been done.

**Owner's decisions of 25 Nov 2026** are recorded in `18-open-questions-and-decisions.md` §0 and applied here: Next.js front end, Laravel + Inertia + React back office, MySQL, built with Claude Code, no lawyer or accountant for now, everything free at launch with packages switched on later.

## The recommendation in six sentences

1. ikman.lk already has every feature a contact-only classifieds site needs, plus about 363,000 live ads; a new site cannot win by having more features.
2. The documented dissatisfaction is about **conduct**: fees and ad durations not shown up front, moderation without reasons, slow support, scam ads, and no seller ratings.
3. Build a fast, trilingual marketplace whose difference a user can see in the first minute: **what it costs and how long it runs, who the seller is, and a warning at the moment a scam usually happens.**
4. Start narrow — vehicles, property, phones and electronics, in Colombo, Gampaha and Kandy districts — with supply loaded by hand from partner businesses before the public launch.
5. Charge nothing until there is traffic; then earn from business plans and clearly labelled boosts, with every price published in advance.
6. Build it as a Laravel API with a Next.js website and a Laravel + React back office on MySQL, written with Claude Code under the owner's direction.

## How much of this is verified

| Area | Confidence | Why |
|---|---|---|
| ikman's features, categories, ad counts | High | Read on its own pages |
| ikman's prices, photo limit, posting form | **Not verified** | Behind login or on an unreadable help site |
| riyasewana.com, patpat.lk | **Low** | Both sites blocked automated reading; only their App Store listings were read |
| Facebook Marketplace in Sri Lanka | **Low** | Only 2021 launch press could be read |
| buyandsell.lk | Verified as **not an active competitor** | It redirects to lakpura.com |
| User complaints | Medium, one-sided | About 60 Trustpilot reviews of ikman, mostly from unhappy paying sellers; Reddit and Google Play could not be read |
| Payment gateway terms | High for PayHere and DirectPay; partial for others | Read on providers' pages |
| Law and tax | Medium | Mostly from law-firm and press summaries; not legal advice |
| International practice | Medium | Features confirmed; many prices not |
| Technology versions and prices | High | Official pages, with gaps marked |
| Market size, competitor traffic | **Not verified** | No reliable source; none is used for planning |

Every document labels its claims: **[V]** verified, **[O]** observed in a secondary source, **[C]** user complaint, **[R]** recommendation, **[A]** assumption, **[NV]** not verified. Raw notes with every source URL are in `_research-notes/`.

## The thirteen questions

### 1. What is wrong with existing Sri Lankan classified websites?

Evidence was found almost only for ikman.lk (`04-competitor-weaknesses-and-solutions.md`). Counts are "reviews read that raise the point", out of about 60.

| Problem | Evidence |
|---|---|
| Moderation without reasons: ads rejected, edited or removed | About 17 reviews, to Aug 2026 [C] |
| Support hard to reach; refunds taking about a month | About 15 reviews [C] |
| Fees and ad duration not shown before posting, mostly on property and rental ads | About 13 reviews, to Oct 2026 [C] |
| Scam and fake ads; sellers not verified | About 12 reviews [C]; police warnings naming ikman, Facebook and WhatsApp (Dec 2025, Aug 2026) [O] |
| No seller ratings | Confirmed by ikman's own reply, Sept 2026 [C] |
| iPhone app lag and freezing | 6 of 10 App Store reviews, 2022 – Feb 2024; may be fixed [C] |
| Sellers receiving fake or AI-edited payment receipts | Police notice, 11 Oct 2026 [O] |

**No evidence was found** for several things often assumed: poor search, outdated listings, weak chat, or Sinhala and Tamil problems. They are untested, not disproved, and this blueprint does not claim them. Nothing at all could be established about riyasewana's or patpat's weaknesses.

### 2. What are the biggest opportunities?

1. **Clarity about cost and duration** — the most repeated complaint, and almost free to fix.
2. **Explained, appealable moderation** — sellers want to know what to fix.
3. **Seller facts and ratings** — a gap the market leader has confirmed.
4. **Safety inside the conversation** — every documented scam ends in a payment arranged by chat or phone; no local platform was seen warning at that moment.
5. **Dealer and agent tools with proof of results** — the paying customers, who complain of unexplained charges and delisting.
6. **Owners abroad** selling or renting property at home — reported being blocked and poorly served.
7. **AI help with posting in three languages** — proven abroad (OLX reports 35–55% less posting time [V]); unproven in Sinhala and Tamil [NV].

### 3. What should we build?

A general classifieds marketplace engine, launched in three depth categories, with:

- sign-in by mobile number (WhatsApp code, SMS fallback), Google or email;
- a posting form generated from category data, in three languages, with ten free photos;
- search that tolerates spelling mistakes and understands Sinhala, Tamil, English and romanised spelling;
- chat, phone and WhatsApp contact, with the phone number behind a limited reveal;
- a seven-layer trust system: sign-up checks, posting rules, risk-based review, seller facts, chat warnings, account security, reports and bans;
- a back office in which staff manage categories, review ads and are audited — and **cannot edit a seller's ad**.

Full list: `FEATURE-CATALOG.md` (128 features, 66 in the MVP).

### 4. What should we build differently from ikman.lk?

| ikman.lk (as verified or reported) | Marketeka |
|---|---|
| Boost prices not on the public page [V]; reviewers report fees appearing after writing the ad [C] | A public price list, and "Free · runs until 24 Jan" before the form |
| Terms allow title edits; reviewers report content and phone numbers changed [V][C] | Staff approve, return with a rule and reason, or remove. Never edit |
| No seller ratings [C] | Reviews tied to real contact (R2) |
| Statistics are a membership benefit [V] | Views and contacts on every ad, for everyone |
| Safety advice on a page and a box on the ad [V] | Warnings in the chat when an advance, a receipt or a link appears |
| Reported upselling calls [C] | No sales contact without recorded consent |
| A Jobs category with reported fake job ads [V][C] | No Jobs category until it can be policed |
| Native apps, reported as heavy in 2022–24 [C] | A light installable web app first |

### 5. What advanced features should we introduce?

In this order, each with its condition (`05-advanced-feature-research.md`):

| Feature | Release | Condition |
|---|---|---|
| Chat safety warnings and trust labels | MVP | Wording tested with users |
| Romanised and trilingual search with a staff-managed dictionary | MVP | A search test in Phase 0 |
| Reviews tied to real contact | R2 | Enough activity |
| Lead inbox, bulk tools and boost results pages for businesses | R2 | — |
| Listing drafts from photos, in three languages | R3 | A language test with native readers |
| Price guidance from comparable ads | R3 | At least 30 comparable ads per group |
| AI pre-screening that sorts the moderation queue; people decide | R3 | Same language test |
| Inspection and finance through partners | R3 | Partner agreements |
| Pay online, collect in person, release by code | Future | Written clearance from a gateway and a lawyer |

Deliberately not planned: a conversational shopping assistant, image search, voice search, our own delivery, auctions. They are costly and answer no documented problem.

### 6. What is the recommended technology stack?

| Layer | Choice | Main reason |
|---|---|---|
| Backend | Laravel 13 (PHP 8.4), modular monolith | Queues, auth, localisation, search and real-time are first-party; supported to March 2028 [V] |
| Public web | Next.js 16 + React 19 + TypeScript + Tailwind 4, over the Laravel API | Owner's decision; server-rendered, crawlable pages |
| Database | MySQL 8.4 LTS, managed | Owner's decision; same managed price as PostgreSQL [V]. Text matching is left to the search engine |
| Search | Meilisearch, behind an interface | Spelling tolerance and filters with the lightest operations; MIT licence [V] |
| Cache, queues, sessions | Valkey (Redis-compatible) | One well-understood service |
| Images | Cloudflare R2 + imgproxy | No download charges [V] |
| Edge | Cloudflare | A Colombo data centre; free bot protection [V] |
| Hosting | DigitalOcean, Singapore or Bangalore | Published prices; region decided by a latency test |
| Back office | Laravel + Inertia 2 + React | Owner's decision; one UI technology everywhere |
| Mobile | Installable web app; Expo apps in R3 | Cost |

No search engine examined has a Sinhala stemmer [V], so language handling is our own normalisation and dictionary whichever engine is used. Detail and alternatives: `10-technical-architecture.md`.

### 7. What will the system architecture look like?

```mermaid
flowchart TB
    U[Phones and browsers] --> CF[Cloudflare: CDN · WAF · bot check]
    CF --> WEB[Next.js website] --> APP[One Laravel application: API and back office<br/>modules: identity · catalogue · listings · search · messaging · trust · business · billing · notifications · AI]
    APP --> DB[(MySQL)]
    APP --> SE[(Meilisearch)]
    APP --> VK[(Valkey: cache · queues · sessions)]
    APP --> R2[(R2 photo storage)]
    APP --> W[Background workers]
    APP -.-> X[SMS · WhatsApp · email · payment gateway · AI vendors]
```

One backend in modules with enforced boundaries, not microservices: an owner working with Claude Code gains nothing from many services and pays for them in failures and cost. Running cost at launch is estimated at about USD 150 a month lean, or USD 450 with headroom, before messaging and staff [A]. See `SYSTEM-ARCHITECTURE.md`.

### 8. What is the MVP?

A free, trilingual classifieds site in three depth categories and three districts:

- sign-in, profiles, consent, data export and deletion;
- generated posting with photos, drafts, cost and expiry shown first;
- typo-tolerant, romanised-aware search with generated filters, saved searches and alerts;
- chat, limited phone reveal, WhatsApp link, chat safety warnings;
- favourites, recently viewed, similar ads;
- reports, risk rules, explained moderation with appeal, seller facts;
- basic ad statistics for every seller;
- server-rendered, structured, fast pages; an installable web app;
- a back office with an audit log.

**Not in the MVP:** payments, boosts, business tools, reviews, AI, native apps, Jobs, Services. Acceptance criteria: `08-product-requirements-document.md` §15.

### 9. What is the estimated development effort?

The owner has decided the code will be written with Claude Code. The table below was estimated for two experienced human developers and is kept as a measure of **how much work there is**, not as a calendar. With Claude Code the calendar depends mainly on the owner's time to review, test and decide, and on outside lead times such as SMS sender-ID registration. I have not re-estimated it (`15-development-roadmap.md`).

| Release | Roadmap phases | Calendar | Developer-weeks |
|---|---|---|---|
| Planning | 0 | 4 weeks | about 4 |
| **MVP** | 1–4 plus hardening and beta | **about 33 weeks from the start (7½ months)** | about 58 more |
| **R2** — business tools, reviews, payments | 5–6 | about 44 weeks (10 months) | about 22 more |
| **R3** — AI, partners, apps | 7–8 | about 60 weeks (14 months) | about 32 more |

Not included: moderators and support staff, legal and accounting fees, translation, field sales and marketing. Those, not servers, are the main cost.

### 10. How will we monetize?

| Stream | Release |
|---|---|
| Business plans for dealers, agents and shops, sold as prepaid periods | R2 |
| Boosts — bump, top ad, urgent, featured — in limited, labelled slots with a results page | R2 |
| Prepaid credits; extra-listing fees for businesses; directly sold banners; finance and inspection partner leads | R3 |
| A buyer-paid fee on protected payments | Future, only if a gateway and a lawyer clear it |

Private sellers post free, permanently. Proposed starting prices are in `13-business-model-and-monetization.md` and are **hypotheses**: the only local promotion price that could be read is hitad's Rs. 500 for two weeks [V], and ikman's prices must be read by hand first. No revenue forecast is given, because no reliable market figure exists.

Known unit costs: PayHere charges 3.30% with no monthly fee up to LKR 200,000 a month, then 2.99% plus LKR 3,990 a month [V]. PayHere lists multi-vendor platforms as unsupported [V], which is why payments between users are not planned.

### 11. How will we compete with established platforms?

- **Not head-on.** We ask sellers to add us, not to leave anyone.
- **Supply first:** partner businesses' stock loaded by hand; twelve months of free business tools for the first 300 verified businesses.
- **Density:** three categories and three districts until response rates are good, then widen.
- **Distribution through the channels people already use:** every ad shares well to WhatsApp and Facebook.
- **Long-tail search:** model, year and town pages in three languages; we will not outrank ikman on head terms soon.
- **Conduct as the product:** clear costs, explained decisions, answered support, visible seller facts.

Detail and answers to the ten strategy questions: `14-competitive-advantage-strategy.md`.

### 12. What are the biggest risks?

1. **Liquidity** — too few ads and buyers. The commonest cause of marketplace failure.
2. **Runway** — revenue starts around month 10 and depends on traffic.
3. **A public trust failure** — a scam wave or a data breach on a site whose position is trust.
4. **Law** — data protection duties start on 1 Jan 2027 [O]; publishers are exposed for some ad types.
5. **One-sided evidence** — the positioning rests mainly on unhappy paying sellers' reviews.

Also: Sinhala and Tamil quality of search and AI is unverified; the trust promises need staff in three languages; the vehicle leader, riyasewana, is almost unknown to us. Full register: `16-risk-analysis.md`.

### 13. What should be our first development milestone?

Before any code, **Phase 0 (four weeks):** applications for SMS sender IDs, a WhatsApp Business account and a gateway account; a person closing the competitor research gaps; interviews with dealers, agents, sellers and buyers; a prototype tested in three languages; a search test and a latency test.

Then **Milestone 1 (about week 10):** a deployed staging site where a person signs in with a Sri Lankan mobile number in Sinhala, Tamil or English, and staff define a category with attributes and see its generated posting form — with deployment, backups, error tracking and the audit log working. It proves the three riskiest foundations together: code delivery to Sri Lankan phones, the trilingual framework, and the data-driven category system.

## Documents

| File | Contents |
|---|---|
| `01-market-overview.md` | The market, the players, the trust problem, what is unknown |
| `02-competitor-analysis.md` | Local and international platforms against the 35 research points |
| `03-ikman-deep-analysis.md` | ikman in detail: strengths, weaknesses with evidence, strategic read |
| `04-competitor-weaknesses-and-solutions.md` | The weakness table, with honest evidence strength |
| `05-advanced-feature-research.md` | AI, search, seller, buyer, trust and monetization features judged for practicality and cost |
| `06-sri-lanka-market-requirements.md` | Languages, phones, locations, payments, law, scams |
| `07-category-and-attribute-architecture.md` | Category tree, attribute sets, the data-driven model |
| `08-product-requirements-document.md` | Vision, personas, requirements, rules, acceptance criteria |
| `09-user-journeys-and-ux-architecture.md` | Design system, sitemap, wireframe descriptions |
| `10-technical-architecture.md` | Stack comparison and decisions, diagrams, scaling |
| `11-database-design.md` | Tables, indexes, constraints, retention, ER diagram |
| `12-security-performance-and-seo.md` | Security controls, performance budgets, SEO rules |
| `13-business-model-and-monetization.md` | Revenue streams, proposed prices, unit costs |
| `14-competitive-advantage-strategy.md` | The ten strategy questions and the market-entry plan |
| `15-development-roadmap.md` | Phases 0–9 with effort, risks, acceptance and gates |
| `16-risk-analysis.md` | Risk register |
| `17-feature-priority-matrix.md` | Scored priorities and dependencies |
| `18-open-questions-and-decisions.md` | Owner decisions, research gaps, decision log |
| `FEATURE-CATALOG.md` | All features with ids |
| `COMPETITOR-MATRIX.md` | Side-by-side comparison |
| `SYSTEM-ARCHITECTURE.md` | The architecture in plain language |
| `IMPLEMENTATION-BACKLOG.md` | Work items in build order |
| `LAUNCH-READINESS.md` | Pre-check of the launch gate: each MVP acceptance criterion, its evidence, and what is left |
| `USABILITY-TEST-POSTING.md` | The kit for K-2-24: who to invite, the script in three languages, the sheet, the pass marks |
| `SECURITY-REVIEW-2026-12.md` | Internal security review of 9 Dec 2026: the findings, what was fixed, what waits for hosting |
| `HOSTING-ORACLE-CLOUD.md` | Starting on Oracle Cloud's free tier: what fits, the plan, and how to grow from it |
| `AI-PHOTO-SUGGESTIONS.md` | Ad details suggested from photos with a self-hosted open model (D29): assessment, design and the build brief |
| `_research-notes/` | Raw research with every source URL (files A–E) |

## Professional recommendation

**If I were the Principal Software Architect and Product Owner responsible for building the next leading classified marketplace in Sri Lanka, this is exactly what I would build, why I would build it, and how I would execute it.**

**What I would build.** Not a bigger ikman. A marketplace that is narrower at first and visibly more honest: three categories, three districts, three languages, and three promises — you see the cost before you start, you see who you are dealing with, and you are warned at the moment someone asks for an advance or sends a payment screenshot. Underneath it, a category system defined entirely in data, so that widening later is configuration and not development.

**Why this, and not something more impressive.** Because the evidence points there. The market leader is feature-complete; the one functional gap it has confirmed is seller ratings. What its paying customers complain about, repeatedly and recently, is being surprised by fees, not being told why an ad was rejected, and not being answered. What the police warn about is advance payments and fake receipts arranged in chat. Each of those is cheap to address and awkward for an incumbent to change. The impressive options — conversational AI search, escrow, a native app at launch — are either unproven in Sinhala and Tamil, blocked by payment and licensing questions nobody has answered, or expensive parity. I would not spend the first year on them.

**What I would refuse to do.** I would not launch nationwide in every category. I would not charge for anything before there is traffic worth paying for. I would not carry job ads until I could police them. I would not hold buyers' money without written clearance from a gateway and legal advice. I would not let a moderator edit a seller's ad. I would not call a seller "trusted"; I would state what was checked. And I would not let AI publish or reject anything without a person.

**How I would execute it.**

1. **Weeks 1–4: prove or disprove the plan cheaply.** Have a person read the three sites the tools could not: ikman's prices and posting form, riyasewana and patpat. Interview fifteen dealers, ten agents and twenty ordinary sellers and buyers. Put a prototype in front of people in Sinhala and Tamil. Test search on five thousand realistic ads in three scripts. Ask the payment gateways the written questions. Apply for the SMS sender IDs, because they take three weeks. If the interviews say people do not care about clarity and trust, I would change the plan then, when it costs nothing.
2. **Then build the MVP with Claude Code**, in small reviewed steps with tests on every change, in the order foundation, posting and moderation, search, then chat and trust. Build the plain parts plainly — posting, photos, search and chat are parity and take most of the effort — and put the care into the cheap parts that differentiate: the cost box, the reason on every decision, the facts on every seller, the warnings in chat.
3. **Before launch: fill the shelves by hand.** Sign thirty or more businesses in the three districts, load their stock for them, give them their numbers, and run a closed beta with their customers. Open to the public only with at least three thousand real ads and a review time under thirty minutes.
4. **Months 8–10: serve the people who will pay.** Lead inbox, bulk tools, shop pages, verification and reviews; then business plans and labelled boosts, each with a page proving what the money bought. Prices published before the first charge, and thirty days' notice of any change.
5. **Months 11–14: add intelligence where it has passed a test.** Drafts from photos, price guidance and AI-sorted moderation — in each language only if native readers rate it good enough — and inspection and finance through partners. Apps when the web experience has earned them.
6. **At every gate, let the numbers decide.** The two that matter most are the share of ads that receive a contact within seven days and the share of sellers who post a second time. If they rise, widen to the next district and category. If they do not, no feature will save it, and I would narrow further or stop.

**What I am least sure of.** Three things, stated plainly. The complaint evidence is one-sided: it comes mostly from unhappy paying sellers, and I could not read the forums where ordinary buyers talk. The main vehicle competitor is almost unknown to me. And the quality of search and AI in Sinhala and Tamil is unverified for every product on the market. Phase 0 exists to close exactly these three gaps, and I would not approve the build budget until it has.
