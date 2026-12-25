<?php

namespace Tests\Feature;

use App\Exceptions\ConflictException;
use App\Exceptions\BusinessException;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\InvoiceGenerator;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class InvoiceGenerationTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private function plan(string $code, string $base, int $units, ?string $overage = '0.0300'): Plan
  {
    return Plan::factory()->create([
      'merchant_id' => $this->merchant->id,
      'code' => $code,
      'base_price' => $base,
      'included_units' => $units,
      'overage_unit_price' => $overage,
    ]);
  }

  private function subscribeAt(Plan $plan, string $at): Subscription
  {
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    return app(SubscriptionService::class)->subscribe(
      $customer->id,
      $plan->id,
      CarbonImmutable::parse($at, 'UTC'),
    );
  }

  private function addUsage(Subscription $subscription, string $date, int $quantity): void
  {
    DB::table('daily_usage_aggregates')->insert([
      'merchant_id' => $this->merchant->id,
      'customer_id' => $subscription->customer_id,
      'usage_date' => $date,
      'metric' => 'api_calls',
      'total_quantity' => $quantity,
      'event_count' => 1,
      'created_at' => now(),
      'updated_at' => now(),
    ]);
  }

  /** Marks every day in the range as aggregated, as the Phase 6 job would. */
  private function markAggregated(string $from, string $to): void
  {
    $day = CarbonImmutable::parse($from, 'UTC');
    $end = CarbonImmutable::parse($to, 'UTC');

    while ($day->lte($end)) {
      DB::table('usage_aggregation_runs')->insert([
        'merchant_id' => $this->merchant->id,
        'usage_date' => $day->toDateString(),
        'status' => 'completed',
        'attempts' => 1,
        'created_at' => now(),
        'updated_at' => now(),
      ]);

      $day = $day->addDay();
    }
  }

  private function generate(Subscription $subscription, string $month): array
  {
    return app(InvoiceGenerator::class)->generate(
      $subscription->id,
      CarbonImmutable::parse($month, 'UTC'),
    );
  }

  public function test_generates_invoice_with_base_fee_and_overage(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), '2025-01-01');
    $this->addUsage($subscription, '2025-01-10', 1183);
    $this->markAggregated('2025-01-01', '2025-01-31');

    [$invoice, $created] = $this->generate($subscription, '2025-01-01');

    $this->assertTrue($created);
    $this->assertSame('34.49', $invoice->total);
    $this->assertSame('34.49', $invoice->subtotal);
    $this->assertSame(2, $invoice->lines()->count());
    $this->assertSame(183, (int) $invoice->lines()->where('line_type', 'overage')->value('units'));
  }

  public function test_regenerating_returns_the_existing_invoice_without_duplicating_lines(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), '2025-01-01');
    $this->addUsage($subscription, '2025-01-10', 1183);
    $this->markAggregated('2025-01-01', '2025-01-31');

    [$first] = $this->generate($subscription, '2025-01-01');
    [$second, $created] = $this->generate($subscription, '2025-01-01');

    $this->assertFalse($created);
    $this->assertSame($first->id, $second->id);
    $this->assertSame(1, DB::table('invoices')->count());
    $this->assertSame(2, DB::table('invoice_lines')->count());
  }

  public function test_refuses_to_invoice_when_usage_aggregation_is_incomplete(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), '2025-01-01');
    $this->markAggregated('2025-01-01', '2025-01-30'); // January 31 is missing

    $this->expectException(ConflictException::class);

    try {
      $this->generate($subscription, '2025-01-01');
    } finally {
      $this->assertSame(0, DB::table('invoices')->count());
    }
  }

  public function test_open_billing_period_cannot_be_invoiced(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), now()->subDay()->toIso8601String());

    $this->expectException(BusinessException::class);

    $this->generate($subscription, now()->format('Y-m'));
  }

  public function test_mid_month_plan_change_bills_each_segment_at_its_own_price(): void
  {
    $starter = $this->plan('starter', '29.00', 1000);
    $growth = $this->plan('growth', '99.00', 10000);

    $subscription = $this->subscribeAt($starter, '2025-01-01');
    app(SubscriptionService::class)->changePlan(
      $subscription->id,
      $growth->id,
      CarbonImmutable::parse('2025-01-16', 'UTC'),
    );

    $this->addUsage($subscription, '2025-01-05', 400);
    $this->addUsage($subscription, '2025-01-20', 5000);
    $this->markAggregated('2025-01-01', '2025-01-31');

    [$invoice] = $this->generate($subscription, '2025-01-01');

    $this->assertSame('65.13', $invoice->total);
    $this->assertSame(2, $invoice->lines()->where('line_type', 'base_fee')->count());
    $this->assertSame(0, $invoice->lines()->where('line_type', 'overage')->count());
  }

  public function test_subscription_started_mid_month_is_prorated_and_needs_only_covered_days(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), '2025-01-16');
    $this->markAggregated('2025-01-16', '2025-01-31');

    [$invoice] = $this->generate($subscription, '2025-01-01');

    $this->assertSame('14.97', $invoice->total);
  }

  public function test_february_is_prorated_against_its_28_day_count(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), '2025-02-15');
    $this->markAggregated('2025-02-15', '2025-02-28');

    [$invoice] = $this->generate($subscription, '2025-02-01');

    // 14 of 28 days: 29 × 14 / 28 = 14.50, not 13.09 (which would use 31 days).
    $this->assertSame('14.50', $invoice->total);
  }

  public function test_cannot_invoice_another_merchants_subscription(): void
  {
    // Build the foreign subscription inside the other merchant's tenant context.
    $this->actAs($this->otherMerchant);

    $foreignPlan = Plan::factory()->create(['merchant_id' => $this->otherMerchant->id]);
    $foreignCustomer = Customer::factory()->create(['merchant_id' => $this->otherMerchant->id]);

    $foreign = app(SubscriptionService::class)->subscribe(
      $foreignCustomer->id,
      $foreignPlan->id,
      CarbonImmutable::parse('2025-01-01', 'UTC'),
    );

    // Switch back to the acting merchant. Its scope must not see the other merchant's subscription.
    $this->actAs($this->merchant);

    $this->expectException(ModelNotFoundException::class);

    $this->generate($foreign, '2025-01-01');
  }

  public function test_command_generates_invoices_for_all_active_merchants_and_is_rerunnable(): void
  {
    $subscription = $this->subscribeAt($this->plan('starter', '29.00', 1000), '2025-01-01');
    $this->markAggregated('2025-01-01', '2025-01-31');

    $this->artisan('billing:invoices', ['month' => '2025-01'])->assertSuccessful();
    $this->artisan('billing:invoices', ['month' => '2025-01'])->assertSuccessful();

    $this->assertSame(1, DB::table('invoices')->where('subscription_id', $subscription->id)->count());
  }
}
