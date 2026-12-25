<?php

namespace Tests\Unit;

use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\InteractsWithMerchant;
use Tests\TestCase;

class SubscriptionPlanPeriodGuardTest extends TestCase
{
  use RefreshDatabase, InteractsWithMerchant;

  private function openPeriod()
  {
    $plan = Plan::factory()->create(['merchant_id' => $this->merchant->id, 'base_price' => '29.00']);
    $customer = Customer::factory()->create(['merchant_id' => $this->merchant->id]);

    $subscription = Subscription::factory()
      ->withPlan($plan, now()->subDays(5))
      ->create([
        'merchant_id' => $this->merchant->id,
        'customer_id' => $customer->id,
        'started_at' => now()->subDays(5),
      ]);

    return $subscription->currentPeriod;
  }

  public function test_price_snapshot_cannot_be_rewritten(): void
  {
    $period = $this->openPeriod();

    $this->expectException(LogicException::class);

    $period->update(['base_price_snapshot' => '1.00']);
  }

  public function test_only_effective_to_can_change_when_closing_a_period(): void
  {
    $period = $this->openPeriod();

    $period->update(['effective_to' => now()]);

    $this->assertNotNull($period->fresh()->effective_to);
  }

  public function test_period_cannot_be_deleted(): void
  {
    $period = $this->openPeriod();

    $this->expectException(LogicException::class);

    $period->delete();
  }
}
