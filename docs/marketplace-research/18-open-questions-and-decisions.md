# 18 — Open questions and decisions

Version 1.0, 25 Nov 2026. Three lists: decisions only the owner can make, research gaps a person must close by hand, and the recommendations already made in this blueprint with what would change them.

## 0. Owner's decisions, 25 Nov 2026

The owner's answers, and how each was understood. Where a reading is an interpretation, it is marked; correct it here and the documents will follow.

| # | Answer given | Recorded as |
|---|---|---|
| D1 | Yes | **Decided.** Compete on trust and clarity |
| D2 | Yes | **Decided.** Vehicles, property, mobiles and electronics; Colombo, Gampaha, Kandy |
| D3 | "this is develop by claude code" | Development cost is not a constraint. **Still open:** money for running costs — hosting, SMS and WhatsApp codes, moderators, support — before revenue |
| D4 | "claude code" | **Decided.** Claude Code writes the code, the owner directs and reviews. **Still open:** who moderates ads and answers users |
| D5 | Domain available | **Decided.** Marketeka. A trademark check has not been done |
| D6 | No need | **Decided.** No lawyer or accountant for now. Questions Q19–Q28 stay open and the legal points in `06` stay unconfirmed |
| D7 | Laravel, React with Inertia | **Decided** (instead of Filament) |
| — | "front end text js" | **Decided: Next.js.** Confirmed by the owner on 26 Nov 2026 |
| D8 | "sql" | Read as **MySQL** (interpretation), instead of PostgreSQL |
| D9 | Start free; enable packages when it grows | **Decided.** No limits at launch; limits and packages are built as settings and switched on later with 30 days' notice |
| D10–D15 | Not answered | The recommendations below stand until changed |

## 1. Decisions for the owner

The original list, with the recommendations as first made; section 0 overrides it. Each has a recommendation so that work is not held up, and says what it blocks.

| # | Decision | Recommendation | Why | Blocks |
|---|---|---|---|---|
| D1 | **Is the positioning right?** Trust and clarity, not "more features" | Yes, subject to Phase 0 interviews | The best-evidenced weaknesses are about conduct (`04`) | Everything |
| D2 | **Launch focus** | Vehicles, Property, Mobiles & Electronics; Colombo, Gampaha and Kandy districts | 79% of ikman's ads are in these categories [V]; density beats coverage | Seeding, marketing, attribute work |
| D3 | **Budget and runway** | At least 18 months funded before Phase 1 | Revenue starts around month 10 and depends on traffic | Hiring, scope |
| D4 | **Team** | 2 full-stack developers, half-time designer and tester, plus moderators and support before the beta | Estimates in `15` assume this | Timeline |
| D5 | **Name and brand** | "Marketeka" as a working name; trademark and domain check in Phase 0 | The folder's name; not yet checked | Design, legal |
| D6 | **Legal counsel and accountant** | Engage both in Phase 0 | Data protection duties from 1 Jan 2027 [O]; payments; tax | Launch |
| D7 | **Back office technology** | Filament (faster) | Saves an estimated 4–6 weeks [A]; costs a second UI technology | Phase 1 |
| D8 | **Database** | PostgreSQL | Covers attributes, text, vectors in one place (`10` §3.3) | Phase 1 |
| D9 | **Free limits for private sellers** | 3 live vehicle ads, 3 property ads, 20 elsewhere | Separates dealers honestly; adjustable | Phase 2 |
| D10 | **Jobs category** | Not before R3 | Fraud and regulatory exposure [C][O] | Category tree |
| D11 | **Launch offer for businesses** | 12 months free for the first 300 verified businesses, later price published | Supply first | Sales |
| D12 | **Support promise** | Publish hours and reply targets only once staffed to meet them | A broken promise is worse than none | Staffing |
| D13 | **Proposed prices** in `13` §4 | Treat as hypotheses; decide after Q1 below | Competitor prices unknown | Phase 6 |
| D14 | **Native apps** | Not before R3 | A fast web app first | Phase 8 |
| D15 | **Protected payment** | Pursue the legal and gateway answers now; build only if both are yes | Highest-value blocked feature (`17`) | Phase 9 |
| D17 | **Which changes to a live ad are checked again** | Text, photos, fields and place go back to review; price, "negotiable" and contact choices show at once (added 28 Nov 2026, [A]) | A new price is the most common change and does not need a moderator; anything that changes what buyers read or see does. During review the ad is off the site | `SubmitDraft::reviewed()` names what counts; one function to change |
| D18 | **Approval by the risk rules** | Built, switched off at launch (flag `auto_approve`): every ad waits for a person, and the rules only sort the queue and say why (added 28 Nov 2026, [A]) | `08` §15 and the trust position promise a person reads ads; the rules are unmeasured on real Sinhala and Tamil ads. Switch on in the closed beta once the share of held ads that were fine is known (MODERATION.md §7) and the 5% sample of approved ads exists (K-2-19) | One flag in the back office, audited; the thresholds are in `config/risk.php` |
| D19 | **Severe removals and bans** | A removal under a severe rule suspends the account at once; a second moderator confirms or reverses the removal. Confirmed, the account stays suspended until someone with `users.ban` (administrators) bans it or lifts the suspension: the policy pack's "confirmed means a ban" is carried out by a person who may ban, since moderators may not (08 §10) (added 28 Nov 2026, [A]) | A ban is the heaviest decision and should never follow automatically from a moderator's click. **Open:** a suspended seller cannot sign in, so cannot appeal from the site; until a support screen exists, their appeal goes through support | `config/moderation.php` (`second_review_severities`); the member page |
| D20 | **The JavaScript budgets** (gate G1) | **Decided by the owner, 8 Dec 2026:** an attractive, modern design comes before the first budgets (130 KB home, 150 KB results and ad), and going over them for the design is accepted. The ceilings are now 170 KB home and 175 KB results and ad ([A], `apps/web/scripts/perf/budgets.mjs`): room for the design, and still a stop for a large slip such as a library pulled into every page. (Before: set the home page to 150 KB, added 1 Dec 2026, [A]) | React and Next.js alone take 128.5 KB, so 130 KB could not be met with any client-side feature; the design pass of 8 Dec left the ad page 0.1 KB under 150 KB. The real-phone check (Q32) still decides whether pages are fast enough (`apps/web/perf/RESULTS.md`) | G1; `npm run perf:weigh` |
| D21 | **The ad's address in the WhatsApp message** (K-4-04) | Name the ad by its title, without a link to it (added 3 Dec 2026, [A]) | We teach members that a link in a message is a risk: Marketeka never sends one (BR11), and chat warns on every link (K-4-05). A seller used to strangers sending marketeka.com links about their ads is easier to fool with a look-alike address. `06` §7 asked for the link; adding it back is one line in `RevealContactController` | Nothing |
| D22 | **A heading font** | **Decided by the owner, 9 Dec 2026:** Plus Jakarta Sans ExtraBold for English headings (page titles, the home page's titles, the brand name in the top bar). One file, English letters only, 11.9 KB, served by the website itself (SIL Open Font License, `apps/web/src/fonts`). Sinhala and Tamil pages keep the phone's fonts exactly as before and never download it; body text stays in the phone's fonts everywhere | The look the owner wants for about 12 KB, once per visitor. The Noto Sinhala and Tamil fonts measured in Phase 0 cost 212–339 KB and made the ad page slower (Q32); this file is a twentieth of that, not preloaded, and shown with a fallback sized to match | Weigh pages after a design change (`npm run perf:weigh`) |
| D23 | **The home page's band** | **Decided by the owner, 9 Dec 2026:** the home page opens on a deep teal band, edge to edge under the top bar: a line above the title, the title, the search, "Browse all ads" and "Post an ad free", and category icons floating in bubbles on wide screens. The top bar is the band's teal with white words until the page scrolls, then white with a soft shadow, as on every other page. Below the band the page is white | Modelled on a layout the owner liked elsewhere, in Marketeka's colours. Drawn in CSS (no image); the bar's change is a few lines in the early page script, not React, so no page weight. Text on the teal meets 4.5:1 | `apps/web/src/app/globals.css` (`.hero-band`, `[data-topbar]`), `app/[lang]/page.tsx` |
| D24 | **The site's colours** | **Decided by the owner, 9 Dec 2026:** the palette of a design the owner chose replaces the teal: deep navy for buttons, links, the mark and the foot (#111032, from its buttons), cream (#f7f3eb) and pale yellow (#fbeed0) panels (the category cards share one soft colour: the owner tried cream, mint and lime tiles and kept one), and its confetti (coral, yellow, green) on the home page's band. The band runs from the pale yellow through very light cream to almost white, with light stripes only (no dark). Dark mode: navy-black with a warm yellow for buttons. The app icons and the browser tab's icon are the navy "K" | Colours sampled from the owner's picture; text colours on the tiles darkened where the picture's were below 4.5:1. All pairs are tested in both themes (`lib/a11y/contrast.test.ts`). Semantic colours (verified green, caution amber, danger red) are unchanged | `apps/web/src/app/globals.css`; icons: `scripts/make_icons.py` |
| D25 | **The name** | **Decided by the owner, 9 Dec 2026:** the marketplace is **Marketeka** (formerly Kshanika), at marketeka.com. Sinhala: මාකටේකා; Tamil: மார்க்கெட்டேகா ([A]: spellings to confirm with native speakers). The mark is a white "M" on deep navy. Renamed everywhere in the code, the data packs and these documents; the repository's folder keeps its old name, and the Phase 0 spikes keep theirs as records | Still to do by the owner (K-0-15): the trademark search in Sri Lanka, registering marketeka.com and marketeka.lk, and the same handle on Facebook, Instagram, TikTok and YouTube | The names in `apps/web/src/i18n/dictionaries`, the API's language files and `data/policy`; the mark in `BrandMark.tsx` and `scripts/make_icons.py` |
| D26 | **An 800 px photo size** for the ad page | **Decided by the owner, 10 Dec 2026:** each photo is also kept 800 px on its longer side ("medium", about 60 KB), and the ad page offers it in `srcset` beside 480 px and 1280 px. Photos processed before it get it from `php artisan listings:photo-sizes` | The lab run of 9 Dec 2026 showed the ad page waiting on its first photo: a phone 412 px wide at 1.75× needs about 720 px and took the 1280 px size (about 190 KB). Medium cuts that download by about two thirds; sharper phones still take 1280 px (`apps/web/perf/RESULTS.md`) | Measure the ad page again (`npm run perf:lab`), then the real-phone check (Q32) |
| D27 | **The Marketeka mark on ad photos** | **Decided by the owner, 11 Dec 2026:** every photo a seller uploads from now on carries the name "Marketeka" over its centre, put there by the server as the photo is processed; the seller uploads and posts as before. Photos uploaded before stay exactly as they were. The look (40% opacity, 45% of the width, white with a soft shadow, on the 2048, 1280 and 800 px sizes but not the 480 px thumbnail) is a starting point [A], set in `apps/api/config/media.php`; `PHOTO_WATERMARK=false` turns it off for new uploads | The owner wants photos marked as on ikman.lk, so that they are not passed off elsewhere, and without staff touching any photo (BR6). The 2048 px master is marked too, since the public gets it (link previews, the sitemap); so no clean copy is kept, and a new look applies to new photos only | The posting form's photo step tells the seller (en, si, ta); `10` §8 |
| D28 | **A map pin on property and land ads, and Share on every ad** | **Decided by the owner, 11 Dec 2026:** a seller of a house, flat, land, commercial property, room or holiday rental can put a pin on a map while posting (the catalogue's `map_pin` field, optional); the ad page shows the **area** round it on a map with "Open in Google Maps". Every available ad gets a **Share** button (the phone's own share sheet; on a computer: copy the link, WhatsApp, Facebook). How many times an ad was seen stays for its seller only (My ads), not shown to buyers | Buyers of property and land ask "where exactly?" first. The exact spot is the seller's home or land, so buyers get the area only: the API moves the pin to the nearest point of a grid (0.005°, about 550 m) and sends a circle of 500 m that covers it (`apps/api/config/listings.php` `map`) [A]; the raw point is not in the page. The maps are drawn from map tiles with no map library or key: the ad page's map on the server with no script, the posting form's picker in about 5 KB. Tiles come from OpenStreetMap's servers (light use, with their credit) unless `MAP_TILES` names a tile service [A] | Watch the tile traffic: OpenStreetMap's servers are not for heavy use; before launch traffic, choose a tile service with a plan (`deploy/.env.example` `MAP_TILES`). Sinhala and Tamil wording of the new texts to check with native speakers [A] |
| D29 | **Ad details suggested from photos, self-hosted** | **Decided by the owner, 11 Dec 2026:** the posting form suggests a car's brand, model, body type and colour from the seller's photos, and what follows from the model (fuel, transmission), using an open model (SigLIP) running in our own container: no paid AI service, no key, no photo leaves the server. The seller checks every suggestion. K-7-04 brought forward in this smaller form; plan and build brief in `AI-PHOTO-SUGGESTIONS.md` | The owner saw ikman fill 7 of 13 fields from photos and asked for the same without paying OpenAI or Gemini. Zero-shot matching against the catalogue's own options needs no training data and no language test: the model only picks an option, shown in the seller's language from the catalogue. Which fields can be read, and what an option implies, are catalogue data (`vision_prompt`, `implies`), not code [A] | **Built 12 Dec 2026** (steps 1–6 of `AI-PHOTO-SUGGESTIONS.md` §12; changes in its §15), off by default. Left: the owner gathers 60–100 own or partner photos for the evaluation gate (§9), then `min_match` and the thresholds are set from it and the `ai` and `ai_suggestions` flags go on; no scraped photos. The `vision` image is not yet built in Docker [NV] |
| D30 | **The ad page: light grey page, white cards, no yellow behind the photos** | **Decided by the owner, 11 Dec 2026** (from an ikman ad page): the pale yellow panel (D24) round an ad's photos goes; the ad page's background is a light grey (#eef0f3), and the photos, the title and price, the details, the description, the map and the seller each sit in a white card. On phones the title's card no longer overlaps the photos | Each part of the ad stands apart; the photos are not framed in a colour that competes with them. A photo that is not 4:3 shows light grey at its sides, not yellow. Only the ad page changes: the rest of the site keeps D24's palette (`--page-tint`, `data-tinted-page`, `components/ad/panel.ts`) | Nothing |
| D16 | **Language for visitors who state no preference** (no cookie, and no en/si/ta in the browser's languages) | English for now (added 27 Nov 2026) | Many Sri Lankan phones are set to English whatever the user reads; the language switch is always visible. Set in `markets.default_locale` (API) and `DEFAULT_LOCALE` (`apps/web/src/i18n/config.ts`) | Nothing: one value in two places |

## 2. Research gaps to close by hand

These could not be read by automated tools on 25 Nov 2026. A person with a browser can close most of them in a few hours. Record the date and a screenshot for each.

### Competitors

| # | Question | Where | Why it matters |
|---|---|---|---|
| Q1 | ikman's current prices: Bump Up, Top Ad, Urgent, Featured; membership plan names, prices and limits; payment methods | Logged-in posting flow; helpcenteren.ikman.lk | Sets our pricing |
| Q2 | ikman: free photo limit, ad lifetime, stated review time, sort options, full district and city list | Same | Benchmarks |
| Q3 | ikman's posting form for cars, property and phones: every field and which are required | Logged-in posting flow | Checks our attribute lists (`07`). Draft to compare against: `data/catalogue/Marketeka-catalogue-v1-review.xlsx`, *Category fields* sheet (27 Nov 2026) |
| Q4 | riyasewana.com: everything — home page, filters, ad page, contact options, promotion prices, dealer features | The site (it blocked automated access) | The main vehicle competitor is almost unknown to us |
| Q5 | patpat.lk: categories, filters, ad page, promotion, how leasing is offered | The site | Finance model |
| Q6 | hitad.lk: results and ad pages | The site (server error on the day) | Completeness |
| Q7 | Facebook Marketplace in Sri Lanka today: listing form, filters, boosts, seller ratings | A logged-in account | The main free competitor is known only from 2021 press |
| Q8 | Google Play reviews (ikman, riyasewana, patpat) and Reddit threads from 2025–2026 | Play Store; r/srilanka | Tests the weaknesses we found no evidence for: search, stale ads, chat, language |
| Q9 | Structured data and hreflang on ikman pages | View page source | SEO benchmark |
| Q10 | Speed and accessibility of competitors | Run Lighthouse on five pages each | We currently cannot claim to be faster |

### Payments and messaging

| # | Question | Ask | Why |
|---|---|---|---|
| Q11 | Will the gateway support collecting money for third-party sellers (pay and collect)? Under what terms? | PayHere, WEBXPAY, DirectPay — in writing | PayHere lists multi-vendor platforms as unsupported [V] |
| Q12 | Does holding buyers' money need a Central Bank licence? | Lawyer; CBSL Payments and Settlements Department | Not verified |
| Q13 | Recurring billing: which plan, which methods, how failed charges are handled | Chosen gateway | PayHere's pages disagree on the Lite plan |
| Q14 | Refunds: time limit, whether fees are returned | Chosen gateway | Needed for our refund policy |
| Q15 | WEBXPAY online rates; a QR-capable gateway's full terms | WEBXPAY, OnePay, Payments.lk | Non-card path |
| Q16 | Bulk SMS price, sender-ID lead time, and whether OTP is delivered between 8 pm and 8 am | Dialog, Mobitel, an aggregator | OTP reliability |
| Q17 | WhatsApp authentication rate for a Sri Lanka-registered business; the eligibility rule | Meta or a provider | Figures came from a provider's documents, not Meta's page |
| Q18 | Has mobile number portability started? | TRCSL | Affects nothing in our design, but confirms it |

### Law and tax (for a lawyer and an accountant)

| # | Question |
|---|---|
| Q19 | The gazette appointing 1 Jan 2027: which parts of the data protection act start, and when do data-subject rights, marketing consent and penalties start? |
| Q20 | Are the rules on the Data Protection Officer, breach notice and cross-border transfer final? What instrument makes hosting in Singapore or India lawful? |
| Q21 | Are our proposed retention periods (`11`) acceptable? What must be kept for tax, and for how long? |
| Q22 | Does the Consumer Affairs direction (Gazette 2332/15) apply to private individuals selling used goods, or only to traders? Status of the seller registration scheme? |
| Q23 | Platform liability under the Online Safety Act and for unlawful ads (overseas jobs, medicines, alcohol, tobacco); what takedown times are expected? |
| Q24 | Rules for advertising pets and animals; knives and similar items; real-estate agent licensing |
| Q25 | Are non-refundable prepaid service credits free of payment-licence requirements? |
| Q26 | VAT and SSCL treatment of advertising services; the SSCL rate; invoice requirements |
| Q27 | Terms of use, privacy notice, posting rules and review rules — drafted or reviewed by counsel. **Posting rules drafted without counsel, 27 Nov 2026:** `data/policy/` (41 rule codes, prohibited and gated items, safety notices, moderation procedure); terms of use, privacy notice and review rules not yet drafted. **27 Nov 2026:** the website and back office can publish versioned terms and a privacy notice, and members accept each version (K-1-13). The texts themselves, in three languages, are still to be written |
| Q28 | Is device fingerprinting for fraud prevention acceptable, and what assessment is needed? |

### Technology (answered by Phase 0 tests)

| # | Question | Test |
|---|---|---|
| Q29 | Which search engine handles Sinhala, Tamil and romanised text best? | 5,000-ad spike in Meilisearch and Typesense. **Answered 26 Nov 2026: Meilisearch kept (owner agreed).** With the romanised key and the dictionary both engines found a relevant ad for 98–100% of 90 queries; without them, 82% (Meilisearch) and 89% (Typesense). Meilisearch needs `minWordSizeForTypos` set to 4 / 8. Limits: synthetic data not reviewed by native speakers; scale not tested. Results in `spikes/search/results/` |
| Q30 | Which AI models are good enough in Sinhala and Tamil for drafting and pre-screening? | Blind test with native readers |
| Q31 | Singapore or Bangalore? | Latency from Dialog, SLT-Mobitel and Hutch connections. **Started 11 Dec 2026:** a test tool (`spikes/latency`) that also covers Oracle's Mumbai, Hyderabad and Singapore regions. On SLT's fixed line, every region is within 12 ms of the others (medians 40–52 ms). On Mobitel's mobile data, Singapore is clearly better: median 131 ms and p90 156 ms, against 141–156 ms and 197–218 ms for Mumbai and Hyderabad. **Recommended [A]: Oracle Singapore (ap-singapore-1), with Singapore West as the equal alternative.** Dialog, Hutch and the evening peak were not tested. `spikes/latency/RESULTS.md` |
| Q32 | Do server-rendered React pages meet the performance budget on a mid-range phone? | Prototype of the ad page, measured. **Partly answered 27 Nov 2026:** byte budgets pass (JS 136 KB of 150, first photo 66–72 KB of 250, 10–11 requests of 30). Lab LCP on Lighthouse's slow-4G phone profile is 3.7–4.0 s against a 2.5 s target; React start-up causes the delay (1.9–2.4 s with JavaScript blocked). Use the phone's own fonts: Noto web fonts added 212–339 KB and made LCP worse. **Still open:** a check on a real mid-range Android phone over mobile data. Results in `spikes/ad-page/RESULTS.md`. **Measured on the real site, 1 Dec 2026 (K-3-19):** results and ad pages meet the byte budgets (JS 144.5 KB of 150; the first photo 179–208 KB of 250 after a new 1280 px photo size; 11–12 requests); the home page is 14 KB over its 130 KB JavaScript budget, which the framework alone nearly fills (D20). **Lab timings, 9 Dec 2026:** LCP 1.0–1.6 s on home pages; 3.2–3.8 s on results and ad pages, where the ad page waits on its 1280 px photo (an 800 px size was added on 10 Dec 2026, D26) and the results wait on a slow local search; CLS 0 after a fix. The laptop's CPU makes TBT look worse than a phone's [O]. The real-phone check is still the deciding one. `apps/web/perf/RESULTS.md` |
| Q33 | Do image tools strip GPS data by default? | Automated test |
| Q34 | The managed database's backup and point-in-time recovery terms | Written confirmation from the provider |
| Q35 | Is the location seed data accurate, and are the Sinhala and Tamil names right? | Review by native speakers. **Audited 27 Nov 2026** (`data/locations/`):<br>• 2,155 source rows; 25 delivery points excluded; 8 duplicates merged;<br>• 10 rows moved to the right district (e.g. Welikanda was listed under Galle);<br>• 21 bad coordinates removed;<br>• a few names in the source belong to another place (e.g. Diddeniya's Sinhala name is Deniyaya's);<br>• 2,122 places remain, 406 of them in the three launch districts.<br>Native-speaker review still open |

### Users (answered by Phase 0 interviews)

| # | Question |
|---|---|
| Q36 | Do sellers care about seeing cost and duration first, or is that only the Trustpilot group? |
| Q37 | Do buyers notice and use seller facts? Which facts matter? |
| Q38 | What do dealers and agents pay today, and what would make them add a second platform? |
| Q39 | Do people type romanised Sinhala in search boxes, or only in chat? |
| Q40 | Are the chat warnings understood in Sinhala and Tamil, and do they change behaviour? |

## 3. Assumptions the blueprint depends on

If any of these proves false, the document named must be revisited.

| # | Assumption | Revisit |
|---|---|---|
| A1 | A meaningful number of sellers and buyers value clarity and trust enough to try a second platform | `14`, D1 |
| A2 | Dealers and agents will add a second listing place if onboarding is done for them | `14` §3 |
| A3 | The owner has time to review and test what Claude Code writes | `10`, `15` |
| A4 | Most users are on phones (StatCounter's opposite figure is treated as unrepresentative) | `09`, `12` |
| A5 | Local conventions for vehicle and property ads are as described in `06` §13 | `07` |
| A6 | A funded runway covers 18 months | `15`, `16` |
| A7 | Moderators and support staff in three languages can be hired | `08`, `16` |
| A8 | Our proposed prices are in a sensible range | `13` |

## 4. Decision log — recommendations made in this blueprint

| # | Recommendation | Main reason | What would change it |
|---|---|---|---|
| R1 | Compete on trust and clarity, not feature count | Evidence in `04`; ikman is feature-complete [V] | Phase 0 interviews contradict it |
| R2 | Three categories, three districts first | Density; 79% of supply [V] | Supply partners concentrated elsewhere |
| R3 | No charges until R2; public price list from day one | No value before traffic; hidden-fee complaints [C] | — |
| R4 | No Jobs category before R3 | Fraud and legal exposure | Ability to staff gating |
| R5 | No payments between users until legal and gateway clearance | PayHere's stated position [V]; licensing unknown [NV] | Written clearance |
| R6 | Modular monolith on Laravel 13 | Small team; most needs first-party [V] | A much larger team |
| R7 | ~~Inertia public site~~ → Next.js over a Laravel API; Inertia + React for the back office | Owner's decision, 25 Nov 2026 | — |
| R8 | ~~PostgreSQL 18~~ → MySQL 8.4 LTS | Owner's decision, 25 Nov 2026 | — |
| R9 | Meilisearch behind an interface | Typo tolerance, facets, simple operations, MIT [V]. Confirmed by the Phase 0 spike, 26 Nov 2026 | A scale test at 1 million ads fails |
| R10 | Cloudflare + R2 + imgproxy | Colombo data centre; no egress fee [V] | — |
| R11 | DigitalOcean, region by test | Published prices; managed database [V] | Latency test; data-residency advice |
| R12 | WhatsApp OTP first, SMS fallback | About USD 0.002 [O]; feature phones 23% [O] | Meta pricing or policy change |
| R13 | PayHere first, behind an interface; QR through a second gateway | Fully published terms [V]; cash and transfer habits [O] | Q11–Q15 answers |
| R14 | Trust badges state facts; never "trusted seller" | Verified accounts were used for fraud in Singapore [V] | — |
| R15 | Staff cannot edit ads | "Changed my content", wrong phone number [C] | — |
| R16 | AI after a language test, always with a human step | Quality unverified [NV]; invented details at eBay [O] | Test results |
| R17 | Web app first; native apps in R3 | Cost; app-lag complaints about a competitor [C] | Strong evidence that users will not use a web app |
| R18 | Verification documents deleted 30 days after the decision | Minimise held identity data | Legal advice requires longer |
| R19 | Business plans as prepaid periods before automatic billing | Recurring billing needs a higher gateway plan [V] | — |
| R20 | 30 days' notice of price changes | Mercari's reversal [O] | — |

## 5. Suggested order for the next four weeks (Phase 0)

1. Confirm the readings in section 0; answer who moderates and what running budget exists.
2. Start the slow external items: sender IDs, WhatsApp Business account, gateway account and written questions Q11–Q15.
3. A person closes Q1–Q10 and records the findings in `_research-notes/`.
4. Interviews (Q36–Q40) while the prototype is drawn.
5. The four technical tests (Q29–Q32).
6. Review of categories, attributes and locations with native speakers (Q3, Q35).
7. Go / no-go note at gate G0, with this document updated.
