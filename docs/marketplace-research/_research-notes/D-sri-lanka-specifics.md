# D — Sri Lanka specifics

Research notes for the classified-ads marketplace blueprint.
Researched on **25 Nov 2026** by web search and page fetch.

**How to read this file**

- Every fact carries its source URL and the date of the source (or "fetched 25 Nov 2026" for a live page).
- **[V]** = read on the provider's / regulator's own page in this session.
- **[S]** = secondary source only (news, law-firm note, vendor blog, search-result excerpt). Treat as a lead, confirm before relying on it.
- **NOT VERIFIED** = I could not confirm it. No number, fee or legal claim here is invented; where I only know something from general background and did not confirm it in this session it is marked **[B] background, not verified**.
- This is not legal or tax advice. Section 3 needs a Sri Lankan lawyer before launch.

---

## 0. The facts that most affect the design

1. **PDPA core obligations start 1 Jan 2027** (five weeks from today). Consent, DPO, breach notification, DPIA and cross-border rules must be designed in from day one. (§3.1)
2. **PayHere says "Multi-vendor platforms" are an unsupported business model**, and automated card charging needs its Premium plan (LKR 9,990/month). A classifieds site selling its own ad products is a normal merchant; collecting buyer-to-seller money (escrow, "buy now") is a different and unconfirmed case with every local gateway. (§1)
3. **No Stripe. PayPal went live 15 May 2026 for inward payments only**, starting with B2B exporters. Neither is a checkout option for local buyers. (§1.9)
4. **Local SMS costs about LKR 0.64–1.10 per message through local aggregators; international routes (Twilio/Plivo class) cost roughly USD 0.24–0.48 per message.** OTP must go through a local gateway. Sender IDs must be registered. Dialog does not deliver between 8 pm and 8 am on its eSMS product (project knowledge from another system, not re-verified here). (§2)
5. **WhatsApp authentication templates for Sri Lanka dropped to about USD 0.002 per message on 1 Oct 2026** — cheaper than SMS at current exchange rates, and WhatsApp has about 16.5 million users. WhatsApp-first OTP with SMS fallback is worth designing for. (§2.4)
6. **About 23% of active mobile devices are feature phones** (5.61 m of 24.82 m, June 2026, TRCSL). SMS OTP and a phone-number-first identity remain necessary. (§5.2)
7. **Cash on delivery is the preferred payment for 52% of online shoppers; e-wallets about 1%.** (§5.5)
8. **Fake payment receipts sent to sellers by WhatsApp** are the scam Sri Lanka Police warned about on 11 Oct 2026; fake sellers taking advance payment are the SLCERT warning. (§7)
9. **Overseas-job ads need SLBFE approval; tobacco and alcohol ads are prohibited; medicines need NMRA registration; land cannot be transferred to foreigners (with exceptions).** Category rules must be data, with per-category required fields and blocks. (§3.6)
10. **Sinhala search is not solved off the shelf**: romanised Sinhala ("Singlish") is common, ambiguous, and has only research-grade tooling. (§6)

---

## 1. Payment gateways

### 1.1 Comparison table

Fees are the provider's published figures on the date fetched. "—" = not published on the page I read.

| Gateway | Methods | Recurring / subscriptions | Tokenisation (card on file, merchant-initiated charge) | Published fees | Setup cost | Settlement | Onboarding | API / plugins | Refunds | Source, date |
|---|---|---|---|---|---|---|---|---|---|---|
| **PayHere** | Visa, Mastercard, Amex, Discover, Diners; HelaPay (bank account); wallets FriMi, Genie, iPay, Q Plus, Sampath Vishwa | **Yes on Plus and above** (Recurring API + Subscription Manager API). **Not on Lite** per the fees page | **Yes, Premium only** ("Automated charging": Preapproval API → encrypted token → Charging API). **Visa and Mastercard only**. Rs.1 pre-approval charge, refunded. Customer cannot cancel a pre-approval themselves | Lite 3.30%, no monthly fee, max LKR 50,000 per payment and LKR 200,000 per month. Plus 2.99% + LKR 3,990/month, LKR 250,000 per payment, LKR 3,000,000 per month. Premium 2.69% + LKR 9,990/month, LKR 1,000,000 per payment, no monthly cap. HelaPay 1.99%. Amex/Discover/Diners +0.5%. Foreign currency +1.0% | None ("no setup fees on any of our plans") | Daily payouts, **T+2** | Business registration for Pvt Ltd, sole proprietor, partnership. Home-based business and freelancer accepted on proof of business with a personal bank account. Partner-bank review 1–3 days. **Restricted: gems & jewellery, dating, astrology, outbound tours, unauthorised software licences. Unsupported models: drop-shipping, print-on-demand, multi-vendor platforms. Donations not permitted** | Checkout (form POST), Recurring, Preapproval, Charging, Retrieval, Refund, Subscription Manager APIs; mobile SDKs; WooCommerce, Shopify plugins; community Laravel packages | Refund API (REST, JSON), full or partial; live calls only from whitelisted domains/IPs. **Time limit and whether fees are returned: NOT VERIFIED** | [V] payhere.lk/fees, support.payhere.lk/limits-and-fees, /general-questions, /application-process, /automated-charging, /api-&-mobile-sdk/refund-api — fetched 25 Nov 2026 |
| **WEBXPAY** | Visa/Mastercard, Amex, Discover, UnionPay, eZ Cash, LANKAQR, UPI, JustPay, KOKO, Google Pay and others (about 28 listed) | **Not stated on the pricing page.** A tokenised flow "for recurring card payments" is provided **on merchant request** (developer guide) | **Yes, on request** — hosted-session card-on-file, API collections for Visa/Mastercard, Amex, CUP | **Online (xgateway) per-method rates: NOT VERIFIED** — the table on the page could not be read reliably. POS (xPOS) rates for reference: Visa/Master 3.00% / 2.80% / 2.50% by tier; LANKAQR 1.00% | Subscription: Starter LKR 10,000 for 12 months; Economy LKR 59,880 / 12 months; Business LKR 107,880 / 12 months. USD/GBP activation LKR 5,000 | LKR **T+1**; USD/GBP T+2 | **Requirements not published** on the pages read. **APIs and plug-ins are NOT included in the Starter package** per the pricing table | Developer guides at developers.webxpay.com; Shopify app; refund API collection | Refund API exists; terms NOT VERIFIED | [V] webxpay.com/pricing; developers.webxpay.com/Guides/Tokenize-Integration/tokenize.html — fetched 25 Nov 2026 |
| **DirectPay** | Cards (Visa/Mastercard; Amex/Discover/Diners at +1%); other methods NOT VERIFIED | **Yes on Pro and Privilege; not on Starter** | **Yes on Pro and Privilege — LKR 8 per card per month** | Starter 3.5%, no monthly fee, LKR 50,000 per transaction. Pro 2.9% + LKR 3,000/month, LKR 250,000 per transaction. Privilege 2.6% + LKR 8,000/month, LKR 1,000,000 per transaction. Foreign currency up to +1.5% | — | — | — | Shopify app (its listing says a minimum annual fee and volume fees, billed in USD) | NOT VERIFIED | [V] directpay.lk/ipg — fetched 25 Nov 2026 |
| **OnePay** | Cards, Lanka QR (1%); others NOT VERIFIED | "OnePay Billing" for subscriptions and recurring payments is advertised [S] | NOT VERIFIED | Four plans (Standard, Essential, Elevate, Premier) — **standard MDR not shown on the pricing page**. Docs say subscription from LKR 499/month plus MDR [S]. Premium cards +3.5% brand fee; foreign inward +1.5%; Lanka QR 1% | **LKR 1,500** on approval of documents by the bank | — | Documents approved by a bank (HNB partnership reported 2022 [S]) | docs.onepay.lk; Shopify, Odoo connectors | NOT VERIFIED | [V] onepay.lk/pricing — fetched 25 Nov 2026 |
| **Payments.lk (Payable)** | Local cards, LankaQR, LankaPay | NOT VERIFIED | NOT VERIFIED | Local cards **from 2.29%**; LankaQR / LankaPay **from 0.99%**. No setup fee, no monthly fee, no minimum | None | — | Start-ups, SMEs, online sellers, freelancers; licensed professionals on their professional registration | NOT VERIFIED | NOT VERIFIED | [S] Daily Mirror, 18 Sep 2026 — dailymirror.lk/business/Payable-launches-Payments-lk-gateway/215-350564 |
| **Genie Business (Dialog)** | IPG (Visa, Mastercard, Amex per app listing [S]), payment links, LankaQR, Tap to Pay | NOT VERIFIED — not mentioned | NOT VERIFIED — not mentioned | **Not published** on the page read (a Pricing page exists) | — | — | Site says no extensive paperwork or business registration needed, "ready within just 72 hours" | A /developer section exists; contents NOT VERIFIED | Refunds listed as an app feature [S] | [V] geniebusiness.lk — fetched 25 Nov 2026 |
| **Bank IPGs** (Sampath, HNB, ComBank, Seylan, People's) | Cards | Depends on the bank's platform — NOT VERIFIED | NOT VERIFIED | People's Bank tariff excerpt: 3% local MDR, LKR 2,000/month [S]. Other banks: 2020-era figures only | People's LKR 15,000 [S]; Sampath LKR 15,000 + LKR 45,000/year (dated) [S]; ComBank LKR 75,000 (2020) [S]; Seylan: setup fee, annual fee, possible security deposit, commission — no figures | — | Direct merchant agreement with the bank | Bank-specific | Bank-specific | [S] search excerpts 25 Nov 2026; seylan.lk/digital-banking/internet-payment-gateway. **All figures dated — get current tariffs** |
| **LANKAQR** (national QR, via any acquirer) | Bank app / wallet scan-to-pay | No (push payment) | No | CBSL cap **1% MDR** (Circular 02 of 2019). **MDR removed on transactions up to LKR 5,000 from 6 Apr 2026** (National QR Payment Promotion Programme) | — | — | Through a bank or licensed acquirer | Dynamic QR through gateways (PayHere does not list it; WEBXPAY, OnePay, Payments.lk do) | Not a card rail — refund is a new transfer | [S] FT.lk 6 Apr 2026 ft.lk/front-page/Govt-waives-QR-payment-fees-for-small-merchants-in-push-towards-cash-lite-economy/44-790530; CBSL circular cbsl.gov.lk/sites/default/files/cbslweb_documents/laws/cdg/psd_addendum_5_circular_no_02_of_2019_e.pdf |
| **KOKO / Mintpay (BNPL)** | Three interest-free instalments (Mintpay) | No | No | **Merchant commission not published** | — | — | Merchant account application | Mintpay WooCommerce plugin via Mintpay API; KOKO available as a method inside WEBXPAY | NOT VERIFIED | [S] wordpress.org/plugins/mintpay; webxpay.com/pricing |
| **Stripe** | — | — | — | — | — | — | **Not available: Sri Lanka is not on Stripe's country list** (only India in South Asia, as preview) | — | — | [V] stripe.com/global — fetched 25 Nov 2026 |
| **PayPal** | — | — | — | — | — | — | **Inward payments live since 15 May 2026**, starting with B2B payments to exporters; account must be linked to a local partner bank. Not a domestic checkout method | — | — | [S] FT.lk ft.lk/top-story/Its-official-PayPal-is-here/26-792011; Ada Derana Biz; paypal.com/lk |

### 1.2 What I could not confirm (payments)

- FriMi, mCash, eZ Cash, iPay as **direct** merchant integrations: not researched individually. They appear as methods inside PayHere (FriMi, Genie, iPay, Q Plus, Sampath Vishwa) and WEBXPAY (eZ Cash). Direct APIs, fees: **NOT VERIFIED**.
- JustPay (LankaPay account-linked payments) limits and merchant fees: **NOT VERIFIED**.
- Whether any gateway permits **collecting money on behalf of third-party sellers** (escrow / marketplace payouts). PayHere lists multi-vendor platforms as unsupported; the others publish nothing. Under CBSL rules holding customer funds may also need a payment-service licence — **NOT VERIFIED, ask a lawyer and CBSL's Payments and Settlements Department before designing escrow.**
- Recurring billing on **non-card** methods (wallets, HelaPay, QR): nothing found that supports it; PayHere states automated charging is Visa/Mastercard only.
- 3-D Secure / OTP behaviour on recurring charges, chargeback fees, rolling reserves: **NOT VERIFIED** for all.
- PayHere support page vs fees page disagree on whether Lite supports recurring; the fees page (no recurring on Lite) is the more specific. Confirm with PayHere.

### 1.3 Product implications

- Start with one aggregator (PayHere or DirectPay class) for the platform's own revenue: bump-ups, featured ads, memberships.
- **Memberships**: PayHere Plus gives PayHere-managed subscriptions (fixed schedule); merchant-controlled charging (usage-based, upgrade mid-cycle, retries) needs Premium, or DirectPay Pro at LKR 8 per stored card per month.
- Keep the payment layer behind an interface: fee tables and supported methods differ per gateway and change.
- Offer a non-card path (LANKAQR, bank transfer with reference) — card penetration and trust are limited (§5.5).
- Monthly caps matter at launch: PayHere Lite stops at LKR 200,000 a month.

---

## 2. SMS, OTP and messaging

### 2.1 Local SMS gateways — published prices

| Provider | Published price | Notes | Source, date |
|---|---|---|---|
| **Text.lk** | LKR 0.84 → 0.64 per SMS by top-up size (LKR 500–999: 0.84; 10,000+: 0.64). Business plan LKR 549/month at 0.64. No credit expiry | Sender IDs free; API on all plans | [V] text.lk/pricing — fetched 25 Nov 2026 |
| **Notify.lk** | Pay&Go: LKR 7,500 one-time, LKR 0.60 per SMS. Monthly plans LKR 690 → 18,000 with per-SMS LKR 1.10 → 0.40. Promotional SMS +LKR 0.25. Tax added on top | Sender IDs free per package; API on all plans. **Page says last updated 1 Jan 2024 — confirm** | [V] notify.lk/pricing — fetched 25 Nov 2026 |
| **Dialog eSMS** | **No public per-SMS price found** | Enterprise product; register at esms.dialog.lk | [S] business.dialog.lk/products-services/toolsapps/e-sms |
| **SLT-Mobitel mSMS** | **No public price found** | Sales contact only | [S] mobitel.lk/node/5903 |
| International (for comparison) | Plivo: Dialog USD 0.3525, Mobitel USD 0.4833 per SMS. BudgetSMS: about EUR 0.24–0.25 | Roughly 100× the local price | [S] plivo.com/sms/pricing/lk; budgetsms.net — search excerpts 25 Nov 2026 |

### 2.2 Sender ID and operator rules

- Alphanumeric sender IDs must be **pre-registered** for Dialog, Etisalat and Hutchison networks; provisioning about 3 weeks; unregistered and numeric sender IDs to those networks blocked from 29 Jul 2026. — [V] Twilio guideline, twilio.com/en-us/guidelines/lk/sms, fetched 25 Nov 2026. (Twilio still lists Etisalat as a network; Etisalat Lanka merged into Hutch years ago [B].)
- **Mobitel allows only OTP and transactional traffic** on registered IDs; other traffic is blocked. — same source.
- Two-way SMS not supported; 160 characters before concatenation. — same source.
- Opt-in consent before marketing messages; STOP-style opt-out. — same source (carrier guidance). The PDPA separately requires **prior consent** for direct marketing messages and a free opt-out (§3.1).
- **A TRCSL-published sender-ID rule or do-not-disturb directive: NOT VERIFIED.** I found only aggregator descriptions. In practice registration is done by the gateway with each operator.
- Dialog not sending between 8 pm and 8 am: known from another project's Dialog eSMS documentation; **not re-verified here and may apply to promotional or all traffic depending on the product**. Ask the chosen gateway whether OTP is exempt.

### 2.3 Mobile numbers

- Country code **+94**, mobile country code 413. — [V] Twilio guideline.
- National format `07X XXXXXXX` (10 digits with leading 0), international `+94 7X XXXXXXX` (9 digits after +94). — [B], consistent with all sources seen.
- Operator prefixes, commonly cited: Dialog 077, 076, 074; SLT-Mobitel 071, 070; Hutch 078, 072; Airtel 075. — [S]/[B]; sources disagree in detail. **Do not route or validate by prefix-to-operator**: mobile number portability has been in preparation (targets June 2025, Aug 2026, Sept 2026 all slipped) and may go live. — [S] Sunday Times 24 Aug 2025 sundaytimes.lk/250824/business-times/number-portability-by-august-26-609344.html; later status **NOT VERIFIED**.
- Validation rule that is safe: `^(?:\+94|0)7[0-8]\d{7}$`, stored as E.164. Treat 070–078 as mobile. [B]
- Dialog–Airtel Lanka merger (2024) [B]: Airtel numbers continue; not re-verified.

### 2.4 WhatsApp Business Platform

- Pricing is per delivered template message by category (marketing, utility, authentication); replies inside the 24-hour customer service window are free. — Meta pricing page (could not be fetched today — connection reset; model stated from partner docs). developers.facebook.com/docs/whatsapp/pricing
- **Sri Lanka from 1 Oct 2026**: utility and authentication **USD 0.002** per message (down from USD 0.0113); new **authentication-international** rate **USD 0.144** (applies when the sending business is outside Sri Lanka — **the business account must be Sri Lanka-based to get the low rate; exact eligibility rule NOT VERIFIED**). Sri Lanka was split out of "Rest of Asia Pacific". — [S] Gupshup changelog partner-docs.gupshup.io/changelog/october-2026, fetched 25 Nov 2026.
- Marketing rate USD 0.0732 for Sri Lanka — [S] Alibaba Cloud doc excerpt; **not confirmed on Meta's page**.
- Availability: the platform is available to Sri Lankan businesses through Meta Cloud API or a BSP [B]; no Sri Lanka-specific restriction found.
- Users: WhatsApp **16.54 million**, Facebook 16.50 m, YouTube 16.00 m, TikTok 13.61 m (mid-2026, TRCSL figures). — [S] Daily Mirror 25 Aug 2026, dailymirror.lk/business-news/Sri-Lankas-data-appetite-surges-29-in-2Q-as-satellite-broadband-gains-momentum/273-348820

### 2.5 Viber

- **No current usage figure found. NOT VERIFIED.** Viber and IMO are known to be used, especially with the Middle-East diaspora [B], but the TRCSL figures reported do not list them. Do not build Viber features on assumption.

---

## 3. Law and regulation

### 3.1 Personal Data Protection Act, No. 9 of 2022 (as amended by Act No. 22 of 2025)

**Status**

- Act passed March 2022. Data Protection Authority (DPA) established August 2023. — [V] dpa.gov.lk, fetched 25 Nov 2026.
- Amendment Act No. 22 of 2025 certified 30 Oct 2025, gazetted 31 Oct 2025; removed the fixed grace periods and left commencement to ministerial order. — [V] dpa.gov.lk/acts/22-2025_E_251104_201549.pdf (listing); [S] DLA Piper, last modified 17 Feb 2026.
- **Extraordinary Gazette No. 2498/16 of 22 July 2026 appoints 1 January 2027** for: section 2 (scope), section 3, **Part I** (lawful processing) and **Part III** (controllers and processors: DPO, breach notification, DPIA, controller–processor contracts, cross-border transfers). — [S] Daily FT, 10 Aug 2026, ft.lk/front-page/Data-protection-compliance-regime-takes-effect-on-1-Jan-2027/44-795776. **I did not read the gazette itself.**
- **Part II (data subject rights), Part IV (solicitation / direct marketing) and the penalty provisions: commencement date NOT VERIFIED** — the article names only the parts above.
- Implementing rules (DPO, breach notification, cross-border instruments) were **drafts** as of Feb 2026; whether final rules exist now is **NOT VERIFIED**. — [S] DLA Piper.

**Key obligations** — [S] DLA Piper "Data Protection Laws of the World: Sri Lanka", dlapiperdataprotection.com/index.html?t=law&c=LK, last modified 17 Feb 2026

| Topic | What the Act requires (as summarised) |
|---|---|
| Scope | Processing in Sri Lanka or by Sri Lankan entities; also overseas entities offering goods/services to, or monitoring, people in Sri Lanka |
| Lawful basis | One of six: consent, contract, legal obligation, emergency, public interest, legitimate interests. Special categories (health, biometric, religion, criminal, **children's data**, etc.) need an extra condition |
| Consent | Freely given, specific, informed, unambiguous; withdrawable at any time; controller must be able to prove it |
| Notice | Privacy notice at collection: identity, purposes, legal basis, recipients, transfers, retention period, rights, right to complain, automated decisions |
| Retention | No longer than necessary for the purpose; no fixed periods in the Act. Retention period must be stated in the notice |
| Accountability | A Data Protection Management Programme; DPIAs "where necessary" |
| DPO | Mandatory where core activities involve large-scale regular monitoring or large-scale special-category processing, or as the Authority prescribes. **Draft** thresholds: 25,000+ data subjects in 12 months, 20+ staff involved. May be outsourced. Contact details published and given to the DPA |
| Breach notification | **Draft rules**: notify the DPA within **72 hours** of awareness unless low risk; notify data subjects where high risk |
| Cross-border transfer | Allowed where the exporter ensures compliance and an Authority-specified instrument is in place (draft: BCRs, agreements, codes, certification), or a derogation applies (explicit consent, contract necessity, etc.) |
| Data subject rights | Access, withdraw consent, object, rectify, restrict, erase (limited), review of automated decisions. **Response within 1 month**, extendable to 3 months in total |
| Direct marketing | **Prior consent required** for direct marketing messages; legitimate interests cannot be used; free opt-out; message must identify the sender |
| Penalties | Up to **LKR 10,000,000 per non-compliance**; double for repeat. Appeal to the Court of Appeal within 21 working days |
| Registration | None required at present |
| Cookies | No specific cookie rule; general obligations apply |

**For a classifieds platform this means**: phone numbers, NIC images (if used for verification), chat messages, location and device identifiers are all personal data; hosting outside Sri Lanka is a cross-border transfer needing an instrument or explicit consent; a platform with more than 25,000 users would meet the draft DPO threshold; under-18 users' data is a special category.

### 3.2 Online Safety Act, No. 9 of 2024

- In force; used in court; **the Online Safety Commission had still not been appointed as of March 2026** [S]. Cabinet decided to amend it; no replacement enacted by end Sept 2026 [S, International IDEA]. — idea.int/democracytracker/report/sri-lanka/february-2026; lidings.com/media/legalupdates/safety_act_sri-lanka/
- The Act creates offences around false statements and harmful online communications and lets the Commission (once appointed) direct intermediaries to remove content or disable access; a 2024 amending bill would let the Commission issue codes of practice for intermediaries. — [S] bill text documents.gov.lk/view/bills/2024/7/535-2024_E.pdf
- **Exact intermediary duties, safe-harbour conditions and timelines: NOT VERIFIED** — read the Act with counsel. Design for: a named contact, a notice-and-takedown workflow with timestamps, and retention of takedown records.

### 3.3 Consumer Affairs Authority Act, No. 9 of 2003 — e-commerce direction

- **Extraordinary Gazette No. 2332/15 of 17 May 2023** (CAA direction under section 10(1)(b)(ii); DLA Piper calls it Special Direction No. 91), **operational now**. Applies to e-commerce entities **and platform operators**. — [S] conventuslaw.com/report/sri-lanka-new-regulations-for-online-sellers-consumer-affairs-act-gazatte/ (6 Jun 2023); gazette at documents.gov.lk/view/extra-gazettes/2023/5/2332-15_E.pdf (not read directly).
- Obligations summarised: fair, non-misleading advertising; no disclaimers to offset false price claims; accurate seller identity and contact details; transparent prices and delivery charges; fair and transparent ratings and reviews, no fake or paid reviews; privacy statement when collecting personal data; order summary before confirmation; receipt with price, payment method, delivery terms; cooling-off / cancellation rights (details not in the summary); implied warranties.
- **Planned**: the Trade Minister said on 17 Mar 2026 that online sellers on platforms **and courier services will have to register**, under the 2023 gazette. Status since: **NOT VERIFIED**. — [S] Daily Mirror, dailymirror.lk/news/Government-moves-to-regulate-online-marketplaces-and-deliveries/239-335542
- Whether the direction applies to **private individuals** selling second-hand goods through classifieds (as opposed to traders): **NOT VERIFIED**.

### 3.4 Electronic Transactions Act, No. 19 of 2006 (amended by Act No. 25 of 2017)

- Electronic records, contracts and signatures are not denied legal effect solely for being electronic (section 3; section 7 on signatures replaced in 2017, aligned with the UN Electronic Communications Convention). — [S] documents.gov.lk/view/acts/2006/5/19-2006_E.pdf; documents.gov.lk/view/acts/2017/11/25-2017_E.pdf; icta.lk/resources/legal
- The Act has exclusions — commonly cited: wills, powers of attorney, **contracts for sale or conveyance of immovable property**, trusts, bills of exchange [B]. **Exact list NOT VERIFIED in this session.** Consequence: a land sale cannot be concluded on the platform; a notarially attested deed is required [B].

### 3.5 Computer Crime Act, No. 24 of 2007

- Offences include unauthorised access, unauthorised modification, illegal interception, dealing in unlawfully obtained data and unauthorised disclosure of access credentials [B]. **Not verified in this session** — no source returned. Relevant for scraping, account takeover and evidence preservation. Complaints go to the CID's cyber crime units and SLCERT.

### 3.6 Rules that affect classified-ad categories

| Category | Rule | Source, date | Confidence |
|---|---|---|---|
| **Foreign employment / overseas jobs** | Sri Lanka Bureau of Foreign Employment Act No. 21 of 1985, **section 37A** (inserted by Act No. 56 of 2009): no person may print or publish, **in any media**, an advertisement calling for applications for overseas employment unless the Bureau has approved it; contravention is an offence. Recruitment needs an SLBFE licence. SLBFE says most social-media overseas job ads it investigated were fake | documents.gov.lk/view/acts/2009/10/56-2009_E.pdf; hirunews.lk/en/428087 | [S] — section text from search excerpt; "any media" reaching online ads is the natural reading, not confirmed by SLBFE guidance. **The publisher (the platform) is exposed** |
| **Local jobs** | No specific advertising licence found | — | NOT VERIFIED |
| **Tobacco and alcohol** | National Authority on Tobacco and Alcohol Act No. 27 of 2006, **section 35**: publishing, or causing or authorising publication of, a tobacco or alcohol advertisement is prohibited; fine up to LKR 2,000,000 cited for tobacco ads. Section 37 bans free distribution | tobaccocontrollaws.org/legislation/sri-lanka/advertising-promotion-sponsorship; documents.gov.lk/view/acts/2006/8/27-2006_E.pdf | [S]. Online sale itself: NOT VERIFIED. **Block the category** |
| **Medicines, medical devices, cosmetics** | NMRA Act No. 5 of 2015: no medicine or device may be sold without NMRA registration; sections on prohibited medicines (s.53) and advertising (s.55). Daraz ran an NMRA compliance workshop for online sellers in Feb 2026 | nmra.gov.lk; ft.lk/marketing/Daraz-Sri-Lanka-reinforces-consumer-trust/54-788826 | [S]. Online-specific terms and penalties NOT VERIFIED. **Block prescription medicines; restrict devices and "borderline products"** |
| **Firearms, ammunition** | Firearms Ordinance No. 33 of 1916: import, sale, transfer and possession only under licence/permit; unlicensed possession an offence (s.22). Ordinance under review | srilankalaw.lk/revised-statutes/volume-iii/386-firearms-ordinance.html | [S]. Knives / Offensive Weapons Act / airguns: NOT VERIFIED. **Block** |
| **Vehicles** | Motor Traffic Act: ownership transfer to be submitted to the Department of Motor Traffic within **14 days** of sale; LKR 100 per day after that, capped at LKR 50,000 (motorcycles, three-wheelers) / LKR 100,000 (cars, vans, lorries); form MTA 6 signed by both parties; the Department has warned the public **not to sell vehicles on "open papers"**; the registered owner can be held liable for the buyer's offences | motorguide.lk/en/news-advice/open-papers-what-car-owners-should-do-after-the-new-law (25 Apr 2025); newswire.lk/i5k0 | [S] — commercial guide; confirm against the Act. No licence needed to **advertise** a vehicle found. Useful product content: transfer checklist, "registered owner" field |
| **Land and property** | Land (Restrictions on Alienation) Act No. 38 of 2014: transfer of land to foreigners, and to companies with 50%+ foreign shareholding, prohibited subject to exceptions; an amendment was gazetted Sept 2026 — passed or not: NOT VERIFIED. Land transfers need a notarial deed and registration [B] | ft.lk/columns/Impact-of-Land-Restrictions-on-Alienation-Act-on-property-transactions-in-Sri-Lanka-A-legal-and-policy-analysis/4-793961; lankalaw.net consolidated 2024 text | [S]. Licensing of real-estate agents / brokers: **NOT VERIFIED — none found** |
| **Pets and animals** | Wild animals and protected species: Fauna and Flora Protection Ordinance [B]. Domestic pets: Prevention of Cruelty to Animals Ordinance 1907 [B]; a new Animal Welfare Act has been pending for years — status **NOT VERIFIED** | — | **NOT VERIFIED — no source returned.** Minimum: block wildlife, birds of protected species, ivory, elephant products |
| **Gems and jewellery** | No ad rule found; note PayHere will not onboard gems & jewellery merchants | support.payhere.lk/application-process | [V] for the PayHere point only |
| **Dating, astrology** | PayHere restricted categories | same | [V] |
| **Financial services, loans, investment schemes** | CBSL repeatedly warns about unlicensed lending apps and pyramid schemes; pyramid schemes are prohibited under the Banking Act s.83C [B] | sundaytimes.lk (CBSL warning, Oct 2026); cbsl.gov.lk/en/node/11291 | [S]/[B]. **Restrict to licensed entities or block** |

### 3.7 Tax

- **VAT**: standard rate **18%** [S, multiple]. Registration threshold **LKR 60 million a year** kept (a cut to LKR 36 million was dropped) — VAT (Amendment) Act No. 14 of 2026, certified 30 Jun 2026. — [S] KPMG, 6 Jul 2026, kpmg.com/us/en/taxnewsflash/news/2026/07/tnf-sri-lanka-value-added-tax-amendment-act-no-14-of-2026-introduces-vat-on-nonresident-digital-service-providers.html
- **VAT on non-resident digital services**: 18% on B2C digital services supplied by non-residents via electronic platforms, effective **1 Jul 2026** after delays from 1 Oct 2025 and 1 Apr 2026; non-residents register above LKR 60 m a year or LKR 15 m a quarter; supplies to VAT-registered Sri Lankan businesses are outside it. — [S] KPMG (above); vatcalc.com/sri-lanka/sri-lanka-vat-on-digital-services-proposals. Relevance: foreign SaaS bills to the platform may carry or avoid VAT depending on the platform's own VAT status; a **local** platform is under ordinary VAT rules.
- **SSCL (Social Security Contribution Levy)**: registration threshold cut from LKR 60 m to **LKR 36 m a year** (LKR 15 m → **LKR 9 m a quarter**) from **1 Jul 2026** — SSCL (Amendment) Act No. 10 of 2026, certified 9 Apr 2026. — [S] Daily Mirror 23 Apr 2026, dailymirror.lk/print/business-news/Businesses-face-lower-SSCL-entry-threshold-from-July-1/273-338478. Rate **2.5% of liable turnover** [B] — **not confirmed in this session**.
- "Digital service tax" as a separate tax: **none found**; the measure is VAT on non-resident digital services.
- Whether VAT/SSCL must be shown separately on ad-package invoices, and the liable-turnover base for services: ask an accountant. Design invoices with tax lines switchable by date.

### 3.8 Legal-obligations checklist

| # | Obligation | Law | When | Build |
|---|---|---|---|---|
| 1 | Lawful basis recorded per processing purpose; consent provable and withdrawable | PDPA Part I | 1 Jan 2027 | Consent ledger (who, what text, when, channel); withdraw in settings |
| 2 | Privacy notice at collection with retention periods, recipients, transfers, rights | PDPA Part I | 1 Jan 2027 | Versioned notice; store the version each user accepted |
| 3 | Retention schedule; delete or anonymise when no longer necessary | PDPA Part I | 1 Jan 2027 | Per-table retention config; scheduled purge; expired-ad and closed-account rules |
| 4 | Data Protection Management Programme; DPIA for high-risk processing (ID verification, profiling, fraud scoring) | PDPA Part III | 1 Jan 2027 | Documents, not code — but keep a processing register |
| 5 | DPO appointed if thresholds met (draft: 25,000+ data subjects); contact published | PDPA Part III | 1 Jan 2027 (rules draft) | DPO contact on site; route for DPA correspondence |
| 6 | Breach notification to the DPA within 72 h; to users where high risk (draft rules) | PDPA Part III | 1 Jan 2027 (rules draft) | Incident log; ability to message affected users in bulk by SMS / email |
| 7 | Controller–processor contracts with every vendor (hosting, SMS, WhatsApp BSP, payments, analytics) | PDPA Part III | 1 Jan 2027 | Vendor register |
| 8 | Cross-border transfer instrument or derogation for overseas hosting and SaaS | PDPA Part III | 1 Jan 2027 (instruments draft) | Know where every data store sits; region choice is a compliance decision |
| 9 | Data subject requests answered within 1 month (access, rectify, erase, object) | PDPA Part II | **Date NOT VERIFIED** | Export-my-data and delete-my-account flows; request tracker with due dates |
| 10 | Marketing SMS / WhatsApp / email only with prior consent; free opt-out; sender identified | PDPA Part IV | **Date NOT VERIFIED** | Separate marketing consent flag per channel; opt-out read at send time; transactional vs marketing message classes |
| 11 | Children's data treated as special category | PDPA | 1 Jan 2027 | Minimum age in terms; age declaration; no targeting of minors |
| 12 | Accurate seller identity and contact; transparent prices and delivery charges; no misleading ads; no fake reviews | CAA Gazette 2332/15 | In force | Required price field; "trader" vs "private" seller flag with business details for traders; review integrity controls |
| 13 | Order summary, receipt with price, payment method, terms — for the platform's own paid products | CAA Gazette 2332/15 | In force | Checkout review step; emailed / downloadable invoice |
| 14 | Seller and courier registration scheme | CAA (announced Mar 2026) | NOT VERIFIED | Keep a field for a seller registration number |
| 15 | Overseas-job ads only with SLBFE approval; agency licence number | SLBFE Act s.37A | In force | Category gate: licence number + approval reference required; manual review; block otherwise |
| 16 | No tobacco or alcohol advertisements | NATA Act s.35 | In force | Prohibited-item list; keyword and image screening |
| 17 | No unregistered medicines; no prescription medicines | NMRA Act | In force | Prohibited / restricted list |
| 18 | No firearms or ammunition | Firearms Ordinance | In force | Prohibited list |
| 19 | No protected wildlife or wildlife products | Fauna and Flora Protection Ordinance | In force — NOT VERIFIED here | Prohibited list |
| 20 | Takedown and complaint handling; named contact; records | Online Safety Act 2024; Computer Crime Act | In force (Commission not appointed as of Mar 2026) | Report button on every ad and chat; moderation queue with audit trail; law-enforcement request procedure |
| 21 | Electronic terms and records valid; land sales cannot be concluded online | Electronic Transactions Act | In force | Clickwrap with stored acceptance; property flow ends at contact, not contract |
| 22 | VAT at 18% above LKR 60 m a year; SSCL above LKR 36 m a year | VAT Act; SSCL Act | Thresholds from 1 Jul 2026 | Tax lines on invoices, configurable by date and registration status |
| 23 | Do not hold or forward buyers' money without confirming licensing | Payment and Settlement Systems Act — NOT VERIFIED | — | No escrow in v1 unless through a licensed partner |

---

## 4. Geography data

- **9 provinces, 25 districts** [B, universal]. Below districts: Divisional Secretariat (DS) divisions (about 331 [B]) and Grama Niladhari (GN) divisions (about 14,000 [B]) — counts **not verified in this session**.
- **HDX "Sri Lanka — Subnational Administrative Boundaries" (cod-ab-lka)**: levels 0–4 (country, province, district, DS division, GN division); source Survey Department of Sri Lanka and OCHA; shapefile, geodatabase, KMZ, XLSX; P-codes for joining; licence **Creative Commons Attribution for Intergovernmental Organisations (CC BY-IGO)**; last modified July 2023. — [S] data.humdata.org/dataset/cod-ab-lka (page returned 403 to the fetcher; details from search excerpt). Whether names are included in Sinhala and Tamil: **NOT VERIFIED**.
- **github.com/madurapa/sri-lanka-provinces-districts-cities**: 9 provinces, 25 districts, **2,154 cities**, names in **English, Sinhala and Tamil**, latitude/longitude and **postcode** per city; MySQL dumps; **MIT licence**; last dated update 25 Apr 2022. — [V] fetched 25 Nov 2026. Accuracy of coordinates and postcodes not audited. Best starting seed for a location picker.
- **github.com/slwdc/Postal-Codes**: community CSV; states about 200 postal codes missing (mostly Northern Province); licence **NOT VERIFIED**. — [S]
- **Packagist shahmy/sri_lanka_administrative_boundaries**: JSON seeds down to GN division derived from HDX; licence NOT VERIFIED. — [S]
- Postal codes are five digits [S]. **No official open bulk dataset from Sri Lanka Post was found**; slpost.gov.lk offers lookup [B].
- Design note: users search by **town / city name**, not GN division. Use province → district → city for ads; keep DS/GN only if a category needs it (land). Store names in three languages plus common romanised spellings.

---

## 5. Market and user behaviour

### 5.1 Population and language

- Census of Population and Housing 2024, final: **21,781,800** people. Sinhalese 74.1%, Sri Lankan Tamil 12.3%, Sri Lanka Moor 10.5%. — [S] FT.lk ft.lk/front-page/Population-hits-21-78-m-as-ageing-trend-deepens-Census-shows/44-790787; report at statistics.gov.lk/Resource/en/Population/CPH_2024/CPH2024_Final_Eng.pdf (not opened).
- DataReportal uses a UN-based estimate of 23.4 million (Oct 2026) — the two differ; **use the census for population, DataReportal for digital ratios with its own base**. — [V] datareportal.com/reports/digital-2027-sri-lanka (published 5 Nov 2026).
- **Language distribution (first language, ability to read English): NOT VERIFIED** — the census language tables were not retrieved. Ethnicity is a proxy only: roughly three-quarters Sinhala-speaking, about a quarter Tamil-speaking (Sri Lankan Tamils, Indian Tamils and most Moors) [B].
- Median age 33.6. — [V] DataReportal.

### 5.2 Internet, devices

| Figure | Value | Source, date |
|---|---|---|
| Internet users | 14.9 million, **63.7%** of population (Oct 2026) | [V] DataReportal Digital 2027 |
| Internet use, age 5–69 | **62.4%** in 2025 (54.6% in 2024) | [S] DCS annual bulletin 2025 via news; statistics.gov.lk ComputerLiteracy bulletins |
| Digital literacy / computer literacy, age 5–69 | **72.5% / 38.1%** (first half 2026) | [S] same, via news |
| Households with a desktop or laptop | **21.3%** (2025) | [S] Daily Mirror; AsiaNews |
| Cellular subscriptions | 29.42 million (June 2026, TRCSL); 29.8 million, 127% of population (DataReportal, late 2026) | [S] Daily Mirror 25 Aug 2026; [V] DataReportal |
| Mobile broadband connections | 21.86 million (June 2026) | [S] Daily Mirror 25 Aug 2026 |
| Active mobile devices | 24.82 million: **smartphones and tablets 17.59 m (about 71%)**, **feature phones 5.61 m (about 23%)** | same |
| Fixed broadband | 2.02 million subscriptions | same |
| Median mobile download speed | 59.24 Mbps (Aug 2026) | [V] DataReportal |
| Social media user identities | 9.93 million, 42.5% | [V] DataReportal |
| Ad reach: YouTube 9.93 m, Facebook 9.05 m, TikTok 8.54 m (18+), Instagram 2.50 m, LinkedIn 3.40 m (members) | Oct 2026 | [V] DataReportal |
| App users (TRCSL): WhatsApp 16.54 m, Facebook 16.50 m, YouTube 16.00 m, TikTok 13.61 m | mid-2026 | [S] Daily Mirror 25 Aug 2026 |

TRCSL's app-user counts are much higher than DataReportal's ad-reach figures; they measure different things. Both agree on the order: WhatsApp ≈ Facebook ≈ YouTube > TikTok.

### 5.3 Mobile versus desktop — conflicting evidence

- StatCounter, Sri Lanka, October 2026: **desktop 70.14%, mobile 29.54%**, tablet 0.32%. — [V] gs.statcounter.com/platform-market-share/desktop-mobile-tablet/sri-lanka, fetched 25 Nov 2026.
- **I do not trust this as a picture of consumers.** Only 21.3% of households own a computer and mobile broadband carries about 70% of all data traffic (TRCSL). StatCounter measures page views on its partner sites and its Sri Lanka series has shown swings before [B]. **Mobile vs desktop share for a consumer marketplace: NOT VERIFIED — assume mobile-first and measure.**

### 5.4 E-commerce and digital payments

- Digital Outlook Sri Lanka 2025 (APIDM and University of Kelaniya; sample size not stated): preferred payment — **COD 52%** (48% the year before), cards 35% (39.5%), online bank transfer 8%, BNPL 3%, **e-wallets 1% or less**; 82% rely on peer reviews. — [S] Daily Mirror 2 May 2025, dailymirror.lk/breaking-news/Sri-Lankan-online-shoppers-stick-to-cash-on-delivery-amid-digital-payment-hesitation/108-307888
- SLIIT Business School study (July 2026): COD remains the "safer option" for a large share of shoppers. — [S] ft.lk/financial-services/Cash-still-king-SLIIT-Business-School-study-exposes-Sri-Lanka-s-digital-trust-gap/42-794668
- LANKAQR accepted at about 450,000 merchant locations (Apr 2026 [S]); CBSL 2Q 2026 bulletin excerpt shows 529,327 registered merchants — **figures from a search excerpt, the bulletin PDF returned 403; treat as tentative**. cbsl.gov.lk/sites/default/files/Payments_Bulletin_2Q2026_e.pdf
- CEFTS (instant bank transfers): 75.9 million transactions, LKR 6,781 billion in 1Q 2026 — [S] search excerpt of CBSL Payments Bulletin 1Q2026; tentative. Bank transfer is a mainstream way to pay.
- Card counts, IPG volumes: **NOT VERIFIED**.

### 5.5 Couriers

- Players commonly named: Pronto, Domex, Koombiyo, Prompt Xpress, Citypak, Trans Express, Sri Lanka Post (COD service with a calculator on bepost.lk), Daraz's own logistics [B]/[S].
- **COD fees and remittance cycles: no courier publishes them in what I found.** One directory gives 1.5%–3.5% of collected value as typical — [S] findit.lk, unreliable. **NOT VERIFIED.**
- Daraz now accepts Dialog Pay at the door for COD orders (July 2026). — [S] dialog.lk/news/daraz-sri-lanka-joins-the-dialog-pay-merchant-ecosystem

### 5.6 Online classifieds market

- **No published market-size figure found. NOT VERIFIED.**
- ikman.lk (Saltside): company claim of "over 4 million monthly users and about 400,000 advertisements" (2023). — [S] bizenglish.adaderana.lk (ikman, Digital Outlook 2023 item).
- Third-party traffic estimates (Semrush): ikman.lk about 1.3–1.4 million visits a month in mid/late 2025; a competitor page lists riyasewana.com 3.54 m and daraz.lk 3.74 m (undated). — [S] semrush.com pages via search excerpt. **These contradict the company claim and each other; treat as order-of-magnitude only.** patpat.lk, hitad.lk, lankapropertyweb: not researched.
- Facebook Marketplace and groups, and WhatsApp, are where much private selling happens according to police and CAA statements about scams (§7) — no usage figure.

---

## 6. Language technology — Sinhala and Tamil

**What is established**

- Sinhala NLP is low-resource. A standing survey (arXiv 1906.02358, revised Feb 2025) catalogues tools and notes that little data or code is released; an ACL 2025 paper reports only **1.14%** of Sinhala NLP papers released datasets, and introduces the **SINHALA-GLUE** benchmark. — [S] arxiv.org/abs/1906.02358; ACL 2025 long paper 422.
- **sinling**: an open Sinhala toolkit with a basic tokeniser, stemmer and POS tagger. — [S] same survey.
- **Romanised Sinhala ("Singlish")** is widely typed: in one comment corpus 28,043 of 63,471 comments were transliterated from Singlish. There is no standard spelling; one romanised word can map to several Sinhala words — a RANLP 2025 paper built the first transliteration-disambiguation dataset. **Swa-bhasha Resource Hub** (arXiv 2507.09245, July 2025) collects romanised-Sinhala→Sinhala data and algorithms from 2020–2025. — [S]
- **LLM tokenisation**: a 2025 preprint compares tokenisers on Sinhala and finds grapheme-cluster tokenisation a strong alternative to subword schemes; **SinLlama** (arXiv 2508.09115) extends a Llama tokenizer with Sinhala vocabulary and continues pre-training on 10 million sentences. Implication: general LLMs handle Sinhala but at a higher token cost and lower quality than English. **No measured quality comparison of current commercial LLMs on Sinhala or Tamil was found — NOT VERIFIED.**
- **Search engines**: Elasticsearch / OpenSearch have no built-in Sinhala analyzer [B]; the ICU analysis plugin provides Unicode normalisation and script-aware tokenisation generally. — [S] elastic.co/docs/reference/elasticsearch/plugins/analysis-icu. **Sinhala-specific behaviour of `icu_tokenizer` was not confirmed.** Tamil: Lucene has no Tamil stemmer in the standard distribution [B] — **NOT VERIFIED**.

**Unicode issues to plan for** [B — standard knowledge, not verified from a source in this session]

- Sinhala conjuncts (rakaransaya, yansaya, repaya) use **ZWJ U+200D**; the same visible word may be stored with or without it. Normalise (NFC) and decide one policy for ZWJ / ZWNJ before indexing, on both documents and queries.
- Legacy non-Unicode Sinhala fonts (FM Abhaya class) still produce text that looks Sinhala but is Latin code points; pasted text from them is garbage to search.
- Split by grapheme cluster, not code point, when truncating titles or counting characters.
- A 70-character limit applies to SMS in Sinhala or Tamil (UCS-2) versus 160 in English [B].

**Design implications**

- Index each ad in up to three scripts plus a **romanised key**: transliterate Sinhala/Tamil titles to a normalised Latin form and match queries against it, with fuzzy matching — users will type "wahana", "wahanaya", "vahana" for වාහන.
- Maintain a curated synonym / spelling dictionary for categories, brands and place names in three languages and romanised forms; it will do more than a model at launch.
- Category and location filters (structured data) should carry most of the search; free text is the weak part.
- Treat LLM features (auto-categorise, translate ad, moderation) as assistive with human fallback until measured on real Sinhala and Tamil ads.

---

## 7. Local scam patterns

| Pattern | Who reported, when | Source |
|---|---|---|
| **Fake payment receipt to sellers**: buyer agrees to buy, sends a bank-transfer receipt made with AI or an image editor through WhatsApp or Messenger (account number, time, name, amount all look right), then presses the seller to release goods before checking the account | **Sri Lanka Police**, notice reported 11 Oct 2026 | [V] newswire.lk/2026/10/11/police-warn-sellers-of-ai-generated-fake-payment-receipt-scams/ |
| **Fake sellers**: people claiming to sell goods online take money and deliver nothing; rising | **SLCERT** (Nirosh Ananda, Chief Information Security Engineer), 22 Dec 2025 | [V] adaderana.lk/news/116258/slcert-advises-caution-in-buying-and-selling-online-due-to-increase-in-scams |
| Fake Facebook pages selling goods never delivered; sellers insisting on cash or direct bank transfer with no verifiable identity | Sri Lanka Police, Jan 2026 | [S] adaderana.lk/news.php?nid=117068 (fetch blocked; from search excerpt) |
| **Phishing links imitating the marketplace** asking the user to "make a payment", "verify your account" or "confirm details"; ikman states it offers no payment scheme and warns against escrow sites | ikman safety guidance | [S] blog.ikman.lk (page returned 404 on fetch; from search excerpt) |
| **OTP / credential harvesting**: never share OTP, PIN, password; fake bank websites, vishing; "no police officer will ever ask for your OTP" | SLCERT; Police; CBSL "Be Scam Proof" (2026) | [S] ft.lk/top-story/CBSL-launches-Be-Scam-Proof-initiative-as-digital-fraud-illegal-investment-schemes-rise/26-792793; dailymirror.lk (police OTP notice) |
| Impersonation of CBSL and Police FCID officials | SLCERT, Aug 2026 | [S] intellinews.com/sri-lanka-cert-warns-of-fraudsters-posing-as-central-bank-police-officials-461682 |
| **Overseas job ads** on social media without SLBFE approval; advance fees | SLBFE | [S] hirunews.lk/en/428087 |
| Job and investment scams; over 5,400 cybercrime cases in 2025 | CID | [S] dailymirror.lk/front-page/Over-5-400-cybercrime-cases-in-2025-CID-warns-of-job-investment-scams-Cybercrime-rises-in-Sri-Lanka/238-315197 |
| Easy-loan schemes | CBSL, Oct 2026 | [S] sundaytimes.lk/online/news-online/beware-of-online-scams-warning-from-central-bank/2-1110155 |
| Festive prize and "Avurudu Kumari" competitions; disaster-relief donation fraud | SLCERT, Dec 2025 – Apr 2026 | [S] dailymirror.lk (Avurudu Kumari item); newsfirst.lk 27 Dec 2025 |
| Seasonal online shopping scams | CAA, Apr 2025 | [S] sundaytimes.lk/250406/news/beware-of-online-shopping-scams-targetting-the-season-warns-caa-594301.html |
| Vehicles sold on **open papers** leave the registered owner liable | Department of Motor Traffic | [S] newswire.lk/i5k0 |

Scale: SLCERT received **more than 12,650 complaints** on social-media misuse and cyber incidents in 2025, a large part fake accounts, hacked accounts and financial scams. — [S] themorning.lk / adaderana (SLCERT statement).

**Not found**: an official description of the "courier link / fake delivery fee" scam aimed at sellers, the overpayment-refund scam, or QR-code swap scams in Sri Lanka. They are plausible but **NOT VERIFIED** for Sri Lanka. A CBSL information note on fraud (30 Jun 2026) exists but returned 403: cbsl.gov.lk/sites/default/files/cbslweb_documents/statistics/otherpub/information_series_note_20260630_Protecting_Financial_Consumers_from_Financial_Frauds_and_Scams_A_Strategic_National_Priority.pdf

**Design implications**

- In-chat warning the moment an image is sent or the words "deposited", "slip", "receipt", "transferred" appear: *check your bank balance, not the screenshot*.
- Strip or warn on external links in chat; never send users a payment or verification link by chat or SMS ourselves, and say so on every OTP message.
- OTP message text carries "Never share this code. We never ask for it."
- Advance-payment warning on ads flagged delivery-only; seller age, verification level and ad count visible to buyers.
- Overseas-job category gated (§3.6); loans / investment restricted.
- Vehicle ads: prompt for "registered owner is the seller" and show the 14-day transfer rule.
- One-tap report on every ad and conversation, feeding a queue with an audit trail (also serves §3.2).

---

## 8. Could not verify — consolidated

1. Any gateway's position on marketplace / escrow money flows, and the CBSL licensing question.
2. WEBXPAY online per-method rates; WEBXPAY, Genie Business, OnePay, Payments.lk recurring and tokenisation terms; all bank IPG current tariffs; KOKO / Mintpay merchant commission; refund time limits and fee return on every gateway.
3. Direct merchant APIs and fees for FriMi, mCash, eZ Cash, iPay, JustPay.
4. Dialog eSMS and Mobitel bulk SMS prices; a TRCSL-published sender-ID or DND rule; whether OTP traffic is exempt from night-time blocking; current status of mobile number portability; the exact operator-prefix map.
5. Meta's own page for Sri Lanka WhatsApp rates (connection failed) — figures are from BSP documents; the marketing rate; the rule deciding domestic vs "authentication-international".
6. Viber usage.
7. PDPA: the gazette text itself; commencement of Part II (rights), Part IV (marketing) and penalties; whether DPO / breach / cross-border rules are final.
8. Online Safety Act: Commission appointment since March 2026; exact intermediary duties.
9. CAA: whether Gazette 2332/15 covers private individual sellers; status of the seller / courier registration scheme.
10. Computer Crime Act offences and Electronic Transactions Act exclusions (stated from background only).
11. Animal sale rules; knives and other weapons; real-estate agent licensing; online alcohol sale as distinct from advertising; status of the Land (Restrictions on Alienation) amendment.
12. SSCL rate (2.5% from background); VAT / SSCL treatment of advertising services.
13. Census language tables; DS and GN division counts; an official postal-code dataset; language coverage in HDX boundaries.
14. Mobile vs desktop share (StatCounter figure looks unrepresentative); card and IPG statistics from CBSL (PDFs blocked).
15. Size of the classifieds market; reliable traffic for ikman, riyasewana, patpat.
16. Courier COD fees and remittance cycles.
17. Measured Sinhala / Tamil quality of current LLMs; Sinhala behaviour of the ICU tokenizer; Tamil analyser availability.
