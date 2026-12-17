# First deploy on Oracle Cloud's free tier, without a domain

Written 17 Dec 2026 for the owner, who has not used Oracle Cloud before. It puts the whole site on one free server and reaches it by a free name, until a domain is bought. The plan behind it, the costs and how it grows: `docs/marketplace-research/HOSTING-ORACLE-CLOUD.md`. The files it uses: `deploy/README.md`.

Marks: **[V]** verified, **[A]** my recommendation, **[NV]** not verified.

- **Nothing here has run on a real server yet [NV].** Expect small fixes on the first run. When a step fails, copy the last 20 lines of what the screen says and send them to Claude.
- Oracle changes its screens. The names of buttons below are from memory **[NV]**; if a screen looks different, send a screenshot.

## What you will have at the end

- The website at `https://www.<your name>.duckdns.org`, the back office at `https://api.<your name>.duckdns.org/staff`.
- Cost: $0 a month **[A]** (one server of 2 cores and 12 GB, which is Oracle's whole free allowance **[V, 11 Dec 2026]**).

**It is a private trial, not a public launch.** Three things are missing on purpose:

| Missing | Why | What it means now |
|---|---|---|
| Sign-in codes by SMS or WhatsApp | No SMS or WhatsApp provider is contracted yet | A member's code is only written to the server's log. You read it there (step 9), so only you can sign in |
| The real bot check | It needs a Cloudflare account | The trial uses Cloudflare's public test key, which lets everyone pass |
| Nightly backups | They need a Cloudflare R2 bucket | Nothing is backed up. Do not keep anything you cannot lose |

All three must be done before real members come (the last section).

## Why a free name and not just the server's number

A phone will not sign in over plain `http://`, and a certificate for `https://` needs a name. So the trial uses a free name from DuckDNS (`marketeka.duckdns.org`). It costs nothing and takes two minutes. `www.`, `api.` and `ws.` in front of it all lead to the same server **[V, checked 17 Dec 2026]**. When you buy the domain, one setting changes (the section "When you buy the domain").

## What you need before you start

- A credit or debit card. Oracle uses it to check who you are; the free server is not charged **[NV on what your bank shows]**.
- Your phone, for Oracle's sign-in code.
- Your GitHub account, with this code pushed to it. **Ask Claude to commit and push first**: the server takes the code from GitHub.
- About two hours, most of it waiting.

---

## 1. Make the Oracle account (20 minutes, once)

1. Open `https://www.oracle.com/cloud/free/` and press **Start for free**.
2. Give your email and country (Sri Lanka). Open the email Oracle sends and press its link.
3. Choose a password and a **Cloud Account Name** (for example `marketeka`). Write both down.
4. **Home Region: choose `Singapore`.** It can never be changed, and free servers exist only there. Our test found Singapore the fastest from Sri Lankan mobile data **[V, 11 Dec 2026]**.
5. Give your address and your card.
6. Wait for the email "Your Oracle Cloud account is ready" (minutes, sometimes hours).
7. Sign in at `https://cloud.oracle.com` with the Cloud Account Name. Oracle asks you to set up its authenticator app on your phone: do it.

## 2. Make the network (5 minutes)

1. Top left, press the menu **☰ → Networking → Virtual cloud networks**.
2. Press **Start VCN Wizard**, choose **Create VCN with Internet Connectivity**, press **Start VCN Wizard**.
3. Name: `marketeka`. Change nothing else. **Next**, then **Create**.
4. Open the door for visitors. In the new network's page: **Security Lists → Default Security List for marketeka → Add Ingress Rules**. Add two rules:

   | Source CIDR | IP Protocol | Destination Port Range |
   |---|---|---|
   | `0.0.0.0/0` | TCP | `80` |
   | `0.0.0.0/0` | TCP | `443` |

   The rule for port 22 is already there: it is how you sign in to the server.

## 3. Make the server (10 minutes)

1. **☰ → Compute → Instances → Create instance**.
2. Name: `marketeka`.
3. **Image and shape → Edit**:
   - **Change shape → Ampere → VM.Standard.A1.Flex**. Set **OCPUs: 2** and **Memory: 12 GB**. It must say "Always Free-eligible".
   - **Change image → Ubuntu → Canonical Ubuntu 24.04**.
4. **Networking**: the network `marketeka`, its **public subnet**, and "Automatically assign public IPv4 address" on.
5. **Add SSH keys**: choose **Generate a key pair for me** and press **Save private key**. A file ending in `.key` is downloaded. **Keep it: Oracle never shows it again, and it is the only way into the server.**
6. **Boot volume**: tick "Specify a custom boot volume size" and write `100` GB.
7. Press **Create**. Wait until it says **Running**.
8. Copy the **Public IP address** from its page (four numbers, like `152.67.10.20`).

If it says **"Out of capacity"**: free servers are often all taken. Try again later (early morning works best **[NV]**). If it fails for a day, tell Claude: upgrading the account to "Pay As You Go" is reported to help, and free things stay free **[NV]**.

## 4. Get the free name (2 minutes)

1. Open `https://www.duckdns.org` and sign in with Google or GitHub.
2. Under **domains**, type a name (for example `marketeka`) and press **add domain**. You now own `marketeka.duckdns.org`.
3. In its row, put the server's Public IP address in **current ip** and press **update ip**.

## 5. Sign in to the server

On your PC, open **PowerShell** and type (your own file name and address):

```powershell
ssh -i "$HOME\Downloads\ssh-key-2026-12-17.key" ubuntu@152.67.10.20
```

- "Are you sure you want to continue connecting?": type `yes`.
- If it says **"UNPROTECTED PRIVATE KEY FILE"**, run this once, then the line above again:

  ```powershell
  icacls "$HOME\Downloads\ssh-key-2026-12-17.key" /inheritance:r /grant:r "$($env:USERNAME):(R)"
  ```

You are in when the line starts with `ubuntu@marketeka`. Everything from here is typed there.

## 6. Bring the code to the server

1. Make a key for GitHub and show it:

   ```bash
   ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519
   cat ~/.ssh/id_ed25519.pub
   ```

2. Copy the one line it prints. In GitHub, open the repository **chamil123/MarketEka → Settings → Deploy keys → Add deploy key**. Title `server`, paste the line, leave "Allow write access" off, press **Add key**.
3. Take the code (answer `yes` to the question):

   ```bash
   git clone git@github.com:chamil123/MarketEka.git marketeka
   cd marketeka
   ```

## 7. Prepare the server (5 minutes)

```bash
sudo bash deploy/scripts/server-setup.sh
exit
```

`exit` signs you out. Sign in again with the `ssh` line of step 5, then:

```bash
cd marketeka
bash deploy/scripts/init-env.sh
```

## 8. Settings

Open the settings file:

```bash
nano deploy/.env
```

Move with the arrow keys and change these six lines (your own name and email):

```
DOMAIN=marketeka.duckdns.org
EDGE=direct
ACME_EMAIL=you@example.com
DB_HOST=mysql
TURNSTILE_SITE_KEY=1x00000000000000000000AA
TURNSTILE_SECRET=1x0000000000000000000000000000000AA
```

- `EDGE=direct`: visitors come straight to the server, with no Cloudflare in front.
- `DB_HOST=mysql`: the database runs on this server **[A]**. Oracle's own free database (the long-term plan) comes before real members; it is one more thing to learn, and the trial does not need it.
- The two `TURNSTILE` values are Cloudflare's public test key: the bot check lets everyone pass.

Save with **Ctrl+O**, **Enter**; leave with **Ctrl+X**. Leave every other line as it is.

## 9. Start it (20 to 40 minutes, mostly waiting)

```bash
bash deploy/scripts/first-run.sh
```

- It builds the site (the longest part), makes the database, loads the categories and places, and starts everything.
- At the end it asks for **your email** and **a password of at least 12 characters**: your back office account.
- When it says "Done", open on your phone or PC:
  - `https://www.marketeka.duckdns.org`: the website. The first opening can take a minute, while the certificate is fetched.
  - `https://api.marketeka.duckdns.org/staff`: the back office. The first sign-in shows a QR code: scan it with an authenticator app (Google Authenticator).

**To sign in as a member** (to post a test ad): ask for the code on the website, then read it on the server:

```bash
docker compose -f deploy/compose.yaml logs --tail=200 api queue | grep -i "code is"
```

## If it does not open

| What you see | What to do |
|---|---|
| The browser waits and then fails | Step 2.4 (ports 80 and 443) or step 4 (the name's address). From your PC: `nslookup www.marketeka.duckdns.org` must show the server's address |
| Still nothing, and both are right | Oracle's Ubuntu also has its own firewall **[NV]**. On the server: `sudo iptables -I INPUT 5 -p tcp -m multiport --dports 80,443 -j ACCEPT && sudo netfilter-persistent save` |
| A certificate warning | Wait two minutes and reload. Then: `docker compose -f deploy/compose.yaml logs --tail=50 caddy` and send it to Claude |
| "502" | `docker compose -f deploy/compose.yaml ps`: everything should say "running". Send the output |
| The build stops with "out of memory" or "Killed" | `docker compose -f deploy/compose.yaml down`, then `bash deploy/scripts/first-run.sh` again |

## Every day

| To | Type, in the `marketeka` folder |
|---|---|
| Bring new code from GitHub and restart | `bash deploy/scripts/deploy.sh` |
| See what runs | `docker compose -f deploy/compose.yaml ps` |
| Read a log | `docker compose -f deploy/compose.yaml logs --tail=100 api` |
| See memory and CPU | `docker stats --no-stream` |

**Never delete ("Terminate") the server to start clean.** Oracle may have no free server to give you again for days **[NV]**. And a free server that sits idle for a week can be taken back by Oracle **[V]**: open the site now and then.

## When you buy the domain

1. At the seller of the domain, point four names at the server's address (type **A**): the bare domain, `www`, `api` and `ws`.
2. On the server: `nano deploy/.env`, change `DOMAIN=` to the new domain, save.
3. `bash deploy/scripts/deploy.sh --no-pull` (it builds the website again, because the address is built into it).

Members signed in under the old name must sign in again. Nothing else is lost.

Later, for launch, the domain moves behind Cloudflare (`EDGE=tunnel`): the server then opens no port at all, and Cloudflare caches pages and blocks attacks. The steps are in `deploy/README.md`.

## Before real members come

In this order **[A]**; each is a session of work with Claude:

1. **An SMS or WhatsApp provider**, so that members receive their sign-in codes.
2. **A Cloudflare account** (free): the real bot check, and an R2 bucket for nightly backups.
3. **Oracle's own free database** (MySQL HeatWave Always Free), and the data moved to it from the server. Then the server holds nothing that cannot be rebuilt.
4. **The domain**, behind Cloudflare.
5. The launch checklist: `docs/marketplace-research/LAUNCH-READINESS.md`.

## When more members come

Growing does not need a rebuild. Each step is a setting and a restart (`HOSTING-ORACLE-CLOUD.md` §5 and §6):

| When | Step | About, a month [A, prices NV except the server's] |
|---|---|---|
| Pages slow at busy hours, CPU above 60–70 % | Make the same server bigger: 4 cores, 24 GB. A few minutes of restart, at night | $30–60 |
| No downtime wanted, or busy again | A second server; search on its own server; a paid database with a standby | $250–450 |
| Large | Several servers, workers and chat on their own | $1,000–2,000 |

SMS and WhatsApp codes are paid per message on top, at every size.
