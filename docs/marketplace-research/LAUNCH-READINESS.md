# Launch readiness: a pre-check of the launch gate (K-L-07)

**Date:** 9 Dec 2026. **Code:** branch `k-3-search`, with the work since the K-2-22 commit not yet committed.

The launch gate (`15` §4, hardening) has four conditions:

1. every acceptance criterion in `08` §15 is met;
2. no high-severity security finding is open;
3. at least 3,000 real live ads [A];
4. review time under 30 minutes in staffed hours.

This pre-check says, for each one, what the code and its tests already show and what still needs a phone, people or accounts. It is not the gate itself: K-L-07 runs again after the closed beta, on the production setup.

Marks as in the blueprint: **[V]** verified, **[O]** observed in this codebase or a local run, **[A]** assumption, **[NV]** not verified.

## Summary

- **Built, with automated tests:** all twelve criteria have their code. Nine of them are covered by automated tests that passed on 9 Dec 2026 [O]: API 934 passed (5 skipped, see criterion 3), website 459, back office 37.
- **Needs a demonstration on a phone:** criteria 1, 2 and 10 are about time and real devices. Tests cannot prove them; the usability test (K-2-24) and the real-phone check (Q32) can.
- **Needs hosting or outside people:** criteria 11 and 12, and gate conditions 2–4.
- **One reading to confirm:** criterion 4 says a buyer "receives an alert when a matching ad is approved". The product sends one digest a day (`09` §8, `15` Phase 4: "one digest, not many"). This check counts the next digest as meeting it [A].

## The twelve acceptance criteria (`08` §15)

| # | Criterion | Evidence | Status | Still to do |
|---|---|---|---|---|
| 1 | A new user signs in by OTP and posts a car ad with 6 photos in under 3 minutes, having seen "free" and the expiry date before entering anything | Step 1 of posting (`CategoryPicker`) says "Free. Runs {days} days, until {date}" before anything is typed. OTP sign-in, the photo steps, autosave (K-2-09) and submission are each tested (`tests/Feature/Identity`, `Listings/SubmitDraftTest.php`, `components/post/post.test.tsx`) | Built [O]; time not measured | Time it on a mid-range Android on mobile data. The K-2-24 usability test measures it; gate G2 also asks for under 3 minutes |
| 2 | The same flow works fully in Sinhala and in Tamil | Every API string is checked in si and ta with the same placeholders (`I18n/TranslationsTest.php`). The website's dictionaries are typed, so a missing key fails the build. Catalogue labels come in three languages from the data pack. Every posting step and member page fits a 360 px screen in all three languages (`npm run perf:fit`, 81 pages, 9 Dec 2026); before that, every page scrolled sideways in Tamil and Sinhala (`apps/web/perf/RESULTS.md`) | Built [O] | A native speaker reviews the wording, including a shorter search-box hint (cut on a phone in Sinhala); then the flow is run in each language on a phone (K-2-24) |
| 3 | "wahana", "වාහන" and "vehicle" find vehicle ads; "toyta axio" finds Toyota Axio ads | Romanised search keys (`Search/Actions/SearchKey.php`, `Unit/Search/SearchKeyTest.php`). The relevance set has 243 queries, including `wahana` and `toyta axio` (`tests/Support/Relevance/QuerySet.php`). Last run 30 Nov 2026: found 100%, P@10 99% (`storage/logs/relevance.md`) | Met on 30 Nov [O] | Run `composer relevance` again with Meilisearch running before launch. It is skipped in the normal test run. The 5 skipped tests are: this set, the tests against a real Meilisearch, one that needs Valkey, and one that needs MySQL full-text |
| 4 | Filter cars by brand, model, year, mileage, fuel and "registered owner"; save the search; receive an alert when a matching ad is approved | The car filters come from the catalogue: `registered_owner` is a filter field (`data/catalogue/src/categories.py`). Saving a search and the alert: `Search/SavedSearchesTest.php` ("tells the member once a day of the new ads its page would find") | Met, with the alert as a daily digest [A] | Nothing, unless the owner wants an instant alert. That would be a new item; the digest was chosen so one search cannot send many messages |
| 5 | A chat message with "advance" (or the Sinhala or Tamil word) triggers the warning; a link in chat is not clickable | `Messaging/ChatSafetyTest.php` (the advance warning, whoever writes it); `Messaging/ChatWarningPrecisionTest.php` (phrases that must warn and harmless ones that must not, in three languages); `components/chat/chat.test.tsx` ("a link in it is never clickable") | Met [O] | Native speakers extend the phrase lists during the beta |
| 6 | A rejected ad shows a rule code and reason in the seller's language, and can be corrected and resubmitted without retyping | Listings tests: "returns an ad with a published rule and a reason, and the seller can resubmit it" and "fixes a returned ad and sends it again" | Met [O] | — |
| 7 | A moderator cannot edit an ad's text or phone number | `BackOffice/ShellTest.php`: "has no edit controls for anything a seller wrote (BR6): back-office routes only read, approve, return, remove or suspend" | Met [O] | — |
| 8 | A user downloads their data and deletes their account; ads and messages follow the retention rules | `Privacy/DataRequestsTest.php`: the copy is made in the background and downloaded after a fresh code, then deleted after 7 days. The account closes at once and is erased 30 days later, keeping only what the rules require | Met [O] | — |
| 9 | Staff add a subcategory with two fields, and it appears in posting, filters and the ad page without a deployment | `BackOffice/CategoriesEditorTest.php` (a new subcategory; adding fields and their rules; the preview checked by the same engine as posting); `BackOffice/AttributesEditorTest.php` (a new field in three languages; a relabel shows in the posting form). Forms, filters and ad pages are drawn from the catalogue tables | Built [O]; the full path is not one test | Show it once in the back office on staging: add the subcategory, post an ad in it, filter by both fields, open the ad |
| 10 | Core Web Vitals targets (`08` §8) on the home, results and ad pages, in a lab test and in beta field data | Byte budgets pass on 9 Dec 2026: JavaScript 145.7, 146.8 and 150.1 KB of 170, 175 and 175 (`apps/web/perf/RESULTS.md`). The ceilings were raised by the owner for the design (D20). Lighthouse lab, 9 Dec 2026: LCP 1.0–1.6 s on home pages, 3.2–3.8 s on results and ad pages; CLS 0 everywhere after a fix | Lab bytes and CLS pass [O]; lab LCP fails on results and ad pages on this laptop [O]; timing on a phone [NV] | The real-phone LCP check (Q32), then field data from the beta |
| 11 | A restore from backup into a clean environment succeeds | `Platform/BackupTest.php`: encrypted backups, a timed restore drill that refuses a tampered backup and never restores over the live database | Built [O] | K-L-03: the drill on the real server into a clean environment, timed. Needs hosting (K-1-03 to K-1-05) |
| 12 | An independent security review finds no high-severity issue open | Internal review on 9 Dec 2026 (`SECURITY-REVIEW-2026-12.md`): its one high finding and eight of ten medium ones are fixed and tested; two wait for hosting | Internal review done [V]; independent test not started | Set the audit-log database grants and `TRUSTED_PROXIES` on the server; then K-L-01, the independent penetration test, once staging is up |

## The other gate conditions

| Condition | Status | What it needs |
|---|---|---|
| No open high-severity security finding | Not started | K-L-01, the outside test, and fixes |
| At least 3,000 real live ads [A] | 0 real ads; the local database has 300 sample ads | K-L-05 (loading partner businesses' stock with their written consent) and K-L-06 (the closed beta) |
| Review time under 30 minutes in staffed hours | Measured by the product: the median time to a staff decision over the last 7 days, shown to sellers as the usual review time (K-2-08) | K-L-04: moderators hired, trained and on a shift plan; the canned replies exist in three languages |

## What to arrange, in order

1. **Hosting and accounts** (K-1-03, K-1-04, K-1-05): a server, the domain, email sending, SMS. Everything after this needs a staging site.
2. **The usability test** (K-2-24): 5 people per language, on their own phones. It also times criterion 1 and checks criterion 2.
3. **The real-phone speed check** (Q32) on staging: criterion 10.
4. **The restore drill** on the server (K-L-03): criterion 11.
5. **The penetration test** (K-L-01): criterion 12. It needs a stable staging site, so book it early.
6. **Moderators and partners** (K-L-04, K-L-05): review time and the first 3,000 ads.
7. **Closed beta** (K-L-06), then this check again (K-L-07), on production.
