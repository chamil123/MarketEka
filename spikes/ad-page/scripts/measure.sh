#!/usr/bin/env bash
# Builds the prototype in one configuration, weighs the ad page, and runs
# Lighthouse (mobile, simulated slow 4G, 4x CPU slowdown) RUNS times per page.
# Usage: scripts/measure.sh <label> [INLINE_CSS=0|1] [WEBFONT=0|1]
#   e.g. scripts/measure.sh inline 1 0
set -euo pipefail
cd "$(dirname "$0")/.."
LABEL=$1; export INLINE_CSS=${2:-0}; export WEBFONT=${3:-0}
RUNS=${RUNS:-3}; PORT=${PORT:-3100}
PAGES=${PAGES:-"si/ad/kadawatha-perch-12-idama-1002 ta/ad/kandy-3-arai-veedu-vadagaikku-1003 en/ad/toyota-axio-g-grade-2017-1001"}
export CHROME_PATH=${CHROME_PATH:-"/c/Program Files/Google/Chrome/Application/chrome.exe"}
mkdir -p results

if curl -s -o /dev/null "http://127.0.0.1:$PORT/"; then
  echo "port $PORT is already in use; stop that server first" >&2; exit 1
fi

npm run build >/dev/null
# Start node directly (not through npx) so that killing $SERVER stops the server.
node node_modules/next/dist/bin/next start -p "$PORT" >"results/server-$LABEL.log" 2>&1 &
SERVER=$!
trap 'kill $SERVER 2>/dev/null || true' EXIT
for i in $(seq 1 30); do curl -sf -o /dev/null "http://127.0.0.1:$PORT/en" && break; sleep 1; done

for p in $PAGES; do
  lang=${p%%/*}
  node scripts/weigh.mjs "http://127.0.0.1:$PORT/$p" > "results/weigh-$LABEL-$lang.txt"
  # Guard against measuring a stale server: the stylesheet must exist (or be inlined).
  if grep -q "  css      0.0 KB" "results/weigh-$LABEL-$lang.txt"; then
    echo "stylesheet missing on $p; aborting" >&2; exit 1
  fi
  for run in $(seq 1 "$RUNS"); do
    npx --yes lighthouse@13.6.0 "http://127.0.0.1:$PORT/$p" --quiet --chrome-flags="--headless=new" \
      --only-categories=performance,accessibility,seo,best-practices \
      --output=json --output-path="results/lh-$LABEL-$lang-$run.json" >/dev/null 2>&1
  done
done
echo "done: $LABEL"
