# Feature catalogue

Version 1.0, 25 Nov 2026. The single list of features with stable ids. Other documents refer to these ids.

**Columns**

- **Release:** MVP · R2 · R3 · Future (`08-product-requirements-document.md` §6).
- **Phase:** roadmap phase 0–9 (`15-development-roadmap.md`).
- **Cx:** complexity — L (days), M (weeks), H (months or partner-dependent).
- **Basis:** why it is here. [C] user complaint, [V] verified practice elsewhere, [O] observed in a secondary source, [Law] legal duty as summarised in `06`, [Core] a classifieds site cannot work without it, [R] our recommendation.

Totals: 128 features — 66 MVP, 29 R2, 26 R3, 7 Future. (`BIZ-04` is counted in the MVP; its fuller version arrives in R2.)

## Accounts and identity (ACC)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| ACC-01 | Sign in by mobile number and one-time code; WhatsApp first, SMS fallback | MVP | 1 | M | [Core]; ikman and hitad offer mobile OTP [V] |
| ACC-02 | Sign in with Google | MVP | 1 | L | ikman, hitad [V] |
| ACC-03 | Sign in by email, for users without a Sri Lankan number | MVP | 1 | L | Users abroad reported being blocked [C] |
| ACC-04 | Profile: name, photo, language, district | MVP | 1 | L | [Core] |
| ACC-05 | Public seller profile with trust facts and live ads | MVP | 2 | L | Sellers not verified [C] |
| ACC-06 | Settings: privacy, notification channels, consent ledger | MVP | 1 | M | [Law] PDPA; upselling calls [C] |
| ACC-07 | Download my data; delete my account | MVP | 4 | M | [Law] PDPA |
| ACC-08 | Optional identity verification (NIC or passport, checked by staff) | R2 | 5 | M | Carousell [V]; not sufficient alone [V] |
| ACC-09 | Passkeys | R3 | 8 | M | Laravel package is pre-1.0 [V] |
| ACC-10 | Staff accounts with two-factor sign-in and roles | MVP | 1 | M | [R] security |

## Listings (LST)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| LST-01 | Posting wizard generated from the category definition | MVP | 2 | H | [Core]; brief requires data-driven categories |
| LST-02 | Photos: up to 10, reduced on the phone, reorder, location data removed | MVP | 2 | H | riyasewana 10, hitad 8 [V] |
| LST-03 | Draft autosave and resume on another device | MVP | 2 | M | [R] |
| LST-04 | Cost and expiry date shown at the first step of posting | MVP | 2 | L | Hidden fees and durations [C] |
| LST-05 | Manage ads: edit, pause, mark sold, renew, delete | MVP | 2 | M | [Core] |
| LST-06 | Lifecycle: 60-day ads, reminders, free renewal, expiry | MVP | 2 | M | hitad states 30 days [V] |
| LST-07 | Ad types: for sale, for rent, wanted (services in R2) | MVP | 2 | M | [Core] |
| LST-08 | Attribute labels and values in three languages on every ad | MVP | 2 | M | [R] |
| LST-09 | Duplicate detection within one account (text and image fingerprint) | MVP | 2 | M | Duplicate ads [C, weak] |
| LST-10 | Short video on vehicle and property ads | R3 | 8 | H | Not verified at any local competitor [NV] |
| LST-11 | Scheduled publishing and automatic renewal | R2 | 5 | M | ikman auto re-post, Mudah scheduler [V] |
| LST-12 | Bulk upload by CSV or Excel | R2 | 5 | M | Dealer need [R] |
| LST-13 | Translate an ad on request, marked as machine translation | R3 | 7 | M | Quality unverified [NV] |
| LST-14 | Vehicle and property specifics: registered owner, transfer checklist, advertised-by, rent advance | MVP | 2 | L | Open papers [O]; misleading rental ads [C] |

## Search and discovery (SRC)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| SRC-01 | Keyword search with spelling tolerance in Sinhala, Tamil and English | MVP | 3 | H | [Core] |
| SRC-02 | Romanised Sinhala and Tamil matching; staff-managed synonym dictionary | MVP | 3 | H | Romanised Sinhala is common [O] |
| SRC-03 | Filters generated per category, with counts | MVP | 3 | M | [Core] |
| SRC-04 | Location filter: province, district, city | MVP | 3 | L | [Core] |
| SRC-05 | Sort by relevance, newest, price | MVP | 3 | L | [Core] |
| SRC-06 | Saved searches | MVP | 4 | M | ikman, riyasewana [V] |
| SRC-07 | Search alerts by email and web push | MVP | 4 | M | patpat, hitad [V] |
| SRC-08 | Radius search | R2 | 5 | M | Facebook Marketplace filters by distance [O] |
| SRC-09 | Map browsing for property | R3 | 8 | H | [R] |
| SRC-10 | Recently viewed | MVP | 4 | L | [R] |
| SRC-11 | Similar ads | MVP | 3 | L | [R] |
| SRC-12 | Natural-language search, as an experiment | R3 | 8 | M | OLX, eBay, Avito [O] |
| SRC-13 | Voice search | Future | 9 | H | Phone keyboards already offer voice typing |
| SRC-14 | Search by image | Future | 9 | H | Value unproven |
| SRC-15 | Personalised ranking | R3 | 8 | M | Needs behaviour data |
| SRC-16 | Autocomplete | MVP | 3 | M | [R] |

## Buyer features (BUY)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| BUY-01 | Favourites | MVP | 4 | L | ikman, patpat [V] |
| BUY-02 | Compare ads side by side | R2 | 5 | M | [R] |
| BUY-03 | Price-drop alerts on favourites | R2 | 5 | L | [R] |
| BUY-04 | Offers in chat: accept, decline, counter | R2 | 5 | M | [R] |
| BUY-05 | Viewing and appointment requests | R3 | 8 | M | [R] |
| BUY-06 | Inspection booking with partner garages | R3 | 8 | H | Mudah, Gumtree [V] |
| BUY-07 | Safety guidance in context, per category | MVP | 4 | L | Police warnings [O] |
| BUY-08 | Distance to the seller's town | R2 | 5 | L | [R] |

## Messaging and contact (MSG)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| MSG-01 | Real-time chat between buyer and seller | MVP | 4 | H | ikman, patpat [V] |
| MSG-02 | Phone number shown only after a logged, limited reveal; chat-only option; verified numbers only | MVP | 4 | M | Number harvesting, wrong number on ad [C] |
| MSG-03 | WhatsApp button with the ad referenced | MVP | 4 | L | ikman [V]; WhatsApp 16.5 m users [O] |
| MSG-04 | Chat safety: trust labels, links not clickable, warnings on advance payment and payment receipts | MVP | 4 | M | Police warnings [O]; Carousell [V] |
| MSG-05 | Quick replies | R2 | 5 | L | [R] |
| MSG-06 | Images in chat, with a receipt warning | R2 | 5 | M | Fake receipts [O] |
| MSG-07 | Block and report from chat | MVP | 4 | L | [R] |
| MSG-08 | AI reply drafts for businesses | R3 | 7 | M | Kleinanzeigen, Meta, Avito [O] |
| MSG-09 | Masked calling through virtual numbers | Future | 9 | H | Local feasibility not verified [NV] |

## Notifications (NTF)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| NTF-01 | In-app notification centre | MVP | 2 | M | [Core] |
| NTF-02 | Web push | MVP | 4 | M | [R] |
| NTF-03 | Email | MVP | 2 | L | [Core] |
| NTF-04 | SMS for sign-in codes and critical notices | MVP | 2 | M | Feature phones about 23% of devices [O] |
| NTF-05 | WhatsApp alerts (utility templates), with consent | R2 | 5 | M | About USD 0.002 a message [O] |
| NTF-06 | Preferences per type and channel; separate marketing consent | MVP | 4 | M | [Law] PDPA |

## Trust and safety (TRS)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| TRS-01 | Report an ad, user or message, with reasons and an outcome notice | MVP | 4 | M | ikman has "Report this ad" [V] |
| TRS-02 | Moderation queue: risk-based review, rule code and reason on every decision, fix and resubmit, appeal; staff cannot edit ads | MVP | 2 | H | Unexplained moderation [C] |
| TRS-03 | Risk rules: velocity, new account in a high-risk category, price outlier, links and numbers in text | MVP | 2 | M | Scam ads [C][O] |
| TRS-04 | Prohibited and gated categories and items | MVP | 2 | M | [Law] SLBFE, NATA, NMRA, Firearms |
| TRS-05 | Trust facts on ads, profiles and in chat | MVP | 4 | L | No seller verification [C] |
| TRS-06 | Reviews and ratings tied to real contact; seller reply | R2 | 5 | M | ikman has none [C]; CAA on fake reviews [Law] |
| TRS-07 | Device signals and ban-evasion detection | R2 | 5 | M | [R]; needs an impact assessment |
| TRS-08 | AI pre-screen that sorts the moderation queue | R3 | 7 | M | OLX [V] |
| TRS-09 | Seller risk score from transparent rules | R3 | 7 | M | [R] |
| TRS-10 | Stolen-goods checks: private IMEI and chassis number matching across ads | R3 | 8 | M | No public registry found [NV] |
| TRS-11 | Account security: login alerts, session list, re-verification for sensitive changes | MVP | 1 | M | [R] |
| TRS-12 | Law-enforcement request procedure, takedown log, legal hold | MVP | 4 | L | [Law] Online Safety Act |
| TRS-13 | Public rules and a yearly transparency note | R2 | 5 | L | [R] |

## Business tools (BIZ)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| BIZ-01 | Business accounts with document verification and badge | R2 | 5 | M | Mudah, Gumtree, Carousell [V] |
| BIZ-02 | Shop page: logo, hours, branches, all ads | R2 | 5 | M | ikman, Mudah [V] |
| BIZ-03 | Team members with roles | R2 | 5 | M | Mudah sub-users [V] |
| BIZ-04 | Ad statistics: views, reveals, chats, saves — basic for everyone at MVP, trends and comparisons in R2 | MVP / R2 | 4 / 5 | M | Members-only on ikman [V] |
| BIZ-05 | Lead inbox with status and assignment | R2 | 5 | M | [R]; Avito, OLX [O] |
| BIZ-06 | Bulk edit, renew, pause, mark sold | R2 | 5 | M | [R] |
| BIZ-07 | Stock feed and partner API | R3 | 8 | H | On demand |
| BIZ-08 | Inventory status: available, reserved, sold | R2 | 5 | L | [R] |
| BIZ-09 | Automatic renewal and scheduling for business ads | R2 | 5 | L | ikman, Mudah [V] |
| BIZ-10 | WhatsApp Business link on shop and ads | R2 | 5 | L | [R] |

## Monetization (PAY)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| PAY-01 | Public price list; nothing charged without a prior summary | MVP | 2 | L | Hidden fees [C]; CAA [Law] |
| PAY-02 | Boosts: Bump, Top ad, Urgent, Featured — labelled slots and a results page | R2 | 6 | M | ikman, riyasewana, hitad, Mudah [V] |
| PAY-03 | Checkout through a gateway; invoices and receipts | R2 | 6 | H | PayHere terms [V] |
| PAY-04 | Business plans sold as prepaid periods | R2 | 6 | M | ikman membership [V] |
| PAY-05 | Prepaid credits wallet | R3 | 8 | M | riyasewana, Mudah [V] |
| PAY-06 | Automatic renewal billing | R3 | 8 | M | Needs a higher gateway plan [V] |
| PAY-07 | Directly sold banners and category sponsorship | R3 | 8 | M | ikman, hitad [V] |
| PAY-08 | Fee for extra live ads beyond a business plan | R3 | 8 | L | Craigslist [V] |
| PAY-09 | Lead-based pricing | Future | 9 | H | Etsy, Jiji [O] |
| PAY-10 | Protected payment (pay and collect) through a licensed partner | Future | 9 | H | Gumtree [O]; blocked locally pending legal and gateway answers [V][NV] |
| PAY-11 | Promo codes and launch credits | R2 | 6 | L | ikman promo codes [V] |
| PAY-12 | Refunds with a published policy and two-person approval | R2 | 6 | M | Slow refunds [C] |

## AI assistance (AI)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| AI-01 | Listing draft from photos, with a mandatory check step | R3 | 7 | M | eBay, Mercari, Kleinanzeigen, OLX, Meta [V/O] |
| AI-02 | Image quality checks: blur, darkness, screenshots, numbers in images | R3 | 7 | M | AutoTrader [V] |
| AI-03 | Price guidance from comparable ads (statistics; guidance only) | R3 | 7 | M | eBay, Mercari, Mudah [V/O]; OLX consent rule [V] |
| AI-04 | Duplicate detection across accounts | R3 | 7 | M | [R] |
| AI-05 | Scam and policy pre-screen of text and images | R3 | 7 | M | OLX [V] |
| AI-06 | Translation engine for Sinhala, Tamil and English | R3 | 7 | M | Quality unverified [NV] |
| AI-07 | Natural-language query to filters (powers SRC-12) | R3 | 8 | M | [O] |
| AI-08 | Recommendations from behaviour | R3 | 8 | M | [R] |
| AI-09 | AI support assistant | Future | 9 | H | Gumtree Australia [O] |
| AI-10 | Trained seller-risk model | Future | 9 | H | Needs labelled outcomes |

## Back office (ADM)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| ADM-01 | Categories, attributes, options and locations editor with live form preview | MVP | 1 | M | Data-driven categories |
| ADM-02 | Moderation console with risk-sorted queues and seller history | MVP | 2 | H | [C] |
| ADM-03 | User management: search, warnings, suspensions, bans | MVP | 2 | M | [Core] |
| ADM-04 | Append-only audit log and viewer | MVP | 1 | M | [R] |
| ADM-05 | Pages, safety notices and rule codes in three languages | MVP | 4 | L | [R] |
| ADM-06 | Plans, prices and promo codes | R2 | 6 | M | [R] |
| ADM-07 | Finance: orders, payments, invoices, refunds, reconciliation | R2 | 6 | M | [R] |
| ADM-08 | Marketplace health dashboard | MVP | 4 | M | [R] |
| ADM-09 | Feature flags and settings | MVP | 1 | L | [R] |
| ADM-10 | Search synonym dictionary editor | MVP | 3 | L | No engine has a Sinhala stemmer [V] |

## SEO (SEO)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| SEO-01 | Server-rendered pages, canonical URLs, hreflang for three languages | MVP | 3 | M | ikman's SEO depth [V] |
| SEO-02 | Structured data for ads, breadcrumbs, lists | MVP | 3 | M | [R] |
| SEO-03 | XML sitemaps, kept current | MVP | 3 | L | [R] |
| SEO-04 | Category × place landing pages with indexing rules | MVP | 3 | M | ikman pattern [V] |
| SEO-05 | Sold and expired ad handling | MVP | 3 | L | [R] |

## Platform (PLT)

| Id | Feature | Release | Phase | Cx | Basis |
|---|---|---|---|---|---|
| PLT-01 | Installable web app, offline shell, data-saver mode | MVP | 4 | M | App lag complaints [C]; ikman has a data-saving mode [V] |
| PLT-02 | Android and iOS apps | R3 | 8 | H | All competitors have apps [V] |
| PLT-03 | Versioned API, used by the Next.js site from the start; partners in R3 | MVP | 1 | M | Owner chose a Next.js front end |
| PLT-04 | Market, currency and locale in the schema from day one | MVP | 1 | L | International option at low cost |
| PLT-05 | Error tracking, monitoring, backups, restore drills | MVP | 1 | M | [R] |

## Features considered and rejected

| Feature | Why not |
|---|---|
| Our own delivery service | ikman withdrew its own [V]; capital and operations heavy |
| Buying and reselling vehicles | OLX Autos was wound down [O] |
| Third-party programmatic advertising | Slows pages; complained about [C] |
| Paid "trusted seller" badge | A trust signal that can be bought is not one |
| Auctions | No evidence of demand; adds payment and dispute complexity |
| Conversational shopping assistant at launch | High cost per session; unproven value; language quality unverified |
| Scraping or importing ads from other sites | Unlawful use of others' content; destroys trust |
| Print ad booking | hitad's niche; not our audience |
