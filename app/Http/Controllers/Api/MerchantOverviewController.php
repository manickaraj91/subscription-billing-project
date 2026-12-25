<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Subscription;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantOverviewController extends Controller
{
  public function subscriptions(): JsonResponse
  {
    $page = Subscription::query()
      ->with(['customer:id,name,external_id,email', 'currentPeriod.plan:id,code,name'])
      ->orderByDesc('id')
      ->paginate(25);

    return response()->json([
      'data' => $page->getCollection()->map(fn(Subscription $s) => [
        'id' => $s->id,
        'status' => $s->status,
        'started_at' => $s->started_at?->toIso8601String(),
        'customer' => $s->customer ? [
          'id' => $s->customer->id,
          'name' => $s->customer->name,
          'external_id' => $s->customer->external_id,
          'email' => $s->customer->email,
        ] : null,
        'plan_code' => $s->currentPeriod?->plan?->code,
        'plan_name' => $s->currentPeriod?->plan?->name,
        'base_price' => $s->currentPeriod?->base_price_snapshot,
        'included_units' => $s->currentPeriod?->included_units_snapshot,
      ])->values(),
      'meta' => [
        'current_page' => $page->currentPage(),
        'last_page' => $page->lastPage(),
        'total' => $page->total(),
      ],
    ]);
  }

  public function usage(Request $request): JsonResponse
  {
    $data = $request->validate([
      'month' => ['nullable', 'date_format:Y-m'],
    ]);

    $merchantId = Tenant::id();
    $start = CarbonImmutable::createFromFormat('!Y-m', $data['month'] ?? now('UTC')->format('Y-m'), 'UTC')
      ->startOfMonth();
    $end = $start->addMonth();
    $today = CarbonImmutable::now('UTC')->startOfDay();

    // Allowance per customer, from each customer's open plan period.
    $allowances = DB::table('subscription_plan_periods as p')
      ->join('subscriptions as s', 's.id', '=', 'p.subscription_id')
      ->where('s.merchant_id', $merchantId)
      ->where('s.status', 'active')
      ->whereNull('p.effective_to')
      ->get(['s.customer_id', 'p.included_units_snapshot'])
      ->keyBy('customer_id');

    // Closed days, from the aggregates table.
    $closedEnd = $end->min($today);
    $closed = DB::table('daily_usage_aggregates')
      ->where('merchant_id', $merchantId)
      ->where('usage_date', '>=', $start->toDateString())
      ->where('usage_date', '<', $closedEnd->toDateString())
      ->groupBy('customer_id')
      ->selectRaw('customer_id, SUM(total_quantity) AS qty')
      ->pluck('qty', 'customer_id')
      ->map(fn($q) => (int) $q)
      ->all();

    // Today, live from the raw events, when today falls inside the selected month.
    $liveStart = $today->max($start);
    $live = [];

    if ($liveStart->lessThan($end)) {
      $live = DB::table('usage_events')
        ->where('merchant_id', $merchantId)
        ->where('occurred_at', '>=', $liveStart->format('Y-m-d H:i:s'))
        ->where('occurred_at', '<', $end->format('Y-m-d H:i:s'))
        ->groupBy('customer_id')
        ->selectRaw('customer_id, SUM(quantity) AS qty')
        ->pluck('qty', 'customer_id')
        ->map(fn($q) => (int) $q)
        ->all();
    }

    // Merge closed and live totals per customer.
    $totals = [];
    foreach ([$closed, $live] as $map) {
      foreach ($map as $customerId => $qty) {
        $totals[$customerId] = ($totals[$customerId] ?? 0) + $qty;
      }
    }

    $names = Customer::query()
      ->whereIn('id', array_keys($totals))
      ->get(['id', 'name', 'external_id'])
      ->keyBy('id');

    $rows = collect($totals)
      ->sortDesc()
      ->map(function (int $used, int $customerId) use ($allowances, $names) {
        $customer = $names->get($customerId);
        $allowance = $allowances->has($customerId)
          ? (int) $allowances->get($customerId)->included_units_snapshot
          : null;

        return [
          'customer' => [
            'id' => $customerId,
            'name' => $customer?->name ?? '—',
            'external_id' => $customer?->external_id ?? '—',
          ],
          'used' => $used,
          'allowance' => $allowance,
          'percent' => $allowance ? (int) round($used * 100 / $allowance) : null,
        ];
      })
      ->values();

    return response()->json(['data' => [
      'month' => $start->format('Y-m'),
      'includes_today' => $liveStart->lessThan($end),
      'rows' => $rows,
    ]]);
  }
}
