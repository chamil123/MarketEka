"""K-0-10 latency test: how far each candidate hosting region is from a Sri Lankan connection.

Measures the time to open a TCP connection (one round trip) to a public endpoint inside each
region, many times, in a shuffled order each round so that no region gets the quiet moments.
DNS is resolved once before measuring and is not counted.

    python -X utf8 latency.py --network dialog-4g            # one run, about 2 minutes
    python -X utf8 latency.py --network dialog-4g --rounds 60
    python -X utf8 latency.py --report                       # a table of every run so far

Every run writes its samples to results/<date>_<network>.csv and adds one line per region to
results/summary.csv. Nothing personal is stored: no IP address, only the network label you give,
the Cloudflare data centre that answered (e.g. CMB is Colombo) and the provider's domain name
from the reverse lookup (e.g. slt.lk), as a check on the label.

Standard library only (Python 3.10 or later).
"""

from __future__ import annotations

import argparse
import csv
import random
import socket
import statistics
import sys
import time
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

# (key, label, host). Every host is a provider's own endpoint inside that region.
TARGETS: list[tuple[str, str, str]] = [
    ("oci-hyderabad", "Oracle Hyderabad (ap-hyderabad-1)", "objectstorage.ap-hyderabad-1.oraclecloud.com"),
    ("oci-mumbai", "Oracle Mumbai (ap-mumbai-1)", "objectstorage.ap-mumbai-1.oraclecloud.com"),
    ("oci-singapore", "Oracle Singapore (ap-singapore-1)", "objectstorage.ap-singapore-1.oraclecloud.com"),
    ("oci-singapore-2", "Oracle Singapore West (ap-singapore-2)", "objectstorage.ap-singapore-2.oraclecloud.com"),
    # Resolves, but no public announcement of a Chennai region was found (11 Dec 2026).
    ("oci-chennai", "Oracle Chennai (ap-chennai-1, not confirmed public)", "objectstorage.ap-chennai-1.oraclecloud.com"),
    ("do-bangalore", "DigitalOcean Bangalore (BLR1)", "blr1.digitaloceanspaces.com"),
    ("do-singapore", "DigitalOcean Singapore (SGP1)", "sgp1.digitaloceanspaces.com"),
]

PORT = 443
HERE = Path(__file__).resolve().parent
RESULTS = HERE / "results"
SUMMARY = RESULTS / "summary.csv"
SUMMARY_FIELDS = ["run_utc", "network", "isp_hint", "cloudflare_colo", "target", "sent", "lost",
                  "min_ms", "median_ms", "p90_ms", "max_ms", "stdev_ms"]


def resolve(host: str) -> str | None:
    try:
        return socket.getaddrinfo(host, PORT, socket.AF_INET, socket.SOCK_STREAM)[0][4][0]
    except OSError:
        return None


def connect_ms(ip: str, timeout: float) -> float | None:
    """One TCP handshake, in milliseconds; None when it fails or times out."""
    sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    sock.settimeout(timeout)
    try:
        start = time.perf_counter()
        sock.connect((ip, PORT))
        return (time.perf_counter() - start) * 1000
    except OSError:
        return None
    finally:
        sock.close()


def cloudflare_edge() -> tuple[str, str]:
    """The Cloudflare data centre this connection reaches, and the provider's domain (never the IP)."""
    try:
        with urllib.request.urlopen("https://www.cloudflare.com/cdn-cgi/trace", timeout=5) as response:
            fields = dict(line.split("=", 1) for line in response.read().decode().splitlines() if "=" in line)
    except OSError:
        return "unknown", "unknown"
    isp = "unknown"
    ip = fields.get("ip", "")
    try:
        name = socket.gethostbyaddr(ip)[0].rstrip(".") if ip else ""
        # Without a public name (common on mobile data) Windows answers with this computer's own
        # name: keep only a real domain, never the computer's name.
        if "." in name and name.split(".")[0].lower() != socket.gethostname().lower():
            isp = ".".join(name.split(".")[-2:])
    except (OSError, UnicodeError):
        pass
    return fields.get("colo", "unknown"), isp


def percentile(values: list[float], share: float) -> float:
    ordered = sorted(values)
    return ordered[min(len(ordered) - 1, max(0, round(share * len(ordered) + 0.5) - 1))]


def run(network: str, rounds: int, pause: float, timeout: float) -> None:
    RESULTS.mkdir(exist_ok=True)
    started = datetime.now(timezone.utc)
    colo, isp = cloudflare_edge()
    print(f"Network: {network} · provider by reverse lookup: {isp} · Cloudflare edge: {colo}")

    ips = {key: resolve(host) for key, _, host in TARGETS}
    for key, label, host in TARGETS:
        if ips[key] is None:
            print(f"  skipped, does not resolve: {label} ({host})")
    live = [t for t in TARGETS if ips[t[0]] is not None]

    samples: dict[str, list[float | None]] = {key: [] for key, _, _ in live}
    raw = RESULTS / f"{started:%Y%m%d-%H%M}_{network}.csv"
    with raw.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.writer(handle)
        writer.writerow(["time_utc", "round", "target", "connect_ms"])
        for number in range(1, rounds + 1):
            order = live[:]
            random.shuffle(order)
            for key, _, _ in order:
                value = connect_ms(ips[key], timeout)  # type: ignore[arg-type]
                samples[key].append(value)
                writer.writerow([datetime.now(timezone.utc).isoformat(timespec="seconds"), number, key,
                                 "" if value is None else f"{value:.1f}"])
            print(f"\r  round {number}/{rounds}", end="", flush=True)
            time.sleep(pause)
    print()

    rows = []
    for key, label, _ in live:
        ok = [v for v in samples[key] if v is not None]
        row = {
            "run_utc": started.isoformat(timespec="minutes"), "network": network, "isp_hint": isp,
            "cloudflare_colo": colo, "target": key, "sent": len(samples[key]), "lost": len(samples[key]) - len(ok),
            "min_ms": "", "median_ms": "", "p90_ms": "", "max_ms": "", "stdev_ms": "",
        }
        if ok:
            row.update({
                "min_ms": f"{min(ok):.0f}", "median_ms": f"{statistics.median(ok):.0f}",
                "p90_ms": f"{percentile(ok, 0.9):.0f}", "max_ms": f"{max(ok):.0f}",
                "stdev_ms": f"{statistics.pstdev(ok):.0f}",
            })
        rows.append((label, row))

    new_file = not SUMMARY.exists()
    with SUMMARY.open("a", newline="", encoding="utf-8") as handle:
        writer = csv.DictWriter(handle, fieldnames=SUMMARY_FIELDS)
        if new_file:
            writer.writeheader()
        writer.writerows(row for _, row in rows)

    print(f"\n{'Region':<52} {'median':>7} {'p90':>6} {'min':>6} {'lost':>5}")
    for label, row in sorted(rows, key=lambda r: float(r[1]["median_ms"] or 1e9)):
        print(f"{label:<52} {row['median_ms']:>5} ms {row['p90_ms']:>4} ms {row['min_ms']:>4} ms "
              f"{row['lost']:>2}/{row['sent']}")
    print(f"\nSamples: {raw.relative_to(HERE)} · summary: {SUMMARY.relative_to(HERE)}")


def report() -> None:
    """Median (p90) in ms for every run so far: one row per run, one column per region."""
    if not SUMMARY.exists():
        sys.exit("No runs yet.")
    with SUMMARY.open(encoding="utf-8") as handle:
        rows = list(csv.DictReader(handle))
    keys = [key for key, _, _ in TARGETS]
    runs: dict[tuple[str, str, str, str], dict[str, str]] = {}
    for row in rows:
        cell = f"{row['median_ms']} ({row['p90_ms']})" if row["median_ms"] else "failed"
        runs.setdefault((row["run_utc"], row["network"], row["isp_hint"], row["cloudflare_colo"]), {})[row["target"]] = cell
    print("| Run (UTC) | Network | Provider | Cloudflare edge | " + " | ".join(keys) + " |")
    print("|---|---|---|---|" + "---|" * len(keys))
    for (when, network, isp, colo), cells in runs.items():
        print(f"| {when} | {network} | {isp} | {colo} | " + " | ".join(cells.get(k, "—") for k in keys) + " |")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--network", help="label for this connection, e.g. dialog-4g, mobitel-4g, hutch-4g, slt-fibre")
    parser.add_argument("--rounds", type=int, default=40, help="handshakes per region (default 40)")
    parser.add_argument("--pause", type=float, default=1.0, help="seconds between rounds (default 1)")
    parser.add_argument("--timeout", type=float, default=3.0, help="seconds before a handshake counts as lost")
    parser.add_argument("--report", action="store_true", help="print a table of every run so far")
    args = parser.parse_args()
    if args.report:
        report()
    elif args.network:
        run(args.network.strip().lower().replace(" ", "-"), args.rounds, args.pause, args.timeout)
    else:
        parser.error("give --network LABEL, or --report")


if __name__ == "__main__":
    main()
