# 13 — Business model and monetization

Version 1.0, 25 Nov 2026. Labels as defined in `01-market-overview.md`.

**Read this first.** No reliable figure exists for the size of the Sri Lankan classifieds market or for competitors' revenue [NV], and ikman's current prices could not be read [NV]. This document therefore contains **no market-share or revenue forecast**. It gives the model, the unit costs that are known, proposed starting prices clearly marked as hypotheses, and the arithmetic to test them.

## 1. What the evidence says about making money in classifieds

| Finding | Source | Label |
|---|---|---|
| All four local platforms give the basic ad away | ikman, riyasewana, patpat, hitad | [V] |
| Local revenue lines: boosts (Top Ad, Bump Up, Urgent, Featured), memberships with shops, banners, job-staffing services, print bundles, finance leads | ikman, riyasewana, hitad, patpat | [V] |
| The only readable local promotion price: hitad "Top Seller", Rs. 500 for two weeks | hitad.lk/faq | [V] |
| Sellers resent charges they did not see coming, far more than the charges themselves | About 13 Trustpilot reviews of ikman | [C] |
| ikman reviewers report paying Rs. 4,400–14,600 for property and rental ads | Same reviews | [C] — reported by users, not confirmed prices |
| Mudah sells bumps, featured, urgent, highlight, a bump scheduler, prepaid credits and store tiers | mudah.my PRO Niaga guide | [V] |
| Craigslist charges a small flat fee only in spam-prone categories | craigslist.org | [V] |
| Where protected payments exist, the fee is moving to the buyer (eBay UK, Vinted) — and Mercari US reversed a buyer-only model within ten months | Notes C | [V]/[O] |
| Pure classifieds stayed profitable; holding inventory (OLX Autos) did not | TechCrunch, 2023 | [O] |
| Carousell cut staff twice before reaching profit in FY25 | Press | [O] |

## 2. Principles

1. **Free for private sellers, permanently.** Supply is the product. Charging private sellers would send them to riyasewana (free, unlimited vehicle ads [V]) or Facebook.
2. **Nothing is charged before traffic exists.** A boost on a site nobody visits is worth nothing, and selling it would break trust on day one. Payments arrive in R2.
3. **Every price is public, shown before the form, with dates and placement.** This is the differentiator, not a constraint.
4. **Money comes from businesses first.** Dealers, agents and shops get measurable value (leads) and can pay; private sellers buy the occasional boost.
5. **Paid placement is labelled and limited.** Organic results stay organic (BR8).
6. **No dependence on transaction fees** until a licensed payment partner and legal clearance exist (`06` §5).
7. **Prices change only with 30 days' notice** (BR9).

## 3. Revenue streams

| # | Stream | Who pays | Release | Dependency | Confidence |
|---|---|---|---|---|---|
| 1 | Boosts: Bump, Top ad, Urgent, Featured | Anyone | R2 | Traffic; a gateway | High — proven locally |
| 2 | Business plans (prepaid 1, 3, 12 months) | Dealers, agents, shops | R2 | Business tools (`BIZ-*`) | High — proven locally |
| 3 | Extra live ads beyond a plan's allowance | Businesses | R3 | Plans | Medium |
| 4 | Prepaid credits (bundles at a discount) | Businesses | R3 | Boosts | Medium — seen at riyasewana and Mudah |
| 5 | Directly sold banners and category sponsorship | Brands, banks, insurers | R3 | Meaningful traffic; a sales person | Medium |
| 6 | Partner leads: vehicle finance, insurance, inspection | Partners | R3 | Partnerships; consent flows | Medium — patpat shows the finance model exists locally |
| 7 | Lead-based pricing | Businesses | Future | Reliable lead tracking | Low for now |
| 8 | Protected-payment fee (pay and collect) | Buyers | Future | Licensed partner; legal clearance | Unknown — currently blocked |
| 9 | Partner API / data products | Enterprises | Future | Demand | Low |

Not planned: third-party programmatic advertising (slows pages and was complained about [C]); selling user data; charging for seller verification as a profit line (a small cost-recovery fee is possible).

## 4. Products and proposed starting prices

**All prices below are hypotheses [A] for testing, not market benchmarks.** They are set with one verified anchor (hitad: Rs. 500 for two weeks at the top) and must be revisited once a person has read ikman's and riyasewana's logged-in price pages (`18`, Q1). Prices would include any applicable taxes in the displayed figure.

### 4.1 Boosts

| Product | What the buyer gets | Proposed price [A] | Notes |
|---|---|---|---|
| **Bump** | The ad returns to the top of its category's "newest" order once | Rs. 150 | Entry product |
| **Top ad — 7 days** | One of at most two labelled slots above results for its category and district | Rs. 600 (general); Rs. 1,200 (vehicles, property) | Slots are limited; when full, the next start date is shown |
| **Urgent — 7 days** | An "Urgent" label and filter | Rs. 250 | |
| **Featured — 7 days** | A labelled row on the home page and category page | Rs. 2,000 | Few slots; mostly for businesses |
| **Scheduled bumps** | A bump daily or weekly at a chosen time | Price of the bumps, bought as a pack | Mudah's scheduler [V] |

Every boost has a results page: views, phone reveals and chats before and during the boost (`04`, "paid promotion gave few leads").

**Fair-delivery rule [R]:** if a boost cannot be delivered as sold (a slot error, an outage over a stated length), it is re-run or refunded automatically.

### 4.2 Business plans

| Plan | For | Proposed price [A] | Includes |
|---|---|---|---|
| **Business Free** | Any verified business | Rs. 0 | Verified badge, shop page, up to 10 live ads, basic statistics |
| **Business Plus** | Small shops, single agents | Rs. 3,000 a month | 50 live ads, 2 team members, lead inbox, bulk tools, 10 bumps a month |
| **Business Pro** | Car sales, agencies | Rs. 9,000 a month | 200 live ads, 6 team members, full analytics, scheduled bumps, 2 Top ads a month, priority support |
| **Enterprise** | Large dealers, developers | By agreement | Higher limits, feed/API import, account manager |

- Sold as prepaid periods with a discount for 3 and 12 months. No automatic renewal until the gateway plan that supports it is in place and the customer opts in (`PAY-06`).
- **Launch offer [R]:** all business features free for the first 12 months for the first 300 verified businesses. Reason: supply and proof matter more than early revenue; the offer has a named end date so the later price is not a surprise.
- Plan limits and prices are data (`plans.features`), so they can be tuned without a release.

### 4.3 What stays free for everyone

Posting, 10 photos, 60-day ads with free renewal, chat, favourites, saved searches and alerts, basic ad statistics, phone verification badge, reporting, support.

## 5. Unit costs we can state

| Cost | Figure | Label |
|---|---|---|
| Card payment fee (PayHere) | 3.30% on Lite (no monthly fee, LKR 200,000 monthly cap); 2.99% + LKR 3,990 a month on Plus; 2.69% + LKR 9,990 a month on Premium | [V] |
| LANKAQR | Capped at 1%; no merchant fee up to LKR 5,000 since 6 Apr 2026 | [O] |
| OTP by WhatsApp | About USD 0.002 | [O] |
| OTP by SMS | LKR 0.60–1.10 | [V] |
| Hosting at launch | About USD 150 a month lean; about USD 450 with headroom | [A] from verified unit prices |
| AI draft / pre-screen (R3) | About USD 0.74 / 0.51 per 1,000 ads on the cheapest models | [A] |
| Image storage | USD 0.015 per GB-month, no egress fee | [V] |
| VAT | 18% once turnover passes LKR 60 million a year | [O] |
| SSCL | Applies above LKR 36 million a year; rate not confirmed in this research | [O]/[NV] |

Worked examples:

- A Rs. 150 bump paid by card on PayHere Lite costs Rs. 4.95 in fees; on LANKAQR nothing (under Rs. 5,000).
- **When to move from PayHere Lite to Plus:** Lite stops at LKR 200,000 a month, so the move is forced at that volume. At LKR 200,000 the fee is Rs. 6,600 on Lite and Rs. 9,970 on Plus; Plus is the cost of growing past the cap, not a saving.
- Infrastructure is small beside people. **The dominant cost is staff**: moderators and support in three languages, which the trust promises require. This is why R2 revenue targets are framed against total running cost, not hosting.

## 6. Break-even arithmetic (a tool, not a forecast)

Let monthly running cost be **C** (staff + infrastructure + messaging + tools). Let:

- **b** = paying businesses, at an average of **p** rupees a month;
- **n** = boosts sold a month, at an average of **q** rupees;
- **f** = payment fee rate (about 3%).

Monthly contribution ≈ (b × p + n × q) × (1 − f). Break-even when this equals C.

Illustration only, with made-up inputs to show the shape: if C were Rs. 1,500,000, p Rs. 5,000 and q Rs. 400, then 200 paying businesses and 1,300 boosts a month would give about Rs. 1,474,000. The owner should replace C with the real staffing plan and treat b and n as targets to be earned, not predictions.

What the arithmetic shows regardless of inputs: **a few hundred paying businesses matter more than thousands of private boosts.** That is why the dealer and agent tools (R2) come before AI (R3).

## 7. Why this does not damage the user experience

| Risk to users | Safeguard |
|---|---|
| Paid ads bury free ads | At most two Top slots per results page; all labelled; organic order untouched |
| Surprise fees | Price page from the MVP; cost box at step 1 of posting |
| Pressure selling | No calls without consent (BR10); no pre-selected paid options at checkout |
| Paid badges mistaken for trust | Trust badges describe verified facts and cannot be bought; a plan gives tools and capacity, never a "trusted" label |
| Clutter | No third-party ad networks |
| Arbitrary price rises | 30 days' notice; old price honoured for prepaid periods |

## 8. Pricing questions to test, in order

1. Read competitors' real prices by hand (ikman boosts and memberships; riyasewana Top Ads and Bump Ups).
2. Interview 15 dealers and agents: what they pay now, what they would pay for, what proof they want.
3. After launch: offer boosts free with a displayed "normal price" for a month, and measure uptake and results before charging.
4. Test price points per category group; vehicles and property can carry more than general goods.
5. Review plan limits against real usage after three months.

## 9. Compliance notes for billing

- Order summary before payment and a receipt after it [O, CAA direction].
- Invoice tax lines switchable by date, since thresholds changed on 1 Jul 2026 [O].
- A published refund policy, written after confirming the gateway's refund terms [NV].
- PayHere does not onboard some merchant types (gems and jewellery, dating, astrology) [V]; this limits our gateway choice only if we sold to ourselves in those lines, which we do not. It does not stop free ads in those categories.
- Prepaid credits (R3): confirm with a lawyer that non-refundable, non-transferable service credits need no payment licence [NV].

## 10. What would change this model

| If we learn that… | Then… |
|---|---|
| A gateway and a lawyer confirm pay-and-collect is permitted | A buyer-paid protection fee becomes the most valuable stream, tested first in phones under a price cap (the Gumtree pattern [O]) |
| Dealers will not pay for plans but will pay per lead | Move stream 7 forward; build reliable lead tracking |
| Boost uptake by private sellers is negligible | Simplify to one boost product and focus sales on businesses |
| ikman's prices are far above ours | Keep ours low and public; that is the message |
| ikman's prices are far below ours | Revisit section 4 before launch of R2 |
