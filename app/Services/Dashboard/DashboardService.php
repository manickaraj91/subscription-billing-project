<?php

namespace App\Services\Dashboard;

use App\Models\Customer;
use App\Models\Subscription;
use App\Support\Money;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class DashboardService
{
  private const TOP_N = 5;
  private const TREND_DAYS = 30;

  public function __construct(private readonly DashboardCache $cache) {}

  public function build(): array
  {
    $merchantId = Tenant::id();
    $today = CarbonImmutable::now('UTC')->startOfDay();
    $monthStart = $today->startOfMonth();
    $daysInMonth = $monthStart->daysInMonth;
    $elapsed = $today->day;

    $prevStart = $monthStart->subMonthNoOverflow();
    $prevWindowEnd = $prevStart->addDays(min($elapsed, $prevStart->daysInMonth));

    $closedMtd = $this->cache->remember(
      $merchantId,
      'closed_mtd',
      $today,
      fn() => $this->sumByCustomer($merchantId, $monthStart, $today)
    );

    $closedPrevWindow = $this->cache->remember(
      $merchantId,
      'closed_prev_window',
      $today,
      fn() => $this->sumByCustomer($merchantId, $prevStart, $prevWindowEnd)
    );

    $closedTrend = $this->cache->remember(
      $merchantId,
      'closed_trend',
      $today,
      fn() => $this->dailyTotals($merchantId, $today->subDays(self::TREND_DAYS - 1), $today)
    );

    $liveToday = $this->liveTotalsByCustomer($merchantId, $today);
    $mtd = $this->mergeSums($closedMtd, $liveToday);

    $plans = $this->cache->remember(
      $merchantId,
      'current_plans',
      null,
      fn() => $this->currentPlans()
    );

    arsort($mtd);
    $topIds = array_keys(array_slice($mtd, 0, self::TOP_N, true));

    $drops = [];
    foreach ($closedPrevWindow as $customerId => $previous) {
      $current = $mtd[$customerId] ?? 0;

      if ($previous > 0 && $current * 2 < $previous) {
        $drops[$customerId] = ['previous' => $previous, 'current' => $current];
      }
    }

    // Cycle totals cover subscribed customers only, so usage and allowance are comparable.
    $subscribedUsed = 0;
    foreach (array_keys($plans) as $customerId) {
      $subscribedUsed += $mtd[$customerId] ?? 0;
    }
    $totalAllowance = (int) array_sum(array_column($plans, 'included_units'));

    $overage = '0';
    $overCount = 0;

    foreach ($plans as $customerId => $plan) {
      $used = $mtd[$customerId] ?? 0;
      $projected = (int) Money::prorate((string) $used, $daysInMonth, $elapsed, 0);
      $excess = max(0, $projected - $plan['included_units']);

      if ($excess > 0 && $plan['overage_unit_price'] !== null) {
        $overage = Money::add(
          $overage,
          Money::roundHalfUp(Money::mul((string) $excess, $plan['overage_unit_price']), 2)
        );
        $overCount++;
      }
    }

    $names = $this->customerNames(array_values(array_unique(array_merge(
      $topIds,
      array_keys($drops),
      array_keys($plans),
    ))));

    $trend = [];
    $liveTodayTotal = array_sum($liveToday);

    for ($i = self::TREND_DAYS - 1; $i >= 0; $i--) {
      $date = $today->subDays($i)->toDateString();

      $trend[] = [
        'date' => $date,
        'quantity' => $i === 0 ? $liveTodayTotal : ($closedTrend[$date] ?? 0),
      ];
    }

    return [
      'as_of' => CarbonImmutable::now('UTC')->toIso8601String(),
      'month' => [
        'start' => $monthStart->toDateString(),
        'days_elapsed' => $elapsed,
        'days_in_month' => $daysInMonth,
      ],
      'current_cycle' => [
        'used' => $subscribedUsed,
        'allowance' => $totalAllowance,
        'percent' => $totalAllowance > 0 ? (int) round($subscribedUsed * 100 / $totalAllowance) : 0,
      ],
      'plan_counts' => array_count_values(array_column($plans, 'plan_code')),
      'top_customers' => array_map(function (int $id) use ($mtd, $plans, $names) {
        $allowance = isset($plans[$id]) ? (int) $plans[$id]['included_units'] : null;

        return [
          'customer' => $names[$id] ?? null,
          'usage' => $mtd[$id],
          'allowance' => $allowance,
          'percent_of_allowance' => $allowance ? (int) round($mtd[$id] * 100 / $allowance) : null,
        ];
      }, $topIds),
      'projected_overage' => [
        'amount' => Money::roundHalfUp($overage, 2),
        'customers_over_allowance' => $overCount,
        'method' => 'straight-line projection of month-to-date usage against the current plan',
      ],
      'current_plans' => array_values(array_map(fn(int $id, array $plan) => [
        'customer' => $names[$id] ?? null,
        'subscription_id' => $plan['subscription_id'],
        'plan_code' => $plan['plan_code'],
      ], array_keys($plans), $plans)),
      'usage_drops' => array_values(array_map(fn(int $id, array $drop) => [
        'customer' => $names[$id] ?? null,
        'previous_window' => $drop['previous'],
        'current' => $drop['current'],
      ], array_keys($drops), $drops)),
      'daily_trend' => $trend,
    ];
  }

  /** Sums usage per customer for [from, to). Pooled across metrics. */
  private function sumByCustomer(int $merchantId, CarbonImmutable $from, CarbonImmutable $to): array
  {
    return DB::table('daily_usage_aggregates')
      ->where('merchant_id', $merchantId)
      ->where('usage_date', '>=', $from->toDateString())
      ->where('usage_date', '<', $to->toDateString())
      ->groupBy('customer_id')
      ->selectRaw('customer_id, SUM(total_quantity) AS qty')
      ->pluck('qty', 'customer_id')
      ->map(fn($qty) => (int) $qty)
      ->all();
  }

  /** Sums closed-day usage per date for [from, to). */
  private function dailyTotals(int $merchantId, CarbonImmutable $from, CarbonImmutable $to): array
  {
    return DB::table('daily_usage_aggregates')
      ->where('merchant_id', $merchantId)
      ->where('usage_date', '>=', $from->toDateString())
      ->where('usage_date', '<', $to->toDateString())
      ->groupBy('usage_date')
      ->selectRaw('usage_date, SUM(total_quantity) AS qty')
      ->pluck('qty', 'usage_date')
      ->map(fn($qty) => (int) $qty)
      ->all();
  }

  /** Today's events, read straight from the raw table. Uses the (merchant_id, occurred_at) index. */
  private function liveTotalsByCustomer(int $merchantId, CarbonImmutable $today): array
  {
    return DB::table('usage_events')
      ->where('merchant_id', $merchantId)
      ->where('occurred_at', '>=', $today->format('Y-m-d H:i:s'))
      ->where('occurred_at', '<', $today->addDay()->format('Y-m-d H:i:s'))
      ->groupBy('customer_id')
      ->selectRaw('customer_id, SUM(quantity) AS qty')
      ->pluck('qty', 'customer_id')
      ->map(fn($qty) => (int) $qty)
      ->all();
  }

  /** Current open plan period for each active subscription, keyed by customer ID. */
  private function currentPlans(): array
  {
    return Subscription::query()
      ->active()
      ->with('currentPeriod.plan')
      ->get()
      ->filter(fn(Subscription $s) => $s->currentPeriod !== null)
      ->mapWithKeys(function (Subscription $s) {
        $period = $s->currentPeriod;

        return [$s->customer_id => [
          'subscription_id' => $s->id,
          'plan_code' => $period->plan?->code ?? 'unknown',
          'included_units' => (int) $period->included_units_snapshot,
          'base_price' => (string) $period->base_price_snapshot,
          'overage_unit_price' => $period->overage_unit_price_snapshot === null
            ? null
            : (string) $period->overage_unit_price_snapshot,
        ]];
      })
      ->all();
  }

  private function customerNames(array $ids): array
  {
    if ($ids === []) {
      return [];
    }

    return Customer::query()
      ->whereIn('id', $ids)
      ->get(['id', 'external_id', 'name'])
      ->mapWithKeys(fn(Customer $c) => [$c->id => [
        'external_id' => $c->external_id,
        'name' => $c->name,
      ]])
      ->all();
  }

  private function mergeSums(array ...$maps): array
  {
    $out = [];

    foreach ($maps as $map) {
      foreach ($map as $key => $value) {
        $out[$key] = ($out[$key] ?? 0) + $value;
      }
    }

    return $out;
  }
}
