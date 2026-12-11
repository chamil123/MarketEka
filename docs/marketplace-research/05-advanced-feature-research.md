# 05 — Advanced feature research

Research date: **25 Nov 2026**. Labels as defined in `01-market-overview.md`. Evidence: `_research-notes/C-international-marketplaces.md` (who has shipped what) and `_research-notes/E-technology.md` (prices, language support). Feature ids refer to `FEATURE-CATALOG.md`. Releases: **MVP**, **R2**, **R3**, **Future** (see `08-product-requirements-document.md`).

## 0. Three rules used to judge every feature

1. **Does it fix a problem with evidence?** (`04-competitor-weaknesses-and-solutions.md`.) If not, it waits.
2. **Does it work in Sinhala and Tamil?** No current AI model has a published quality figure for either language [NV]. The only benchmark found (SinhalaMMLU, 2024-generation models) put the best model at 67.65% [O]. Every AI feature is therefore "assist and check", never "decide alone".
3. **What does it cost to run for ever, not to build once?** Running costs below are our estimates from published unit prices and are marked **[A]**.

Complexity: **L** low (days), **M** medium (weeks), **H** high (months or partner-dependent).

## A. AI-powered marketplace

Cost basis [A]: a listing with 3 photos is about 5,400 input and 400 output tokens for a draft, and about 4,600 input and 100 output tokens for moderation (notes E §6.2). At the cheapest current tier ($0.10 in / $0.50 out per million tokens) that is about **$0.74 per 1,000 listings** for drafts and **$0.51 per 1,000** for moderation. Mid-tier models cost about 20 times more.

| Feature | Seen at | Practical? | Complexity | Running cost [A] | Business value | Release |
|---|---|---|---|---|---|---|
| Listing draft from photos: title, category, attributes, description (`AI-01`) | eBay, Mercari, Kleinanzeigen, OLX, Meta [V/O] | Yes, as a draft the seller checks. eBay's first version invented details [O], so a review step is mandatory | M | About $0.74 per 1,000 listings (cheap tier) | High: OLX reports 35–55% less posting time [V]. Posting is where new sellers drop out | R3 |
| Description and title suggestions (text only) | Same | Yes; part of `AI-01` | L | Smaller than above | Medium | R3 |
| Category detection | Same | Yes. A simple text classifier trained on our own listings may beat an LLM for cost; start with the LLM | L–M | Included in `AI-01` | Medium: fewer mis-filed ads, less moderation | R3 |
| Image analysis and quality check: blur, dark, screenshot, phone number written on the image (`AI-02`) | AutoTrader (image ordering) [V] | Blur and darkness need no AI (image statistics). Text-in-image needs OCR or a vision model | M | Blur/dark: none. Vision check: shares the `AI-01` call | Medium: better photos sell; numbers in images are how sellers dodge contact rules | R3 |
| Price guidance from comparable listings (`AI-03`) | eBay, Mercari, Meta, Kleinanzeigen; Mudah and KBB for cars [V/O] | Only with enough data. Use plain statistics (median and range of similar live and sold ads). Show as guidance; never set a price for the user (OLX's rule [V]) | M | None beyond our database | High for vehicles and phones — but **needs volume first** | R3, per category when at least 30 comparables exist |
| Market price comparison on the ad page ("priced below similar ads") | Mudah, AutoTrader US [V/O] | Same dependency as above | M | None | High for buyers; also a scam signal | R3 |
| Duplicate detection (`LST-09`, `AI-04`) | — | Yes. Perceptual image hash plus text similarity; no LLM needed. Embeddings only if hashes miss too much | M | Negligible | Medium: cleaner results | MVP (same account), R3 (across accounts) |
| Scam detection in ads and chat (`TRS-03`, `AI-05`) | OLX "chat protection", Carousell filters [V/O] | Rules first: keywords in three languages, links, price outliers, account age, velocity. An LLM pre-screen later, **with humans deciding**: one study found AI safety behaviour weaker in Sinhala [O] | Rules L–M; AI M | AI: about $0.51 per 1,000 listings | High | Rules MVP; AI R3 |
| Seller risk scoring (`TRS-09`, `AI-10`) | Not confirmed anywhere in this pass [NV] | Start as a transparent points system from rules. A trained model needs months of labelled outcomes we do not have | M then H | None | High later | Rules R3; model Future |
| Buyer assistance: suggested questions to ask the seller | Meta [O] | Yes; fixed per-category question lists need no AI | L | None | Medium | R2 (static lists) |
| Natural-language search ("automatic car under 5 million in Kandy") (`AI-07`) | OLX, eBay, Avito (testing) [O] | Technically yes: an LLM turns the sentence into our own filters. Sinhala and romanised input quality unknown [NV] | M | Per query; cache common queries | Unproven. Filters do the same job for people who use them | R3 as an experiment |
| Conversational search assistant | OLX CompassGPT/AutoGPT, eBay [O] | Expensive per session; value unproven outside very large catalogues | H | High per session | Low for us now | Future |
| Recommendations (`AI-08`) | Standard | "Similar ads" by category, price band and place needs no ML. Personalised ranking needs behaviour data | L then M | None | Medium | MVP simple; R3 behavioural |
| Smart buyer–seller matching ("3 people saved a search matching your ad") | patpat alerts [V], hitad SMS alerts [V] | Yes; it is saved-search alerts seen from the seller's side | L | Notification cost | Medium: shows sellers that demand exists | R2 |
| Translation between Sinhala, Tamil and English (`AI-06`, `LST-13`) | Not confirmed elsewhere [NV] | Google NMT covers both languages at $20 per million characters after 500,000 free a month [partly verified]. Quality on colloquial ads unknown. Show as "machine translated", on demand, cached | M | A 600-character ad to two languages ≈ $0.024 once | Potentially high for Tamil-speaking buyers; **must be tested with native readers** | R3 |
| AI customer support (`AI-09`) | Gumtree Australia [O] | Not before we have real tickets to learn from; a wrong answer about money is costly | H | Per conversation | Low now | Future |
| AI moderation (`TRS-08`) | OLX [V], general | As a pre-screen that sorts the queue (clear / look / block), with people deciding the middle | M | About $0.51 per 1,000 listings; OpenAI's moderation endpoint is free but its Sinhala/Tamil accuracy is unknown [NV] | High: keeps review time short as volume grows | R3 |

**Before any of this is built** (roadmap Phase 0 and again before Phase 7): a blind test on a few hundred real Sinhala, Tamil and romanised ads across two or three vendors, scored by native readers. AI sits behind one internal interface so the vendor can change (`10-technical-architecture.md` §9).

## B. Advanced search

No search engine examined ships a Sinhala stemmer, and only PostgreSQL ships a Tamil one [V] (notes E §1). So language handling is our own data, not a product feature we can buy.

| Feature | Approach | Complexity | Release |
|---|---|---|---|
| Full-text, typo-tolerant search (`SRC-01`) | Dedicated engine (Meilisearch) fed from MySQL. Typo tolerance on Sinhala and Tamil combining characters is untested [NV] → Phase 0 spike | M | MVP |
| Sinhala, Tamil, English | Unicode normalisation (NFC, one policy for ZWJ) on both ads and queries; index title and description as written | M | MVP |
| Transliteration / romanised Sinhala and Tamil (`SRC-02`) | A normalised romanised key per ad (generated), fuzzy-matched; plus a curated synonym dictionary (brands, categories, places in three languages and common romanised spellings), editable by staff (`ADM-10`) | M | MVP (dictionary grows over time) |
| Dynamic category filters (`SRC-03`) | Facets generated from the category's attribute definitions; no per-category code | M | MVP |
| Location search (`SRC-04`) | Province → district → city | L | MVP |
| Radius search (`SRC-08`) | City coordinates from the seed data; "within 10 km of Maharagama" | M | R2 |
| Map browsing (`SRC-09`) | Property only at first; needs sellers to place a pin (approximate, never the exact house) | M–H | R3 |
| Saved searches and alerts (`SRC-06`, `SRC-07`) | Stored query; matching runs when an ad is approved; one digest per search per day by default | M | MVP (email, web push), R2 (WhatsApp) |
| Recently viewed (`SRC-10`) | Local storage for guests, server for members | L | MVP |
| Autocomplete (`SRC-16`) | From categories, brands, models and popular queries | L–M | MVP |
| Smart sorting | Default: relevance with freshness; paid placements in clearly labelled slots, never mixed invisibly | M | MVP, refined later |
| Personalised results (`SRC-15`) | Only after behaviour data exists; small boosts for preferred district and categories | M | R3 |
| Natural-language search (`SRC-12`) | See section A | M | R3 experiment |
| Voice search (`SRC-13`) | Speech services list `si-LK`; a Sri Lankan Tamil locale was not found [NV]. The phone keyboard's own microphone already gives voice typing at no cost to us | L (use keyboard) / H (own) | Future |
| Image search (`SRC-14`) | Needs image embeddings and a vector index (pgvector is enough to start). Value unproven for classifieds | H | Future |

## C. Advanced seller features

| Feature | Evidence | Complexity | Release |
|---|---|---|---|
| Verified badges: phone, ID, business (`ACC-08`, `BIZ-01`) | Carousell, Gumtree, Mudah [V]. Singapore found scammers using verified accounts [V], so the badge states **what** was checked, not "safe" | M + staff time | Phone MVP; ID and business R2 |
| Business profiles / shop pages (`BIZ-02`) | ikman, Mudah [V] | M | R2 |
| Reputation: ratings and reviews (`TRS-06`) | Confirmed gap at ikman [C] | M | R2 |
| Response time and rate on the profile (`TRS-05`) | — | L (computed from chat) | MVP (collected), R2 (shown once there is enough data) |
| Ad statistics: views, reveals, chats, saves (`BIZ-04`) | ikman members-only [V] | L–M | MVP basic for everyone; R2 trends and comparisons |
| Lead inbox and enquiry management (`BIZ-05`) | Avito Avi Pro, OLX [O] | M | R2 |
| Bulk upload, CSV/Excel (`BIZ-06`, `LST-12`) | Mudah multi-publish [V]; true bulk upload not confirmed anywhere [NV] | M | R2 |
| Feed / API import (`BIZ-07`) | Gumtree delivery API only [O] | M–H | R3, when a dealer asks |
| Inventory status: available, reserved, sold (`BIZ-08`) | — | L | R2 |
| Automatic renewal and scheduling (`BIZ-09`, `LST-11`) | ikman auto re-post, Mudah bump scheduler [V] | L–M | R2 |
| Multi-user business accounts (`BIZ-03`) | Mudah sub-users [V] | M | R2 |
| WhatsApp integration (`MSG-03`, `BIZ-10`) | ikman has a WhatsApp button [V] | Link: L. Business API messaging: M | Link MVP; templates R2 |

## D. Advanced buyer features

| Feature | Approach | Complexity | Release |
|---|---|---|---|
| Wishlist / favourites (`BUY-01`) | Standard | L | MVP |
| Compare ads (`BUY-02`) | Side-by-side of attribute values within one category; free from the dynamic attribute system | L–M | R2 |
| Price-drop alerts (`BUY-03`) | Price history table already kept for audit | L | R2 |
| Similar ads, recently viewed | See section B | L | MVP |
| Buyer–seller chat (`MSG-01`) | Real-time, with safety layer | M | MVP |
| Offers (`BUY-04`) | A structured "offer Rs. X" message with accept / decline / counter; no payment involved | M | R2 |
| Appointment scheduling (`BUY-05`) | Structured "viewing request" message with date and time | M | R3 |
| Inspection booking (`BUY-06`) | Partner garages; Mudah's model [V]. Partnership work more than code | H (partner) | R3 |
| Safe-transaction guidance (`BUY-07`) | Short, category-specific, in context; from police advice | L | MVP |
| Seller verification information (`TRS-05`) | See trust layer | L | MVP |
| Distance (`BUY-08`) | From city coordinates | L | R2 |

## E. Trust, safety and security — a multi-layer system

Identity checks are one layer of seven. Singapore's regulator found scammers operating through government-ID-verified accounts [V] (notes C §8), so no layer is relied on alone.

| Layer | What it does | Stops | Release |
|---|---|---|---|
| 1. Entry | Phone OTP; bot challenge (Turnstile) before OTP send; limits per number, IP and device | Fake accounts in bulk, OTP cost abuse | MVP |
| 2. Listing | Required fields; prohibited and gated categories; risk rules (price far below median, new account in a high-risk category, many ads in minutes, links or numbers in text or images); same-account duplicate check | Fake ads, spam, illegal items, duplicates | MVP |
| 3. Review | Risk-based: trusted sellers publish at once and are sampled; risky ads wait for a person. Decisions carry a rule code and an appeal | Scam ads, and unfair rejections | MVP |
| 4. Profile | Facts, not a promise: member since, phone verified, ID verified, business verified, live ads, response rate, reviews | Buyer misjudgement | MVP, growing in R2 |
| 5. Conversation | Badges in chat; warnings on advance payment, receipts, links; block and report; rate limits on first messages | Advance-payment scams, fake receipts, phishing links, harassment | MVP |
| 6. Account | Login alerts; active sessions list; re-verification before changing the phone number; staff 2FA | Account takeover | MVP |
| 7. After the fact | Reports with reasons; device and number bans; repeat-offender detection; evidence kept for police requests; public rules and yearly figures | Repeat fraud; loss of public trust | MVP (reports, bans), R2 (device signals, transparency page) |

Specific threats in the brief:

| Threat | Main controls | Honest limit |
|---|---|---|
| Stolen products | Optional IMEI field for phones (kept private, checked for duplicates across ads); vehicle "registered owner" question | No public stolen-goods registry was found for Sri Lanka [NV]; we cannot verify ownership |
| Suspicious pricing | Price compared with the category median once data exists | Needs volume |
| Phishing and malicious links | Links in chat are not clickable and show a warning; we never send links by chat or SMS and say so in every OTP message | Users can still copy a link |
| Fake reviews | Review only after real contact on that ad; one per pair per ad; velocity and device checks; seller reply | Collusion between friends is hard to see |
| Payment fraud | We do not handle buyer-to-seller money in MVP–R3. For our own sales: gateway-hosted card entry, signed callbacks | Off-platform payment stays invisible to us |

## F. Business and monetization features

Detail and proposed prices are in `13-business-model-and-monetization.md`.

| Model | Evidence | Suitable for Sri Lanka? | Release |
|---|---|---|---|
| Free ads | All four local platforms [V] | Required. Charging private sellers would send them to riyasewana or Facebook | MVP |
| Boosts: bump, top, urgent, featured | ikman, riyasewana, hitad, Mudah [V] | Yes — the proven core revenue. Only worth selling once traffic exists | R2 |
| Business / dealer subscriptions | ikman membership, Mudah PRO Niaga [V] | Yes. Sell as prepaid periods first; recurring card billing needs a higher gateway plan [V] | R2 |
| Credits wallet | riyasewana, Mudah [V] | Yes for dealers: one top-up, many small purchases, fewer card fees | R3 |
| Paid listings beyond a free quota in dealer-heavy categories | Craigslist [V] | Yes, for businesses only | R3 |
| Banner advertising / category sponsorship | ikman, hitad [V] | Later, directly sold, fixed slots; needs traffic | R3 |
| Lead-based pricing | Etsy Offsite Ads [O]; Jiji's bidding model for Bikroy [O] | Attractive but needs reliable lead tracking (masked calls are unverified locally) | Future |
| Finance / insurance / inspection partner leads | patpat (leasing) [V], Mudah (inspection, warranty) [V] | Yes for vehicles; partnership-led | R3 |
| Premium analytics | ikman includes analytics in membership [V] | As part of business plans, not sold alone | R2 |
| API subscriptions, enterprise accounts | Not confirmed anywhere [NV] | Only on demand | Future |
| Buyer-paid protection fee on protected payments | eBay UK, Vinted, Kleinanzeigen [V/O] | Blocked: PayHere lists multi-vendor platforms as unsupported [V]; licensing for holding buyers' money is unconfirmed [NV] | Future (legal gate) |

## Summary — what is worth building, and when

- **MVP**: the trust layers that need no AI, trilingual and romanised search, clear costs, reasons on moderation.
- **R2**: business tools, reviews, boosts and plans.
- **R3**: AI drafting and AI pre-screening after a language test; price guidance once data exists; inspections and finance through partners.
- **Future, with conditions**: protected payment, conversational search, image search, AI support.
