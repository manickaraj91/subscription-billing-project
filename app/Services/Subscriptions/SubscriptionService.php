<?php

namespace App\Services\Subscriptions;

use App\Events\SubscriptionPlanChanged;
use App\Exceptions\BusinessException;
use App\Exceptions\ConflictException;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPlanPeriod;
use App\Support\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
  public function subscribe(int $customerId, int $planId, ?CarbonInterface $effectiveAt = null): Subscription
  {
    Tenant::current();
    $effectiveAt ??= now();

    return DB::transaction(function () use ($customerId, $planId, $effectiveAt) {
      // Locking the customer row serializes concurrent subscribe requests for the same customer.
      $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
      $plan = $this->activePlan($planId);

      if ($customer->subscriptions()->active()->exists()) {
        throw new ConflictException('This customer already has an active subscription.');
      }

      $subscription = Subscription::create([
        'customer_id' => $customer->id,
        'status' => Subscription::STATUS_ACTIVE,
        'started_at' => $effectiveAt,
      ]);

      $this->openPeriod($subscription, $plan, $effectiveAt);

      event(new SubscriptionPlanChanged($subscription->merchant_id, $subscription->id));

      return $subscription->load('currentPeriod.plan');
    });
  }

  public function changePlan(int $subscriptionId, int $planId, ?CarbonInterface $effectiveAt = null): Subscription
  {
    Tenant::current();
    $effectiveAt ??= now();

    return DB::transaction(function () use ($subscriptionId, $planId, $effectiveAt) {
      // Lock the subscription so two plan changes cannot interleave.
      $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscriptionId);

      if ($subscription->status !== Subscription::STATUS_ACTIVE) {
        throw new BusinessException('Only active subscriptions can change plans.');
      }

      $plan = $this->activePlan($planId);

      $open = SubscriptionPlanPeriod::query()
        ->where('subscription_id', $subscription->id)
        ->whereNull('effective_to')
        ->firstOrFail();

      if ((int) $open->plan_id === (int) $plan->id) {
        throw new BusinessException('The customer is already on this plan.');
      }

      if ($effectiveAt->lessThanOrEqualTo($open->effective_from)) {
        throw new BusinessException('The change must take effect after the current plan started.');
      }

      if ($effectiveAt->isFuture()) {
        throw new BusinessException('Plan changes cannot be scheduled in the future in this version.');
      }

      // Closing the old period is the only change the model guard allows.
      $open->update(['effective_to' => $effectiveAt]);

      $this->openPeriod($subscription, $plan, $effectiveAt);

      event(new SubscriptionPlanChanged($subscription->merchant_id, $subscription->id));

      return $subscription->load('currentPeriod.plan');
    });
  }

  public function history(int $subscriptionId): Subscription
  {
    Tenant::current();

    return Subscription::query()->with('planPeriods.plan')->findOrFail($subscriptionId);
  }

  private function activePlan(int $planId): Plan
  {
    $plan = Plan::query()->findOrFail($planId);

    if (! $plan->is_active) {
      throw new BusinessException('This plan is not active and cannot be assigned.');
    }

    return $plan;
  }

  private function openPeriod(Subscription $subscription, Plan $plan, CarbonInterface $from): void
  {
    SubscriptionPlanPeriod::create([
      'subscription_id' => $subscription->id,
      'plan_id' => $plan->id,
      'effective_from' => $from,
      'effective_to' => null,
      'currency' => $plan->currency,
      'base_price_snapshot' => $plan->base_price,
      'included_units_snapshot' => $plan->included_units,
      'overage_unit_price_snapshot' => $plan->overage_unit_price,
    ]);
  }
}
