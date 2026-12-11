# 02 — Competitor analysis

Research date: **25 Nov 2026**. Labels: [V] verified, [O] observed in a secondary source, [C] user complaint, [R] recommendation, [A] assumption, [NV] not verified. See `01-market-overview.md` for definitions. The side-by-side tables are in `COMPETITOR-MATRIX.md`; ikman has its own document, `03-ikman-deep-analysis.md`.

## 1. What could and could not be read

| Platform | Access on 25 Nov 2026 | Consequence |
|---|---|---|
| ikman.lk | Readable as text. FAQ site, posting form and filter panels not readable | Features are known; prices and limits are not |
| riyasewana.com | HTTP 403 on every request | Only the App Store listing was read |
| patpat.lk | HTTP 403 on every request | Only the App Store listing and search-result titles were read |
| hitad.lk | Homepage, FAQ, post, print and terms pages readable; search page returned HTTP 500 | Posting rules known; listing and ad pages not seen |
| buyandsell.lk | 301 redirect to lakpura.com | **Not an active competitor** |
| Facebook Marketplace | Not fetchable (login) | Only 2021 launch press was read |
| International platforms | Mostly search-result summaries; eight pages opened directly | Features are confirmed; many prices are not |

No performance test (Core Web Vitals) or accessibility audit was run on any competitor. Points 29, 32 and 33 of the brief are therefore **[NV] for every platform**, apart from what users wrote about the ikman app.

## 2. Local platforms against the 35 research points

"NV" means the point could not be checked, not that the feature is missing.

| # | Point | ikman.lk | riyasewana.com | patpat.lk | hitad.lk | Facebook Marketplace |
|---|---|---|---|---|---|---|
| 1 | Homepage | 15 categories with live counts, location control, featured ads [V] | NV | NV | Keyword + district search, 12 categories, two posting entries (print, web) [V] | NV |
| 2 | Navigation | All ads, language switch, Chat, Login, Post your ad [V] | NV | NV | Home, Contact, Profile, Sign in [V] | Icon inside the Facebook app [O] |
| 3 | Registration and login | Mobile OTP, Google, Facebook, email [V] | Register to post; biometric login in app [V] | NV | Mobile OTP, Google, Facebook; phone + password [V] | Facebook account [O] |
| 4 | User profile | Behind login [NV] | NV | NV | "Profile" link [V], contents NV | Facebook profile [O] |
| 5 | Seller profile | Shop page for members, "Member since", MEMBER badge [V] | NV | NV | NV | Facebook profile [O] |
| 6 | Posting process | Login required, free, boost offered at the end; steps not seen [V/NV] | "Sell My Vehicle" → register → details [V] | "Post ad free" [O] | Free web ad, 100-word description, 8 photos [V] | Photo, name, description, price, location, category [O] |
| 7 | Editing and management | "Manage all ads in one place" (app) [V]; screens NV | Log in later to edit or add ads [V] | "Manage everything in one place" [V] | Edit or delete with an ad password [V] | NV |
| 8 | Categories | 15 top level, full tree read [V] | Vehicles only [V] | Vehicles, property, electronics "and more" [V] | 12 top level [V] | Category filter [O] |
| 9 | Search | Keyword, category, location (app) [V] | Brand, model, price range [V] | Search by monthly budget [V] | Keyword + district [V] | Search box [O] |
| 10 | Advanced filters | Brand, model, year, price, condition; jobs by type and salary [V] | Brand, model, price [V] | NV | NV | NV |
| 11 | Location search | District → city/area [V] | NV | NV | District [V] | Distance [O] |
| 12 | Sorting | "Sort" control exists; options NV | NV | NV | NV | NV |
| 13 | Ad detail page | Price, date, location, view count, attributes, description, seller block, safety box [V] | NV | NV | NV (HTTP 500) | NV |
| 14 | Images and video | Photo limit NV; video NV | Up to 10 photos [V] | NV | 8 photos, 5 MB each [V] | NV |
| 15 | Contact options | Masked number with reveal, chat, WhatsApp, call and SMS icons [V] | Seller contact details shown [V] | Chat [V] | NV | Messenger [O] |
| 16 | Messaging | In-site chat [V] | NV | Chat with sellers or buyers [V] | NV | Messenger [O] |
| 17 | Notifications | NV | NV | Alerts for matching new ads [V] | Free SMS matching alerts for Dialog users [V] | NV |
| 18 | Favourites, saved | Favourites and saved search [V] | Saved searches [V] | Favourites [V] | NV | NV |
| 19 | Seller dashboard | Ad analytics and buyer-interest tracking for members [V names only] | NV | NV | NV | NV |
| 20 | Paid ads | Posting is free [V] | Free, unlimited vehicle ads [V] | Free [O] | Web ad free [V] | NV |
| 21 | Featured listings | Featured Ads [V], price NV | NV | NV | Top Seller, Rs. 500 for 2 weeks [V] | NV |
| 22 | Boosting | Bump Up, Top Ad, Urgent, Featured, scheduled boost [V]; prices NV | Top Ads and Bump Ups from a credits wallet [V]; prices NV | "Optional ad promotion" [O] | Top Seller only [V] | "Boost listing" in third-party guides [O] |
| 23 | Subscriptions | Membership plans by business category [V]; plan names and prices NV | NV | NV | NV | NV |
| 24 | Payment systems | NV | NV | NV | Visa/Mastercard online, cash at branch or agent, bank deposit [V] | Buyer and seller choose [O] |
| 25 | Business accounts | Membership with shop, badges, more images, auto re-post [V] | NV | NV | NV | NV |
| 26 | Moderation | Stated review time NV; terms allow title edits [V] | NV | NV | Review within 4 working hours, 8:30 am–5:30 pm [V] | NV |
| 27 | Reporting and fraud prevention | "Report this ad", safety page, repeat offenders blocked [V] | NV | NV | Rejection reasons listed [V] | NV |
| 28 | Reviews and ratings | None; confirmed absent in ikman's own reply, Sept 2026 [C] | NV | NV | NV | NV |
| 29 | Mobile responsiveness | NV (not tested) | NV | NV | NV | NV |
| 30 | Mobile apps | iOS 4.4 from 979 ratings (US store page) / 4.5 from 37k (LK store page); Android 4.6 [V] | iOS 4.6 from 141 ratings [V]; Android NV | iOS 4.5 from 2 ratings [V]; Android NV | NV | Facebook app |
| 31 | SEO | Three language trees, deep location × category × brand URLs, editorial text and FAQ on category pages, HTML sitemap [V]; structured data NV | NV | `/en`, `/si`, `/ta` paths and a blog seen in search results [O] | No language switch seen [V] | Not applicable |
| 32 | Performance | Not measured. iPhone app lag and freezing reported in 6 of 10 App Store reviews, 2022–Feb 2024 [C] | NV | NV | NV | NV |
| 33 | Accessibility | NV | NV | NV | NV | NV |
| 34 | Customer support | Phone, email, FAQ, set hours [V]; unanswered calls and slow refunds reported [C] | NV | NV | Hotline, branches, contact form [V] | NV |
| 35 | Monetization | Boosts, memberships, banners, job staffing services [V] | Promotions paid by credits [V] | Leasing leads for the owner (CDB) [V app claim, our reading] | Print + web bundle, Top Seller [V] | Advertising-funded [O] |

The two ikman App Store figures differ because two store pages were read (notes A §1.14 and notes B §1). Both are recorded as seen.

## 3. Local platforms — what each one is really good at

### riyasewana.com [V from App Store listing only]

- One job, done simply: vehicles, free, "any number of vehicle ads with no charge".
- Up to 10 photos; brand, model and price filters; saved searches; a credits wallet for Top Ads and Bump Ups.
- The two App Store reviews readable were positive, one reporting a sale in four days [C].
- **Our reading [A]:** a free, focused vertical keeps supply. Charging private sellers for vehicle ads would hand them to riyasewana.

### patpat.lk [V from App Store listing only]

- Owned by a finance company. Its distinct features are **search by monthly budget** and **apply for leasing inside the app**.
- **Our reading [A]:** the classifieds site is a lead source for vehicle finance. A finance partner is a realistic revenue line for vehicle listings, and patpat shows the model exists locally.

### hitad.lk [V]

- Print and web together: newspaper ad booking beside the free web ad, USSD posting, branches and agents.
- The only local platform whose promotion price was readable: Top Seller, Rs. 500, two weeks.
- States a review time: within four working hours.
- **Our reading [A]:** it serves an older, print-habit audience. Its published price and stated review time are simple things the market leader does not show.

### Facebook Marketplace [O, 2021 press only]

- Free, no separate account, contact through Messenger, payment left to the two people.
- **Our reading [A]:** it wins on reach and effort, and has no structure: no vehicle or property attributes, no dealer tools, no local verification. Police warnings name it alongside ikman.

## 4. International platforms — what was confirmed

Full detail with sources is in `_research-notes/C-international-marketplaces.md`. Only confirmed items are listed.

| Platform | Confirmed feature or fact | Label | Lesson for us |
|---|---|---|---|
| OLX (Europe) | GenAI posting cut posting time 35–55% by OLX's own figures; published AI principles including "prices are not set by AI without prior, voluntary user consent" | [V] olxgroup.com/ai-at-olx | AI help at posting is proven; keep the seller in control |
| OLX Autos | Car buying and reselling wound down in 2023; about 800 jobs cut | [O] TechCrunch | Do not hold inventory |
| eBay | "Magical listing" from a photo; early drafts invented details | [V] / [O] | Always show a "check before publishing" step |
| eBay UK | Free selling for private sellers; a buyer-paid protection fee since 4 Feb 2025 | [V] | The fee is moving to the buyer, where payments exist |
| Gumtree UK | Pay & Collect (Oct 2026): buyer pays in app, inspects at the meeting, gives a 6-digit code, seller is paid | [O] ChannelX, page read | The best-fitting protected-payment design for a meet-up market |
| Craigslist | Small flat fees only in chosen categories (jobs, dealer ads, vehicles by owner $5) | [V] craigslist.org/about/help/posting_fees | A small fee where spam concentrates, free elsewhere |
| Kleinanzeigen | AI listing from a photo; AI reply assistant; fake "pay safely" links became the scam route | [O] / consumer body | Never send payment links outside the app |
| Avito | AI assistants for buyers and for 500,000 professional sellers; online payment made mandatory category by category | [O] | Move to transactions one category at a time |
| Mudah.my | Business accounts with store URL and sub-users; bump scheduler; prepaid credits; 180-point vehicle inspection | [V] mudah.my/about/pro-niaga-guide | The regional template for dealer tools |
| Carousell | Trust badges shown in chat ("New User", "Not Verified", "Verified Business"); links and emails blocked in chat; scammers still used ID-verified accounts | [V] Singapore MHA pages | Put warnings in the chat; verification alone does not stop fraud |
| Etsy | Offsite Ads: the seller pays only when a sale comes from the ad | [O] guides; Etsy's fee page was blocked | Performance pricing is accepted when tied to a result |
| AutoTrader UK | AI descriptions and image ordering for dealers; about 85% of retailers used it in the first year | [V] plc.autotrader.co.uk | Dealers adopt AI that saves them time |
| Facebook Marketplace (global) | AI draft listing from a photo with a price suggestion; AI-drafted replies (Mar 2026) | [O] TechCrunch | The free competitor will get these features too |
| Mercari US | Moved fees to buyers in Mar 2024, reversed in Jan 2025 after transactions fell | [V] help page + press | Do not change fee structure abruptly |
| Vinted | Seller lists free; buyer pays a protection fee of typically 3–8% plus a fixed amount | [V] vinted.co.uk help | Same direction as eBay UK |

Not confirmed for any international platform in this pass: phone masking, saved-search alerts, map search, seller ratings, and most current prices [NV].

## 5. Conclusions

1. **The feature gap is not where a new entrant should fight.** ikman already has trilingual sites, apps, chat, saved search, boosts, memberships and deep SEO pages [V]. Adding more features on top would not move users.
2. **The weak points with evidence are about conduct and trust, not features**: fees and durations not shown up front, moderation decisions without reasons, slow support, scam ads, no seller ratings (see `04-competitor-weaknesses-and-solutions.md`).
3. **International practice has moved in three directions** that no local platform was seen to offer: AI help at posting, safety built into the chat, and protected payment for meet-ups. The first two are within reach of a small team. The third depends on a licensed payment partner and legal advice.
4. **Two research gaps limit the vehicle and pricing conclusions**: riyasewana and patpat were unreadable, and ikman's prices were unreadable. These must be closed by hand before pricing is fixed (`18-open-questions-and-decisions.md`).
