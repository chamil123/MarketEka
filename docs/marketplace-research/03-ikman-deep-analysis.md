# 03 — ikman.lk deep analysis

Research date: **25 Nov 2026**. Labels as defined in `01-market-overview.md`. Full raw notes and every URL: `_research-notes/A-sri-lanka-competitors.md` §1 and `_research-notes/B-user-complaints.md` §2.

## 1. Ownership and scale

| Item | Finding | Label |
|---|---|---|
| Operator | Saltside Technologies AB — ikman.lk/en/terms | [V] |
| Parent's other markets | Tonaton (Ghana) sold to Jiji in 2022; Bikroy (Bangladesh) sold to Jiji in May 2026 | [O] intellinews, Daily Star |
| Live ads | About 363,000 (sum of the 15 homepage category counts) | [V] |
| Job-seeker profiles | "over 964,000 profiles" — ikman.lk/en/jobs | [V] |
| Traffic | Semrush estimate 3.15 million visits in Oct 2026; 41.65% direct | [O] estimate |
| Launch year | Wikipedia gives both 2012 and 2013 | [O] |

## 2. Supply by category [V]

| Category | Ads | Share |
|---|---|---|
| Vehicles | 85,840 | 23.6% |
| Property | 69,547 | 19.2% |
| Mobiles & Tablets | 68,070 | 18.7% |
| Electronics | 62,027 | 17.1% |
| Home & Garden | 19,331 | 5.3% |
| Services | 15,446 | 4.3% |
| Business & Industry | 13,923 | 3.8% |
| Jobs | 10,325 | 2.8% |
| Animals | 6,500 | 1.8% |
| Hobby, Sport & Kids | 5,764 | 1.6% |
| Fashion & Beauty | 3,468 | 1.0% |
| Education | 1,463 | 0.4% |
| Essentials | 579 | 0.2% |
| Agriculture | 563 | 0.2% |
| Other | 501 | 0.1% |

Inside Vehicles the largest groups are Auto Parts & Accessories (26,417), Motorbikes (25,939), Cars (10,671) and Rentals (8,144) [V]. Cars are a small part of "vehicles" by count; parts and motorbikes are the volume.

## 3. Product walk-through

### Sign-in and posting

- Four sign-in methods: mobile OTP, Google, Facebook, email [V].
- Posting requires login and is free; boosts are offered "at the end of the posting process" [V] (ikman.lk/en/boost-ad).
- The terms let ikman change an ad's title "for editorial purposes" and refuse images [V].
- Photo limit, required fields, review time and ad lifetime: [NV] (behind login or on the unreadable FAQ site).

### Finding ads

- Listing pages show Location, Sort, Category and Save search controls; 25 ads a page [V].
- Vehicle filters named on the page: brand, model, year, price, condition; condition values Used, Brand New, Reconditioned, Import [V].
- Location is district then city or area, one slug in the URL [V].
- Ad cards show photo count, title, key attributes, MEMBER label, place, price and age; FEATURED, Top ad and Bump up labels were seen [V].

### The ad page [V]

- Title, price, date, place, **view count**, category attributes, description.
- Seller block: shop name, MEMBER badge, "Member since".
- Contact: masked number with "Click to show phone number", Chat, WhatsApp, call and SMS icons.
- "Boost this ad" and "Report this ad".
- A safety box: support never messages in chat; do not share OTPs or card details; no delivery service.
- Long breadcrumbs and related links by condition, place and price.

### Paid products

| Product | Confirmed | Price |
|---|---|---|
| Bump Up, Top Ad, Urgent, Featured Ads, scheduled boost | [V] ikman.lk/en/boost-ad | [NV] |
| Membership: more images, own shop, buyer-interest tracking, verified-seller and member badges, promo codes, analytics, automatic re-post, dedicated support | [V] ikman.lk/en/membership | [NV] |
| Banner advertising | [V] page exists | [NV] |
| ikmanJOBS staffing service and profile database | [V] | [NV] |
| "ikman Safe Buy" for electronics (holds money until receipt) | [V] mentioned on the safety page; mechanics not read | [NV] |
| Delivery | "ikman no longer offers delivery" | [V] |

Old prices found in search snippets (Top Ad Rs. 599, Bump Up Rs. 200) are years old and are **not** used anywhere in this blueprint.

### SEO [V unless marked]

- Three language trees (`/en/`, `/si/`, Tamil link).
- URL pattern `/en/ads/{location}/{category}/{brand}/{model}`, plus condition and year facets.
- Titles carry counts and place names.
- Category pages carry editorial text and a four-question FAQ.
- HTML sitemap; separate content sites motorguide.lk, propertyguide.lk, blog.ikman.lk.
- Structured data and hreflang: [NV].

## 4. Strengths — do not underestimate

| Strength | Evidence | What it means for us |
|---|---|---|
| Liquidity | 363,000 live ads [V] | A buyer finds something; a seller gets calls. This cannot be copied, only earned |
| Direct traffic | 41.65% direct in the Semrush estimate [O] | People type the name. Brand habit is strong |
| SEO depth | Location × category × brand × model pages in three languages [V] | We will not outrank it on head terms for a long time |
| Complete feature set | Chat, WhatsApp, saved search, favourites, apps, memberships [V] | "More features" is not a strategy against it |
| Trilingual | Sinhala and Tamil sites [V] | Trilingual is the entry ticket, not a differentiator |
| Some users are satisfied | "Ikman is the best and only reliable market place in Sri Lanka" (App Store, 17 Mar 2023) [C] | The complaints below come from a self-selected group |

## 5. Weaknesses with evidence

All items here are **[C] user complaints** from Trustpilot (about 60 of 102 reviews read; TrustScore 2.0) and the App Store, plus official warnings. Counts are "reviews read that raise the theme", not statistics about ikman. Trustpilot reviewers are mostly paying advertisers who were unhappy.

| # | Weakness | Evidence | Strength of evidence |
|---|---|---|---|
| 1 | Moderation without reasons: ads rejected, edited, re-categorised or removed | About 17 of ~60 reviews, 2020 – Aug 2026. "They Reject without ads without any valid reasons." (14 Mar 2025) | Strong, repeated, recent |
| 2 | Support hard to reach; refunds slow | About 15 reviews. Refund after about 28 days (26 Jun 2024) | Strong, repeated |
| 3 | Fees and ad duration not shown before posting | About 13 reviews to Oct 2026. "Nothing about a fee mentioned before." (12 Oct 2026); "they never told me how long it would be published." (12 Aug 2023). Concentrated in property and rental ads, Rs. 4,400–14,600 as reported by reviewers | Strong, repeated, recent |
| 4 | Scam and fake ads; sellers not verified | About 12 reviews, plus police warnings naming ikman (31 Dec 2025, 17 Aug 2026) | Strong |
| 5 | No seller ratings | 2 reviews; ikman's reply confirmed the feature does not exist (Sept 2026) | Confirmed gap |
| 6 | iPhone app lag, overheating, freezing | 6 of 10 App Store reviews, Aug 2022 – Feb 2024; none newer shown | Medium; may be fixed |
| 7 | Upselling calls from ikman staff | 3 reviews. "keeps calling you three four times a day" (26 Dec 2024) | Weak to medium |
| 8 | Site blocked for Sri Lankans abroad | 5 reviews (Apr 2022, Dec 2023); ikman said one case was resolved | Medium, dated |
| 9 | Paid promotion gave few leads or was not shown as promised | 3–4 reviews | Weak to medium |
| 10 | Wrong contact number shown on a live ad | 2 reviews (Dec 2023, Oct 2026) | Weak |
| 11 | Phone numbers on ads harvested for SMS marketing | 2 reviews of another site, 2020–2021 | Weak, dated |
| 12 | Fake job ads asking for payment | 3 reviews, 2023–2025 | Medium |
| 13 | Heavy third-party advertising in the app | 1 review (31 Jan 2025) | Weak |

### Themes in the brief for which **no evidence was found**

Outdated or sold listings still shown; Sinhala or Tamil language problems; poor chat; dealer ads crowding out private sellers (one indirect review only); irrelevant search results (one mild remark). These may be discussed on Reddit and Google Play, which could not be read. They are **untested, not disproved**, and this blueprint does not claim them as ikman weaknesses.

## 6. The "strictness paradox"

Sellers say honest ads are rejected without a clear reason, and other reviewers say scam ads get through. Both can be true at once if moderation judges the **content of the ad** and not **who is posting** [A, our reading of notes B §4]. This points to a different moderation design, not simply a stricter one:

- judge risk from the account (age, verification, history, device) as well as the ad;
- give every decision a named rule and a way to fix it;
- never change a seller's ad silently.

## 7. Strategic read

1. **We cannot beat ikman on breadth, traffic or head-term SEO in the first two years** [A]. Any plan that depends on that is not credible.
2. **We can beat it on conduct**: what the seller is told about cost and duration, how moderation explains itself, how fast a human answers, and what a buyer can see about a seller. These are cheap to build and are the most repeated complaints.
3. **Trust features change the buyer's choice only if supply exists.** So supply comes first, from sellers who lose nothing by posting in two places: dealers and agents with many listings, and private sellers given a faster posting flow.
4. **ikman's ownership position is worth watching** [O/NV]: its parent now operates one market. A sale or a strategy change is possible and cannot be predicted.

## 8. What a person should check by hand

1. Boost and membership prices, plan names and payment methods (logged-in posting flow; FAQ site).
2. Free photo limit, ad lifetime, stated review time, sort options.
3. The full posting form for cars, property and phones (fields, required flags, steps).
4. Page source for structured data and hreflang.
5. Google Play reviews and Reddit threads from 2025–2026, to test the themes in section 5 that had no evidence.
