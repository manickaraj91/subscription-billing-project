<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Merchant;
use App\Support\ApiKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class UsageApiTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private function makeCustomer(Merchant $merchant, string $externalId = 'cust_001'): Customer
  {
    return Customer::factory()->create([
      'merchant_id' => $merchant->id,
      'external_id' => $externalId,
    ]);
  }

  private function payload(array $overrides = []): array
  {
    return array_merge([
      'event_id' => 'evt_0001',
      'customer_id' => 'cust_001',
      'metric' => 'api_calls',
      'quantity' => 5,
      'occurred_at' => now()->subMinutes(10)->toIso8601String(),
    ], $overrides);
  }

  private function storedCount(): int
  {
    return DB::table('usage_events')->count();
  }

  // Authentication

  public function test_rejects_request_without_api_key(): void
  {
    $this->makeCustomer($this->merchant);
    $this->flushHeaders();

    $this->postJson('/api/v1/usage', $this->payload())->assertUnauthorized();
    $this->assertSame(0, $this->storedCount());
  }

  public function test_rejects_malformed_api_key(): void
  {
    $this->makeCustomer($this->merchant);
    $this->withHeaders(['Authorization' => 'Bearer not-a-real-key']);

    $this->postJson('/api/v1/usage', $this->payload())->assertUnauthorized();
  }

  public function test_rejects_key_with_correct_prefix_and_wrong_secret(): void
  {
    $this->makeCustomer($this->merchant);
    $realKey = $this->apiKeys[$this->merchant->id];
    $forged = ApiKey::lookupPrefix($realKey) . str_repeat('x', 24);

    $this->withHeaders(['Authorization' => 'Bearer ' . $forged]);

    $this->postJson('/api/v1/usage', $this->payload())->assertUnauthorized();
  }

  public function test_suspended_merchant_is_forbidden(): void
  {
    $this->makeCustomer($this->merchant);
    $this->merchant->update(['status' => 'suspended']);

    $this->postJson('/api/v1/usage', $this->payload())->assertForbidden();
    $this->assertSame(0, $this->storedCount());
  }

  // Creation and idempotency

  public function test_accepts_new_event_with_201(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload())
      ->assertCreated()
      ->assertJsonPath('data.duplicate', false);

    $this->assertDatabaseHas('usage_events', [
      'merchant_id' => $this->merchant->id,
      'event_id' => 'evt_0001',
      'quantity' => 5,
    ]);
  }

  public function test_identical_replay_returns_200_and_stores_one_row(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload())->assertCreated();

    $this->postJson('/api/v1/usage', $this->payload())
      ->assertOk()
      ->assertJsonPath('data.duplicate', true);

    $this->assertSame(1, $this->storedCount());
  }

  public function test_same_event_id_with_different_data_is_rejected_and_original_kept(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload())->assertCreated();

    $this->postJson('/api/v1/usage', $this->payload(['quantity' => 9]))
      ->assertStatus(409);

    $this->assertDatabaseHas('usage_events', ['event_id' => 'evt_0001', 'quantity' => 5]);
    $this->assertSame(1, $this->storedCount());
  }

  public function test_event_id_is_unique_per_merchant_not_globally(): void
  {
    $this->makeCustomer($this->merchant);
    $this->postJson('/api/v1/usage', $this->payload())->assertCreated();

    $this->makeCustomer($this->otherMerchant);
    $this->actAs($this->otherMerchant);

    $this->postJson('/api/v1/usage', $this->payload())->assertCreated();
    $this->assertSame(2, $this->storedCount());
  }

  // Tenant authorization

  public function test_unknown_customer_is_rejected(): void
  {
    $this->postJson('/api/v1/usage', $this->payload(['customer_id' => 'nobody']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('customer_id');
  }

  public function test_customer_belonging_to_another_merchant_is_rejected(): void
  {
    $this->makeCustomer($this->otherMerchant, 'cust_foreign');

    $this->postJson('/api/v1/usage', $this->payload(['customer_id' => 'cust_foreign']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('customer_id');

    $this->assertSame(0, $this->storedCount());
  }

  public function test_soft_deleted_customer_is_rejected(): void
  {
    $this->makeCustomer($this->merchant)->delete();

    $this->postJson('/api/v1/usage', $this->payload())
      ->assertUnprocessable()
      ->assertJsonValidationErrors('customer_id');
  }

  // Field validation

  public function test_rejects_invalid_quantities(): void
  {
    $this->makeCustomer($this->merchant);

    foreach ([0, -1, 1.5, '5x', 2000000000] as $quantity) {
      $this->postJson('/api/v1/usage', $this->payload(['quantity' => $quantity]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quantity');
    }

    $this->assertSame(0, $this->storedCount());
  }

  public function test_rejects_malformed_metric_name(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['metric' => 'API Calls']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('metric');
  }

  public function test_rejects_event_id_with_disallowed_characters(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt 1; DROP']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('event_id');
  }

  public function test_rejects_unparseable_timestamp(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['occurred_at' => 'not-a-date']))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('occurred_at');
  }

  public function test_rejects_event_older_than_the_accepted_window(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['occurred_at' => now()->subDays(8)->toIso8601String()]))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('occurred_at');
  }

  public function test_rejects_event_too_far_in_the_future(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['occurred_at' => now()->addMinutes(10)->toIso8601String()]))
      ->assertUnprocessable()
      ->assertJsonValidationErrors('occurred_at');
  }

  public function test_accepts_small_clock_skew_into_the_future(): void
  {
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['occurred_at' => now()->addMinutes(2)->toIso8601String()]))
      ->assertCreated();
  }

  // Rate limiting

  public function test_rate_limit_returns_429_after_the_allowance(): void
  {
    config(['usage.rate_limit_per_minute' => 2]);
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt_a']))->assertCreated();
    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt_b']))->assertCreated();
    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt_c']))->assertStatus(429);
  }

  public function test_rate_limit_is_per_merchant(): void
  {
    config(['usage.rate_limit_per_minute' => 1]);
    $this->makeCustomer($this->merchant);

    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt_a']))->assertCreated();
    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt_b']))->assertStatus(429);

    // Merchant A being throttled must not affect merchant B.
    $this->makeCustomer($this->otherMerchant);
    $this->actAs($this->otherMerchant);

    $this->postJson('/api/v1/usage', $this->payload(['event_id' => 'evt_a']))->assertCreated();
  }
}
