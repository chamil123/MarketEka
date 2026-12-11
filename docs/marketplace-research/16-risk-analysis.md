# 16 — Risk analysis

Version 1.0, 25 Nov 2026. Likelihood and impact are judgements **[A]**: H high, M medium, L low. Each risk has an owner role and an early warning sign. Review this register at every gate in `15-development-roadmap.md` §5.

## 1. The five risks that could end the project

| # | Risk | Why it is serious | What we do about it |
|---|---|---|---|
| 1 | **No liquidity** — too few ads, so buyers leave; too few buyers, so sellers leave | This, not technology, is how most marketplaces fail. ikman has about 363,000 live ads [V] | Three categories and three districts only; seed supply by hand with businesses before launch; a launch gate of 3,000+ real ads; expand only when response rates are good |
| 2 | **Running out of money before revenue** | Revenue starts in R2 (about month 10) and depends on traffic; staff for moderation and support cost money from the beta | A funded runway of at least 18 months decided before Phase 1; keep the team small (Carousell's layoffs came from hiring ahead of revenue [O]); gates G3 and G4 |
| 3 | **A trust failure in public** — a scam wave on our site, or a data breach | Our whole position is trust; one bad week undoes it | Seven-layer trust system; risk-based review; penetration tests; minimal data; breach procedure; honest wording ("we cannot guarantee any seller") |
| 4 | **Legal non-compliance** from 1 Jan 2027 (data protection) or with category laws | Penalties up to LKR 10 million per non-compliance [O]; publisher exposure for overseas-job ads [O] | The owner has decided not to engage a lawyer for now, so the legal summary in `06` stays unverified and this risk is accepted. Still built: consent, retention, export and delete in the MVP; no Jobs category; prohibited and gated lists |
| 5 | **The evidence was one-sided** — the positioning rests mainly on about 60 Trustpilot reviews by unhappy paying sellers | If ordinary buyers and sellers do not care about clear fees and explained moderation, the differentiation is weak | Phase 0 interviews and prototype tests; a person reads Google Play and Reddit; gate G0 can change the plan |

## 2. Market and business risks

| Risk | L | I | Mitigation | Early warning |
|---|---|---|---|---|
| Facebook and WhatsApp remain "good enough" for casual sellers | H | H | Do not fight for casual sellers first; make ads shareable into those channels; win where structure matters (vehicles, property, phones) | Low share of private sellers posting a second ad |
| ikman responds: clearer prices, ratings, free boosts | M | M | Our gains are in conduct and dealer tools, harder to copy quickly; stay free | Announcements; price changes |
| riyasewana stays the default for vehicles | H | M | Aim to be the dealer's second listing with better tools; do not charge private vehicle sellers | Dealers decline to add us |
| Dealers will not pay after the free year | M | H | Publish the later price from the start; prove leads with data; ask what they value monthly | Low use of lead inbox and analytics |
| Pricing set without knowing competitors' prices | H now | M | Close the gap by hand in Phase 0 (`18`, Q1) | — |
| Boosts sold before traffic justifies them | M | H | Gate G4; results page; automatic re-run or refund | Complaints of "no leads" |
| Brand name or domain unavailable | M | L | Trademark and domain check in Phase 0 | — |
| A change in ikman's ownership or strategy [NV] | Unknown | M | Monitor; our plan does not depend on it | News |
| Economic downturn reduces ad spending | M | M | Low cost base; free core | Business churn |

## 3. Product and trust risks

| Risk | L | I | Mitigation | Early warning |
|---|---|---|---|---|
| Scammers target a new, less-watched platform | H | H | New-account limits; holds on high-risk categories; price-outlier rule; device signals (R2) | Rising reports per 1,000 ads |
| Warnings are ignored ("banner blindness") or annoy honest users | M | M | Trigger only on signals; test wording with users; measure dismissals and subsequent reports | High dismissal with no behaviour change |
| Verified badges give false confidence | M | H | Badges state what was checked; never "trusted"; Singapore's lesson [V] | Scam reports against verified accounts |
| Review fraud or revenge reviews | M | M | Reviews only after real contact; one per pair per ad; seller reply; moderation | Clusters of reviews from linked devices |
| Moderation too slow or inconsistent | M | H | Staffing plan before beta; rule codes; sampling; appeal overturn rate tracked | Review time over 30 minutes; overturn rate over 15% |
| The promise of human support cannot be staffed in three languages | M | H | Staff plan and hours published honestly; WhatsApp-first support; templates; hire Tamil-speaking staff early | Reply times slipping |
| Free ad limits annoy genuine private sellers with several items | L | L | Limits are data; adjust from usage | Support contacts about limits |
| Duplicate and spam ads from dealers | M | M | Duplicate detection; business accounts; quality score | Repeated titles in results |
| Sellers put phone numbers in images to dodge rules | M | L | Detected in R3; reports meanwhile | — |
| Harassment through chat | M | M | Block, report, rate limits on first messages | Reports by category |

## 4. Technical risks

| Risk | L | I | Mitigation | Early warning |
|---|---|---|---|---|
| Search quality in Sinhala, Tamil and romanised text is poor | M | H | Phase 0 spike; own normalisation and dictionary; engine behind an interface; relevance test set | Zero-result rate by script |
| Server-rendered React pages too heavy for cheap phones | M | H | Budgets in CI; code splitting; gate G1 with a fallback | Lab LCP over target in Phase 3 |
| The dynamic form system becomes over-engineered | M | M | Fixed list of attribute types; no scripting in definitions; build for the three depth categories first | Phase 2 slipping |
| Search engine single-node limit | L (at our scale) | M | Index rebuildable; review point at about 5 million ads | Memory use |
| OTP delivery failures or cost abuse (SMS pumping) | M | H | Two channels; local gateway; limits; bot check; kill switch; alerts on volume | Delivery rate; spend spikes |
| WhatsApp template pricing or policy changes | M | M | SMS fallback always available; channel abstraction | Meta announcements |
| Real-time chat at scale | L | M | Proven component; separate servers when needed | Connection counts |
| Data loss | L | H | Point-in-time recovery plus independent nightly copy; quarterly restore drill. Provider backup terms were not verified [NV] — confirm in writing | Failed drills |
| Dependence on Cloudflare and one hosting provider | M | M | Portable components (MySQL, S3 API, Docker); documented exit path | — |
| Two applications to build and deploy (Next.js site; Laravel API and back office) | M | M | One repository and pipeline; types generated from the API description; contract tests | The site and the API disagreeing |
| MySQL has no trigram similarity, partial indexes or Tamil stemmer | M | L | The search engine does text matching; duplicate checks use image fingerprints and hashes | Weak fallback search |
| One person directs and reviews all AI-written code | H | H | Tests and architecture checks on every change; small steps that are actually read; an independent security test before launch and before payments; documentation as part of "done" | Changes merged without being read |
| Security vulnerability in a dependency | M | H | Scanning; monthly updates; framework within support (to Mar 2028 [V]) | Advisories |
| Estimates wrong | H | M | ±30% stated; gates; scope cut before date slip | Phase overruns |

## 5. AI risks (R3)

| Risk | L | I | Mitigation |
|---|---|---|---|
| Output quality in Sinhala and Tamil is not good enough [NV for every current model] | M–H | M | Language test before build; ship per language only where it passes; always a human step |
| Invented details in drafts (seen at eBay [O]) | M | M | Mandatory review step; structured output validated against the category schema; no claims the photos do not support |
| Automated moderation misses scams or blocks honest ads | M | H | Pre-screen sorts the queue; people decide; measured on a labelled set. One study found AI safety behaviour weaker in Sinhala [O] |
| Cost growth or vendor price changes (one vendor's price is announced to double on 1 Jan 2027 [V]) | M | L | Cheap model first; budget cap; vendor-neutral gateway |
| Personal data sent to vendors abroad | M | M | Remove personal data before sending; processor contracts; listed in the privacy notice |
| Vendor dependence | M | M | One internal interface; two vendors tested |

## 6. Legal and regulatory risks

None of this is legal advice; every row needs a lawyer.

| Risk | L | I | Mitigation |
|---|---|---|---|
| Data protection duties start 1 Jan 2027 [O]; rules for DPO, breach notice and cross-border transfer were drafts when last reported [O] | Certain | H | Build for the stricter reading; lawyer in Phase 0; track the Authority's publications |
| Hosting abroad is a cross-border transfer needing an instrument or consent [O] | Certain | M | Legal instrument; clear notice; know every data location |
| Holding identity documents | M | H | Delete images 30 days after decision; encrypt; restrict access |
| Publisher liability for unlawful ads (overseas jobs, tobacco, alcohol, medicines, firearms) [O] | M | H | Prohibited and gated lists; keyword and review controls; no Jobs at launch |
| Online Safety Act duties unclear; its Commission was not appointed as of Mar 2026 [O] | M | M | Takedown workflow, named contact, records; follow developments |
| Consumer Affairs direction on platforms; announced seller registration scheme [O] | M | M | Trader / Private label; price required; field for a registration number |
| Handling money between users without a licence [NV] | Avoided | H | Not offered until cleared in writing |
| Prepaid credits treated as stored value [NV] | L | M | Legal confirmation before R3; non-refundable, non-transferable service credits |
| Tax: VAT, SSCL thresholds and treatment of advertising services [O/NV] | M | M | Accountant in Phase 0; switchable tax lines |
| Defamation or disputes arising from reviews | M | M | Review rules; seller reply; removal procedure; legal review of terms |
| Trademark conflict over the name | M | M | Search before any branding spend |

## 7. Operational risks

| Risk | L | I | Mitigation |
|---|---|---|---|
| Insider misuse (a moderator selling data or favouring sellers) | L–M | H | Least privilege; no edit rights on ads; audit log reviewed weekly; two-person rule on refunds and bans |
| Stolen staff login | L | H | Mandatory 2FA; short sessions; alerts on unusual access |
| Moderator burnout and turnover | M | M | Tools that make decisions fast; rotation; clear rules |
| Support overwhelmed at launch | M | M | Self-service help; templates; staffed hours published honestly |
| Dependence on a few partner businesses for seed supply | M | M | Spread across at least 30 businesses and three categories |
| Police or court requests handled badly | L | H | Written procedure; single trained contact; legal hold feature |

## 8. Research-quality risks

The blueprint is only as good as what could be read on 25 Nov 2026.

| Gap | Effect | Action |
|---|---|---|
| riyasewana.com and patpat.lk unreadable | Vehicle-market conclusions rest on App Store listings | A person reviews both |
| ikman prices, photo limit, review time, posting form unreadable | Pricing and posting-flow benchmarks missing | A person logs in and records them |
| Reddit and Google Play unreadable | Buyer-side complaints under-represented | A person reads them |
| Facebook Marketplace not reachable | The main free competitor is described from 2021 press | A person reviews it logged in |
| No performance or accessibility test of competitors | Cannot claim to be faster or more accessible | Run tests in Phase 0 |
| Many legal facts from secondary sources | Could be out of date or mis-summarised | Lawyer confirms |
| Many international prices unconfirmed | Used only as patterns, not as numbers | None needed unless quoted |
| Market size unknown | No revenue forecast is possible | Plan on unit costs and gates |

## 9. Risks we chose to accept

| Accepted risk | Why |
|---|---|
| No native apps at launch | A fast web app reaches the same users at half the maintenance |
| No payments between users | Legal uncertainty outweighs the benefit for now |
| No Jobs category | The fraud and regulatory cost exceeds the traffic benefit for a new team |
| A single search node | Adequate to several million ads; rebuildable |
| Starting in three districts | Density beats coverage |

## 10. Review rhythm

- At each gate (G0–G6): re-score every risk; add new ones; record decisions.
- Monthly after launch: trust metrics (reports, scam rate, review time), cost metrics (OTP, AI, hosting), and the top five risks.
- After any incident: a short written review within a week, with changes to this register.
