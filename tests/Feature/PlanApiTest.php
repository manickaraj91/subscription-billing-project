<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class PlanApiTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private function payload(array $overrides = []): array
  {
    return array_merge([
      'code' => 'starter',
      'name' => 'Starter',
      'currency' => 'USD',
      'base_price' => '29.00',
      'billing_interval' => 'monthly',
      'included_units' => 1000,
      'overage_unit_price' => '0.0500',
      'is_active' => true,
    ], $overrides);
  }

  public function test_creates_plan_and_returns_exact_decimal_strings(): void
  {
    $this->postJson('/api/v1/plans', $this->payload())
      ->assertCreated()
      ->assertJsonPath('data.base_price', '29.00')
      ->assertJsonPath('data.overage_unit_price', '0.0500');

    $this->assertDatabaseHas('plans', [
      'merchant_id' => $this->merchant->id,
      'code' => 'starter',
    ]);
  }

  public function test_rejects_money_with_too_many_decimal_places(): void
  {
    $this->postJson('/api/v1/plans', $this->payload(['base_price' => '29.001']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('base_price');
  }

  public function test_rejects_non_numeric_money(): void
  {
    $this->postJson('/api/v1/plans', $this->payload(['base_price' => 'abc']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('base_price');
  }

  public function test_plan_code_is_unique_per_merchant_not_globally(): void
  {
    Plan::factory()->create(['merchant_id' => $this->merchant->id, 'code' => 'starter']);

    $this->postJson('/api/v1/plans', $this->payload())
      ->assertUnprocessable()
      ->assertJsonValidationErrors('code');

    $this->actAs($this->otherMerchant);

    $this->postJson('/api/v1/plans', $this->payload())->assertCreated();
  }

  public function test_merchant_cannot_read_another_merchants_plan(): void
  {
    $foreign = Plan::factory()->create(['merchant_id' => $this->otherMerchant->id]);

    $this->getJson("/api/v1/plans/{$foreign->id}")->assertNotFound();
  }

  public function test_merchant_cannot_update_another_merchants_plan(): void
  {
    $foreign = Plan::factory()->create(['merchant_id' => $this->otherMerchant->id]);

    $this->putJson("/api/v1/plans/{$foreign->id}", ['name' => 'Hijacked'])->assertNotFound();

    $this->assertDatabaseMissing('plans', ['id' => $foreign->id, 'name' => 'Hijacked']);
  }

  public function test_price_update_does_not_rewrite_existing_subscription_history(): void
  {
    $plan = Plan::factory()->create([
      'merchant_id' => $this->merchant->id,
      'base_price' => '29.00',
    ]);
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);
    $subscription = Subscription::factory()
      ->withPlan($plan, now()->subDays(5))
      ->create([
        'merchant_id' => $this->merchant->id,
        'customer_id' => $customer->id,
        'started_at' => now()->subDays(5),
      ]);

    $this->putJson("/api/v1/plans/{$plan->id}", ['base_price' => '99.00'])
      ->assertOk()
      ->assertJsonPath('data.base_price', '99.00');

    $this->assertDatabaseHas('subscription_plan_periods', [
      'subscription_id' => $subscription->id,
      'base_price_snapshot' => '29.00',
    ]);
  }

  public function test_unused_plan_is_soft_deleted(): void
  {
    $plan = Plan::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->deleteJson("/api/v1/plans/{$plan->id}")->assertNoContent();

    $this->assertSoftDeleted('plans', ['id' => $plan->id]);
  }

  public function test_plan_used_by_a_subscription_cannot_be_deleted(): void
  {
    $plan = Plan::factory()->create(['merchant_id' => $this->merchant->id]);
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);
    Subscription::factory()
      ->withPlan($plan)
      ->create([
        'merchant_id' => $this->merchant->id,
        'customer_id' => $customer->id,
      ]);

    $this->deleteJson("/api/v1/plans/{$plan->id}")
      ->assertStatus(409)
      ->assertJsonFragment(['message' => 'This plan is used by subscriptions and cannot be deleted. Deactivate it instead.']);

    $this->assertDatabaseHas('plans', ['id' => $plan->id, 'deleted_at' => null]);
  }
}
