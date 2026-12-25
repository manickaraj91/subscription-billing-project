<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPlanPeriod;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubscriptionFactory extends Factory
{
  protected $model = Subscription::class;

  // Callers must pass merchant_id and customer_id.
  public function definition(): array
  {
    return [
      'status' => Subscription::STATUS_ACTIVE,
      'started_at' => now()->subMonth(),
    ];
  }

  /**
   * Create the opening plan period for this subscription, with snapshots copied from the plan.
   */
  public function withPlan(Plan $plan, ?CarbonInterface $from = null): static
  {
    return $this->afterCreating(function (Subscription $subscription) use ($plan, $from) {
      SubscriptionPlanPeriod::create([
        'subscription_id' => $subscription->id,
        'plan_id' => $plan->id,
        'effective_from' => $from ?? $subscription->started_at,
        'effective_to' => null,
        'currency' => $plan->currency,
        'base_price_snapshot' => $plan->base_price,
        'included_units_snapshot' => $plan->included_units,
        'overage_unit_price_snapshot' => $plan->overage_unit_price,
      ]);
    });
  }
}
