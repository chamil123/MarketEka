# Moderation procedure v1 (draft)

For moderators and support staff, and the owner who trains them. It covers what to do with an ad or a report. The rule codes, their texts in three languages and the strike rules are in `out/policy.json` and `Marketeka-policy-v1-review.xlsx`. Every figure marked [R] or [A] is a proposal to confirm once the team exists (D4).

## 1. Five things you always do and never do

1. **Never change a seller's ad.** You approve it, return it with a reason, or remove it with a reason (BR6). The console has no edit controls for that reason.
2. **Every return or removal names one rule code** (BR7). If no code fits, use P99 and say why in the internal note; tell the owner, so a code can be added.
3. **Write for the seller.** The seller sees the code's title, reason and fix in their own language. Your note adds one sentence saying exactly what to change, such as "Photo 3 shows a phone number", and the field you mark is highlighted for them. Where a ready note fits, use it (the console offers them with the rule, K-L-04): the seller then reads it in their own language, Sinhala, Tamil or English, whatever language you read. Change it if it does not say exactly what is wrong.
4. **Never ask anyone for a code, password or payment**, and never contact a user about sales (BR10, BR11). Users are told that Marketeka never does this, so any such message is a scam.
5. **Severe decisions and appeals always involve a second person.**

## 2. Queues, in order

| Queue | What is in it | Target |
|---|---|---|
| Reports, severe | Reports of weapons, drugs, child abuse, threats, scams in progress | Look at once in staffed hours |
| High risk | Ads held by risk rules or screening terms | Median under 30 minutes (08 O4) |
| New sellers | First ads from new accounts in depth categories | Median under 30 minutes |
| Appeals | One per decision, decided by a different person | 2 working days [R] |
| Other reports | Wrong category, duplicates, rude messages | 1 working day [R] |
| Sample of auto-approved | 5% of ads published without review, checked after the fact [A] | Daily |

In the back office (K-4-08) both kinds of report are one list, the severe first, then the longest waiting. A report about a conversation shows the conversation as written; opening it is recorded.

A screening term only **holds** an ad. Read the ad before deciding: "bullet" can be a Royal Enfield, "tablets" can be a Samsung tablet, and "6 months advance" is a normal rent advance. Each term's known false matches are listed on the *Screening terms* sheet.

## 3. Deciding

| You find | Decision | Example codes |
|---|---|---|
| Something the seller can fix | **Return**: code, the field, one-sentence note. The seller fixes and resubmits without retyping | C01–C10, G01, G02, F02 |
| Something that cannot be published | **Remove**: code and note. The seller can appeal once | P01–P14, P99, D01–D03, F01, F03 |
| A problem with a person, not an ad | **Account action** (below). Every ad from that account goes into the high-risk queue | F04, F05, A01–A04 |
| Nothing wrong | **Approve** | — |

When in doubt between return and remove, **return**. An honest seller fixes it; a scammer rarely comes back.

## 4. Strikes and account actions [R]

| Severity | What happens |
|---|---|
| Minor | No strike |
| Major | One strike, counted for 180 days |
| Severe | Suspend the account at once. A second staff member reviews within one working day. If confirmed: ban, and the phone numbers are kept hashed for 5 years so they cannot rejoin. If not confirmed: lift the suspension, record no strike |

| Strikes in 180 days | What happens |
|---|---|
| 3 | No new ads for 7 days; live ads stay |
| 5 | No new ads for 30 days; live ads paused |
| 6th | Review for a ban |

A02 (under 18) is not a punishment. Close the account and let the retention rules delete its data; do not ban the number.

## 5. Appeals

- One appeal per decision, within 14 days.
- Never decide an appeal on your own decision.
- Look at the ad as it was decided, plus anything the seller added.
- Uphold the decision with the same code and a sentence of explanation, or overturn it: the ad is published and the strike is removed.
- An overturned decision is not a failure. The team watches the overturn rate, with a target under 15% (08 O4), to find rules that are unclear or applied unevenly.

## 6. Evidence and legal requests

- **Do not delete anything** from an account under a severe decision or a legal request. The record is kept under a legal hold (K-4-20).
- Requests from the police, a court or another authority go to the owner. They are handled under the legal request procedure (TRS-12), and an ad removed this way carries L01.
- **Sexual content involving a child:**
  1. Remove it at once under P07 and suspend the account.
  2. Do not download, forward or show it to anyone.
  3. Tell the owner the same day, so it can be reported to the Sri Lanka Police and the National Child Protection Authority. [B: reporting route not verified]
- **A threat to someone's life or safety:** remove it under A01, suspend the account, and tell the owner the same day.

## 7. What gets measured

- Share of returns and removals with a rule code (must be 100%).
- Median time in queue.
- Appeal rate and overturn rate.
- Removals per code.
- How many ads each screening term held, and how many of those were fine. Use this last figure to prune the term list during the closed beta.

These figures feed the health dashboard (ADM-08) and, from R2, a yearly transparency note (14 §5).
