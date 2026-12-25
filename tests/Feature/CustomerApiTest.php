<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class CustomerApiTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private function payload(array $overrides = []): array
  {
    return array_merge([
      'external_id' => 'cust_001',
      'name' => 'Ada Lovelace',
      'email' => 'ada@example.com',
    ], $overrides);
  }

  public function test_creates_customer(): void
  {
    $this->postJson('/api/v1/customers', $this->payload())
      ->assertCreated()
      ->assertJsonPath('data.external_id', 'cust_001');
  }

  public function test_rejects_invalid_email(): void
  {
    $this->postJson('/api/v1/customers', $this->payload(['email' => 'not-an-email']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('email');
  }

  public function test_external_id_is_unique_per_merchant(): void
  {
    Customer::factory()->create([
      'merchant_id' => $this->merchant->id,
      'external_id' => 'cust_001',
    ]);

    $this->postJson('/api/v1/customers', $this->payload())
      ->assertUnprocessable()
      ->assertJsonValidationErrors('external_id');

    $this->actAs($this->otherMerchant);

    $this->postJson('/api/v1/customers', $this->payload())->assertCreated();
  }

  public function test_merchant_cannot_read_another_merchants_customer(): void
  {
    $foreign = Customer::factory()->create(['merchant_id' => $this->otherMerchant->id]);

    $this->getJson("/api/v1/customers/{$foreign->id}")->assertNotFound();
  }

  public function test_updates_customer_with_partial_payload(): void
  {
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->putJson("/api/v1/customers/{$customer->id}", ['name' => 'Renamed'])
      ->assertOk()
      ->assertJsonPath('data.name', 'Renamed');
  }

  public function test_customer_with_active_subscription_cannot_be_deleted(): void
  {
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);
    $plan = Plan::factory()->create(['merchant_id' => $this->merchant->id]);
    Subscription::factory()
      ->withPlan($plan)
      ->create([
        'merchant_id' => $this->merchant->id,
        'customer_id' => $customer->id,
      ]);

    $this->deleteJson("/api/v1/customers/{$customer->id}")->assertStatus(409);

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'deleted_at' => null]);
  }

  public function test_customer_without_subscription_is_soft_deleted(): void
  {
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    $this->deleteJson("/api/v1/customers/{$customer->id}")->assertNoContent();

    $this->assertSoftDeleted('customers', ['id' => $customer->id]);
  }
}
