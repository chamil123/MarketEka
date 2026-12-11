# 01 — Market overview

Research date: **25 Nov 2026**. Working name of the product: **Marketeka** (marketeka.com).

## How claims are labelled in every document

| Label | Meaning |
|---|---|
| **[V]** Verified fact | Read on the platform's, provider's or regulator's own page on 25 Nov 2026 |
| **[O]** Observation | From a secondary source (press, law-firm note, third-party tracker, search excerpt) |
| **[C]** User complaint | What users wrote in public reviews. A complaint is a report, not a proven fact about the platform |
| **[R]** Recommendation | Our proposal, with its reason |
| **[A]** Assumption | Something we are taking as true until tested |
| **[NV]** Not verified | Could not be confirmed. It does **not** mean "absent" |

The raw research, with every source URL, is in `_research-notes/` (files A–E). Each document here cites the note and the main URL.

## 1. Research method and its limits

- Public pages were read with an automated page reader on 25 Nov 2026. No login, CAPTCHA or access block was bypassed.
- The reader returns text only. Anything drawn by JavaScript (filter panels, galleries, structured data) was not visible.
- **Blocked or unreadable:** riyasewana.com (HTTP 403), patpat.lk (HTTP 403), Facebook Marketplace (login needed), ikman's FAQ site (JavaScript only), Reddit, Google Play review text, several CBSL and HDX pages.
- **buyandsell.lk no longer exists as a classifieds site**: it redirects to lakpura.com [V].
- No folder contents existed at `E:\CHAMIL\PROJECTS\marketeka.com` before this work: there was no repository, source code or earlier documentation to inspect. The architecture is therefore a fresh recommendation, not an extension of an existing stack.

## 2. The country in numbers

| Figure | Value | Label | Source |
|---|---|---|---|
| Population (Census 2024, final) | 21,781,800 | [O] | ft.lk, census report not opened |
| Ethnic groups | Sinhalese 74.1%, Sri Lankan Tamil 12.3%, Sri Lanka Moor 10.5% | [O] | same |
| First-language shares | Not retrieved | [NV] | census language tables not read |
| Median age | 33.6 | [V] | datareportal.com/reports/digital-2027-sri-lanka |
| Internet users | 14.9 million, 63.7% (Oct 2026) | [V] | DataReportal |
| Households with a desktop or laptop | 21.3% (2025) | [O] | DCS bulletin via Daily Mirror |
| Active mobile devices | 24.82 million: smartphones and tablets 17.59 m (about 71%), feature phones 5.61 m (about 23%) | [O] | TRCSL figures via Daily Mirror, 25 Aug 2026 |
| Median mobile download speed | 59.24 Mbps (Aug 2026) | [V] | DataReportal |
| App users | WhatsApp 16.54 m, Facebook 16.50 m, YouTube 16.00 m, TikTok 13.61 m (mid-2026) | [O] | TRCSL via Daily Mirror |
| Preferred online payment | Cash on delivery 52%, cards 35%, bank transfer 8%, BNPL 3%, e-wallets 1% or less (2025 survey, sample size not stated) | [O] | Digital Outlook Sri Lanka 2025 via Daily Mirror, 2 May 2025 |
| Mobile vs desktop share | StatCounter shows 70% desktop (Oct 2026); this contradicts the 21.3% computer ownership figure | [NV] | Treat as unknown; measure our own traffic |
| Size of the classifieds market | No published figure found | [NV] | — |

What these numbers mean for the product:

1. **Phone first.** Most people reach the internet on a phone, and one device in four is a feature phone. Identity must be the mobile number, and SMS must always work as a fallback [R].
2. **WhatsApp is the default messenger.** It has as many users as Facebook. Contact by WhatsApp is expected, and WhatsApp is also where scams are completed (section 5) [O].
3. **Cash and bank transfer dominate.** A card-only checkout would exclude most people. Our own paid products need a non-card path [R].
4. **Three languages, with romanised Sinhala widely typed.** In one research corpus 28,043 of 63,471 comments were romanised Sinhala [O] (notes D §6).

## 3. Who is in the market

| Platform | Owner | Scope | Scale evidence | Label |
|---|---|---|---|---|
| ikman.lk | Saltside Technologies AB | General, 15 top categories | About 363,000 live ads (sum of homepage counts); 84,344 vehicle ads; 964,000 job-seeker profiles | [V] |
| riyasewana.com | Riyasewana Lanka (Pvt) Ltd | Vehicles only | Site blocked. iOS app 4.6 from 141 ratings | [V] app store only |
| patpat.lk | Citizens Development Business Finance PLC (CDB) | Vehicles, property, electronics; leasing applications in the app | Site blocked. iOS app 4.5 from 2 ratings | [V] app store only |
| hitad.lk | Wijeya Newspapers Ltd | General, 12 categories, tied to print classifieds | No traffic figure | [V] |
| Facebook Marketplace | Meta | General, free, inside Facebook | Launched in Sri Lanka Aug 2021; no usage figure | [O] |
| buyandsell.lk | — | Not an active classifieds site (301 redirect to lakpura.com) | — | [V] |

Third-party traffic estimates disagree with each other and with ikman's own old press claim, so none is used as a planning number:

- Semrush (11 Nov 2026): ikman.lk 3.15 million visits in Oct 2026, 1.38 million in Sep 2026 [O].
- An undated Semrush competitor page lists riyasewana.com at 3.54 million [O].
- ikman's 2023 press claim of "over 4 million monthly users": seen in a search snippet only [NV].

## 4. How the market is structured

These are our readings of the evidence, each with its basis.

1. **One general leader, strong verticals around it.** ikman covers everything; riyasewana is vehicles only and free; patpat belongs to a finance company and sells leasing; hitad belongs to a newspaper group and sells print plus web. Each challenger has a reason to exist beyond "another classifieds site" [V facts, our reading].
2. **Three categories carry most of the supply.** On ikman, Vehicles (85,840), Property (69,547), Mobiles & Tablets (68,070) and Electronics (62,027) hold about 285,000 of about 363,000 ads, or 79% [V].
3. **Everyone gives the basic listing away.** ikman, riyasewana, patpat and hitad all state that posting is free [V]. Revenue comes from promotion (Top Ad, Bump Up), memberships, banners and side services.
4. **Nobody was seen offering seller ratings.** ikman confirmed in a Sept 2026 reply that it has no such feature [C + platform reply]. For the others it could not be checked [NV].
5. **The leader's parent has shrunk to one market.** Saltside sold Tonaton (Ghana) in 2022 and Bikroy (Bangladesh) in May 2026, both to Jiji; ikman is its remaining main asset [O] (notes C §12). What this means for ikman's investment or ownership is a guess [NV].
6. **The real competitor for casual sellers is Facebook and WhatsApp**, not another website. Police scam warnings name Facebook, ikman and WhatsApp together [O] (notes B §3).

## 5. The problem that defines the market: trust

Official warnings in the last twelve months describe a consistent pattern [O] (notes B §3, D §7):

| Pattern | Reported by | Date |
|---|---|---|
| Cheap phones and electronics advertised; a "reservation" advance of Rs. 5,000–20,000 is taken; the seller then blocks the buyer | Police, via The Morning (names Facebook, ikman, WhatsApp) | 31 Dec 2025 |
| Cement or roofing sheets advertised cheaply; a real dealer delivers; the buyer is told to pay the scammer's account | Police, via Ceylon Wire (names ikman, Facebook Marketplace) | 17 Aug 2026 |
| Buyers send sellers AI-made or edited bank receipts and press for the goods | Police, via Newswire | 11 Oct 2026 |
| Fraud by people posing as online sellers is rising | SLCERT, via Ada Derana | 22 Dec 2025 |
| Most overseas-job ads investigated on social media were fake | SLBFE, via Hiru News | — |

Every one of these ends in a payment arranged **outside** the platform, by phone or WhatsApp. That is the design problem: the platform cannot see the payment, so it has to act before it, in the listing, the profile and the chat.

## 6. Legal and tax setting (summary)

Full detail and sources are in `06-sri-lanka-market-requirements.md`.

- **Personal Data Protection Act**: the lawful-processing and controller duties start on **1 Jan 2027** [O] (Daily FT, 10 Aug 2026; the gazette itself was not read).
- **Consumer Affairs Authority direction (Gazette 2332/15, May 2023)** already applies to platform operators: accurate seller identity, transparent prices, no fake reviews [O].
- **Category rules**: overseas-job ads need SLBFE approval; tobacco and alcohol advertising is prohibited; medicines need NMRA registration; firearms are licence-only [O].
- **Tax**: VAT 18% above LKR 60 million a year; SSCL threshold LKR 36 million a year from 1 Jul 2026 [O].

## 7. What we do not know

| Unknown | Why it matters | How to close it |
|---|---|---|
| ikman's current boost and membership prices | Sets the price ceiling for our own products | A person logs in and reads the posting flow and FAQ |
| Everything on riyasewana.com and patpat.lk | Vehicles are the largest category | A person browses both sites |
| Market size and real traffic | Sizing revenue | None reliable; build the plan on unit costs, not on market share |
| Mobile vs desktop share | Layout priorities | Measure from our first day |
| What ordinary buyers complain about | Reddit and Google Play were unreadable | A person reads both |
| Whether any gateway will carry buyer-to-seller money | Decides if protected payment is possible at all | Ask PayHere, WEBXPAY and a lawyer |

## 8. Sources

Main sources for this document (all accessed 25 Nov 2026): ikman.lk homepage and category pages; apps.apple.com listings for ikman, Riyasewana and patpat; hitad.lk; datareportal.com/reports/digital-2027-sri-lanka; Daily Mirror 25 Aug 2026 (TRCSL figures) and 2 May 2025 (Digital Outlook); The Morning 31 Dec 2025; Ceylon Wire 17 Aug 2026; Newswire 11 Oct 2026; Ada Derana 22 Dec 2025. Full URLs are in `_research-notes/A`, `B` and `D`.
