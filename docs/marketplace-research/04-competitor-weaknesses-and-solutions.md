# 04 — Competitor weaknesses and our solutions

Research date: **25 Nov 2026**. Labels as defined in `01-market-overview.md`. Raw evidence with quotes and URLs: `_research-notes/B-user-complaints.md`.

## 1. Read this first — how strong the evidence is

- Almost all complaint evidence is about **ikman.lk**: about 60 of its 102 Trustpilot reviews (TrustScore 2.0) and 10 App Store reviews.
- **No complaints were found for riyasewana, patpat or hitad.** Their review pages do not exist or could not be read. That is missing evidence, not proof that users are happy.
- **Reddit and Google Play review text could not be read.** These hold most everyday buyer feedback, so buyer-side problems are under-represented.
- Trustpilot reviewers are self-selected and mostly unhappy paying advertisers.
- Counts below mean "reviews we read that raise this", never "share of ikman users".
- Feature ids (for example `TRS-02`) refer to `FEATURE-CATALOG.md`.

## 2. Comparison table

Priority: **P1** = in the MVP, **P2** = release R2, **P3** = release R3 or later.

| Existing Problem | Competitor | User Impact | Our Proposed Solution | Competitive Advantage | Priority |
|---|---|---|---|---|---|
| Fee and ad duration not shown before the ad is written. [C] About 13 reviews to Oct 2026: "Nothing about a fee mentioned before."; "they never told me how long it would be published." Mostly property and rental ads | ikman.lk | Seller writes the ad, then meets a charge of thousands of rupees; feels tricked; some pay and feel cheated when the ad expires | A public price list, and a cost-and-expiry box at the **first** step of posting: "This ad is free. It runs 60 days, until 24 Jan." Paid options show price, start, end and placement before payment (`PAY-01`, `LST-04`) | The seller never meets a surprise. This also meets the CAA direction on transparent prices [O] | P1 |
| Ads rejected, edited, re-categorised or removed without a clear reason. [C] About 17 reviews, 2020 – Aug 2026: "They Reject without ads without any valid reasons." | ikman.lk | Seller cannot fix what was wrong; paid ads are lost; trust in the platform falls | Every decision carries a **rule code**, a plain sentence in the seller's language, and a "fix and resubmit" button. Staff never edit a seller's words; they send it back. One-tap appeal to a second moderator (`TRS-02`) | Sellers know where they stand. Fewer support calls | P1 |
| Wrong contact number shown on a live ad. [C] 2 reviews (Dec 2023, Oct 2026) | ikman.lk | Buyers cannot reach the seller; paid ad wasted | Contact numbers on an ad can only be numbers the account has verified by OTP; staff cannot change them (`MSG-02`) | No such error is possible | P1 |
| Scam and fake ads; "anyone can put an advertisement and cheat buyers" [C] about 12 reviews. Police warnings name ikman, Facebook and WhatsApp for advance-payment scams [O] (31 Dec 2025) | ikman.lk, Facebook Marketplace | Buyers lose Rs. 5,000–20,000 advances; the whole category becomes distrusted | Layered: risk rules at posting (new account + high-risk category + price far below the category median → held for review); trust facts on every seller; warnings in chat when advance payment is mentioned (`TRS-03`, `TRS-05`, `MSG-04`) | Buyers see who they are dealing with before they call | P1 |
| Sellers receive fake or AI-edited payment receipts. [O] Police notice, 11 Oct 2026 (WhatsApp, Messenger) | Any online sale | Seller hands over goods and is never paid | When an image is sent in chat, or words such as "slip", "deposited", "transferred" appear in any of the three languages: "Check your bank balance, not the screenshot." A seller safety page with the police advice (`MSG-04`, `BUY-07`) | We protect sellers too; no local platform was seen doing this [NV for others] | P1 |
| Third-party delivery scam on building materials. [O] Police, 17 Aug 2026, naming ikman and Facebook Marketplace | ikman.lk, Facebook Marketplace | Buyer pays a scammer for goods a real dealer delivered | Category-specific warning on building-material ads and chats: "Pay only the business that delivers, to its own account." Verified-business badge for dealers (`BUY-07`, `BIZ-01`) | Targeted, current advice where the scam happens | P1 (warning), P2 (badge) |
| No way to rate or review a seller. [C] 2 reviews; ikman's reply confirmed the feature does not exist (Sept 2026) | ikman.lk | Buyers cannot tell a good dealer from a bad one; good sellers get no credit | Reviews allowed only between two accounts that exchanged messages or a phone reveal on that ad; seller can reply; fraud controls on reviews (`TRS-06`) | A confirmed gap in the market leader. Also asked for by the CAA direction (no fake reviews) | P2 |
| Support hard to reach; refunds take weeks. [C] About 15 reviews; refunds of about a month | ikman.lk | Paying sellers feel ignored; some complain to the Consumer Affairs Authority | Support by WhatsApp and phone with stated hours and a stated first-reply target; a ticket number on every request; refund rules published and a refund decided within a stated number of working days (`PAY-12`) | Honest, measured service is a selling point in itself | P1 (support), P2 (refunds) |
| Paid promotion gave few leads, or was not shown where promised. [C] 3–4 reviews | ikman.lk | Seller feels the money was wasted | Each paid boost has a receipt page showing where and when it ran, with views, phone reveals and chats before and during it (`BIZ-04`, `PAY-02`) | Proof of delivery for every rupee | P2 |
| Upselling calls from the platform's own staff. [C] 3 reviews: "keeps calling you three four times a day" | ikman.lk | Sellers feel harassed | No sales calls without a recorded opt-in; marketing consent kept per channel (`ACC-06`, `NTF-06`). Required by the PDPA for direct marketing in any case [O] | Respect, and legal compliance | P1 |
| Phone numbers on ads harvested for SMS marketing. [C] 2 reviews, 2020–2021 (weak evidence) | ikman.lk (as reported) | Sellers get spam | Number hidden until a signed-in or rate-limited reveal; seller may choose chat-only; reveals logged; bot protection on the reveal (`MSG-02`) | Seller privacy by default | P1 |
| iPhone app lag, overheating and freezing. [C] 6 of 10 App Store reviews, 2022 – Feb 2024; none newer shown, so it may be fixed | ikman app | Users give up | A light web app first, with a performance budget enforced in the build; native apps only after the web is fast (`PLT-01`, `PLT-02`) | Works well on cheap phones and slow data | P1 |
| Heavy third-party advertising in the app. [C] 1 review (Jan 2025) | ikman app | Clutter; slower pages | No third-party ad networks in MVP or R2; later only directly sold banners in fixed slots (`PAY-07`) | A cleaner, faster page | P1 |
| Site blocked for Sri Lankans abroad. [C] 5 reviews (2022, 2023) | ikman.lk | People abroad cannot sell property or vehicles at home | No country block; bot defence by behaviour, not geography; email sign-in for foreign numbers; card payment in LKR by foreign cards (`ACC-03`) | A served group nobody targets: owners abroad | P1 |
| Fake job ads asking for payment. [C] 3 reviews (2023–2025). SLBFE: most social-media overseas-job ads it investigated were fake [O] | ikman.lk; social media | Job seekers lose money | No Jobs category at launch. When added: overseas jobs only with SLBFE licence and approval number, checked by staff (`TRS-04`) | We do not carry the riskiest category until we can police it | P1 (exclude), P3 (gated) |
| Misleading rental and property ads; the price differs on the phone. [C] 3–4 mentions | ikman.lk; social media | Wasted visits; distrust of agents | Required fields for property (price, deposit months, who is advertising: owner or agent); "agent" label; report reason "price different from the ad" feeding the seller's record (`LST-14`, `TRS-01`) | Structured honesty; agents who behave are visibly better | P1 |
| Duplicate ads from several accounts. [C] One review (Jul 2021) — weak | ikman.lk | Results cluttered; private sellers pushed down | Same-account duplicate check at posting (text and image fingerprint); cross-account detection later (`LST-09`, `AI-04`) | Cleaner results | P1 basic, P3 full |
| Used-vehicle fraud: odometer rollback, forged papers. [O] Trade-body warning, 2021; no site named | Used-vehicle market | Buyers overpay | Vehicle ads ask "Is the seller the registered owner?"; a transfer checklist with the 14-day rule [O]; partner inspection later (`LST-14`, `BUY-06`) | Useful guidance now; a real check later | P1 (guidance), P3 (inspection) |
| Search and navigation "need more work". [C] One mild remark (Feb 2023) — weak | ikman app | Minor | Typo-tolerant search in three scripts and romanised spelling (`SRC-01`, `SRC-02`) | A possible edge, **unproven** until tested on real text | P1 |

## 3. The brief's list — what has evidence and what does not

The brief asked about 25 possible weaknesses. This table says honestly which ones the research supports. "No evidence found" does not mean the problem is absent; the two richest sources were unreadable.

| Possible weakness | Evidence found? |
|---|---|
| Poor user experience | Partly: app redesign disliked (1 review, Mar 2026) |
| Complicated ad posting | No evidence found. Posting form is behind login [NV] |
| Weak search / irrelevant results | One mild remark only |
| Poor filtering | No evidence found |
| Fake advertisements | **Yes** — repeated reviews and police warnings |
| Scams and fraudulent sellers | **Yes** — repeated reviews and police warnings |
| Duplicate advertisements | One review (2021) |
| Spam | Indirect only (scam "gigs" in reviews) |
| Lack of seller verification | **Yes** — repeated reviews |
| Poor buyer–seller communication | No evidence found |
| Slow responses | Only about ikman's own support, not sellers |
| Lack of transparency | **Yes** — fees, duration, moderation reasons |
| Poor ad quality | No evidence found |
| Outdated listings | No evidence found |
| Lack of price transparency (promotion prices) | **Yes** — repeated reviews; prices also unreadable on public pages |
| Poor mobile experience | **Yes, dated** — iPhone app lag to Feb 2024 |
| Difficult ad management | Partly: ads that could not be updated (1–2 reviews) |
| Unclear paid promotion pricing | **Yes** |
| Insufficient seller analytics | No complaint found; analytics is a members-only benefit on ikman [V] |
| Weak business seller tools | One business-plan user reported daily delisting (Dec 2024) |
| Poor customer support | **Yes** — repeated reviews |
| SEO limitations | None found; ikman's SEO is a strength [V] |
| Missing automation | Not something users complain about; no evidence |
| Missing AI capabilities | No AI features seen on any local platform's public pages [NV]; not a user complaint |
| No seller ratings | **Yes** — confirmed by ikman |

## 4. What follows from this

1. **Six weaknesses have strong evidence**: hidden fees and durations, unexplained moderation, slow support, scam ads, no seller verification, and no ratings. Five of the six are fixed by rules and wording more than by code. They are in the MVP, apart from ratings (R2) which need activity to be meaningful.
2. **Several things commonly assumed about ikman have no evidence here**: bad search, outdated listings, poor chat, language problems. We do not build our message on them. We will test our own search and stale-listing handling because they are good practice, not because a competitor was shown to fail.
3. **Seller-side safety is a new, current need** (fake receipts, Oct 2026). Addressing it is cheap and visibly useful.
4. **The solutions are promises about behaviour** (answer within a stated time, give a reason, show the price first). They cost staff time, not development time. `16-risk-analysis.md` treats the staffing cost of these promises as a risk.
