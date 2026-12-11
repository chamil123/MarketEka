# System architecture — high-level view

Version 1.1, 25 Nov 2026 (revised after the owner's decisions in `18-open-questions-and-decisions.md` §0). This is the short version of `10-technical-architecture.md`, written for people who are not engineers. No code exists yet; this describes what is recommended.

## In one paragraph

Marketeka has **one backend application** (a "modular monolith") built with Laravel, a public website built with Next.js that talks to it, and a staff back office built with Laravel and React. It keeps its data in a MySQL database, uses a small search engine (Meilisearch) to make ads findable in three languages, stores photos in Cloudflare's storage, and sits behind Cloudflare's network, which has a data centre in Colombo. It is hosted on a few rented servers in Singapore or Bangalore for roughly USD 150–450 a month at launch [A, from verified unit prices].

## The parts

```mermaid
flowchart TB
    U[People on phones and computers] --> CF[Cloudflare<br/>speeds pages up · blocks attacks and bots]
    CF --> WEB[Public website<br/>Next.js]
    WEB --> APP[The Marketeka backend<br/>Laravel: API and staff back office]
    CF --> APP
    APP --> DB[(Database<br/>MySQL — the single source of truth)]
    APP --> SE[(Search<br/>Meilisearch)]
    APP --> CA[(Fast memory store<br/>cache · queues · sessions)]
    APP --> ST[(Photo storage<br/>Cloudflare R2)]
    APP --> BG[Background workers<br/>photos · indexing · alerts]
    APP -.-> EXT[Outside services<br/>SMS · WhatsApp · email · payment gateway · AI]
```

| Part | What it does | Why this choice |
|---|---|---|
| Laravel application | All the logic: accounts, ads, chat, moderation, billing | It includes most of what a marketplace needs, so a small team builds less |
| Next.js website (React, rendered on the server) | What people see | The owner's choice. Search engines can read the pages; the same skills later build the phone apps |
| Back office (Laravel + Inertia + React) | What staff use | The owner's choice: one UI technology everywhere |
| MySQL | Every account, ad, message and payment | The owner's choice and experience; the same managed price as PostgreSQL [V]. Text matching is left to the search engine |
| Meilisearch | Finding ads, with spelling tolerance and filters | Simple to run and free to use; to be confirmed by a test on Sinhala and Tamil text |
| Cloudflare R2 + imgproxy | Storing and resizing photos | No charge for downloads, which is the main long-term cost of a photo-heavy site |
| Cloudflare | Delivery and protection | A Colombo data centre [V]; free bot protection |
| Background workers | Slow jobs done out of sight | Pages stay fast |

## Inside the application

The application is divided into modules that each own their data and talk to each other through defined doors. This keeps the code orderly and lets a module be moved out later if it ever needs its own servers.

```mermaid
flowchart LR
    ID[Identity] --- CAT[Catalogue<br/>categories · places]
    CAT --- LST[Listings]
    LST --- SRCH[Search]
    LST --- MSG[Messaging]
    LST --- TRUST[Trust and moderation]
    LST --- BIZ[Business tools]
    BIZ --- BILL[Billing]
    LST --- AI[AI assistance]
    NOTIF[Notifications] --- ID
    ADMIN[Back office] --- TRUST
```

## Why not microservices

Microservices split a system into many separately deployed programs. They help very large organisations with many teams. For two or three developers they add failure points, cost and delay, and solve no problem this product has. The modular design keeps that door open without paying for it now.

## How the three hardest things work

**1. Any category, without new code.** Categories and their fields are records in the database. The posting form, the filters and the ad page are drawn from those records. Staff can add "Electric scooters" with a "Battery range" field themselves.

**2. Search in Sinhala, Tamil, English and romanised spelling.** No search product does this well out of the box [V]. Each ad is stored for search with a cleaned-up version of its text and a romanised version; a dictionary maintained by staff links spellings such as "wahana", "vahana" and "වාහන".

**3. Trust.** Checks run at four moments: when someone signs up, when an ad is posted, when a moderator reviews it, and inside the chat. Staff can approve or return an ad but cannot change its words or phone numbers. Every staff action is recorded.

## What happens when a seller posts an ad

```mermaid
sequenceDiagram
    participant S as Seller
    participant A as Application
    participant W as Background workers
    participant M as Moderator
    S->>A: Photos and details
    A->>W: Clean photos (remove location data), check for duplicates and risk
    alt low risk, trusted seller
        W->>A: Publish
    else needs a person
        W->>M: Add to the review queue
        M->>A: Approve, or return with a reason
    end
    A->>W: Add to search · notify people with matching saved searches
    A-->>S: "Your ad is live" or "Please fix: …"
```

## Growth path

| When | Change |
|---|---|
| Launch | Two application servers, one database, one search server |
| More visitors | Add application servers (minutes of work) |
| Much more data | A second, read-only database copy; larger search server |
| Phone apps (R3) | Built on the same interface the website already uses |
| Another country | A new "market" record with its own places, currency and payment provider; same application |

## What it costs to run at launch [A]

| Item | Per month |
|---|---|
| Servers, database, cache, search | About USD 150 (lean) to USD 450 (with headroom) |
| Photo storage | A few dollars |
| Sign-in codes | About USD 0.002 each by WhatsApp [O]; LKR 0.60–1.10 each by SMS [V] |
| Error and uptime monitoring | USD 0–29 |
| AI (from R3) | About USD 0.74 per 1,000 ads drafted, on the cheapest models |

These are estimates built from published prices on 25 Nov 2026. Staff, legal advice, marketing and taxes are not included.

## Decisions still open

1. Hosting region: Singapore or Bangalore, by a speed test from Sri Lankan networks.
2. Search engine: Meilisearch unless the language test favours Typesense.
3. How hosting abroad is made lawful under the data protection act from 1 Jan 2027. The owner has decided not to engage a lawyer for now, so this stays unverified.

All three are tracked in `18-open-questions-and-decisions.md`.
