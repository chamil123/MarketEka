# K-0-10: latency to the candidate hosting regions

Which region should the servers live in? This measures the round trip from a Sri Lankan connection to each candidate region (Q31 in `18`; `HOSTING-ORACLE-CLOUD.md` §2). Results go in `RESULTS.md`.

## What it measures

The time to open a TCP connection (one round trip) to a provider's own endpoint inside each region, 40 times per region. The order is shuffled every round, so no region gets only the quiet moments. DNS is resolved once and not counted.

| Key | Region | Endpoint |
|---|---|---|
| `oci-hyderabad` | Oracle India South | `objectstorage.ap-hyderabad-1.oraclecloud.com` |
| `oci-mumbai` | Oracle India West | `objectstorage.ap-mumbai-1.oraclecloud.com` |
| `oci-singapore` | Oracle Singapore | `objectstorage.ap-singapore-1.oraclecloud.com` |
| `oci-singapore-2` | Oracle Singapore West | `objectstorage.ap-singapore-2.oraclecloud.com` |
| `oci-chennai` | Oracle Chennai: the name resolves, but no public announcement was found (11 Dec 2026) [NV] | `objectstorage.ap-chennai-1.oraclecloud.com` |
| `do-bangalore` | DigitalOcean BLR1 (the blueprint's plan) | `blr1.digitaloceanspaces.com` |
| `do-singapore` | DigitalOcean SGP1 | `sgp1.digitaloceanspaces.com` |

It also records:
- which Cloudflare data centre the connection reaches (`CMB` is Colombo);
- the provider's domain from a reverse lookup (e.g. `slt.lk`), as a check on the label.

No IP address is stored.

## How to run it

You need Python 3.10 or later and nothing else.

```bash
cd spikes/latency
python -X utf8 latency.py --network dialog-4g     # about 2 minutes
python -X utf8 latency.py --report                # table of every run so far, for RESULTS.md
```

### The mobile runs

These are the ones that decide.

1. Put a SIM of the network in a phone. Turn on mobile data and turn off the phone's Wi-Fi.
2. Turn on the phone's hotspot and connect the laptop to it, and only to it. Unplug any cable and leave the home Wi-Fi.
3. Run with a label naming the network and the signal: `dialog-4g`, `mobitel-4g`, `hutch-4g` (or `-5g`).
4. Check the "provider by reverse lookup" line. Mobile networks often show something unexpected; note what it says.
5. Do each network twice:
   - once in the day;
   - once at the evening peak, 8–10 pm Colombo time, when networks are busiest.

The hotspot adds a few milliseconds equally to every region, so the comparison stays fair.

## How to read it

- Medians within about 10 ms of each other are a tie. Then choose on other grounds: free capacity in the region, price, and the law on where data may be kept (Q20).
- The p90 matters as much as the median: it shows the slow moments people notice.
- With Cloudflare in front, guest pages come from Cloudflare's own cache (Colombo when `CMB`). The region's distance mostly affects signed-in pages, search and posting. Each such request costs a few round trips, so a 20 ms difference is roughly 50–100 ms on a page [A].
