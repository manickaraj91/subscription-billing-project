#!/usr/bin/env bash
# Fires N identical ingestion calls in parallel, all with the same event_id.
set -euo pipefail

PROCESSES="${1:-20}"
cd "$(dirname "$0")/.."

php tests/Concurrency/race_setup.php >/dev/null
EVENT_ID="race_$(uuidgen | tr -d '-' | tr 'A-Z' 'a-z')"

TMP=$(mktemp -d)
for i in $(seq 1 "$PROCESSES"); do
php tests/Concurrency/ingest_race.php race-test "$EVENT_ID" >"$TMP/$i.out" 2>/dev/null &
done
wait

echo "Outcomes:"
cat "$TMP"/*.out | sort | uniq -c

echo "Rows stored for $EVENT_ID (expect 1):"
mysql -u root -p"${DB_PASSWORD:?set DB_PASSWORD}" subscription_billing -N \
-e "SELECT COUNT(*) FROM usage_events WHERE event_id = '$EVENT_ID';"

rm -rf "$TMP"