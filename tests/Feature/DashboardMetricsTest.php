<?php

namespace Tests\Feature;

use App\Events\SubscriptionPlanChanged;
use App\Events\UsageAggregationCompleted;
use App\Listeners\InvalidateMerchantDashboardCache;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Dashboard\DashboardService;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private ?Plan $starterPlan = null;

  protected function setUp(): void
  {
    parent::setUp();
    Carbon::setTestNow(CarbonImmutable::parse('2026-12-25 12:00:00', 'UTC'));
  }

  protected function tearDown(): void
  {
    Carbon::setTestNow();
    parent::tearDown();
  }

  private function starter(): Plan
  {
    return $this->starterPlan ??= Plan::factory()->create([
      'merchant_id' => $this->merchant->id,
      'code' => 'starter',
      'base_price' => '29.00',
      'included_units' => 1000,
      'overage_unit_price' => '0.0300',
    ]);
  }

  private function customer(string $externalId, ?string $subscribedAt = null): Customer
  {
    $customer = Customer::factory()->create([
      'merchant_id' => $this->merchant->id,
      'external_id' => $externalId,
    ]);

    if ($subscribedAt !== null) {
      app(SubscriptionService::class)->subscribe(
        $customer->id,
        $this->starter()->id,
        CarbonImmutable::parse($subscribedAt, 'UTC'),
      );
    }

    return $customer;
  }

  private function usage(Customer $customer, string $date, int $quantity): void
  {
    DB::table('daily_usage_aggregates')->insert([
      'merchant_id' => $customer->merchant_id,
      'customer_id' => $customer->id,
      'usage_date' => $date,
      'metric' => 'api_calls',
      'total_quantity' => $quantity,
      'event_count' => 1,
      'created_at' => now(),
      'updated_at' => now(),
    ]);
  }

  /** A usage event received today, which the dashboard reads live. */
  private function liveToday(Customer $customer, int $quantity): void
  {
    DB::table('usage_events')->insert([
      'merchant_id' => $customer->merchant_id,
      'event_id' => 'evt_' . uniqid(),
      'customer_id' => $customer->id,
      'metric' => 'api_calls',
      'quantity' => $quantity,
      'occurred_at' => '2026-12-25 10:00:00.000000',
      'received_at' => '2026-12-25 10:00:00.000000',
    ]);
  }

  private function build(): array
  {
    return app(DashboardService::class)->build();
  }

  private function usageOf(array $data, string $externalId): int
  {
    return collect($data['top_customers'])->firstWhere('customer.external_id', $externalId)['usage'];
  }

  /**
   * Shared fixture, so each test reads the same numbers:
   * - cust_a: 800 closed on Dec 1, plus 50 live today = 850 month-to-date. Subscribed on Starter.
   * - cust_b: 1200 closed on Dec 2 = 1200 month-to-date. Subscribed on Starter.
   * - cust_c: 600 in November only. No subscription.
   */
  private function seedFixture(): array
  {
    $a = $this->customer('cust_a', '2026-11-01');
    $b = $this->customer('cust_b', '2026-11-01');
    $c = $this->customer('cust_c');

    $this->usage($a, '2026-12-01', 800);
    $this->usage($b, '2026-12-02', 1200);
    $this->usage($c, '2026-11-10', 600);
    $this->usage($a, '2026-11-05', 1000);
    $this->liveToday($a, 50);

    return [$a, $b, $c];
  }

  public function test_top_customers_combine_closed_days_with_live_today(): void
  {
    $this->seedFixture();

    $data = $this->build();

    $this->assertSame('cust_b', $data['top_customers'][0]['customer']['external_id']);
    $this->assertSame(1200, $data['top_customers'][0]['usage']);
    $this->assertSame(850, $data['top_customers'][1]['usage']);
  }

  public function test_projected_overage_is_a_straight_line_projection_of_month_to_date_usage(): void
  {
    $this->seedFixture();

    $projection = $this->build()['projected_overage'];

    // A: 850 × 31 ÷ 25 = 1054 projected, 54 over the 1000 allowance, × 0.03 = 1.62.
    // B: 1200 × 31 ÷ 25 = 1488 projected, 488 over, × 0.03 = 14.64.
    $this->assertSame('16.26', $projection['amount']);
    $this->assertSame(2, $projection['customers_over_allowance']);
  }

  public function test_usage_drop_over_fifty_percent_is_flagged_and_smaller_drops_are_not(): void
  {
    $this->seedFixture();

    $drops = $this->build()['usage_drops'];

    // cust_c had 600 in the same window last month and 0 this month: flagged.
    // cust_a had 1000 and now has 850: a 15% drop, not flagged.
    $this->assertCount(1, $drops);
    $this->assertSame('cust_c', $drops[0]['customer']['external_id']);
    $this->assertSame(600, $drops[0]['previous_window']);
    $this->assertSame(0, $drops[0]['current']);
  }

  public function test_daily_trend_has_30_days_ending_today_with_live_value(): void
  {
    $this->seedFixture();

    $trend = $this->build()['daily_trend'];

    $this->assertCount(30, $trend);
    $this->assertSame('2026-11-26', $trend[0]['date']);
    $this->assertSame('2026-12-25', $trend[29]['date']);
    $this->assertSame(50, $trend[29]['quantity']);
    $this->assertSame(1200, collect($trend)->firstWhere('date', '2026-12-02')['quantity']);
  }

  public function test_current_plans_lists_active_subscriptions_only(): void
  {
    $this->seedFixture();

    $plans = $this->build()['current_plans'];

    $this->assertCount(2, $plans);
    $this->assertSame(['starter', 'starter'], array_column($plans, 'plan_code'));
  }

  public function test_metrics_never_include_another_merchants_usage(): void
  {
    $this->seedFixture();

    $foreign = Customer::factory()->create([
      'merchant_id' => $this->otherMerchant->id,
      'external_id' => 'cust_foreign',
    ]);

    DB::table('daily_usage_aggregates')->insert([
      'merchant_id' => $this->otherMerchant->id,
      'customer_id' => $foreign->id,
      'usage_date' => '2026-12-02',
      'metric' => 'api_calls',
      'total_quantity' => 999999,
      'event_count' => 1,
      'created_at' => now(),
      'updated_at' => now(),
    ]);

    $data = $this->build();

    $this->assertCount(2, $data['top_customers']);
    $this->assertNotContains(
      'cust_foreign',
      array_column(array_column($data['top_customers'], 'customer'), 'external_id'),
    );
  }

  public function test_cached_closed_days_are_served_until_aggregation_completes(): void
  {
    [$a] = $this->seedFixture();

    $this->assertSame(850, $this->usageOf($this->build(), 'cust_a'));

    // New closed-day usage arrives without a cache flush. The cached value is still served.
    $this->usage($a, '2026-12-03', 500);

    $this->assertSame(850, $this->usageOf($this->build(), 'cust_a'));

    // Aggregation completing for that day clears the cache, so the new value appears.
    app(InvalidateMerchantDashboardCache::class)
      ->handle(new UsageAggregationCompleted($this->merchant->id, '2026-12-03'));

    $this->assertSame(1350, $this->usageOf($this->build(), 'cust_a'));
  }

  public function test_plan_change_is_dispatched_and_clears_the_plan_cache(): void
  {
    $this->seedFixture();

    $growth = Plan::factory()->create([
      'merchant_id' => $this->merchant->id,
      'code' => 'growth',
      'base_price' => '99.00',
      'included_units' => 10000,
      'overage_unit_price' => '0.0300',
    ]);

    $this->build(); // Caches the current plans.

    $subscription = Subscription::query()
      ->whereHas('customer', fn($q) => $q->where('external_id', 'cust_a'))
      ->firstOrFail();

    Event::fake([SubscriptionPlanChanged::class]);

    app(SubscriptionService::class)->changePlan(
      $subscription->id,
      $growth->id,
      CarbonImmutable::parse('2026-12-10', 'UTC'),
    );

    Event::assertDispatched(SubscriptionPlanChanged::class);

    // Run the listener directly. Event::fake stopped the real dispatch, and the after-commit
    // listener isn't reliable inside RefreshDatabase's wrapping transaction.
    app(InvalidateMerchantDashboardCache::class)
      ->handle(new SubscriptionPlanChanged($this->merchant->id, $subscription->id));

    $planA = collect($this->build()['current_plans'])
      ->firstWhere('subscription_id', $subscription->id);

    $this->assertSame('growth', $planA['plan_code']);
  }

  public function test_endpoint_returns_the_dashboard_for_the_authenticated_merchant(): void
  {
    $this->seedFixture();

    $this->getJson('/api/v1/dashboard')
      ->assertOk()
      ->assertJsonPath('data.top_customers.0.usage', 1200)
      ->assertJsonCount(30, 'data.daily_trend');
  }
}
