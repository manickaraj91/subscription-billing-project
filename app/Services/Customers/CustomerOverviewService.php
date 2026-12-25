<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CustomerOverviewService
{
  public static function parseMonth(?string $value): CarbonImmutable
  {
    $value ??= CarbonImmutable::now('UTC')->format('Y-m');

    return CarbonImmutable::createFromFormat('!Y-m', $value, 'UTC')->startOfMonth();
  }

  /**
   * Subscription, closed-day usage for the month, and recent invoices for one customer.
   * Customer lookup is tenant-scoped, so another merchant's customer returns 404.
   */
  public function build(int $customerId, CarbonImmutable $month): array
  {
    $merchantId = Tenant::id();
    $customer = Customer::query()->findOrFail($customerId);

    $subscription = Subscription::query()
      ->where('customer_id', $customer->id)
      ->active()
      ->with('currentPeriod.plan')
      ->first();

    $period = $subscription?->currentPeriod;

    $start = $month->startOfMonth();
    $end = $start->addMonth();
    $today = CarbonImmutable::now('UTC')->startOfDay();
    $closedEnd = $end->min($today);

    $daily = DB::table('daily_usage_aggregates')
      ->where('merchant_id', $merchantId)
      ->where('customer_id', $customer->id)
      ->where('usage_date', '>=', $start->toDateString())
      ->where('usage_date', '<', $closedEnd->toDateString())
      ->groupBy('usage_date')
      ->orderBy('usage_date')
      ->selectRaw('usage_date, SUM(total_quantity) AS qty')
      ->get()
      ->map(fn($row) => ['date' => $row->usage_date, 'quantity' => (int) $row->qty])
      ->values()
      ->all();

    $total = array_sum(array_column($daily, 'quantity'));
    $allowance = $period?->included_units_snapshot !== null ? (int) $period->included_units_snapshot : null;

    $invoices = Invoice::query()
      ->where('customer_id', $customer->id)
      ->orderByDesc('period_start')
      ->limit(24)
      ->get()
      ->map(fn(Invoice $i) => [
        'id' => $i->id,
        'invoice_number' => $i->invoice_number,
        'period_start' => $i->period_start->toDateString(),
        'period_end' => $i->period_end->toDateString(),
        'currency' => $i->currency,
        'total' => $i->total,
        'status' => $i->status,
      ])
      ->values()
      ->all();

    return [
      'customer' => [
        'id' => $customer->id,
        'name' => $customer->name,
        'external_id' => $customer->external_id,
        'email' => $customer->email,
      ],
      'subscription' => $subscription ? [
        'id' => $subscription->id,
        'status' => $subscription->status,
        'started_at' => $subscription->started_at?->toIso8601String(),
        'plan_code' => $period?->plan?->code,
        'plan_name' => $period?->plan?->name,
        'base_price' => $period?->base_price_snapshot,
        'included_units' => $allowance,
      ] : null,
      'usage' => [
        'month' => $start->format('Y-m'),
        'closed_days_only' => true,
        'total' => $total,
        'allowance' => $allowance,
        'percent' => $allowance ? (int) round($total * 100 / $allowance) : null,
        'daily' => $daily,
      ],
      'invoices' => $invoices,
    ];
  }
}
