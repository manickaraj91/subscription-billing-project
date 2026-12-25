<?php

return [
  // Ingestion (Phase 5)
  'rate_limit_per_minute' => (int) env('USAGE_RATE_LIMIT_PER_MINUTE', 600),
  'max_event_age_days' => (int) env('USAGE_MAX_EVENT_AGE_DAYS', 7),
  'max_future_seconds' => (int) env('USAGE_MAX_FUTURE_SECONDS', 300),

  // Aggregation (Phase 6)

  // Events per chunk. Production value is 5000.
  'aggregation_chunk_size' => (int) env('USAGE_AGGREGATION_CHUNK_SIZE', 5000),

  // Only events received at least this many seconds ago are included in a cycle.
  'aggregation_lag_seconds' => (int) env('USAGE_AGGREGATION_LAG_SECONDS', 300),

  // A run stuck in "running" longer than this is considered abandoned.
  // Must stay greater than the job timeout (600 s) so a live job is never taken over.
  'aggregation_stale_seconds' => (int) env('USAGE_AGGREGATION_STALE_SECONDS', 900),

  // The scheduler re-aggregates yesterday and this many days before, to catch late events.
  'aggregation_days_back' => (int) env('USAGE_AGGREGATION_DAYS_BACK', 3),
];
