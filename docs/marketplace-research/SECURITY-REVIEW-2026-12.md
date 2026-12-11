# Internal security review, 9 December 2026

An internal review of the code before the independent penetration test (K-L-01). It does not replace that test: launch criterion 12 still needs an outside reviewer.

**Scope.** The API and back office (`apps/api`) and the website (`apps/web`), as they stand on branch `k-3-search` on 9 Dec 2026. Hosting is not chosen yet (K-1-03), so the server, Cloudflare and database settings were not reviewed.

**Method.** Four reviewers read the code side by side, each on one area:

- sign-in and sessions;
- who may see and change what (access control);
- input handling (uploads, injection, files);
- the two front ends.

Each finding was then checked against the code before it was fixed. Each fix has a test.

**Result.** One high finding and eleven medium ones (the eleventh found while preparing the load test). The high one and every medium one are fixed in code, except two that need the hosting set-up (database grants, the proxy list). Those are listed under "Still open".

Marks: **[V]** verified by running it or by a test, **[O]** observed in the code, **[A]** a decision taken here, open to the owner's change.

## Findings and what was done

### High

| # | Finding | Status |
|---|---|---|
| H1 | **Someone holding a member's session could add their own way in, quietly and for good.** They could add their own phone number (no fresh code, no notice), or add their Gmail to an account that had no email and then sign in with Google. The member could not remove either. | **Fixed [V].** Details below. |

How H1 was fixed:

- Adding a number now needs a fresh code to the member's own phone, or to their email if they have no phone (`recently-verified` on `POST me/phones` and `me/phones/verify`). Adding an email needs one too, even the first address (`AddEmail`).
- The member is told on the number and the address they already had, never only on the new one: `phone_added` and `email_set` messages. SMS and WhatsApp carry no address.
- Replacing the email drops the Google link made for the old address.
- The website asks for the code before adding a number (`AddPhone.tsx` uses `Reverify`).
- Tests: `AddPhoneTest`, `EmailSignInTest`, `ReviewFixesTest`.

### Medium

| # | Finding | Status |
|---|---|---|
| M1 | **Code limits could be raced.** Parallel requests all passed the "3 tries" and "5 codes an hour" checks before any of them counted. | **Fixed [V].** `Limits::take()` counts first, then refuses. A code's tries are claimed in one database statement before comparing. Sending is one at a time per number or address (a cache lock). |
| M2 | **The staff authenticator code could be guessed** by someone who knew the password: 5 tries a minute with no other cap, about 7,000 a day. | **Fixed [V].** Also capped at 10 an hour and 20 a day per account, counted before the code is compared. Staff passwords are also capped at 20 an hour per account from any address. |
| M3 | **No trusted proxies.** Behind Cloudflare, every per-address limit would count the proxy, shared by everyone. | **Fixed in code [V].** `TRUSTED_PROXIES` (Cloudflare's ranges and the website's server); `*` is never accepted. **Production must set it** (K-1-04). |
| M4 | **Photo uploads to object storage had no size limit,** and the worker read the whole file into memory. | **Fixed [V] on the local disk, [NV] on R2** until staging. The signed upload URL now includes the declared size. The size is checked again when the upload is confirmed and before the worker reads the file. |
| M5 | **SMS, WhatsApp and email used the log driver by default,** and nothing stopped that in production. The log would then hold every sign-in code. | **Fixed [V].** In production the Notifier refuses the `log` and `array` drivers and logs a critical alert. Nothing is sent until a provider is set. |
| M6 | **Text from an app could reach a member by WhatsApp or SMS.** The device name in the new-sign-in alert came from the app. The link filter missed `wa.me/…`, `bit.ly/…` and `t.me/…`. | **Fixed [V].** A device name with a link, number or address is dropped. The SMS and WhatsApp filter now catches short links too. |
| M7 | **Saved ads and chats showed an ad's unreviewed text.** A seller could edit an approved ad's title into a scam message. Every member who had saved the ad or chatted about it would see it, even after staff removed it. | **Fixed [V].** While an ad's words wait for review, are returned or removed, or are held, those lists show only "No longer available". |
| M8 | **The application's own database user can still change audit entries.** The model refuses it, but the database does not. | **Partly fixed.** The model now also refuses emptying the table and multi-column increments. In production, a missing `DB_AUDIT_CONNECTION` is logged as critical. Still to do at hosting: the database grants (see "Still open"). |
| M9 | **Neither front end sent security headers.** | **Fixed [V].** Every website page now sends HSTS, `nosniff`, Referrer-Policy and Permissions-Policy, `X-Frame-Options: DENY` and a content security policy (next row). `X-Powered-By` is off. The back office sends the same headers. |
| M10 | **"A content security policy without inline scripts" (12 §1.6) cannot hold with the current rendering.** Pages are prerendered and kept at the edge, so there is no per-request nonce, and Next.js writes its own inline scripts. | **Decided [A].** The parts that cannot break a page are enforced: no framing, no plugins, no `<base>`, forms to this site only. The full source list (scripts from this site, inline, and Turnstile; data from the API) is sent as report-only. It will be enforced once staging shows it breaks nothing. Recorded in 12 §1.6. |
| M11 | **Per-address limits would have refused the website itself** (found while preparing the load test). Public pages read search, ads and categories from the website's server, cached and shared, so every visitor's page counts against that server's one address: the search limit (120 a minute, 3,000 a day) would refuse the whole site on an ordinary day. | **Fixed [V].** The website's server sends a key (`API_WEBSITE_KEY`, the API's `LIMITS_WEBSITE_KEY`, at least 32 characters) as `X-Site-Key` on those reads only; the API's throttle lets them through. Calls for one visitor carry no key and keep the visitor's address. Limits counted in code (codes, showing a number) always apply. Test: `ReviewFixesTest`, `public.test.ts`. Production must set the key on both sides [A]. |

### Low

| Finding | Status |
|---|---|
| Session cookies were not Secure unless set | **Fixed [V]:** Secure by default when `APP_ENV=production` |
| App tokens never expired | **Fixed [V]:** they end after 30 days without use, as website sessions do |
| The code-volume alert checked `==`, so a burst could step over it | **Fixed [V]:** it now checks `>=` and alerts once an hour |
| A suspended or banned member's open web session counted as a member's for showing phone numbers | **Fixed [V]:** such a viewer is treated as a guest, so the bot check and guest limit apply |
| A huge price caused a server error | **Fixed [V]:** too large to hold means "price unreadable" |
| Saved ads, recently viewed, saved searches and report pages were not in the edge's "never keep" list | **Fixed [V]** |
| A moderator can suspend with no end date ("while we check") | **Accepted [A]:** it is designed, reversible, audited and needs a reason |
| Turnstile is a third-party script on sign-in and on showing a number | **Accepted [A]:** Cloudflare already ends TLS; it has no SRI |

## Still open

| What | Why it waits | When |
|---|---|---|
| Database grants for the audit log: remove UPDATE and DELETE on `audit_logs` from the application user, give partition upkeep its own user, set `DB_AUDIT_CONNECTION` (M8) | Needs the production database | Hosting set-up (K-1-04) |
| `TRUSTED_PROXIES` with Cloudflare's ranges and the website's server (M3) | Needs the hosting layout | Hosting set-up (K-1-04) |
| `LIMITS_WEBSITE_KEY` on the API and the same value as `API_WEBSITE_KEY` on the website (M11) | A secret of the servers | Hosting set-up (K-1-04) |
| Enforce the full content security policy (M10) | Needs staging to show nothing it would block: photos from storage, the chat's live connection | After a week of staging with no reports |
| A way for staff to take words out of the search suggestions | Searches through the website count as one searcher a day, so words found on 3 different days are offered | Before launch [A] |
| A guest's reveal is remembered by address only, for 24 hours | People sharing an address see the same ad's number without a check | Low; review with the load test |

**Closed since, 10 Dec 2026** [V] (each with tests; `composer check` passes):

- **Removing a number or the email address.** A member removes one of their numbers (`POST /me/phones/remove`) or their email address (`DELETE /me/email`, which also takes off the Google link) after a fresh code; they always keep one way to sign in (`last_sign_in`, 409). Staff release a number from a member's page (`users.sessions_reset`, with a reason), even the last one [A]. Each is audited, the member is told on their other numbers and their email, and the number leaves the contact numbers of their ads and drafts.
- **A revoked website session on public routes.** `member-session-optional` signs such a session out and treats the request as a guest's (an ad view, showing a number).
- **Search suggestions count searchers (partly).** A search is offered once 3 different searchers found ads with it in 30 days (`found_by`), not after repeated searches from one address. Searches through the website reach the API from its cache, the same for everyone, so the API cannot tell the website's visitors apart: the website counts as one searcher a day, and words searched only on the website are offered after they found ads on 3 different days [A]. Someone could still push words in by searching through the website on 3 different days: what is left is a way for staff to take words out of the suggestions (there is none yet).
- **Backup dumps** are written in their own folder under the application's private storage (`BACKUP_WORK_DIR`), not the system temp folder.
- **"Not allowed" tests:** `tests/Feature/Platform/NotAllowedTest.php` checks another member's ads (resume, renew, the page, an appeal) and conversations (read, unblock) answer 404, and that every back-office screen answers 403 to a staff member without a role.

## Checked and found sound

Each area's reviewer also listed what holds:

- **Codes:** random six-digit codes, stored as keyed hashes and compared in constant time, used once, separate per purpose.
- **Sessions:** renewed at every sign-in; the staff session is separate, host-only and `SameSite=Strict`.
- **Access:** every member route looks a record up by its public id and the signed-in member. Every staff route checks a named permission.
- **Ads:** staff have no way to edit an ad's text. Every ad status change goes through `ListingStateMachine`.
- **Queries:** no SQL built from input. Sort fields and JSON paths come from allow-lists. Search words are quoted.
- **Photos:** re-encoded without metadata; the type is read from the file itself. Photo links are signed.
- **Front ends:** no raw HTML from users. Every redirect stays on the site. The service worker serves our own pages only.

The reviewers' full notes are not kept in the repository; this page is the record.
