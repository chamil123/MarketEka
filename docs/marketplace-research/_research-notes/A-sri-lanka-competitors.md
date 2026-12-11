# A — Sri Lankan classified-ads competitors

Research date: **25 Nov 2026**. Method: public pages fetched with an automated page reader (no login, no CAPTCHA or block bypass), plus web search for secondary sources.

## How to read this file

| Mark | Meaning |
|---|---|
| **VERIFIED** | Read on the platform's own page (or its official app-store listing) on 25 Nov 2026. URL given. |
| **OBSERVED** | Seen in a secondary source (news, search snippet, third-party tracker) or seen on the page but not documented by the platform. Source given. |
| **NOT VERIFIED** | Could not be confirmed. Do not treat as fact. |

### Access problems (read first)

| Platform | What happened |
|---|---|
| ikman.lk | Readable. Some requests failed (connection resets, an intermittent domain-check error) and were retried. The page reader returns text only: filter panels, sort menus, photo galleries and JSON-LD rendered by JavaScript were **not visible**. The FAQ site `helpcenteren.ikman.lk` returned only the word "Helpcenter" (JavaScript app), so **boost prices, membership prices, photo limits and review times could not be read**. The post-ad form is behind login. |
| riyasewana.com | **Blocked: HTTP 403** on `riyasewana.com` and `www.riyasewana.com`. Nothing on the site itself was read. Only the App Store listing was read. |
| patpat.lk | **Blocked: HTTP 403** on `www.patpat.lk` and `patpat.lk/en`. Only the App Store listing and search-result titles were read. |
| hitad.lk | Homepage, FAQ, post, print and terms pages readable. The search/listing page returned **HTTP 500**, so listing and ad-detail pages were not seen. |
| buyandsell.lk | **Not a classifieds site any more**: both `buyandsell.lk` and `www.buyandsell.lk` answer `301 Moved Permanently` to `https://lakpura.com/`. lakpura.com then returned HTTP 403, so its content was not read. |
| Facebook Marketplace | `facebook.com` could not be fetched (the reader's domain check failed; Marketplace also needs a login). Only 2021 launch press coverage was read. |
| Google Play | App pages loaded but the reader got only the page title. Install counts were **not** readable. |

---

## 1. ikman.lk

### 1.1 Ownership and scale

| Item | Finding | Mark |
|---|---|---|
| Operator | "ikman is a service provided by Saltside Technologies AB" — https://ikman.lk/en/terms | VERIFIED |
| Footer | "© 2026. All rights reserved. Saltside Technologies" — https://ikman.lk/en/help/about | VERIFIED |
| Governing law | "ikman is operated under the laws and regulations of Sri Lanka" — /en/terms | VERIFIED |
| Saltside is Swedish | Wikipedia says so, without a citation — https://en.wikipedia.org/wiki/Ikman.lk | OBSERVED |
| Launch year | Wikipedia contradicts itself (infobox June 2012, body June 2013); its sources are Oct–Nov 2012 press | OBSERVED |
| Live ads on the homepage | Sum of the 15 category counts shown = about 363,000 (table in 1.3) | VERIFIED |
| Vehicles ads | "Showing 1-25 of 84,344 ads" — https://ikman.lk/en/ads/sri-lanka/vehicles | VERIFIED |
| Job-seeker profiles | "over 964,000 profiles" in the profile database — https://ikman.lk/en/jobs | VERIFIED |
| Traffic (third party) | Semrush, updated 11 Nov 2026: 3.15M visits in Oct 2026 (1.38M in Sep), rank 20 in Sri Lanka, 41.65% direct, 27.17% google.com (desktop); visitors most often leave to whatsapp.com — https://www.semrush.com/website/ikman.lk/overview/ | OBSERVED (estimate, not ikman's figure) |
| "Over 4 million monthly users" | April 2023 press-release figure, seen in a search snippet only; the article returned 404 | NOT VERIFIED |
| "Over 5 million downloads, 400,000+ listings" | Search snippet of the App Store description; not in the text I read directly | NOT VERIFIED |

### 1.2 Homepage and navigation — VERIFIED (https://ikman.lk/, 25 Nov 2026)

- Header: logo, **All ads** (`/en/ads`), language switch **සිංහල / தமிழ்** (English is default), **Chat**, **Login**, **POST YOUR AD**.
- Chat, Login and Post Your Ad all open a login modal (`/?login-modal=true&redirect-url=…&action=post-ad`).
- Location control: "All of Sri Lanka".
- Body: the 15 categories with live ad counts; featured listings.
- Footer groups:
  - *More from ikman*: Sell Fast (`/en/sell-fast`), Membership (`/en/membership`), Banner Ads (`/en/advertising`), Boost Ad (`/en/boost-ad`)
  - *Help & Support*: FAQ (`https://helpcenteren.ikman.lk`), Stay safe (`/en/stay-safe`), Contact Us (`/en/help/contact`)
  - *About ikman*: About Us, Careers (`/en/shops/ikman-careers`), Terms and Conditions, Privacy policy, Sitemap
  - *Blog & Guides*: MotorGuide LK (motorguide.lk), PropertyGuide LK (propertyguide.lk), Official Blog (blog.ikman.lk)
  - Social: Facebook, Twitter, TikTok, YouTube
  - Apps: Google Play (`lk.ikman`), App Store (`id991709749`)

### 1.3 Category tree — VERIFIED

Top level and counts from https://ikman.lk/ ; subcategories from https://ikman.lk/en/sitemap (25 Nov 2026).

| # | Category | Ads | Subcategories |
|---|---|---|---|
| 1 | Vehicles | 85,840 | Cars; Motorbikes; Three Wheelers; Bicycles; Vans; Buses; Lorries & Trucks; Heavy Duty; Tractors; Auto Services; Rentals; Auto Parts & Accessories; Maintenance and Repair; Boats & Water Transport |
| 2 | Property | 69,547 | Land For Sale; Houses For Sale; Apartments For Sale; Commercial Properties For Sale; House Rentals; Apartment Rentals; Commercial Property Rentals; Room & Annex Rentals; Holiday & Short-Term Rental; Land Rentals |
| 3 | Mobiles & Tablets | 68,070 | Mobile Phones; Mobile & Tablet Accessories; Mobile & Tablet Spare Parts; Smart Watches & Fitness Bands; Tablets |
| 4 | Electronics | 62,027 | Laptops & Netbooks; Desktop Computers; Laptop and Computer Accessories; TVs; TV & Video Accessories; Cameras & Camcorders; Audio & MP3; Electronic Home Appliances; Air Conditions & Electrical fittings; Video Games & Consoles; Other Electronics |
| 5 | Home & Garden | 19,331 | Furniture; Bathroom & Sanitary ware; Garden; Home Decor; Kitchen items; Other Home Items |
| 6 | Services | 15,446 | Trade Services; Domestic Services; Events & Entertainment; Health & Wellbeing; Travel & Tourism; Other Services |
| 7 | Business & Industry | 13,923 | Office Equipment, Supplies & Stationery; Solar & Generators; Industry Tools & Machinery; Raw Materials & Wholesale Lots; Licences & Titles; Healthcare, Medical Equipment & Supplies; Building Material & Tools; Other Business Services |
| 8 | Jobs | 10,325 | 66 job functions (list below) |
| 9 | Animals | 6,500 | Pets; Pet Food; Veterinary Services; Farm Animals; Animal Accessories; Other Animals |
| 10 | Hobby, Sport & Kids | 5,764 | Musical Instruments; Sports & Fitness; Sports Supplements; Travel, Events & Tickets; Art & Collectibles; Music, Books & Movies; Children's Items; Other Hobby, Sport & Kids Items |
| 11 | Fashion & Beauty | 3,468 | Bags & Luggage; Clothing; Shoes & Footwear; Jewellery; Sunglasses & Opticians; Watches; Other Fashion Accessories; Beauty Products; Other Personal Items |
| 12 | Education | 1,463 | Higher Education; Textbooks; Tuition; Vocational Institutes; Other Education |
| 13 | Essentials | 579 | Grocery; Fruits & Vegetables; Meat & Seafood; Baby Products; Healthcare; Household; Gas; Other Essentials |
| 14 | Agriculture | 563 | Crops, Seeds & Plants; Farming Tools & Machinery; Other Agriculture |
| 15 | Other | 501 | none listed |

**Jobs subcategories:** Accounting & Finance; Agriculture; Analyst; Apparel and Garment; Architecture; Banking and Financial services; Beauty & Hairdressing; Building and Construction; Business Development; Business Operations; Call Centre; Cashier; Chef; Cleaner; Clerk; Collection and Recoveries; Consultant; Content Writers; Cook; Counsellor; Crew member; Customer Service; Data Entry; Delivery Rider; Designer; Digital Marketing; Draftsman; Driver; Domestic Jobs; Editor; Engineering; Event Planner & Coordinators; Factory and Manufacturing; Fire Fighter; Florist; Freelance and NGO Worker; Government Jobs; Helper; Hotel and Hospitality; HR and Recruitments; Hospital and Healthcare; IT and Network Industry; Internships & Trainees; Legal; Mechanic; Merchandiser; Office Administration and Operations; Operator; Overseas Jobs; Packing Officer; Photography and Videography; Production and Operations; Procurement and Purchasing; Restaurant and Cafe Staff; Retail and Showroom; Sales and Marketing; Security and Military; Shipping and Logistics; Stores and Warehouse; Supervisor; Sports and Wellness; Education and Training; Technician; Travel and Ticketing; Translator; Other.

**Vehicle subcategory counts** (https://ikman.lk/en/ads/sri-lanka/cars, VERIFIED): Auto Parts & Accessories 26,417; Motorbikes 25,939; Cars 10,671; Rentals 8,144; Auto Services 5,625; Three Wheelers 3,698; Bicycles 1,309; Lorries & Trucks 1,209; Vans 1,062; Heavy Duty 297; Tractors 209; Maintenance and Repair 118; Buses 83; Boats & Water Transport 38.

### 1.4 Registration and login — VERIFIED (https://ikman.lk/en/post-ad shows the login page)

- Four methods: **mobile number with OTP** (+94 field), **Google**, **Facebook**, **Email**.
- The page says logging in lets you post ads, favourite ads and manage your ads.
- Signing up means agreeing to the Terms and Privacy Policy.
- Terms: "Users are required to submit a valid email address, before they are allowed to post advertisements"; the email is not shown publicly (/en/terms).

### 1.5 Ad posting flow

| Item | Finding | Mark |
|---|---|---|
| Login required to post | Yes — Post Your Ad opens the login modal | VERIFIED |
| Posting is free | "Posting ads on ikman is free" — /en/boost-ad | VERIFIED |
| Boost chosen at the end of posting | "choose one or more options at the end of the posting process" — /en/boost-ad | VERIFIED |
| "Post in about 2 minutes" | App Store description | VERIFIED (claim) |
| Steps, required fields per category | Behind login | NOT VERIFIED |
| Photo limit for free ads | Not readable. Membership benefit "Add more Images to your Ad" implies a lower free limit | NOT VERIFIED |
| Video in ads | No mention found | NOT VERIFIED |
| ikman may change the ad title "for editorial purposes" and may refuse irrelevant images | /en/terms | VERIFIED |
| Ad lifetime | Old Ada Derana article says two months; article now 404 | NOT VERIFIED |

### 1.6 Ad management and seller tools

| Item | Finding | Mark |
|---|---|---|
| "Manage all ads in one place" | App Store description | VERIFIED |
| Boost a live ad with a "Boost this ad" button (owner only, after login) | /en/boost-ad; blog 5 Aug 2024 | VERIFIED |
| Edit / delete / mark sold screens | Behind login | NOT VERIFIED |
| Membership tools: Ad Analytics; Track Buyer Interest; Re-post your Ads Automatically; Your Own Shop on ikman | /en/membership | VERIFIED (names only) |

### 1.7 Search, filters, sorting, locations

| Item | Finding | Mark |
|---|---|---|
| Listing page controls | "Location", "Sort", "Category", "**Save search**" labels on /en/ads/sri-lanka/cars | VERIFIED |
| 25 ads per page | "Showing 1-25 of 10,671 ads" | VERIFIED |
| Filters | Page FAQ: filter by "brand, model, year, price and condition". Jobs: "location, job type and salary" | VERIFIED (text); the controls themselves were not visible |
| Sort option labels | Not visible in the text | NOT VERIFIED |
| Condition facet for cars | Used, Brand New, Reconditioned, Import | VERIFIED |
| Location hierarchy | District then city/area: breadcrumb "Roomy 2023 in Colombo > Roomy 2023 in Colombo 5"; URLs use a single location slug (`/en/ads/colombo/cars`, `/en/ads/negombo/…`, `/en/ads/kiribathgoda/…`) | VERIFIED |
| Full district / city list | Not shown in the fetched text | NOT VERIFIED |
| Ad card | photo(s) with "+N", title, mileage, body type, condition, MEMBER label, "Colombo, Cars", price in Rs, age ("3 minutes", "2 days") | VERIFIED |
| Badges on cards | MEMBER, FEATURED, Top ad, Bump up seen. URGENT and VERIFIED not seen on the page read | VERIFIED / NOT VERIFIED respectively |

### 1.8 Ad detail page — VERIFIED

Example: https://ikman.lk/en/ad/toyota-roomy-g-grade-2023-for-sale-colombo-57 (25 Nov 2026).

- Title; price in Rs; posted date and time; location "Colombo 5, Colombo"; **view count** (5,708).
- Car attributes: Brand, Model, Trim, Year, Condition, Transmission, Body, Fuel, Engine (cc), Mileage (km).
- Free-text description.
- Seller block: shop name, **MEMBER** badge, "Member since March 2026", "Visit member's shop".
- Contact: masked number "0760XXXXXX — **Click to show phone number**"; **Chat**; **WhatsApp**; several numbers, each with call and SMS icons.
- Actions: **Boost this ad**, **Report this ad**.
- Safety box: support never messages in chat; do not share OTPs or card details; no delivery service; "See all safety tips".
- Other ads from the same seller; long breadcrumb (Home > All ads > Vehicles > Cars > Toyota Cars > Toyota Roomy > Roomy 2023 > … in Colombo > … in Colombo 5 > title); related links by condition, location and price.
- Share and save/favourite buttons were not in the text (favourites are confirmed by the login page and the app: "pinning favourite ads"). Photo gallery not visible in text.

### 1.9 Messaging, notifications, favourites

| Item | Finding | Mark |
|---|---|---|
| In-site chat (`/en/chat`, login needed) | Header and ad page | VERIFIED |
| Hide phone number and still be contacted by chat | /en/stay-safe | VERIFIED |
| WhatsApp button on ads | Ad detail page | VERIFIED |
| Favourites | Login page ("favorite ads"); app ("pinning favourite ads") | VERIFIED |
| Saved search | "Save search" label on listing page | VERIFIED |
| Push / email / SMS alerts | No page found | NOT VERIFIED |

### 1.10 Paid promotions

| Item | Finding | Mark |
|---|---|---|
| Product family name | "Boost Ad" (renamed from "Ad Promotions" / "Promote this ad" on 5 Aug 2024) — https://blog.ikman.lk/en/introducing-the-new-boost-your-ad-feature-on-ikman/ | VERIFIED |
| Options today | **Bump Up, Top Ad, Urgent, Featured Ads, Schedule ad boost** — can be combined, on a new or live ad — https://ikman.lk/en/boost-ad | VERIFIED |
| "Spotlight" | Mentioned in older ikman blog posts (search snippet); not on today's Boost Ad page | OBSERVED |
| **Current prices in LKR** | Not on the public Boost Ad page; FAQ site unreadable | **NOT VERIFIED** |
| Old prices | Top Ad Rs. 599, Bump Up Rs. 200 (7 days), Urgent bundle Rs. 250 for 3 days (COVID period) — search snippets of Ada Derana / FT articles; years old | OBSERVED (outdated — do not use as current) |
| Free promo codes / free boosts for members | /en/membership, /en/boost-ad | VERIFIED |

### 1.11 Membership / business plans

Source: https://ikman.lk/en/membership (VERIFIED, 25 Nov 2026).

- Sign-up: choose business category → pick a plan → give personal details.
- Business categories: Auto Parts; Pets & Animals; Auto Services; Cars; Education; Electronics; General; Local Jobs; Mobile Phones & Accs; Property; Business & Industry; Services; Short Term Rental; 3W & Bikes.
- Benefits listed: Add more Images to your Ad; Your Own Shop on ikman; Track Buyer Interest; Badges: verified seller and member; Free Promo Codes; Ad Analytics; Super Charged Ad Discovery; Re-post your Ads Automatically; Dedicated Customer Support; Build Trust to your Online Shop.
- **Plan names and prices: NOT VERIFIED** (not in the public page text).
- Shops live under `/en/shops/{slug}` (e.g. `/en/shops/ikman-careers`). `/en/shops` itself returned 404.

### 1.12 Other revenue lines

| Item | Finding | Mark |
|---|---|---|
| Banner advertising | "Advertising on ikman" page exists (/en/advertising); body not readable | VERIFIED (exists) |
| ikmanJOBS staffing service (source, shortlist, screen) and profile database | /en/jobs | VERIFIED |
| ikman Safe Buy for electronics ("holds your money until you confirm receipt") | /en/stay-safe | VERIFIED (mention only; how it works not read) |
| Delivery | "ikman no longer offers delivery" — /en/stay-safe | VERIFIED |
| Payment methods for boosts / membership | Not found | NOT VERIFIED |

**Monetization model (verified parts):** free listings; paid Boost Ad products; paid memberships with shops; banner ads; job staffing services.

### 1.13 Moderation, safety, reporting

| Item | Finding | Mark |
|---|---|---|
| "Report this ad" on every ad | Ad detail page | VERIFIED |
| Repeat offenders blocked; reports tracked; cooperation with law enforcement | /en/stay-safe | VERIFIED |
| Safety page content | Meet seller and inspect; exchange item and money together; never share bank details; scam types (fake emails, Western Union / MoneyGram, false delivery claims) | VERIFIED |
| Review before publish and stated review time | Not found on any readable page | NOT VERIFIED |
| Reviews / ratings of sellers | None seen on the ad page or membership page | NOT VERIFIED (none observed) |

### 1.14 Apps

| Store | Finding | Mark |
|---|---|---|
| App Store | "ikman - Everything Sells", seller Saltside Technologies AB, free, Shopping, **4.4 from 979 ratings**, version 7.0.2 (17 Nov), 97.8 MB, iOS 15+, languages English, Bengali, Sinhala, Tamil — https://apps.apple.com/us/app/id991709749 | VERIFIED |
| Google Play | Listing exists (`lk.ikman`); developer page shows **4.6 stars** — https://play.google.com/store/apps/developer?id=ikman | VERIFIED |
| Google Play install count | Not readable | NOT VERIFIED |
| App features named | search by category/location/keyword; chat; favourites; Bump Up and Top Ad; manage ads; data-saving mode | VERIFIED |

### 1.15 SEO signals — VERIFIED unless marked

- Three language trees: `/en/…`, `/si/…` (Sinhala homepage confirmed), Tamil link in header (URL not read; search results show `blog.ikman.lk/ta/`).
- Listing URLs: `/en/ads/{location}/{category}` → `/{brand}` → `/{model}`; condition facet `/en/ads/c/{location}/{category}/{condition}/…`; year facet `/en/ads/s/040507/{location}/{category}/{brand}/{model}/{year}`; jobs `/en/ads/i/sri-lanka/{category}-jobs/{sub}`.
- Ad URLs: `/en/ad/{title-slug}-for-sale-{location}-{n}`.
- Titles carry counts and place: "84,344+ New & Used Vehicles for Sale in Sri Lanka | ikman"; "Toyota Roomy G Grade 2023 for Sale in Colombo 5 | ikman".
- Category pages carry long editorial text and a four-question FAQ block; deep internal linking by brand, condition, location, price.
- HTML sitemap at `/en/sitemap`; content sites motorguide.lk, propertyguide.lk, blog.ikman.lk.
- JSON-LD / schema.org markup and hreflang tags: **NOT VERIFIED** (reader shows text only).

### 1.16 Support — VERIFIED (/en/help/contact, /en/stay-safe)

Phone 011 2 350 350; support@ikman.lk; 9am–6pm weekdays, 8am–5pm weekends and mercantile holidays; FAQ site; Facebook, Twitter, TikTok, YouTube. No address shown. Members get "Dedicated Customer Support".

---

## 2. riyasewana.com

**The website returned HTTP 403 to every request. Everything below comes from the official App Store listing unless marked.**

| Item | Finding | Mark |
|---|---|---|
| Owner | Seller "Riyasewana Lanka (Private) Limited"; "Copyright © Riyasewana Lanka (Pvt) Ltd" — https://apps.apple.com/us/app/id1583270163 | VERIFIED |
| Scope | Vehicles only: motorbikes, three-wheelers, cars, vans, buses, trucks, heavy-duty | VERIFIED |
| Posting cost | Free; "post any number of vehicle ads with no charge" | VERIFIED |
| Posting flow | "Sell My Vehicle" → register → enter ad details; later log in to edit or add ads | VERIFIED |
| Photo limit | Up to 10 photos per ad (app update notes) | VERIFIED |
| Search filters | brand, model, price range; mileage shown in results | VERIFIED |
| Paid promotions | **Top Ads** and **Bump Ups**, paid from a **credits wallet** (app update notes) | VERIFIED (names) |
| Promotion prices | — | NOT VERIFIED |
| Saved searches, listing sharing, biometric login, dark mode | App update notes | VERIFIED |
| Contact | Seller contact details shown on ads | VERIFIED |
| iOS app | "Riyasewana — Buy & Sell Vehicles", 4.6 from 141 ratings, v8.9.3 (26 Oct), 43.5 MB, English only | VERIFIED |
| Android app | No Play listing surfaced in search | NOT VERIFIED |
| Homepage, navigation, login methods, locations, ad detail page, chat, WhatsApp, moderation, dealer plans, payment methods, support, URL structure, languages | Site blocked | NOT VERIFIED |
| Traffic | No figure read. Semrush lists ikman.lk, jiji.lk, cardekho.com as closest competitors (snippet) | OBSERVED |

---

## 3. patpat.lk

**The website returned HTTP 403. Findings come from the App Store listing and search-result titles.**

| Item | Finding | Mark |
|---|---|---|
| Owner | App Store seller **Citizens Development Business Finance PLC** (CDB); "© 2018 Patpat.lk" — https://apps.apple.com/us/app/patpat-lk/id1385368825 | VERIFIED |
| CDB's own description | "www.patpat.lk platform" as part of its platform strategy — cdb.lk/sustainability (snippet) | OBSERVED |
| Scope | Buy, sell or lease vehicles, property, electronics "and more" | VERIFIED |
| Distinct features | **Search by monthly budget**; **apply for vehicle leasing in the app** | VERIFIED |
| Alerts | Alerts for new ads matching preferences | VERIFIED |
| Chat | Chat directly with sellers or buyers | VERIFIED |
| Favourites and ad management | "Save favorite listings and manage everything in one place" | VERIFIED |
| Posting cost | "POST AD FREE" (page titles in search results); app "free to use" | OBSERVED / VERIFIED |
| Paid promotion | Blog snippet: "also offers optional ad promotion"; no names or prices | OBSERVED; prices NOT VERIFIED |
| Languages | Site paths `/en/`, `/si/`, `/ta/` in search results (e.g. `patpat.lk/si/blog`, `patpat.lk/ta/blog/post/…`); app English only | OBSERVED |
| Blog | `patpat.lk/en/blog/post/{slug}/{date}/{id}` | OBSERVED |
| iOS app | 4.5 from **2 ratings**, v3.2.5 (28 Oct), 35.4 MB | VERIFIED |
| Android app | Not found in search | NOT VERIFIED |
| Everything else (homepage, categories, login, filters, ad page, phone reveal, moderation, plans, payments, support, traffic) | Site blocked | NOT VERIFIED |

---

## 4. hitad.lk

### 4.1 Ownership

Wijeya Newspapers Ltd (footer; Terms section 1) — https://www.hitad.lk/ , https://www.hitad.lk/terms — VERIFIED. HitAd is the classified section of the Sunday Times (App Store description, search snippet) — OBSERVED. Footer shows "Copyright © 2024".

### 4.2 Homepage — VERIFIED (https://www.hitad.lk/)

- Nav: Home, Contact, Profile; Sign In / Register (`/login`).
- Two posting entries: **Post Newspaper Ad** (`/print`) and **Post Your Web Ad** (`/post`).
- Search: keyword + district ("All of Sri Lanka").
- Categories (12): Vehicle; Property; Education; Pets; Electronics; Home and Garden; Services; Fashion & Beauty; Agriculture; Essentials; Business & Industry; Hobby, Sports & Kids.
- Sister sections: Matrimonial (hitad.lk/matrimonial), TimesJobs (timesjobs.lk).
- Selling points: "Print & Online Combo", "24/7 Support", "Easy Ad Posting".
- Footer: Terms, Privacy Policy, FAQ; E-Paper; Hitad Print; Lahipita Print (print.hitad.lk/lahipita).
- Social: WhatsApp group, Facebook, Instagram, Viber, TikTok, YouTube.
- No language switch and no app links seen.

### 4.3 Registration, posting, pricing — VERIFIED (https://www.hitad.lk/post , https://www.hitad.lk/faq)

| Item | Finding |
|---|---|
| Login to post | Required. Sign up with mobile number + OTP, or Google, or Facebook; log in with phone number and password |
| Web ad price | Free ("Post your sell, buy, rent ad for FREE") |
| Paid promotion | **Top Seller** — top of search results for **2 weeks**, **Rs. 500**; an existing ad can be upgraded for Rs. 500 |
| Description limit | 100 words |
| Photos | Up to **8 images**, 5 MB each |
| Ad lifetime | About one month (30 days) |
| Review | HitAd team reviews; published **within 4 working hours**; edits also up to 4 working hours; working hours 8:30 am–5:30 pm |
| Rejection reasons | illegal goods/services; abusive language or images; invalid contact details; unrelated external links |
| Edit / delete | Any time, with the ad password received at posting (FAQ wording; may predate the login system) |
| Other channels | Wijeya branch or agent; bank deposit + email/fax; USSD `#479#` (Dialog, Mobitel, Etisalat, Airtel) |
| Payment methods | Visa / Mastercard online; cash at branch or agent; Commercial Bank deposit |
| Alerts | Free "Send SMS matching alerts" for Dialog users |
| Sinhala ads | Need Sinhala Unicode |

Note: the Terms say posted material "is not endorsed, reviewed or approved", while the FAQ says ads are reviewed. The two pages disagree; the FAQ is the operational statement.

### 4.4 Not verified for hitad.lk

Listing and ad-detail pages (HTTP 500), filters and sorting, phone reveal / chat / WhatsApp on ads, favourites, seller dashboard, dealer plans, reviews, print ad prices, Play Store listing, App Store rating (listing id1496782224 exists per search; the page I tried returned 404), traffic.

### 4.5 Support — VERIFIED

Hotline 076 875 4115; web ads 011 44 79 888 / 889; print ads 011 24 79 540; branches Fort, Nugegoda, Kandy, Ratnapura; contact form.

---

## 5. buyandsell.lk

| Item | Finding | Mark |
|---|---|---|
| Current state | `https://buyandsell.lk/` and `https://www.buyandsell.lk/` both return **301 → https://lakpura.com/** (25 Nov 2026) | VERIFIED |
| lakpura.com | Returned HTTP 403; content not read | NOT VERIFIED |
| Past operator | An undated directory page describes it as a classifieds platform by "Online Solutions (Pvt) Ltd" (search snippet) | OBSERVED |
| All features | Site no longer serves classifieds at this domain | NOT VERIFIED |

**Conclusion: treat buyandsell.lk as not an active competitor.** When and why it stopped was not found.

---

## 6. Facebook Marketplace (Sri Lanka)

Facebook pages could not be fetched. Only launch press was read.

| Item | Finding | Mark |
|---|---|---|
| Owner | Meta (Facebook) | VERIFIED (general knowledge, press) |
| Launched in Sri Lanka | Announced 8 Aug 2021 (FT, 9 Aug 2021) — https://www.ft.lk/business/Facebook-Marketplace-comes-to-Sri-Lanka/34-721475 | VERIFIED (press) |
| Access | Marketplace icon in the Facebook app or fb.com/marketplace; needs a Facebook account | VERIFIED (press) |
| Browse | Filter by distance or category; search box | VERIFIED (press, 2021) |
| Listing | Photo, name, description, price, location, category; can also post to Buy and Sell Groups | VERIFIED (press, 2021) |
| Contact | Through Messenger | VERIFIED (press, 2021) |
| Payment | Buyer and seller choose their own method | VERIFIED (press, 2021) |
| Listing fee | None mentioned in the article | NOT VERIFIED |
| Boosted listings | Third-party guides describe "Boost listing"; availability and price in Sri Lanka not checked | OBSERVED (not Sri Lanka-specific) |
| Photo limit, video, seller ratings, reporting, saved items, alerts, moderation, usage numbers in Sri Lanka | — | NOT VERIFIED |

---

## 7. Feature matrix

Yes = verified on 25 Nov 2026 from the sources above. "Not verified" = could not be read (it does **not** mean the feature is absent).

| Feature | ikman.lk | riyasewana.com | patpat.lk | hitad.lk | buyandsell.lk | FB Marketplace |
|---|---|---|---|---|---|---|
| Site reachable for this research | Yes | No (403) | No (403) | Partly | No (redirects away) | No |
| Active classifieds site | Yes | Yes (app) | Yes (app) | Yes | No | Yes |
| General (multi-category) marketplace | Yes | No (vehicles) | Yes | Yes | Not verified | Yes |
| Free ad posting | Yes | Yes | Yes | Yes | Not verified | Not verified |
| Login needed to post | Yes | Yes | Not verified | Yes | Not verified | Yes |
| Mobile OTP login | Yes | Not verified | Not verified | Yes | Not verified | Not verified |
| Google login | Yes | Not verified | Not verified | Yes | Not verified | No |
| Facebook login | Yes | Not verified | Not verified | Yes | Not verified | Yes |
| Email login | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Sinhala version | Yes | Not verified | Not verified (seen in search) | No (not seen) | Not verified | Not verified |
| Tamil version | Yes | Not verified | Not verified (seen in search) | No (not seen) | Not verified | Not verified |
| Published photo limit | Not verified | Yes (10) | Not verified | Yes (8) | Not verified | Not verified |
| Video in ads | Not verified | Not verified | Not verified | Not verified | Not verified | Not verified |
| District / city location | Yes | Not verified | Not verified | Yes (district) | Not verified | Yes (distance) |
| Brand / model / price filters | Yes | Yes | Not verified | Not verified | Not verified | Not verified |
| Saved search | Yes | Yes | Not verified | Not verified | Not verified | Not verified |
| New-ad alerts | Not verified | Not verified | Yes | Yes (SMS, Dialog) | Not verified | Not verified |
| Favourites | Yes | Not verified | Yes | Not verified | Not verified | Not verified |
| Phone number reveal | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| In-platform chat | Yes | Not verified | Yes | Not verified | Not verified | Yes (Messenger) |
| WhatsApp button | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| View counter on ad | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Report ad | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Safety page | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Review before publish (stated) | Not verified | Not verified | Not verified | Yes (4 working hours) | Not verified | Not verified |
| Top Ad (or equivalent) | Yes | Yes | Not verified | Yes (Top Seller) | Not verified | Not verified |
| Bump Up | Yes | Yes | Not verified | Not verified | Not verified | Not verified |
| Urgent | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Featured | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Scheduled boost | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Promotion prices published | Not verified | Not verified | Not verified | Yes (Rs. 500) | Not verified | Not verified |
| Credits wallet | Not verified | Yes | Not verified | Not verified | Not verified | Not verified |
| Membership / business plans | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Seller shop pages | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Member / verified badge | Yes | Not verified | Not verified | Not verified | Not verified | Not verified |
| Seller analytics | Yes (members) | Not verified | Not verified | Not verified | Not verified | Not verified |
| Seller reviews / ratings | Not verified | Not verified | Not verified | Not verified | Not verified | Not verified |
| Jobs section | Yes | No | Not verified | Yes (TimesJobs) | Not verified | Not verified |
| Leasing / finance integration | Not verified | Not verified | Yes | Not verified | Not verified | Not verified |
| Print newspaper ad booking | No (not seen) | Not verified | Not verified | Yes | Not verified | No |
| Banner advertising | Yes | Not verified | Not verified | Yes ("Advertise with us") | Not verified | Not verified |
| Card payment accepted | Not verified | Not verified | Not verified | Yes | Not verified | Not verified |
| iOS app | Yes (4.4, 979) | Yes (4.6, 141) | Yes (4.5, 2) | Not verified | Not verified | Yes (Facebook app) |
| Android app | Yes (4.6) | Not verified | Not verified | Not verified | Not verified | Yes (Facebook app) |
| Phone support line | Yes | Not verified | Not verified | Yes | Not verified | Not verified |

---

## 8. Gaps to close by hand (a person with a browser)

1. ikman Boost Ad and membership **prices** (FAQ site and logged-in posting flow).
2. ikman free-ad photo limit, review time, ad lifetime, sort options, full district/city list, payment methods.
3. riyasewana.com and patpat.lk: every on-site item (both block automated readers).
4. hitad.lk listing and ad pages (server error today).
5. Google Play install counts for all apps.
6. Facebook Marketplace: current features in Sri Lanka, from a logged-in account.
7. Structured data (JSON-LD) and hreflang on all sites — view page source.

---

## 9. Sources (all accessed 25 Nov 2026)

**ikman.lk (read directly)**
- https://ikman.lk/
- https://ikman.lk/si
- https://ikman.lk/en/sitemap
- https://ikman.lk/en/boost-ad
- https://ikman.lk/en/membership
- https://ikman.lk/en/stay-safe
- https://ikman.lk/en/help/about
- https://ikman.lk/en/help/contact
- https://ikman.lk/en/terms
- https://ikman.lk/en/post-ad (login page)
- https://ikman.lk/en/ads/sri-lanka/vehicles
- https://ikman.lk/en/ads/sri-lanka/cars
- https://ikman.lk/en/ads/colombo/cars
- https://ikman.lk/en/ad/toyota-roomy-g-grade-2023-for-sale-colombo-57
- https://ikman.lk/en/jobs
- https://ikman.lk/en/advertising (title only)
- https://helpcenteren.ikman.lk (no content readable)
- https://blog.ikman.lk/en/introducing-the-new-boost-your-ad-feature-on-ikman/
- https://blog.ikman.lk/en/?p=4109
- https://apps.apple.com/us/app/id991709749
- https://play.google.com/store/apps/details?id=lk.ikman (title only)
- https://play.google.com/store/apps/developer?id=ikman

**ikman.lk (secondary)**
- https://en.wikipedia.org/wiki/Ikman.lk
- https://www.semrush.com/website/ikman.lk/overview/
- https://bizenglish.adaderana.lk/ikman-lk-offers-options-to-attract-more-buyers-for-listed-advertisements/ (404 today; search snippet only)
- https://www.ft.lk/Business/ikman-lk-offers-free-ad-listings-special-promos-to-help-sellers-navigate-COVID-19-challenges/34-707979 (search snippet only)
- https://bizenglish.adaderana.lk/ikman-secures-4-top-rankings-on-digital-outlook-sri-lanka-2023-the-annual-market-insight-report (404 today; search snippet only)

**riyasewana.com**
- https://riyasewana.com/ and https://www.riyasewana.com/ — HTTP 403
- https://apps.apple.com/us/app/id1583270163
- https://vi.semrush.com/website/riyasewana.com/competitors (search snippet only)

**patpat.lk**
- https://www.patpat.lk/ and https://patpat.lk/en — HTTP 403
- https://apps.apple.com/us/app/patpat-lk/id1385368825
- https://patpat.lk/en/blog , https://patpat.lk/si/blog (search-result titles only)
- https://cdb.lk/sustainability (search snippet only)

**hitad.lk**
- https://www.hitad.lk/
- https://www.hitad.lk/faq
- https://www.hitad.lk/post
- https://www.hitad.lk/print
- https://www.hitad.lk/terms
- https://www.hitad.lk/search — HTTP 500
- https://apps.apple.com/gb/app/hitad/id1496782224 — 404 on fetch (seen in search results)

**buyandsell.lk**
- https://buyandsell.lk/ and https://www.buyandsell.lk/ — 301 to https://lakpura.com/ (which returned 403)

**Facebook Marketplace**
- https://www.facebook.com/marketplace/colombo/ — could not be fetched
- https://www.ft.lk/business/Facebook-Marketplace-comes-to-Sri-Lanka/34-721475
- https://www.themorning.lk/facebook-marketplace-comes-to-sri-lanka (search result only)
