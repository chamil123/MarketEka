# 06 — Sri Lanka market requirements

Research date: **25 Nov 2026**. Labels as defined in `01-market-overview.md`. Raw notes with every URL: `_research-notes/D-sri-lanka-specifics.md`.

**This document is not legal or tax advice.** Section 9 needs a Sri Lankan lawyer and an accountant before launch.

## 1. Languages (Sinhala, Tamil, English)

| Requirement | Reason | Label |
|---|---|---|
| The whole interface in Sinhala, Tamil and English, switchable at any time, remembered per user | ikman already offers all three [V]; it is the entry ticket | [R] |
| A seller writes in any one language. Category, attribute labels and values ("Automatic", "Petrol") show in the reader's language because they are stored as data with three translations | Makes every ad partly readable to everyone without machine translation | [R] |
| Search understands romanised Sinhala and Tamil | Romanised Sinhala is widely typed and has no standard spelling [O] | [R] |
| One Unicode policy: normalise to NFC; choose one rule for the zero-width joiner; apply it to ads and queries alike | The same visible Sinhala word can be stored in more than one way [background, not verified from a source] | [R] |
| Count and cut text by grapheme cluster, not by code point | Otherwise titles are cut mid-letter | [R] |
| Detect and refuse text pasted from legacy non-Unicode Sinhala fonts, with a helpful message | hitad states Sinhala ads need Sinhala Unicode [V] | [R] |
| SMS in Sinhala or Tamil holds 70 characters, not 160 | Message templates must be written to fit | [background] |
| Machine translation of ad text only on demand, marked as such, after a test with native readers | Quality on colloquial ads is unknown [NV] | [R] |

## 2. Phone numbers and verification

- Country code +94. Accept `07X XXXXXXX` and `+94 7X XXXXXXX`; store in E.164. Validation `^(?:\+94|0)7[0-8]\d{7}$` [background].
- **Do not infer the operator from the prefix.** Number portability has been in preparation with repeated delays [O]; its status is not verified.
- **OTP channel order [R]:** WhatsApp authentication template first, SMS fallback.
  - WhatsApp authentication and utility templates for Sri Lanka cost about USD 0.002 a message since 1 Oct 2026 [O] (BSP documentation; Meta's own page could not be loaded). The low rate applies when the sending business is Sri Lanka-based; the exact rule is not verified.
  - Local SMS aggregators publish about LKR 0.60–1.10 per SMS [V] (text.lk, notify.lk). International routes cost roughly USD 0.24–0.48 [O], about 100 times more, so OTP must use a local gateway.
  - About 23% of active devices are feature phones [O], so SMS can never be removed.
- Alphanumeric sender IDs must be registered in advance with the operators; allow about three weeks [V] (Twilio's Sri Lanka guideline). **Start this in Phase 0.**
- Mobitel carries only OTP and transactional traffic on registered IDs [V, same source]. Marketing by SMS is not planned.
- One Dialog bulk-SMS product does not deliver between 8 pm and 8 am (known from another project; not re-verified). Ask the chosen gateway whether OTP is exempt before signing.
- Every OTP message ends with: "Never share this code. We never ask for it." [R] (police and CBSL advice [O]).
- Foreign numbers (owners abroad): sign in by email or Google; phone verification by WhatsApp where possible [R].

## 3. Locations

| Requirement | Detail | Label |
|---|---|---|
| Hierarchy | Province (9) → district (25) → city (about 2,150) → optional area. Users choose district and city | [R] |
| Seed data | `github.com/madurapa/sri-lanka-provinces-districts-cities`: 9 provinces, 25 districts, 2,154 cities, names in English, Sinhala and Tamil, coordinates and postcode, MIT licence, last commit 4 Jul 2026 [V, 27 Nov 2026]. Audited 27 Nov 2026: delivery points, rows in the wrong district and bad coordinates found and fixed or flagged (`data/locations/README.md`); native-speaker review still needed | [V] |
| Boundaries | HDX administrative boundaries to GN division, CC BY-IGO [O]. Needed only if map browsing is built | [O] |
| Postal codes | Five digits. No official open dataset found [NV]. Keep as an optional attribute of a city; do not use for search | [R] |
| Colombo areas | "Colombo 5" style areas are how people search; ikman uses them [V]. Model them as cities under Colombo district, with aliases (Havelock Town, Kirulapone) | [R] |
| Aliases | Each place carries alternative spellings in three scripts and romanised forms | [R] |
| DS and GN divisions | Not used; people search by town | [R] |

## 4. Currency and prices

- LKR only at launch, shown as "Rs. 4,850,000". Whole rupees for ad prices; cents kept only in invoices.
- Sri Lankan habits to support in input and search [A]: "lakhs" and "million" ("48.5 lakhs", "4.85 mn"); "negotiable"; "price on request" disallowed in categories where price is required (CAA direction on transparent prices [O]).
- Schema carries a currency code so another market can be added without a migration (`PLT-04`).

## 5. Payments

### 5.1 What the gateways publish (fetched 25 Nov 2026)

| Gateway | Fees | Recurring billing | Card on file we can charge | Important limits | Label |
|---|---|---|---|---|---|
| **PayHere** | Lite 3.30%, no monthly fee, max LKR 50,000 per payment and LKR 200,000 a month. Plus 2.99% + LKR 3,990 a month. Premium 2.69% + LKR 9,990 a month. HelaPay 1.99%. No setup fee. Settlement T+2 | Plus and above | Premium only; Visa and Mastercard only | **Lists "multi-vendor platforms" as an unsupported business model.** Restricts gems and jewellery, dating, astrology | [V] payhere.lk/fees, support.payhere.lk |
| **DirectPay** | Starter 3.5%, no monthly fee. Pro 2.9% + LKR 3,000 a month. Privilege 2.6% + LKR 8,000 a month | Pro and above | Pro and above, LKR 8 per stored card per month | — | [V] directpay.lk/ipg |
| **WEBXPAY** | Online per-method rates could not be read. Packages from LKR 10,000 for 12 months. LKR settlement T+1 | Not stated | On request | APIs and plug-ins are not in the Starter package. About 28 methods listed, including LANKAQR, eZ Cash, KOKO | [V] webxpay.com/pricing; rates [NV] |
| **OnePay** | Standard rate not on the pricing page; LKR 1,500 on approval; LANKAQR 1% | Advertised | [NV] | — | [V]/[O] |
| **Payments.lk (Payable)** | Cards from 2.29%, LANKAQR from 0.99%, no setup or monthly fee | [NV] | [NV] | — | [O] Daily Mirror, 18 Sep 2026 |
| **Genie Business** | Not published | [NV] | [NV] | — | [V] site, prices [NV] |
| **Bank gateways** | Only dated or third-party figures | [NV] | [NV] | Setup and annual fees | [O] |
| **LANKAQR** | 1% cap; no merchant fee up to LKR 5,000 since 6 Apr 2026 | No (push payment) | No | Available through WEBXPAY, OnePay, Payments.lk; not listed by PayHere | [O] |
| **Stripe** | Not available in Sri Lanka | — | — | — | [V] stripe.com/global |
| **PayPal** | Inward payments only, since 15 May 2026, starting with exporters | — | — | Not a local checkout | [O] |

### 5.2 What this means

1. **Our own products (boosts, business plans) are ordinary merchant sales.** Any of these gateways can take them. Recommended start: **PayHere**, because its fees, limits, APIs and refund API are fully published and it has no setup fee [R]. Start on Lite; move to Plus when sales pass LKR 200,000 a month.
2. **Buyer-to-seller money is a different matter.** PayHere states it does not support multi-vendor platforms [V]; no other gateway publishes a position [NV]; holding customers' money may need a CBSL licence [NV]. **No escrow, "buy now" or pay-and-collect before a written answer from a gateway and a lawyer.**
3. **Subscriptions.** Automatic monthly card billing needs PayHere Plus (PayHere-managed schedule) or Premium (charges we control), or DirectPay Pro [V]. Start by selling prepaid periods (1, 3, 12 months) with a renewal reminder; add automatic renewal later (`PAY-04`, `PAY-06`) [R].
4. **A non-card path is needed**: cash on delivery is preferred by 52% of online shoppers and cards by 35% [O]. Offer LANKAQR through a second gateway, and bank transfer with a reference checked by staff for business plans [R].
5. **Keep payments behind one internal interface** so gateways can be added or swapped (`10-technical-architecture.md` §10) [R].
6. Refund time limits and whether fees are returned are not published by any gateway [NV]; ask before publishing our own refund policy.

## 6. Mobile-first experience

- Design for a mid-range Android phone on mobile data first; desktop second [R]. Basis: 21.3% of households own a computer [O].
- Performance budget and low-data behaviour are requirements, not polish (`12-security-performance-and-seo.md`).
- An installable web app (PWA) at launch; store apps later (`PLT-01`, `PLT-02`).

## 7. WhatsApp

| Use | Detail | Release |
|---|---|---|
| Contact the seller | Click-to-chat link with a prefilled message naming the ad (built without its link: D21 in `18`). The seller chooses whether to offer it | MVP |
| OTP | Authentication template, SMS fallback | MVP |
| Alerts to users | Utility templates (ad approved, ad expiring, new message), only with consent | R2 |
| Sharing | Share an ad to WhatsApp with a proper preview image and title | MVP |
| Marketing messages | Not planned. Marketing templates cost far more [O] and need prior consent under the PDPA [O] | — |

Once a conversation leaves for WhatsApp we cannot protect it. The button therefore shows a one-line safety reminder first [R].

## 8. Local business and dealer accounts

- Business types to recognise: registered company, sole proprietor, partnership, and individual trader without registration [A].
- Verification evidence: business registration certificate, or NIC plus proof of trade (shop photo, utility bill) for unregistered traders; checked by staff (`BIZ-01`).
- The CAA direction asks for accurate seller identity and contact details [O]; a "Trader" or "Private" label on every ad meets it simply.
- A field for a seller registration number is kept ready: the Trade Minister announced registration of online sellers in March 2026; its status is not verified [NV].

## 9. Law and regulation

### 9.1 Checklist

| # | Obligation | Law | Status | What we build |
|---|---|---|---|---|
| 1 | Lawful basis per purpose; consent provable and withdrawable | PDPA Part I | From 1 Jan 2027 [O] | Consent ledger (`ACC-06`) |
| 2 | Privacy notice with purposes, recipients, transfers, retention, rights | PDPA Part I | From 1 Jan 2027 [O] | Versioned notice; accepted version stored |
| 3 | Keep data no longer than needed | PDPA Part I | From 1 Jan 2027 [O] | Retention schedule per table (`11-database-design.md`) |
| 4 | Data protection management programme; impact assessment for ID verification and fraud scoring | PDPA Part III | From 1 Jan 2027 [O] | Documents; a processing register |
| 5 | Data Protection Officer if thresholds are met (draft: 25,000 data subjects in 12 months) | PDPA Part III | Rules were draft in Feb 2026 [O] | Named contact on the site |
| 6 | Breach notice to the Authority within 72 hours (draft rules) | PDPA Part III | Draft [O] | Incident log; bulk messaging to affected users |
| 7 | Contracts with every processor (hosting, SMS, WhatsApp provider, gateway, AI vendor) | PDPA Part III | From 1 Jan 2027 [O] | Vendor register |
| 8 | Cross-border transfer instrument or explicit consent for hosting abroad | PDPA Part III | Instruments draft [O] | Know where each data store is; legal advice on the instrument |
| 9 | Answer access, correction and erasure requests within one month | PDPA Part II | Start date [NV] | Export and delete flows (`ACC-07`) |
| 10 | Marketing messages only with prior consent; free opt-out | PDPA Part IV | Start date [NV] | Per-channel consent, read at send time (`NTF-06`) |
| 11 | Children's data is a special category | PDPA | From 1 Jan 2027 [O] | Minimum age 18 in the terms; age declaration |
| 12 | Accurate seller identity; transparent prices; no misleading ads; no fake reviews | CAA Gazette 2332/15 (2023) | In force [O] | Price required; Trader/Private label; review controls |
| 13 | Order summary and receipt for our own paid products | Same | In force [O] | Checkout review step; invoice |
| 14 | Overseas-job ads only with SLBFE approval | SLBFE Act s.37A | In force [O] | No Jobs category at launch; later a gated category |
| 15 | No tobacco or alcohol advertisements | NATA Act s.35 | In force [O] | Prohibited list; keyword screening |
| 16 | No unregistered or prescription medicines | NMRA Act | In force [O] | Prohibited / restricted list |
| 17 | No firearms or ammunition | Firearms Ordinance | In force [O] | Prohibited list |
| 18 | No protected wildlife or wildlife products | Fauna and Flora Protection Ordinance | Not verified in this research [NV] | Prohibited list |
| 19 | Takedown handling, a named contact, records | Online Safety Act 2024; Computer Crime Act | In force; the Commission had not been appointed as of Mar 2026 [O] | Report button; moderation audit trail; police request procedure (`TRS-12`) |
| 20 | Land sales cannot be concluded electronically | Electronic Transactions Act (exclusions) | Stated from background [NV] | Property flow ends at contact |
| 21 | Land cannot be transferred to foreigners, with exceptions | Land (Restrictions on Alienation) Act 2014 | In force [O] | A note on property ads aimed at buyers abroad |
| 22 | Vehicle transfer to be registered within 14 days of sale | Motor Traffic Act, as described by a commercial guide | [O] | Transfer checklist on vehicle ads |
| 23 | VAT 18% above LKR 60 million a year; SSCL above LKR 36 million a year | VAT Act; SSCL Act | Thresholds from 1 Jul 2026 [O] | Tax lines on invoices, switchable by date |
| 24 | Do not hold or pass on buyers' money without confirming licensing | Payment and Settlement Systems Act | [NV] | No escrow until confirmed |

### 9.2 Category rules as data

Rules differ by category and will change. They are stored on the category, not in code (`07-category-and-attribute-architecture.md` §6):

- **Blocked**: firearms and ammunition, tobacco, alcohol, prescription medicines, wildlife products, adult services, counterfeit goods, loans and investment schemes from unlicensed parties.
- **Gated** (extra fields and manual review): overseas jobs, medical devices, financial services, pets.
- **Warned**: building materials, phones and electronics with delivery-only sellers, rentals asking for an advance.

## 10. Cash on delivery and delivery

- Marketeka does not deliver and does not collect money for goods [R]. ikman states it no longer offers delivery [V].
- Courier cash-on-delivery fees and payout cycles are not published by any courier found [NV].
- Sellers may state "delivery available"; the ad then shows the delivery-specific safety advice ("pay when you receive and have checked the item").

## 11. Local scam prevention

The patterns and sources are listed in `01-market-overview.md` §5. Product responses:

| Scam | Response | Feature |
|---|---|---|
| Advance "reservation" payment | Warning on first chat and when words for advance, deposit or booking appear; seller trust facts on the ad | `MSG-04`, `TRS-05` |
| Fake payment receipt | Warning when an image or receipt words appear in chat | `MSG-04` |
| Third-party delivery of building materials | Category warning | `BUY-07` |
| Phishing "verify" or "payment" links | Links in chat not clickable; we never send links by chat or SMS | `MSG-04` |
| OTP harvesting | OTP wording; staff never ask for codes; no OTP shown in notifications preview where avoidable | `ACC-01` |
| Fake overseas jobs | Category absent, later gated | `TRS-04` |
| Open-paper vehicle sales | "Registered owner" question and transfer checklist | `LST-14` |

Warnings are written in all three languages and tested with ordinary users, since a warning nobody reads protects nobody [R].

## 12. Local SEO

- Three language trees with reciprocal `hreflang`; Sinhala and Tamil pages carry real translated headings, not English text under a different URL.
- Landing pages for category × district and category × city, indexed only when they hold enough live ads.
- Place names and vehicle models in local spellings in titles.
- Details in `12-security-performance-and-seo.md` §3.

## 13. Local advertising practices

- Phone number in the ad is expected; "call" remains the main contact [A].
- Vehicle ads state year of manufacture and year of registration separately, and "registered owner" count [A — confirm from riyasewana by hand].
- Land is priced "per perch" and sized in perches or acres; houses give land in perches and floor area in square feet [A — common practice, confirm on property sites].
- These conventions are captured as attributes and units in `07-category-and-attribute-architecture.md`.

## 14. Things to do in Phase 0 because of this document

1. The owner decided on 25 Nov 2026 not to engage a lawyer or accountant at this stage. Everything in section 9 marked [O] or [NV] therefore stays unconfirmed, and payments between users stay out of scope.
2. Apply for SMS sender IDs and a WhatsApp Business account registered in Sri Lanka.
3. Open a PayHere merchant account; ask PayHere and one QR-capable gateway, in writing, about recurring billing and marketplace payments.
4. Review the 2,154-city seed with a native speaker of each language; add Colombo areas and aliases.
5. Tax treatment (VAT, SSCL) is left open until paid packages are switched on.
