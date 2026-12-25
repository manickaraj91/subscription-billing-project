#!/usr/bin/env bash
# Generates 5,000,000 usage events for the scale-test merchant in five 1M-row batches.
set -euo pipefail
cd "$(dirname "$0")/.."
export MYSQL_PWD="${MYSQL_PWD:?set MYSQL_PWD first}"
DB=subscription_billing

M=$(mysql -u root "$DB" -N -e "SELECT id FROM merchants WHERE slug='scale-test';")
BASE=$(mysql -u root "$DB" -N -e "SELECT MIN(id) FROM customers WHERE merchant_id=$M;")
echo "merchant=$M base_customer=$BASE"

# Clear earlier scale data so re-runs don't hit duplicate event_ids.
mysql -u root "$DB" -e "DELETE FROM usage_aggregation_runs WHERE merchant_id=$M; DELETE FROM daily_usage_aggregates WHERE merchant_id=$M; DELETE FROM usage_events WHERE merchant_id=$M;"

for LO in 1 1000001 2000001 3000001 4000001; do
HI=$((LO + 999999))
echo "batch $LO to $HI ..."
mysql -u root "$DB" -e "SET SESSION cte_max_recursion_depth = 1000000; INSERT INTO usage_events (merchant_id, event_id, customer_id, metric, quantity, occurred_at, received_at) SELECT $M, CONCAT('scale_', s.n), $BASE + (s.n MOD 1000), 'api_calls', 1 + (s.n MOD 9), DATE_ADD('2026-12-01 00:00:00', INTERVAL (s.n MOD 2073600) SECOND), DATE_ADD(DATE_ADD('2026-12-01 00:00:00', INTERVAL (s.n MOD 2073600) SECOND), INTERVAL 1 MINUTE) FROM (WITH RECURSIVE seq (n) AS (SELECT $LO UNION ALL SELECT n + 1 FROM seq WHERE n < $HI) SELECT n FROM seq) AS s;"
  echo "batch $LO to $HI done"
  done

  mysql -u root "$DB" -e "SELECT COUNT(*) AS events, COUNT(DISTINCT customer_id) AS customers FROM usage_events WHERE merchant_id=$M;"