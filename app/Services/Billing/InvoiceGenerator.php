<?php

namespace App\Services\Billing;

use App\Exceptions\BusinessException;
use App\Exceptions\ConflictException;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Subscription;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvoiceGenerator
{
  /**
   * Creates the invoice for one subscription and one UTC calendar month.
   *
   * Returns [Invoice, created]. If an invoice already exists for this subscription and month,
   * it is returned unchanged and created is false.
   *
   * @return array{0: Invoice, 1: bool}
   */
  public function generate(int $subscriptionId, CarbonImmutable $month): array
  {
    Tenant::current();

    $monthStart = $month->utc()->startOfMonth()->startOfDay();
    $monthEnd = $monthStart->addMonth();
    $daysInPeriod = $monthStart->daysInMonth;

    if ($monthEnd->greaterThan(CarbonImmutable::now('UTC'))) {
      throw new BusinessException('This billing period has not ended yet.', 422);
    }

    return DB::transaction(function () use ($subscriptionId, $monthStart, $monthEnd, $daysInPeriod) {
      // The row lock serializes concurrent generation for the same subscription.
      // The unique index on (subscription_id, period_start) is the backstop.
      $subscription = Subscription::query()
        ->with('planPeriods.plan')
        ->lockForUpdate()
        ->findOrFail($subscriptionId);

      $existing = Invoice::query()
        ->where('subscription_id', $subscription->id)
        ->where('period_start', $monthStart->toDateString())
        ->first();

      if ($existing !== null) {
        return [$existing, false];
      }

      $segments = $this->segmentsFor($subscription, $monthStart, $monthEnd);

      if ($segments === []) {
        throw new BusinessException('No plan was active during this billing period.', 422);
      }

      $this->assertUsageAggregated($subscription->merchant_id, $segments);

      if (count(array_unique(array_column($segments, 'currency'))) > 1) {
        throw new BusinessException('A subscription cannot bill in two currencies in one period.', 422);
      }

      $result = BillingCalculator::calculate($segments, $daysInPeriod);

      $invoice = Invoice::create([
        'merchant_id' => $subscription->merchant_id,
        'customer_id' => $subscription->customer_id,
        'subscription_id' => $subscription->id,
        'invoice_number' => sprintf(
          'INV-%d-%s-%d',
          $subscription->merchant_id,
          $monthStart->format('Ym'),
          $subscription->id
        ),
        'period_start' => $monthStart->toDateString(),
        'period_end' => $monthEnd->subDay()->toDateString(),
        'currency' => $segments[0]['currency'],
        'subtotal' => $result['subtotal'],
        'total' => $result['total'],
        'status' => Invoice::STATUS_ISSUED,
        'issued_at' => CarbonImmutable::now('UTC'),
      ]);

      foreach ($result['lines'] as $line) {
        InvoiceLine::create(['invoice_id' => $invoice->id] + $line);
      }

      return [$invoice, true];
    });
  }

  /**
   * Builds one segment per plan period that overlaps the month.
   *
   * A plan change on date X belongs to the new plan: the old period covers dates before X,
   * and the new period covers X onward. Prices come from the period's snapshots, so later
   * plan edits never change past invoices.
   */
  private function segmentsFor(Subscription $subscription, CarbonImmutable $monthStart, CarbonImmutable $monthEnd): array
  {
    $segments = [];

    foreach ($subscription->planPeriods as $period) {
      $from = CarbonImmutable::instance($period->effective_from)->utc()->startOfDay();
      $to = $period->effective_to
        ? CarbonImmutable::instance($period->effective_to)->utc()->startOfDay()
        : $monthEnd;

      $start = $from->max($monthStart);
      $endExclusive = $to->min($monthEnd);
      $days = (int) $start->diffInDays($endExclusive, false);

      if ($days <= 0) {
        continue;
      }

      $usage = (int) DB::table('daily_usage_aggregates')
        ->where('merchant_id', $subscription->merchant_id)
        ->where('customer_id', $subscription->customer_id)
        ->where('usage_date', '>=', $start->toDateString())
        ->where('usage_date', '<', $endExclusive->toDateString())
        ->sum('total_quantity');

      $segments[] = [
        'plan_period_id' => $period->id,
        'plan_code' => $period->plan?->code ?? 'unknown',
        'start' => $start->toDateString(),
        'end' => $endExclusive->subDay()->toDateString(),
        'days' => $days,
        'currency' => $period->currency,
        'base_price' => (string) $period->base_price_snapshot,
        'included_units' => (int) $period->included_units_snapshot,
        'overage_unit_price' => $period->overage_unit_price_snapshot === null
          ? null
          : (string) $period->overage_unit_price_snapshot,
        'usage' => $usage,
      ];
    }

    return $segments;
  }

  /**
   * Refuses to invoice until every day the subscription covered has a completed
   * aggregation run. Otherwise the invoice could silently miss usage.
   */
  private function assertUsageAggregated(int $merchantId, array $segments): void
  {
    $from = min(array_column($segments, 'start'));
    $to = max(array_column($segments, 'end'));

    $expectedDays = (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;

    $completed = DB::table('usage_aggregation_runs')
      ->where('merchant_id', $merchantId)
      ->where('status', 'completed')
      ->whereBetween('usage_date', [$from, $to])
      ->count();

    if ($completed < $expectedDays) {
      throw new ConflictException(
        "Usage aggregation is incomplete for {$from} to {$to}. Run usage:aggregate first."
      );
    }
  }
}
