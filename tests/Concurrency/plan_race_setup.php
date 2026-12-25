<?php

require __DIR__ . '/bootstrap.php';

use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

$merchant = Merchant::query()->where('slug', 'race-test')->firstOrFail();
app()->instance('current.merchant', $merchant);

$starter = Plan::query()->where('code', 'starter')->first()
  ?? Plan::factory()->create([
    'merchant_id' => $merchant->id,
    'code' => 'starter',
    'base_price' => '29.00',
    'included_units' => 1000,
    'overage_unit_price' => '0.0300',
  ]);

Plan::query()->firstOrCreate(
  ['merchant_id' => $merchant->id, 'code' => 'growth'],
  [
    'name' => 'Growth',
    'currency' => 'USD',
    'base_price' => '99.00',
    'included_units' => 10000,
    'overage_unit_price' => '0.0300',
    'is_active' => true,
  ],
);

// A new customer every run, so each run starts from a clean subscription.
$customer = Customer::query()->create([
  'merchant_id' => $merchant->id,
  'external_id' => 'plan_' . Str::lower(Str::random(10)),
  'name' => 'Plan Race',
  'email' => Str::lower(Str::random(10)) . '@example.com',
]);

$subscription = app(SubscriptionService::class)->subscribe(
  $customer->id,
  $starter->id,
  CarbonImmutable::now('UTC')->subDays(10),
);

echo $subscription->id;
