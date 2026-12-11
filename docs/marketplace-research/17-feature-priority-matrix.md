# 17 — Feature priority matrix

Version 1.0, 25 Nov 2026. Feature ids refer to `FEATURE-CATALOG.md`.

## 1. How features were scored

Each feature is scored 1–5 on six questions. The scores are our judgement **[A]**, made explicit so they can be argued with and changed.

| Column | Question | 5 means |
|---|---|---|
| **U** User value | How much does it help buyers or sellers? | They cannot do without it |
| **B** Business value | Does it bring supply, retention or revenue? | Directly |
| **D** Differentiation | Does it set us apart from what was verified at competitors? | Nobody local was seen doing it |
| **E** Evidence | How strong is the evidence that the problem is real? | Repeated complaints or official warnings |
| **C** Cost | How much work to build and run? | Months, or continuing staff cost |
| **R** Risk | How likely is it to fail or cause harm? | Likely |

**Score = U + B + D + E − C − R** (range −6 to 18).

Two overrides apply after scoring:

- **Core:** a classifieds site cannot open without it. Goes in the MVP regardless of score.
- **Law:** needed for the data protection or consumer rules. Goes in the MVP regardless of score.
- **Gate:** blocked by something outside our control (traffic, a licence, a language test). Waits regardless of score.

## 2. The matrix

Grouped by release. Not every catalogue feature is scored: small parity items follow the feature they belong to.

### MVP

| Id | Feature | U | B | D | E | C | R | Score | Note |
|---|---|---|---|---|---|---|---|---|---|
| LST-04 | Cost and expiry shown first | 5 | 4 | 5 | 5 | 1 | 1 | **17** | Strongest evidence, lowest cost |
| PAY-01 | Public price list | 4 | 4 | 5 | 5 | 1 | 1 | **16** | |
| MSG-04 | Chat safety warnings | 5 | 4 | 5 | 5 | 2 | 2 | **15** | Wording must be tested |
| TRS-05 | Trust facts on ads and in chat | 5 | 4 | 4 | 5 | 1 | 2 | **15** | |
| TRS-02 | Explained moderation with appeal | 5 | 4 | 5 | 5 | 3 | 2 | **14** | Continuing staff cost |
| MSG-02 | Limited phone reveal, verified numbers | 4 | 3 | 3 | 4 | 2 | 1 | **11** | |
| BUY-07 | Safety guidance in context | 4 | 3 | 4 | 5 | 1 | 1 | **14** | |
| LST-14 | Vehicle and property specifics | 4 | 3 | 4 | 4 | 1 | 1 | **13** | |
| SRC-02 | Romanised and trilingual matching | 5 | 4 | 4 | 3 | 4 | 3 | **9** | Edge unproven until tested |
| BIZ-04 | Basic ad statistics for everyone | 4 | 4 | 4 | 3 | 2 | 1 | **12** | Paid benefit elsewhere |
| TRS-03 | Risk rules at posting | 4 | 4 | 3 | 5 | 2 | 2 | **12** | |
| LST-03 | Draft autosave | 4 | 3 | 2 | 2 | 2 | 1 | **8** | |
| LST-09 | Same-account duplicate check | 3 | 3 | 2 | 2 | 2 | 1 | **7** | |
| SRC-06 / SRC-07 | Saved searches and alerts | 4 | 4 | 1 | 2 | 3 | 2 | **6** | Parity; brings people back |
| PLT-01 | Installable, light web app | 4 | 3 | 3 | 3 | 3 | 2 | **8** | |
| TRS-01 | Reports with outcome notice | 4 | 3 | 2 | 4 | 2 | 1 | **10** | |
| LST-01 | Generated posting wizard | 5 | 5 | 2 | 2 | 5 | 3 | **6** | Core |
| LST-02 | Photo pipeline | 5 | 5 | 1 | 2 | 4 | 3 | **6** | Core |
| SRC-01 | Typo-tolerant search | 5 | 5 | 2 | 2 | 4 | 3 | **7** | Core |
| SRC-03 | Generated filters | 5 | 4 | 1 | 2 | 3 | 2 | **7** | Core |
| MSG-01 | Real-time chat | 5 | 4 | 1 | 2 | 4 | 2 | **6** | Core |
| ACC-01 | Phone OTP sign-in | 5 | 5 | 1 | 2 | 3 | 3 | **7** | Core |
| SEO-01 – SEO-05 | Server rendering, structured data, sitemaps, landing pages | 3 | 5 | 1 | 4 | 3 | 2 | **8** | Main free acquisition channel |
| ACC-06 / ACC-07 / NTF-06 | Consent, export, delete, preferences | 3 | 2 | 2 | 4 | 3 | 1 | **7** | Law |
| TRS-04 | Prohibited and gated categories | 3 | 3 | 1 | 4 | 2 | 1 | **8** | Law |
| ADM-01 / ADM-02 / ADM-04 | Catalogue editor, moderation console, audit log | 2 | 5 | 2 | 3 | 4 | 2 | **6** | Core for operations |

### R2

| Id | Feature | U | B | D | E | C | R | Score | Note |
|---|---|---|---|---|---|---|---|---|---|
| TRS-06 | Reviews tied to real contact | 5 | 4 | 5 | 4 | 3 | 3 | **12** | Gate: needs activity |
| BIZ-05 | Lead inbox | 4 | 5 | 4 | 2 | 3 | 1 | **11** | |
| BIZ-01 | Business verification and badge | 4 | 5 | 3 | 4 | 3 | 2 | **11** | Staff time |
| PAY-02 | Boosts with results pages | 3 | 5 | 3 | 4 | 3 | 2 | **10** | Gate: needs traffic |
| BIZ-06 / LST-12 | Bulk tools and CSV import | 4 | 5 | 3 | 2 | 3 | 2 | **9** | |
| PAY-04 | Business plans (prepaid) | 3 | 5 | 2 | 3 | 2 | 2 | **9** | |
| BIZ-02 | Shop pages | 3 | 4 | 1 | 2 | 2 | 1 | **7** | Parity |
| PAY-12 | Refunds with a published policy | 4 | 3 | 4 | 4 | 2 | 2 | **11** | |
| BUY-04 | Offers in chat | 4 | 3 | 4 | 1 | 3 | 2 | **7** | |
| BUY-03 | Price-drop alerts | 4 | 3 | 3 | 1 | 1 | 1 | **9** | |
| BUY-02 | Compare ads | 3 | 2 | 3 | 1 | 2 | 1 | **6** | |
| SRC-08 | Radius search | 3 | 2 | 2 | 1 | 2 | 1 | **5** | |
| ACC-08 | Optional identity verification | 3 | 3 | 3 | 4 | 3 | 3 | **7** | Not sufficient alone |
| TRS-07 | Device signals | 2 | 4 | 2 | 4 | 3 | 3 | **6** | Needs an impact assessment |
| NTF-05 | WhatsApp alerts | 4 | 3 | 3 | 2 | 2 | 2 | **8** | |
| PAY-03 | Checkout and invoices | 2 | 5 | 1 | 2 | 4 | 3 | **3** | Core for revenue |

### R3

| Id | Feature | U | B | D | E | C | R | Score | Note |
|---|---|---|---|---|---|---|---|---|---|
| AI-01 | Listing draft from photos | 5 | 4 | 5 | 3 | 3 | 4 | **10** | Gate: language test |
| AI-03 | Price guidance | 5 | 4 | 5 | 2 | 3 | 3 | **10** | Gate: 30+ comparables per group |
| TRS-08 / AI-05 | AI pre-screen for moderation | 2 | 5 | 3 | 4 | 3 | 4 | **7** | People still decide |
| BUY-06 | Inspection booking | 5 | 4 | 5 | 3 | 5 | 4 | **8** | Gate: partner |
| PLT-02 | Native apps | 4 | 4 | 1 | 2 | 5 | 3 | **3** | Parity; costly to maintain |
| LST-13 / AI-06 | Translation on request | 4 | 3 | 5 | 1 | 3 | 4 | **6** | Quality unverified |
| PAY-05 | Credits wallet | 3 | 4 | 1 | 2 | 3 | 3 | **4** | Legal check |
| PAY-07 | Direct banners | 1 | 4 | 1 | 2 | 3 | 3 | **2** | Needs traffic and sales effort |
| SRC-09 | Map browsing (property) | 4 | 3 | 3 | 1 | 4 | 2 | **5** | |
| LST-10 | Short video | 3 | 2 | 3 | 1 | 4 | 3 | **2** | |
| MSG-08 | AI reply drafts | 3 | 3 | 4 | 1 | 3 | 3 | **5** | |
| SRC-12 / AI-07 | Natural-language search | 3 | 2 | 4 | 1 | 3 | 4 | **3** | Experiment only |
| BIZ-07 | Feed and partner API | 2 | 4 | 2 | 1 | 4 | 2 | **3** | On demand |

### Future

| Id | Feature | U | B | D | E | C | R | Score | Note |
|---|---|---|---|---|---|---|---|---|---|
| PAY-10 | Protected payment (pay and collect) | 5 | 5 | 5 | 5 | 5 | 5 | **10** | Gate: licence and gateway — the highest-value blocked item |
| PAY-09 | Lead-based pricing | 3 | 4 | 4 | 2 | 4 | 4 | **5** | Needs lead tracking |
| TRS-10 | Stolen-goods matching | 3 | 2 | 4 | 2 | 3 | 3 | **5** | No registry found [NV] |
| AI-09 | AI support assistant | 2 | 3 | 2 | 1 | 4 | 4 | **0** | |
| SRC-14 | Image search | 2 | 1 | 3 | 1 | 5 | 3 | **−1** | |
| SRC-13 | Voice search | 2 | 1 | 2 | 1 | 4 | 3 | **−1** | Keyboard already does it |

## 3. Reading the matrix

1. **The top five scores are all MVP, all cheap, and all about conduct and trust** (`LST-04`, `PAY-01`, `MSG-04`, `TRS-05`, `TRS-02`). This is the core of the recommendation: the best-evidenced opportunities are the least expensive.
2. **The expensive MVP items score modestly** (`LST-01`, `LST-02`, `SRC-01`, `MSG-01`) because they are parity: necessary, not differentiating. They take most of the MVP effort. Build them plainly and well; do not gold-plate.
3. **Three high scorers are gated**, not postponed by choice: reviews (need activity), boosts (need traffic), protected payment (needs a licence and a willing gateway).
4. **AI drafting scores well but carries the highest risk in its release.** The language test decides whether it ships.
5. **Low and negative scorers** (voice, image search, AI support, video, banners) should stay out until evidence appears. If the owner wants one of them early, it should replace something, not be added.

## 4. Value against cost

| | Low cost (C ≤ 2) | Higher cost (C ≥ 3) |
|---|---|---|
| **High value (U+B+D+E ≥ 14)** | **Do first:** LST-04, PAY-01, TRS-05, BUY-07, LST-14, MSG-02, MSG-04, TRS-03, BIZ-04, PAY-12 | **Plan carefully:** TRS-02, TRS-06, SRC-02, BIZ-01, BIZ-05, BIZ-06, PAY-02, AI-01, AI-03, BUY-06, PAY-10 |
| **Lower value** | **Fill in when convenient:** BUY-03, LST-03, LST-09, SRC-10, MSG-05, BIZ-08 | **Question or defer:** PLT-02, LST-10, SRC-09, PAY-07, SRC-12, SRC-13, SRC-14, AI-09, BIZ-07 |

Core items (posting, photos, search, chat, sign-in) sit outside this table: they are built because nothing works without them.

## 5. Feature dependencies

```mermaid
flowchart LR
    ADM01[ADM-01 Catalogue editor] --> LST01[LST-01 Generated form]
    ADM01 --> SRC03[SRC-03 Generated filters]
    LST01 --> SRC01[SRC-01 Search]
    ACC01[ACC-01 OTP sign-in] --> LST01
    ACC01 --> MSG01[MSG-01 Chat]
    LST02[LST-02 Photos + fingerprint] --> LST09[LST-09 Duplicates]
    LST02 --> AI01[AI-01 Draft from photos]
    MSG01 --> MSG04[MSG-04 Chat safety]
    MSG01 --> TRS06[TRS-06 Reviews]
    MSG02[MSG-02 Phone reveal log] --> TRS06
    MSG01 --> BIZ05[BIZ-05 Lead inbox]
    MSG01 --> BUY04[BUY-04 Offers]
    SRC01 --> SRC06[SRC-06 Saved searches] --> SRC07[SRC-07 Alerts]
    BIZ01[BIZ-01 Business accounts] --> BIZ02[BIZ-02 Shop] & BIZ03[BIZ-03 Team] & PAY04[PAY-04 Plans]
    BIZ03 --> BIZ05
    PAY03[PAY-03 Checkout] --> PAY02[PAY-02 Boosts] & PAY04
    PAY02 --> PAY05[PAY-05 Credits]
    PAY03 --> PAY06[PAY-06 Auto-renew]
    SRC01 --> PAY02
    TRS02[TRS-02 Moderation] --> TRS08[TRS-08 AI pre-screen]
    TRS03[TRS-03 Risk rules] --> TRS09[TRS-09 Risk score]
    LST01 --> AI03[AI-03 Price guidance]
    PLT03[PLT-03 API v1] --> PLT02[PLT-02 Apps] & BIZ07[BIZ-07 Feed API]
    LEGAL{{Legal and gateway clearance}} --> PAY10[PAY-10 Protected payment]
    LANG{{Language test passed}} --> AI01 & TRS08
    VOL{{Enough comparable ads}} --> AI03
    TRAFFIC{{Enough traffic}} --> PAY02
```

The diamonds are conditions outside the code. Four of the most valuable later features depend on one each.

## 6. How to use this matrix

- Before each phase, re-score the features in it with what has been learned.
- A new idea is scored the same way and placed; it does not jump the queue because it is exciting.
- When time is short, cut from the lowest score in the phase, never from the "Law" or "Core" items.
