# 09 — User journeys and UX architecture

Version 1.0, 25 Nov 2026. This is a design specification in words. No screens have been drawn or tested with users yet; every layout here is a proposal **[R]** to be tested in roadmap Phase 0 with paper or clickable prototypes in all three languages.

Evidence used: the ikman ad page and listing page as read [V] (`03-ikman-deep-analysis.md`), international practice (`_research-notes/C`), user complaints (`04-competitor-weaknesses-and-solutions.md`).

## 1. Design principles

| Principle | What it means in practice | Why |
|---|---|---|
| One hand, one thumb | Main actions in the lower half of the screen; bottom navigation; large touch targets | Most users are on phones (`01` §2) |
| Say the cost and the consequence first | "Free · runs until 24 Jan" before the form; "Shown at the top of Cars in Colombo for 7 days" before payment | The most repeated seller complaint [C] |
| Facts, not reassurance | "Phone verified · Member since 2026 · 4 live ads", never "Trusted seller" | Verification alone does not stop fraud [V] (Singapore) |
| Safety where the risk is | Warnings in the chat and beside the contact buttons, not on a separate page | Scams complete in conversation [O] |
| Three languages as equals | Language switch always visible; layouts sized for the longest of the three; Sinhala and Tamil line-height larger than English | Sinhala and Tamil glyphs are taller and words longer |
| Light | No carousels of banners, no third-party ads, images sized for the screen | App lag and ad clutter were complained about [C] |
| Nothing hidden behind sign-in that need not be | Browse, search and read ads as a guest; sign in at the moment of posting, chatting or saving | Lower friction; standard practice |

## 2. Brand and design system

The brand is ours, not a variation on ikman's yellow-and-green.

| Element | Proposal [R] | Reason |
|---|---|---|
| Name | **Marketeka** (මාකටේකා — "instant") — to be confirmed by the owner and checked for trademark and domain | The project folder's working name |
| Tone of voice | Plain, direct, respectful. Short sentences. No slang, no exclamation marks | Works when translated into three languages |
| Primary colour | Deep teal (for example `#0F766E`) on white | Distinct from ikman's yellow and green and from Facebook's blue; passes contrast for text on white |
| Accent | Warm amber for paid labels only ("Top ad", "Urgent") | Paid placements must be recognisable at a glance (BR8) |
| Semantic colours | Green = verified fact, amber = caution, red = danger or removal, grey = neutral | Used consistently in badges and warnings; never colour alone — always an icon and words |
| Type | The phone's own fonts (Android ships Noto Sans Sinhala and Tamil). One exception (D22, 9 Dec 2026): English headings in Plus Jakarta Sans ExtraBold, one 12 KB file, never downloaded on Sinhala or Tamil pages | The ad-page prototype (27 Nov 2026) measured Noto web fonts at 212–339 KB per page, and LCP got worse (`spikes/ad-page/RESULTS.md`). Rendering on real phones still to be checked |
| Sizes | Body 16 px minimum (17 px for Sinhala and Tamil); line-height 1.5 (1.7 for Sinhala and Tamil) | Legibility on small screens |
| Shape | 12 px radius cards, 1 px borders, almost no shadow | Cheap to render; calm |
| Icons | One outline icon set, always with a text label in navigation | Icons alone are ambiguous across languages |
| Motion | Under 200 ms, only to show cause and effect; respects "reduce motion" | Performance and accessibility |
| Themes | Light and dark from design tokens | Phones at night; riyasewana added dark mode [V] |
| Components | Button, input, select, chip, card, badge, banner, sheet (bottom drawer), dialog, tabs, stepper, toast, skeleton, empty state | Built once, used on every screen and by the generated forms |

Accessibility baseline: WCAG 2.2 AA; visible focus; every form field has a label; errors say what to do; all three languages announced correctly (`lang` attribute per block of user text). **As built (K-4-26):** tests check the tokens' contrast in both themes and audit the main screens' markup (alt text, names, labels, ids, ARIA references, tab order); form fields' edges were made 3:1, and focus is kept clear of the phone's bottom bar and the message box. Testing with TalkBack and VoiceOver in the three languages is still to do before launch.

**As built (K-1-09, 27 Nov 2026).**
- The tokens are in `apps/web/src/app/globals.css` and the components in `apps/web/src/components/ui`, shown together at `/en/design` under `next dev`.
- Sinhala and Tamil pages scale as a whole to 17 px, with taller lines for every text size.
- The "dialog" is the sheet with `placement="center"`. Tabs are not built yet.
- The logo and final colours wait for the brand kit (K-0-15). The tokens are the proposals above **[A]**.

**As built (design pass, 8 Dec 2026).** A pass over the public pages by Claude, within the rules above; every choice is **[A]** until the brand kit (K-0-15) and a designer (K-0-07) review it.
- Tokens: a hairline shadow for cards and fields (`shadow-card`), a softer one for what floats (`shadow-raised`, `shadow-overlay`), still "almost no shadow"; a deep teal ink (`ink`, `on-ink`, `on-ink-muted`) for the site's foot. Their contrast is tested with the others. Headings in English letters are set 1.5 % tighter; Sinhala and Tamil keep their spacing.
- Shell: the top bar shows the mark (the app icon's shape, drawn inline) beside the name, and sticks to the top from tablets up (on a phone it scrolls away). The places move to the top bar only from 64 rem: tablets keep the bottom bar, because between 48 and 64 rem the top bar had no room for the places' words in Sinhala and Tamil (it overflowed the screen). The language switch is a segmented control. The bottom bar marks the current place with a bar as well as colour, and Post is a raised round button. The foot is dark, with the tagline and the links in columns.
- Home (reworked with the owner, 8 Dec 2026): a warm band edge to edge under the top bar (D23, D24): pale yellow fading through very light cream to almost white, with light stripes and, on wide screens, coloured confetti; a line above the title, the tagline (Plus Jakarta Sans ExtraBold in English, D22; smaller in Sinhala and Tamil, which run longer), a large white search pill with a round Search button, then "Browse all ads" and "Post an ad free"; category icons float in bubbles either side on wide screens. The top bar wears the band's colour until the page scrolls, then turns white with a soft shadow; then every open category as a very light grey card, its colour icon rising out of the card's top edge, its name in capitals, its ad count and a round arrow; then the new ads; then the safety panel. Compact on purpose: on a laptop screen (about 1536 by 710) the header, the hero, "continue" and both rows of categories are all in the first screen. The categories' heading is read out but not shown. Phones show six categories and "More categories"; a wide screen shows all, six to a row. The page is 6xl (72 rem) wide instead of 5xl.
- Category icons are data: an icon set of flat colour drawings (`data/catalogue/src/icons`, original artwork, checked by `build.py`), loaded into `category_icons` and served by `GET /api/v1/category-icons` as lists of shapes. Each category names its icon by key (`icon` on `/categories` and on search's `categories`); staff choose it in the back office (the category's page, a grid of the drawings), never draw or upload one, and the change is audited. The website draws the shapes on the server (`CategoryIcon`), one by one and never as markup, so they weigh nothing on a page's JavaScript and cannot run or load anything; an unknown key draws the set's price tag.
- Fields (owner's choice): 44 px tall at the body's size, the 3:1 edge kept, and when focused a teal edge with a soft halo drawn on the field itself (it never seems to grow); the home page's search pill shows focus with a thin light teal line inside its edge.
- Colours (D24, 9 Dec 2026): the teal gave way to a palette taken from a design the owner chose: deep navy (#111032) for buttons, links, the mark and the foot; cream (`surface`) and pale yellow (`panel`) panels; the category cards all on the one soft `surface` colour (owner's choice, after trying a different tint per card); every pair tested for contrast in both themes. The pale yellow panel sits behind an ad's photos (on phones the title's white card rests on its foot) and the ad cards' "No photos". Never to mean something: a status keeps its own colours and words.
- Cards: elevated on hover (lift and shadow, 150 ms), photo count on a dark chip over the photo, the place with a pin, badges at the foot so cards in a row line up.
- Results: the filters in a panel; the count as the toolbar's heading; Previous and Next as buttons.
- Ad page, wide screens: two columns. The photos and the details on the left; the title and price, and under them the ways to reach the seller (staying in view), on the right. The reading order is unchanged: on phones the contact bar still comes last, after the safety advice. Key facts are tiles with the field's name over its value.

## 3. Sitemap

```
/                                   Home
/{lang}/ads                         All ads (search results)
/{lang}/ads/{location}              Ads in a place
/{lang}/ads/{location}/{category}   Category in a place  (+ /{brand}/{model} where the category has them)
/{lang}/ad/{slug}-{id}              Ad page
/{lang}/seller/{id}                 Private seller profile (built: K-2-13; its report page /seller/{id}/report)
/{lang}/shop/{slug}                 Business shop page (R2)
/{lang}/post                        Posting wizard
/{lang}/search/saved                Saved searches (built: K-4-12)
/{lang}/favourites                  Saved ads (built: K-4-11)
/{lang}/recent                      Recently viewed (built: K-4-15)
/{lang}/messages  /messages/{id}    Inbox, conversation
/{lang}/notifications
/{lang}/account                     My ads · profile · verification · privacy · sessions
/{lang}/business                    Business dashboard (R2): ads · leads · team · analytics · billing
/{lang}/pricing                     Price list (public from MVP; built: K-2-23)
/{lang}/safety                      Safety centre, per category (built: K-4-10; a page per topic, /safety/{key})
/{lang}/rules                       Posting rules with rule codes · prohibited items
/{lang}/help                        Help and contact (built: K-4-21; a page per topic, /help/{key})
/{lang}/about · /terms · /privacy   (about built: K-4-21)
/staff                              Back office (separate sign-in)
```

`{lang}` is `en`, `si` or `ta`. Sub-paths are identical across languages so the language switch keeps the user on the same page.

## 4. Navigation

**Phone (bottom bar, five items):** Home · Search · **Post** (centre, emphasised) · Messages (unread count) · Account.

**Top bar on phone:** logo · location chip ("Colombo ▾") · language switch (සිං / த / EN) · notifications bell.

*As built (9 Dec 2026):* below 640 px the language switch is one button showing the current language (🌐 த), which opens the three, each in its own name. The three side by side did not fit a 360 px screen beside the name in Tamil. From 640 px: සිං / த / EN side by side. The location chip is not built; the place is chosen on the results page.

**Desktop:** logo · search box with category and location · language · Messages · Notifications · Account · **Post your ad** button.

Search is one tap away from every screen. The post button is always visible.

## 5. Wireframe descriptions

Boxes are schematic. Widths are a 360 px phone unless stated.

### 5.1 Home

```
┌──────────────────────────────────┐
│ Marketeka     Colombo ▾  සිං த EN 🔔│
├──────────────────────────────────┤
│ 🔍 What are you looking for?      │
├──────────────────────────────────┤
│ [Vehicles][Property][Mobiles]    │  ← category chips, two rows,
│ [Electronics][Home][More ▾]      │    counts under each
├──────────────────────────────────┤
│ Continue: "Toyota Axio, Kandy"   │  ← saved search / recent, if any
├──────────────────────────────────┤
│ New near you            See all >│
│ ┌────────┐ ┌────────┐            │
│ │ photo  │ │ photo  │   …        │  ← ad cards, 2 columns
│ └────────┘ └────────┘            │
├──────────────────────────────────┤
│ Stay safe: 3 things to check  >  │  ← one line, rotates by category
├──────────────────────────────────┤
│ Home  Search  (+Post)  Msgs  Me  │
└──────────────────────────────────┘
```

Sections in order: search, categories, continue where you left off, new ads near the chosen location, one safety line, footer (pricing, rules, safety, help, language). No banner carousel. Paid "Featured" ads (R2) appear in one labelled row.

### 5.2 Search results / category browsing

```
┌──────────────────────────────────┐
│ ← 🔍 toyota axio            ✕    │
│ Cars · Colombo ▾     1,284 ads   │
│ [Filters (3)] [Sort: Newest ▾] [♡ Save search] │
│ chips: 2015–2019 ✕  Hybrid ✕  Registered owner ✕ │
├──────────────────────────────────┤
│ ── Top ads (paid) ──             │  ← R2, max 2, labelled
│ ┌──────┬───────────────────────┐ │
│ │photo │ Toyota Axio 2017      │ │
│ │ 8📷  │ Rs. 9,450,000         │ │
│ │      │ 2017 · 62,000 km · Hybrid │
│ │      │ Colombo 5 · 2 h · ✔ Phone │
│ └──────┴───────────────────────┘ │
│ … more cards, infinite scroll with a "page" marker every 25 │
└──────────────────────────────────┘
```

- **Filters** open as a full-height sheet generated from the category: selects as chips or lists with counts, ranges as two number boxes with sensible steps, toggles for booleans. "Show 214 ads" button fixed at the bottom shows the live count.
- **Zero results**: says which filter to relax and offers "Save this search and tell me when one appears".
- **Spelling**: "Showing results for *toyota*" with the original offered.
- **Desktop**: filters in a left column, three cards per row.

### 5.3 Ad card

Contents, in reading order: main photo with photo count; title (two lines at most); price, bold; up to three key attributes from the category (`show_on_card`); place and age; small fact badges (✔ Phone verified, 🏬 Business, ✔ ID verified in R2). Paid label when applicable. A heart to save. Seller kind shown as "Trader" where it applies.

**As built (K-4-09):** "Phone verified" and "Trader" are the card's fact badges; ID verified waits for R2.

### 5.4 Ad page

```
┌──────────────────────────────────┐
│ ← Share  ♡                       │
│ [   photo gallery, swipe  1/8  ] │
├──────────────────────────────────┤
│ Toyota Axio G Grade 2017         │
│ Rs. 9,450,000   · Negotiable     │
│ Colombo 5 · posted 2 hours ago   │
├──────────────────────────────────┤
│ Key facts                        │
│ Year 2017 │ 62,000 km │ Hybrid   │
│ Automatic │ 1500 cc   │ Registered owner: Yes │
│ … all attributes ▾               │
├──────────────────────────────────┤
│ Description (seller's own words) │
│ [Translate] (R3)                 │
├──────────────────────────────────┤
│ Seller                           │
│ Chathura P.   Private seller     │
│ ✔ Phone verified  · Member since Mar 2026 │
│ 2 live ads · usually replies within 1 hour │
│ ★ 4.6 (12 reviews) (R2)   View profile >  │
├──────────────────────────────────┤
│ ⚠ Before you pay: see the vehicle and the  │
│   registration book. Never pay an advance. │
│   Transfer checklist >                     │
├──────────────────────────────────┤
│ Similar ads …                    │
│ Report this ad                   │
├──────────────────────────────────┤
│ [ Chat ]  [ Call ]  [ WhatsApp ] │  ← fixed bar; only what the seller offers
└──────────────────────────────────┘
```

- "Call" reveals the number after one tap (bot check for guests) and logs the reveal.
- The safety box text comes from the category's safety notice and changes by category.
- For the owner the same page shows a status strip (Live · 41 days left · 312 views · 9 contacts) and Edit / Pause / Mark sold / Boost (R2).
- **As built (K-2-12):**
  - The page as drawn, except similar ads and reviews. "Report this ad" (K-4-08) sits under the safety box and opens its own page: a reason worded for an ad, the member's own words when needed, then a thank-you with a reference.
  - The gallery swipes with CSS scroll snapping, no script.
  - The contact bar shows only what the seller offers. "Call" shows the number on a tap and "WhatsApp" gives its link (K-4-03), which opens WhatsApp with a message naming the ad in the buyer's language; one line beside it says that Marketeka cannot warn them on WhatsApp (K-4-04). "Chat" opens a short message box and starts the conversation (K-4-01).
  - A guest sees the bot check only when the API asks for it; a member never does.
  - "View profile >" opens the seller's profile (K-2-13): their name and kind, the same trust facts, "Report this member", and their live ads, 24 a page.
  - The owner's strip shows the status and days left; views, contacts and the Edit, Pause and Mark sold buttons follow (K-4-16, K-2-14). As built, the figures are on My ads and the ad's status page, not on the ad page: it is the same for everyone (K-3-18) [A].
- Ad id and "posted" date are always visible for reference in reports.

### 5.5 Posting wizard

Five short steps with a progress bar. Every step saves.

```
Step 1  What are you posting?
        [🔍 type: "axio" → suggests Vehicles › Cars › Toyota › Axio]
        or pick: Vehicles > Cars
        ┌────────────────────────────────────────┐
        │ ✔ Free.  Runs 60 days, until 24 Jan.   │
        │ No limit on free ads at launch.        │
        │ Optional boosts are priced here >      │
        └────────────────────────────────────────┘
Step 2  Photos   [+ camera] [+ gallery]   drag to reorder · first is the cover
        tips: "Front, back, both sides, dashboard, engine"
        (R3: "Fill in the details from my photos")
Step 3  Details  ← generated from the category
        Brand ▾  Model ▾  Year  Mileage  Fuel  Transmission …
        Title (suggested from the fields; editable)
        Description
        Price  [ ] Negotiable
Step 4  Where and how to contact you
        District ▾  City ▾
        Contact: [✔ Chat] [✔ 077 123 4567 ✔ verified] [ ] WhatsApp  [+ add number → OTP]
Step 5  Check and post
        Preview exactly as buyers will see it
        "We review new ads. Today's usual time: about 20 minutes."
        [ Post ad ]
```

- The title is drafted from structured fields ("Toyota Axio 2017") so the seller edits instead of inventing.
- Errors appear beside the field in the user's language, at the moment of leaving the field.
- After posting: a status page with a timeline (Submitted → In review → Live), and a notification when it changes.
- If returned: the rule code, one sentence, the field highlighted, and "Fix and resubmit".
- **As built (K-2-02, 27 Nov 2026):** step 1, and the start of the draft.
  - The search suggests from category names and from brands and models ("axio" → Cars, Toyota Axio); a model is offered once, in its first category.
  - The box shows "Free. Runs 60 days, until 26 Jan 2027", the review mode, and the limit when one is set.
  - Drafts are listed to continue on any device. Steps 2 to 5 follow (K-2-05 to K-2-08).
- **As built (K-2-06, K-2-07):**
  - Step 3: the generated form, checked as the seller types; the title drafted from the fields; the price read as typed, with "That is Rs. 4,850,000" under it; unusual prices confirmed.
  - Step 4: district and town; chat always on; the seller's verified numbers, with "Add another number" by a code; WhatsApp.
  - The draft page lists the steps with what is done.
- **As built (K-2-05):**
  - Step 2: "Take a photo" and "Choose photos". Each photo is reduced on the phone before upload.
  - On a weak signal: "2 of 6 uploaded — continuing", tries again on its own, and a "Try again" button if a photo still fails.
  - "Move earlier" and "Move later" buttons in place of dragging. The first ready photo is marked "Cover".
  - The tips are general ("daylight, the whole item, then the details"): tips per category ("front, back, dashboard") would be catalogue data, not yet in the packs.
- **As built (K-2-08):**
  - Step 5 previews the ad and says "free, runs 60 days, until …" and "the usual time now: about N minutes". The time is measured over the last week, with a setting until there is enough data.
  - After posting, the status page shows Sent → In review → Live, or Returned with the rule code and the reason.
  - "Fix and resubmit" and the notice when the status changes come later (K-2-14; Notifications).

### 5.6 Messages

```
Inbox:   [All] [Buying] [Selling] [Unread]
         ┌ photo │ Toyota Axio 2017 · Chathura     2m ┐
         │       │ "Is it still available?"        ●  │

Conversation:
┌──────────────────────────────────┐
│ ← Chathura · Private seller      │
│ ✔ Phone verified · Member since Mar 2026 · ⋮ (Block · Report) │
│ [ad thumbnail] Toyota Axio 2017 — Rs. 9,450,000  > │
├──────────────────────────────────┤
│ ℹ Keep the conversation here. We never send links │
│   and never ask for codes.                        │
│                    Is it still available?  ✓✓     │
│ Yes. You can see it this weekend.                 │
│ ⚠ You mentioned an advance. Do not pay before you │
│   have seen the item.  [Why?]                     │
├──────────────────────────────────┤
│ [Quick: Still available? · Last price? · Where?] (R2) │
│ [ message…                         ] [send]       │
└──────────────────────────────────┘
```

- A new account shows an amber "New member" label to the other side.
- The header's trust facts are the ad page's (K-4-09, one component): "Phone verified", member since and, for the seller, "Usually replies within an hour · answers 90% of chats" once there is enough to say and the `reply_facts` flag is on.
- "⋮ More" holds Report and Block (K-4-07). Report opens its own page: a reason, the member's own words when needed, "Also block", then a thank-you with a reference. A block asks first; the one blocked is only told that the member cannot be reached.
- Links are shown as plain text with "Links are not checked — do not enter passwords or card details".
- Under the opening safety line, the advice for the ad's kind, with "More safety advice"; each warning ends with "Why?" to the same page in the safety centre (K-4-10).
- An incoming image (R2) shows above it: "A screenshot of a payment is not proof. Check your bank account."
- Offers (R2) appear as a card with Accept / Decline / Counter.

### 5.7 Notification centre

A single list, newest first, grouped by day; filters All · Ads · Messages · Alerts · Account (as built: "Search alerts" since K-4-12). As built (K-4-13): above the list, "Alerts on this device" turns web push on or off for the device in hand, asking the browser's permission only when pressed; the same switch is on the saved searches page. Each item says what happened and what to do ("Your ad was returned: add the year of manufacture → Fix"). Settings link at the top: channels per type (in-app, push, email, SMS, WhatsApp), and a separate, off-by-default switch for marketing. As built (K-4-14): "Settings" at the top opens `/{lang}/notifications/settings`. Your ads, Messages, Search alerts and Your account each have Email and On your devices; the account's are shown on and fixed, and in-app is always on, so it is not shown as a switch. Quiet hours (22:00 to 07:00, alerts on devices without sound) follow. Then "Offers and news", with WhatsApp, SMS, email and device switches, off until turned on. Account → Messages and privacy links here.

### 5.8 Buyer area (Account)

Tabs: Favourites · Saved searches (with alert switch and last match) · Recently viewed · Reviews I wrote (R2) · Settings.

**As built (K-4-11):** "Saved ads" is linked from the account page beside My ads; the other tabs come with their items (K-4-12, K-4-15). **As built (K-4-15):** "Recently viewed" (`/{lang}/recent`) is linked from the account page, and from the guest's account page too: a guest's list is kept on their device and joins their account when they sign in. **As built (K-4-18):** "Your data and closing your account", under Messages and privacy, opens `/{lang}/account/data`. There the member prepares a copy of their data and downloads it for 7 days, or closes the account: they tick that they understand, confirm with a code to their number, and the page says the day the data is erased. Both downloading and closing ask for that code ("Confirm it is you"), with the warning never to share it beside the field.

### 5.9 Seller dashboard (My ads)

```
My ads     [Live 3] [In review 1] [Returned 1] [Paused] [Sold] [Expired]
┌ photo │ Toyota Axio 2017          Live · 41 days left ┐
│       │ 👁 312  📞 6  💬 3  ♡ 14     [Edit] [⋯]        │
│       │ ▂▃▅▂▁ views, last 7 days                       │
└────────────────────────────────────────────────────────┘
Returned: "R-07 Year of manufacture is missing"  [Fix]
```

Every seller gets views, phone reveals, chats and saves per ad. ikman offers analytics as a membership benefit [V]; giving the basics to everyone is deliberate.

**As built (K-2-14):**
- The tabs as drawn, plus Removed. Each row: the cover, title, price, status and days left, the rule of a return or removal, and the actions it allows now.
- "Change" reopens the posting wizard filled from the ad; "Fix and send again" does the same for a returned ad.
- The figures (views, reveals, chats, saves) come with K-4-16.

**As built (K-4-16):** each ad that has been on the site shows views, numbers shown, WhatsApp opened, chats and saves since posting, each with its icon and word (never an icon alone), and its views on each of the last 7 days as 7 small bars that a screen reader reads as the numbers. The ad's status page shows them too, with a line on what is counted. A view is one visitor a day; the seller's own visits and robots are not counted.

### 5.10 Business dashboard (R2)

Left navigation (desktop) or tabs (phone): Overview · Ads · Leads · Team · Shop page · Analytics · Billing.

- **Overview**: live ads, leads today, unanswered leads (red if over an hour), response time, plan and renewal date.
- **Ads**: table with search, filters (status, category, staff member), bulk actions (renew, pause, mark sold, edit price), CSV import with a preview and row-by-row errors.
  - *As built (K-5-05):* a list rather than a table, so it fits a phone [A]: status chips with counts, a small form for category, whose ads and words in the title, a box to choose each ad, and one bar whose buttons say how many chosen ads each applies to (pause, put back on the site, mark sold after a question, renew free, change prices in a sheet). The owner and managers see the whole team's ads, an agent their own. CSV import is K-5-06.
  - *As built (K-5-06):* the CSV import is its own page, Account → Business → Stock file [A]: choose the category and kind of ad (its columns listed, with a template to download), upload a CSV or Excel file, see every row right or with what to fix, then "Make n drafts". Each draft opens at its photo step; the member posts it as usual.
- **Leads**: one inbox for chats, phone reveals and WhatsApp clicks, each tied to an ad; status (new, contacted, closed); assign to a team member.
- **Analytics**: by ad and by period; which ads get views but no contacts; boost results with before/after.
- **Billing**: plan, invoices, payment history, what each charge bought.

### 5.11 Back office (staff)

**Moderation queue**

```
Queues: [High risk 12] [New sellers 31] [Reports 7] [Appeals 2] [Sample of auto-approved]
┌──────────────────────────────┬──────────────────────────────┐
│ Ad as the buyer will see it  │ Seller: member since, verified│
│ photos · fields · text       │ past ads: 14 live, 1 removed  │
│ Risk signals:                │ reports against: 0            │
│  • price 55% below median    │ same phone on other accounts: no │
│  • account 2 hours old       │ device seen before: no (R2)   │
├──────────────────────────────┴──────────────────────────────┤
│ [A Approve] [R Return ▾ rule] [X Remove ▾ rule] [S Suspend seller] │
└──────────────────────────────────────────────────────────────┘
```

Keyboard shortcuts for every decision; a rule must be chosen to return or remove; no edit controls on the ad itself.

**As built (K-2-19, K-2-20 first part):**
- One queue, the longest waiting first. The queues by risk follow the risk rules (K-2-17).
- The ad as buyers see it; the seller's member-since, ads by status and earlier decisions; the ad's history.
- Approve, Return (with a rule the seller can fix), Remove. Keys A, R, X and N.
- Each decision dialog shows what the seller will read: the rule's title, why, and how to fix it. The note is the moderator's one sentence.
- Not yet: risk signals, reports against the seller, other accounts on the same phone, and Suspend seller (account actions).

**Reports, as built (K-4-08):** one row for each conversation or ad reported and the member it is about, the severe reasons first. A report shows the conversation as written (the reported member's messages marked) or the ad, every report on it, and the member reported with their strikes and the reports against them. Decide: No rule broken, Action taken (with the rule), or Remove the ad (with a rule and a sentence for the seller). Opening a report is audited.

**Other staff screens:** users (search by phone, email, id; history; sessions; warnings, suspensions); reports; categories and attributes editor with a live preview of the generated form; locations and aliases; search synonyms; safety notices; pages; (R2) plans, prices, promo codes, payments, refunds.

**Administrator dashboard:** today's new ads, review time, queue sizes, reports, sign-ups, OTP send success rate, search zero-result rate, error rate, queue lag. **As built (K-4-22):** Overview → Marketplace health, for administrators: these figures (but error rate and queue lag, which come from monitoring), with appeals, contacts and the share of ads that got a response, over the last 24 hours, 7 days or 30 days, each beside the period before and against 08 §2's targets.

**Super administrator:** staff accounts and roles, feature flags, system settings, audit log viewer, data requests (export, delete), legal holds. **As built (K-4-18):** People → Data requests lists every request, open ones first by due date, the overdue marked. A request that came by email or letter is entered by the member's id with how it came; a copy can be downloaded to hand over, with a reason. Each step is in the audit log. **As built (K-4-20):** People → Legal requests lists requests from the police, a court or another authority, open ones first by due date. A request is entered as it came, naming members, ads and conversations by id, and holds them from the start. On its page the super administrator takes a named ad down under L01, prepares a copy of a named member's data for the authority (the member is not told), changes or ends the hold with a reason, and answers or refuses the request. The takedown log lists every ad taken down this way.

### 5.12 Plans and payment (R2)

```
Boost this ad
( ) Bump to the top now ............ Rs. —     once
(•) Top ad in Cars · Colombo ....... Rs. —     7 days  (25–31 Jan)
( ) Urgent label ................... Rs. —     7 days
    Preview: where your ad will appear  [image]
    Total  Rs. —    incl. taxes where applicable
[ Pay with card ]  [ Pay by LANKAQR ]
After payment: receipt · "Running now" · results page
```

Prices are shown as "Rs. —" because they are not yet decided (`13-business-model-and-monetization.md`). The page always shows dates, placement and the total before the pay button, and nothing is pre-selected.

## 6. Key journeys with their failure paths

| Journey | Happy path | What can go wrong | What the user sees |
|---|---|---|---|
| Sign in by OTP | Number → code → in | WhatsApp not delivered | After 30 s: "Send by SMS instead"; after three tries a 10-minute wait, with the reason |
| Post an ad | Section 5.5 | Upload fails on weak signal | Photos retry on their own; the draft is safe; "2 of 6 uploaded — continuing" |
| | | Over a limit (only once limits are switched on) | "You have 3 live vehicle ads. Mark one as sold, or become a business account (free now)" |
| | | Returned by moderation | Rule code, reason, the field, "Fix and resubmit", link to appeal |
| Contact a seller | Chat or call | Seller does not reply in 24 h | "No reply yet. Similar ads →" |
| Saved search | Save → alert | Too many matches | One digest a day, not one message per ad |
| Report | Choose reason → send | — | Acknowledgement at once; outcome within the stated time |
| Delete account | Confirm by OTP | Has live ads or open paid boosts | Explains what will be removed and what is kept by law, then asks again |

## 7. What must be tested with users before build

1. The posting wizard with five people in each language, on their own phones.
2. Whether the chat warnings are noticed and understood, and which wording works in Sinhala and Tamil.
3. Whether "Phone verified · Member since" changes who buyers choose to contact.
4. Filter sheet usability for cars and for rentals.
5. Sinhala and Tamil text fit in every button and card at 360 px.
