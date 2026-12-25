<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class SubscriptionApiTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private function makePlan(string $code, string $price, int $units): Plan
  {
    return Plan::factory()->create([
      'merchant_id' => $this->merchant->id,
      'code' => $code,
      'base_price' => $price,
      'included_units' => $units,
    ]);
  }

  private function activeSubscription(Plan $plan, int $daysAgo = 20): Subscription
  {
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    return Subscription::factory()
      ->withPlan($plan, now()->subDays($daysAgo))
      ->create([
        'merchant_id' => $this->merchant->id,
        'customer_id' => $customer->id,
        'started_at' => now()->subDays($daysAgo),
      ]);
  }

  public function test_subscribes_customer_and_snapshots_plan_prices(): void
  {
    $plan = $this->makePlan('starter', '29.00', 1000);
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->postJson("/api/v1/customers/{$customer->id}/subscription", ['plan_id' => $plan->id])
      ->assertCreated()
      ->assertJsonPath('data.status', 'active')
      ->assertJsonPath('data.current_period.plan_code', 'starter');

    $this->assertDatabaseHas('subscription_plan_periods', [
      'plan_id' => $plan->id,
      'effective_to' => null,
      'base_price_snapshot' => '29.00',
      'included_units_snapshot' => 1000,
    ]);
  }

  public function test_customer_cannot_have_two_active_subscriptions(): void
  {
    $plan = $this->makePlan('starter', '29.00', 1000);
    $subscription = $this->activeSubscription($plan);

    $this->postJson("/api/v1/customers/{$subscription->customer_id}/subscription", ['plan_id' => $plan->id])
      ->assertStatus(409);
  }

  public function test_cannot_subscribe_to_an_inactive_plan(): void
  {
    $plan = Plan::factory()->create([
      'merchant_id' => $this->merchant->id,
      'is_active' => false,
    ]);
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->postJson("/api/v1/customers/{$customer->id}/subscription", ['plan_id' => $plan->id])
      ->assertStatus(422);
  }

  public function test_cannot_subscribe_to_another_merchants_plan(): void
  {
    $foreignPlan = Plan::factory()->create(['merchant_id' => $this->otherMerchant->id]);
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->postJson("/api/v1/customers/{$customer->id}/subscription", ['plan_id' => $foreignPlan->id])
      ->assertNotFound();
  }

  public function test_plan_change_closes_old_period_and_opens_new_one(): void
  {
    $starter = $this->makePlan('starter', '29.00', 1000);
    $growth = $this->makePlan('growth', '99.00', 10000);
    $subscription = $this->activeSubscription($starter, 20);

    $changeAt = now()->subDays(10)->startOfSecond();

    $this->postJson("/api/v1/subscriptions/{$subscription->id}/change-plan", [
      'plan_id' => $growth->id,
      'effective_at' => $changeAt->toIso8601String(),
    ])
      ->assertOk()
      ->assertJsonPath('data.current_period.plan_code', 'growth');

    $this->assertDatabaseHas('subscription_plan_periods', [
      'subscription_id' => $subscription->id,
      'plan_id' => $starter->id,
      'effective_to' => $changeAt->format('Y-m-d H:i:s'),
    ]);
    $this->assertDatabaseHas('subscription_plan_periods', [
      'subscription_id' => $subscription->id,
      'plan_id' => $growth->id,
      'effective_to' => null,
    ]);
  }

  public function test_history_keeps_old_prices_after_plan_is_repriced(): void
  {
    $starter = $this->makePlan('starter', '29.00', 1000);
    $growth = $this->makePlan('growth', '99.00', 10000);
    $subscription = $this->activeSubscription($starter, 20);

    $this->postJson("/api/v1/subscriptions/{$subscription->id}/change-plan", [
      'plan_id' => $growth->id,
      'effective_at' => now()->subDays(10)->toIso8601String(),
    ])->assertOk();

    // Repricing the old plan must not alter its closed period.
    $starter->update(['base_price' => '49.00']);

    $this->getJson("/api/v1/subscriptions/{$subscription->id}/history")
      ->assertOk()
      ->assertJsonCount(2, 'data.plan_periods')
      ->assertJsonPath('data.plan_periods.0.plan_code', 'starter')
      ->assertJsonPath('data.plan_periods.0.base_price', '29.00')
      ->assertJsonPath('data.plan_periods.1.plan_code', 'growth');
  }

  public function test_cannot_change_to_the_plan_already_in_use(): void
  {
    $starter = $this->makePlan('starter', '29.00', 1000);
    $subscription = $this->activeSubscription($starter);

    $this->postJson("/api/v1/subscriptions/{$subscription->id}/change-plan", [
      'plan_id' => $starter->id,
      'effective_at' => now()->subDays(5)->toIso8601String(),
    ])->assertStatus(422);
  }

  public function test_plan_change_cannot_precede_the_current_period_start(): void
  {
    $starter = $this->makePlan('starter', '29.00', 1000);
    $growth = $this->makePlan('growth', '99.00', 10000);
    $subscription = $this->activeSubscription($starter, 20);

    $this->postJson("/api/v1/subscriptions/{$subscription->id}/change-plan", [
      'plan_id' => $growth->id,
      'effective_at' => now()->subDays(30)->toIso8601String(),
    ])->assertStatus(422);
  }

  public function test_plan_change_cannot_be_scheduled_in_the_future(): void
  {
    $starter = $this->makePlan('starter', '29.00', 1000);
    $growth = $this->makePlan('growth', '99.00', 10000);
    $subscription = $this->activeSubscription($starter, 20);

    // Future dates are rejected by the Form Request before reaching the service.
    $this->postJson("/api/v1/subscriptions/{$subscription->id}/change-plan", [
      'plan_id' => $growth->id,
      'effective_at' => now()->addDay()->toIso8601String(),
    ])->assertUnprocessable()->assertJsonValidationErrors('effective_at');
  }

  public function test_merchant_cannot_change_another_merchants_subscription(): void
  {
    $plan = Plan::factory()->create(['merchant_id' => $this->otherMerchant->id]);
    $foreignSubscription = Subscription::factory()
      ->withPlan($plan)
      ->create([
        'merchant_id' => $this->otherMerchant->id,
        'customer_id' => Customer::factory()->create(['merchant_id' => $this->otherMerchant->id])->id,
      ]);

    $target = Plan::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->postJson("/api/v1/subscriptions/{$foreignSubscription->id}/change-plan", [
      'plan_id' => $target->id,
    ])->assertNotFound();
  }
}
