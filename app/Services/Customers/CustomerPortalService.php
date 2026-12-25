<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class CustomerPortalService
{
  /** @return array{customer: Customer, subscription: ?Subscription} */
  public function profile(User $user): array
  {
    $customer = Customer::query()->findOrFail($user->customer_id);

    $subscription = Subscription::query()
      ->where('customer_id', $customer->id)
      ->active()
      ->with('currentPeriod.plan')
      ->first();

    return ['customer' => $customer, 'subscription' => $subscription];
  }

  public function invoices(User $user, int $perPage = 12): LengthAwarePaginator
  {
    return Invoice::query()
      ->where('customer_id', $user->customer_id)
      ->orderByDesc('period_start')
      ->paginate($perPage);
  }

  /** @return array{month: string, closed_days_only: bool, total: int, daily: list<array{date: string, quantity: int}>} */
  public function usage(User $user, CarbonImmutable $month): array
  {
    $start = $month->utc()->startOfMonth();
    $end = $start->addMonth();
    $today = CarbonImmutable::now('UTC')->startOfDay();
    $closedEnd = $end->min($today);

    $rows = DB::table('daily_usage_aggregates')
      ->where('merchant_id', $user->merchant_id)
      ->where('customer_id', $user->customer_id)
      ->where('usage_date', '>=', $start->toDateString())
      ->where('usage_date', '<', $closedEnd->toDateString())
      ->groupBy('usage_date')
      ->orderBy('usage_date')
      ->selectRaw('usage_date, SUM(total_quantity) AS qty')
      ->get();

    return [
      'month' => $start->format('Y-m'),
      'closed_days_only' => true,
      'total' => (int) $rows->sum('qty'),
      'daily' => $rows->map(fn($row) => [
        'date' => $row->usage_date,
        'quantity' => (int) $row->qty,
      ])->values()->all(),
    ];
  }
}
