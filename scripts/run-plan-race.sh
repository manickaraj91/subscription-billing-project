#!/usr/bin/env bash
# Sends N plan changes to the same subscription with the same effective time.
set -euo pipefail

PROCESSES="${1:-10}"
cd "$(dirname "$0")/.."

SUB_ID=$(php tests/Concurrency/plan_race_setup.php | tail -n1 | tr -d '[:space:]')
EFFECTIVE_AT=$(date -u -d '1 day ago' +%Y-%m-%dT%H:%M:%SZ)
echo "Subscription: $SUB_ID, effective at: $EFFECTIVE_AT"

TMP=$(mktemp -d)
for i in $(seq 1 "$PROCESSES"); do
php tests/Concurrency/plan_race.php race-test "$SUB_ID" "$EFFECTIVE_AT" >"$TMP/$i.out" 2>/dev/null &
done
wait

echo "Outcomes:"
cat "$TMP"/*.out | sort | uniq -c

echo "Periods for subscription $SUB_ID (expect 2: one closed, one open):"
mysql -u root -p"${DB_PASSWORD:?set DB_PASSWORD}" subscription_billing \
-e "SELECT plan_id, effective_from, effective_to FROM subscription_plan_periods WHERE subscription_id = $SUB_ID ORDER BY effective_from;"

rm -rf "$TMP"