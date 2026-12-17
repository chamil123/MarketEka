# Hosting on Oracle Cloud Always Free: assessment and plan

Written 11 Dec 2026 for the owner, at their request. It assesses whether Marketeka can start on Oracle Cloud's Always Free resources and grow from there without a rebuild. It is an option next to the blueprint's DigitalOcean plan (`10` §16, `18` R11), not a decision. Marks: **[V]** verified on the source named, **[O]** observed in this repository, **[A]** assumption or recommendation, **[NV]** not verified.

## The answer in short

- **Yes, for the closed beta and the first months after launch** [A]. One Ampere A1 server (2 OCPU, 12 GB, free) can run the website, the API, the back office, the queue, the scheduler, live chat, search and the cache. Put the database on Oracle's free managed MySQL (HeatWave Always Free, 50 GB), photos and backups on Cloudflare R2, and Cloudflare in front.
- **Oracle Always Free is no longer 4 OCPU and 24 GB.** Oracle's page now gives every tenancy the first **1,500 OCPU-hours and 9,000 GB-hours of A1 a month** free, which is **2 OCPU and 12 GB** running all month [V, docs.oracle.com]. Older guides say 4/24. InfoQ reports the cut took effect in mid-June 2026 [NV on the date].
- **What it cannot give:** a second server to fail over to, a guaranteed server (Oracle can run out of A1 capacity, and reclaims idle free servers), and enough CPU for heavy days. Two cores are the first limit, not memory.
- **Growing without a rebuild** works if four things are true from day one: everything runs as container images, the database is not on the app server, photos and backups are not on the app server, and every service is found through a setting, not a fixed address. The plan below keeps all four. Then growing is "make the server bigger", then "add a server", then "move search, the database or chat to their own server": each is a settings change and a deploy.
- **Cost:** $0 a month on Oracle at the start [A]; about $30–60 once the server is doubled; about $250–450 for a two-server setup with a paid database; $1,000–2,000 at large scale. Sections 6 and 4 list what else costs money (SMS, WhatsApp, domain, payment fees).

## 1. Does the application fit the free tier?

What the application needs, read from the code [O], and where each piece goes:

| Piece | What it needs | On Always Free |
|---|---|---|
| Website | Next.js 16, Node, server rendering | A container on the A1 server. Node runs on ARM (arm64) [NV, not tried here] |
| API and back office | Laravel 13, PHP 8.4 with `pdo_mysql`, `redis`, `gd` with WebP (photos), mPDF (invoice PDFs) | A container on the A1 server. All are plain PHP or common extensions available for arm64 [NV, not tried here] |
| Database | MySQL 8.4; partitions on `audit_logs` (`audit:partitions`); a second user limited to INSERT and SELECT on `audit_logs` (`DB_AUDIT_CONNECTION`) | **MySQL HeatWave Always Free**: one DB system, 50 GB storage that cannot grow, 50 GB of backups, home region only [V, docs.oracle.com]. Fallback: MySQL in a container on the server |
| Cache and rate limits | Valkey or Redis (`REDIS_CLIENT=phpredis`) | A container on the A1 server |
| Search | Meilisearch v1.58; the site falls back to database search when it cannot reach the engine (tested in `MeilisearchEngineTest`) | A container on the A1 server |
| Live chat | Laravel Reverb (WebSockets), `BROADCAST_CONNECTION=reverb`; without it the chat pages poll instead | A container on the A1 server |
| Background jobs | `queue:work`, and one scheduler (`schedule:work`): nightly backup, retention, reminders, billing jobs, `monitor:check` every 15 minutes | Containers on the A1 server |
| Photos | Uploads re-encoded by the API; stored on the `r2` disk (pre-signed uploads) or the local `media` disk | **Cloudflare R2**, not Oracle Object Storage: Oracle's free 20 GB comes with only 50,000 requests a month [V], which a photo site uses up in days. R2 does not charge for data leaving it [NV] |
| Photo resizing | imgproxy (planned with hosting) | A container on the A1 server, later |
| Backups | `backup:run`: a mysqldump of the whole database, gzipped and encrypted (`BACKUP_KEY`), to `BACKUP_DISK` | A separate, private R2 bucket: a different company from the one holding the database, as `10` §15 asks |
| Email | Alerts (`ALERT_EMAILS`), receipts, account mail, over SMTP | OCI Email Delivery: 3,000 emails a month free [V, docs.oracle.com] |
| SMS, WhatsApp, payments | External providers (one-time codes, PayHere) | Not Oracle; paid per use |
| Edge | Cloudflare cache rules, purge by URL (`CLOUDFLARE_ZONE_ID`, `CLOUDFLARE_API_TOKEN`), Turnstile | Cloudflare Free |

Not usable here: Oracle's two free Autonomous Databases (they are Oracle Database, not MySQL), and the two free AMD micro servers (1 GB of memory each, too small for any part of this stack except a monitor) [A].

**Verdict [A].** The software fits. The limits are CPU (two cores), a single server, and Oracle's account rules (section 4). No code change is needed to start; the work is the production container images and the deploy pipeline, which the backlog already plans (K-1-03, K-1-04).

## 2. Recommended server

| Choice | Recommendation |
|---|---|
| Shape | **VM.Standard.A1.Flex, 2 OCPU, 12 GB** (all of the free A1 allowance) [A]. On A1, one OCPU is one ARM core [NV] |
| ARM or AMD? | **ARM (A1).** It is the only free shape with useful memory. Everything the application uses is available for arm64; the images must be built for arm64 (section 7, step 9) |
| Operating system | Ubuntu 24.04 LTS for aarch64 [A] |
| Disks | One boot volume of 100 GB, of the free 200 GB [A]. With the database on HeatWave and photos and backups on R2, the server holds only the search index (rebuildable) and the cache, so a separate data volume is not needed at the start. The other 100 GB is left for a staging server's boot disk |
| Everything on one server? | **Yes, at the start, except the database** [A]. The database goes to HeatWave Always Free from day one: it is free, backed up by Oracle, and it is the piece that is hardest to move later. With the database elsewhere, the app server holds nothing that cannot be rebuilt |
| Region | Chosen once and **cannot be changed**; free resources exist only in the home region [V]. Candidates: India South (Hyderabad), India West (Mumbai), Singapore. Run the latency test from Dialog, SLT-Mobitel and Hutch (K-0-10, `spikes/latency`) before creating the account. Measured 11 Dec 2026 [O]: on SLT's fixed line all are within 12 ms of each other (medians: Mumbai 40, Hyderabad 45, Singapore 46 ms). On Mobitel's mobile data, Singapore is clearly better (median 131 ms, p90 156 ms, against 141 ms and 218 ms for Mumbai). **Recommended: Singapore (ap-singapore-1); Singapore West (ap-singapore-2) is equal and is the alternative if Singapore has no free A1 capacity [A].** Dialog and Hutch were not tested (`spikes/latency/RESULTS.md`). Popular regions often have no free A1 capacity [NV] |

**Memory plan for the one server [A].** Caps set on each container so that one runaway service cannot starve the others:

| Container | Memory cap |
|---|---|
| Cloudflare tunnel and the deploy proxy | 0.2 GB |
| Website (Next.js), two copies during a deploy | 2 × 0.5 GB |
| API (PHP, about 8 workers), two copies during a deploy | 2 × 1 GB |
| Queue workers (two) | 2 × 0.25 GB |
| Scheduler | 0.25 GB |
| Reverb | 0.25 GB |
| Meilisearch | 2 GB (indexing limited to 1 thread and 1 GB) |
| Valkey | 0.5 GB |
| imgproxy, when added | 0.5 GB |
| Photo reader (`vision`, D29): about 0.36 GB used with the model loaded, measured on a PC 12 Dec 2026 [O] | 0.75 GB |
| **Total** | **about 8 GB**, leaving about 4 GB for the system, file cache and deploy overlap |

If HeatWave Always Free is not available in the chosen region, MySQL runs in a container on the same server with a 3 GB buffer pool: about 11 GB in total, tight but workable for the beta [A].

## 3. Deployment architecture

```mermaid
flowchart TB
    U[Phones and browsers] --> CF[Cloudflare: DNS, cache, WAF, Turnstile]
    CF -- "Cloudflare Tunnel (outbound from the server; no open ports)" --> T
    subgraph OCI["Oracle Cloud, home region, one VCN"]
        subgraph VM["A1 server · 2 OCPU · 12 GB · public subnet, no inbound rules"]
            T[cloudflared] --> P[Deploy proxy: routes by host name, swaps containers after a health check]
            T --> RV[Reverb · ws.domain]
            P --> W[Website · www.domain]
            P --> A[API and back office · api.domain]
            Q[Queue workers]
            S[Scheduler · exactly one]
            M[(Meilisearch)]
            V[(Valkey)]
        end
        DB[(MySQL HeatWave Always Free · private subnet)]
        E[Email Delivery · SMTP]
        MON[Monitoring and alarms]
    end
    W -- "server-side calls on the internal network" --> A
    A & Q & S & RV --> DB & V & M
    A & Q & S --> E
    A & Q & S --> R2[(Cloudflare R2: photos bucket · backups bucket)]
```

**Host names.** `www.<domain>` for the website (and the bare domain redirecting to it), `api.<domain>` for the API and `/staff`, `ws.<domain>` for live chat [A]. The website reaches the API on the internal network (`API_URL=http://api...`), so its server-side calls never go out to the internet and back; browsers use `NEXT_PUBLIC_API_URL=https://api.<domain>`.

**Each piece:**

- **Reverse proxy and zero-downtime deploys.** Kamal 2 with its proxy [A, NV not tried here]: it runs the containers, starts the new version, waits until `/up` answers, switches traffic, then stops the old one. Adding a second server later is one more line in its configuration. Reverb is routed by the tunnel straight to its container, so a deploy restarts it and chat clients reconnect by themselves [A]. Fallback if Kamal does not suit: Docker Compose with Caddy in front and two copies of each web container [A]. **As built (11 Dec 2026, `deploy/`):** Docker Compose with Caddy, built on the server, with a few seconds of restart per deploy. It is the simplest thing to run before launch; Kamal or rolling Compose deploys come with the CI build (K-1-04).
- **Domain and DNS.** Register the `.lk` domain, then move its name servers to Cloudflare (free plan).
- **SSL.** Visitors get Cloudflare's certificate at the edge. Between Cloudflare and the server, the tunnel is encrypted and starts from the server, so there is no certificate to renew on the server and no port open to the internet [A].
- **Why a tunnel and not open ports [A].** No inbound rules on Oracle's firewall at all; nobody can reach the server except through Cloudflare, so Cloudflare's WAF and cache cannot be bypassed; it avoids the known trap where Oracle's Ubuntu images block ports 80 and 443 in their own iptables rules even after the cloud firewall allows them [NV]. Alternative: open 443 only to Cloudflare's published address ranges, with a Cloudflare Origin certificate.
- **Real visitor addresses.** `TRUSTED_PROXIES` lists only the internal container network, never `*`. Requests arrive only through the tunnel, so the address Cloudflare puts in `X-Forwarded-For` is the visitor's; rate limits and the audit log rely on it (the open item on `X-Forwarded-For` in `10` §6) [A].
- **Database.** HeatWave Always Free in a private subnet, reachable only from the VCN, with TLS required. Three users: the application, the audit writer (INSERT and SELECT on `audit_logs` only, as `.env.example` describes), and a backup reader [A].
- **Cache, sessions and the queue [A].** Cache and rate limits in Valkey (`CACHE_STORE=redis`). Sessions and the queue stay in MySQL (`SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`) at the start: nothing is lost if Valkey restarts or moves, and the volume is small. Move the queue to Valkey when queue lag appears (section 5).
- **Queue workers.** Two `queue:work` processes with a lower CPU priority than the web containers, so photo processing and PDFs never slow pages down [A].
- **Scheduler.** One `schedule:work` container on exactly one server, also later when there are several servers [A].
- **Search.** Meilisearch with a master key, on the internal network only, with indexing limited to one thread. Its index can always be rebuilt from MySQL (`search:rebuild`), so it needs no backup.
- **Photos.** `MEDIA_DISK=r2`, never the server's disk, before launch: a server holding photos cannot be replaced or doubled. **As built:** the first deploy keeps them on the server (`MEDIA_DISK=media`, a Docker volume), because the R2 upload path has never been tried end to end; switch once it has [A]. The R2 bucket is private; its CORS allows PUT from the website (pre-signed uploads, `config/filesystems.php`).
- **Backups [A]:**
  - Nightly `backup:run` (already scheduled for 20:30 UTC, 02:00 in Colombo) to a separate private R2 bucket with its own access key. `monitor:check` already alerts when no backup is younger than 26 hours.
  - HeatWave's own automatic daily backups (up to the free 50 GB).
  - A weekly backup of the server's boot and data volumes (Oracle gives 5 volume backups free [V]).
  - The quarterly restore drill (`docs/runbooks/restore-drill.md`, `backup:drill`). The backups live outside Oracle, so losing the whole Oracle account loses no data.
  - Not covered yet: copies of the photo bucket (K-1-03).
- **Monitoring [A]:**
  - An outside uptime check on `/up` every minute or so (Grafana Cloud's free tier, as `10` §15 chose). `/up` fails when the database or the cache does not answer.
  - Errors to Sentry (free developer tier, `10` §15).
  - Oracle Monitoring alarms on CPU, memory and disk, sent by Oracle Notifications to email (both free within their limits [V]).
  - The application's own alerts (`ALERT_EMAILS`) sent through Email Delivery.
  - Container logs rotated (10 MB × 5 per container) so they cannot fill the disk.
- **Security [A]:**
  - The Oracle account: multi-factor sign-in on the owner's account, a separate administrator user for daily work, and everything in one compartment.
  - The server: no inbound rules; SSH only over Tailscale (free) or Oracle Bastion, with keys only; automatic security updates; containers run as non-root.
  - Secrets: kept in GitHub Actions secrets and passed by the deploy tool, never baked into images or committed. A file on the server, if any, is readable by one user only.
  - The back office: `/staff` can sit behind Cloudflare Access (free for small teams [NV]), on top of the staff sign-in with TOTP that is already built; `STAFF_ALLOWED_IPS` remains available.
  - Cookies: `APP_ENV=production` makes staff cookies secure; leave `STAFF_SESSION_SECURE_COOKIE` unset.

## 4. Limits, bottlenecks and surprise costs

**Always Free limits that matter** [V, docs.oracle.com unless marked]:

| Resource | Free limit | What it means for Marketeka |
|---|---|---|
| A1 compute | 1,500 OCPU-hours and 9,000 GB-hours a month (2 OCPU, 12 GB all month) | One server. A staging server running all month would be paid; run it only when needed |
| Block storage | 200 GB in total, boot volumes included; 5 volume backups | Enough. A detached boot volume of a deleted server still counts |
| Object Storage | 20 GB, 50,000 API requests a month | Not used for photos. On a free-only account, going over deletes all objects; on Pay As You Go the extra is billed |
| Outbound data | 10 TB a month | Not a limit: Cloudflare serves most bytes from its cache, and photos come from R2 |
| Load balancer | One flexible load balancer at 10 Mbps; one network load balancer | Do not put the site behind the 10 Mbps one: it would cap the whole site at 10 Mbps. The tunnel needs none |
| MySQL HeatWave | One DB system, 50 GB storage (cannot grow), 50 GB backups, home region | Enough for years of ads at launch volume [A]; alarm at 35 GB (section 5). No standby copy |
| Email Delivery | 3,000 emails a month | Enough for alerts and receipts at launch; one-time codes go by SMS and WhatsApp, not email |
| Monitoring, Notifications | 500 million data points; 1,000 notification emails a month | Enough |

**Bottlenecks, in the order they will bite [A]:**

1. **CPU.** Two cores do everything: page rendering, API calls, photo re-encoding on upload (`ImageProcessor`, several sizes per photo), invoice PDFs (mPDF, about a second each), search indexing. A day with many new ads will make pages slower while photos are processed. Mitigations: workers at low priority, Meilisearch indexing on one thread, Cloudflare caching guest pages (K-3-18), and a load test before launch. Nobody has measured how many visitors this server takes; measure it.
2. **One server.** A restart, an Oracle maintenance event or a bad deploy takes the site down. Cloudflare can keep serving cached guest pages for a while; signed-in features stop. Resizing the server needs a restart (a few minutes) [NV]. Zero downtime needs a second server (stage 1 in section 5).
3. **Oracle's account rules.**
   - Free A1 capacity is often unavailable; a deleted server may not be re-creatable for days [NV]. Never delete the production server to "start clean".
   - Oracle reclaims free servers that stay idle for 7 days: CPU below 20% at the 95th percentile, and network and memory below 20% [V]. Production will not be idle; a staging server can be. Whether Pay As You Go accounts are exempt is not stated on the page [NV].
   - Free accounts have been closed by Oracle without warning in reports from other users [NV]. Backups outside Oracle (R2) are the protection.
4. **Database size and power.** 50 GB is fixed. HeatWave Always Free is a small shape with no standby [NV on its exact memory].
5. **Building images.** Building the website on the 2-core server would slow the live site. Build images elsewhere (section 7, step 9).

**What can cost money unexpectedly** once the account is on Pay As You Go [A, prices NV]:

| Trap | How to avoid it |
|---|---|
| A server shape other than A1 or the AMD micro, or an A1 larger than 2 OCPU and 12 GB in total | Quotas (step 3 of section 7) and a budget alert |
| A second server running all month (staging) | Stop it when not in use; a stopped A1 is not billed for cores or memory [NV] |
| Block storage over 200 GB, higher-performance volumes, more than 5 volume backups, boot volumes kept after deleting a server | Delete the boot volume when deleting a server; keep default performance |
| A bigger load balancer, a paid MySQL shape, a HeatWave cluster, backups over 50 GB | Create only Always Free items; the console marks them "Always Free eligible" |
| Anything created in another region | Free resources exist only in the home region |
| Object Storage over 20 GB or 50,000 requests | Do not use it for photos or backups |
| Logging, analytics, AI or other services left on | Create nothing that is not in this plan |

Costs outside Oracle, whatever the hosting: the `.lk` domain (yearly), SMS and WhatsApp one-time codes (per message, the largest running cost at launch [A]), PayHere fees (per payment), R2 above its free 10 GB [NV], Sentry above its free tier, Cloudflare Pro if its extra WAF rules or image features are wanted.

## 5. Growing without a rebuild or downtime

**Rules from day one**, which make every later step a settings change [A]:

1. Everything ships as a container image built by CI; the server only runs images.
2. The app server holds nothing that matters: the database is on HeatWave, photos and backups on R2, search is rebuildable, the cache can be lost.
3. Every service is reached through a setting (`DB_HOST`, `REDIS_HOST`, `MEILISEARCH_HOST`, `REVERB_HOST`, `R2_ENDPOINT`). Moving a service is changing a value and redeploying.
4. Sessions and the queue in MySQL, so a second app server shares them at once.
5. Cloudflare is the only way in: moving the origin is a tunnel setting, with no DNS wait.
6. Database changes follow expand-then-contract (`10` §16), so old and new code can run side by side during a deploy.

**Stages and the signal for each:**

| Stage | Signal (measured over a week) | Step | Downtime |
|---|---|---|---|
| 0. Free | Closed beta, launch | One A1 2/12, HeatWave Always Free, R2, Cloudflare | — |
| 1. Bigger server | CPU above 60–70% at peak (95th percentile), memory above 80%, or slow pages at peak | Resize the A1 to 4 OCPU and 24 GB (paid part only) | A few minutes of restart [NV], at night; or none if stage 2 comes first |
| 2. Second app server | Need for zero downtime, or CPU high again after stage 1 | Add a second A1 to the deploy configuration; Cloudflare reaches both through the tunnel, or through a load balancer [NV on which suits best]. Workers and the scheduler stay on one server | None |
| 3. Search on its own server | Meilisearch memory above about 60% of its cap, or indexing slowing pages | New A1 with Meilisearch, `search:rebuild` there, switch `MEILISEARCH_HOST` | None: the site falls back to database search during the switch |
| 4. Paid database | Database above 35 of 50 GB, CPU on HeatWave high, or the need for a standby | A paid HeatWave shape (with a standby for high availability), filled from the free one by a backup and kept up to date by replication, then switch `DB_HOST` [NV on the exact Oracle procedure] | Seconds to a few minutes of read-only, at night |
| 5. Workers on their own server | Queue lag over a minute at peak | Move the queue to Valkey; worker containers on their own server | None |
| 6. Chat on its own server | Many open chat connections | Reverb on its own server, with its scaling through Valkey switched on | Chat clients reconnect |
| 7. Read replica | Database read load high | A read replica for reports and search fallback | None |

Moving off Oracle later stays possible at any stage: the same images, the same settings, and a database copy [A].

## 6. Monthly cost estimates

A1 prices: **$0.01 per OCPU-hour and $0.0015 per GB-hour** [V, oracle.com Arm pricing], so about **$7.30 per OCPU a month and $1.10 per GB a month**, after the free allowance. Other Oracle prices could not be read (the price list refused automated reading) [NV]: the database, storage and load balancer figures below are ranges to check in Oracle's cost estimator before each step [A].

| Stage | What runs | Oracle | Outside Oracle | Total a month [A] |
|---|---|---|---|---|
| **Free** (beta, launch) | One A1 2/12, HeatWave Always Free, 160 GB disk, Email Delivery within free | **$0** | R2 within 10 GB, Cloudflare Free, Sentry free | **$0–5**, plus SMS and WhatsApp per message |
| **Small** | A1 4/24; staging A1 2/12 for about 60 hours a month | 2 OCPU + 12 GB above the free allowance: $14.60 + $13.14 = **$27.74**; staging about $2.30; a little extra disk | R2 about $1; Cloudflare Pro optional ($20–25 [NV]) | **$30–60** |
| **Medium** | Two app A1 4/24, search A1 2/16, paid HeatWave with a standby, load balancer | Compute 2 × $55.48 + $32.12 − $27.74 free = **about $115**; database $80–200 [NV]; storage, backups, load balancer $20–50 [NV] | Cloudflare Pro, Sentry Team ($29 [V in `10` §15]), R2 about $3 | **$250–450** |
| **Large** | Four app A1 8/48, workers 4/24, search 4/32, Reverb 2/8, database with standby and a read replica | Compute **about $560**; database $400–1,000 [NV]; storage and backups $50–100 [NV] | Cloudflare Business or Pro, paid error and log tools, R2 about $15 | **$1,000–2,000** |

For comparison, the blueprint's DigitalOcean start is about $150 a month (`10` §16). Starting on Oracle saves that until the medium stage, at the price of no second server and the account risks in section 4.

## 7. Step by step: from a new account to a public site

Items marked "to build" are engineering work not done yet (K-1-03, K-1-04, K-1-05, K-1-06).

1. **Before the account.** Run the latency test (K-0-10) from the three mobile networks to Oracle's Hyderabad, Mumbai and Singapore regions, and pick the home region. Register the `.lk` domain. Open a Cloudflare account. Settle Q20 (`18`): hosting in India or Singapore is a cross-border transfer under the Personal Data Protection Act [O in `10` §16].
2. **Create the Oracle account** at oracle.com/cloud/free with the chosen home region (it cannot be changed later [V]). A card is needed for identity. Turn on multi-factor sign-in, then create an administrator user and group for daily work.
3. **Protect against charges.** Upgrade to Pay As You Go: free resources stay free [NV], A1 capacity is reported to be easier to get [NV], and going over a free limit is billed instead of deleting data (a free-only account loses all its Object Storage objects on overage [V]). Then at once: a budget of $1 with an email alert at 100%; quota rules that allow only 2 A1 cores and 12 GB until a stage change [NV on the exact quota names]; one compartment, `marketeka`.
4. **Network.** Create a VCN with the wizard "with Internet connectivity": a public subnet for the server and a private subnet for the database. Remove every inbound rule on the public subnet except SSH from your own address, only until Tailscale works (step 7).
5. **Database.** Create a MySQL HeatWave DB system with "Always Free" switched on, in the private subnet, MySQL 8.4 if offered, automatic backups on. Note its private address. If the region offers no Always Free DB system, plan MySQL in a container instead (section 2).
6. **Server.** Create an instance: shape VM.Standard.A1.Flex, 2 OCPU, 12 GB, image Ubuntu 24.04 (aarch64), boot volume 100 GB, an SSH key pair, public subnet with a public address (for outbound traffic). If Oracle reports "out of capacity", try again later; the account on Pay As You Go helps [NV].
7. **Prepare the server.** Update it; turn on automatic security updates; set the time zone to UTC; add 2 GB of swap as a safety net; install Docker; set container log rotation. **Simplification for the start [A]:** SSH stays open on port 22 with key-only sign-in (Oracle's Ubuntu images refuse passwords [NV]); moving SSH behind Tailscale and closing port 22 can come before launch.
8. **Cloudflare and R2.**
   - Add the domain to Cloudflare and change the name servers at the `.lk` registrar.
   - Create a tunnel, install `cloudflared` on the server as a service, and map `www`, `api` and `ws` to the local deploy proxy and Reverb.
   - Set the cache rules listed in `10` §6, "As built (K-3-18)", and Cloudflare's free managed WAF rules.
   - Create two private R2 buckets, one for photos (CORS allowing PUT from the website) and one for backups, each with its own access key.
   - Create the Cloudflare API token for cache purge.
   - Create the Turnstile site key.
9. **Images and pipeline (to build: K-1-03, K-1-04).** **Simplification until launch [A]:** the code is cloned from a private GitHub repository onto the server and the images are built there; with no visitors yet, the build cannot slow anyone down. The CI build below replaces it before launch.
   - Production Dockerfiles for the website and the API, built for arm64 in GitHub Actions and pushed to GitHub's container registry. GitHub's ARM runners would make this fast; whether they are free for a private repository was not checked [NV]. Otherwise, cross-building on a normal runner is slower but works [A].
   - Deploy configuration (Kamal 2 or Compose, section 3) with the roles: website, API, Reverb, workers, scheduler; Meilisearch and Valkey as long-running services on `/srv`.
   - Secrets in GitHub Actions secrets.
10. **Production settings.** API:
    - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`.
    - `DB_*` (the HeatWave private address, TLS), `DB_AUDIT_CONNECTION=audit` with its user.
    - `REDIS_HOST`, `CACHE_STORE=redis`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=database`.
    - `MEDIA_DISK=r2` with `R2_*`; `SEARCH_ENGINE=meilisearch` with a new master key; `BROADCAST_CONNECTION=reverb` with `REVERB_*`.
    - `TRUSTED_PROXIES` (the internal network), `SANCTUM_STATEFUL_DOMAINS`.
    - `MAIL_*` (Email Delivery's SMTP), `ALERT_EMAILS`.
    - `BACKUP_DISK` (the backups bucket), `BACKUP_KEY` (from `backup:key`, kept also outside Oracle).
    - `CLOUDFLARE_*`, `WEBSITE_HOOK_URLS` and `WEBSITE_HOOK_SECRET`, `LIMITS_WEBSITE_KEY`.
    - Payment and messaging keys: sandbox first.

    Website: `API_URL` (internal), `NEXT_PUBLIC_API_URL`, `SITE_URL`, `NEXT_PUBLIC_TURNSTILE_SITE_KEY`, `WEBSITE_HOOK_SECRET`, `API_WEBSITE_KEY`.
11. **First deploy.** Then, once:
    - Create the audit and backup database users.
    - `php artisan migrate --force`, then `catalogue:import`, `staff:create` for the first administrator, `search:rebuild`, and `notifications:push-keys` if web push is used.
    - Check that the scheduler and the workers are running.
12. **Prove it before opening.**
    - `/up` answers from outside.
    - `backup:run` writes to the backups bucket, and `backup:drill` restores it (`docs/runbooks/restore-drill.md`).
    - An alert email arrives.
    - A photo upload lands in R2.
    - A chat message arrives live.
    - A sandbox payment completes.
    - The uptime check, the Oracle alarms (CPU, memory, disk at 70%) and Sentry are set.
    - A load test is run.
    - The launch checklist (`LAUNCH-READINESS.md`, K-L items) is done.
13. **Open.** Turn on Cloudflare's proxy for the public host names. Until launch, this server is the staging site; at launch it becomes production, and staging becomes a second A1 that runs only when needed (paid by the hour).

## A first deploy before there is a domain (17 Dec 2026)

The owner asked to deploy first without a domain and add it later. The steps for someone new to Oracle Cloud are in `deploy/STEP-BY-STEP.md`. What differs from the plan above, each as a setting in `deploy/.env` and none a code change:

| Plan above | First private deploy [A] | Why |
|---|---|---|
| A domain on Cloudflare, reached through a tunnel | `EDGE=direct`: a free DuckDNS name; Caddy on the server's ports 80 and 443 with its own certificates | A tunnel needs a domain on Cloudflare. Sign-in needs HTTPS, and a certificate needs a name. `www.`, `api.` and `ws.` under a DuckDNS name resolve to the same address, and `duckdns.org` is on the Public Suffix List, so the certificate limits are the name's own [V, 17 Dec 2026]. `sslip.io` and `nip.io` are not on it [V], so they share one limit with every other user |
| MySQL HeatWave Always Free | `DB_HOST=mysql`: MySQL in a container on the server | One Oracle service fewer to learn for a trial without real members. Move to HeatWave before real members come |
| Turnstile | Cloudflare's public test key, which lets everyone pass | No Cloudflare account yet. Sign-in codes are only in the log anyway |
| Nightly backups to R2 | None | No Cloudflare account yet. Nothing in the trial may be data that cannot be lost |

It is a trial for the owner, not a launch: ports 80 and 443 are open to the internet without Cloudflare's WAF and cache in front. Not run on a server yet [NV].

## Decisions taken in this document [A]

- The database on HeatWave Always Free from day one, not on the app server.
- Photos and backups on Cloudflare R2, not Oracle Object Storage.
- Cloudflare Tunnel instead of open ports.
- Docker Compose with Caddy to start (`deploy/`); Kamal 2 or rolling deploys with the CI build.
- Photos on the server's disk for the first deploy, R2 once its upload path is tried; backups to R2 from the start.
- Sessions and the queue in MySQL at the start; Valkey for the cache.
- Upgrade the account to Pay As You Go at once, with a $1 budget alert and quotas.
- Staging on a second A1 that runs only when needed.

## Sources

- Oracle, "Always Free Resources" (A1 allowance, block storage, Object Storage, load balancers, MySQL HeatWave, Email Delivery, Monitoring, Notifications, idle reclamation): https://docs.oracle.com/en-us/iaas/Content/FreeTier/resourceref.htm, read 11 Dec 2026 [V].
- Oracle, Arm compute pricing: https://www.oracle.com/cloud/compute/arm/pricing, read 11 Dec 2026 [V for the A1 prices].
- InfoQ, on the 2026 change to the free A1 allowance: https://infoq.com/news/2026/07/oracle-cloud-free-tier-limits/ [NV on the date of the change].
- Oracle's price list (https://www.oracle.com/cloud/price-list/) refused automated reading: prices other than A1 are [NV].
- This repository: `apps/api/.env.example`, `config/filesystems.php`, `routes/console.php`, `app/Shared/Backup/Backups.php`, `app/Shared/Media/ImageProcessor.php`, `compose.yaml`; `10-technical-architecture.md` §15–16 [O].
