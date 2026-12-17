# Running Marketeka on one server

The files that put the whole site on one Ubuntu server: the website, the API and back office, the queue, the scheduler, live chat, search and the cache, each in its own container. The plan behind it, and how it grows: `docs/marketplace-research/HOSTING-ORACLE-CLOUD.md`. Status: **written 11 Dec 2026, not yet run on a real server** [NV]. Expect the first run to need small fixes.

**New to Oracle Cloud, or no domain yet?** Follow `STEP-BY-STEP.md` instead: it starts at making the Oracle account and uses a free name, with the database on the server (`EDGE=direct`, `DB_HOST=mysql`). This page is the setup for launch: a domain on Cloudflare, the tunnel, Oracle's own database.

| File | What it is |
|---|---|
| `STEP-BY-STEP.md` | The owner's guide to a first private deploy on the free tier, without a domain |
| `compose.yaml` | The containers and how they connect |
| `compose.direct.yaml`, `Caddyfile.direct` | Added by the scripts when `deploy/.env` says `EDGE=direct` (17 Dec 2026): no tunnel; Caddy answers on the server's ports 80 and 443 and gets its own certificates. Compose reads both setups; Caddy has not read this Caddyfile and no server has run it [NV] |
| `Caddyfile` | The front door: sends each host name to its container |
| `api.Dockerfile`, `api/` | The API image: PHP 8.4 on FrankenPHP, with the back office built in |
| `web.Dockerfile` | The website image: Next.js as a self-contained server |
| `vision.Dockerfile` | The photo reader for suggestions from photos (D29): `apps/vision`, an open model on onnxruntime; fetches its model files at build time (about 210 MB, sha256 checked). Not yet built in Docker [NV] |
| `.env.example` | Every setting, explained. Copied to `deploy/.env` on the server, which is never committed |
| `scripts/server-setup.sh` | Once per new server: updates, swap, Docker |
| `scripts/init-env.sh` | Makes `deploy/.env` and fills every secret it can make itself |
| `scripts/first-run.sh` | Once: databases, users, tables, catalogue, search, first administrator |
| `scripts/deploy.sh` | Every update afterwards |

## How a request travels

```
Phone ──> Cloudflare ──tunnel──> cloudflared ──> caddy ──> web       (www.DOMAIN)
                                                      ├──> api       (api.DOMAIN, /staff)
                                                      └──> reverb    (ws.DOMAIN)
api, queue, scheduler, reverb ──> MySQL HeatWave (private IP), valkey, meilisearch
api, queue ──> vision (photo reader, D29; reads nothing while its flags are off)
```

The server publishes no port: `cloudflared` connects out to Cloudflare. TLS ends at Cloudflare.

## What you need first

These come from the steps in the owner's guide (Oracle account, network, database, server, Cloudflare):

- The server: Ubuntu 24.04 on Ampere A1, with SSH working.
- The private IP and the admin password of the MySQL HeatWave DB system. Its private subnet must allow TCP 3306 from `10.0.0.0/16`.
- The domain, active on Cloudflare.
- A Turnstile widget for `www.DOMAIN`: its site key and secret.
- A private R2 bucket `marketeka-backups`, and an API token for it: the access key, the secret and the endpoint.
- The code on GitHub, readable by the server (see step 2).

## First time, step by step

1. **Sign in to the server** from your computer: `ssh -i <key file> ubuntu@<public IP>`.
2. **Get the code.**
   - Make a key on the server: `ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519`, then `cat ~/.ssh/id_ed25519.pub`.
   - Add the line it prints in GitHub: the repository's **Settings → Deploy keys → Add deploy key**, read-only.
   - Then clone the code: `git clone git@github.com:<account>/<repository>.git marketeka && cd marketeka`.
3. **Prepare the server:** `sudo bash deploy/scripts/server-setup.sh`. Then `exit`, and sign in again: the new Docker group only applies to a new session.
4. **Settings.**
   - Run `cd marketeka && bash deploy/scripts/init-env.sh`.
   - Then `nano deploy/.env` and fill the lines it lists. Save with Ctrl+O and Enter, leave with Ctrl+X.
   - Copy `BACKUP_KEY` to your password manager.
5. **The Cloudflare tunnel.**
   - In Cloudflare, go to **Zero Trust → Networks → Tunnels → Create a tunnel**. Choose **Cloudflared** and name it `marketeka`.
   - On the install page, copy only the long token after `--token` (or in the shown command), and paste it as `TUNNEL_TOKEN` in `deploy/.env`. Do not run the install command: the tunnel runs as a container here.
   - Under **Public hostnames**, add four, each with service type **HTTP** and URL `caddy:80`:

     | Subdomain | Domain |
     |---|---|
     | `www` | your domain |
     | `api` | your domain |
     | `ws` | your domain |
     | *(empty)* | your domain |

6. **First run:** `bash deploy/scripts/first-run.sh`.
   - The first build takes 10–20 minutes.
   - It asks for the database administrator's password once, and stores nothing.
   - At the end it asks for your email and a password of at least 12 characters, for the first back office account.
7. **Open** `https://www.DOMAIN`. The back office is at `https://api.DOMAIN/staff`. At the first sign-in it shows a QR code for an authenticator app.

## After the first run

Prove each of these once:

- `curl -fsS https://api.DOMAIN/up` answers from your own computer.
- **A backup:**
  - Run `docker compose -f deploy/compose.yaml exec api php artisan backup:run`; a file appears in the R2 bucket.
  - Then run `... exec api php artisan backup:drill`; it restores into `marketeka_restore` and reports the time (`docs/runbooks/restore-drill.md`).
- A photo upload on an ad works, and the photo shows.
- A chat message arrives without reloading.
- Uptime check:
  - Set an outside uptime check on `https://api.DOMAIN/up`.
  - In Oracle, set alarms for CPU, memory and disk (HOSTING-ORACLE-CLOUD.md §3).

## Every day

Run these from the `marketeka` folder:

| To | Command |
|---|---|
| Update to the newest code | `bash deploy/scripts/deploy.sh` |
| See what runs | `docker compose -f deploy/compose.yaml ps` |
| Read a container's log | `docker compose -f deploy/compose.yaml logs --tail=100 api` (or `web`, `queue`, `scheduler`, `reverb`, `cloudflared`) |
| Restart one part | `docker compose -f deploy/compose.yaml restart web` |
| Run an artisan command | `docker compose -f deploy/compose.yaml exec api php artisan <command>` |
| After a change to `data/` | `... exec api php artisan catalogue:import`. It refuses if staff have edited the catalogue, which is right |
| After a change to photo prompts or implied values only (`data/catalogue/src/fields.py` `vision=`, `src/defaults.py`, D29) | `deploy.sh` runs `catalogue:vision` on every deploy; by hand: `... exec api php artisan catalogue:vision`. Safe after staff edits: it loads only those two columns |
| Suggestions from photos (D29) | Off until the photo reader passes its evaluation (`AI-PHOTO-SUGGESTIONS.md` §9). Then turn on "AI features" and "Details suggested from photos" in the back office. How sellers use them: `... exec api php artisan ai:suggestions-report` |
| Memory and CPU per container | `docker stats --no-stream` |

After changing `deploy/.env`, run `bash deploy/scripts/deploy.sh --no-pull`. The website needs a rebuild when `DOMAIN` or the Turnstile key change.

## When something goes wrong

- **The site says 502 or the tunnel is "Down" in Cloudflare.** Check `docker compose -f deploy/compose.yaml ps`: every container should be "running", and `api` "healthy". Read the logs of whatever is not.
- **`api` keeps restarting.** Read `logs api`. "APP_KEY is empty" means init-env.sh did not run. "Connection refused" or "timed out" to the database means:
  - `DB_HOST` is wrong, or
  - the private subnet's security list does not allow TCP 3306 from `10.0.0.0/16`.
- **"Authentication requires secure connection" from PHP.** The database wants TLS for the application too: tell Claude, it is a one-line setting.
- **The build stops with "out of memory".** Run `free -h`. The build needs about 3 GB; stop the site while building (`docker compose -f deploy/compose.yaml down`), then deploy again.
- **Nobody can get a sign-in code.** This is expected until a provider exists:
  - Turnstile must be set.
  - SMS and WhatsApp wait for providers (K-0-03).
  - Email codes need `MAIL_*` and `EMAIL_MESSAGE_DRIVER=mail`.
  - Until then, codes are only written to the log, for testing: `logs api | grep -i code`.

## Not done yet

- **Photos still on this server.** Moving them to R2 needs the R2 upload path tried first (`MEDIA_DISK=r2`).
- **Builds and downtime.** Images are built in CI (GitHub Actions) and deploys have no downtime: K-1-04. Until then the site restarts for a few seconds on each deploy.
- **SSH open.** SSH only through Tailscale, then port 22 closed in Oracle's security list.
- **Edge cache.** Cloudflare cache rules and purging (`EDGE_CACHE=cloudflare`, `10` §6).
- **Email.** Email through OCI Email Delivery.
