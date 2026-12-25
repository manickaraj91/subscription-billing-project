<?php

namespace App\Services\Units;

use App\Models\Subscription;
use App\Models\SubscriptionPlanPeriod;
use App\Models\UnitCycle;
use App\Models\UnitTransaction;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The only class that changes a customer's unit balance.
 *
 *   reserve() -> holds units under a row lock (pending), or records a rejection
 *   commit()  -> held becomes consumed, transaction is success, usage is recorded
 *   release() -> hold is returned, transaction is failed, balance is unchanged
 */
final class UnitLedger
{
  private const TS = 'Y-m-d H:i:s.u';

  public function cost(): int
  {
    $cost = (int) config('units.cost_per_call');

    if ($cost < 1) {
      throw new LogicException('units.cost_per_call must be a positive integer. Check config/units.php and UNITS_PER_URL_VALIDATION.');
    }

    return $cost;
  }

  /** Display only. Takes no locks and writes nothing. */
  public function summary(int $customerId): array
  {
    $cost = $this->cost();

    $subscription = Subscription::query()
      ->where('customer_id', $customerId)
      ->active()
      ->first();

    if ($subscription === null) {
      return [
        'has_subscription' => false,
        'plan_code' => null,
        'unit_cost' => $cost,
        'included' => 0,
        'consumed' => 0,
        'held' => 0,
        'remaining' => 0,
        'calls_remaining' => 0,
        'cycle_start' => null,
        'renews_on' => null,
      ];
    }

    $period = $this->openPeriod($subscription->id);
    $included = (int) ($period?->included_units_snapshot ?? 0);
    $start = $this->cycleStart($subscription->started_at, CarbonImmutable::now('UTC'));

    $cycle = UnitCycle::query()
      ->where('subscription_id', $subscription->id)
      ->where('cycle_start', $start->toDateString())
      ->first();

    $consumed = (int) ($cycle?->consumed_units ?? 0);
    $held = (int) ($cycle?->held_units ?? 0);
    $remaining = max(0, $included - $consumed - $held);

    return [
      'has_subscription' => true,
      'plan_code' => $period?->plan?->code,
      'unit_cost' => $cost,
      'included' => $included,
      'consumed' => $consumed,
      'held' => $held,
      'remaining' => $remaining,
      'calls_remaining' => intdiv($remaining, $cost),
      'cycle_start' => $start->toDateString(),
      'renews_on' => $start->addMonthNoOverflow()->toDateString(),
    ];
  }

  /**
   * Start of the renewal period containing $now, anchored to the subscription's start day.
   * Example: started Jan 31 -> cycles start Jan 31, Feb 28, Mar 31, ...
   */
  public function cycleStart(\DateTimeInterface $startedAt, CarbonImmutable $now): CarbonImmutable
  {
    $anchor = CarbonImmutable::instance($startedAt)->utc()->startOfDay();
    $today = $now->utc()->startOfDay();

    $months = (int) $anchor->diffInMonths($today, false);
    $start = $anchor->addMonthsNoOverflow($months);

    // Guard against the month arithmetic landing one period ahead of today.
    return $start->greaterThan($today) ? $start->subMonthNoOverflow() : $start;
  }

  /**
   * Places a hold for one call, or records a rejection.
   *
   * @return array{ok: bool, reason: ?string, transaction: UnitTransaction, remaining: int}
   */
  public function reserve(int $customerId, string $url): array
  {
    $cost = $this->cost();
    $now = CarbonImmutable::now('UTC');
    $merchantId = Tenant::id();

    return DB::transaction(function () use ($customerId, $url, $cost, $now, $merchantId) {
      $subscription = Subscription::query()
        ->where('customer_id', $customerId)
        ->active()
        ->lockForUpdate()
        ->first();

      if ($subscription === null) {
        $txn = $this->recordRejection(
          $merchantId,
          $customerId,
          null,
          null,
          null,
          $url,
          0,
          'No active subscription.',
        );

        return ['ok' => false, 'reason' => 'no_subscription', 'transaction' => $txn, 'remaining' => 0];
      }

      $period = $this->openPeriod($subscription->id);
      $included = (int) ($period?->included_units_snapshot ?? 0);
      $planCode = $period?->plan?->code;
      $cycleStart = $this->cycleStart($subscription->started_at, $now)->toDateString();

      DB::table('unit_cycles')->insertOrIgnore([
        'merchant_id' => $subscription->merchant_id,
        'subscription_id' => $subscription->id,
        'cycle_start' => $cycleStart,
        'included_units' => $included,
        'consumed_units' => 0,
        'held_units' => 0,
        'created_at' => $now->format(self::TS),
        'updated_at' => $now->format(self::TS),
      ]);

      $cycle = UnitCycle::query()
        ->where('subscription_id', $subscription->id)
        ->where('cycle_start', $cycleStart)
        ->lockForUpdate()
        ->firstOrFail();

      // Plan changes take effect here: the cycle always uses the current allowance.
      if ((int) $cycle->included_units !== $included) {
        $cycle->update(['included_units' => $included]);
      }

      $available = $cycle->available();

      // The conditional update is the final guard: it refuses any hold that would overspend.
      $held = $available >= $cost
        && UnitCycle::query()
        ->whereKey($cycle->id)
        ->whereRaw('consumed_units + held_units + ? <= included_units', [$cost])
        ->increment('held_units', $cost) === 1;

      if (! $held) {
        $txn = $this->recordRejection(
          $merchantId,
          $customerId,
          $subscription->id,
          $cycle->id,
          $planCode,
          $url,
          $available,
          'Insufficient units.',
        );

        return ['ok' => false, 'reason' => 'insufficient', 'transaction' => $txn, 'remaining' => $available];
      }

      $txn = UnitTransaction::query()->create([
        'merchant_id' => $subscription->merchant_id,
        'customer_id' => $customerId,
        'subscription_id' => $subscription->id,
        'unit_cycle_id' => $cycle->id,
        'plan_code' => $planCode,
        'endpoint' => config('units.endpoint'),
        'target_url' => $url,
        'units' => $cost,
        'remaining_units' => null,
        'status' => UnitTransaction::PENDING,
      ]);

      return ['ok' => true, 'reason' => null, 'transaction' => $txn, 'remaining' => $available - $cost];
    });
  }

  /** Moves held units to consumed, marks the transaction successful, and records usage. */
  public function commit(UnitTransaction $txn): int
  {
    return DB::transaction(function () use ($txn) {
      $txn = UnitTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();

      if ($txn->status !== UnitTransaction::PENDING) {
        throw new LogicException("Transaction {$txn->id} is not pending.");
      }

      $cycle = UnitCycle::query()->whereKey($txn->unit_cycle_id)->lockForUpdate()->firstOrFail();

      $cycle->update([
        'held_units' => $cycle->held_units - $txn->units,
        'consumed_units' => $cycle->consumed_units + $txn->units,
      ]);

      $remaining = $cycle->available();

      $txn->update([
        'status' => UnitTransaction::SUCCESS,
        'remaining_units' => $remaining,
        'error' => null,
      ]);

      // Same units as the plan allowance, so invoicing stays consistent.
      $now = CarbonImmutable::now('UTC')->format(self::TS);

      DB::table('usage_events')->insert([
        'merchant_id' => $txn->merchant_id,
        'event_id' => 'unit_txn_' . $txn->id,
        'customer_id' => $txn->customer_id,
        'metric' => config('units.metric'),
        'quantity' => $txn->units,
        'occurred_at' => $now,
        'received_at' => $now,
      ]);

      return $remaining;
    });
  }

  /** Returns a pending hold. Safe to call twice: only a pending transaction is changed. */
  public function release(UnitTransaction $txn, string $error): int
  {
    return DB::transaction(function () use ($txn, $error) {
      $txn = UnitTransaction::query()->whereKey($txn->id)->lockForUpdate()->firstOrFail();
      $cycle = UnitCycle::query()->whereKey($txn->unit_cycle_id)->lockForUpdate()->firstOrFail();

      if ($txn->status === UnitTransaction::PENDING) {
        $cycle->update(['held_units' => $cycle->held_units - $txn->units]);

        $txn->update([
          'status' => UnitTransaction::FAILED,
          'remaining_units' => $cycle->available(),
          'error' => Str::limit($error, 500),
        ]);
      }

      return $cycle->available();
    });
  }

  private function recordRejection(
    int $merchantId,
    int $customerId,
    ?int $subscriptionId,
    ?int $cycleId,
    ?string $planCode,
    string $url,
    int $remaining,
    string $error,
  ): UnitTransaction {
    return UnitTransaction::query()->create([
      'merchant_id' => $merchantId,
      'customer_id' => $customerId,
      'subscription_id' => $subscriptionId,
      'unit_cycle_id' => $cycleId,
      'plan_code' => $planCode,
      'endpoint' => config('units.endpoint'),
      'target_url' => $url,
      'units' => 0,
      'remaining_units' => $remaining,
      'status' => UnitTransaction::REJECTED,
      'error' => $error,
    ]);
  }

  private function openPeriod(int $subscriptionId): ?SubscriptionPlanPeriod
  {
    return SubscriptionPlanPeriod::query()
      ->with('plan')
      ->where('subscription_id', $subscriptionId)
      ->whereNull('effective_to')
      ->first();
  }
}
