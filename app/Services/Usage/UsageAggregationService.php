<?php

namespace App\Services\Usage;

use App\Events\UsageAggregationCompleted;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class UsageAggregationService
{
  private const RUNS = 'usage_aggregation_runs';
  private const CHUNKS = 'usage_aggregation_chunks';
  private const DAILY = 'daily_usage_aggregates';

  // Microsecond precision. Keyset cursors break if this is truncated.
  private const TS = 'Y-m-d H:i:s.u';

  /**
   * Aggregates one UTC day for one merchant.
   *
   * Returns 'completed', or 'skipped' when another worker is actively running this day.
   */
  public function aggregate(int $merchantId, CarbonImmutable $day): string
  {
    $day = $day->utc()->startOfDay();
    $usageDate = $day->format('Y-m-d');
    $now = CarbonImmutable::now('UTC')->format(self::TS);

    // The unique key (merchant_id, usage_date) makes this safe under concurrency.
    DB::table(self::RUNS)->insertOrIgnore([
      'merchant_id' => $merchantId,
      'usage_date' => $usageDate,
      'status' => 'pending',
      'attempts' => 0,
      'created_at' => $now,
      'updated_at' => $now,
    ]);

    $runId = (int) DB::table(self::RUNS)
      ->where('merchant_id', $merchantId)
      ->where('usage_date', $usageDate)
      ->value('id');

    $claim = $this->claim($runId);

    if ($claim === null) {
      return 'skipped';
    }

    try {
      $this->ingestChunks($claim, $day, $day->addDay());
      $this->finalize($claim);
    } catch (Throwable $e) {
      // Guarded by attempts, so a stale attempt cannot overwrite a newer one's state.
      DB::table(self::RUNS)
        ->where('id', $runId)
        ->where('attempts', $claim->attempts)
        ->update([
          'status' => 'failed',
          'error' => Str::limit($e->getMessage(), 2000),
          'finished_at' => CarbonImmutable::now('UTC')->format(self::TS),
          'updated_at' => CarbonImmutable::now('UTC')->format(self::TS),
        ]);

      throw $e;
    }

    event(new UsageAggregationCompleted($merchantId, $usageDate));

    return 'completed';
  }

  /**
   * Decides whether this attempt starts a new cycle or resumes an interrupted one.
   * Runs under a row lock, so two workers cannot both claim the same run.
   */
  private function claim(int $runId): ?object
  {
    return DB::transaction(function () use ($runId) {
      $run = DB::table(self::RUNS)->where('id', $runId)->lockForUpdate()->first();
      $now = CarbonImmutable::now('UTC');

      $staleBefore = $now->subSeconds((int) config('usage.aggregation_stale_seconds'));

      // Another worker is active and not stale: leave it alone.
      if (
        $run->status === 'running'
        && $run->started_at !== null
        && CarbonImmutable::parse($run->started_at, 'UTC')->greaterThan($staleBefore)
      ) {
        return null;
      }

      // A finished or never-started run begins a new cycle: old chunks are discarded
      // and a new cutoff is set, so late events inside the window are picked up.
      // An interrupted run resumes: its chunks and cutoff are kept, so nothing is counted twice.
      $startsNewCycle = $run->status === 'completed' || $run->cutoff_at === null;

      if ($startsNewCycle) {
        DB::table(self::CHUNKS)->where('run_id', $runId)->delete();
        $cutoff = $now->subSeconds((int) config('usage.aggregation_lag_seconds'))->format(self::TS);
      } else {
        $cutoff = $run->cutoff_at;
      }

      $attempts = (int) $run->attempts + 1;

      DB::table(self::RUNS)->where('id', $runId)->update([
        'status' => 'running',
        'attempts' => $attempts,
        'cutoff_at' => $cutoff,
        'started_at' => $now->format(self::TS),
        'finished_at' => null,
        'error' => null,
        'last_chunk_index' => null,
        'updated_at' => $now->format(self::TS),
      ]);

      return (object) [
        'id' => $runId,
        'merchant_id' => (int) $run->merchant_id,
        'usage_date' => $run->usage_date,
        'cutoff' => $cutoff,
        'attempts' => $attempts,
      ];
    });
  }

  /**
   * Stores partial totals chunk by chunk. Chunks already stored by an earlier attempt are
   * skipped, never recomputed or added again.
   */
  private function ingestChunks(object $run, CarbonImmutable $start, CarbonImmutable $end): void
  {
    $size = (int) config('usage.aggregation_chunk_size');
    $startTs = $start->format(self::TS);
    $endTs = $end->format(self::TS);

    $index = 0;
    $cursorAt = null;
    $cursorId = 0;

    while (true) {
      // Read with DB::table, not the model: the model's datetime cast would drop microseconds
      // from the cursor, and that would skip or repeat events at chunk boundaries.
      $stored = DB::table(self::CHUNKS)
        ->where('run_id', $run->id)
        ->where('chunk_index', $index)
        ->first(['event_count', 'last_event_id', 'last_occurred_at']);

      if ($stored !== null) {
        $cursorAt = $stored->last_occurred_at;
        $cursorId = (int) $stored->last_event_id;
        $index++;

        if ((int) $stored->event_count < $size) {
          break;
        }

        continue;
      }

      $rows = DB::table('usage_events')
        ->select(['id', 'occurred_at', 'customer_id', 'metric', 'quantity'])
        ->where('merchant_id', $run->merchant_id)
        ->where('occurred_at', '>=', $startTs)
        ->where('occurred_at', '<', $endTs)
        ->where('received_at', '<=', $run->cutoff)
        ->when($cursorAt !== null, function ($query) use ($cursorAt, $cursorId) {
          $query->where(function ($q) use ($cursorAt, $cursorId) {
            $q->where('occurred_at', '>', $cursorAt)
              ->orWhere(fn($q2) => $q2->where('occurred_at', $cursorAt)->where('id', '>', $cursorId));
          });
        })
        ->orderBy('occurred_at')
        ->orderBy('id')
        ->limit($size)
        ->get();

      if ($rows->isEmpty()) {
        break;
      }

      $grouped = [];

      foreach ($rows as $row) {
        $key = $row->customer_id . '|' . $row->metric;

        $grouped[$key] ??= [
          'customer_id' => (int) $row->customer_id,
          'metric' => $row->metric,
          'quantity' => 0,
          'events' => 0,
        ];

        $grouped[$key]['quantity'] += (int) $row->quantity;
        $grouped[$key]['events']++;
      }

      $first = $rows->first();
      $last = $rows->last();

      DB::table(self::CHUNKS)->insertOrIgnore([
        'run_id' => $run->id,
        'chunk_index' => $index,
        'first_event_id' => (int) $first->id,
        'last_event_id' => (int) $last->id,
        'last_occurred_at' => $last->occurred_at,
        'event_count' => $rows->count(),
        'totals' => json_encode(array_values($grouped), JSON_THROW_ON_ERROR),
        'created_at' => CarbonImmutable::now('UTC')->format(self::TS),
      ]);

      $cursorAt = $last->occurred_at;
      $cursorId = (int) $last->id;

      DB::table(self::RUNS)->where('id', $run->id)->update([
        'last_chunk_index' => $index,
        'updated_at' => CarbonImmutable::now('UTC')->format(self::TS),
      ]);

      $index++;

      if ($rows->count() < $size) {
        break;
      }
    }
  }

  /**
   * Replaces the day's aggregates with totals summed from all chunks, in one transaction.
   * Replacing (not incrementing) makes this idempotent: running it twice gives the same result.
   */
  private function finalize(object $run): void
  {
    DB::transaction(function () use ($run) {
      $current = DB::table(self::RUNS)
        ->where('id', $run->id)
        ->lockForUpdate()
        ->first(['status', 'attempts']);

      // Another attempt took over while this one was running. Abort and leave its state alone.
      if ($current->status !== 'running' || (int) $current->attempts !== $run->attempts) {
        throw new RuntimeException('Aggregation run was taken over by another attempt; aborting finalize.');
      }

      $totals = [];

      DB::table(self::CHUNKS)
        ->where('run_id', $run->id)
        ->orderBy('chunk_index')
        ->chunk(100, function ($chunks) use (&$totals) {
          foreach ($chunks as $chunk) {
            foreach (json_decode($chunk->totals, true, 512, JSON_THROW_ON_ERROR) as $row) {
              $key = $row['customer_id'] . '|' . $row['metric'];

              $totals[$key] ??= [
                'customer_id' => $row['customer_id'],
                'metric' => $row['metric'],
                'quantity' => 0,
                'events' => 0,
              ];

              $totals[$key]['quantity'] += $row['quantity'];
              $totals[$key]['events'] += $row['events'];
            }
          }
        });

      // Replace the whole day. An empty day correctly leaves no rows behind.
      DB::table(self::DAILY)
        ->where('merchant_id', $run->merchant_id)
        ->where('usage_date', $run->usage_date)
        ->delete();

      $now = CarbonImmutable::now('UTC')->format(self::TS);

      foreach (array_chunk(array_values($totals), 500) as $batch) {
        DB::table(self::DAILY)->insert(array_map(fn(array $t) => [
          'merchant_id' => $run->merchant_id,
          'customer_id' => $t['customer_id'],
          'usage_date' => $run->usage_date,
          'metric' => $t['metric'],
          'total_quantity' => $t['quantity'],
          'event_count' => $t['events'],
          'created_at' => $now,
          'updated_at' => $now,
        ], $batch));
      }

      DB::table(self::RUNS)->where('id', $run->id)->update([
        'status' => 'completed',
        'finished_at' => $now,
        'error' => null,
        'updated_at' => $now,
      ]);

      DB::table(self::CHUNKS)->where('run_id', $run->id)->delete();
    });
  }
}
